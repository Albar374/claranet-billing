package store

import (
	"context"
	"database/sql"
	"strings"
	"time"
)

// AIHandledChat is one customer conversation the bot answered inside a
// window, with the counts a supervisor's digest lists per customer.
type AIHandledChat struct {
	ChatID        int64
	DeviceID      string
	JID           string
	Name          string
	Incoming      int
	AIReplies     int
	ManualReplies int
	FirstAt       time.Time
	LastAt        time.Time
	// FirstQuestion is the customer's first message in the window, which is
	// nearly always what they came for; LastMessage is where it was left.
	FirstQuestion string
	LastMessage   string
}

// AIHandledChats lists the private chats in which the AI sent at least one
// reply between from and to, newest activity first. Groups are left out: a
// group reply has no single customer behind it, and the digest is a list of
// customers.
func (db *DB) AIHandledChats(ctx context.Context, from, to time.Time) ([]*AIHandledChat, error) {
	return db.AIHandledChatsForDevices(ctx, from, to, nil)
}

// AIHandledChatsForDevices is AIHandledChats restricted to a set of devices.
// An empty or nil list means every device, so the fleet-wide caller keeps the
// query it always had.
//
// The restriction exists because supervisors can be set per device: a
// supervisor who only looks after the technician number must not receive a
// list of the CS number's customers, which is other people's data as far as
// they are concerned.
func (db *DB) AIHandledChatsForDevices(ctx context.Context, from, to time.Time, deviceIDs []string) ([]*AIHandledChat, error) {
	where, args := inClause("c.device_id", deviceIDs)
	rows, err := db.QueryContext(ctx, `
		SELECT c.id, c.device_id, c.jid,
		       COALESCE((SELECT cl.name FROM customer_links cl
		                 WHERE (cl.expires_at IS NULL OR cl.expires_at > ?) AND cl.name <> ''
		                   AND (cl.chat_jid = c.jid OR (c.jid LIKE '%@s.whatsapp.net' AND cl.phone = substr(c.jid, 1, instr(c.jid, '@') - 1)))
		                 LIMIT 1), c.name),
		       SUM(CASE WHEN m.from_me = 0 THEN 1 ELSE 0 END),
		       SUM(CASE WHEN m.source = ? THEN 1 ELSE 0 END),
		       SUM(CASE WHEN m.source = ? THEN 1 ELSE 0 END),
		       MIN(m.timestamp), MAX(m.timestamp)
		FROM messages m JOIN chats c ON c.id = m.chat_id
		WHERE m.timestamp >= ? AND m.timestamp <= ? AND c.is_group = 0`+where+`
		GROUP BY c.id
		HAVING SUM(CASE WHEN m.source = ? THEN 1 ELSE 0 END) > 0
		ORDER BY MAX(m.timestamp) DESC`,
		append(append([]any{now(), SourceAI, SourceManual, formatTime(from), formatTime(to)}, args...), SourceAI)...)
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	out := []*AIHandledChat{}
	for rows.Next() {
		var (
			r            AIHandledChat
			first, last  sql.NullString
			inc, ai, man sql.NullInt64
		)
		if err := rows.Scan(&r.ChatID, &r.DeviceID, &r.JID, &r.Name, &inc, &ai, &man, &first, &last); err != nil {
			return nil, err
		}
		r.Incoming, r.AIReplies, r.ManualReplies = int(inc.Int64), int(ai.Int64), int(man.Int64)
		r.FirstAt, r.LastAt = scanTimeValue(first), scanTimeValue(last)
		out = append(out, &r)
	}
	if err := rows.Err(); err != nil {
		return nil, err
	}
	// One small query per chat for the two quotes. The digest is built a few
	// times a day for a few dozen chats, so this is cheaper to read than a
	// window-function query and costs nothing anyone will notice.
	for _, r := range out {
		r.FirstQuestion, err = db.incomingBody(ctx, r.ChatID, from, to, "ASC")
		if err != nil {
			return nil, err
		}
		r.LastMessage, err = db.incomingBody(ctx, r.ChatID, from, to, "DESC")
		if err != nil {
			return nil, err
		}
	}
	return out, nil
}

// incomingBody returns the first or last customer message of a chat inside
// the window. An attachment without a caption is described by its kind so the
// line is never blank.
func (db *DB) incomingBody(ctx context.Context, chatID int64, from, to time.Time, order string) (string, error) {
	if order != "ASC" {
		order = "DESC"
	}
	var body, mediaType string
	err := db.QueryRowContext(ctx,
		`SELECT body, media_type FROM messages WHERE chat_id = ? AND from_me = 0 AND timestamp >= ? AND timestamp <= ?
		 ORDER BY timestamp `+order+`, id `+order+` LIMIT 1`,
		chatID, formatTime(from), formatTime(to)).Scan(&body, &mediaType)
	if err == sql.ErrNoRows {
		return "", nil
	}
	if err != nil {
		return "", err
	}
	body = strings.TrimSpace(body)
	if body == "" && mediaType != "" {
		body = "[" + mediaType + "]"
	}
	return body, nil
}

// EscalationCountsBetween counts the hand-overs raised inside a window and how
// many of them are still waiting on somebody.
func (db *DB) EscalationCountsBetween(ctx context.Context, from, to time.Time) (total, open int, err error) {
	return db.EscalationCountsForDevices(ctx, from, to, nil)
}

// EscalationCountsForDevices is EscalationCountsBetween restricted to a set of
// devices; an empty list means every device.
func (db *DB) EscalationCountsForDevices(ctx context.Context, from, to time.Time, deviceIDs []string) (total, open int, err error) {
	where, args := inClause("device_id", deviceIDs)
	// SUM over no rows is NULL, so both columns are scanned as nullable and
	// an empty window reports zero rather than failing the whole digest.
	var t, o sql.NullInt64
	err = db.QueryRowContext(ctx,
		`SELECT COUNT(*), SUM(CASE WHEN resolved_at IS NULL THEN 1 ELSE 0 END)
		 FROM escalations WHERE created_at >= ? AND created_at <= ?`+where,
		append([]any{formatTime(from), formatTime(to)}, args...)...).Scan(&t, &o)
	return int(t.Int64), int(o.Int64), err
}

// inClause builds an " AND col IN (?, ?)" fragment and its arguments, or an
// empty fragment when the filter is empty. Column names come from this
// package's own call sites, never from a request.
func inClause(col string, values []string) (string, []any) {
	if len(values) == 0 {
		return "", nil
	}
	args := make([]any, 0, len(values))
	for _, v := range values {
		args = append(args, v)
	}
	return " AND " + col + " IN (?" + strings.Repeat(", ?", len(values)-1) + ")", args
}
