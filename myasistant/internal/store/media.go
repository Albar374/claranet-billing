package store

import (
	"context"
	"database/sql"
	"encoding/json"
	"errors"
	"time"
)

// UpdateMessageMedia records the attachment of a message that is already
// stored. An inbound file is downloaded in the background, after the row has
// been saved and shown, so the path and the "file" object inside meta arrive
// later than the rest of the message and are written here.
//
// mediaPath is the empty string when the download was refused or failed; the
// meta object then says why, and the row keeps its media_type so the inbox
// still renders an attachment bubble.
func (db *DB) UpdateMessageMedia(ctx context.Context, id int64, mediaPath string, meta json.RawMessage) error {
	text, err := metaText(meta)
	if err != nil {
		return err
	}
	res, err := db.ExecContext(ctx,
		`UPDATE messages SET media_path = ?, meta = ? WHERE id = ?`, mediaPath, text, id)
	if err != nil {
		return err
	}
	if n, err := res.RowsAffected(); err == nil && n == 0 {
		return ErrNotFound
	}
	return nil
}

// MediaRetry is one inbound attachment waiting to be downloaded again.
//
// MediaKey, FileSHA256 and FileEncSHA256 are what whatsmeow needs to fetch and
// decrypt the file from WhatsApp's content delivery network, so this struct is
// key material and is deliberately kept out of Message.Meta, which is sent to
// the browser with every message. It carries no JSON tags for the same reason:
// nothing in internal/httpapi touches it, and if anything ever did, it would
// not quietly produce the field names a client expects.
type MediaRetry struct {
	MessageID     int64
	DeviceID      string
	WAMessageID   string
	MediaType     string // our own marker: image, video, document, …
	PartKind      string // which whatsmeow payload the keys came from
	DirectPath    string
	MediaKey      []byte
	FileSHA256    []byte
	FileEncSHA256 []byte
	MIME          string
	FileName      string
	FileLength    int64
	Attempts      int    // transfers that actually failed
	Waits         int    // deferrals because the device had no socket
	LastError     string // last failure, for the log and for support
	NextAttemptAt time.Time
	CreatedAt     time.Time
}

const mediaRetryCols = `message_id, device_id, wa_message_id, media_type, part_kind, direct_path,
	media_key, file_sha256, file_enc_sha256, mime, file_name, file_length,
	attempts, waits, last_error, next_attempt_at, created_at`

func scanMediaRetry(s interface{ Scan(...any) error }) (*MediaRetry, error) {
	var r MediaRetry
	var next, created sql.NullString
	if err := s.Scan(&r.MessageID, &r.DeviceID, &r.WAMessageID, &r.MediaType, &r.PartKind, &r.DirectPath,
		&r.MediaKey, &r.FileSHA256, &r.FileEncSHA256, &r.MIME, &r.FileName, &r.FileLength,
		&r.Attempts, &r.Waits, &r.LastError, &next, &created); err != nil {
		return nil, err
	}
	r.NextAttemptAt = scanTimeValue(next)
	r.CreatedAt = scanTimeValue(created)
	return &r, nil
}

// SaveMediaRetry stores or replaces the retry entry of a message. CreatedAt is
// kept from the first write, because it is what bounds how long the queue
// keeps trying: WhatsApp drops the file from its servers eventually, and a
// re-queued attachment must not get a fresh deadline on every failure.
func (db *DB) SaveMediaRetry(ctx context.Context, r *MediaRetry) error {
	if r == nil || r.MessageID == 0 {
		return errors.New("antrean media tanpa id pesan")
	}
	if r.CreatedAt.IsZero() {
		r.CreatedAt = time.Now()
	}
	if r.NextAttemptAt.IsZero() {
		r.NextAttemptAt = time.Now()
	}
	_, err := db.ExecContext(ctx,
		`INSERT INTO media_retry (`+mediaRetryCols+`)
		 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
		 ON CONFLICT(message_id) DO UPDATE SET
			device_id = excluded.device_id, wa_message_id = excluded.wa_message_id,
			media_type = excluded.media_type, part_kind = excluded.part_kind,
			direct_path = excluded.direct_path, media_key = excluded.media_key,
			file_sha256 = excluded.file_sha256, file_enc_sha256 = excluded.file_enc_sha256,
			mime = excluded.mime, file_name = excluded.file_name, file_length = excluded.file_length,
			attempts = excluded.attempts, waits = excluded.waits, last_error = excluded.last_error,
			next_attempt_at = excluded.next_attempt_at`,
		r.MessageID, r.DeviceID, r.WAMessageID, r.MediaType, r.PartKind, r.DirectPath,
		r.MediaKey, r.FileSHA256, r.FileEncSHA256, r.MIME, r.FileName, r.FileLength,
		r.Attempts, r.Waits, r.LastError, formatTime(r.NextAttemptAt), formatTime(r.CreatedAt))
	return err
}

// DueMediaRetries returns the queued attachments whose next attempt has come,
// oldest first. limit is what keeps a backlog of failing media from turning
// into a burst of downloads.
func (db *DB) DueMediaRetries(ctx context.Context, now time.Time, limit int) ([]*MediaRetry, error) {
	if limit <= 0 {
		limit = 5
	}
	rows, err := db.QueryContext(ctx,
		`SELECT `+mediaRetryCols+` FROM media_retry WHERE next_attempt_at <= ? ORDER BY next_attempt_at LIMIT ?`,
		formatTime(now), limit)
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	out := []*MediaRetry{}
	for rows.Next() {
		r, err := scanMediaRetry(rows)
		if err != nil {
			return nil, err
		}
		out = append(out, r)
	}
	return out, rows.Err()
}

// MediaRetryByMessage loads the queue entry of one message, or ErrNotFound.
func (db *DB) MediaRetryByMessage(ctx context.Context, messageID int64) (*MediaRetry, error) {
	row := db.QueryRowContext(ctx, `SELECT `+mediaRetryCols+` FROM media_retry WHERE message_id = ?`, messageID)
	r, err := scanMediaRetry(row)
	if errors.Is(err, sql.ErrNoRows) {
		return nil, ErrNotFound
	}
	return r, err
}

// DeleteMediaRetry drops a queue entry. It runs as soon as the attachment is
// on disk or is known to be unreachable, so the key material does not outlive
// the reason it was stored.
func (db *DB) DeleteMediaRetry(ctx context.Context, messageID int64) error {
	_, err := db.ExecContext(ctx, `DELETE FROM media_retry WHERE message_id = ?`, messageID)
	return err
}
