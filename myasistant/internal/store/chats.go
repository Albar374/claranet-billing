package store

import (
	"context"
	"database/sql"
	"errors"
	"strings"
	"time"
)

// chatCols ends with the billing identity of the number, read from the
// customer link that matches either the phone in the JID or the chat JID the
// link was made in (the latter covers @lid conversations). Validity is judged
// in scanChat, because the expiry is a formatted timestamp.
const chatCols = `id, device_id, jid, name, is_group, ai_mode, takeover_until, takeover_by, unread, pinned, archived, last_preview, last_message_at, created_at,
	(SELECT cl.name FROM customer_links cl WHERE cl.chat_jid = chats.jid OR (chats.jid LIKE '%@s.whatsapp.net' AND cl.phone = substr(chats.jid, 1, instr(chats.jid, '@') - 1)) LIMIT 1),
	(SELECT cl.customer_id FROM customer_links cl WHERE cl.chat_jid = chats.jid OR (chats.jid LIKE '%@s.whatsapp.net' AND cl.phone = substr(chats.jid, 1, instr(chats.jid, '@') - 1)) LIMIT 1),
	(SELECT cl.expires_at FROM customer_links cl WHERE cl.chat_jid = chats.jid OR (chats.jid LIKE '%@s.whatsapp.net' AND cl.phone = substr(chats.jid, 1, instr(chats.jid, '@') - 1)) LIMIT 1),
	(SELECT ac.name FROM app_chats ac WHERE ac.chat_id = chats.id),
	(SELECT CASE WHEN ac.customer_code <> '' THEN ac.customer_code ELSE CAST(ac.customer_id AS TEXT) END FROM app_chats ac WHERE ac.chat_id = chats.id)`

func scanChat(s interface{ Scan(...any) error }) (*Chat, error) {
	var c Chat
	var takeover, lastMsg, created, custName, custID, custExp, appName, appCode sql.NullString
	var isGroup, pinned, archived int
	if err := s.Scan(&c.ID, &c.DeviceID, &c.JID, &c.Name, &isGroup, &c.AIMode, &takeover, &c.TakeoverBy,
		&c.Unread, &pinned, &archived, &c.LastPreview, &lastMsg, &created, &custName, &custID, &custExp,
		&appName, &appCode); err != nil {
		return nil, err
	}
	// A verification that has run out no longer names the person; a link
	// without an expiry is a registered number and holds for good.
	if exp := scanTime(custExp); exp == nil || exp.After(time.Now()) {
		c.CustomerName = strings.TrimSpace(custName.String)
		c.CustomerID = strings.TrimSpace(custID.String)
	}
	// An app-channel chat is a signed-in customer by definition: the identity
	// billing sent with the message names them, no WhatsApp link needed.
	c.Channel = ChannelWA
	if IsAppDevice(c.DeviceID) {
		c.Channel = ChannelApp
		if c.CustomerName == "" {
			c.CustomerName = strings.TrimSpace(appName.String)
			c.CustomerID = strings.TrimSpace(appCode.String)
		}
	}
	c.IsGroup = isGroup == 1
	c.Pinned = pinned == 1
	c.Archived = archived == 1
	c.TakeoverUntil = scanTime(takeover)
	c.LastMessageAt = scanTime(lastMsg)
	c.CreatedAt = scanTimeValue(created)
	return &c, nil
}

// EnsureChat returns the chat row for a JID, creating it on first contact.
func (db *DB) EnsureChat(ctx context.Context, deviceID, jid, name string, isGroup bool) (*Chat, error) {
	c, err := db.ChatByJID(ctx, deviceID, jid)
	if err == nil {
		if name != "" && name != c.Name {
			_, _ = db.ExecContext(ctx, `UPDATE chats SET name = ? WHERE id = ?`, name, c.ID)
			c.Name = name
		}
		return c, nil
	}
	if !errors.Is(err, ErrNotFound) {
		return nil, err
	}
	if name == "" {
		name = prettyJID(jid)
	}
	_, err = db.ExecContext(ctx,
		`INSERT INTO chats (device_id, jid, name, is_group, ai_mode, created_at) VALUES (?, ?, ?, ?, ?, ?)
		 ON CONFLICT(device_id, jid) DO UPDATE SET name = excluded.name`,
		deviceID, jid, name, boolInt(isGroup), AIModeAuto, now())
	if err != nil {
		return nil, err
	}
	return db.ChatByJID(ctx, deviceID, jid)
}

// ChatByJID loads a conversation by device and WhatsApp JID.
func (db *DB) ChatByJID(ctx context.Context, deviceID, jid string) (*Chat, error) {
	row := db.QueryRowContext(ctx, `SELECT `+chatCols+` FROM chats WHERE device_id = ? AND jid = ?`, deviceID, jid)
	c, err := scanChat(row)
	if errors.Is(err, sql.ErrNoRows) {
		return nil, ErrNotFound
	}
	return c, err
}

// ChatByID loads a conversation by primary key.
func (db *DB) ChatByID(ctx context.Context, id int64) (*Chat, error) {
	row := db.QueryRowContext(ctx, `SELECT `+chatCols+` FROM chats WHERE id = ?`, id)
	c, err := scanChat(row)
	if errors.Is(err, sql.ErrNoRows) {
		return nil, ErrNotFound
	}
	return c, err
}

// ChatFilter narrows the inbox listing.
type ChatFilter struct {
	DeviceID string
	Kind     string // all | private | group | unread | ai | manual
	Search   string
	Archived bool
	Limit    int
	Offset   int
}

// ListChats returns inbox rows ordered by recency.
func (db *DB) ListChats(ctx context.Context, f ChatFilter) ([]*Chat, error) {
	q := `SELECT ` + chatCols + ` FROM chats WHERE archived = ?`
	args := []any{boolInt(f.Archived)}
	if f.DeviceID != "" {
		q += ` AND device_id = ?`
		args = append(args, f.DeviceID)
	}
	switch f.Kind {
	case "private":
		q += ` AND is_group = 0`
	case "group":
		q += ` AND is_group = 1`
	case "unread":
		q += ` AND unread > 0`
	case "ai":
		q += ` AND ai_mode = 'auto'`
	case "manual":
		q += ` AND ai_mode <> 'auto'`
	}
	if s := strings.TrimSpace(f.Search); s != "" {
		q += ` AND (name LIKE ? OR jid LIKE ?)`
		like := "%" + s + "%"
		args = append(args, like, like)
	}
	if f.Limit <= 0 {
		f.Limit = 100
	}
	q += ` ORDER BY pinned DESC, COALESCE(last_message_at, created_at) DESC LIMIT ? OFFSET ?`
	args = append(args, f.Limit, f.Offset)

	rows, err := db.QueryContext(ctx, q, args...)
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	out := []*Chat{}
	for rows.Next() {
		c, err := scanChat(rows)
		if err != nil {
			return nil, err
		}
		out = append(out, c)
	}
	return out, rows.Err()
}

// SetChatAIMode switches a conversation between AI and human handling.
func (db *DB) SetChatAIMode(ctx context.Context, chatID int64, mode, by string, until *time.Time) error {
	_, err := db.ExecContext(ctx,
		`UPDATE chats SET ai_mode = ?, takeover_by = ?, takeover_until = ? WHERE id = ?`,
		mode, by, nullTime(until), chatID)
	return err
}

// SetChatFlags toggles pin and archive state.
func (db *DB) SetChatFlags(ctx context.Context, chatID int64, pinned, archived bool) error {
	_, err := db.ExecContext(ctx, `UPDATE chats SET pinned = ?, archived = ? WHERE id = ?`, boolInt(pinned), boolInt(archived), chatID)
	return err
}

// MarkChatRead clears the unread badge.
func (db *DB) MarkChatRead(ctx context.Context, chatID int64) error {
	_, err := db.ExecContext(ctx, `UPDATE chats SET unread = 0 WHERE id = ?`, chatID)
	return err
}

// ExpireTakeovers returns chats whose human takeover window elapsed and flips
// them back to AI handling.
func (db *DB) ExpireTakeovers(ctx context.Context) ([]*Chat, error) {
	rows, err := db.QueryContext(ctx,
		`SELECT `+chatCols+` FROM chats WHERE ai_mode = 'manual' AND takeover_until IS NOT NULL AND takeover_until <= ?`, now())
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	var out []*Chat
	for rows.Next() {
		c, err := scanChat(rows)
		if err != nil {
			return nil, err
		}
		out = append(out, c)
	}
	if err := rows.Err(); err != nil {
		return nil, err
	}
	for _, c := range out {
		if _, err := db.ExecContext(ctx,
			`UPDATE chats SET ai_mode = 'auto', takeover_until = NULL, takeover_by = '' WHERE id = ?`, c.ID); err != nil {
			return out, err
		}
		// The returned rows are what the caller broadcasts to the dashboard, so
		// they have to match what was just written. Updating only AIMode left
		// a released chat still labelled with whoever had taken it over, and a
		// takeover_until in the past.
		c.AIMode = AIModeAuto
		c.TakeoverBy = ""
		c.TakeoverUntil = nil
	}
	return out, nil
}

func prettyJID(jid string) string {
	if i := strings.IndexByte(jid, '@'); i > 0 {
		return "+" + jid[:i]
	}
	return jid
}
