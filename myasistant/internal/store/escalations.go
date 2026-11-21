package store

import (
	"context"
	"database/sql"
	"errors"
	"strings"
	"time"
)

// Escalation is one hand-over of a conversation to a human supervisor.
//
// The row is written *before* the WhatsApp message to the supervisor is sent,
// not after. That ordering is the whole point of the table: it is what arms
// the per-chat dedupe window and the gateway-wide hourly ceiling even when the
// send itself fails. A row that exists with Delivered = false says "we decided
// to escalate this chat and could not tell anybody" — which is a fact the
// dashboard must show — whereas no row at all would let the next message
// escalate again, and the one after that, until the supervisor's phone is
// unusable.
//
// Recipients is stored as the comma-separated list of numbers the message was
// addressed to, in the same shape the setting is written in. It is a record of
// what was attempted, so it is kept verbatim rather than normalised into a
// second table nobody would join against.
type Escalation struct {
	ID       int64  `json:"id"`
	ChatID   int64  `json:"chat_id"`
	DeviceID string `json:"device_id"`
	ChatJID  string `json:"chat_jid"`
	ChatName string `json:"chat_name"`
	// Reason is the short stable code the bot decided on; Detail is the
	// free-form evidence behind it and is never sent to WhatsApp.
	Reason string `json:"reason"`
	Detail string `json:"detail"`
	// Summary is the short text that went into the supervisor's message.
	Summary    string    `json:"summary"`
	Recipients string    `json:"recipients"`
	Delivered  bool      `json:"delivered"`
	LastError  string    `json:"last_error"`
	CreatedAt  time.Time `json:"created_at"`
	// ResolvedAt is when somebody said the problem was handled; nil means the
	// escalation is still open. ResolvedBy is who said so -- a supervisor's
	// number, or an operator's username -- and Resolution is their own words,
	// which is what a recap quotes back.
	ResolvedAt *time.Time `json:"resolved_at"`
	ResolvedBy string     `json:"resolved_by"`
	Resolution string     `json:"resolution"`
}

// Open reports whether this escalation is still waiting on somebody.
func (e *Escalation) Open() bool { return e != nil && e.ResolvedAt == nil }

const escalationCols = `id, chat_id, device_id, chat_jid, chat_name, reason, detail, summary, recipients, delivered, last_error, created_at, resolved_at, resolved_by, resolution`

func scanEscalation(s interface{ Scan(...any) error }) (*Escalation, error) {
	var e Escalation
	var delivered int
	var created, resolved sql.NullString
	if err := s.Scan(&e.ID, &e.ChatID, &e.DeviceID, &e.ChatJID, &e.ChatName, &e.Reason,
		&e.Detail, &e.Summary, &e.Recipients, &delivered, &e.LastError, &created,
		&resolved, &e.ResolvedBy, &e.Resolution); err != nil {
		return nil, err
	}
	e.Delivered = delivered == 1
	e.CreatedAt = scanTimeValue(created)
	e.ResolvedAt = scanTime(resolved)
	return &e, nil
}

// CreateEscalation inserts the row and fills in its id and timestamp.
//
// A caller may pre-set CreatedAt — the tests do, to place rows on exact window
// boundaries — and anything else gets the current time. Either way the value
// goes through formatTime, so the fixed-width layout that makes the window
// queries below comparable as plain strings is never bypassed.
func (db *DB) CreateEscalation(ctx context.Context, e *Escalation) error {
	if e == nil {
		return errors.New("escalation: baris kosong")
	}
	ts := e.CreatedAt
	if ts.IsZero() {
		ts = time.Now()
	}
	res, err := db.ExecContext(ctx,
		`INSERT INTO escalations (chat_id, device_id, chat_jid, chat_name, reason, detail, summary, recipients, delivered, last_error, created_at)
		 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`,
		e.ChatID, e.DeviceID, e.ChatJID, e.ChatName, e.Reason, e.Detail, e.Summary,
		strings.TrimSpace(e.Recipients), boolInt(e.Delivered), e.LastError, formatTime(ts))
	if err != nil {
		return err
	}
	id, err := res.LastInsertId()
	if err != nil {
		return err
	}
	e.ID, e.CreatedAt = id, ts
	return nil
}

// MarkEscalationDelivered records the outcome of the supervisor send. The error
// text is stored even on success (as an empty string) so a retry that works
// clears the previous complaint instead of leaving it on screen.
func (db *DB) MarkEscalationDelivered(ctx context.Context, id int64, delivered bool, lastErr string) error {
	_, err := db.ExecContext(ctx,
		`UPDATE escalations SET delivered = ?, last_error = ? WHERE id = ?`, boolInt(delivered), lastErr, id)
	return err
}

// ListEscalations returns the newest escalations across every chat.
func (db *DB) ListEscalations(ctx context.Context, limit int) ([]*Escalation, error) {
	if limit <= 0 {
		limit = 50
	}
	rows, err := db.QueryContext(ctx,
		`SELECT `+escalationCols+` FROM escalations ORDER BY created_at DESC, id DESC LIMIT ?`, limit)
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	out := []*Escalation{}
	for rows.Next() {
		e, err := scanEscalation(rows)
		if err != nil {
			return nil, err
		}
		out = append(out, e)
	}
	return out, rows.Err()
}

// EscalationsForChat returns the newest escalations of one conversation. It is
// the index on (chat_id, created_at DESC) that this query exists for.
func (db *DB) EscalationsForChat(ctx context.Context, chatID int64, limit int) ([]*Escalation, error) {
	if limit <= 0 {
		limit = 20
	}
	rows, err := db.QueryContext(ctx,
		`SELECT `+escalationCols+` FROM escalations WHERE chat_id = ? ORDER BY created_at DESC, id DESC LIMIT ?`,
		chatID, limit)
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	out := []*Escalation{}
	for rows.Next() {
		e, err := scanEscalation(rows)
		if err != nil {
			return nil, err
		}
		out = append(out, e)
	}
	return out, rows.Err()
}

// LastEscalationAt reports when this chat was last escalated, or nil when it
// never was. It answers the per-chat dedupe window.
//
// MAX() over a TEXT column is a string comparison, which is only correct
// because every value went through formatTime: see the comment on tsLayout.
// A row written with Go's RFC3339Nano would sort wrong here and quietly let a
// chat escalate twice in a row.
func (db *DB) LastEscalationAt(ctx context.Context, chatID int64) (*time.Time, error) {
	var v sql.NullString
	err := db.QueryRowContext(ctx, `SELECT MAX(created_at) FROM escalations WHERE chat_id = ?`, chatID).Scan(&v)
	if errors.Is(err, sql.ErrNoRows) {
		return nil, nil
	}
	if err != nil {
		return nil, err
	}
	return scanTime(v), nil
}

// CountEscalationsSince counts rows written at or after a moment. It answers
// the gateway-wide hourly ceiling, and reads the index on created_at DESC.
func (db *DB) CountEscalationsSince(ctx context.Context, since time.Time) (int, error) {
	var n int
	err := db.QueryRowContext(ctx,
		`SELECT COUNT(*) FROM escalations WHERE created_at >= ?`, formatTime(since)).Scan(&n)
	return n, err
}

// EscalationStatus narrows a listing. The zero value ("") means every row,
// which is what the dashboard shows.
const (
	EscalationOpen     = "open"
	EscalationResolved = "resolved"
)

// ListEscalationsByStatus returns the newest escalations, optionally only the
// open or only the closed ones.
//
// It exists because "what is still waiting on me" is a different question from
// "what happened recently", and a supervisor reading WhatsApp can only act on
// the first one. The open query is served by idx_escalations_open.
func (db *DB) ListEscalationsByStatus(ctx context.Context, status string, limit int) ([]*Escalation, error) {
	if limit <= 0 {
		limit = 20
	}
	q := `SELECT ` + escalationCols + ` FROM escalations`
	switch status {
	case EscalationOpen:
		q += ` WHERE resolved_at IS NULL`
	case EscalationResolved:
		q += ` WHERE resolved_at IS NOT NULL`
	}
	q += ` ORDER BY created_at DESC, id DESC LIMIT ?`
	rows, err := db.QueryContext(ctx, q, limit)
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	out := []*Escalation{}
	for rows.Next() {
		e, err := scanEscalation(rows)
		if err != nil {
			return nil, err
		}
		out = append(out, e)
	}
	return out, rows.Err()
}

// EscalationByID loads one escalation.
func (db *DB) EscalationByID(ctx context.Context, id int64) (*Escalation, error) {
	row := db.QueryRowContext(ctx, `SELECT `+escalationCols+` FROM escalations WHERE id = ?`, id)
	e, err := scanEscalation(row)
	if errors.Is(err, sql.ErrNoRows) {
		return nil, ErrNotFound
	}
	return e, err
}

// OpenEscalationForChat returns the oldest still-open escalation of a chat, or
// nil when the chat has none.
//
// Oldest, not newest: when a chat was escalated twice, the first one is the
// problem that has been waiting longest, and closing that is what a supervisor
// saying "sudah beres" means.
func (db *DB) OpenEscalationForChat(ctx context.Context, chatID int64) (*Escalation, error) {
	row := db.QueryRowContext(ctx,
		`SELECT `+escalationCols+` FROM escalations
		 WHERE chat_id = ? AND resolved_at IS NULL ORDER BY created_at, id LIMIT 1`, chatID)
	e, err := scanEscalation(row)
	if errors.Is(err, sql.ErrNoRows) {
		return nil, nil
	}
	return e, err
}

// ResolveEscalation closes one escalation, recording who closed it and what
// they said.
//
// It is a no-op on a row that is already closed: the same supervisor message
// may be read twice (a relay that also marks it done, then a "sudah selesai"),
// and the first answer is the honest one — nobody resolved it twice.
func (db *DB) ResolveEscalation(ctx context.Context, id int64, by, note string) (bool, error) {
	res, err := db.ExecContext(ctx,
		`UPDATE escalations SET resolved_at = ?, resolved_by = ?, resolution = ?
		 WHERE id = ? AND resolved_at IS NULL`,
		now(), strings.TrimSpace(by), clampRunes(strings.TrimSpace(note), MaxResolutionLen), id)
	if err != nil {
		return false, err
	}
	n, err := res.RowsAffected()
	return n > 0, err
}

// MaxResolutionLen caps the closing note. It is a sentence, not a report: the
// conversation it came from is still in the database.
const MaxResolutionLen = 400

// CountOpenEscalations reports how many are still waiting.
func (db *DB) CountOpenEscalations(ctx context.Context) (int, error) {
	var n int
	err := db.QueryRowContext(ctx, `SELECT COUNT(*) FROM escalations WHERE resolved_at IS NULL`).Scan(&n)
	return n, err
}
