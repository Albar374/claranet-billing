package httpapi

import (
	"encoding/json"
	"errors"
	"io"
	"net/http"
	"strings"

	"github.com/ragil/myasistant/internal/appchat"
	"github.com/ragil/myasistant/internal/store"
	"github.com/ragil/myasistant/internal/wa"
)

// maxInboundBody caps one inbound request. A message is at most 4096 runes;
// the rest is a handful of ids.
const maxInboundBody = 64 << 10

// decodeLenient reads a JSON body without rejecting unknown fields: billing is
// a separate deployment and may add fields before this side knows them.
func decodeLenient(w http.ResponseWriter, r *http.Request, v any) bool {
	dec := json.NewDecoder(io.LimitReader(r.Body, maxInboundBody))
	if err := dec.Decode(v); err != nil {
		writeErr(w, http.StatusBadRequest, "format JSON tidak valid: "+err.Error())
		return false
	}
	return true
}

// appReady answers 503 when the app channel is not wired or switched off, so
// billing falls back to its own answer.
func (s *Server) appReady(w http.ResponseWriter, r *http.Request) bool {
	if s.app == nil {
		writeErr(w, http.StatusServiceUnavailable, "kanal aplikasi pelanggan belum siap")
		return false
	}
	if !s.app.Enabled(r.Context()) {
		writeErr(w, http.StatusServiceUnavailable, appchat.ErrDisabled.Error())
		return false
	}
	return true
}

// gwInbound answers POST /api/v1/inbound: one customer message from the app,
// relayed by billing. The message is stored and the reply pipeline started in
// the background; the answer goes back to billing's callback later.
func (s *Server) gwInbound(w http.ResponseWriter, r *http.Request) {
	var req appchat.InboundRequest
	if !decodeLenient(w, r, &req) {
		return
	}
	if err := req.Validate(); err != nil {
		writeErr(w, http.StatusUnprocessableEntity, err.Error())
		return
	}
	if !s.appReady(w, r) {
		return
	}
	res, err := s.app.Accept(r.Context(), &req)
	if err != nil {
		if errors.Is(err, appchat.ErrDisabled) {
			writeErr(w, http.StatusServiceUnavailable, err.Error())
			return
		}
		s.fail(w, r, err, "gagal menerima pesan aplikasi")
		return
	}
	out := map[string]any{"accepted": true, "chat_id": res.ChatID}
	if res.Duplicate {
		out["duplicate"] = true
	}
	writeJSON(w, http.StatusAccepted, out)
}

// gwInboundMode answers POST /api/v1/inbound/mode: billing's CS took the
// conversation over ("manual") or gave it back to the bot ("auto").
func (s *Server) gwInboundMode(w http.ResponseWriter, r *http.Request) {
	var req appchat.ModeRequest
	if !decodeLenient(w, r, &req) {
		return
	}
	if err := req.Validate(); err != nil {
		writeErr(w, http.StatusUnprocessableEntity, err.Error())
		return
	}
	if s.app == nil {
		writeErr(w, http.StatusServiceUnavailable, "kanal aplikasi pelanggan belum siap")
		return
	}
	chatID, found, err := s.app.SetMode(r.Context(), &req)
	if err != nil {
		s.fail(w, r, err, "gagal mengubah mode percakapan aplikasi")
		return
	}
	out := map[string]any{"ok": true, "mode": req.Mode, "chat_id": nil, "applied": found}
	if found {
		out["chat_id"] = chatID
	}
	writeJSON(w, http.StatusOK, out)
}

// refuseAppChat answers 409 for a WhatsApp-only action (location, media) on
// a customer-app chat, and reports whether it did.
func refuseAppChat(w http.ResponseWriter, c *store.Chat) bool {
	if c == nil || !c.IsApp() {
		return false
	}
	writeErr(w, http.StatusConflict, wa.ErrAppChannel.Error())
	return true
}

// sendAppManual delivers an operator's inbox reply to an app chat through
// billing, under the operator's display name.
func (s *Server) sendAppManual(w http.ResponseWriter, r *http.Request, c *store.Chat, text string) (*store.Message, bool) {
	if s.app == nil {
		writeErr(w, http.StatusServiceUnavailable, "kanal aplikasi pelanggan belum siap")
		return nil, false
	}
	name := ""
	if u := userFrom(r.Context()); u != nil {
		name = strings.TrimSpace(u.DisplayName)
		if name == "" {
			name = u.Username
		}
	}
	msg, err := s.app.SendManual(r.Context(), c, text, name)
	if err != nil {
		switch {
		case errors.Is(err, appchat.ErrNoBilling):
			writeErr(w, http.StatusConflict, err.Error())
		case errors.Is(err, appchat.ErrChatNotFound):
			writeErr(w, http.StatusNotFound, err.Error())
		default:
			s.log.Error("httpapi: gagal mengirim balasan ke aplikasi", "err", err, "chat_id", c.ID)
			writeErr(w, http.StatusBadGateway, "gagal mengirim pesan ke aplikasi pelanggan: "+err.Error())
		}
		return nil, false
	}
	return msg, true
}
