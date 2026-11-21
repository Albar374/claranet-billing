package store

import (
	"context"
	"database/sql"
	"errors"
	"regexp"
	"strings"
	"time"
)

// Conversation memory: what the assistant is allowed to carry from one
// conversation into the next.
//
// Two shapes, deliberately kept apart:
//
//   - chat_memory is one rolling summary per chat. It is written by a model, so
//     it is prose and may be wrong; it exists to keep the prompt small while a
//     conversation grows, not to be quoted as fact.
//   - chat_facts is a short list of key/value notes. The keys are a closed set
//     decided in the bot package, the values are capped, and an operator can
//     read and delete them one by one. This is the half that can be audited.
//
// Both are keyed by chat id, never by phone number or customer id. A chat is
// the one boundary WhatsApp itself guarantees: writing memory per customer
// would let a note taken in a group reach a private reply, which is exactly
// the leak this feature must not introduce.
const (
	// MaxChatFacts bounds the notes kept per chat. The list is read into every
	// prompt, so it is a budget, not a storage limit; past it the oldest note
	// is dropped. Twelve is more than a service conversation ever needs and
	// still costs well under a hundred tokens.
	MaxChatFacts = 12

	// MaxFactValueLen is the longest a note may be. A note is a label, not a
	// paragraph: "paket 20 Mbps", "ODP depan masjid".
	MaxFactValueLen = 160

	// MaxChatSummaryLen bounds the rolling summary. It is read on every reply,
	// so its cost is paid over and over; a summary that needs more than this
	// is a transcript, and the transcript is already in the database.
	MaxChatSummaryLen = 1500
)

// Fact sources. Operator notes survive the summariser: it may add and update
// its own notes, but it must not quietly overwrite what a human wrote.
const (
	FactSourceAI       = "ai"
	FactSourceOperator = "operator"
)

// factKeyRe is the shape of a note key, not its meaning. Which keys carry
// meaning is the bot package's contract with the model; this package only
// refuses anything that would be awkward to show in a dashboard column.
var factKeyRe = regexp.MustCompile(`^[a-z][a-z0-9_]{1,23}$`)

// ErrFactKey is returned for a key that is not a plain lowercase identifier.
var ErrFactKey = errors.New("kunci ingatan tidak valid")

// ChatMemory is the rolling summary of one conversation.
type ChatMemory struct {
	ChatID int64 `json:"chat_id"`
	// Summary is prose written by the model, in the operator's language.
	Summary string `json:"summary"`
	// UptoID is the highest messages.id already folded into Summary. Messages
	// newer than this are still in the prompt verbatim, so nothing is lost
	// between two summarisation runs.
	UptoID int64 `json:"upto_id"`
	// Turns counts how many messages have been folded in over the life of the
	// chat. It is what the dashboard shows to explain where a summary came
	// from.
	Turns   int       `json:"turns"`
	Updated time.Time `json:"updated_at"`
}

// ChatFact is one auditable note about a conversation.
type ChatFact struct {
	ChatID  int64     `json:"chat_id"`
	Key     string    `json:"key"`
	Value   string    `json:"value"`
	Source  string    `json:"source"`
	Updated time.Time `json:"updated_at"`
}

// ChatMemoryFor returns the rolling summary of a chat.
//
// A chat with no memory yet is not an error: it is a chat whose memory is
// empty, and every caller wants to read it the same way. The zero value is
// therefore returned instead of ErrNotFound.
func (db *DB) ChatMemoryFor(ctx context.Context, chatID int64) (*ChatMemory, error) {
	m := &ChatMemory{ChatID: chatID}
	var updated sql.NullString
	err := db.QueryRowContext(ctx,
		`SELECT summary, upto_id, turns, updated_at FROM chat_memory WHERE chat_id = ?`, chatID).
		Scan(&m.Summary, &m.UptoID, &m.Turns, &updated)
	if errors.Is(err, sql.ErrNoRows) {
		return m, nil
	}
	if err != nil {
		return nil, err
	}
	m.Updated = scanTimeValue(updated)
	return m, nil
}

// SaveChatMemory writes the rolling summary of a chat.
func (db *DB) SaveChatMemory(ctx context.Context, m *ChatMemory) error {
	if m == nil || m.ChatID == 0 {
		return errors.New("chat id kosong")
	}
	summary := clampRunes(strings.TrimSpace(m.Summary), MaxChatSummaryLen)
	if m.UptoID < 0 {
		m.UptoID = 0
	}
	if m.Turns < 0 {
		m.Turns = 0
	}
	_, err := db.ExecContext(ctx,
		`INSERT INTO chat_memory (chat_id, summary, upto_id, turns, updated_at) VALUES (?, ?, ?, ?, ?)
		 ON CONFLICT(chat_id) DO UPDATE SET summary = excluded.summary, upto_id = excluded.upto_id,
		   turns = excluded.turns, updated_at = excluded.updated_at`,
		m.ChatID, summary, m.UptoID, m.Turns, now())
	if err != nil {
		return err
	}
	m.Summary = summary
	return nil
}

// ChatFacts lists the notes of a chat, oldest first so the prompt reads in the
// order the assistant learned them.
func (db *DB) ChatFacts(ctx context.Context, chatID int64) ([]*ChatFact, error) {
	rows, err := db.QueryContext(ctx,
		`SELECT chat_id, key, value, source, updated_at FROM chat_facts
		 WHERE chat_id = ? ORDER BY updated_at, key`, chatID)
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	out := []*ChatFact{}
	for rows.Next() {
		f := &ChatFact{}
		var updated sql.NullString
		if err := rows.Scan(&f.ChatID, &f.Key, &f.Value, &f.Source, &updated); err != nil {
			return nil, err
		}
		f.Updated = scanTimeValue(updated)
		out = append(out, f)
	}
	return out, rows.Err()
}

// PutChatFact records or updates one note.
//
// An empty value deletes the note: that is how the summariser says "this is no
// longer true" without a second code path, and it means a stale note can
// always be cleared the same way it was written.
func (db *DB) PutChatFact(ctx context.Context, chatID int64, key, value, source string) error {
	key = strings.ToLower(strings.TrimSpace(key))
	if chatID == 0 {
		return errors.New("chat id kosong")
	}
	if !factKeyRe.MatchString(key) {
		return ErrFactKey
	}
	value = clampRunes(strings.TrimSpace(collapseSpace(value)), MaxFactValueLen)
	if value == "" {
		return db.DeleteChatFact(ctx, chatID, key)
	}
	if source != FactSourceOperator {
		source = FactSourceAI
	}
	tx, err := db.BeginTx(ctx, nil)
	if err != nil {
		return err
	}
	defer func() { _ = tx.Rollback() }()
	// An operator's note is not the summariser's to rewrite. Without this
	// clause a human correction survives until the next model run and then
	// silently turns back into what the model thought -- which is the fastest
	// way to make the whole panel untrustworthy. The operator can still hand
	// a key back to the assistant by deleting the note.
	if _, err := tx.ExecContext(ctx,
		`INSERT INTO chat_facts (chat_id, key, value, source, updated_at) VALUES (?, ?, ?, ?, ?)
		 ON CONFLICT(chat_id, key) DO UPDATE SET value = excluded.value, source = excluded.source,
		   updated_at = excluded.updated_at
		 WHERE excluded.source = 'operator' OR chat_facts.source <> 'operator'`,
		chatID, key, value, source, now()); err != nil {
		return err
	}
	// Keep the newest MaxChatFacts. The budget is enforced here rather than at
	// the caller so no writer can grow the prompt by forgetting to.
	//
	// rowid breaks the tie on updated_at: a coarse clock can stamp two notes
	// written in the same loop identically, and ordering by key instead would
	// then evict by alphabet -- dropping whichever note happens to sort last
	// rather than the one that is actually oldest.
	if _, err := tx.ExecContext(ctx,
		`DELETE FROM chat_facts WHERE chat_id = ? AND key NOT IN (
		   SELECT key FROM chat_facts WHERE chat_id = ? ORDER BY updated_at DESC, rowid DESC LIMIT ?)`,
		chatID, chatID, MaxChatFacts); err != nil {
		return err
	}
	return tx.Commit()
}

// DeleteChatFact removes one note.
func (db *DB) DeleteChatFact(ctx context.Context, chatID int64, key string) error {
	_, err := db.ExecContext(ctx, `DELETE FROM chat_facts WHERE chat_id = ? AND key = ?`,
		chatID, strings.ToLower(strings.TrimSpace(key)))
	return err
}

// ForgetChat erases everything the assistant remembers about a conversation.
//
// The messages themselves stay: this is the "lupakan" button, not a delete.
// What it removes is the derived memory, which is the part a customer would
// ask to have forgotten and the part an operator cannot correct by editing a
// transcript.
func (db *DB) ForgetChat(ctx context.Context, chatID int64) error {
	tx, err := db.BeginTx(ctx, nil)
	if err != nil {
		return err
	}
	defer func() { _ = tx.Rollback() }()
	if _, err := tx.ExecContext(ctx, `DELETE FROM chat_facts WHERE chat_id = ?`, chatID); err != nil {
		return err
	}
	if _, err := tx.ExecContext(ctx, `DELETE FROM chat_memory WHERE chat_id = ?`, chatID); err != nil {
		return err
	}
	return tx.Commit()
}

// MessagesAfter returns the messages of a chat newer than an id, oldest first.
// It is the window the summariser folds into the rolling summary.
func (db *DB) MessagesAfter(ctx context.Context, chatID, afterID int64, limit int) ([]*Message, error) {
	if limit <= 0 {
		limit = 200
	}
	rows, err := db.QueryContext(ctx,
		`SELECT `+msgCols+` FROM messages WHERE chat_id = ? AND id > ? ORDER BY id LIMIT ?`,
		chatID, afterID, limit)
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

// CountMessagesAfter counts the messages of a chat newer than an id. It is the
// cheap check that decides whether summarising is worth a model call.
func (db *DB) CountMessagesAfter(ctx context.Context, chatID, afterID int64) (int, error) {
	var n int
	err := db.QueryRowContext(ctx,
		`SELECT COUNT(*) FROM messages WHERE chat_id = ? AND id > ?`, chatID, afterID).Scan(&n)
	return n, err
}

// SearchChatMessages searches the stored bodies of ONE conversation.
//
// The chat id is a parameter and not a filter the caller may leave out, and
// there is deliberately no variant that searches every chat: this query is
// reachable from the assistant, and a search that crossed chats would hand one
// customer another customer's words. SearchMessages (operator-only, behind the
// dashboard session) is the unscoped one.
func (db *DB) SearchChatMessages(ctx context.Context, chatID int64, q string, limit int) ([]*Message, error) {
	q = strings.TrimSpace(q)
	if chatID == 0 || q == "" {
		return []*Message{}, nil
	}
	if limit <= 0 || limit > 50 {
		limit = 10
	}
	rows, err := db.QueryContext(ctx,
		`SELECT `+msgCols+` FROM messages
		 WHERE chat_id = ? AND body <> '' AND body LIKE ? ESCAPE '\' ORDER BY id DESC LIMIT ?`,
		chatID, "%"+escapeLike(q)+"%", limit)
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

// collapseSpace folds newlines and runs of blanks into single spaces, so one
// note stays one line wherever it is displayed.
func collapseSpace(s string) string { return strings.Join(strings.Fields(s), " ") }

// clampRunes cuts by runes, not bytes: cutting Indonesian text by bytes can
// leave half a character behind.
func clampRunes(s string, max int) string {
	if max <= 0 {
		return ""
	}
	r := []rune(s)
	if len(r) <= max {
		return s
	}
	return strings.TrimSpace(string(r[:max]))
}
