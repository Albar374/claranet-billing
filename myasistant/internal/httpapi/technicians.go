package httpapi

import (
	"database/sql"
	"errors"
	"net/http"
	"regexp"
	"strconv"
	"strings"

	"github.com/ragil/myasistant/internal/billing"
	"github.com/ragil/myasistant/internal/store"
)

// The "Maintenance → Teknisi" page: the field engineers whose numbers the bot
// answers in technician mode.

func (s *Server) pageTechnicians(w http.ResponseWriter, r *http.Request) {
	// Alat per peran dikirim apa adanya ke halaman, supaya operator melihat
	// daftar yang sama dengan yang dipaksakan bot, bukan daftar yang ditulis
	// ulang di template dan diam-diam menua.
	perRole := make([]map[string]any, 0, 4)
	for _, role := range store.StaffRoles() {
		perRole = append(perRole, map[string]any{
			"role":  role,
			"label": staffRoleTitle(role),
			"tools": billing.StaffToolNames(role),
			"field": billing.StaffFieldRole(role),
		})
	}
	s.renderPage(w, r, "technicians", "Petugas", map[string]any{
		"tools":    billing.TechnicianToolNames(),
		"roles":    store.StaffRoles(),
		"perRole":  perRole,
		"modemFor": "teknisi, admin",
	})
}

// staffRoleTitle adalah sebutan peran untuk antarmuka.
func staffRoleTitle(role string) string {
	switch role {
	case store.StaffHelpdesk:
		return "Helpdesk"
	case store.StaffSales:
		return "Sales"
	case store.StaffAdmin:
		return "Admin"
	}
	return "Teknisi"
}

func (s *Server) apiListTechnicians(w http.ResponseWriter, r *http.Request) {
	rows, err := s.db.ListTechnicians(r.Context())
	if err != nil {
		s.fail(w, r, err, "gagal memuat daftar teknisi")
		return
	}
	writeJSON(w, http.StatusOK, rows)
}

type technicianRequest struct {
	Name    *string `json:"name"`
	Phone   *string `json:"phone"`
	Role    *string `json:"role"`
	Area    *string `json:"area"`
	Notes   *string `json:"notes"`
	Enabled *bool   `json:"enabled"`
}

var phoneDigits = regexp.MustCompile(`^[0-9]{9,15}$`)

func applyTechnician(req *technicianRequest, t *store.Technician) error {
	if req.Name != nil {
		t.Name = clampStr(strings.TrimSpace(*req.Name), 80)
	}
	if req.Phone != nil {
		n := billing.NormalizePhone(*req.Phone)
		if !phoneDigits.MatchString(n) {
			return errors.New("nomor teknisi tidak valid, pakai format 08xxxxxxxxxx atau 62xxxxxxxxxx")
		}
		t.Phone = n
	}
	if req.Role != nil {
		// Peran yang tidak dikenal ditolak, bukan dibetulkan diam-diam: salah
		// ketik di sini menentukan data apa yang boleh dibaca nomor itu, jadi
		// operator harus tahu pilihannya tidak tersimpan.
		want := strings.ToLower(strings.TrimSpace(*req.Role))
		if want != "" && store.NormalizeStaffRole(want) != want {
			return errors.New("peran tidak dikenal, pilih: " + strings.Join(store.StaffRoles(), ", "))
		}
		if want != "" {
			t.Role = want
		}
	}
	if req.Area != nil {
		t.Area = clampStr(strings.TrimSpace(*req.Area), 120)
	}
	if req.Notes != nil {
		t.Notes = clampStr(strings.TrimSpace(*req.Notes), 500)
	}
	if req.Enabled != nil {
		t.Enabled = *req.Enabled
	}
	if strings.TrimSpace(t.Name) == "" {
		return errors.New("nama teknisi wajib diisi")
	}
	if t.Phone == "" {
		return errors.New("nomor teknisi wajib diisi")
	}
	return nil
}

func (s *Server) apiCreateTechnician(w http.ResponseWriter, r *http.Request) {
	var req technicianRequest
	if !decodeBody(w, r, &req) {
		return
	}
	t := &store.Technician{Enabled: true, CreatedBy: actor(r)}
	if err := applyTechnician(&req, t); err != nil {
		writeErr(w, http.StatusBadRequest, err.Error())
		return
	}
	if err := s.db.CreateTechnician(r.Context(), t); err != nil {
		writeErr(w, http.StatusBadRequest, err.Error())
		return
	}
	s.audit(r, "technician.create", t.Name+" ("+t.Phone+")")
	writeJSON(w, http.StatusCreated, t)
}

func (s *Server) apiUpdateTechnician(w http.ResponseWriter, r *http.Request) {
	id, err := idParam(r)
	if err != nil {
		writeErr(w, http.StatusBadRequest, "id tidak valid")
		return
	}
	var req technicianRequest
	if !decodeBody(w, r, &req) {
		return
	}
	t, err := s.db.TechnicianByID(r.Context(), id)
	if err != nil {
		s.fail(w, r, err, "gagal memuat teknisi")
		return
	}
	if err := applyTechnician(&req, t); err != nil {
		writeErr(w, http.StatusBadRequest, err.Error())
		return
	}
	if err := s.db.UpdateTechnician(r.Context(), t); err != nil {
		writeErr(w, http.StatusBadRequest, err.Error())
		return
	}
	s.audit(r, "technician.update", t.Name+" ("+t.Phone+")")
	writeJSON(w, http.StatusOK, t)
}

func (s *Server) apiDeleteTechnician(w http.ResponseWriter, r *http.Request) {
	id, err := idParam(r)
	if err != nil {
		writeErr(w, http.StatusBadRequest, "id tidak valid")
		return
	}
	if err := s.db.DeleteTechnician(r.Context(), id); err != nil {
		if errors.Is(err, sql.ErrNoRows) {
			writeErr(w, http.StatusNotFound, "teknisi tidak ditemukan")
			return
		}
		s.fail(w, r, err, "gagal menghapus teknisi")
		return
	}
	s.audit(r, "technician.delete", "Teknisi #"+strconv.FormatInt(id, 10))
	writeJSON(w, http.StatusOK, map[string]any{"ok": true})
}
