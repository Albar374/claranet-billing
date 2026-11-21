package store

import (
	"context"
	"database/sql"
	"errors"
	"strings"
	"time"
)

// Shipping knowledge with the application.
//
// Everything else in this table is learned: mined from conversations, reviewed
// by an operator. The billing flows are different in kind — they are not an
// observation about customers, they are how this company's own system works,
// and the assistant that answers "apa saja syarat pendaftaran" has to get them
// exactly right rather than infer them from chats. So they are written down
// once, from the billing code's own validation rules, and seeded on start.
//
// They are reference material like every other entry: the retrieval block says
// so in as many words, and the scope guard is still appended after all of it.
// A flow entry describes what the system requires; it never tells the
// assistant what it may do.

// SystemKnowledgeResult reports what one seeding pass changed, so the log line
// after a deploy says whether anything actually moved.
type SystemKnowledgeResult struct {
	Added   int
	Updated int
	Kept    int
}

// EnsureSystemKnowledge inserts the shipped entries that are missing and
// refreshes the ones nobody has touched.
//
// "Nobody has touched" is the whole design: an entry still marked as coming
// from the app and never reviewed is ours to correct, so fixing a flow in the
// code fixes it in every installation on the next start. The moment an operator
// edits or reviews it, the row stops being ours and the seeder leaves it alone
// — their correction outlives the next deploy, which is the opposite of what a
// blind upsert would do.
//
// Matching is by kind and title. Titles are the stable identity here: a flow
// keeps its name while its body gets corrected, and there is no natural key in
// this table to use instead.
func (db *DB) EnsureSystemKnowledge(ctx context.Context, entries []*Knowledge) (SystemKnowledgeResult, error) {
	var out SystemKnowledgeResult
	for _, want := range entries {
		if want == nil {
			continue
		}
		e := *want
		e.Source = KnowledgeSourceSystem
		if e.Status == "" {
			e.Status = KnowledgeApproved
		}
		if err := normalizeKnowledge(&e); err != nil {
			return out, err
		}
		cur, err := db.knowledgeByKindTitle(ctx, e.Kind, e.Title)
		if err != nil {
			return out, err
		}
		if cur == nil {
			ins := e
			if err := db.CreateKnowledge(ctx, &ins); err != nil {
				return out, err
			}
			out.Added++
			continue
		}
		// Somebody else's row now: an operator wrote it, edited it, or reviewed
		// it. Leave every field alone, including the status.
		if cur.Source != KnowledgeSourceSystem || strings.TrimSpace(cur.ReviewedBy) != "" {
			out.Kept++
			continue
		}
		if cur.Body == e.Body && cur.Category == e.Category && cur.Keywords == e.Keywords {
			out.Kept++
			continue
		}
		ts := time.Now()
		if _, err := db.ExecContext(ctx,
			`UPDATE knowledge SET body = ?, category = ?, keywords = ?, updated_at = ? WHERE id = ?`,
			e.Body, e.Category, e.Keywords, formatTime(ts), cur.ID); err != nil {
			return out, err
		}
		out.Updated++
	}
	return out, nil
}

// knowledgeByKindTitle finds one entry by its stable identity, or nil.
func (db *DB) knowledgeByKindTitle(ctx context.Context, kind, title string) (*Knowledge, error) {
	k, err := scanKnowledge(db.QueryRowContext(ctx,
		`SELECT `+knowledgeCols+` FROM knowledge WHERE kind = ? AND title = ? ORDER BY id LIMIT 1`, kind, title))
	if errors.Is(err, sql.ErrNoRows) {
		return nil, nil
	}
	if err != nil {
		return nil, err
	}
	return k, nil
}
