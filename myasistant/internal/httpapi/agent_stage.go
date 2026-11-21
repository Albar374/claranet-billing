package httpapi

// Panggung agen: data untuk visualisasinya, dan percakapan dengan satu agen.
//
// Dua hal yang dijaga di berkas ini, dan keduanya soal batas:
//
//  1. Persona SELALU dari database. Klien mengirim riwayat percakapan, bukan
//     instruksi sistem. Kalau system prompt boleh datang dari klien, siapa pun
//     yang bisa membuka dashboard bisa membuat agen mengatakan apa saja, dan
//     persona yang sudah disetel jadi hiasan.
//  2. Percakapan di sini TIDAK pernah terkirim ke pelanggan. Ini ruang coba
//     untuk operator; tidak ada perangkat WhatsApp yang disentuh, tidak ada
//     pesan yang tersimpan ke tabel messages.

import (
	"context"
	"net/http"
	"strconv"
	"strings"
	"time"

	"github.com/go-chi/chi/v5"

	"github.com/ragil/myasistant/internal/ai"
	"github.com/ragil/myasistant/internal/bot"
	"github.com/ragil/myasistant/internal/store"
)

// apiAgentStage returns every agent with the devices it serves and how much
// the bot actually replied through it.
func (s *Server) apiAgentStage(w http.ResponseWriter, r *http.Request) {
	items, err := s.db.AgentStage(r.Context())
	if err != nil {
		s.fail(w, r, err, "gagal memuat panggung agen")
		return
	}
	// Apa yang sedang dikerjakan tiap agen, dari mesin bot. Dikirim bersama
	// data panggung supaya halaman yang baru dibuka langsung menampilkan
	// keadaan sekarang, bukan menunggu siaran berikutnya.
	var states []bot.AgentState
	if s.bot != nil {
		states = s.bot.AgentStates()
	}
	aktivitas := map[int64]any{}
	for _, st := range states {
		aktivitas[st.AgentID] = st
	}

	// Agen dikirim sebagai []any supaya satu entri SUPERVISOR sintetis (bentuk
	// berbeda) bisa ikut. Supervisor hanya muncul kalau nomornya memang diatur;
	// tanpa supervisor terkonfigurasi, tidak ada pod supervisor.
	agents := make([]any, 0, len(items)+1)
	for _, it := range items {
		agents = append(agents, it)
	}
	if strings.TrimSpace(s.db.GetSetting(r.Context(), "supervisor.numbers", "")) != "" {
		agents = append(agents, map[string]any{
			"id": bot.SupervisorAgentID, "name": "Supervisor", "enabled": true, "role": "supervisor",
		})
	}

	writeJSON(w, http.StatusOK, map[string]any{
		"agents":   agents,
		"activity": aktivitas,
		// Topik yang sedang ramai, bahan obrolan agen supaya tidak monoton.
		"topik": s.stageTopics(r.Context(), states),
		// Diberi tahu di sini, bukan ditebak halaman: tanpa AI siap, tombol
		// ngobrol tidak ada gunanya dan halaman harus mengatakan alasannya.
		"ai_ready": s.ai != nil && s.ai.Ready(),
	})
}

// topicKeyword memetakan kata yang muncul di label aktivitas agen ke satu kata
// topik ringkas. Dipakai menyusun "topik yang sedang ramai".
var topicKeyword = []struct{ needle, topik string }{
	{"koneksi", "koneksi"}, {"redaman", "redaman"}, {"pppoe", "PPPoE"},
	{"wifi", "WiFi"}, {"tagihan", "tagihan"}, {"pembayaran", "pembayaran"},
	{"bayar", "pembayaran"}, {"isolir", "isolir"}, {"modem", "modem"},
	{"grafik", "grafik"}, {"kabel", "kabel"}, {"lambat", "koneksi lambat"},
}

// stageTopics menyusun daftar pendek topik yang sedang ramai untuk bahan
// obrolan agen: kata topik dari aktivitas agen SEKARANG, ditambah beberapa
// judul pengetahuan yang sudah disetujui. Ini hanya bahan isi obrolan; apakah
// agen boleh ngobrol atau tidak diputuskan halaman berdasarkan ada/tidaknya
// agen yang sibuk — bukan dari daftar ini.
func (s *Server) stageTopics(ctx context.Context, states []bot.AgentState) []string {
	seen := map[string]bool{}
	out := []string{}
	add := func(t string) {
		t = strings.TrimSpace(t)
		if t == "" || len(out) >= 5 {
			return
		}
		if k := strings.ToLower(t); !seen[k] {
			seen[k] = true
			out = append(out, t)
		}
	}
	for _, st := range states {
		if st.Kind == "" || st.Kind == bot.ActIdle {
			continue
		}
		low := strings.ToLower(st.Label + " " + st.Detail)
		for _, kw := range topicKeyword {
			if strings.Contains(low, kw.needle) {
				add(kw.topik)
			}
		}
	}
	if s.db != nil {
		rows, err := s.db.ListKnowledge(ctx, store.KnowledgeFilter{Status: "approved", Limit: 12})
		if err == nil {
			for _, k := range rows {
				if t := strings.TrimSpace(k.Title); t != "" && len([]rune(t)) <= 40 {
					add(t)
				}
			}
		}
	}
	return out
}

// chatterCache menyimpan obrolan ruang kantor yang disusun AI beserta tanda
// topiknya, supaya LLM tidak dipanggil pada tiap permintaan halaman. Diperbarui
// hanya saat kosong, basi, atau topiknya berubah.
type chatterCache struct {
	lines []string
	sig   string
	at    time.Time
}

const (
	// chatterTTL: berapa lama satu kumpulan obrolan dipakai ulang sebelum LLM
	// diminta menyusun yang baru. Satu panggilan kecil tiap beberapa menit.
	chatterTTL      = 4 * time.Minute
	chatterMaxLines = 8
)

// apiAgentChatter answers GET /api/agents/chatter: a small batch of short,
// AI-written office small-talk grounded in what the agents are doing now and the
// trending topics. Empty list when AI is off or the room is quiet — the page
// then falls back to its own canned lines, so it never breaks.
func (s *Server) apiAgentChatter(w http.ResponseWriter, r *http.Request) {
	writeJSON(w, http.StatusOK, map[string]any{"lines": s.agentChatter(r.Context())})
}

// agentChatter returns the cached batch, regenerating via the LLM only when the
// cache is empty/stale or the topics changed. Never blocks on the LLM when there
// is nothing going on.
func (s *Server) agentChatter(ctx context.Context) []string {
	if s.ai == nil || !s.ai.Ready() {
		return []string{}
	}
	var states []bot.AgentState
	if s.bot != nil {
		states = s.bot.AgentStates()
	}
	topik := s.stageTopics(ctx, states)
	busy := false
	for _, st := range states {
		if st.Kind != "" && st.Kind != bot.ActIdle {
			busy = true
			break
		}
	}
	// Tanda tangan kasar: selama topik (dan ada/tidaknya kesibukan) sama, obrolan
	// lama dipakai ulang — tidak memanggil LLM tiap beberapa detik.
	sig := strconv.FormatBool(busy) + "|" + strings.Join(topik, "|")

	s.chatterMu.Lock()
	c := s.chatter
	s.chatterMu.Unlock()
	if c.sig == sig && !c.at.IsZero() && time.Since(c.at) < chatterTTL {
		return c.lines
	}

	// Ruangan sepi: jangan panggil LLM, cukup cache kosong supaya tidak terus
	// mencoba. Halaman akan diam / pakai cadangannya sendiri.
	if !busy && len(topik) == 0 {
		s.chatterMu.Lock()
		s.chatter = chatterCache{lines: []string{}, sig: sig, at: time.Now()}
		s.chatterMu.Unlock()
		return []string{}
	}

	lines := s.generateChatter(ctx, states, topik)
	s.chatterMu.Lock()
	s.chatter = chatterCache{lines: lines, sig: sig, at: time.Now()}
	s.chatterMu.Unlock()
	return lines
}

// generateChatter asks the LLM for the one-liners, grounded in the live context.
func (s *Server) generateChatter(ctx context.Context, states []bot.AgentState, topik []string) []string {
	var sb strings.Builder
	n := 0
	for _, st := range states {
		if st.Kind == "" || st.Kind == bot.ActIdle || strings.TrimSpace(st.Label) == "" {
			continue
		}
		sb.WriteString("- " + st.Agent + ": " + st.Label + "\n")
		if n++; n >= 6 {
			break
		}
	}
	if sb.Len() == 0 {
		sb.WriteString("- (tidak ada pekerjaan khusus saat ini)\n")
	}
	if len(topik) > 0 {
		sb.WriteString("Topik yang sedang ramai: " + strings.Join(topik, ", ") + "\n")
	}
	system := "Kamu menulis basa-basi singkat antar karyawan kantor penyedia internet (ISP) di ruang kerja. " +
		"Berikan 6 kalimat PENDEK (maksimal 8 kata), santai dan natural, bahasa Indonesia sehari-hari, " +
		"boleh menyinggung pekerjaan atau topik yang sedang ramai. Satu kalimat per baris. " +
		"Tanpa nomor, tanpa tanda kutip, tanpa menyebut dirimu AI."
	resp, err := s.ai.Chat(ctx, ai.ChatRequest{
		Model:       s.chatterModel(ctx),
		Temperature: 0.9,
		MaxTokens:   180,
		Messages: []ai.Message{
			{Role: "system", Content: system},
			{Role: "user", Content: sb.String()},
		},
	})
	if err != nil || resp == nil {
		s.log.Warn("httpapi: gagal menyusun obrolan ruang kantor", "err", err)
		return []string{}
	}
	return splitChatterLines(resp.Content)
}

// chatterModel picks a model for the chatter call: the default persona's model,
// else the AI client's own default (empty string → ai.Chat uses it).
func (s *Server) chatterModel(ctx context.Context) string {
	if s.db != nil {
		if a, err := s.db.DefaultAgent(ctx); err == nil && a != nil {
			return a.Model
		}
	}
	return ""
}

// splitChatterLines turns the model's text into clean one-liners: one per line,
// bullets/numbers/quotes stripped, overly long lines dropped, capped in count.
func splitChatterLines(text string) []string {
	out := []string{}
	for _, raw := range strings.Split(text, "\n") {
		line := strings.TrimSpace(raw)
		line = strings.TrimLeft(line, "-*•0123456789.) \t")
		line = strings.Trim(line, "\"'“”")
		line = strings.TrimSpace(line)
		if line == "" || len([]rune(line)) > 70 {
			continue
		}
		out = append(out, line)
		if len(out) >= chatterMaxLines {
			break
		}
	}
	return out
}

// agentChatTurn adalah satu giliran percakapan yang dikirim klien.
type agentChatTurn struct {
	Role string `json:"role"`
	Text string `json:"text"`
}

type agentChatRequest struct {
	Message string          `json:"message"`
	History []agentChatTurn `json:"history"`
}

const (
	// agentChatMaxMessage membatasi satu pesan operator. Ruang coba, bukan
	// tempat menempel dokumen.
	agentChatMaxMessage = 2000
	// agentChatMaxTurns adalah batas keras jumlah giliran yang diterima dari
	// klien, di atas history_limit milik agen. Klien tidak boleh bisa membuat
	// satu permintaan AI sebesar apa pun yang ia mau.
	agentChatMaxTurns = 40
)

// apiAgentChat answers one message as the agent whose id is in the path.
func (s *Server) apiAgentChat(w http.ResponseWriter, r *http.Request) {
	id, err := strconv.ParseInt(strings.TrimSpace(chi.URLParam(r, "id")), 10, 64)
	if err != nil || id <= 0 {
		writeErr(w, http.StatusBadRequest, "id agen tidak valid")
		return
	}
	var req agentChatRequest
	if !decodeBody(w, r, &req) {
		return
	}
	msg := strings.TrimSpace(req.Message)
	if msg == "" {
		writeErr(w, http.StatusBadRequest, "pesan tidak boleh kosong")
		return
	}
	if len(msg) > agentChatMaxMessage {
		msg = msg[:agentChatMaxMessage]
	}
	if s.ai == nil || !s.ai.Ready() {
		writeErr(w, http.StatusServiceUnavailable, "AI belum dikonfigurasi, isi API key di Pengaturan dulu")
		return
	}
	agent, err := s.db.AgentByID(r.Context(), id)
	if err != nil || agent == nil {
		writeErr(w, http.StatusNotFound, "agen tidak ditemukan")
		return
	}
	if !agent.Enabled {
		writeErr(w, http.StatusConflict, "agen ini sedang nonaktif; aktifkan dulu di menu Agen AI")
		return
	}

	// Persona dari database, selalu. Kalau agen belum punya instruksi, yang
	// dipakai adalah satu baris jujur bahwa ia belum punya persona — bukan
	// persona karangan yang membuat hasil ujinya menyesatkan.
	system := strings.TrimSpace(agent.SystemPrompt)
	if system == "" {
		system = "Kamu asisten WhatsApp sebuah ISP. Agen ini belum punya instruksi sistem, " +
			"jadi jawab singkat dan apa adanya dalam bahasa Indonesia, dan katakan bila diminta hal yang belum kamu ketahui."
	}

	limit := agent.HistoryLimit
	if limit <= 0 {
		limit = 12
	}
	if limit > agentChatMaxTurns {
		limit = agentChatMaxTurns
	}
	hist := req.History
	if len(hist) > limit {
		hist = hist[len(hist)-limit:]
	}

	msgs := make([]ai.Message, 0, len(hist)+2)
	msgs = append(msgs, ai.Message{Role: "system", Content: system})
	for _, t := range hist {
		text := strings.TrimSpace(t.Text)
		if text == "" {
			continue
		}
		if len(text) > agentChatMaxMessage {
			text = text[:agentChatMaxMessage]
		}
		// Hanya dua peran yang diterima. Giliran ber-peran "system" dari klien
		// adalah persona selundupan, jadi ia dibuang, bukan diperbaiki.
		role := "user"
		if t.Role == "assistant" {
			role = "assistant"
		}
		msgs = append(msgs, ai.Message{Role: role, Content: text})
	}
	msgs = append(msgs, ai.Message{Role: "user", Content: msg})

	// Percakapan ini juga pekerjaan agen itu, jadi ia terlihat di ruang kantor
	// selama berlangsung. Dibedakan dari melayani pelanggan, karena memang
	// bukan: yang di seberang adalah operator di dashboard.
	if s.bot != nil {
		s.bot.NoteAgent(agent.ID, agent.Name, bot.ActOperator, "")
		defer s.bot.NoteAgent(agent.ID, agent.Name, bot.ActIdle, "")
	}

	resp, err := s.ai.Chat(r.Context(), ai.ChatRequest{
		Model:       agent.Model,
		Temperature: agent.Temperature,
		MaxTokens:   agent.MaxTokens,
		Messages:    msgs,
	})
	if err != nil {
		writeErr(w, http.StatusBadGateway, "AI gagal menjawab: "+err.Error())
		return
	}
	writeJSON(w, http.StatusOK, map[string]any{
		"agent_id": agent.ID,
		"agent":    agent.Name,
		"model":    agent.Model,
		"reply":    strings.TrimSpace(resp.Content),
		// Supaya operator tahu persona mana yang sedang dipakai tanpa
		// berpindah halaman.
		"persona_set": strings.TrimSpace(agent.SystemPrompt) != "",
	})
}
