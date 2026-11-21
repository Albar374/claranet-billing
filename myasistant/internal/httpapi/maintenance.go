package httpapi

import (
	"database/sql"
	"errors"
	"net/http"
	"strconv"
	"strings"
	"time"

	"github.com/ragil/myasistant/internal/billing"
	"github.com/ragil/myasistant/internal/bot"
	"github.com/ragil/myasistant/internal/store"
)

// The "Maintenance Area" page: declared repairs by area, the customers each
// one has reached, and the close action that tells them to try again.

func (s *Server) pageMaintenance(w http.ResponseWriter, r *http.Request) {
	s.renderPage(w, r, "maintenance", "Maintenance Area", map[string]any{
		"default_close_message": bot.DefaultCloseMessage,
	})
}

// apiMaintenanceAreas answers GET /api/maintenances/areas: the zones, ODPs
// and OLTs billing knows, for the picker. When billing is off or predates
// the endpoint, the names this gateway has already seen on verified
// customers and follow-up rows are offered instead, marked as such.
func (s *Server) apiMaintenanceAreas(w http.ResponseWriter, r *http.Request) {
	ctx := r.Context()
	type areaOut struct {
		Kind      string `json:"kind"`
		Name      string `json:"name"`
		Company   string `json:"company,omitempty"`
		Zone      string `json:"zone,omitempty"`
		Customers int    `json:"customers"`
	}
	if s.bot != nil {
		if bc := s.bot.BillingClient(ctx); bc != nil {
			areas, err := bc.Areas(ctx)
			switch {
			case err == nil:
				out := make([]areaOut, 0, len(areas))
				for _, a := range areas {
					out = append(out, areaOut{Kind: a.Kind, Name: a.Name, Company: a.Company, Zone: a.Zone, Customers: a.Customers})
				}
				writeJSON(w, http.StatusOK, map[string]any{"source": "billing", "areas": out})
				return
			case errors.Is(err, billing.ErrAreasUnsupported):
				s.log.Info("httpapi: billing belum punya endpoint area, memakai nama yang pernah terlihat")
			default:
				s.log.Warn("httpapi: daftar area dari billing gagal", "err", err)
			}
		}
	}
	out := []areaOut{}
	for _, a := range s.db.SeenAreas(ctx) {
		out = append(out, areaOut{Kind: a.Kind, Name: a.Name, Customers: a.Customers})
	}
	writeJSON(w, http.StatusOK, map[string]any{"source": "local", "areas": out})
}

// apiListMaintenances answers GET /api/maintenances?status=active|closed|all
func (s *Server) apiListMaintenances(w http.ResponseWriter, r *http.Request) {
	status := strings.ToLower(strings.TrimSpace(r.URL.Query().Get("status")))
	switch status {
	case "", "all", "semua":
		status = ""
	case store.MaintenanceActive, store.MaintenanceClosed:
	default:
		writeErr(w, http.StatusBadRequest, "status tidak dikenal")
		return
	}
	rows, err := s.db.ListMaintenances(r.Context(), status, intQuery(r, "limit", 200, 1, 1000))
	if err != nil {
		s.fail(w, r, err, "gagal memuat daftar maintenance")
		return
	}
	writeJSON(w, http.StatusOK, rows)
}

// maintenanceRequest is the body of POST and PATCH. Times are RFC3339 or the
// datetime-local form "2006-01-02T15:04", read in the dashboard's zone.
type maintenanceRequest struct {
	Title       *string  `json:"title"`
	Areas       []string `json:"areas"`
	AreasText   *string  `json:"areas_text"`
	Description *string  `json:"description"`
	StartsAt    *string  `json:"starts_at"`
	EndsAt      *string  `json:"ends_at"`
	TimeKnown   *bool    `json:"time_known"`
	Notice      *string  `json:"notice"`
}

func (s *Server) parseLocalTime(v string) (*time.Time, error) {
	v = strings.TrimSpace(v)
	if v == "" {
		return nil, nil
	}
	loc := s.db.Location()
	if loc == nil {
		loc = time.Local
	}
	for _, layout := range []string{time.RFC3339, "2006-01-02T15:04", "2006-01-02 15:04"} {
		if t, err := time.ParseInLocation(layout, v, loc); err == nil {
			return &t, nil
		}
	}
	return nil, errors.New("format waktu tidak dikenali, pakai YYYY-MM-DDTHH:MM")
}

func (s *Server) applyMaintenance(req *maintenanceRequest, m *store.Maintenance) error {
	if req.Title != nil {
		m.Title = clampStr(strings.TrimSpace(*req.Title), 160)
	}
	if req.Areas != nil {
		m.Areas = store.NormalizeAreas(req.Areas)
	} else if req.AreasText != nil {
		m.Areas = store.NormalizeAreas(strings.FieldsFunc(*req.AreasText, func(r rune) bool { return r == ',' || r == ';' || r == '\n' }))
	}
	if len(m.Areas) > 50 {
		return errors.New("maksimal 50 area per maintenance")
	}
	for _, a := range m.Areas {
		if len([]rune(a)) < 3 {
			return errors.New("kata kunci area \"" + a + "\" terlalu pendek, minimal 3 huruf agar tidak salah cocok")
		}
	}
	if req.Description != nil {
		m.Description = clampStr(strings.TrimSpace(*req.Description), 1000)
	}
	if req.Notice != nil {
		m.Notice = clampStr(strings.TrimSpace(*req.Notice), 500)
	}
	if req.TimeKnown != nil {
		m.TimeKnown = *req.TimeKnown
	}
	if req.StartsAt != nil {
		t, err := s.parseLocalTime(*req.StartsAt)
		if err != nil {
			return errors.New("waktu mulai: " + err.Error())
		}
		m.StartsAt = t
	}
	if req.EndsAt != nil {
		t, err := s.parseLocalTime(*req.EndsAt)
		if err != nil {
			return errors.New("waktu selesai: " + err.Error())
		}
		m.EndsAt = t
	}
	if m.StartsAt != nil && m.EndsAt != nil && m.EndsAt.Before(*m.StartsAt) {
		return errors.New("waktu selesai mendahului waktu mulai")
	}
	if strings.TrimSpace(m.Title) == "" {
		return errors.New("judul maintenance wajib diisi")
	}
	if len(m.Areas) == 0 {
		return errors.New("isi minimal satu area")
	}
	return nil
}

// apiCreateMaintenance answers POST /api/maintenances.
func (s *Server) apiCreateMaintenance(w http.ResponseWriter, r *http.Request) {
	var req maintenanceRequest
	if !decodeBody(w, r, &req) {
		return
	}
	m := &store.Maintenance{Status: store.MaintenanceActive, TimeKnown: true, CreatedBy: actor(r)}
	if err := s.applyMaintenance(&req, m); err != nil {
		writeErr(w, http.StatusBadRequest, err.Error())
		return
	}
	if err := s.db.CreateMaintenance(r.Context(), m); err != nil {
		writeErr(w, http.StatusBadRequest, err.Error())
		return
	}
	s.audit(r, "maintenance.create", "Maintenance #"+strconv.FormatInt(m.ID, 10)+" "+m.Title+" ("+strings.Join(m.Areas, ", ")+")")
	writeJSON(w, http.StatusCreated, m)
}

// apiUpdateMaintenance answers PATCH /api/maintenances/{id}.
func (s *Server) apiUpdateMaintenance(w http.ResponseWriter, r *http.Request) {
	id, err := idParam(r)
	if err != nil {
		writeErr(w, http.StatusBadRequest, "id tidak valid")
		return
	}
	var req maintenanceRequest
	if !decodeBody(w, r, &req) {
		return
	}
	m, err := s.db.MaintenanceByID(r.Context(), id)
	if err != nil {
		s.fail(w, r, err, "gagal memuat maintenance")
		return
	}
	if err := s.applyMaintenance(&req, m); err != nil {
		writeErr(w, http.StatusBadRequest, err.Error())
		return
	}
	if err := s.db.UpdateMaintenance(r.Context(), m); err != nil {
		writeErr(w, http.StatusBadRequest, err.Error())
		return
	}
	writeJSON(w, http.StatusOK, m)
}

// apiMaintenanceHits answers GET /api/maintenances/{id}/hits.
func (s *Server) apiMaintenanceHits(w http.ResponseWriter, r *http.Request) {
	id, err := idParam(r)
	if err != nil {
		writeErr(w, http.StatusBadRequest, "id tidak valid")
		return
	}
	rows, err := s.db.ListMaintenanceHits(r.Context(), id)
	if err != nil {
		s.fail(w, r, err, "gagal memuat pelanggan terdampak")
		return
	}
	writeJSON(w, http.StatusOK, rows)
}

// apiCloseMaintenance answers POST /api/maintenances/{id}/close {message}.
func (s *Server) apiCloseMaintenance(w http.ResponseWriter, r *http.Request) {
	id, err := idParam(r)
	if err != nil {
		writeErr(w, http.StatusBadRequest, "id tidak valid")
		return
	}
	if s.bot == nil {
		writeErr(w, http.StatusServiceUnavailable, "Mesin bot belum siap")
		return
	}
	var req struct {
		Message string `json:"message"`
	}
	if r.ContentLength > 0 && !decodeBody(w, r, &req) {
		return
	}
	if len([]rune(req.Message)) > 1500 {
		writeErr(w, http.StatusBadRequest, "pesan penutup maksimal 1500 karakter")
		return
	}
	m, queued, err := s.bot.CloseMaintenance(r.Context(), id, actor(r), req.Message)
	if err != nil {
		if errors.Is(err, sql.ErrNoRows) {
			writeErr(w, http.StatusNotFound, "maintenance tidak ditemukan")
			return
		}
		writeErr(w, http.StatusBadRequest, err.Error())
		return
	}
	s.audit(r, "maintenance.close", "Maintenance #"+strconv.FormatInt(id, 10)+" ditutup, "+strconv.Itoa(queued)+" pelanggan dikabari")
	writeJSON(w, http.StatusOK, map[string]any{"maintenance": m, "queued": queued})
}

// apiReopenMaintenance answers POST /api/maintenances/{id}/reopen: the
// repair turned out not to be finished. The audience keeps its notified
// marks, so a second close only messages customers who complained again.
func (s *Server) apiReopenMaintenance(w http.ResponseWriter, r *http.Request) {
	id, err := idParam(r)
	if err != nil {
		writeErr(w, http.StatusBadRequest, "id tidak valid")
		return
	}
	m, err := s.db.MaintenanceByID(r.Context(), id)
	if err != nil {
		s.fail(w, r, err, "gagal memuat maintenance")
		return
	}
	m.Status, m.ClosedAt, m.ClosedBy = store.MaintenanceActive, nil, ""
	if err := s.db.UpdateMaintenance(r.Context(), m); err != nil {
		s.fail(w, r, err, "gagal membuka kembali maintenance")
		return
	}
	s.audit(r, "maintenance.reopen", "Maintenance #"+strconv.FormatInt(id, 10)+" dibuka kembali")
	writeJSON(w, http.StatusOK, m)
}

// apiDeleteMaintenance answers DELETE /api/maintenances/{id}.
func (s *Server) apiDeleteMaintenance(w http.ResponseWriter, r *http.Request) {
	id, err := idParam(r)
	if err != nil {
		writeErr(w, http.StatusBadRequest, "id tidak valid")
		return
	}
	if err := s.db.DeleteMaintenance(r.Context(), id); err != nil {
		if errors.Is(err, sql.ErrNoRows) {
			writeErr(w, http.StatusNotFound, "maintenance tidak ditemukan")
			return
		}
		s.fail(w, r, err, "gagal menghapus maintenance")
		return
	}
	s.audit(r, "maintenance.delete", "Maintenance #"+strconv.FormatInt(id, 10)+" dihapus")
	writeJSON(w, http.StatusOK, map[string]any{"ok": true})
}
