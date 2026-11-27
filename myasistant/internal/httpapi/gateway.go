package httpapi

import (
	"context"
	"errors"
	"net/http"
	"strings"
	"time"

	"github.com/go-chi/chi/v5"

	"github.com/ragil/myasistant/internal/scheduler"
	"github.com/ragil/myasistant/internal/store"
	"github.com/ragil/myasistant/internal/wa"
)

// maxBulkTargets caps one bulk send request.
const maxBulkTargets = 500

// gatewayRouter builds the API-key authenticated `/api/v1` sub-router.
func (s *Server) gatewayRouter() chi.Router {
	r := chi.NewRouter()
	r.Use(s.noStore, s.apiKeyAuth)
	r.Get("/status", s.gwStatus)
	r.Post("/send", s.gwSend)
	r.Post("/send-location", s.gwSendLocation)
	r.Post("/send-bulk", s.gwSendBulk)
	r.Post("/schedule", s.gwSchedule)
	r.Get("/chats", s.gwChats)
	r.Get("/messages", s.gwMessages)
	// The customer app chat, relayed by billing (see appchat.go).
	r.Post("/inbound", s.gwInbound)
	r.Post("/inbound/mode", s.gwInboundMode)
	r.NotFound(func(w http.ResponseWriter, r *http.Request) {
		writeErr(w, http.StatusNotFound, "endpoint gateway tidak ditemukan")
	})
	r.MethodNotAllowed(func(w http.ResponseWriter, r *http.Request) {
		writeErr(w, http.StatusMethodNotAllowed, "metode tidak diizinkan")
	})
	return r
}

// gatewayDevice picks the device a gateway call should use: the requested one,
// else the key's bound device, else the first connected device. Calls that only
// read or queue work for later pass requireOnline false, so scheduling a message
// still works while the phone is briefly offline.
func (s *Server) gatewayDevice(ctx context.Context, requested string, requireOnline bool) (*store.Device, error) {
	key := apiKeyFrom(ctx)
	requested = strings.TrimSpace(requested)
	if requested == "" && key != nil {
		requested = strings.TrimSpace(key.DeviceID)
	}
	if requested != "" {
		dev, err := s.db.DeviceByID(ctx, requested)
		if err != nil {
			if errors.Is(err, store.ErrNotFound) {
				return nil, errors.New("perangkat tidak ditemukan")
			}
			return nil, err
		}
		return dev, nil
	}

	devices, err := s.db.ListDevices(ctx)
	if err != nil {
		return nil, err
	}
	for _, d := range devices {
		if s.wa != nil && s.wa.IsConnected(d.ID) {
			return d, nil
		}
	}
	for _, d := range devices {
		if d.Status == store.DeviceConnected {
			return d, nil
		}
	}
	if !requireOnline && len(devices) > 0 {
		return devices[0], nil
	}
	if len(devices) == 0 {
		return nil, errors.New("belum ada perangkat yang terdaftar")
	}
	return nil, errors.New("tidak ada perangkat yang terhubung")
}

// gwStatus answers GET /api/v1/status.
func (s *Server) gwStatus(w http.ResponseWriter, r *http.Request) {
	devices, err := s.db.ListDevices(r.Context())
	if err != nil {
		s.fail(w, r, err, "gagal memuat perangkat")
		return
	}
	out := make([]map[string]any, 0, len(devices))
	for _, d := range devices {
		connected := false
		status := d.Status
		if s.wa != nil {
			connected = s.wa.IsConnected(d.ID)
			if live := s.wa.Status(d.ID); live != "" {
				status = live
			}
		}
		out = append(out, map[string]any{
			"id":        d.ID,
			"name":      d.Name,
			"jid":       d.JID,
			"status":    status,
			"connected": connected,
		})
	}
	writeJSON(w, http.StatusOK, map[string]any{"devices": out})
}

// gwSendRequest is the body of POST /api/v1/send.
type gwSendRequest struct {
	DeviceID string `json:"device_id"`
	To       string `json:"to"`
	Message  string `json:"message"`
}

// gwSend answers POST /api/v1/send.
func (s *Server) gwSend(w http.ResponseWriter, r *http.Request) {
	var req gwSendRequest
	if !decodeBody(w, r, &req) {
		return
	}
	text := strings.TrimSpace(req.Message)
	if text == "" {
		writeErr(w, http.StatusBadRequest, "pesan wajib diisi")
		return
	}
	if len([]rune(text)) > maxMessageRunes {
		writeErr(w, http.StatusBadRequest, "pesan terlalu panjang, maksimal 4096 karakter")
		return
	}
	if !s.waReady(w) {
		return
	}
	jid, err := s.wa.ResolveJID(strings.TrimSpace(req.To))
	if err != nil {
		writeErr(w, http.StatusBadRequest, "nomor tujuan tidak valid")
		return
	}
	dev, err := s.gatewayDevice(r.Context(), req.DeviceID, true)
	if err != nil {
		writeErr(w, http.StatusBadRequest, err.Error())
		return
	}
	msg, err := s.wa.SendText(r.Context(), dev.ID, jid.String(), text, store.SourceAPI)
	if err != nil {
		s.log.Warn("httpapi: gateway gagal mengirim pesan", "err", err, "device", dev.ID)
		writeErr(w, http.StatusBadGateway, "gagal mengirim pesan: "+err.Error())
		return
	}
	writeJSON(w, http.StatusOK, map[string]any{
		"id":            msg.ID,
		"wa_message_id": msg.WAMessageID,
		"chat_jid":      msg.ChatJID,
		"status":        "sent",
	})
}

// gwLocationRequest is the body of POST /api/v1/send-location.
type gwLocationRequest struct {
	DeviceID string   `json:"device_id"`
	To       string   `json:"to"`
	Lat      *float64 `json:"lat"`
	Lon      *float64 `json:"lon"`
	Name     string   `json:"name"`
	Address  string   `json:"address"`
}

// gwSendLocation answers POST /api/v1/send-location.
func (s *Server) gwSendLocation(w http.ResponseWriter, r *http.Request) {
	var req gwLocationRequest
	if !decodeBody(w, r, &req) {
		return
	}
	if strings.TrimSpace(req.To) == "" {
		writeErr(w, http.StatusBadRequest, "nomor tujuan wajib diisi")
		return
	}
	if req.Lat == nil || req.Lon == nil {
		writeErr(w, http.StatusBadRequest, "lintang (lat) dan bujur (lon) wajib diisi")
		return
	}
	if !validCoordinates(*req.Lat, *req.Lon) {
		writeErr(w, http.StatusBadRequest, "koordinat di luar rentang: lintang -90 sampai 90, bujur -180 sampai 180")
		return
	}
	name := strings.TrimSpace(req.Name)
	address := strings.TrimSpace(req.Address)
	if len([]rune(name)) > maxLocationNameRunes {
		writeErr(w, http.StatusBadRequest, "nama lokasi terlalu panjang, maksimal 255 karakter")
		return
	}
	if len([]rune(address)) > maxLocationAddressRunes {
		writeErr(w, http.StatusBadRequest, "alamat terlalu panjang, maksimal 512 karakter")
		return
	}
	if !s.waReady(w) {
		return
	}
	jid, err := s.wa.ResolveJID(strings.TrimSpace(req.To))
	if err != nil {
		writeErr(w, http.StatusBadRequest, "nomor tujuan tidak valid")
		return
	}
	dev, err := s.gatewayDevice(r.Context(), req.DeviceID, true)
	if err != nil {
		writeErr(w, http.StatusBadRequest, err.Error())
		return
	}
	loc := wa.Location{Latitude: *req.Lat, Longitude: *req.Lon, Name: name, Address: address}
	msg, err := s.wa.SendLocation(r.Context(), dev.ID, jid.String(), loc, store.SourceAPI)
	if err != nil {
		s.log.Warn("httpapi: gateway gagal mengirim lokasi", "err", err, "device", dev.ID)
		writeErr(w, http.StatusBadGateway, "gagal mengirim lokasi: "+err.Error())
		return
	}
	writeJSON(w, http.StatusOK, map[string]any{
		"id":            msg.ID,
		"wa_message_id": msg.WAMessageID,
		"chat_jid":      msg.ChatJID,
		"status":        "sent",
	})
}

// gwBulkRequest is the body of POST /api/v1/send-bulk.
type gwBulkRequest struct {
	DeviceID string   `json:"device_id"`
	To       []string `json:"to"`
	Message  string   `json:"message"`
	DelayMS  int      `json:"delay_ms"`
}

// gwSendBulk answers POST /api/v1/send-bulk and hands the work to a background
// goroutine so the caller is not blocked by the inter-message delay.
func (s *Server) gwSendBulk(w http.ResponseWriter, r *http.Request) {
	var req gwBulkRequest
	if !decodeBody(w, r, &req) {
		return
	}
	text := strings.TrimSpace(req.Message)
	if text == "" {
		writeErr(w, http.StatusBadRequest, "pesan wajib diisi")
		return
	}
	if len(req.To) == 0 {
		writeErr(w, http.StatusBadRequest, "daftar nomor tujuan wajib diisi")
		return
	}
	if len(req.To) > maxBulkTargets {
		writeErr(w, http.StatusBadRequest, "maksimal 500 nomor tujuan per permintaan")
		return
	}
	if req.DelayMS < 0 || req.DelayMS > 60000 {
		writeErr(w, http.StatusBadRequest, "delay_ms harus di antara 0 dan 60000")
		return
	}
	if !s.waReady(w) {
		return
	}

	targets := make([]string, 0, len(req.To))
	for _, raw := range req.To {
		raw = strings.TrimSpace(raw)
		if raw == "" {
			continue
		}
		jid, err := s.wa.ResolveJID(raw)
		if err != nil {
			writeErr(w, http.StatusBadRequest, "nomor tujuan tidak valid: "+raw)
			return
		}
		targets = append(targets, jid.String())
	}
	if len(targets) == 0 {
		writeErr(w, http.StatusBadRequest, "daftar nomor tujuan wajib diisi")
		return
	}

	dev, err := s.gatewayDevice(r.Context(), req.DeviceID, true)
	if err != nil {
		writeErr(w, http.StatusBadRequest, err.Error())
		return
	}

	delay := time.Duration(req.DelayMS) * time.Millisecond
	ctx := context.WithoutCancel(r.Context())
	go s.runBulk(ctx, dev.ID, targets, text, delay)

	writeJSON(w, http.StatusAccepted, map[string]any{"queued": len(targets)})
}

// runBulk performs the queued bulk send, pausing between recipients.
func (s *Server) runBulk(ctx context.Context, deviceID string, targets []string, text string, delay time.Duration) {
	defer func() {
		if rec := recover(); rec != nil {
			s.log.Error("httpapi: panic saat pengiriman massal", "panic", rec)
		}
	}()
	sent, failed := 0, 0
	for i, jid := range targets {
		if i > 0 && delay > 0 {
			timer := time.NewTimer(delay)
			select {
			case <-ctx.Done():
				timer.Stop()
				return
			case <-timer.C:
			}
		}
		sendCtx, cancel := context.WithTimeout(ctx, 60*time.Second)
		_, err := s.wa.SendText(sendCtx, deviceID, jid, text, store.SourceAPI)
		cancel()
		if err != nil {
			failed++
			s.log.Warn("httpapi: pengiriman massal gagal", "err", err, "to", jid)
			continue
		}
		sent++
	}
	s.db.Log(ctx, "gateway", "gateway.send_bulk", itoa(sent)+" terkirim, "+itoa(failed)+" gagal")
	if s.hub != nil {
		s.hub.Broadcast("notice", map[string]any{
			"level": "info",
			"text":  "Pengiriman massal selesai: " + itoa(sent) + " terkirim, " + itoa(failed) + " gagal.",
		})
	}
}

// gwScheduleRequest is the body of POST /api/v1/schedule.
type gwScheduleRequest struct {
	DeviceID string `json:"device_id"`
	Name     string `json:"name"`
	To       string `json:"to"`
	Message  string `json:"message"`
	RunAt    string `json:"run_at"`
	CronExpr string `json:"cron_expr"`
}

// gwSchedule answers POST /api/v1/schedule.
func (s *Server) gwSchedule(w http.ResponseWriter, r *http.Request) {
	var req gwScheduleRequest
	if !decodeBody(w, r, &req) {
		return
	}
	text := strings.TrimSpace(req.Message)
	if text == "" {
		writeErr(w, http.StatusBadRequest, "pesan wajib diisi")
		return
	}
	target, err := s.resolveTarget(req.To)
	if err != nil {
		writeErr(w, http.StatusBadRequest, err.Error())
		return
	}
	dev, err := s.gatewayDevice(r.Context(), req.DeviceID, false)
	if err != nil {
		writeErr(w, http.StatusBadRequest, err.Error())
		return
	}

	sc := &store.Schedule{
		DeviceID:  dev.ID,
		Name:      strings.TrimSpace(req.Name),
		TargetJID: target,
		Message:   text,
		Status:    "active",
		CreatedBy: "gateway",
	}
	if sc.Name == "" {
		sc.Name = "Gateway " + time.Now().In(s.loc).Format("02 Jan 15:04")
	}

	switch {
	case strings.TrimSpace(req.CronExpr) != "":
		sc.Mode = "cron"
		sc.CronExpr = strings.TrimSpace(req.CronExpr)
		next, err := scheduler.NextRun(sc.CronExpr, time.Now(), s.loc)
		if err != nil {
			writeErr(w, http.StatusBadRequest, "ekspresi cron tidak valid")
			return
		}
		sc.NextRunAt = next
	case strings.TrimSpace(req.RunAt) != "":
		t, err := s.parseTime(req.RunAt)
		if err != nil {
			writeErr(w, http.StatusBadRequest, "run_at tidak valid, gunakan format RFC3339")
			return
		}
		sc.Mode = "once"
		sc.RunAt = &t
		next := t
		sc.NextRunAt = &next
	default:
		writeErr(w, http.StatusBadRequest, "run_at atau cron_expr wajib diisi")
		return
	}

	if err := s.db.CreateSchedule(r.Context(), sc); err != nil {
		s.fail(w, r, err, "gagal menyimpan jadwal")
		return
	}
	s.db.Log(r.Context(), "gateway", "gateway.schedule", sc.Name)
	writeJSON(w, http.StatusCreated, sc)
}

// gwChats answers GET /api/v1/chats.
func (s *Server) gwChats(w http.ResponseWriter, r *http.Request) {
	q := r.URL.Query()
	deviceID := strings.TrimSpace(q.Get("device_id"))
	if deviceID == "" {
		if key := apiKeyFrom(r.Context()); key != nil {
			deviceID = strings.TrimSpace(key.DeviceID)
		}
	}
	kind := strings.ToLower(strings.TrimSpace(q.Get("kind")))
	switch kind {
	case "", "all", "private", "group", "unread", "ai", "manual":
	default:
		writeErr(w, http.StatusBadRequest, "filter kind tidak dikenal")
		return
	}
	chats, err := s.db.ListChats(r.Context(), store.ChatFilter{
		DeviceID: deviceID,
		Kind:     kind,
		Search:   strings.TrimSpace(q.Get("q")),
		Limit:    intQuery(r, "limit", 100, 1, 500),
		Offset:   intQuery(r, "offset", 0, 0, 1_000_000),
	})
	if err != nil {
		s.fail(w, r, err, "gagal memuat daftar percakapan")
		return
	}
	if chats == nil {
		chats = []*store.Chat{}
	}
	writeJSON(w, http.StatusOK, chats)
}

// gwMessages answers GET /api/v1/messages.
func (s *Server) gwMessages(w http.ResponseWriter, r *http.Request) {
	raw := strings.TrimSpace(r.URL.Query().Get("jid"))
	if raw == "" {
		writeErr(w, http.StatusBadRequest, "parameter jid wajib diisi")
		return
	}
	jid, err := s.resolveTarget(raw)
	if err != nil {
		writeErr(w, http.StatusBadRequest, "nomor tujuan tidak valid")
		return
	}
	dev, err := s.gatewayDevice(r.Context(), r.URL.Query().Get("device_id"), false)
	if err != nil {
		writeErr(w, http.StatusBadRequest, err.Error())
		return
	}
	chat, err := s.db.ChatByJID(r.Context(), dev.ID, jid)
	if err != nil {
		if errors.Is(err, store.ErrNotFound) {
			writeJSON(w, http.StatusOK, []*store.Message{})
			return
		}
		s.fail(w, r, err, "gagal memuat percakapan")
		return
	}
	msgs, err := s.db.ListMessages(r.Context(), chat.ID, intQuery(r, "limit", 50, 1, 300), 0)
	if err != nil {
		s.fail(w, r, err, "gagal memuat pesan")
		return
	}
	if msgs == nil {
		msgs = []*store.Message{}
	}
	writeJSON(w, http.StatusOK, msgs)
}
