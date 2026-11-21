package httpapi

import (
	"context"
	"encoding/json"
	"net/http"
	"strconv"
	"strings"

	"github.com/go-chi/chi/v5"

	"github.com/ragil/myasistant/internal/store"
	"github.com/ragil/myasistant/internal/wa"
)

// deviceView is a store.Device enriched with live connection information.
type deviceView struct {
	*store.Device
	Connected bool `json:"connected"`
	HasQR     bool `json:"has_qr"`
}

// waReady reports whether the WhatsApp manager is wired; it answers 503 when it
// is not so the dashboard can show a clear message instead of crashing.
func (s *Server) waReady(w http.ResponseWriter) bool {
	if s.wa == nil {
		writeErr(w, http.StatusServiceUnavailable, "layanan WhatsApp belum siap")
		return false
	}
	return true
}

// view decorates one device with its live state.
func (s *Server) view(d *store.Device) deviceView {
	v := deviceView{Device: d}
	if s.wa != nil && d != nil {
		v.Connected = s.wa.IsConnected(d.ID)
		_, _, ok := s.wa.QR(d.ID)
		v.HasQR = ok
	}
	return v
}

// deviceViews lists every device with its live state, logging instead of
// failing so a page can still render when the database hiccups.
func (s *Server) deviceViews(ctx context.Context) []deviceView {
	devices, err := s.db.ListDevices(ctx)
	if err != nil {
		s.log.Warn("httpapi: gagal memuat perangkat", "err", err)
		return []deviceView{}
	}
	out := make([]deviceView, 0, len(devices))
	for _, d := range devices {
		out = append(out, s.view(d))
	}
	return out
}

// device loads the {id} path device or writes the error response itself.
func (s *Server) device(w http.ResponseWriter, r *http.Request) (*store.Device, bool) {
	id := strings.TrimSpace(chi.URLParam(r, "id"))
	if id == "" {
		writeErr(w, http.StatusBadRequest, "id perangkat wajib diisi")
		return nil, false
	}
	d, err := s.db.DeviceByID(r.Context(), id)
	if err != nil {
		s.fail(w, r, err, "gagal memuat perangkat")
		return nil, false
	}
	return d, true
}

// apiListDevices answers GET /api/devices.
func (s *Server) apiListDevices(w http.ResponseWriter, r *http.Request) {
	writeJSON(w, http.StatusOK, s.deviceViews(r.Context()))
}

// deviceCreateRequest is the body of POST /api/devices.
type deviceCreateRequest struct {
	Name string `json:"name"`
}

// apiCreateDevice answers POST /api/devices.
func (s *Server) apiCreateDevice(w http.ResponseWriter, r *http.Request) {
	var req deviceCreateRequest
	if !decodeBody(w, r, &req) {
		return
	}
	name := strings.TrimSpace(req.Name)
	if name == "" {
		writeErr(w, http.StatusBadRequest, "nama perangkat wajib diisi")
		return
	}
	if len([]rune(name)) > 60 {
		writeErr(w, http.StatusBadRequest, "nama perangkat maksimal 60 karakter")
		return
	}
	if !s.waReady(w) {
		return
	}
	dev, err := s.wa.AddDevice(r.Context(), name)
	if err != nil {
		s.fail(w, r, err, "gagal menambah perangkat")
		return
	}
	s.audit(r, "device.create", name)
	writeJSON(w, http.StatusCreated, s.view(dev))
}

// devicePatchRequest is the body of PATCH /api/devices/{id}. An absent
// `agent_id` leaves the persona untouched; an explicit null clears it.
type devicePatchRequest struct {
	Name         *string         `json:"name"`
	AutoReply    *bool           `json:"auto_reply"`
	ReplyGroups  *bool           `json:"reply_groups"`
	ReplyPrivate *bool           `json:"reply_private"`
	AgentID      json.RawMessage `json:"agent_id"`
	// SupervisorNumbers replaces this device's escalation recipients. An
	// absent field leaves them alone; an empty string clears them, which
	// hands the device back to the global supervisor.numbers list.
	SupervisorNumbers *string `json:"supervisor_numbers"`
}

// apiUpdateDevice answers PATCH /api/devices/{id}.
func (s *Server) apiUpdateDevice(w http.ResponseWriter, r *http.Request) {
	dev, ok := s.device(w, r)
	if !ok {
		return
	}
	var req devicePatchRequest
	if !decodeBody(w, r, &req) {
		return
	}
	if req.Name != nil {
		name := strings.TrimSpace(*req.Name)
		if name == "" {
			writeErr(w, http.StatusBadRequest, "nama perangkat wajib diisi")
			return
		}
		dev.Name = name
	}
	dev.AutoReply = boolOr(req.AutoReply, dev.AutoReply)
	dev.ReplyGroups = boolOr(req.ReplyGroups, dev.ReplyGroups)
	dev.ReplyPrivate = boolOr(req.ReplyPrivate, dev.ReplyPrivate)

	if len(req.AgentID) > 0 {
		agentID, clear, err := parseOptionalID(req.AgentID)
		if err != nil {
			writeErr(w, http.StatusBadRequest, "agent_id tidak valid")
			return
		}
		switch {
		case clear:
			dev.AgentID = nil
		default:
			if _, err := s.db.AgentByID(r.Context(), agentID); err != nil {
				writeErr(w, http.StatusBadRequest, "agent tidak ditemukan")
				return
			}
			id := agentID
			dev.AgentID = &id
		}
	}

	if req.SupervisorNumbers != nil {
		// The same normaliser the settings page uses, so a number typed as
		// "0812..." is stored as the digits the gateway dials. Storing it
		// verbatim would look right in the form and fail silently at send
		// time, which is the one failure this feature cannot afford.
		cleaned, err := normalizeSupervisorNumbers(*req.SupervisorNumbers)
		if err != nil {
			writeErr(w, http.StatusBadRequest, err.Error())
			return
		}
		dev.SupervisorNumbers = cleaned
	}

	if err := s.db.UpdateDevice(r.Context(), dev); err != nil {
		s.fail(w, r, err, "gagal menyimpan perangkat")
		return
	}
	s.audit(r, "device.update", dev.Name)
	if s.hub != nil {
		s.hub.Broadcast("device", s.view(dev))
	}
	writeJSON(w, http.StatusOK, s.view(dev))
}

// apiResetDevice answers POST /api/devices/{id}/reset: the pairing is
// dropped and the row stays, logged out, with everything that refers to it.
func (s *Server) apiResetDevice(w http.ResponseWriter, r *http.Request) {
	dev, ok := s.device(w, r)
	if !ok {
		return
	}
	if s.wa != nil {
		if err := s.wa.Remove(r.Context(), dev.ID); err != nil {
			s.fail(w, r, err, "gagal menyetel ulang perangkat")
			return
		}
	} else if err := s.db.ResetDevice(r.Context(), dev.ID); err != nil {
		s.fail(w, r, err, "gagal menyetel ulang perangkat")
		return
	}
	s.audit(r, "device.reset", dev.Name)
	writeJSON(w, http.StatusOK, map[string]any{"ok": true, "reset": true})
}

// apiDeleteDevice answers DELETE /api/devices/{id}?move_to=ID&purge_chats=1
// (admin only). The device row goes; its scheduled messages and report jobs
// never do -- they move to move_to, or stay unassigned when there is no
// other device to move them to. Chats and messages are kept unless
// purge_chats is set. When another device exists and move_to is empty, the
// request is refused so a schedule is never orphaned by accident.
func (s *Server) apiDeleteDevice(w http.ResponseWriter, r *http.Request) {
	dev, ok := s.device(w, r)
	if !ok {
		return
	}
	ctx := r.Context()
	moveTo := strings.TrimSpace(r.URL.Query().Get("move_to"))
	purge := boolQuery(r, "purge_chats")
	others := 0
	if devs, err := s.db.ListDevices(ctx); err == nil {
		for _, d := range devs {
			if d.ID != dev.ID {
				others++
			}
		}
	}
	if moveTo == "" && others > 0 {
		n, j, _ := s.db.CountDeviceWork(ctx, dev.ID)
		if n+j > 0 {
			writeErr(w, http.StatusBadRequest, "pilih perangkat tujuan untuk "+strconv.Itoa(n)+" pesan terjadwal dan "+strconv.Itoa(j)+" laporan grup milik perangkat ini")
			return
		}
	}
	var schedules, jobs int
	var err error
	if s.wa != nil {
		schedules, jobs, err = s.wa.Delete(ctx, dev.ID, moveTo, purge)
	} else {
		schedules, jobs, err = s.db.DeleteDevice(ctx, dev.ID, moveTo, purge)
	}
	if err != nil {
		if strings.Contains(err.Error(), "tujuan") {
			writeErr(w, http.StatusBadRequest, err.Error())
			return
		}
		s.fail(w, r, err, "gagal menghapus perangkat")
		return
	}
	detail := dev.Name + ": " + strconv.Itoa(schedules) + " jadwal, " + strconv.Itoa(jobs) + " laporan grup "
	if moveTo != "" {
		detail += "dipindahkan ke " + moveTo
	} else {
		detail += "disimpan tanpa perangkat"
	}
	if purge {
		detail += "; riwayat chat dihapus"
	}
	s.audit(r, "device.delete", detail)
	writeJSON(w, http.StatusOK, map[string]any{"ok": true, "schedules": schedules, "report_jobs": jobs, "moved_to": moveTo, "purged_chats": purge})
}

// apiConnectDevice answers POST /api/devices/{id}/connect.
func (s *Server) apiConnectDevice(w http.ResponseWriter, r *http.Request) {
	dev, ok := s.device(w, r)
	if !ok || !s.waReady(w) {
		return
	}
	if err := s.wa.Connect(r.Context(), dev.ID); err != nil {
		s.fail(w, r, err, "gagal menghubungkan perangkat")
		return
	}
	s.audit(r, "device.connect", dev.Name)
	writeJSON(w, http.StatusOK, map[string]any{"status": "connecting"})
}

// apiDisconnectDevice answers POST /api/devices/{id}/disconnect.
func (s *Server) apiDisconnectDevice(w http.ResponseWriter, r *http.Request) {
	dev, ok := s.device(w, r)
	if !ok || !s.waReady(w) {
		return
	}
	s.wa.Disconnect(dev.ID)
	s.audit(r, "device.disconnect", dev.Name)
	writeJSON(w, http.StatusOK, map[string]any{"ok": true})
}

// apiLogoutDevice answers POST /api/devices/{id}/logout.
func (s *Server) apiLogoutDevice(w http.ResponseWriter, r *http.Request) {
	dev, ok := s.device(w, r)
	if !ok || !s.waReady(w) {
		return
	}
	if err := s.wa.Logout(r.Context(), dev.ID); err != nil {
		s.fail(w, r, err, "gagal keluar dari WhatsApp")
		return
	}
	s.audit(r, "device.logout", dev.Name)
	writeJSON(w, http.StatusOK, map[string]any{"ok": true})
}

// apiDeviceQR answers GET /api/devices/{id}/qr.
func (s *Server) apiDeviceQR(w http.ResponseWriter, r *http.Request) {
	dev, ok := s.device(w, r)
	if !ok || !s.waReady(w) {
		return
	}
	code, image, ok := s.wa.QR(dev.ID)
	if !ok {
		// A paired device has no QR to show; say so plainly so the pairing
		// dialog can close itself instead of polling a 404 forever.
		if s.wa.IsConnected(dev.ID) {
			writeJSON(w, http.StatusOK, map[string]any{
				"code": "", "image": "", "status": store.DeviceConnected,
			})
			return
		}
		writeErr(w, http.StatusNotFound, "kode QR belum tersedia")
		return
	}
	writeJSON(w, http.StatusOK, map[string]any{
		"code":   code,
		"image":  image,
		"status": store.DeviceQR,
	})
}

// devicePairRequest is the body of POST /api/devices/{id}/pair.
type devicePairRequest struct {
	Phone string `json:"phone"`
}

// apiPairDevice answers POST /api/devices/{id}/pair with a pairing code.
func (s *Server) apiPairDevice(w http.ResponseWriter, r *http.Request) {
	dev, ok := s.device(w, r)
	if !ok {
		return
	}
	var req devicePairRequest
	if !decodeBody(w, r, &req) {
		return
	}
	phone := strings.TrimSpace(req.Phone)
	if phone == "" {
		writeErr(w, http.StatusBadRequest, "nomor telepon wajib diisi")
		return
	}
	if !s.waReady(w) {
		return
	}
	if _, err := s.wa.ResolveJID(phone); err != nil {
		writeErr(w, http.StatusBadRequest, "nomor telepon tidak valid")
		return
	}
	code, err := s.wa.PairPhone(r.Context(), dev.ID, phone)
	if err != nil {
		s.fail(w, r, err, "gagal membuat kode pairing")
		return
	}
	s.audit(r, "device.pair", dev.Name)
	writeJSON(w, http.StatusOK, map[string]any{"code": code})
}

// apiSyncDevice answers POST /api/devices/{id}/sync.
func (s *Server) apiSyncDevice(w http.ResponseWriter, r *http.Request) {
	dev, ok := s.device(w, r)
	if !ok || !s.waReady(w) {
		return
	}
	groups, contacts, err := s.wa.Sync(r.Context(), dev.ID)
	if err != nil {
		s.fail(w, r, err, "gagal menyinkronkan perangkat")
		return
	}
	s.audit(r, "device.sync", dev.Name)
	writeJSON(w, http.StatusOK, map[string]any{"groups": groups, "contacts": contacts})
}

// apiDeviceGroups answers GET /api/devices/{id}/groups.
func (s *Server) apiDeviceGroups(w http.ResponseWriter, r *http.Request) {
	dev, ok := s.device(w, r)
	if !ok || !s.waReady(w) {
		return
	}
	groups, err := s.wa.Groups(r.Context(), dev.ID)
	if err != nil {
		s.fail(w, r, err, "gagal memuat daftar grup")
		return
	}
	if groups == nil {
		groups = []wa.Group{}
	}
	writeJSON(w, http.StatusOK, groups)
}

// apiDeviceContacts answers GET /api/devices/{id}/contacts.
func (s *Server) apiDeviceContacts(w http.ResponseWriter, r *http.Request) {
	dev, ok := s.device(w, r)
	if !ok || !s.waReady(w) {
		return
	}
	contacts, err := s.wa.Contacts(r.Context(), dev.ID)
	if err != nil {
		s.fail(w, r, err, "gagal memuat daftar kontak")
		return
	}
	if contacts == nil {
		contacts = []wa.Contact{}
	}
	writeJSON(w, http.StatusOK, contacts)
}

// parseOptionalID interprets a raw JSON value as an id, a cleared id (null or
// an empty string) or an error.
func parseOptionalID(raw json.RawMessage) (id int64, clear bool, err error) {
	trimmed := strings.TrimSpace(string(raw))
	if trimmed == "" || trimmed == "null" {
		return 0, true, nil
	}
	if strings.HasPrefix(trimmed, `"`) {
		var str string
		if err := json.Unmarshal(raw, &str); err != nil {
			return 0, false, err
		}
		str = strings.TrimSpace(str)
		if str == "" {
			return 0, true, nil
		}
		v, err := strconv.ParseInt(str, 10, 64)
		if err != nil {
			return 0, false, err
		}
		if v <= 0 {
			return 0, true, nil
		}
		return v, false, nil
	}
	var v int64
	if err := json.Unmarshal(raw, &v); err != nil {
		return 0, false, err
	}
	if v <= 0 {
		return 0, true, nil
	}
	return v, false, nil
}

// audit records a dashboard action in the activity log.
func (s *Server) audit(r *http.Request, action, detail string) {
	actor := "-"
	if u := userFrom(r.Context()); u != nil {
		actor = u.Username
	}
	s.db.Log(r.Context(), actor, action, detail)
}
