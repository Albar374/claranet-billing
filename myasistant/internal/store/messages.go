package store

import (
	"context"
	"database/sql"
	"encoding/json"
	"errors"
	"fmt"
	"strings"
	"time"
)

const msgCols = `id, device_id, chat_id, chat_jid, wa_message_id, sender_jid, sender_name, from_me, body, media_type, media_path, source, status, timestamp, created_at, meta, edited_at`

func scanMessage(s interface{ Scan(...any) error }) (*Message, error) {
	var m Message
	var ts, created, meta, edited sql.NullString
	var fromMe int
	if err := s.Scan(&m.ID, &m.DeviceID, &m.ChatID, &m.ChatJID, &m.WAMessageID, &m.SenderJID, &m.SenderName,
		&fromMe, &m.Body, &m.MediaType, &m.MediaPath, &m.Source, &m.Status, &ts, &created, &meta, &edited); err != nil {
		return nil, err
	}
	m.FromMe = fromMe == 1
	m.Timestamp = scanTimeValue(ts)
	m.CreatedAt = scanTimeValue(created)
	// The column is TEXT and defaults to the empty string. Leaving Meta nil for
	// it keeps the key out of the JSON instead of emitting a bare null.
	if raw := strings.TrimSpace(meta.String); meta.Valid && raw != "" && raw != "null" {
		m.Meta = json.RawMessage(raw)
	}
	m.EditedAt = scanTime(edited)
	return &m, nil
}

// metaText normalises a message meta payload for its TEXT column. Nothing at
// all is stored as the empty string so it scans back as nil, and anything else
// has to be a JSON object: an array or a bare scalar would break every reader
// that expects to index the result by key.
func metaText(raw json.RawMessage) (string, error) {
	text := strings.TrimSpace(string(raw))
	if text == "" || text == "null" {
		return "", nil
	}
	var probe map[string]any
	if err := json.Unmarshal([]byte(text), &probe); err != nil {
		return "", fmt.Errorf("meta pesan harus berupa objek JSON: %w", err)
	}
	return text, nil
}

// chatPreview renders the one-line summary shown in the chat list.
func chatPreview(body, mediaType string) string {
	preview := body
	if preview == "" && mediaType != "" {
		preview = "[" + mediaType + "]"
	}
	if len([]rune(preview)) > 120 {
		preview = string([]rune(preview)[:120]) + "…"
	}
	return preview
}

// SaveMessage persists a message and refreshes the chat summary. Duplicate
// WhatsApp IDs are ignored so retries stay idempotent.
func (db *DB) SaveMessage(ctx context.Context, m *Message) error {
	if m.Timestamp.IsZero() {
		m.Timestamp = time.Now()
	}
	meta, err := metaText(m.Meta)
	if err != nil {
		return err
	}
	res, err := db.ExecContext(ctx,
		`INSERT INTO messages (device_id, chat_id, chat_jid, wa_message_id, sender_jid, sender_name, from_me, body, media_type, media_path, source, status, timestamp, created_at, meta, edited_at)
		 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`,
		m.DeviceID, m.ChatID, m.ChatJID, m.WAMessageID, m.SenderJID, m.SenderName, boolInt(m.FromMe),
		m.Body, m.MediaType, m.MediaPath, m.Source, m.Status, formatTime(m.Timestamp), now(), meta, nullTime(m.EditedAt))
	if err != nil {
		if strings.Contains(err.Error(), "UNIQUE") && m.WAMessageID != "" {
			return ErrDuplicate
		}
		return err
	}
	m.ID, _ = res.LastInsertId()

	preview := chatPreview(m.Body, m.MediaType)
	unread := 0
	if !m.FromMe {
		unread = 1
	}
	_, err = db.ExecContext(ctx,
		`UPDATE chats SET last_preview = ?, last_message_at = ?, unread = unread + ? WHERE id = ?`,
		preview, formatTime(m.Timestamp), unread, m.ChatID)
	return err
}

// SaveHistoryMessage persists a message replayed from a WhatsApp history
// sync. Unlike SaveMessage it never raises the unread badge, and it only moves
// the chat preview forward when the replayed row is newer than what the chat
// already shows: the replay is the past catching up, not news.
func (db *DB) SaveHistoryMessage(ctx context.Context, m *Message) error {
	if m.Timestamp.IsZero() {
		m.Timestamp = time.Now()
	}
	meta, err := metaText(m.Meta)
	if err != nil {
		return err
	}
	res, err := db.ExecContext(ctx,
		`INSERT INTO messages (device_id, chat_id, chat_jid, wa_message_id, sender_jid, sender_name, from_me, body, media_type, media_path, source, status, timestamp, created_at, meta, edited_at)
		 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`,
		m.DeviceID, m.ChatID, m.ChatJID, m.WAMessageID, m.SenderJID, m.SenderName, boolInt(m.FromMe),
		m.Body, m.MediaType, m.MediaPath, m.Source, m.Status, formatTime(m.Timestamp), now(), meta, nullTime(m.EditedAt))
	if err != nil {
		if strings.Contains(err.Error(), "UNIQUE") && m.WAMessageID != "" {
			return ErrDuplicate
		}
		return err
	}
	m.ID, _ = res.LastInsertId()
	ts := formatTime(m.Timestamp)
	_, err = db.ExecContext(ctx,
		`UPDATE chats SET last_preview = ?, last_message_at = ? WHERE id = ? AND (last_message_at IS NULL OR last_message_at < ?)`,
		chatPreview(m.Body, m.MediaType), ts, m.ChatID, ts)
	return err
}

// ErrDuplicate signals that the WhatsApp message was already stored.
var ErrDuplicate = errors.New("duplicate message")

// ListMessages returns a page of a conversation, oldest first.
func (db *DB) ListMessages(ctx context.Context, chatID int64, limit int, beforeID int64) ([]*Message, error) {
	if limit <= 0 {
		limit = 60
	}
	q := `SELECT ` + msgCols + ` FROM messages WHERE chat_id = ?`
	args := []any{chatID}
	if beforeID > 0 {
		q += ` AND id < ?`
		args = append(args, beforeID)
	}
	q += ` ORDER BY id DESC LIMIT ?`
	args = append(args, limit)

	rows, err := db.QueryContext(ctx, q, args...)
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	out := []*Message{}
	for rows.Next() {
		m, err := scanMessage(rows)
		if err != nil {
			return nil, err
		}
		out = append(out, m)
	}
	if err := rows.Err(); err != nil {
		return nil, err
	}
	for i, j := 0, len(out)-1; i < j; i, j = i+1, j-1 {
		out[i], out[j] = out[j], out[i]
	}
	return out, nil
}

// MessagesInWindow returns every message of a chat inside a time range.
func (db *DB) MessagesInWindow(ctx context.Context, deviceID, chatJID string, from, to time.Time) ([]*Message, error) {
	rows, err := db.QueryContext(ctx,
		`SELECT `+msgCols+` FROM messages WHERE device_id = ? AND chat_jid = ? AND timestamp >= ? AND timestamp <= ? ORDER BY timestamp`,
		deviceID, chatJID, formatTime(from), formatTime(to))
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	out := []*Message{}
	for rows.Next() {
		m, err := scanMessage(rows)
		if err != nil {
			return nil, err
		}
		out = append(out, m)
	}
	return out, rows.Err()
}

// RecentContext returns the newest messages of a chat for AI prompting.
func (db *DB) RecentContext(ctx context.Context, chatID int64, limit int) ([]*Message, error) {
	return db.ListMessages(ctx, chatID, limit, 0)
}

// UpdateMessageStatus records delivery progress for an outgoing message.
func (db *DB) UpdateMessageStatus(ctx context.Context, deviceID, waID, status string) error {
	_, err := db.ExecContext(ctx, `UPDATE messages SET status = ? WHERE device_id = ? AND wa_message_id = ?`, status, deviceID, waID)
	return err
}

// SearchMessages does a substring search across stored message bodies.
func (db *DB) SearchMessages(ctx context.Context, q string, limit int) ([]*Message, error) {
	if limit <= 0 {
		limit = 50
	}
	rows, err := db.QueryContext(ctx,
		`SELECT `+msgCols+` FROM messages WHERE body LIKE ? ORDER BY id DESC LIMIT ?`, "%"+q+"%", limit)
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	out := []*Message{}
	for rows.Next() {
		m, err := scanMessage(rows)
		if err != nil {
			return nil, err
		}
		out = append(out, m)
	}
	return out, rows.Err()
}

// MessageByID loads a single message row. The dashboard needs it before it can
// forward or edit a message, because both rebuild their payload from the row
// rather than from a cached copy in the browser.
func (db *DB) MessageByID(ctx context.Context, id int64) (*Message, error) {
	row := db.QueryRowContext(ctx, `SELECT `+msgCols+` FROM messages WHERE id = ?`, id)
	m, err := scanMessage(row)
	if errors.Is(err, sql.ErrNoRows) {
		return nil, ErrNotFound
	}
	return m, err
}

// MessageByWAID looks a message up by the id WhatsApp gave it. Inbound edits
// and receipts only carry that id, never our own primary key.
func (db *DB) MessageByWAID(ctx context.Context, deviceID, waID string) (*Message, error) {
	if strings.TrimSpace(waID) == "" {
		return nil, ErrNotFound
	}
	row := db.QueryRowContext(ctx,
		`SELECT `+msgCols+` FROM messages WHERE device_id = ? AND wa_message_id = ?`, deviceID, waID)
	m, err := scanMessage(row)
	if errors.Is(err, sql.ErrNoRows) {
		return nil, ErrNotFound
	}
	return m, err
}

// UpdateMessageBody rewrites the text of an existing message and stamps it as
// edited. An edit never creates a second row, so the chat list would keep
// showing the old text: when the edited message is the latest one in its chat
// the preview is refreshed too, and left untouched otherwise.
func (db *DB) UpdateMessageBody(ctx context.Context, id int64, body string, editedAt time.Time) error {
	if editedAt.IsZero() {
		editedAt = time.Now()
	}
	res, err := db.ExecContext(ctx,
		`UPDATE messages SET body = ?, edited_at = ? WHERE id = ?`, body, formatTime(editedAt), id)
	if err != nil {
		return err
	}
	if n, err := res.RowsAffected(); err == nil && n == 0 {
		return ErrNotFound
	}

	var chatID int64
	var mediaType string
	var latest int64
	err = db.QueryRowContext(ctx, `SELECT chat_id, media_type FROM messages WHERE id = ?`, id).Scan(&chatID, &mediaType)
	if err != nil {
		return err
	}
	err = db.QueryRowContext(ctx,
		`SELECT id FROM messages WHERE chat_id = ? ORDER BY timestamp DESC, id DESC LIMIT 1`, chatID).Scan(&latest)
	if err != nil {
		if errors.Is(err, sql.ErrNoRows) {
			return nil
		}
		return err
	}
	if latest != id {
		return nil
	}
	_, err = db.ExecContext(ctx,
		`UPDATE chats SET last_preview = ? WHERE id = ?`, chatPreview(body, mediaType), chatID)
	return err
}

// UpdateMessageBodyByWAID is UpdateMessageBody addressed the way WhatsApp
// addresses an edit: by device and the original message id. The row keeps its
// original wa_message_id, because the edit stanza carries a brand new id that
// no other event will ever refer to.
func (db *DB) UpdateMessageBodyByWAID(ctx context.Context, deviceID, waID, body string, editedAt time.Time) error {
	if strings.TrimSpace(waID) == "" {
		return ErrNotFound
	}
	var id int64
	err := db.QueryRowContext(ctx,
		`SELECT id FROM messages WHERE device_id = ? AND wa_message_id = ?`, deviceID, waID).Scan(&id)
	if errors.Is(err, sql.ErrNoRows) {
		return ErrNotFound
	}
	if err != nil {
		return err
	}
	return db.UpdateMessageBody(ctx, id, body, editedAt)
}
