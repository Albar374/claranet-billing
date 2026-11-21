package httpapi

import (
	"bytes"
	"encoding/csv"
	"encoding/json"
	"errors"
	"io"
	"net/http"
	"strconv"
	"strings"
	"time"

	"github.com/ragil/myasistant/internal/bot"
	"github.com/ragil/myasistant/internal/store"
)

const (
	// maxKnowledgeImportBytes bounds an uploaded import file. A full export of
	// the base is a few MiB of text, so 16 MiB is generous without letting a
	// stray upload exhaust memory.
	maxKnowledgeImportBytes = 16 << 20
	// maxKnowledgeImportItems caps entries in ONE import request. This is a
	// per-upload safety bound (so a stray multi-hundred-MB file can't stall the
	// server), independent of the whole-base cap — the base itself is unlimited
	// (store.MaxKnowledgeEntries == 0). A bigger corpus imports over a few files.
	maxKnowledgeImportItems = 100000
)

// The Knowledge page: what the assistant has learned from the conversations it
// has already had, and the review queue that decides what it may use.
//
// Approving an entry is the one action here that changes what a customer
// hears, so it is a deliberate click rather than a side effect of learning.

func (s *Server) pageKnowledge(w http.ResponseWriter, r *http.Request) {
	s.renderPage(w, r, "knowledge", "Knowledge", map[string]any{})
}

// apiKnowledgeStats answers GET /api/knowledge/stats: the page's headline
// numbers, the shares behind the charts, and the growth line.
func (s *Server) apiKnowledgeStats(w http.ResponseWriter, r *http.Request) {
	days := 30
	if n, err := strconv.Atoi(strings.TrimSpace(r.URL.Query().Get("days"))); err == nil && n > 0 && n <= 120 {
		days = n
	}
	st, err := s.db.KnowledgeStatsFor(r.Context(), days)
	if err != nil {
		s.fail(w, r, err, "gagal memuat ringkasan pengetahuan")
		return
	}
	ctx := r.Context()
	if raw := strings.TrimSpace(s.db.GetSetting(ctx, "knowledge.last_learn_at", "")); raw != "" {
		if t, err := time.Parse(time.RFC3339, raw); err == nil {
			st.LastLearn = &t
		}
	}
	if n, err := strconv.ParseInt(strings.TrimSpace(s.db.GetSetting(ctx, "knowledge.upto_id", "0")), 10, 64); err == nil {
		st.UptoID = n
	}
	if n, err := strconv.Atoi(strings.TrimSpace(s.db.GetSetting(ctx, "knowledge.mined_total", "0"))); err == nil {
		st.Mined = n
	}
	auto := s.db.GetSetting(ctx, "knowledge.auto", "true") != "false"
	every := bot.LearnIntervalHours(ctx, s.db)
	// When the next automatic run falls due. Computed from the same two values
	// the scheduler uses, so shortening the period moves this immediately
	// instead of after the next run — an operator who sets "every 6 hours"
	// wants to see that it took.
	var next *time.Time
	if auto && st.LastLearn != nil {
		t := st.LastLearn.Add(time.Duration(every) * time.Hour)
		next = &t
	}
	writeJSON(w, http.StatusOK, map[string]any{
		"stats": st,
		// The switches and the period the page shows, so an operator can see
		// at a glance whether the bot is still learning, how often, and
		// whether it is allowed to use what it learned.
		"auto":           auto,
		"autoapprove":    s.db.GetSetting(ctx, "knowledge.autoapprove", "false") == "true",
		"use":            s.db.GetSetting(ctx, "knowledge.use_in_reply", "true") != "false",
		"interval_hours": every,
		"interval_min":   bot.LearnIntervalMinHours,
		"interval_max":   bot.LearnIntervalMaxHours,
		// nil means "due now": nothing has run yet, or the period has already
		// elapsed and the next tick will pick it up.
		"next_learn":  next,
		"kinds":       store.KnowledgeKinds,
		"max_entries": store.MaxKnowledgeEntries,
	})
}

// apiListKnowledge answers GET /api/knowledge.
func (s *Server) apiListKnowledge(w http.ResponseWriter, r *http.Request) {
	q := r.URL.Query()
	f := store.KnowledgeFilter{
		Kind:   strings.ToLower(strings.TrimSpace(q.Get("kind"))),
		Status: strings.ToLower(strings.TrimSpace(q.Get("status"))),
		Search: strings.TrimSpace(q.Get("q")),
	}
	if n, err := strconv.Atoi(q.Get("limit")); err == nil {
		f.Limit = n
	}
	if n, err := strconv.Atoi(q.Get("offset")); err == nil {
		f.Offset = n
	}
	rows, err := s.db.ListKnowledge(r.Context(), f)
	if err != nil {
		s.fail(w, r, err, "gagal memuat pengetahuan")
		return
	}
	writeJSON(w, http.StatusOK, rows)
}

// knowledgeRequest is the body of a create or an edit. An operator may write
// an entry by hand: the base is the assistant's, but the operator owns it.
type knowledgeRequest struct {
	Kind     *string `json:"kind"`
	Title    *string `json:"title"`
	Body     *string `json:"body"`
	Category *string `json:"category"`
	Status   *string `json:"status"`
}

func (req knowledgeRequest) apply(k *store.Knowledge) {
	set := func(dst *string, src *string) {
		if src != nil {
			*dst = strings.TrimSpace(*src)
		}
	}
	set(&k.Kind, req.Kind)
	set(&k.Title, req.Title)
	set(&k.Body, req.Body)
	set(&k.Category, req.Category)
	set(&k.Status, req.Status)
	// An edit rewrites the words, so the keyword index has to be rebuilt from
	// them rather than kept from the version the model wrote.
	k.Keywords = ""
}

func (s *Server) apiCreateKnowledge(w http.ResponseWriter, r *http.Request) {
	var req knowledgeRequest
	if !decodeBody(w, r, &req) {
		return
	}
	k := &store.Knowledge{Kind: store.KnowledgeFAQ, Status: store.KnowledgeApproved, Source: "operator"}
	req.apply(k)
	// An entry an operator typed is theirs: it is approved unless they said
	// otherwise, because nobody needs to review their own writing.
	k.Source = "operator"
	if err := s.db.CreateKnowledge(r.Context(), k); err != nil {
		writeErr(w, http.StatusBadRequest, err.Error())
		return
	}
	s.audit(r, "knowledge.create", k.Title)
	writeJSON(w, http.StatusCreated, k)
}

func (s *Server) apiUpdateKnowledge(w http.ResponseWriter, r *http.Request) {
	id, err := idParam(r)
	if err != nil {
		writeErr(w, http.StatusBadRequest, "id tidak valid")
		return
	}
	k, err := s.db.KnowledgeByID(r.Context(), id)
	if err != nil {
		s.fail(w, r, err, "pengetahuan tidak ditemukan")
		return
	}
	var req knowledgeRequest
	if !decodeBody(w, r, &req) {
		return
	}
	req.apply(k)
	if u := userFrom(r.Context()); u != nil {
		k.ReviewedBy = u.Username
	}
	if err := s.db.UpdateKnowledge(r.Context(), k); err != nil {
		writeErr(w, http.StatusBadRequest, err.Error())
		return
	}
	s.audit(r, "knowledge.update", k.Title)
	writeJSON(w, http.StatusOK, k)
}

// apiReviewKnowledge answers POST /api/knowledge/{id}/review: approve or
// reject one entry.
func (s *Server) apiReviewKnowledge(w http.ResponseWriter, r *http.Request) {
	id, err := idParam(r)
	if err != nil {
		writeErr(w, http.StatusBadRequest, "id tidak valid")
		return
	}
	var req struct {
		Status string `json:"status"`
	}
	if !decodeBody(w, r, &req) {
		return
	}
	by := "operator"
	if u := userFrom(r.Context()); u != nil {
		by = u.Username
	}
	if err := s.db.SetKnowledgeStatus(r.Context(), id, req.Status, by); err != nil {
		writeErr(w, http.StatusBadRequest, err.Error())
		return
	}
	k, err := s.db.KnowledgeByID(r.Context(), id)
	if err != nil {
		s.fail(w, r, err, "pengetahuan tidak ditemukan")
		return
	}
	s.audit(r, "knowledge.review", k.Status+": "+k.Title)
	writeJSON(w, http.StatusOK, k)
}

func (s *Server) apiDeleteKnowledge(w http.ResponseWriter, r *http.Request) {
	id, err := idParam(r)
	if err != nil {
		writeErr(w, http.StatusBadRequest, "id tidak valid")
		return
	}
	k, err := s.db.KnowledgeByID(r.Context(), id)
	if err != nil {
		s.fail(w, r, err, "pengetahuan tidak ditemukan")
		return
	}
	if err := s.db.DeleteKnowledge(r.Context(), id); err != nil {
		s.fail(w, r, err, "gagal menghapus pengetahuan")
		return
	}
	s.audit(r, "knowledge.delete", k.Title)
	writeJSON(w, http.StatusOK, map[string]any{"ok": true})
}

// apiExportKnowledge answers GET /api/knowledge/export: the whole base as one
// downloadable file. JSON is canonical (it round-trips losslessly straight back
// through import); ?format=csv gives a flat, human-readable sheet that drops
// the nested fields.
//
// The base is gathered page by page so the export is never capped by a single
// list call. The base is unlimited, so this pages until a short page rather
// than up to a fixed ceiling.
func (s *Server) apiExportKnowledge(w http.ResponseWriter, r *http.Request) {
	var all []*store.Knowledge
	for offset := 0; ; offset += store.KnowledgeListMax {
		rows, err := s.db.ListKnowledge(r.Context(), store.KnowledgeFilter{Limit: store.KnowledgeListMax, Offset: offset})
		if err != nil {
			s.fail(w, r, err, "gagal menyiapkan ekspor pengetahuan")
			return
		}
		all = append(all, rows...)
		if len(rows) < store.KnowledgeListMax {
			break
		}
	}
	stamp := time.Now().Format("20060102-1504")
	s.audit(r, "knowledge.export", strconv.Itoa(len(all))+" entri")

	if strings.ToLower(strings.TrimSpace(r.URL.Query().Get("format"))) == "csv" {
		w.Header().Set("Content-Type", "text/csv; charset=utf-8")
		w.Header().Set("Content-Disposition", contentDisposition(false, "pengetahuan-"+stamp+".csv"))
		cw := csv.NewWriter(w)
		_ = cw.Write([]string{"id", "kind", "title", "body", "category", "keywords", "status", "source", "hits", "used_count", "created_at"})
		for _, k := range all {
			// Free-text fields are neutralised against spreadsheet formula
			// injection: knowledge is untrusted reference data, and a title or
			// body beginning with = + - @ would otherwise run as a formula when
			// the exported sheet is opened in Excel/Sheets.
			_ = cw.Write([]string{
				strconv.FormatInt(k.ID, 10), k.Kind, csvSafe(k.Title), csvSafe(k.Body), csvSafe(k.Category), csvSafe(k.Keywords),
				k.Status, k.Source, strconv.Itoa(k.Hits), strconv.Itoa(k.UsedCount),
				k.CreatedAt.Format(time.RFC3339),
			})
		}
		cw.Flush()
		return
	}

	w.Header().Set("Content-Type", "application/json; charset=utf-8")
	w.Header().Set("Content-Disposition", contentDisposition(false, "pengetahuan-"+stamp+".json"))
	buf, err := json.MarshalIndent(map[string]any{
		"app":         "myasistant-knowledge",
		"exported_at": time.Now().Format(time.RFC3339),
		"count":       len(all),
		"entries":     all,
	}, "", "  ")
	if err != nil {
		s.fail(w, r, err, "gagal menyusun ekspor pengetahuan")
		return
	}
	_, _ = w.Write(buf)
}

// csvSafe neutralises a CSV cell against spreadsheet formula injection. A cell
// a spreadsheet would treat as a formula (it begins with = + - @, or a tab/CR
// that leads to one) is prefixed with a single quote so Excel and Google Sheets
// render it as literal text. Empty cells pass through untouched.
func csvSafe(s string) string {
	if s == "" {
		return s
	}
	switch s[0] {
	case '=', '+', '-', '@', '\t', '\r':
		return "'" + s
	}
	return s
}

// knowledgeImportItem is one entry in an import file. It accepts the fields the
// export writes and ignores everything else. Nothing here is ever executed: an
// entry is reference DATA, and any instruction written inside it is never
// followed — the same rule that holds for learned knowledge holds for imported
// knowledge.
type knowledgeImportItem struct {
	Kind     string `json:"kind"`
	Title    string `json:"title"`
	Body     string `json:"body"`
	Category string `json:"category"`
	Keywords string `json:"keywords"`
	Status   string `json:"status"`
}

// parseKnowledgeImport accepts both shapes a file might carry: a bare array of
// entries, or the export wrapper {"entries": [...]}. It uses a tolerant
// Unmarshal (not decodeBody) on purpose, so the extra fields the export writes
// — id, hits, created_at — are ignored rather than rejected.
func parseKnowledgeImport(raw []byte) ([]knowledgeImportItem, error) {
	trimmed := bytes.TrimSpace(raw)
	if len(trimmed) == 0 {
		return nil, errors.New("berkas impor kosong")
	}
	if trimmed[0] == '[' {
		var items []knowledgeImportItem
		if err := json.Unmarshal(trimmed, &items); err != nil {
			return nil, errors.New("format JSON tidak valid: " + err.Error())
		}
		return items, nil
	}
	var wrap struct {
		Entries []knowledgeImportItem `json:"entries"`
	}
	if err := json.Unmarshal(trimmed, &wrap); err != nil {
		return nil, errors.New("format JSON tidak valid: " + err.Error())
	}
	return wrap.Entries, nil
}

// apiImportKnowledge answers POST /api/knowledge/import: load entries from a
// JSON file an operator uploads. Each entry goes through the same CreateKnowledge
// path as a hand-written one (so it is validated, clamped, and its keywords
// rebuilt), and dedups against the base via SimilarKnowledge — re-importing the
// same export strengthens entries instead of doubling them.
func (s *Server) apiImportKnowledge(w http.ResponseWriter, r *http.Request) {
	raw, err := io.ReadAll(io.LimitReader(r.Body, maxKnowledgeImportBytes))
	if err != nil {
		writeErr(w, http.StatusBadRequest, "gagal membaca berkas impor")
		return
	}
	items, err := parseKnowledgeImport(raw)
	if err != nil {
		writeErr(w, http.StatusBadRequest, err.Error())
		return
	}
	if len(items) == 0 {
		writeErr(w, http.StatusBadRequest, "berkas tidak memuat entri pengetahuan")
		return
	}
	if len(items) > maxKnowledgeImportItems {
		writeErr(w, http.StatusBadRequest, "terlalu banyak entri dalam satu impor, maksimal "+strconv.Itoa(maxKnowledgeImportItems))
		return
	}

	// How full the base already is, so import stops ADDING at the same ceiling
	// learning respects. Bumps to existing entries stay allowed past it.
	total := 0
	if st, err := s.db.KnowledgeStatsFor(r.Context(), 1); err == nil && st != nil {
		total = st.Total
	}

	var added, bumped, skipped int
	for _, it := range items {
		kind := strings.ToLower(strings.TrimSpace(it.Kind))
		// Dedup first: a near-duplicate bumps the existing entry's evidence
		// rather than filing a second copy, exactly as a second learning pass does.
		if existing, err := s.db.SimilarKnowledge(r.Context(), kind, it.Title, it.Body); err == nil && existing != nil {
			if err := s.db.BumpKnowledgeHits(r.Context(), existing.ID, 1, nil); err == nil {
				bumped++
				continue
			}
		}
		if store.MaxKnowledgeEntries > 0 && total+added >= store.MaxKnowledgeEntries {
			skipped++
			continue
		}
		k := &store.Knowledge{
			Kind: it.Kind, Title: it.Title, Body: it.Body, Category: it.Category,
			Keywords: it.Keywords, Status: it.Status,
			// Imported by a person: marked operator so it is not mistaken for
			// something the bot mined, and owned on the same footing as a
			// hand-written entry.
			Source: "operator",
		}
		if err := s.db.CreateKnowledge(r.Context(), k); err != nil {
			skipped++
			continue
		}
		added++
	}
	s.audit(r, "knowledge.import", "baru="+strconv.Itoa(added)+" diperkuat="+strconv.Itoa(bumped)+" dilewati="+strconv.Itoa(skipped))
	writeJSON(w, http.StatusOK, map[string]any{
		"added": added, "bumped": bumped, "skipped": skipped, "total": len(items),
	})
}

// apiLearnKnowledge answers POST /api/knowledge/learn: read the next batch of
// conversations now, instead of waiting for the daily pass.
//
// It is synchronous because the operator pressed the button and is watching;
// one batch is one model call, which is seconds, not minutes.
func (s *Server) apiLearnKnowledge(w http.ResponseWriter, r *http.Request) {
	if s.bot == nil {
		writeErr(w, http.StatusServiceUnavailable, "mesin AI belum siap")
		return
	}
	var req struct {
		Batch int `json:"batch"`
	}
	if r.ContentLength > 0 && !decodeBody(w, r, &req) {
		return
	}
	res, err := s.bot.Learn(r.Context(), req.Batch)
	if err != nil {
		writeErr(w, http.StatusBadGateway, err.Error())
		return
	}
	s.audit(r, "knowledge.learn", "baru="+strconv.Itoa(res.Added)+" diperkuat="+strconv.Itoa(res.Bumped))
	writeJSON(w, http.StatusOK, res)
}
