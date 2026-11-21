package store

import (
	"context"
	"strings"
)

// MessagesSince returns messages across every chat newer than an id, oldest
// first. It is the corpus the learning run reads.
//
// Unlike MessagesAfter it is not scoped to one conversation: learning is about
// the service as a whole, and a question asked in five different chats is
// exactly what makes it worth learning. The id watermark (rather than a time
// window) is what makes a run resumable and keeps it from reading the same
// week twice.
func (db *DB) MessagesSince(ctx context.Context, afterID int64, limit int) ([]*Message, error) {
	if limit <= 0 || limit > 5000 {
		limit = 600
	}
	rows, err := db.QueryContext(ctx,
		`SELECT `+msgCols+` FROM messages WHERE id > ? AND body <> '' ORDER BY id LIMIT ?`, afterID, limit)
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

// LastMessageID is the newest message id, so a first learning run can start
// from recent history instead of the very first message ever stored.
func (db *DB) LastMessageID(ctx context.Context) (int64, error) {
	var id int64
	err := db.QueryRowContext(ctx, `SELECT COALESCE(MAX(id), 0) FROM messages`).Scan(&id)
	return id, err
}

// ChatNamesFor resolves the chat names of a batch of ids in one query, so a
// learning run naming its sources does not do one lookup per chat.
func (db *DB) ChatNamesFor(ctx context.Context, ids []int64) (map[int64]string, error) {
	out := map[int64]string{}
	if len(ids) == 0 {
		return out, nil
	}
	ph := make([]string, 0, len(ids))
	args := make([]any, 0, len(ids))
	for _, id := range ids {
		ph = append(ph, "?")
		args = append(args, id)
	}
	rows, err := db.QueryContext(ctx,
		`SELECT id, name, is_group FROM chats WHERE id IN (`+strings.Join(ph, ",")+`)`, args...)
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	for rows.Next() {
		var id int64
		var name string
		var group int
		if err := rows.Scan(&id, &name, &group); err != nil {
			return nil, err
		}
		if group == 1 {
			name = "grup " + name
		}
		out[id] = name
	}
	return out, rows.Err()
}
