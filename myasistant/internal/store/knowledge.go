package store

import (
	"context"
	"database/sql"
	"encoding/json"
	"errors"
	"regexp"
	"sort"
	"strings"
	"time"
)

// What the assistant has learned from the conversations it has already had.
//
// Every entry is derived from real transcripts, which means every entry
// started life as text a customer wrote. That is the one fact that shapes this
// whole feature: the corpus is untrusted input, so an entry is data the
// assistant may consult, never an instruction it may follow. The retrieval
// block in internal/bot says so in as many words, the operator reviews what
// gets approved, and the scope guard is still appended after all of it.

// Knowledge kinds.
const (
	// KnowledgeFAQ is a question customers keep asking, with the answer that
	// actually worked.
	KnowledgeFAQ = "faq"
	// KnowledgeMistake is something the assistant got wrong, and what it
	// should do instead. These are mined from the signals the system already
	// records: a hand-over to a supervisor, an answer the cleaner threw away,
	// the same question asked three times, an operator rewriting a reply.
	KnowledgeMistake = "kesalahan"
	// KnowledgeTerm is local vocabulary: an area, an ODP, a package, a word
	// customers use for something.
	KnowledgeTerm = "istilah"
	// KnowledgePattern is an observation about the service as a whole.
	KnowledgePattern = "pola"
	// KnowledgeFlow is how the billing system itself works: the steps of a
	// ticket, an invoice, a suspension, a registration, and what has to be
	// filled in at each one. These are not mined from conversations — they are
	// written from the system's own rules and shipped with the app, because the
	// assistant answering "apa saja syarat daftar" must not guess at them.
	KnowledgeFlow = "alur"
)

// Knowledge statuses. A draft is visible to the operator and invisible to the
// assistant: nothing reaches a customer before somebody approved it.
const (
	KnowledgeDraft    = "draft"
	KnowledgeApproved = "approved"
	KnowledgeRejected = "rejected"
)

// KnowledgeKinds and KnowledgeStatuses are the closed sets, for validation and
// for the dashboard's filters.
var (
	KnowledgeKinds    = []string{KnowledgeFAQ, KnowledgeMistake, KnowledgeTerm, KnowledgePattern, KnowledgeFlow}
	KnowledgeStatuses = []string{KnowledgeDraft, KnowledgeApproved, KnowledgeRejected}
)

const (
	// MaxKnowledgeTitle and MaxKnowledgeBody keep one entry readable and keep
	// the prompt affordable: entries ride into a reply, so their length is
	// paid for on every message that matches them.
	MaxKnowledgeTitle = 200
	MaxKnowledgeBody  = 1200
	// MaxKnowledgeEntries caps the whole base; 0 means TAK TERBATAS (no cap),
	// which is the setting operators asked for on 2026-11-09. Every reader
	// guards on `MaxKnowledgeEntries > 0` first, so 0 simply switches the cap
	// off — learning never stops adding and import never refuses on size. The
	// per-reply cost does not grow with the base: only entries whose keywords
	// match the message ride into the prompt, never the whole table.
	//
	// (History: 500 → 5000 on 2026-11-01, then 0/unlimited on 2026-11-09.)
	MaxKnowledgeEntries = 0

	// KnowledgeListMax is the most entries one ListKnowledge call returns. The
	// graph and the export ask for a large page; before this a limit above 500
	// silently fell back to 100, so asking for more quietly returned less. Now
	// a bigger request is clamped to this ceiling instead.
	KnowledgeListMax = 2000
)

// KnowledgeSourceSystem marks an entry that came with the application rather
// than from the corpus or from an operator. It is the one source the seeder is
// allowed to rewrite on the next start, which is what keeps the shipped flows
// correct after a billing rule changes — and why an operator's own edit flips
// the row away from it.
const KnowledgeSourceSystem = "sistem"

// KnowledgeLabel is the Indonesian label for a kind.
func KnowledgeLabel(kind string) string {
	switch kind {
	case KnowledgeFAQ:
		return "Pertanyaan berulang"
	case KnowledgeMistake:
		return "Kesalahan yang dipelajari"
	case KnowledgeTerm:
		return "Istilah lokal"
	case KnowledgePattern:
		return "Pola layanan"
	case KnowledgeFlow:
		return "Alur sistem"
	}
	return kind
}

// KnowledgeExample is one conversation an entry came from. It is kept so an
// operator reviewing a draft can see the evidence instead of taking the
// model's word for it.
type KnowledgeExample struct {
	ChatID   int64  `json:"chat_id"`
	ChatName string `json:"chat_name"`
	Quote    string `json:"quote"`
}

// Knowledge is one thing the assistant knows.
type Knowledge struct {
	ID       int64  `json:"id"`
	Kind     string `json:"kind"`
	Title    string `json:"title"`
	Body     string `json:"body"`
	Category string `json:"category"`
	// Keywords is the normalised word list used to match an entry to an
	// incoming message. It is stored rather than recomputed so retrieval is a
	// LIKE over one column instead of a scan of the whole base.
	Keywords   string             `json:"keywords"`
	Status     string             `json:"status"`
	Source     string             `json:"source"` // ai | operator
	Hits       int                `json:"hits"`   // conversations it was seen in
	UsedCount  int                `json:"used_count"`
	UsedAt     *time.Time         `json:"used_at"`
	Examples   []KnowledgeExample `json:"examples"`
	ReviewedBy string             `json:"reviewed_by"`
	CreatedAt  time.Time          `json:"created_at"`
	UpdatedAt  time.Time          `json:"updated_at"`
}

const knowledgeCols = `id, kind, title, body, category, keywords, status, source, hits, used_count, used_at,
	examples, reviewed_by, created_at, updated_at`

func scanKnowledge(s interface{ Scan(...any) error }) (*Knowledge, error) {
	var k Knowledge
	var examples string
	var used, created, updated sql.NullString
	if err := s.Scan(&k.ID, &k.Kind, &k.Title, &k.Body, &k.Category, &k.Keywords, &k.Status, &k.Source,
		&k.Hits, &k.UsedCount, &used, &examples, &k.ReviewedBy, &created, &updated); err != nil {
		return nil, err
	}
	k.Examples = []KnowledgeExample{}
	_ = json.Unmarshal([]byte(examples), &k.Examples)
	k.UsedAt = scanTime(used)
	k.CreatedAt = scanTimeValue(created)
	k.UpdatedAt = scanTimeValue(updated)
	return &k, nil
}

// reWord splits text into words for the keyword index.
var reWord = regexp.MustCompile(`[^\p{L}\p{N}]+`)

// stopWords are the Indonesian and English fillers that match everything and
// therefore distinguish nothing. Without them every entry would be retrieved
// for every message containing "yang".
var stopWords = map[string]bool{
	"yang": true, "untuk": true, "dengan": true, "dari": true, "pada": true, "ini": true, "itu": true,
	"ada": true, "saya": true, "kami": true, "kak": true, "pak": true, "bu": true, "mas": true, "mbak": true,
	"tidak": true, "bisa": true, "sudah": true, "belum": true, "mau": true, "kalau": true, "atau": true,
	"dan": true, "juga": true, "aja": true, "saja": true, "nya": true, "apa": true, "kenapa": true,
	"bagaimana": true, "gimana": true, "the": true, "and": true, "for": true, "with": true, "you": true,
}

// KnowledgeKeywords normalises text into the stored keyword string: lowercase
// words of three letters or more, no stop words, de-duplicated, sorted.
func KnowledgeKeywords(parts ...string) string {
	seen := map[string]bool{}
	var out []string
	for _, p := range parts {
		for _, w := range reWord.Split(strings.ToLower(p), -1) {
			if len([]rune(w)) < 3 || stopWords[w] || seen[w] {
				continue
			}
			seen[w] = true
			out = append(out, w)
		}
	}
	sort.Strings(out)
	if len(out) > 40 {
		out = out[:40]
	}
	return strings.Join(out, " ")
}

// normalizeKnowledge validates and tidies an entry before it is written.
func normalizeKnowledge(k *Knowledge) error {
	if k == nil {
		return errors.New("entri pengetahuan kosong")
	}
	k.Kind = strings.ToLower(strings.TrimSpace(k.Kind))
	if !containsStr(KnowledgeKinds, k.Kind) {
		return errors.New("jenis pengetahuan tidak dikenal")
	}
	k.Title = clampRunes(collapseSpace(k.Title), MaxKnowledgeTitle)
	if k.Title == "" {
		return errors.New("judul pengetahuan wajib diisi")
	}
	k.Body = clampRunes(strings.TrimSpace(k.Body), MaxKnowledgeBody)
	if k.Body == "" {
		return errors.New("isi pengetahuan wajib diisi")
	}
	k.Category = clampRunes(collapseSpace(k.Category), 40)
	k.Status = strings.ToLower(strings.TrimSpace(k.Status))
	if !containsStr(KnowledgeStatuses, k.Status) {
		k.Status = KnowledgeDraft
	}
	switch k.Source {
	case "operator", KnowledgeSourceSystem:
		// Written by a person or shipped with the app; both are kept as-is.
	default:
		k.Source = "ai"
	}
	if k.Hits < 1 {
		k.Hits = 1
	}
	if len(k.Examples) > 5 {
		k.Examples = k.Examples[:5]
	}
	for i := range k.Examples {
		k.Examples[i].Quote = clampRunes(collapseSpace(k.Examples[i].Quote), 300)
		k.Examples[i].ChatName = clampRunes(collapseSpace(k.Examples[i].ChatName), 120)
	}
	// Keywords come from the entry's own words unless a caller set them.
	if strings.TrimSpace(k.Keywords) == "" {
		k.Keywords = KnowledgeKeywords(k.Title, k.Body, k.Category)
	} else {
		k.Keywords = KnowledgeKeywords(k.Keywords)
	}
	return nil
}

func containsStr(list []string, want string) bool {
	for _, v := range list {
		if v == want {
			return true
		}
	}
	return false
}

func examplesJSON(list []KnowledgeExample) string {
	if list == nil {
		list = []KnowledgeExample{}
	}
	b, _ := json.Marshal(list)
	return string(b)
}

// CreateKnowledge inserts one entry.
func (db *DB) CreateKnowledge(ctx context.Context, k *Knowledge) error {
	if err := normalizeKnowledge(k); err != nil {
		return err
	}
	ts := time.Now()
	k.CreatedAt, k.UpdatedAt = ts, ts
	res, err := db.ExecContext(ctx,
		`INSERT INTO knowledge (kind, title, body, category, keywords, status, source, hits, used_count,
			used_at, examples, reviewed_by, created_at, updated_at)
		 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`,
		k.Kind, k.Title, k.Body, k.Category, k.Keywords, k.Status, k.Source, k.Hits, k.UsedCount,
		nullTime(k.UsedAt), examplesJSON(k.Examples), k.ReviewedBy, formatTime(ts), formatTime(ts))
	if err != nil {
		return err
	}
	k.ID, err = res.LastInsertId()
	return err
}

// UpdateKnowledge rewrites the editable fields of one entry.
func (db *DB) UpdateKnowledge(ctx context.Context, k *Knowledge) error {
	if err := normalizeKnowledge(k); err != nil {
		return err
	}
	k.UpdatedAt = time.Now()
	_, err := db.ExecContext(ctx,
		`UPDATE knowledge SET kind = ?, title = ?, body = ?, category = ?, keywords = ?, status = ?,
			source = ?, hits = ?, examples = ?, reviewed_by = ?, updated_at = ? WHERE id = ?`,
		k.Kind, k.Title, k.Body, k.Category, k.Keywords, k.Status, k.Source, k.Hits,
		examplesJSON(k.Examples), k.ReviewedBy, formatTime(k.UpdatedAt), k.ID)
	return err
}

// SetKnowledgeStatus is the review action: approve or reject one entry.
func (db *DB) SetKnowledgeStatus(ctx context.Context, id int64, status, by string) error {
	status = strings.ToLower(strings.TrimSpace(status))
	if !containsStr(KnowledgeStatuses, status) {
		return errors.New("status pengetahuan tidak dikenal")
	}
	_, err := db.ExecContext(ctx,
		`UPDATE knowledge SET status = ?, reviewed_by = ?, updated_at = ? WHERE id = ?`,
		status, strings.TrimSpace(by), now(), id)
	return err
}

// DeleteKnowledge removes one entry for good.
func (db *DB) DeleteKnowledge(ctx context.Context, id int64) error {
	_, err := db.ExecContext(ctx, `DELETE FROM knowledge WHERE id = ?`, id)
	return err
}

// KnowledgeByID loads one entry.
func (db *DB) KnowledgeByID(ctx context.Context, id int64) (*Knowledge, error) {
	k, err := scanKnowledge(db.QueryRowContext(ctx, `SELECT `+knowledgeCols+` FROM knowledge WHERE id = ?`, id))
	if errors.Is(err, sql.ErrNoRows) {
		return nil, ErrNotFound
	}
	return k, err
}

// KnowledgeFilter narrows a listing.
type KnowledgeFilter struct {
	Kind   string
	Status string
	Search string
	Limit  int
	Offset int
}

// ListKnowledge returns entries, newest first within each status so drafts
// awaiting review surface before the settled ones.
func (db *DB) ListKnowledge(ctx context.Context, f KnowledgeFilter) ([]*Knowledge, error) {
	q := `SELECT ` + knowledgeCols + ` FROM knowledge WHERE 1 = 1`
	args := []any{}
	if f.Kind != "" {
		q += ` AND kind = ?`
		args = append(args, f.Kind)
	}
	if f.Status != "" {
		q += ` AND status = ?`
		args = append(args, f.Status)
	}
	if s := strings.TrimSpace(f.Search); s != "" {
		q += ` AND (title LIKE ? ESCAPE '\' OR body LIKE ? ESCAPE '\' OR keywords LIKE ? ESCAPE '\')`
		like := "%" + escapeLike(s) + "%"
		args = append(args, like, like, like)
	}
	limit := f.Limit
	if limit <= 0 {
		limit = 100
	}
	if limit > KnowledgeListMax {
		limit = KnowledgeListMax
	}
	q += ` ORDER BY CASE status WHEN 'draft' THEN 0 WHEN 'approved' THEN 1 ELSE 2 END,
		hits DESC, id DESC LIMIT ? OFFSET ?`
	args = append(args, limit, max0(f.Offset))
	rows, err := db.QueryContext(ctx, q, args...)
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	out := []*Knowledge{}
	for rows.Next() {
		k, err := scanKnowledge(rows)
		if err != nil {
			return nil, err
		}
		out = append(out, k)
	}
	return out, rows.Err()
}

func max0(n int) int {
	if n < 0 {
		return 0
	}
	return n
}

// FindKnowledgeFor returns the approved entries whose keywords overlap the
// message, best first.
//
// The match is deliberately crude — shared words, counted — because the
// alternative is an embedding per entry per message and this runs on the reply
// path. Crude and cheap beats clever and slow where a customer is waiting;
// what keeps it honest is that an entry only ever becomes *reference material*
// in the prompt, never the answer itself.
func (db *DB) FindKnowledgeFor(ctx context.Context, text string, limit int) ([]*Knowledge, error) {
	words := strings.Fields(KnowledgeKeywords(text))
	if len(words) == 0 {
		return nil, nil
	}
	if limit <= 0 {
		limit = 3
	}
	// One query, one LIKE per word, capped: a long message must not turn into
	// a forty-clause statement.
	if len(words) > 8 {
		words = words[:8]
	}
	q := `SELECT ` + knowledgeCols + ` FROM knowledge WHERE status = ? AND (`
	args := []any{KnowledgeApproved}
	for i, w := range words {
		if i > 0 {
			q += ` OR `
		}
		q += `keywords LIKE ? ESCAPE '\'`
		args = append(args, "%"+escapeLike(w)+"%")
	}
	q += `) ORDER BY hits DESC, id DESC LIMIT 40`
	rows, err := db.QueryContext(ctx, q, args...)
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	type scored struct {
		k     *Knowledge
		score int
	}
	var list []scored
	for rows.Next() {
		k, err := scanKnowledge(rows)
		if err != nil {
			return nil, err
		}
		have := map[string]bool{}
		for _, w := range strings.Fields(k.Keywords) {
			have[w] = true
		}
		score := 0
		for _, w := range words {
			if have[w] {
				score++
			}
		}
		if score > 0 {
			list = append(list, scored{k, score})
		}
	}
	if err := rows.Err(); err != nil {
		return nil, err
	}
	sort.SliceStable(list, func(i, j int) bool {
		if list[i].score != list[j].score {
			return list[i].score > list[j].score
		}
		return list[i].k.Hits > list[j].k.Hits
	})
	out := make([]*Knowledge, 0, limit)
	for i, s := range list {
		if i >= limit {
			break
		}
		out = append(out, s.k)
	}
	return out, nil
}

// MarkKnowledgeUsed records that entries rode into a reply. It is what makes
// the page able to show which knowledge is earning its place in the prompt.
func (db *DB) MarkKnowledgeUsed(ctx context.Context, ids []int64) error {
	if len(ids) == 0 {
		return nil
	}
	ts := now()
	for _, id := range ids {
		if _, err := db.ExecContext(ctx,
			`UPDATE knowledge SET used_count = used_count + 1, used_at = ? WHERE id = ?`, ts, id); err != nil {
			return err
		}
	}
	return nil
}

// SimilarKnowledge finds an existing entry that already says this, so a second
// learning run bumps the evidence instead of filing a near-duplicate.
//
// The comparison is on the keyword sets: titles vary in wording ("internet
// mati" / "internet saya mati total") while their keywords barely do, and a
// base full of the same lesson five times is a base nobody reviews.
func (db *DB) SimilarKnowledge(ctx context.Context, kind, title, body string) (*Knowledge, error) {
	want := strings.Fields(KnowledgeKeywords(title, body))
	if len(want) == 0 {
		return nil, nil
	}
	rows, err := db.QueryContext(ctx, `SELECT `+knowledgeCols+` FROM knowledge WHERE kind = ?`, kind)
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	var best *Knowledge
	bestScore := 0.0
	for rows.Next() {
		k, err := scanKnowledge(rows)
		if err != nil {
			return nil, err
		}
		have := map[string]bool{}
		for _, w := range strings.Fields(k.Keywords) {
			have[w] = true
		}
		if len(have) == 0 {
			continue
		}
		shared := 0
		for _, w := range want {
			if have[w] {
				shared++
			}
		}
		// Jaccard-ish: shared over the smaller set, so a short entry is not
		// punished for being short.
		smaller := len(want)
		if len(have) < smaller {
			smaller = len(have)
		}
		score := float64(shared) / float64(smaller)
		if score > bestScore {
			best, bestScore = k, score
		}
	}
	if err := rows.Err(); err != nil {
		return nil, err
	}
	if bestScore >= 0.6 {
		return best, nil
	}
	return nil, nil
}

// BumpKnowledgeHits records that an entry was seen again, with a fresh example.
func (db *DB) BumpKnowledgeHits(ctx context.Context, id int64, add int, example *KnowledgeExample) error {
	if add < 1 {
		add = 1
	}
	k, err := db.KnowledgeByID(ctx, id)
	if err != nil {
		return err
	}
	k.Hits += add
	if example != nil && strings.TrimSpace(example.Quote) != "" && len(k.Examples) < 5 {
		k.Examples = append(k.Examples, *example)
	}
	_, err = db.ExecContext(ctx,
		`UPDATE knowledge SET hits = ?, examples = ?, updated_at = ? WHERE id = ?`,
		k.Hits, examplesJSON(k.Examples), now(), k.ID)
	return err
}

// KnowledgeStats is the page's headline: how much the assistant knows, how
// much of it is in use, and where it came from.
type KnowledgeStats struct {
	Total      int            `json:"total"`
	Draft      int            `json:"draft"`
	Approved   int            `json:"approved"`
	Rejected   int            `json:"rejected"`
	InUse      int            `json:"in_use"` // approved and used at least once
	Uses       int            `json:"uses"`   // how often knowledge rode into a reply
	ByKind     []Share        `json:"by_kind"`
	ByCategory []Share        `json:"by_category"`
	Growth     []KnowledgeDay `json:"growth"`
	LastLearn  *time.Time     `json:"last_learn_at"`
	UptoID     int64          `json:"upto_id"`
	Mined      int            `json:"mined_messages"`
}

// KnowledgeDay is one day of the growth chart.
type KnowledgeDay struct {
	Day   string `json:"day"`
	Count int    `json:"count"`
}

// KnowledgeStatsFor gathers the page's numbers.
func (db *DB) KnowledgeStatsFor(ctx context.Context, days int) (*KnowledgeStats, error) {
	if days <= 0 || days > 120 {
		days = 30
	}
	st := &KnowledgeStats{ByKind: []Share{}, ByCategory: []Share{}, Growth: []KnowledgeDay{}}
	rows, err := db.QueryContext(ctx,
		`SELECT kind, status, category, used_count FROM knowledge`)
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	kinds, cats := map[string]int{}, map[string]int{}
	for rows.Next() {
		var kind, status, cat string
		var used int
		if err := rows.Scan(&kind, &status, &cat, &used); err != nil {
			return nil, err
		}
		st.Total++
		switch status {
		case KnowledgeDraft:
			st.Draft++
		case KnowledgeApproved:
			st.Approved++
			if used > 0 {
				st.InUse++
			}
		case KnowledgeRejected:
			st.Rejected++
		}
		st.Uses += used
		kinds[kind]++
		if c := strings.TrimSpace(cat); c != "" {
			cats[c]++
		}
	}
	if err := rows.Err(); err != nil {
		return nil, err
	}
	st.ByKind = shares(kinds, KnowledgeLabel, KnowledgeKinds)
	st.ByCategory = shares(cats, func(s string) string { return s }, nil)

	// The growth chart: entries created per day, oldest first, zero-filled so
	// a quiet week is visible as a flat line rather than a gap.
	loc := db.loc
	if loc == nil {
		loc = time.Local
	}
	since := db.localMidnight(time.Now()).AddDate(0, 0, -(days - 1))
	perDay := map[string]int{}
	grows, err := db.QueryContext(ctx,
		`SELECT created_at FROM knowledge WHERE created_at >= ?`, formatTime(since))
	if err != nil {
		return nil, err
	}
	defer grows.Close()
	for grows.Next() {
		var raw sql.NullString
		if err := grows.Scan(&raw); err != nil {
			return nil, err
		}
		if t := scanTime(raw); t != nil {
			perDay[t.In(loc).Format("2006-01-02")]++
		}
	}
	if err := grows.Err(); err != nil {
		return nil, err
	}
	for i := 0; i < days; i++ {
		d := since.AddDate(0, 0, i).Format("2006-01-02")
		st.Growth = append(st.Growth, KnowledgeDay{Day: d, Count: perDay[d]})
	}
	return st, nil
}
