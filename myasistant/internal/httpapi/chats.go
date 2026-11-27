package httpapi

import (
	"errors"
	"math"
	"net/http"
	"strconv"
	"strings"
	"time"

	"github.com/ragil/myasistant/internal/store"
	"github.com/ragil/myasistant/internal/wa"
)

// maxMessageRunes caps a single outgoing WhatsApp text.
const maxMessageRunes = 4096

const (
	// maxForwardTargets caps how many chats one forward request may address.
	maxForwardTargets = 20
	// editWindow is how long after sending WhatsApp still allows an edit.
	editWindow = 15 * time.Minute
	// maxLocationNameRunes and maxLocationAddressRunes cap the location labels.
	maxLocationNameRunes    = 255
	maxLocationAddressRunes = 512
)

// chat loads the {id} path chat or writes the error response itself.
func (s *Server) chat(w http.ResponseWriter, r *http.Request) (*store.Chat, bool) {
	id, err := idParam(r)
	if err != nil {
		writeErr(w, http.StatusBadRequest, "id percakapan tidak valid")
		return nil, false
	}
	c, err := s.db.ChatByID(r.Context(), id)
	if err != nil {
		s.fail(w, r, err, "gagal memuat percakapan")
		return nil, false
	}
	return c, true
}

// apiListChats answers GET /api/chats.
func (s *Server) apiListChats(w http.ResponseWriter, r *http.Request) {
	q := r.URL.Query()
	kind := strings.ToLower(strings.TrimSpace(q.Get("kind")))
	switch kind {
	case "", "all", "private", "group", "unread", "ai", "manual":
	default:
		writeErr(w, http.StatusBadRequest, "filter kind tidak dikenal")
		return
	}
	filter := store.ChatFilter{
		DeviceID: strings.TrimSpace(q.Get("device_id")),
		Kind:     kind,
		Search:   strings.TrimSpace(q.Get("q")),
		Archived: boolQuery(r, "archived"),
		Limit:    intQuery(r, "limit", 100, 1, 500),
		Offset:   intQuery(r, "offset", 0, 0, 1_000_000),
	}
	chats, err := s.db.ListChats(r.Context(), filter)
	if err != nil {
		s.fail(w, r, err, "gagal memuat daftar percakapan")
		return
	}
	if chats == nil {
		chats = []*store.Chat{}
	}
	writeJSON(w, http.StatusOK, chats)
}

// apiGetChat answers GET /api/chats/{id}.
func (s *Server) apiGetChat(w http.ResponseWriter, r *http.Request) {
	c, ok := s.chat(w, r)
	if !ok {
		return
	}
	out := map[string]any{"chat": c}
	if dev, err := s.db.DeviceByID(r.Context(), c.DeviceID); err == nil {
		out["device"] = s.view(dev)
	} else {
		out["device"] = nil
	}
	writeJSON(w, http.StatusOK, out)
}

// apiListMessages answers GET /api/chats/{id}/messages, oldest first.
func (s *Server) apiListMessages(w http.ResponseWriter, r *http.Request) {
	c, ok := s.chat(w, r)
	if !ok {
		return
	}
	limit := intQuery(r, "limit", 60, 1, 300)
	var before int64
	if raw := strings.TrimSpace(r.URL.Query().Get("before")); raw != "" {
		v, err := strconv.ParseInt(raw, 10, 64)
		if err != nil || v < 0 {
			writeErr(w, http.StatusBadRequest, "parameter before tidak valid")
			return
		}
		before = v
	}
	msgs, err := s.db.ListMessages(r.Context(), c.ID, limit, before)
	if err != nil {
		s.fail(w, r, err, "gagal memuat pesan")
		return
	}
	if msgs == nil {
		msgs = []*store.Message{}
	}
	writeJSON(w, http.StatusOK, msgs)
}

// sendMessageRequest is the body of POST /api/chats/{id}/messages.
type sendMessageRequest struct {
	Text   string `json:"text"`
	KeepAI bool   `json:"keep_ai"`
}

// apiSendMessage sends an operator reply and, unless the caller opted out,
// takes the conversation over from the AI.
func (s *Server) apiSendMessage(w http.ResponseWriter, r *http.Request) {
	c, ok := s.chat(w, r)
	if !ok {
		return
	}
	var req sendMessageRequest
	if !decodeBody(w, r, &req) {
		return
	}
	text := strings.TrimSpace(req.Text)
	if text == "" {
		writeErr(w, http.StatusBadRequest, "pesan wajib diisi")
		return
	}
	if len([]rune(text)) > maxMessageRunes {
		writeErr(w, http.StatusBadRequest, "pesan terlalu panjang, maksimal 4096 karakter")
		return
	}
	var msg *store.Message
	if c.IsApp() {
		// A customer-app chat is answered through billing, not WhatsApp.
		m, ok := s.sendAppManual(w, r, c, text)
		if !ok {
			return
		}
		msg = m
	} else {
		if !s.waReady(w) {
			return
		}
		m, err := s.wa.SendText(r.Context(), c.DeviceID, c.JID, text, store.SourceManual)
		if err != nil {
			s.fail(w, r, err, "gagal mengirim pesan")
			return
		}
		msg = m
	}

	if !req.KeepAI && s.bot != nil {
		user := userFrom(r.Context())
		by := ""
		if user != nil {
			by = user.Username
		}
		if err := s.bot.Takeover(r.Context(), c, by); err != nil {
			s.log.Warn("httpapi: gagal mengambil alih percakapan", "err", err, "chat_id", c.ID)
		}
	}
	if s.bot != nil {
		s.bot.NoteHumanReply(r.Context(), c, text, actor(r))
	}
	s.audit(r, "chat.send", c.Name)
	writeJSON(w, http.StatusCreated, msg)
}

// apiMarkChatRead answers POST /api/chats/{id}/read.
func (s *Server) apiMarkChatRead(w http.ResponseWriter, r *http.Request) {
	c, ok := s.chat(w, r)
	if !ok {
		return
	}
	if err := s.db.MarkChatRead(r.Context(), c.ID); err != nil {
		s.fail(w, r, err, "gagal menandai percakapan terbaca")
		return
	}
	if fresh, err := s.db.ChatByID(r.Context(), c.ID); err == nil && s.hub != nil {
		s.hub.Broadcast("chat", fresh)
	}
	writeJSON(w, http.StatusOK, map[string]any{"ok": true})
}

// chatPatchRequest is the body of PATCH /api/chats/{id}.
type chatPatchRequest struct {
	Pinned   *bool `json:"pinned"`
	Archived *bool `json:"archived"`
}

// apiPatchChat answers PATCH /api/chats/{id}.
func (s *Server) apiPatchChat(w http.ResponseWriter, r *http.Request) {
	c, ok := s.chat(w, r)
	if !ok {
		return
	}
	var req chatPatchRequest
	if !decodeBody(w, r, &req) {
		return
	}
	pinned := boolOr(req.Pinned, c.Pinned)
	archived := boolOr(req.Archived, c.Archived)
	if err := s.db.SetChatFlags(r.Context(), c.ID, pinned, archived); err != nil {
		s.fail(w, r, err, "gagal menyimpan percakapan")
		return
	}
	fresh, err := s.db.ChatByID(r.Context(), c.ID)
	if err != nil {
		s.fail(w, r, err, "gagal memuat percakapan")
		return
	}
	if s.hub != nil {
		s.hub.Broadcast("chat", fresh)
	}
	writeJSON(w, http.StatusOK, fresh)
}

// chatModeRequest is the body of POST /api/chats/{id}/mode.
type chatModeRequest struct {
	Mode    string `json:"mode"`
	Minutes int    `json:"minutes"`
}

// apiChatMode switches a conversation between the AI, a human and silence.
func (s *Server) apiChatMode(w http.ResponseWriter, r *http.Request) {
	c, ok := s.chat(w, r)
	if !ok {
		return
	}
	var req chatModeRequest
	if !decodeBody(w, r, &req) {
		return
	}
	mode := strings.ToLower(strings.TrimSpace(req.Mode))
	switch mode {
	case store.AIModeAuto, store.AIModeManual, store.AIModeOff:
	default:
		writeErr(w, http.StatusBadRequest, "mode harus auto, manual atau off")
		return
	}

	by := ""
	var until *time.Time
	if mode == store.AIModeManual {
		if u := userFrom(r.Context()); u != nil {
			by = u.Username
		}
		minutes := req.Minutes
		if minutes <= 0 {
			minutes = s.settingInt(r, "bot.takeover_minutes", 30)
		}
		if minutes > 7*24*60 {
			writeErr(w, http.StatusBadRequest, "durasi maksimal 7 hari")
			return
		}
		if minutes > 0 {
			t := time.Now().Add(time.Duration(minutes) * time.Minute)
			until = &t
		}
	}

	if err := s.db.SetChatAIMode(r.Context(), c.ID, mode, by, until); err != nil {
		s.fail(w, r, err, "gagal mengubah mode percakapan")
		return
	}
	fresh, err := s.db.ChatByID(r.Context(), c.ID)
	if err != nil {
		s.fail(w, r, err, "gagal memuat percakapan")
		return
	}
	s.audit(r, "chat.mode", c.Name+" → "+mode)
	if s.hub != nil {
		s.hub.Broadcast("chat", fresh)
	}
	writeJSON(w, http.StatusOK, fresh)
}

// suggestRequest is the body of POST /api/chats/{id}/suggest.
type suggestRequest struct {
	Hint string `json:"hint"`
}

// apiSuggestReply drafts a reply the operator can edit before sending.
func (s *Server) apiSuggestReply(w http.ResponseWriter, r *http.Request) {
	c, ok := s.chat(w, r)
	if !ok {
		return
	}
	var req suggestRequest
	if !decodeBody(w, r, &req) {
		return
	}
	if s.bot == nil {
		writeErr(w, http.StatusServiceUnavailable, "mesin AI belum siap")
		return
	}
	text, err := s.bot.Suggest(r.Context(), c, strings.TrimSpace(req.Hint))
	if err != nil {
		s.log.Warn("httpapi: gagal membuat saran balasan", "err", err, "chat_id", c.ID)
		writeErr(w, http.StatusBadGateway, "gagal membuat saran balasan: "+err.Error())
		return
	}
	writeJSON(w, http.StatusOK, map[string]any{"text": text})
}

// chatReportRequest is the body of POST /api/chats/{id}/report.
type chatReportRequest struct {
	Hours  int    `json:"hours"`
	Prompt string `json:"prompt"`
}

// apiChatReport summarises the recent conversation window on demand.
func (s *Server) apiChatReport(w http.ResponseWriter, r *http.Request) {
	c, ok := s.chat(w, r)
	if !ok {
		return
	}
	var req chatReportRequest
	if !decodeBody(w, r, &req) {
		return
	}
	hours := req.Hours
	if hours <= 0 {
		hours = 24
	}
	if hours > 24*30 {
		writeErr(w, http.StatusBadRequest, "rentang laporan maksimal 30 hari")
		return
	}
	if s.scheduler == nil {
		writeErr(w, http.StatusServiceUnavailable, "penjadwal belum siap")
		return
	}
	to := time.Now()
	from := to.Add(-time.Duration(hours) * time.Hour)
	report, err := s.scheduler.BuildReport(r.Context(), c.DeviceID, c.JID, from, to,
		strings.TrimSpace(req.Prompt), nil, "dashboard", "")
	if err != nil {
		s.log.Warn("httpapi: gagal membuat laporan", "err", err, "chat_id", c.ID)
		writeErr(w, http.StatusBadGateway, "gagal membuat laporan: "+err.Error())
		return
	}
	s.audit(r, "report.manual", c.Name)
	writeJSON(w, http.StatusCreated, report)
}

// settingInt reads an integer setting with a fallback.
func (s *Server) settingInt(r *http.Request, key string, def int) int {
	raw := strings.TrimSpace(s.db.GetSetting(r.Context(), key, ""))
	if raw == "" {
		return def
	}
	v, err := strconv.Atoi(raw)
	if err != nil || v < 0 {
		return def
	}
	return v
}

// validCoordinates reports whether lat and lon are finite and inside the
// WGS84 ranges (-90..90 and -180..180).
func validCoordinates(lat, lon float64) bool {
	if math.IsNaN(lat) || math.IsInf(lat, 0) || math.IsNaN(lon) || math.IsInf(lon, 0) {
		return false
	}
	return lat >= -90 && lat <= 90 && lon >= -180 && lon <= 180
}

// locationRequest is the body of POST /api/chats/{id}/location.
type locationRequest struct {
	Lat     *float64 `json:"lat"`
	Lon     *float64 `json:"lon"`
	Name    string   `json:"name"`
	Address string   `json:"address"`
	KeepAI  bool     `json:"keep_ai"`
}

// apiSendLocation sends a location pin to a chat and, unless the caller opted
// out, takes the conversation over from the AI like a manual text reply.
func (s *Server) apiSendLocation(w http.ResponseWriter, r *http.Request) {
	c, ok := s.chat(w, r)
	if !ok || refuseAppChat(w, c) {
		return
	}
	var req locationRequest
	if !decodeBody(w, r, &req) {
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

	loc := wa.Location{Latitude: *req.Lat, Longitude: *req.Lon, Name: name, Address: address}
	msg, err := s.wa.SendLocation(r.Context(), c.DeviceID, c.JID, loc, store.SourceManual)
	if err != nil {
		s.fail(w, r, err, "gagal mengirim lokasi")
		return
	}

	if !req.KeepAI && s.bot != nil {
		user := userFrom(r.Context())
		by := ""
		if user != nil {
			by = user.Username
		}
		if err := s.bot.Takeover(r.Context(), c, by); err != nil {
			s.log.Warn("httpapi: gagal mengambil alih percakapan", "err", err, "chat_id", c.ID)
		}
	}
	s.audit(r, "chat.location", c.Name)
	writeJSON(w, http.StatusCreated, msg)
}

// forwardRequest is the body of POST /api/chats/{id}/forward.
type forwardRequest struct {
	MessageID int64   `json:"message_id"`
	Targets   []int64 `json:"targets"`
}

// forwardFailure describes one forward target that could not be reached.
type forwardFailure struct {
	ChatID int64  `json:"chat_id"`
	Error  string `json:"error"`
}

// apiForwardMessage forwards one stored message to up to 20 chats. A failing
// target is reported in the response and never aborts the remaining ones.
func (s *Server) apiForwardMessage(w http.ResponseWriter, r *http.Request) {
	c, ok := s.chat(w, r)
	if !ok {
		return
	}
	var req forwardRequest
	if !decodeBody(w, r, &req) {
		return
	}
	if req.MessageID <= 0 {
		writeErr(w, http.StatusBadRequest, "message_id wajib diisi")
		return
	}
	if len(req.Targets) == 0 {
		writeErr(w, http.StatusBadRequest, "pilih minimal satu chat tujuan")
		return
	}
	if len(req.Targets) > maxForwardTargets {
		writeErr(w, http.StatusBadRequest, "maksimal 20 chat tujuan per teruskan")
		return
	}
	seen := make(map[int64]bool, len(req.Targets))
	targets := make([]int64, 0, len(req.Targets))
	for _, id := range req.Targets {
		if id <= 0 {
			writeErr(w, http.StatusBadRequest, "id chat tujuan tidak valid")
			return
		}
		if !seen[id] {
			seen[id] = true
			targets = append(targets, id)
		}
	}

	src, err := s.db.MessageByID(r.Context(), req.MessageID)
	if err != nil {
		s.fail(w, r, err, "gagal memuat pesan")
		return
	}
	if src.ChatID != c.ID {
		writeErr(w, http.StatusBadRequest, "pesan bukan bagian dari percakapan ini")
		return
	}
	if src.MediaType != "" && src.MediaType != "location" {
		writeErr(w, http.StatusBadRequest, "pesan media belum bisa diteruskan, hanya teks dan lokasi")
		return
	}
	if src.MediaType == "" && strings.TrimSpace(src.Body) == "" {
		writeErr(w, http.StatusBadRequest, "pesan kosong tidak bisa diteruskan")
		return
	}
	if !s.waReady(w) {
		return
	}

	sent := make([]*store.Message, 0, len(targets))
	failed := make([]forwardFailure, 0)
	for _, id := range targets {
		target, err := s.db.ChatByID(r.Context(), id)
		if err != nil {
			msg := "gagal memuat percakapan tujuan"
			if errors.Is(err, store.ErrNotFound) {
				msg = "percakapan tujuan tidak ditemukan"
			}
			failed = append(failed, forwardFailure{ChatID: id, Error: msg})
			continue
		}
		m, err := s.wa.ForwardMessage(r.Context(), target.DeviceID, src, target.JID, store.SourceManual)
		if err != nil {
			s.log.Warn("httpapi: gagal meneruskan pesan", "err", err, "chat_id", id)
			msg := "gagal meneruskan pesan: " + err.Error()
			if errors.Is(err, wa.ErrNotConnected) {
				msg = "perangkat tujuan belum terhubung"
			}
			failed = append(failed, forwardFailure{ChatID: id, Error: msg})
			continue
		}
		sent = append(sent, m)
	}
	s.audit(r, "chat.forward", c.Name)
	writeJSON(w, http.StatusOK, map[string]any{
		"sent":     len(sent),
		"failed":   failed,
		"messages": sent,
	})
}

// editMessageRequest is the body of PATCH /api/messages/{id}.
type editMessageRequest struct {
	Text string `json:"text"`
}

// apiEditMessage edits the text of one of our own messages within the 15
// minute window WhatsApp allows.
func (s *Server) apiEditMessage(w http.ResponseWriter, r *http.Request) {
	id, err := idParam(r)
	if err != nil {
		writeErr(w, http.StatusBadRequest, "id pesan tidak valid")
		return
	}
	var req editMessageRequest
	if !decodeBody(w, r, &req) {
		return
	}
	text := strings.TrimSpace(req.Text)
	if text == "" {
		writeErr(w, http.StatusBadRequest, "teks baru wajib diisi")
		return
	}
	if len([]rune(text)) > maxMessageRunes {
		writeErr(w, http.StatusBadRequest, "pesan terlalu panjang, maksimal 4096 karakter")
		return
	}
	m, err := s.db.MessageByID(r.Context(), id)
	if err != nil {
		s.fail(w, r, err, "gagal memuat pesan")
		return
	}
	if !m.FromMe {
		writeErr(w, http.StatusBadRequest, "hanya pesan yang Anda kirim sendiri yang bisa disunting")
		return
	}
	if m.MediaType != "" {
		writeErr(w, http.StatusBadRequest, "hanya pesan teks yang bisa disunting, bukan media atau lokasi")
		return
	}
	if time.Since(m.Timestamp) > editWindow {
		writeErr(w, http.StatusBadRequest, "pesan sudah lebih dari 15 menit, tidak bisa disunting lagi")
		return
	}
	if store.IsAppDevice(m.DeviceID) {
		writeErr(w, http.StatusConflict, wa.ErrAppChannel.Error())
		return
	}
	if !s.waReady(w) {
		return
	}

	if err := s.wa.EditMessage(r.Context(), m.DeviceID, m.ChatJID, m.WAMessageID, text); err != nil {
		s.fail(w, r, err, "gagal menyunting pesan")
		return
	}
	fresh, err := s.db.MessageByID(r.Context(), id)
	if err != nil {
		s.fail(w, r, err, "gagal memuat pesan")
		return
	}
	s.audit(r, "message.edit", m.ChatJID)
	writeJSON(w, http.StatusOK, fresh)
}
