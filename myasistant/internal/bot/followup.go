package bot

import (
	"context"
	"encoding/json"
	"errors"
	"fmt"
	"regexp"
	"strconv"
	"strings"
	"time"

	"github.com/ragil/myasistant/internal/ai"
	"github.com/ragil/myasistant/internal/billing"
	"github.com/ragil/myasistant/internal/realtime"
	"github.com/ragil/myasistant/internal/store"
)

// The follow-up list ("Tindak Lanjut") is the bot's hand-written note to the
// technicians: after a conversation that looked like a problem, it writes
// down who the customer is, what they complained about, what the systems
// said when asked, and what it would do next. It runs after the reply, in
// the background, and a failure costs the customer nothing.
const (
	followupTimeout = 75 * time.Second
	// followupHistory is how much of the conversation the analysis reads.
	followupHistory = 16
	// followupToolRunes caps each tool result quoted to the model.
	followupToolRunes = 1500
	// followupTranscriptRunes caps the transcript quoted to the model.
	followupTranscriptRunes = 6000

	connToolName     = "status_koneksi_saya"
	ticketToolName   = "tiket_saya"
	customerToolName = "get_customer"

	// EventFollowup is the realtime event the dashboard listens for.
	EventFollowup = "followup"
)

// complaintWords are the customer phrases that make a turn worth analysing
// even when the model never reached for a diagnostic tool.
var complaintWords = regexp.MustCompile(`(?i)\b(mati|lemot|lambat|lelet|putus|gangguan|ga(k|') bisa|tidak bisa|tdk bisa|error|merah|los\b|redaman|offline|rto|disconnect|lag\b|buffering|rusak|kabel|modem|wifi|internet)`)

// toolTrace is one tool call the model made during a turn, kept so the
// analysis can quote what the systems actually said.
type toolTrace struct {
	Name   string
	Args   string
	Result string
}

// trace records a tool call on the turn riding on ctx.
func (t *supervisorTurn) trace(name, args, result string) {
	if t == nil || name == "" {
		return
	}
	t.mu.Lock()
	defer t.mu.Unlock()
	t.tools = append(t.tools, toolTrace{Name: name, Args: args, Result: result})
}

func (t *supervisorTurn) traces() []toolTrace {
	if t == nil {
		return nil
	}
	t.mu.Lock()
	defer t.mu.Unlock()
	return append([]toolTrace(nil), t.tools...)
}

// followupWorthy decides whether this turn gets an analysis. Every
// escalation does; otherwise a diagnostic tool call or a complaint-shaped
// message is enough.
func followupWorthy(msg *store.Message, traces []toolTrace, escalated, hasOpen bool) bool {
	if escalated {
		return true
	}
	for _, tr := range traces {
		if tr.Name == connToolName || tr.Name == ticketToolName {
			return true
		}
	}
	if msg == nil {
		return false
	}
	if hasOpen && resolvedWords.MatchString(msg.Body) {
		return true
	}
	return complaintWords.MatchString(msg.Body) || prospectWords.MatchString(msg.Body)
}

// followUpLater schedules the analysis of the turn that just ended.
func (e *Engine) followUpLater(ctx context.Context, dev *store.Device, chat *store.Chat, msg *store.Message, escalationID *int64) {
	if chat == nil || chat.IsGroup || chat.ID == 0 || e.db == nil || e.ai == nil || !e.ai.Ready() {
		return
	}
	if e.db.GetSetting(ctx, "followup.enabled", "true") == "false" {
		return
	}
	turn := supervisorTurnFrom(ctx)
	traces := turn.traces()
	escalated := escalationID != nil
	if !escalated {
		if code, _ := turn.reason(); code != "" {
			escalated = true
		}
	}
	// Whether the chat has an open problem is only asked when the message
	// sounds like a resolution; that keeps the common path to zero queries.
	hasOpen := false
	if msg != nil && resolvedWords.MatchString(msg.Body) {
		if row, err := e.db.OpenFollowupForChat(ctx, chat.ID); err == nil && row != nil {
			hasOpen = true
		}
	}
	if !followupWorthy(msg, traces, escalated, hasOpen) {
		return
	}
	if _, busy := e.followBusy.LoadOrStore(chat.ID, struct{}{}); busy {
		return
	}
	detached := context.WithoutCancel(ctx)
	e.bg.Add(1)
	go func() {
		defer e.bg.Done()
		defer e.followBusy.Delete(chat.ID)
		runCtx, cancel := context.WithTimeout(detached, followupTimeout)
		defer cancel()
		source := "ai"
		if escalated {
			source = "escalation"
		}
		if _, err := e.analyzeFollowup(runCtx, dev, chat, traces, source, escalationID, !escalated); err != nil {
			e.log.Warn("bot: analisis tindak lanjut gagal", "chat", chat.Name, "err", err)
		}
	}()
}

// AnalyzeChatFollowup runs the analysis now for one chat, from the dashboard.
// It asks billing for the connection status itself, since no turn's tool
// calls are at hand, and always writes a row: the operator asked for one.
func (e *Engine) AnalyzeChatFollowup(ctx context.Context, chatID int64) (*store.Followup, error) {
	if e.db == nil {
		return nil, errors.New("gateway belum siap")
	}
	chat, err := e.db.ChatByID(ctx, chatID)
	if err != nil {
		return nil, err
	}
	if chat.IsGroup {
		return nil, errors.New("tindak lanjut hanya untuk chat pelanggan, bukan grup")
	}
	dev, _ := e.db.DeviceByID(ctx, chat.DeviceID)
	traces := e.liveChecks(ctx, dev, chat)
	return e.analyzeFollowup(ctx, dev, chat, traces, "manual", nil, false)
}

// RecheckFollowup asks billing again about the customer on an existing row
// and rewrites the system columns and the suggestion from the fresh answer.
func (e *Engine) RecheckFollowup(ctx context.Context, id int64) (*store.Followup, error) {
	if e.db == nil {
		return nil, errors.New("gateway belum siap")
	}
	row, err := e.db.FollowupByID(ctx, id)
	if err != nil {
		return nil, err
	}
	if row.ChatID == 0 {
		return nil, errors.New("baris ini dibuat manual tanpa percakapan, tidak ada yang bisa dicek ulang")
	}
	chat, err := e.db.ChatByID(ctx, row.ChatID)
	if err != nil {
		return nil, err
	}
	dev, _ := e.db.DeviceByID(ctx, chat.DeviceID)
	traces := e.liveChecks(ctx, dev, chat)
	if len(traces) == 0 {
		return nil, errors.New("billing tidak aktif atau pelanggan belum terverifikasi, pengecekan sistem tidak bisa dijalankan")
	}
	return e.analyzeFollowup(ctx, dev, chat, traces, row.Source, row.EscalationID, false)
}

// liveChecks runs the diagnostic tools for a chat's customer right now and
// returns them as traces, or nothing when billing is off or the customer is
// unknown.
func (e *Engine) liveChecks(ctx context.Context, dev *store.Device, chat *store.Chat) []toolTrace {
	bc := e.activeBilling(ctx)
	if bc == nil || dev == nil {
		return nil
	}
	ch := waChat{deviceID: dev.ID, jid: chat.JID, chatID: chat.ID}
	cust, _ := e.resolveCustomer(ctx, bc, ch)
	if cust == nil || cust.Count == 0 {
		return nil
	}
	phone := e.phoneOf(ctx, ch)
	defs := e.toolDefs(ctx, bc)
	binder := newCustomerBinder(defs, cust, phone, e.log)
	var out []toolTrace
	for _, name := range []string{customerToolName, connToolName, ticketToolName} {
		if !hasTool(defs, name) {
			continue
		}
		args := binder.bind(name, json.RawMessage(`{}`))
		res, err := bc.Execute(ctx, phone, name, args)
		if err != nil {
			e.log.Warn("bot: pengecekan sistem untuk tindak lanjut gagal", "tool", name, "err", err)
			out = append(out, toolTrace{Name: name, Args: string(args), Result: `{"error":` + strconv.Quote(err.Error()) + `}`})
			continue
		}
		out = append(out, toolTrace{Name: name, Args: string(args), Result: string(res)})
	}
	return out
}

func hasTool(defs []ai.Tool, name string) bool {
	for _, t := range defs {
		if t.Function.Name == name {
			return true
		}
	}
	return false
}

// followupVerdict is what the model is asked to return.
type followupVerdict struct {
	Needed       bool   `json:"perlu_tindak_lanjut"`
	Category     string `json:"kategori"`
	Priority     string `json:"prioritas"`
	Issue        string `json:"kendala"`
	SystemCheck  string `json:"hasil_pengecekan"`
	Suggestion   string `json:"saran"`
	Area         string `json:"area"`
	IP           string `json:"ip"`
	ConnStatus   string `json:"status_koneksi"`
	LastSeen     string `json:"koneksi_terakhir"`
	Signal       string `json:"redaman"`
	Address      string `json:"alamat"`
	CustomerName string `json:"nama_pelanggan"`
	CustomerID   string `json:"id_pelanggan"`
	// Kind and Cause feed the chat report: the problem type as one of
	// store.FollowupKinds and the root cause in one line.
	Kind  string `json:"jenis_gangguan"`
	Cause string `json:"penyebab"`
	// NeedsVisit is the model's call on whether this realistically needs a
	// technician on site rather than a remote fix. Feeds the chat report.
	NeedsVisit bool `json:"perlu_kunjungan"`
	// Resolved is the customer saying the service is back to normal after
	// the fix; it closes the chat's open follow-up.
	Resolved bool `json:"sudah_normal"`
	// A conversation may be a sales lead instead of (or as well as) a
	// problem: someone asking for a new installation.
	IsProspect bool `json:"prospek_pemasangan"`
	Prospect   struct {
		Name    string `json:"nama"`
		Address string `json:"alamat"`
		Area    string `json:"area"`
		Package string `json:"paket"`
		Notes   string `json:"catatan"`
	} `json:"prospek"`
}

// resolvedWords are how a customer says the problem is gone. They only
// matter when the chat has an open follow-up, and the model still decides.
var resolvedWords = regexp.MustCompile(`(?i)sudah (normal|bisa|nyala|lancar|jalan|kembali|connect|konek|aman|oke|ok|stabil|hidup|masuk|up)|udah (normal|bisa|nyala|lancar|jalan|konek|aman|oke|ok|stabil|hidup)|normal (lagi|kembali)|bisa lagi|nyala lagi|lancar lagi|sudah teratasi|sudah selesai|sudah beres|sudah diperbaiki|makasih (ya|kak|min|bang|mas|mbak)|terima ?kasih`)

// prospectWords are the phrases of someone who is not a customer yet.
var prospectWords = regexp.MustCompile(`(?i)pasang baru|pemasangan|pasang wifi|pasang internet|mau pasang|ingin pasang|daftar baru|berlangganan|langganan baru|harga paket|paket internet|promo|jangkauan|coverage|area .*(terjangkau|masuk)|survey|biaya pasang|pendaftaran`)

const followupSystemPrompt = `Kamu analis NOC sebuah ISP. Kamu membaca percakapan WhatsApp antara pelanggan dan bot CS, ` +
	`beserta hasil mentah pengecekan sistem (JSON dari billing/RADIUS/ONU) bila ada. Tugasmu menulis catatan tindak lanjut untuk teknisi.
Jawab HANYA dengan satu objek JSON, tanpa penjelasan, dengan kunci:
- perlu_tindak_lanjut: true bila ada masalah yang perlu ditangani manusia (gangguan, keluhan belum tuntas, permintaan yang tidak bisa diselesaikan bot). false bila percakapan selesai tanpa masalah tersisa.
- kategori: "gangguan" | "tagihan" | "permintaan" | "lainnya"
- prioritas: "tinggi" (layanan mati total / pelanggan marah / berulang) | "sedang" | "rendah"
- kendala: rekap keluhan pelanggan dalam 1-2 kalimat, bahasa Indonesia, maksimal 220 karakter.
- hasil_pengecekan: apa kata sistem, hanya dari data JSON yang diberikan (status sesi, IP, redaman, ONU, tiket). Maksimal 320 karakter. Bila tidak ada data sistem, tulis "Belum ada pengecekan sistem".
- saran: langkah perbaikan konkret untuk teknisi/CS, maksimal 320 karakter. Bila data sistem menunjukkan sesi PPPoE online dan ONU/redaman normal tetapi pelanggan tetap tidak bisa internet, sarankan menyegarkan sesi PPPoE (putus sesi dari billing agar modem tersambung ulang) lalu matikan-nyalakan modem, sebelum mengirim teknisi.
- area: area/wilayah/POP/ODP pelanggan dari data, atau "".
- ip: alamat IP pelanggan dari data, atau "".
- status_koneksi: "online" | "offline" | "" (tidak diketahui).
- koneksi_terakhir: waktu/uptime koneksi terakhir persis seperti di data, atau "".
- redaman: nilai redaman/RX power persis seperti di data (misal "-24.3 dBm"), atau "".
- alamat, nama_pelanggan, id_pelanggan: dari data bila ada, atau "".
- jenis_gangguan: untuk kategori gangguan, salah satu dari "putus_total" (LOS/mati total), "redaman" (redaman tinggi), "pppoe" (sesi tidak naik/offline padahal ONU hidup), "lambat" (lemot/tidak stabil), "perangkat" (modem/ONT), "kabel" (kabel/drop core/konektor), "listrik" (listrik padam), "isolir" (isolir/tagihan), "lainnya". Untuk kategori lain tulis "lainnya".
- penyebab: akar masalah dalam satu kalimat pendek berdasarkan data (mis. "Redaman -28 dBm, kemungkinan kabel drop tertekuk"), atau "" bila belum bisa disimpulkan.
- perlu_kunjungan: true bila masalah realistis butuh teknisi datang ke lokasi (kabel/konektor/drop core putus atau tertekuk, ganti/perbaiki perangkat ONT/modem, redaman tinggi karena masalah fisik, instalasi/relokasi). false bila bisa dituntaskan jarak jauh (reset/putus sesi PPPoE, ubah konfigurasi, urusan tagihan/isolir, atau cukup panduan ke pelanggan). false juga bila belum jelas butuh kunjungan.
- sudah_normal: true bila pelanggan dalam pesan terakhirnya MENGONFIRMASI bahwa layanan sudah normal/bisa dipakai lagi atau masalahnya sudah selesai (setelah saran dijalankan atau perbaikan dilakukan). false bila masih mengeluh, hanya bertanya, atau belum mencoba.
- prospek_pemasangan: true bila orang ini BUKAN pelanggan dan sedang menanyakan pemasangan/langganan baru, harga paket, atau jangkauan area untuk pasang baru. false untuk pelanggan lama.
- prospek: bila prospek_pemasangan true, objek {nama, alamat, area, paket, catatan} dari apa yang disebut di percakapan; kosongkan yang tidak disebut. catatan berisi ringkasan kebutuhan (mis. "butuh 50 Mbps untuk warnet, minta survey Sabtu").
Jangan mengarang nilai yang tidak ada di data. Jangan pakai markdown.`

// analyzeFollowup is the core: builds the prompt from the conversation and
// the tool results, asks the model, merges in what the structured data says
// on its own, and writes or updates the chat's open row.
func (e *Engine) analyzeFollowup(ctx context.Context, dev *store.Device, chat *store.Chat, traces []toolTrace,
	source string, escalationID *int64, mayDecline bool) (*store.Followup, error) {
	if e.ai == nil || !e.ai.Ready() {
		return nil, errors.New("AI belum dikonfigurasi")
	}
	loc := e.db.Location()
	if loc == nil {
		loc = time.Local
	}
	msgs, _ := e.db.ListMessages(ctx, chat.ID, followupHistory, 0)
	transcript := clampRunes(buildTranscript(msgs, loc), followupTranscriptRunes)

	var sb strings.Builder
	sb.WriteString("Pelanggan: " + displayName(chat.Name) + "\n")
	sb.WriteString("Waktu sekarang: " + time.Now().In(loc).Format("02 Jan 2006 15:04") + "\n\n")
	sb.WriteString("=== Percakapan terakhir ===\n" + transcript + "\n")
	if len(traces) > 0 {
		sb.WriteString("\n=== Hasil pengecekan sistem (JSON mentah) ===\n")
		for _, tr := range traces {
			sb.WriteString("[" + tr.Name + "] " + clampRunes(tr.Result, followupToolRunes) + "\n")
		}
	} else {
		sb.WriteString("\n=== Hasil pengecekan sistem ===\n(tidak ada)\n")
	}

	raw, err := e.ai.Complete(ctx, followupSystemPrompt, sb.String())
	if err != nil {
		return nil, err
	}
	v, err := parseVerdict(raw)
	if err != nil {
		return nil, fmt.Errorf("jawaban model tidak bisa dibaca: %w", err)
	}
	if v.IsProspect {
		e.recordProspect(ctx, dev, chat, v)
	}
	if v.Resolved {
		if row, err := e.db.OpenFollowupForChat(ctx, chat.ID); err == nil && row != nil {
			return e.autoCloseFollowup(ctx, chat, row, traces)
		}
	}
	if mayDecline && !v.Needed {
		e.log.Info("bot: tindak lanjut tidak diperlukan", "chat", chat.Name)
		return nil, nil
	}

	// What the data says on its own, used wherever the model left a blank.
	facts := extractFacts(traces)
	row, err := e.db.OpenFollowupForChat(ctx, chat.ID)
	if err != nil {
		return nil, err
	}
	created := row == nil
	if created {
		row = &store.Followup{ChatID: chat.ID, ChatJID: chat.JID, Source: source, Status: store.FollowupOpen}
		if dev != nil {
			row.DeviceID = dev.ID
		}
	}
	if escalationID != nil {
		row.EscalationID = escalationID
	}
	if source == "escalation" {
		row.Source = source
	}
	e.fillCustomer(ctx, dev, chat, row, v, facts)

	row.Category = pick(v.Category, row.Category, "lainnya")
	row.Kind = pick(validKind(v.Kind), row.Kind, "")
	row.Cause = pick(clampRunes(oneLine(v.Cause), 300), row.Cause, "")
	row.Priority = pick(v.Priority, row.Priority, "sedang")
	// Once an assessment says a visit is needed, keep it flagged until the row
	// is closed: a later message that does not mention the physical fault must
	// not quietly clear a dispatch the field team may already be acting on.
	row.NeedsVisit = v.NeedsVisit || row.NeedsVisit
	row.Issue = pick(clampRunes(oneLine(v.Issue), 300), row.Issue, "")
	row.Suggestion = pick(clampRunes(strings.TrimSpace(v.Suggestion), 400), row.Suggestion, "")
	if len(traces) > 0 {
		row.SystemCheck = pick(clampRunes(strings.TrimSpace(v.SystemCheck), 400), facts.summary, "")
		now := time.Now()
		row.CheckedAt = &now
		row.IP = pick(v.IP, facts.ip, row.IP)
		row.ConnStatus = normalizeConn(pick(v.ConnStatus, facts.conn, row.ConnStatus))
		row.LastSeen = pick(v.LastSeen, facts.lastSeen, row.LastSeen)
		row.Signal = pick(v.Signal, facts.signal, row.Signal)
		// Billing's linked zone (already on the row) wins; the tool text and
		// the model only fill a blank.
		row.Area = pick(row.Area, facts.area, v.Area)
	} else {
		row.SystemCheck = pick(clampRunes(strings.TrimSpace(v.SystemCheck), 400), row.SystemCheck, "Belum ada pengecekan sistem")
		row.Area = pick(row.Area, v.Area, "")
	}
	if row.Status == store.FollowupDone {
		row.Status = store.FollowupOpen
	}
	if created {
		err = e.db.CreateFollowup(ctx, row)
	} else {
		err = e.db.UpdateFollowup(ctx, row)
	}
	if err != nil {
		return nil, err
	}
	e.db.Log(ctx, "bot", "followup", fmt.Sprintf("Tindak lanjut #%d untuk %s: %s", row.ID, displayName(chat.Name), clampRunes(row.Issue, 80)))
	e.broadcast(EventFollowup, row)
	e.broadcast(realtime.EventNotice, map[string]any{
		"level": "info",
		"text":  "Tindak lanjut: " + displayName(chat.Name) + " — " + clampRunes(row.Issue, 80),
	})
	return row, nil
}

// fillCustomer sets the identity columns from the best source available: the
// billing link for this number, then the get_customer result, then the
// model's reading, then the chat itself.
func (e *Engine) fillCustomer(ctx context.Context, dev *store.Device, chat *store.Chat, row *store.Followup, v *followupVerdict, facts toolFacts) {
	phone := ""
	if dev != nil {
		phone = e.phoneOf(ctx, waChat{deviceID: dev.ID, jid: chat.JID, chatID: chat.ID})
	}
	if phone == "" {
		if i := strings.IndexByte(chat.JID, '@'); i > 0 && strings.HasSuffix(chat.JID, "@s.whatsapp.net") {
			phone = chat.JID[:i]
		}
	}
	row.Phone = pick(phone, row.Phone, "")
	if phone != "" {
		if link, err := e.db.CustomerLinkByPhone(ctx, phone); err == nil && link != nil {
			row.CustomerID = pick(link.CustomerID, row.CustomerID, "")
			row.CustomerName = pick(link.Name, row.CustomerName, "")
			if c := customerFromPayload(link.Payload); c != nil {
				row.Address = pick(c.Address, row.Address, "")
				row.CustomerID = pick(c.CustomerID, row.CustomerID, "")
				row.CustomerName = pick(c.Name, row.CustomerName, "")
				// The area is the zone billing links the account to; the
				// ODP and OLT stand in when the zone is blank. This wins
				// over whatever the model or the tool text said.
				row.Area = pick(billing.AreaOf(c), row.Area)
			}
		}
	}
	row.CustomerID = pick(row.CustomerID, facts.customerID, v.CustomerID)
	row.CustomerName = pick(row.CustomerName, facts.customerName, pick(v.CustomerName, displayName(chat.Name), ""))
	row.Address = pick(row.Address, facts.address, v.Address)
	row.Area = pick(row.Area, facts.area, v.Area)
}

// customerFromPayload reads the primary customer out of a stored billing
// answer, whichever of the two shapes it was saved in.
func customerFromPayload(payload string) *billing.Customer {
	if strings.TrimSpace(payload) == "" {
		return nil
	}
	var l billing.Lookup
	if err := json.Unmarshal([]byte(payload), &l); err == nil && len(l.Customers) > 0 {
		return l.Primary()
	}
	var c billing.Customer
	if err := json.Unmarshal([]byte(payload), &c); err == nil && (c.CustomerID != "" || c.Name != "") {
		return &c
	}
	return nil
}

// pick returns the first non-blank value.
func pick(vals ...string) string {
	for _, v := range vals {
		if s := strings.TrimSpace(v); s != "" {
			return s
		}
	}
	return ""
}

func normalizeConn(s string) string {
	s = strings.ToLower(strings.TrimSpace(s))
	switch {
	case s == "" || strings.Contains(s, "tidak_diketahui") || strings.Contains(s, "unknown"):
		return ""
	case strings.Contains(s, "offline") || strings.Contains(s, "tidak") || strings.Contains(s, "putus") || s == "false" || s == "0" || s == "down":
		return "offline"
	case strings.Contains(s, "online") || strings.Contains(s, "aktif") || strings.Contains(s, "tersambung") || s == "true" || s == "1" || s == "up" || strings.Contains(s, "connected"):
		return "online"
	}
	return s
}

// parseVerdict reads the model's JSON, tolerating a code fence or a sentence
// around it.
func parseVerdict(raw string) (*followupVerdict, error) {
	s := strings.TrimSpace(raw)
	s = strings.TrimPrefix(s, "```json")
	s = strings.TrimPrefix(s, "```")
	s = strings.TrimSuffix(s, "```")
	if i := strings.IndexByte(s, '{'); i >= 0 {
		if j := strings.LastIndexByte(s, '}'); j > i {
			s = s[i : j+1]
		}
	}
	var v followupVerdict
	if err := json.Unmarshal([]byte(s), &v); err != nil {
		return nil, err
	}
	return &v, nil
}

// toolFacts is what can be read out of the raw tool answers without a model:
// the keys billing uses are not fixed, so each field is matched by a family
// of names and the first hit wins.
type toolFacts struct {
	ip, conn, lastSeen, signal, area, address, customerID, customerName, summary string
}

var (
	keyIP       = regexp.MustCompile(`(?i)^(ip|ip_address|ipaddress|framed_ip|framedipaddress|ip_pelanggan|alamat_ip|remote_address)$`)
	keyConn     = regexp.MustCompile(`(?i)^(online|is_online|status_koneksi|koneksi|connection|connection_status|session|sesi|status_sesi|pppoe|pppoe_status|aktif|connected)$`)
	keyLastSeen = regexp.MustCompile(`(?i)^(last_seen|last_online|terakhir_online|koneksi_terakhir|last_connected|uptime|online_sejak|sejak|acct_start|start_time|terakhir|terakhir_terlihat|terakhir_sinkron)$`)
	keySignal   = regexp.MustCompile(`(?i)^(redaman|redaman_text|redaman_rx|rx_power|rxpower|rx|onu_rx|optical|optical_power|signal|sinyal|attenuation|power_rx)$`)
	keyArea     = regexp.MustCompile(`(?i)^(area|wilayah|zona|zone|pop|odp|olt|region|cluster|lokasi)$`)
	keyAddress  = regexp.MustCompile(`(?i)^(address|alamat|alamat_pemasangan|installation_address)$`)
	keyCustID   = regexp.MustCompile(`(?i)^(customer_id|id_pelanggan|kode_pelanggan|customer_code)$`)
	keyCustName = regexp.MustCompile(`(?i)^(name|nama|nama_pelanggan|customer_name)$`)
)

// connStatusResult is the shape billing's status_koneksi_saya actually
// returns (IntegrasiGateway::connectionStatus): the RADIUS session and the
// ONU side, each with its own status, so "status" is read from the right
// place instead of from whichever key the generic walk met first.
type connStatusResult struct {
	Ringkasan string `json:"ringkasan"`
	Radius    struct {
		Status           string `json:"status"`
		BisaDicek        bool   `json:"bisa_dicek"`
		Sejak            string `json:"sejak"`
		IP               string `json:"ip"`
		TerakhirTerlihat string `json:"terakhir_terlihat"`
		PenyebabPutus    string `json:"penyebab_putus"`
	} `json:"radius"`
	Onu struct {
		Status          string `json:"status"`
		BisaDicek       bool   `json:"bisa_dicek"`
		RedamanRx       any    `json:"redaman_rx"`
		RedamanText     string `json:"redaman_text"`
		TerakhirSinkron string `json:"terakhir_sinkron"`
	} `json:"onu"`
}

func extractFacts(traces []toolTrace) toolFacts {
	var f toolFacts
	var notes []string
	for _, tr := range traces {
		if tr.Name == connToolName {
			var cs connStatusResult
			if json.Unmarshal([]byte(tr.Result), &cs) == nil && (cs.Radius.BisaDicek || cs.Onu.BisaDicek || cs.Ringkasan != "") {
				if cs.Radius.BisaDicek {
					f.conn = pick(f.conn, cs.Radius.Status)
				} else if cs.Onu.BisaDicek {
					f.conn = pick(f.conn, cs.Onu.Status)
				}
				f.ip = pick(f.ip, cs.Radius.IP)
				if cs.Radius.Status == "online" {
					f.lastSeen = pick(f.lastSeen, prefixIf("online sejak ", cs.Radius.Sejak))
				} else {
					f.lastSeen = pick(f.lastSeen, cs.Radius.TerakhirTerlihat, cs.Onu.TerakhirSinkron)
				}
				f.signal = pick(f.signal, cs.Onu.RedamanText, scalar(cs.Onu.RedamanRx))
				if cs.Ringkasan != "" {
					notes = append(notes, "Status koneksi: "+clampRunes(oneLine(cs.Ringkasan), 300))
				} else {
					notes = append(notes, "Status koneksi: "+clampRunes(oneLine(tr.Result), 200))
				}
				continue
			}
		}
		var v any
		if err := json.Unmarshal([]byte(tr.Result), &v); err != nil {
			continue
		}
		walkJSON("", v, func(key string, val any) {
			s := scalar(val)
			if s == "" {
				return
			}
			switch {
			case keyIP.MatchString(key) && f.ip == "":
				f.ip = s
			case keyConn.MatchString(key) && f.conn == "":
				f.conn = s
			case keyLastSeen.MatchString(key) && f.lastSeen == "":
				f.lastSeen = s
			case keySignal.MatchString(key) && f.signal == "":
				f.signal = s
			case keyArea.MatchString(key) && f.area == "":
				f.area = s
			case keyAddress.MatchString(key) && f.address == "":
				f.address = s
			case keyCustID.MatchString(key) && f.customerID == "":
				f.customerID = s
			case keyCustName.MatchString(key) && f.customerName == "":
				f.customerName = s
			}
		})
		if tr.Name == connToolName {
			notes = append(notes, "Status koneksi: "+clampRunes(oneLine(tr.Result), 200))
		}
	}
	f.summary = strings.Join(notes, " | ")
	return f
}

// walkJSON visits every key/value pair in a decoded JSON document.
func prefixIf(prefix, v string) string {
	if strings.TrimSpace(v) == "" {
		return ""
	}
	return prefix + v
}

func walkJSON(key string, v any, visit func(key string, val any)) {
	switch t := v.(type) {
	case map[string]any:
		for k, child := range t {
			walkJSON(k, child, visit)
		}
	case []any:
		for _, child := range t {
			walkJSON(key, child, visit)
		}
	default:
		if key != "" {
			visit(key, v)
		}
	}
}

func scalar(v any) string {
	switch t := v.(type) {
	case string:
		return strings.TrimSpace(t)
	case float64:
		return strconv.FormatFloat(t, 'f', -1, 64)
	case bool:
		if t {
			return "true"
		}
		return "false"
	}
	return ""
}

func validKind(k string) string {
	k = strings.ToLower(strings.TrimSpace(k))
	for _, known := range store.FollowupKinds {
		if k == known {
			return k
		}
	}
	return ""
}

// recordProspect opens or refreshes the chat's sales lead. One active row per
// chat: a second message from the same person updates what we know rather
// than listing them twice.
func (e *Engine) recordProspect(ctx context.Context, dev *store.Device, chat *store.Chat, v *followupVerdict) {
	row, err := e.db.ActiveProspectForChat(ctx, chat.ID)
	if err != nil {
		e.log.Warn("bot: gagal membaca prospek", "chat", chat.Name, "err", err)
		return
	}
	created := row == nil
	if created {
		row = &store.Prospect{ChatID: chat.ID, ChatJID: chat.JID, Source: "ai", Status: store.ProspectNew}
		if dev != nil {
			row.DeviceID = dev.ID
		}
	} else {
		row.Hits++
	}
	phone := ""
	if dev != nil {
		phone = e.phoneOf(ctx, waChat{deviceID: dev.ID, jid: chat.JID, chatID: chat.ID})
	}
	row.Phone = pick(row.Phone, phone)
	row.Name = pick(clampRunes(v.Prospect.Name, 120), row.Name, displayName(chat.Name))
	row.Address = pick(clampRunes(v.Prospect.Address, 300), row.Address)
	row.Area = pick(clampRunes(v.Prospect.Area, 120), row.Area)
	row.Package = pick(clampRunes(v.Prospect.Package, 120), row.Package)
	row.Summary = pick(clampRunes(oneLine(v.Prospect.Notes), 400), row.Summary)
	now := time.Now()
	row.LastMessageAt = &now
	if created {
		err = e.db.CreateProspect(ctx, row)
	} else {
		err = e.db.UpdateProspect(ctx, row)
	}
	if err != nil {
		e.log.Warn("bot: gagal menyimpan prospek", "chat", chat.Name, "err", err)
		return
	}
	e.db.Log(ctx, "bot", "prospect", fmt.Sprintf("Calon pelanggan baru #%d: %s", row.ID, row.Name))
	e.broadcast("prospect", row)
	if created {
		e.broadcast(realtime.EventNotice, map[string]any{"level": "info", "text": "Calon pelanggan baru: " + row.Name})
	}
}

// autoCloseFollowup closes the chat's open problem because the customer said
// it is fixed. The note records who said so and, when a check ran this turn,
// what the system saw, so the report's "perbaikan" column is not blank.
func (e *Engine) autoCloseFollowup(ctx context.Context, chat *store.Chat, row *store.Followup, traces []toolTrace) (*store.Followup, error) {
	note := "Pelanggan mengonfirmasi layanan sudah normal kembali (ditutup otomatis)"
	if facts := extractFacts(traces); facts.conn != "" || facts.signal != "" {
		bits := []string{}
		if c := normalizeConn(facts.conn); c != "" {
			bits = append(bits, "koneksi "+c)
		}
		if facts.signal != "" {
			bits = append(bits, "redaman "+facts.signal)
		}
		if len(bits) > 0 {
			note += "; sistem: " + strings.Join(bits, ", ")
		}
	}
	if strings.TrimSpace(row.Note) != "" {
		note = strings.TrimSpace(row.Note) + " | " + note
	}
	if err := e.db.SetFollowupStatus(ctx, row.ID, store.FollowupDone, "pelanggan", clampRunes(note, 800)); err != nil {
		return nil, err
	}
	updated, err := e.db.FollowupByID(ctx, row.ID)
	if err != nil {
		return nil, err
	}
	e.db.Log(ctx, "bot", "followup.autoclose", fmt.Sprintf("Tindak lanjut #%d untuk %s ditutup: pelanggan konfirmasi normal", row.ID, displayName(chat.Name)))
	e.broadcast(EventFollowup, updated)
	e.broadcast(realtime.EventNotice, map[string]any{
		"level": "success", "text": "Tindak lanjut " + displayName(chat.Name) + " ditutup otomatis: pelanggan konfirmasi sudah normal.",
	})
	return updated, nil
}
