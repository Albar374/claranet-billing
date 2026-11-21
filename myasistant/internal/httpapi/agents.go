package httpapi

import (
	"errors"
	"net/http"
	"regexp"
	"strings"

	"github.com/ragil/myasistant/internal/bot"
	"github.com/ragil/myasistant/internal/store"
)

// agentRequest is the body of POST and PATCH /api/agents. Every field is a
// pointer so a PATCH can touch a single attribute.
type agentRequest struct {
	Name          *string  `json:"name"`
	Model         *string  `json:"model"`
	SystemPrompt  *string  `json:"system_prompt"`
	Temperature   *float64 `json:"temperature"`
	MaxTokens     *int     `json:"max_tokens"`
	HistoryLimit  *int     `json:"history_limit"`
	ReplyDelayMS  *int     `json:"reply_delay_ms"`
	TypingPreview *bool    `json:"typing_preview"`
	IsDefault     *bool    `json:"is_default"`
	Enabled       *bool    `json:"enabled"`
	// Tasks adalah daftar kunci tugas berkala; nil berarti tidak diubah,
	// daftar kosong berarti seluruh tugasnya dilepas.
	Tasks *[]string `json:"tasks"`
}

// applyAgent copies the request onto an agent and validates the result.
func applyAgent(a *store.Agent, req agentRequest) error {
	if req.Name != nil {
		a.Name = strings.TrimSpace(*req.Name)
	}
	if req.Model != nil {
		a.Model = strings.TrimSpace(*req.Model)
	}
	if req.SystemPrompt != nil {
		a.SystemPrompt = strings.TrimSpace(*req.SystemPrompt)
	}
	a.Temperature = floatOr(req.Temperature, a.Temperature)
	a.MaxTokens = intOr(req.MaxTokens, a.MaxTokens)
	a.HistoryLimit = intOr(req.HistoryLimit, a.HistoryLimit)
	a.ReplyDelayMS = intOr(req.ReplyDelayMS, a.ReplyDelayMS)
	a.TypingPreview = boolOr(req.TypingPreview, a.TypingPreview)
	a.IsDefault = boolOr(req.IsDefault, a.IsDefault)
	a.Enabled = boolOr(req.Enabled, a.Enabled)
	if req.Tasks != nil {
		// Kunci tugas ditentukan kode. Kunci asing ditolak, bukan dibuang
		// diam-diam: operator yang salah pilih harus tahu pilihannya tidak
		// tersimpan, bukan mengira tugasnya berjalan.
		tasks := make([]string, 0, len(*req.Tasks))
		for _, k := range *req.Tasks {
			k = strings.TrimSpace(k)
			if k == "" {
				continue
			}
			if !bot.ValidAgentTask(k) {
				return errors.New("tugas tidak dikenal: " + k)
			}
			tasks = append(tasks, k)
		}
		a.Tasks = tasks
	}

	if a.Name == "" {
		return errors.New("nama agent wajib diisi")
	}
	if len([]rune(a.Name)) > 80 {
		return errors.New("nama agent maksimal 80 karakter")
	}
	if a.SystemPrompt == "" {
		return errors.New("system prompt wajib diisi")
	}
	if a.Temperature < 0 || a.Temperature > 2 {
		return errors.New("temperature harus di antara 0 dan 2")
	}
	if a.MaxTokens < 0 || a.MaxTokens > 32000 {
		return errors.New("max_tokens harus di antara 0 dan 32000")
	}
	if a.HistoryLimit < 0 || a.HistoryLimit > 100 {
		return errors.New("history_limit harus di antara 0 dan 100")
	}
	if a.ReplyDelayMS < 0 || a.ReplyDelayMS > 120000 {
		return errors.New("reply_delay_ms harus di antara 0 dan 120000")
	}
	return nil
}

// apiListAgents answers GET /api/agents.
func (s *Server) apiListAgents(w http.ResponseWriter, r *http.Request) {
	agents, err := s.db.ListAgents(r.Context())
	if err != nil {
		s.fail(w, r, err, "gagal memuat daftar agent")
		return
	}
	if agents == nil {
		agents = []*store.Agent{}
	}
	writeJSON(w, http.StatusOK, agents)
}

// apiCreateAgent answers POST /api/agents.
func (s *Server) apiCreateAgent(w http.ResponseWriter, r *http.Request) {
	var req agentRequest
	if !decodeBody(w, r, &req) {
		return
	}
	agent := &store.Agent{
		Temperature:  0.7,
		MaxTokens:    1024,
		HistoryLimit: 20,
		Enabled:      true,
	}
	if err := applyAgent(agent, req); err != nil {
		writeErr(w, http.StatusBadRequest, err.Error())
		return
	}
	if err := s.db.CreateAgent(r.Context(), agent); err != nil {
		s.fail(w, r, err, "gagal menyimpan agent")
		return
	}
	s.audit(r, "agent.create", agent.Name)
	writeJSON(w, http.StatusCreated, agent)
}

// apiUpdateAgent answers PATCH /api/agents/{id}.
func (s *Server) apiUpdateAgent(w http.ResponseWriter, r *http.Request) {
	id, err := idParam(r)
	if err != nil {
		writeErr(w, http.StatusBadRequest, "id agent tidak valid")
		return
	}
	agent, err := s.db.AgentByID(r.Context(), id)
	if err != nil {
		s.fail(w, r, err, "gagal memuat agent")
		return
	}
	var req agentRequest
	if !decodeBody(w, r, &req) {
		return
	}
	if err := applyAgent(agent, req); err != nil {
		writeErr(w, http.StatusBadRequest, err.Error())
		return
	}
	if err := s.db.UpdateAgent(r.Context(), agent); err != nil {
		s.fail(w, r, err, "gagal menyimpan agent")
		return
	}
	s.audit(r, "agent.update", agent.Name)
	writeJSON(w, http.StatusOK, agent)
}

// apiDeleteAgent answers DELETE /api/agents/{id}.
func (s *Server) apiDeleteAgent(w http.ResponseWriter, r *http.Request) {
	id, err := idParam(r)
	if err != nil {
		writeErr(w, http.StatusBadRequest, "id agent tidak valid")
		return
	}
	agent, err := s.db.AgentByID(r.Context(), id)
	if err != nil {
		s.fail(w, r, err, "gagal memuat agent")
		return
	}
	if err := s.db.DeleteAgent(r.Context(), id); err != nil {
		s.fail(w, r, err, "gagal menghapus agent")
		return
	}
	s.audit(r, "agent.delete", agent.Name)
	writeJSON(w, http.StatusOK, map[string]any{"ok": true})
}

// ruleRequest is the body of POST and PATCH /api/rules.
type ruleRequest struct {
	DeviceID  *string `json:"device_id"`
	Name      *string `json:"name"`
	MatchType *string `json:"match_type"`
	Pattern   *string `json:"pattern"`
	Reply     *string `json:"reply"`
	Scope     *string `json:"scope"`
	Priority  *int    `json:"priority"`
	StopAI    *bool   `json:"stop_ai"`
	Enabled   *bool   `json:"enabled"`
}

// applyRule copies the request onto a rule and validates the result.
func applyRule(rule *store.Rule, req ruleRequest) error {
	if req.DeviceID != nil {
		rule.DeviceID = strings.TrimSpace(*req.DeviceID)
	}
	if req.Name != nil {
		rule.Name = strings.TrimSpace(*req.Name)
	}
	if req.MatchType != nil {
		rule.MatchType = strings.ToLower(strings.TrimSpace(*req.MatchType))
	}
	if req.Pattern != nil {
		rule.Pattern = strings.TrimSpace(*req.Pattern)
	}
	if req.Reply != nil {
		rule.Reply = strings.TrimSpace(*req.Reply)
	}
	if req.Scope != nil {
		rule.Scope = strings.ToLower(strings.TrimSpace(*req.Scope))
	}
	rule.Priority = intOr(req.Priority, rule.Priority)
	rule.StopAI = boolOr(req.StopAI, rule.StopAI)
	rule.Enabled = boolOr(req.Enabled, rule.Enabled)

	if rule.Name == "" {
		return errors.New("nama aturan wajib diisi")
	}
	switch rule.MatchType {
	case "contains", "exact", "prefix", "regex":
	case "":
		rule.MatchType = "contains"
	default:
		return errors.New("match_type harus contains, exact, prefix atau regex")
	}
	switch rule.Scope {
	case "all", "private", "group":
	case "":
		rule.Scope = "all"
	default:
		return errors.New("scope harus all, private atau group")
	}
	if rule.Pattern == "" {
		return errors.New("pola aturan wajib diisi")
	}
	if rule.MatchType == "regex" {
		if _, err := regexp.Compile(rule.Pattern); err != nil {
			return errors.New("pola regex tidak valid: " + err.Error())
		}
	}
	if rule.Reply == "" {
		return errors.New("balasan aturan wajib diisi")
	}
	if rule.Priority < 0 || rule.Priority > 1000 {
		return errors.New("prioritas harus di antara 0 dan 1000")
	}
	return nil
}

// apiListRules answers GET /api/rules, optionally filtered by device.
func (s *Server) apiListRules(w http.ResponseWriter, r *http.Request) {
	rules, err := s.db.ListRules(r.Context(), strings.TrimSpace(r.URL.Query().Get("device_id")))
	if err != nil {
		s.fail(w, r, err, "gagal memuat daftar aturan")
		return
	}
	if rules == nil {
		rules = []*store.Rule{}
	}
	writeJSON(w, http.StatusOK, rules)
}

// apiCreateRule answers POST /api/rules.
func (s *Server) apiCreateRule(w http.ResponseWriter, r *http.Request) {
	var req ruleRequest
	if !decodeBody(w, r, &req) {
		return
	}
	rule := &store.Rule{MatchType: "contains", Scope: "all", Enabled: true}
	if err := applyRule(rule, req); err != nil {
		writeErr(w, http.StatusBadRequest, err.Error())
		return
	}
	if rule.DeviceID != "" {
		if _, err := s.db.DeviceByID(r.Context(), rule.DeviceID); err != nil {
			writeErr(w, http.StatusBadRequest, "perangkat tidak ditemukan")
			return
		}
	}
	if err := s.db.CreateRule(r.Context(), rule); err != nil {
		s.fail(w, r, err, "gagal menyimpan aturan")
		return
	}
	s.audit(r, "rule.create", rule.Name)
	writeJSON(w, http.StatusCreated, rule)
}

// apiUpdateRule answers PATCH /api/rules/{id}.
func (s *Server) apiUpdateRule(w http.ResponseWriter, r *http.Request) {
	id, err := idParam(r)
	if err != nil {
		writeErr(w, http.StatusBadRequest, "id aturan tidak valid")
		return
	}
	rule, err := s.db.RuleByID(r.Context(), id)
	if err != nil {
		s.fail(w, r, err, "gagal memuat aturan")
		return
	}
	var req ruleRequest
	if !decodeBody(w, r, &req) {
		return
	}
	if err := applyRule(rule, req); err != nil {
		writeErr(w, http.StatusBadRequest, err.Error())
		return
	}
	if rule.DeviceID != "" {
		if _, err := s.db.DeviceByID(r.Context(), rule.DeviceID); err != nil {
			writeErr(w, http.StatusBadRequest, "perangkat tidak ditemukan")
			return
		}
	}
	if err := s.db.UpdateRule(r.Context(), rule); err != nil {
		s.fail(w, r, err, "gagal menyimpan aturan")
		return
	}
	s.audit(r, "rule.update", rule.Name)
	writeJSON(w, http.StatusOK, rule)
}

// apiDeleteRule answers DELETE /api/rules/{id}.
func (s *Server) apiDeleteRule(w http.ResponseWriter, r *http.Request) {
	id, err := idParam(r)
	if err != nil {
		writeErr(w, http.StatusBadRequest, "id aturan tidak valid")
		return
	}
	rule, err := s.db.RuleByID(r.Context(), id)
	if err != nil {
		s.fail(w, r, err, "gagal memuat aturan")
		return
	}
	if err := s.db.DeleteRule(r.Context(), id); err != nil {
		s.fail(w, r, err, "gagal menghapus aturan")
		return
	}
	s.audit(r, "rule.delete", rule.Name)
	writeJSON(w, http.StatusOK, map[string]any{"ok": true})
}
