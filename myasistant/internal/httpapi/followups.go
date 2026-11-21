package httpapi

import (
	"database/sql"
	"errors"
	"net/http"
	"strconv"
	"strings"
	"time"

	"github.com/ragil/myasistant/internal/store"
)

// The "Tindak Lanjut" page: a searchable table of customer problems the bot
// (or an operator) wrote down, each with the customer's identity, what the
// systems said, and a suggested fix.

// pageDocs is the in-app manual: what each menu does and how a message flows.
func (s *Server) pageDocs(w http.ResponseWriter, r *http.Request) {
	s.renderPage(w, r, "docs", "Dokumentasi", map[string]any{})
}

func (s *Server) pageFollowups(w http.ResponseWriter, r *http.Request) {
	s.renderPage(w, r, "followups", "Tindak Lanjut", map[string]any{})
}

// followupFilterFrom reads the shared query parameters of the list and the
// export: status, category, priority, conn, q, from, to (dates in the
// dashboard's zone, inclusive).
func (s *Server) followupFilterFrom(r *http.Request) (store.FollowupFilter, error) {
	q := r.URL.Query()
	f := store.FollowupFilter{Search: strings.TrimSpace(q.Get("q"))}
	switch st := strings.ToLower(strings.TrimSpace(q.Get("status"))); st {
	case "", "active":
		f.Status = "active"
	case "all", "semua":
		f.Status = ""
	case store.FollowupOpen, store.FollowupProgress, store.FollowupDone:
		f.Status = st
	default:
		return f, errors.New("status tidak dikenal")
	}
	switch c := strings.ToLower(strings.TrimSpace(q.Get("category"))); c {
	case "", "gangguan", "tagihan", "permintaan", "lainnya":
		f.Category = c
	default:
		return f, errors.New("kategori tidak dikenal")
	}
	switch p := strings.ToLower(strings.TrimSpace(q.Get("priority"))); p {
	case "", "tinggi", "sedang", "rendah":
		f.Priority = p
	default:
		return f, errors.New("prioritas tidak dikenal")
	}
	switch c := strings.ToLower(strings.TrimSpace(q.Get("conn"))); c {
	case "", "online", "offline", "none":
		f.Conn = c
	default:
		return f, errors.New("filter koneksi tidak dikenal")
	}
	loc := s.db.Location()
	if loc == nil {
		loc = time.Local
	}
	if v := strings.TrimSpace(q.Get("from")); v != "" {
		t, err := time.ParseInLocation("2006-01-02", v, loc)
		if err != nil {
			return f, errors.New("tanggal awal harus YYYY-MM-DD")
		}
		f.From = t
	}
	if v := strings.TrimSpace(q.Get("to")); v != "" {
		t, err := time.ParseInLocation("2006-01-02", v, loc)
		if err != nil {
			return f, errors.New("tanggal akhir harus YYYY-MM-DD")
		}
		f.To = t.AddDate(0, 0, 1).Add(-time.Second)
	}
	if !f.From.IsZero() && !f.To.IsZero() && f.To.Before(f.From) {
		return f, errors.New("tanggal akhir mendahului tanggal awal")
	}
	return f, nil
}

// apiListFollowups answers GET /api/followups with one page and the total:
// {"items": [...], "total": n, "limit": l, "offset": o}.
func (s *Server) apiListFollowups(w http.ResponseWriter, r *http.Request) {
	f, err := s.followupFilterFrom(r)
	if err != nil {
		writeErr(w, http.StatusBadRequest, err.Error())
		return
	}
	f.Limit = intQuery(r, "limit", 25, 1, 500)
	f.Offset = intQuery(r, "offset", 0, 0, 1_000_000)
	rows, err := s.db.ListFollowups(r.Context(), f)
	if err != nil {
		s.fail(w, r, err, "gagal memuat daftar tindak lanjut")
		return
	}
	total, err := s.db.CountFollowups(r.Context(), f)
	if err != nil {
		s.fail(w, r, err, "gagal menghitung tindak lanjut")
		return
	}
	writeJSON(w, http.StatusOK, map[string]any{"items": rows, "total": total, "limit": f.Limit, "offset": f.Offset})
}

// apiExportFollowupsPDF answers GET /api/followups/export.pdf with every row
// the current filter matches (up to maxExportRows), laid out as a landscape
// table. It is a plain GET so the dashboard can open it in a new tab with the
// session cookie alone.
func (s *Server) apiExportFollowupsPDF(w http.ResponseWriter, r *http.Request) {
	f, err := s.followupFilterFrom(r)
	if err != nil {
		writeErr(w, http.StatusBadRequest, err.Error())
		return
	}
	f.Limit, f.Offset = maxExportRows, 0
	rows, err := s.db.ListFollowups(r.Context(), f)
	if err != nil {
		s.fail(w, r, err, "gagal memuat daftar tindak lanjut")
		return
	}
	loc := s.db.Location()
	if loc == nil {
		loc = time.Local
	}
	brand := strings.TrimSpace(s.db.GetSetting(r.Context(), "app.brand", ""))
	data, err := followupsPDF(brand, describeFollowupFilter(f, loc), rows, loc)
	if err != nil {
		s.fail(w, r, err, "gagal menyusun PDF")
		return
	}
	name := "tindak-lanjut-" + time.Now().In(loc).Format("20060102-1504") + ".pdf"
	w.Header().Set("Content-Type", "application/pdf")
	w.Header().Set("Content-Disposition", contentDisposition(false, name))
	w.Header().Set("X-Content-Type-Options", "nosniff")
	w.WriteHeader(http.StatusOK)
	_, _ = w.Write(data)
}

// followupRequest is the body of POST and PATCH. Every field is optional on
// PATCH; nil leaves the column alone.
type followupRequest struct {
	ChatID       *int64  `json:"chat_id"`
	Phone        *string `json:"phone"`
	CustomerID   *string `json:"customer_id"`
	CustomerName *string `json:"customer_name"`
	Address      *string `json:"address"`
	Area         *string `json:"area"`
	IP           *string `json:"ip"`
	ConnStatus   *string `json:"conn_status"`
	LastSeen     *string `json:"last_seen"`
	Signal       *string `json:"signal"`
	Category     *string `json:"category"`
	Kind         *string `json:"kind"`
	Cause        *string `json:"cause"`
	Priority     *string `json:"priority"`
	Issue        *string `json:"issue"`
	SystemCheck  *string `json:"system_check"`
	Suggestion   *string `json:"suggestion"`
	Status       *string `json:"status"`
	Note         *string `json:"note"`
}

func (req *followupRequest) apply(f *store.Followup) error {
	set := func(dst *string, src *string, max int) {
		if src != nil {
			*dst = clampStr(strings.TrimSpace(*src), max)
		}
	}
	set(&f.Phone, req.Phone, 32)
	set(&f.CustomerID, req.CustomerID, 64)
	set(&f.CustomerName, req.CustomerName, 120)
	set(&f.Address, req.Address, 300)
	set(&f.Area, req.Area, 120)
	set(&f.IP, req.IP, 64)
	set(&f.ConnStatus, req.ConnStatus, 24)
	set(&f.LastSeen, req.LastSeen, 80)
	set(&f.Signal, req.Signal, 40)
	set(&f.Category, req.Category, 24)
	set(&f.Kind, req.Kind, 24)
	set(&f.Cause, req.Cause, 300)
	set(&f.Priority, req.Priority, 16)
	set(&f.Issue, req.Issue, 600)
	set(&f.SystemCheck, req.SystemCheck, 800)
	set(&f.Suggestion, req.Suggestion, 800)
	set(&f.Note, req.Note, 800)
	if req.Status != nil {
		st := strings.ToLower(strings.TrimSpace(*req.Status))
		if !store.ValidFollowupStatus(st) {
			return errors.New("status harus open, progress, atau done")
		}
		f.Status = st
	}
	switch f.Category {
	case "", "gangguan", "tagihan", "permintaan", "lainnya":
	default:
		return errors.New("kategori harus gangguan, tagihan, permintaan, atau lainnya")
	}
	if f.Kind != "" {
		ok := false
		for _, k := range store.FollowupKinds {
			if f.Kind == k {
				ok = true
			}
		}
		if !ok {
			return errors.New("jenis gangguan tidak dikenal")
		}
	}
	switch f.Priority {
	case "", "tinggi", "sedang", "rendah":
	default:
		return errors.New("prioritas harus tinggi, sedang, atau rendah")
	}
	switch f.ConnStatus {
	case "", "online", "offline":
	default:
		return errors.New("status koneksi harus online, offline, atau kosong")
	}
	return nil
}

func clampStr(s string, max int) string {
	r := []rune(s)
	if len(r) <= max {
		return s
	}
	return string(r[:max])
}

// apiCreateFollowup answers POST /api/followups: a row written by hand.
func (s *Server) apiCreateFollowup(w http.ResponseWriter, r *http.Request) {
	var req followupRequest
	if !decodeBody(w, r, &req) {
		return
	}
	f := &store.Followup{Source: "manual", Status: store.FollowupOpen}
	if req.ChatID != nil && *req.ChatID > 0 {
		chat, err := s.db.ChatByID(r.Context(), *req.ChatID)
		if err != nil {
			writeErr(w, http.StatusBadRequest, "chat tidak ditemukan")
			return
		}
		f.ChatID, f.ChatJID, f.DeviceID = chat.ID, chat.JID, chat.DeviceID
		if f.CustomerName == "" {
			f.CustomerName = chat.Name
		}
	}
	if err := req.apply(f); err != nil {
		writeErr(w, http.StatusBadRequest, err.Error())
		return
	}
	if strings.TrimSpace(f.Issue) == "" {
		writeErr(w, http.StatusBadRequest, "kendala wajib diisi")
		return
	}
	if f.CustomerName == "" && f.CustomerID == "" && f.Phone == "" {
		writeErr(w, http.StatusBadRequest, "isi minimal nama, ID pelanggan, atau nomor WhatsApp")
		return
	}
	if err := s.db.CreateFollowup(r.Context(), f); err != nil {
		s.fail(w, r, err, "gagal menyimpan tindak lanjut")
		return
	}
	s.audit(r, "followup.create", "Tindak lanjut manual #"+strconv.FormatInt(f.ID, 10)+" untuk "+f.CustomerName)
	writeJSON(w, http.StatusCreated, f)
}

// apiUpdateFollowup answers PATCH /api/followups/{id}.
func (s *Server) apiUpdateFollowup(w http.ResponseWriter, r *http.Request) {
	id, err := idParam(r)
	if err != nil {
		writeErr(w, http.StatusBadRequest, "id tidak valid")
		return
	}
	var req followupRequest
	if !decodeBody(w, r, &req) {
		return
	}
	f, err := s.db.FollowupByID(r.Context(), id)
	if err != nil {
		s.fail(w, r, err, "gagal memuat tindak lanjut")
		return
	}
	before := f.Status
	if err := req.apply(f); err != nil {
		writeErr(w, http.StatusBadRequest, err.Error())
		return
	}
	if f.Status != before {
		if f.Status == store.FollowupDone {
			now := nowPtr()
			f.ResolvedAt, f.ResolvedBy = now, actor(r)
		} else {
			f.ResolvedAt, f.ResolvedBy = nil, ""
		}
	}
	if err := s.db.UpdateFollowup(r.Context(), f); err != nil {
		s.fail(w, r, err, "gagal menyimpan tindak lanjut")
		return
	}
	writeJSON(w, http.StatusOK, f)
}

// apiFollowupStatus answers POST /api/followups/{id}/status {status, note}.
func (s *Server) apiFollowupStatus(w http.ResponseWriter, r *http.Request) {
	id, err := idParam(r)
	if err != nil {
		writeErr(w, http.StatusBadRequest, "id tidak valid")
		return
	}
	var req struct {
		Status string `json:"status"`
		Note   string `json:"note"`
	}
	if !decodeBody(w, r, &req) {
		return
	}
	st := strings.ToLower(strings.TrimSpace(req.Status))
	if !store.ValidFollowupStatus(st) {
		writeErr(w, http.StatusBadRequest, "status harus open, progress, atau done")
		return
	}
	if err := s.db.SetFollowupStatus(r.Context(), id, st, actor(r), req.Note); err != nil {
		if errors.Is(err, sql.ErrNoRows) {
			writeErr(w, http.StatusNotFound, "tindak lanjut tidak ditemukan")
			return
		}
		s.fail(w, r, err, "gagal mengubah status")
		return
	}
	f, err := s.db.FollowupByID(r.Context(), id)
	if err != nil {
		s.fail(w, r, err, "gagal memuat tindak lanjut")
		return
	}
	s.audit(r, "followup.status", "Tindak lanjut #"+strconv.FormatInt(id, 10)+" -> "+st)
	writeJSON(w, http.StatusOK, f)
}

// apiRecheckFollowup answers POST /api/followups/{id}/recheck: asks billing
// again and rewrites the system columns and the suggestion.
func (s *Server) apiRecheckFollowup(w http.ResponseWriter, r *http.Request) {
	id, err := idParam(r)
	if err != nil {
		writeErr(w, http.StatusBadRequest, "id tidak valid")
		return
	}
	if s.bot == nil {
		writeErr(w, http.StatusServiceUnavailable, "Mesin bot belum siap")
		return
	}
	f, err := s.bot.RecheckFollowup(r.Context(), id)
	if err != nil {
		if errors.Is(err, sql.ErrNoRows) {
			writeErr(w, http.StatusNotFound, "tindak lanjut tidak ditemukan")
			return
		}
		writeErr(w, http.StatusBadGateway, truncate(err.Error(), 300))
		return
	}
	writeJSON(w, http.StatusOK, f)
}

// apiDeleteFollowup answers DELETE /api/followups/{id}.
func (s *Server) apiDeleteFollowup(w http.ResponseWriter, r *http.Request) {
	id, err := idParam(r)
	if err != nil {
		writeErr(w, http.StatusBadRequest, "id tidak valid")
		return
	}
	if err := s.db.DeleteFollowup(r.Context(), id); err != nil {
		if errors.Is(err, sql.ErrNoRows) {
			writeErr(w, http.StatusNotFound, "tindak lanjut tidak ditemukan")
			return
		}
		s.fail(w, r, err, "gagal menghapus tindak lanjut")
		return
	}
	s.audit(r, "followup.delete", "Tindak lanjut #"+strconv.FormatInt(id, 10)+" dihapus")
	writeJSON(w, http.StatusOK, map[string]any{"ok": true})
}

// apiChatFollowup answers POST /api/chats/{id}/followup: analyse one
// conversation now and write (or refresh) its row.
func (s *Server) apiChatFollowup(w http.ResponseWriter, r *http.Request) {
	id, err := idParam(r)
	if err != nil {
		writeErr(w, http.StatusBadRequest, "id chat tidak valid")
		return
	}
	if s.bot == nil {
		writeErr(w, http.StatusServiceUnavailable, "Mesin bot belum siap")
		return
	}
	f, err := s.bot.AnalyzeChatFollowup(r.Context(), id)
	if err != nil {
		writeErr(w, http.StatusBadGateway, truncate(err.Error(), 300))
		return
	}
	writeJSON(w, http.StatusOK, f)
}

func nowPtr() *time.Time {
	t := time.Now()
	return &t
}

func actor(r *http.Request) string {
	if u := userFrom(r.Context()); u != nil {
		return u.Username
	}
	return "operator"
}
