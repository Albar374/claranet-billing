package httpapi

import (
	"database/sql"
	"errors"
	"net/http"
	"strconv"
	"strings"
	"time"

	"github.com/ragil/myasistant/internal/billing"
	"github.com/ragil/myasistant/internal/store"
)

// Sales: the people who wrote in wanting a new installation.

func (s *Server) pageProspects(w http.ResponseWriter, r *http.Request) {
	s.renderPage(w, r, "prospects", "Prospek Pelanggan", map[string]any{})
}

func (s *Server) prospectFilterFrom(r *http.Request) (store.ProspectFilter, error) {
	q := r.URL.Query()
	f := store.ProspectFilter{Search: strings.TrimSpace(q.Get("q"))}
	switch st := strings.ToLower(strings.TrimSpace(q.Get("status"))); st {
	case "", "active":
		f.Status = "active"
	case "all", "semua":
		f.Status = ""
	default:
		if !store.ValidProspectStatus(st) {
			return f, errors.New("status tidak dikenal")
		}
		f.Status = st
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
	return f, nil
}

// apiListProspects answers GET /api/prospects?status=&q=&from=&to=&limit=&offset=
func (s *Server) apiListProspects(w http.ResponseWriter, r *http.Request) {
	f, err := s.prospectFilterFrom(r)
	if err != nil {
		writeErr(w, http.StatusBadRequest, err.Error())
		return
	}
	f.Limit = intQuery(r, "limit", 25, 1, 500)
	f.Offset = intQuery(r, "offset", 0, 0, 1_000_000)
	rows, err := s.db.ListProspects(r.Context(), f)
	if err != nil {
		s.fail(w, r, err, "gagal memuat calon pelanggan")
		return
	}
	total, err := s.db.CountProspects(r.Context(), f)
	if err != nil {
		s.fail(w, r, err, "gagal menghitung calon pelanggan")
		return
	}
	writeJSON(w, http.StatusOK, map[string]any{"items": rows, "total": total, "limit": f.Limit, "offset": f.Offset})
}

type prospectRequest struct {
	ChatID  *int64  `json:"chat_id"`
	Name    *string `json:"name"`
	Phone   *string `json:"phone"`
	Address *string `json:"address"`
	Area    *string `json:"area"`
	Package *string `json:"package"`
	Notes   *string `json:"notes"`
	Summary *string `json:"summary"`
	Status  *string `json:"status"`
}

func (req *prospectRequest) apply(p *store.Prospect) error {
	set := func(dst *string, src *string, max int) {
		if src != nil {
			*dst = clampStr(strings.TrimSpace(*src), max)
		}
	}
	set(&p.Name, req.Name, 120)
	if req.Phone != nil {
		n := billing.NormalizePhone(*req.Phone)
		if strings.TrimSpace(*req.Phone) != "" && n == "" {
			return errors.New("nomor WhatsApp tidak valid")
		}
		p.Phone = n
	}
	set(&p.Address, req.Address, 300)
	set(&p.Area, req.Area, 120)
	set(&p.Package, req.Package, 120)
	set(&p.Notes, req.Notes, 800)
	set(&p.Summary, req.Summary, 400)
	if req.Status != nil {
		st := strings.ToLower(strings.TrimSpace(*req.Status))
		if !store.ValidProspectStatus(st) {
			return errors.New("status harus baru, dihubungi, survey, terpasang, atau batal")
		}
		p.Status = st
	}
	if strings.TrimSpace(p.Name) == "" && p.Phone == "" {
		return errors.New("isi minimal nama atau nomor WhatsApp")
	}
	return nil
}

func (s *Server) apiCreateProspect(w http.ResponseWriter, r *http.Request) {
	var req prospectRequest
	if !decodeBody(w, r, &req) {
		return
	}
	p := &store.Prospect{Source: "manual", Status: store.ProspectNew}
	if req.ChatID != nil && *req.ChatID > 0 {
		if chat, err := s.db.ChatByID(r.Context(), *req.ChatID); err == nil {
			p.ChatID, p.ChatJID, p.DeviceID = chat.ID, chat.JID, chat.DeviceID
			if p.Name == "" {
				p.Name = chat.Name
			}
		}
	}
	if err := req.apply(p); err != nil {
		writeErr(w, http.StatusBadRequest, err.Error())
		return
	}
	if err := s.db.CreateProspect(r.Context(), p); err != nil {
		s.fail(w, r, err, "gagal menyimpan calon pelanggan")
		return
	}
	s.audit(r, "prospect.create", p.Name+" "+p.Phone)
	writeJSON(w, http.StatusCreated, p)
}

func (s *Server) apiUpdateProspect(w http.ResponseWriter, r *http.Request) {
	id, err := idParam(r)
	if err != nil {
		writeErr(w, http.StatusBadRequest, "id tidak valid")
		return
	}
	var req prospectRequest
	if !decodeBody(w, r, &req) {
		return
	}
	p, err := s.db.ProspectByID(r.Context(), id)
	if err != nil {
		s.fail(w, r, err, "gagal memuat calon pelanggan")
		return
	}
	if err := req.apply(p); err != nil {
		writeErr(w, http.StatusBadRequest, err.Error())
		return
	}
	if err := s.db.UpdateProspect(r.Context(), p); err != nil {
		s.fail(w, r, err, "gagal menyimpan calon pelanggan")
		return
	}
	writeJSON(w, http.StatusOK, p)
}

func (s *Server) apiProspectStatus(w http.ResponseWriter, r *http.Request) {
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
	if !store.ValidProspectStatus(st) {
		writeErr(w, http.StatusBadRequest, "status harus baru, dihubungi, survey, terpasang, atau batal")
		return
	}
	if err := s.db.SetProspectStatus(r.Context(), id, st, req.Note); err != nil {
		if errors.Is(err, sql.ErrNoRows) {
			writeErr(w, http.StatusNotFound, "calon pelanggan tidak ditemukan")
			return
		}
		s.fail(w, r, err, "gagal mengubah status")
		return
	}
	p, err := s.db.ProspectByID(r.Context(), id)
	if err != nil {
		s.fail(w, r, err, "gagal memuat calon pelanggan")
		return
	}
	s.audit(r, "prospect.status", "Prospek #"+strconv.FormatInt(id, 10)+" -> "+st)
	writeJSON(w, http.StatusOK, p)
}

func (s *Server) apiDeleteProspect(w http.ResponseWriter, r *http.Request) {
	id, err := idParam(r)
	if err != nil {
		writeErr(w, http.StatusBadRequest, "id tidak valid")
		return
	}
	if err := s.db.DeleteProspect(r.Context(), id); err != nil {
		if errors.Is(err, sql.ErrNoRows) {
			writeErr(w, http.StatusNotFound, "calon pelanggan tidak ditemukan")
			return
		}
		s.fail(w, r, err, "gagal menghapus calon pelanggan")
		return
	}
	s.audit(r, "prospect.delete", "Prospek #"+strconv.FormatInt(id, 10))
	writeJSON(w, http.StatusOK, map[string]any{"ok": true})
}
