package httpapi

import (
	"errors"
	"net/http"
	"strings"

	"github.com/go-chi/chi/v5"
	"github.com/ragil/myasistant/internal/bot"
	"github.com/ragil/myasistant/internal/store"
)

// Conversation memory, from the operator's side.
//
// The assistant writes its own memory in the background; these endpoints exist
// because memory that only the model can see is memory nobody can correct. An
// operator needs to read what is remembered about a customer (that is the
// analysis half), fix a note that is wrong, and erase the lot on request.

// memoryResponse is what the chat room's memory panel renders.
type memoryResponse struct {
	Summary string            `json:"summary"`
	UptoID  int64             `json:"upto_id"`
	Turns   int               `json:"turns"`
	Updated *string           `json:"updated_at"`
	Facts   []*store.ChatFact `json:"facts"`
	// Keys is the closed set of note keys, so the form offers exactly what the
	// summariser is allowed to write.
	Keys    []bot.MemoryKey `json:"keys"`
	Enabled bool            `json:"enabled"`
}

func (s *Server) memoryPayload(r *http.Request, c *store.Chat) (*memoryResponse, error) {
	ctx := r.Context()
	mem, err := s.db.ChatMemoryFor(ctx, c.ID)
	if err != nil {
		return nil, err
	}
	facts, err := s.db.ChatFacts(ctx, c.ID)
	if err != nil {
		return nil, err
	}
	out := &memoryResponse{
		Summary: mem.Summary,
		UptoID:  mem.UptoID,
		Turns:   mem.Turns,
		Facts:   facts,
		Enabled: s.db.GetSetting(ctx, "ai.memory", "true") != "false",
	}
	if !mem.Updated.IsZero() {
		stamp := mem.Updated.In(s.loc).Format("2006-01-02 15:04")
		out.Updated = &stamp
	}
	out.Keys = bot.MemoryKeys()
	return out, nil
}

// apiChatMemory answers GET /api/chats/{id}/memory.
func (s *Server) apiChatMemory(w http.ResponseWriter, r *http.Request) {
	c, ok := s.chat(w, r)
	if !ok {
		return
	}
	out, err := s.memoryPayload(r, c)
	if err != nil {
		s.fail(w, r, err, "gagal memuat ingatan percakapan")
		return
	}
	writeJSON(w, http.StatusOK, out)
}

// apiRefreshChatMemory answers POST /api/chats/{id}/memory/refresh: rewrite the
// summary now, from whatever has been said since the last run.
//
// It is the one place memory is written on demand. A chat an operator answered
// by hand never triggers the automatic run — that only fires when the
// assistant itself replies — so without this button the notes on exactly the
// conversations a human touched would be the stalest.
func (s *Server) apiRefreshChatMemory(w http.ResponseWriter, r *http.Request) {
	c, ok := s.chat(w, r)
	if !ok {
		return
	}
	if s.bot == nil {
		writeErr(w, http.StatusServiceUnavailable, "mesin AI belum siap")
		return
	}
	if err := s.bot.RefreshMemory(r.Context(), c); err != nil {
		// Every refusal here is a stated condition — a group chat, memory
		// switched off, no AI configured — so the message is the answer.
		writeErr(w, http.StatusBadRequest, err.Error())
		return
	}
	s.audit(r, "chat.memory.refresh", c.Name)
	out, err := s.memoryPayload(r, c)
	if err != nil {
		s.fail(w, r, err, "gagal memuat ingatan percakapan")
		return
	}
	writeJSON(w, http.StatusOK, out)
}

// factRequest is the body of POST /api/chats/{id}/memory/facts.
type factRequest struct {
	Key   string `json:"key"`
	Value string `json:"value"`
}

// apiPutChatFact records an operator's own note.
//
// Operator notes are stored with their own source so the summariser's next run
// can be told apart from a human correction in the audit trail and in the
// dashboard, and so a wrong note has an obvious author.
func (s *Server) apiPutChatFact(w http.ResponseWriter, r *http.Request) {
	c, ok := s.chat(w, r)
	if !ok {
		return
	}
	var req factRequest
	if !decodeBody(w, r, &req) {
		return
	}
	key := strings.ToLower(strings.TrimSpace(req.Key))
	if !bot.MemoryKeyAllowed(key) {
		writeErr(w, http.StatusBadRequest, "kunci catatan tidak dikenal")
		return
	}
	if err := s.db.PutChatFact(r.Context(), c.ID, key, req.Value, store.FactSourceOperator); err != nil {
		if errors.Is(err, store.ErrFactKey) {
			writeErr(w, http.StatusBadRequest, "kunci catatan tidak valid")
			return
		}
		s.fail(w, r, err, "gagal menyimpan catatan")
		return
	}
	s.audit(r, "chat.memory.fact", c.Name+" → "+key)
	out, err := s.memoryPayload(r, c)
	if err != nil {
		s.fail(w, r, err, "gagal memuat ingatan percakapan")
		return
	}
	writeJSON(w, http.StatusOK, out)
}

// apiDeleteChatFact removes one note.
func (s *Server) apiDeleteChatFact(w http.ResponseWriter, r *http.Request) {
	c, ok := s.chat(w, r)
	if !ok {
		return
	}
	key := strings.ToLower(strings.TrimSpace(chi.URLParam(r, "key")))
	if key == "" {
		writeErr(w, http.StatusBadRequest, "kunci catatan kosong")
		return
	}
	if err := s.db.DeleteChatFact(r.Context(), c.ID, key); err != nil {
		s.fail(w, r, err, "gagal menghapus catatan")
		return
	}
	s.audit(r, "chat.memory.fact.delete", c.Name+" → "+key)
	out, err := s.memoryPayload(r, c)
	if err != nil {
		s.fail(w, r, err, "gagal memuat ingatan percakapan")
		return
	}
	writeJSON(w, http.StatusOK, out)
}

// apiForgetChat answers DELETE /api/chats/{id}/memory: erase the summary and
// every note. The transcript is untouched — this clears what was derived from
// it, which is the part a customer can ask to have forgotten and the part an
// operator cannot fix by reading the messages again.
func (s *Server) apiForgetChat(w http.ResponseWriter, r *http.Request) {
	c, ok := s.chat(w, r)
	if !ok {
		return
	}
	if err := s.db.ForgetChat(r.Context(), c.ID); err != nil {
		s.fail(w, r, err, "gagal menghapus ingatan percakapan")
		return
	}
	s.audit(r, "chat.memory.forget", c.Name)
	out, err := s.memoryPayload(r, c)
	if err != nil {
		s.fail(w, r, err, "gagal memuat ingatan percakapan")
		return
	}
	writeJSON(w, http.StatusOK, out)
}
