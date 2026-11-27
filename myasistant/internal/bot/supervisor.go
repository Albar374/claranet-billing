package bot

import (
	"context"
	"encoding/json"
	"fmt"
	"regexp"
	"strconv"
	"strings"
	"sync"
	"time"

	"github.com/ragil/myasistant/internal/ai"
	"github.com/ragil/myasistant/internal/billing"
	"github.com/ragil/myasistant/internal/realtime"
	"github.com/ragil/myasistant/internal/store"
)

// Escalation to a human supervisor.
//
// When the bot cannot handle a conversation it sends exactly one WhatsApp
// message to a supervisor, then stops replying to that chat so a person can
// take over. Everything the feature needs lives in this file; the shared files
// only gained the few hooks that cannot live anywhere else.
//
// Two rules shape the whole design, and both are about what is *not* a signal:
//
//   - A fleet-wide failure is never an escalation. Billing being unreachable
//     and the AI erroring out are conditions forty customers hit at the same
//     minute, and forty identical WhatsApp messages are something a supervisor
//     cannot act on from a phone. Those already reach the dashboard through
//     notifyError, and that is where they stay.
//   - The bot's own words are never a signal. defaultSystemPrompt,
//     toolGuardPrompt and undeterminedCustomerPrompt all *order* the model to
//     offer "tim kami akan membantu", so matching that phrase on a reply would
//     escalate almost every correctly-behaved answer. Only the incoming
//     message is ever matched; see askedForHuman and its regression test.

// Reason codes. They are stored on the row and rendered to the supervisor
// through reasonWords, so they are short, stable and never change meaning.
const (
	// reasonAskHuman: the incoming message asks for a person.
	reasonAskHuman = "minta_manusia"
	// reasonDropped: cleanReply threw the model's answer away and the customer
	// got fallbackReply instead.
	reasonDropped = "jawaban_dibuang"
	// reasonToolLimit: the tool loop used its whole round budget.
	reasonToolLimit = "batas_alat"
	// reasonRepeat: the same incoming question for the third time.
	reasonRepeat = "pertanyaan_berulang"
	// reasonAIAsked: the model called the escalation tool.
	reasonAIAsked = "diminta_ai"
)

// reasonOrder decides which code is reported when a single turn trips more
// than one. It runs from "the customer said so" down to "we inferred it", so
// the supervisor reads the most concrete explanation available.
var reasonOrder = []string{reasonAskHuman, reasonAIAsked, reasonDropped, reasonToolLimit, reasonRepeat}

// reasonWords renders a code for a human reading a WhatsApp bubble.
var reasonWords = map[string]string{
	reasonAskHuman:  "pelanggan minta bicara dengan orang",
	reasonDropped:   "jawaban bot tidak layak dikirim, pelanggan hanya menerima balasan maaf",
	reasonToolLimit: "bot kehabisan batas percobaan saat mencari data",
	reasonRepeat:    "pertanyaan yang sama diulang tiga kali",
	reasonAIAsked:   "bot sendiri meminta bantuan supervisor",
}

const (
	// supervisorMinTakeover is the floor on how long an escalated chat stays
	// muted. It exists because bot.takeover_minutes may legitimately be 0,
	// which means "until a human releases it" — fine for an operator who is
	// looking at the dashboard, fatal for an automatic hand-over nobody is
	// watching, since store.ExpireTakeovers only ever picks up rows that have
	// a takeover_until. Half an hour is long enough for a supervisor to read
	// the message and short enough that a forgotten chat heals itself.
	supervisorMinTakeover = 30

	// supervisorMessageLimit is the length budget for the supervisor's
	// message. A WhatsApp bubble that has to be expanded to be read is a
	// bubble that gets read later.
	supervisorMessageLimit = 700

	// supervisorSummaryLimit and supervisorQuoteLimit keep the two
	// variable-length parts from eating the whole budget between them.
	supervisorSummaryLimit = 320
	supervisorQuoteLimit   = 160

	// supervisorSummaryTimeout bounds the one extra model call an escalation
	// costs. The customer already has their answer by then, but the per-chat
	// lock is still held, so this may not hang.
	supervisorSummaryTimeout = 20 * time.Second

	// supervisorSendTimeout bounds one message to one supervisor.
	supervisorSendTimeout = 15 * time.Second

	// supervisorHistory is how much of the conversation the summariser sees.
	supervisorHistory = 12

	// repeatHistory is how far back the repeated-question check looks, and
	// repeatMinRunes is the length below which a message is conversational
	// noise rather than a question: "ok", "ya", "pak?", "halo" repeat all day
	// in a healthy chat and must never escalate anything.
	repeatHistory  = 14
	repeatMinRunes = 15
	repeatCount    = 3
)

// ---------------------------------------------------------------------------
// Detecting that the bot is stuck
// ---------------------------------------------------------------------------

// askedForHumanPatterns is a curated list, not a keyword soup. Each alternative
// requires both a request and a human noun, because "saya tadi sudah ke kantor
// cs" is a statement and "admin" alone is half the vocabulary of a billing
// chat.
//
// Note what is deliberately absent: "teruskan" and "tim". The bot is instructed
// by three separate prompts to say "akan saya teruskan ke tim kami", and while
// this regex is only ever run against the *incoming* message, leaving those
// words out means even a misuse of it could not escalate the bot's own
// politeness. TestSupervisorIgnoresTheBotsOwnPromise pins that.
var askedForHumanPatterns = []string{
	// "mau bicara dengan manusia", "bisa chat sama cs?", "tolong dihubungkan ke teknisi"
	`\b(?:mau|ingin|pengen|pingin|boleh|bisa|tolong|minta|pengin)\b[^.?!\n]{0,30}\b(?:bicara|berbicara|ngomong|ngobrol|chat|dihubungkan|disambungkan|terhubung|bertemu)\b[^.?!\n]{0,30}\b(?:manusia|orang|admin|cs|customer service|operator|teknisi|petugas|staf|staff|agen)\b`,
	// "hubungkan saya ke cs", "sambungkan ke operator", "panggilkan teknisi"
	`\b(?:hubungkan|sambungkan|panggilkan|panggil)\b[^.?!\n]{0,30}\b(?:manusia|orang|admin|cs|customer service|operator|teknisi|petugas|staf|staff|agen)\b`,
	// "ini bukan bot kan", "saya tidak mau bot"
	`\bbukan\s+(?:bot|robot|mesin|ai)\b`,
	`\b(?:jangan|stop|berhenti|males|malas|capek|cape)\b[^.?!\n]{0,20}\b(?:bot|robot|chatbot)\b`,
	// "adminnya mana", "cs dong", "ada petugasnya?"
	`\b(?:admin|cs|customer service|operator|teknisi|petugas)(?:nya)?\s*(?:mana|dong|please)\b`,
	`\bada\s+(?:manusia|orang|admin|cs|petugas|operator)(?:nya)?\s*(?:\?|kah\b|gak\b|nggak\b|tidak\b|ga\b|$)`,
	// English, because a share of customers switch to it when they give up.
	`\b(?:speak|talk|chat)\s+(?:to|with)\s+(?:a\s+)?(?:human|person|agent|someone|operator)\b`,
	`\bhuman\s+(?:agent|operator|being)\b`,
	`\breal\s+person\b`,
}

var reAskedForHuman = regexp.MustCompile(`(?i)(?:` + strings.Join(askedForHumanPatterns, "|") + `)`)

// askedForHuman reports whether an *incoming* message asks for a person. It
// must never be called on anything the bot itself wrote.
func askedForHuman(body string) bool {
	b := strings.TrimSpace(body)
	if b == "" {
		return false
	}
	return reAskedForHuman.MatchString(b)
}

// reNotWord is everything that is not a letter or a digit, used to normalise a
// question before comparing it with an earlier one.
var reNotWord = regexp.MustCompile(`[^\p{L}\p{N}]+`)

// normalizeQuestion folds a message down to the words it is made of, so
// "Kapan diperbaiki?" and "kapan diperbaiki ..." count as the same question.
func normalizeQuestion(s string) string {
	return strings.TrimSpace(reNotWord.ReplaceAllString(strings.ToLower(s), " "))
}

// repeatedQuestion reports whether this incoming message is the third time the
// same thing has been asked.
//
// Only incoming messages are compared — the bot repeating itself is a separate
// problem — and only messages long enough to be a question at all. Without the
// length floor a polite customer answering "ok" three times would be handed to
// a supervisor.
func (e *Engine) repeatedQuestion(ctx context.Context, chat *store.Chat, msg *store.Message) bool {
	key := normalizeQuestion(msg.Body)
	if len([]rune(key)) < repeatMinRunes {
		return false
	}
	if e.db == nil {
		return false
	}
	rows, err := e.db.RecentContext(ctx, chat.ID, repeatHistory)
	if err != nil {
		e.log.Warn("bot: gagal membaca riwayat untuk deteksi pertanyaan berulang", "err", err)
		return false
	}
	seen := 0
	counted := false
	for _, m := range rows {
		if m.FromMe {
			continue
		}
		if normalizeQuestion(m.Body) != key {
			continue
		}
		seen++
		if msg.WAMessageID != "" && m.WAMessageID == msg.WAMessageID {
			counted = true
		}
	}
	if !counted {
		// The message being handled is not in the stored history yet (the
		// pipeline is sometimes ahead of the writer), so it counts itself.
		seen++
	}
	return seen >= repeatCount
}

// ---------------------------------------------------------------------------
// Per-turn state
// ---------------------------------------------------------------------------

// supervisorTurn collects the stuck signals one reply produced. It travels on
// the context because two of the five signals are raised deep inside the tool
// loop — the round budget running out, and the model calling the escalation
// tool — where threading another parameter through would touch far more of
// tools.go than the feature is worth.
type supervisorTurn struct {
	mu      sync.Mutex
	reasons map[string]string
	// onIncoming is true when at least one signal was detected on the message
	// the customer just sent, which is the only case where the customer can
	// still be told, inside the answer they are waiting for, that a colleague
	// will follow up.
	onIncoming bool
	// tools is every tool call the model made this turn, kept for the
	// follow-up analysis that runs after the reply.
	tools []toolTrace
	// reports are ready-made messages a tool wants delivered verbatim after
	// the model's reply. The modem reader uses it: its result is a table of
	// values a technician reads off, and a model paraphrasing it would drop
	// half the fields and round the rest.
	reports []string
}

type supervisorTurnKey struct{}

// supervisorTurnFrom returns the turn riding on a context, or nil. Every
// method below tolerates a nil receiver, so callers never branch.
func supervisorTurnFrom(ctx context.Context) *supervisorTurn {
	t, _ := ctx.Value(supervisorTurnKey{}).(*supervisorTurn)
	return t
}

func (t *supervisorTurn) mark(code, detail string) {
	if t == nil || code == "" {
		return
	}
	t.mu.Lock()
	defer t.mu.Unlock()
	if t.reasons == nil {
		t.reasons = make(map[string]string, 2)
	}
	if _, ok := t.reasons[code]; !ok {
		t.reasons[code] = detail
	}
}

// reason returns the code to report and its detail, or "" when nothing tripped.
func (t *supervisorTurn) reason() (string, string) {
	if t == nil {
		return "", ""
	}
	t.mu.Lock()
	defer t.mu.Unlock()
	for _, code := range reasonOrder {
		if detail, ok := t.reasons[code]; ok {
			return code, detail
		}
	}
	return "", ""
}

// beginSupervisorTurn runs the two incoming-message checks and puts a fresh
// turn on the context. It is called once per AI reply, before the prompt is
// finished, because what it finds changes the prompt.
func (e *Engine) beginSupervisorTurn(ctx context.Context, dev *store.Device, chat *store.Chat, msg *store.Message) (context.Context, *supervisorTurn) {
	t := &supervisorTurn{}
	ctx = context.WithValue(ctx, supervisorTurnKey{}, t)
	// A group never escalates, so there is nothing to look for in one. The
	// config check keeps the cost off the hot path for everybody who has the
	// feature switched off, which is the default.
	//
	// The device's own recipient list decides usability here, not the global
	// one: a device whose supervisor list is set is usable even when the
	// global field is blank, and the prompt that promises the customer a
	// colleague is coming must only be added when somebody will actually be
	// paged.
	if chat == nil || chat.IsGroup || msg == nil || !e.supervisorEnabled(ctx) ||
		!e.supervisorConfigFor(ctx, dev).usable() {
		return ctx, t
	}
	if askedForHuman(msg.Body) {
		t.mark(reasonAskHuman, "pesan masuk meminta ditangani orang")
		t.onIncoming = true
	}
	if e.repeatedQuestion(ctx, chat, msg) {
		t.mark(reasonRepeat, "pertanyaan yang sama masuk untuk ketiga kalinya")
		t.onIncoming = true
	}
	return ctx, t
}

// handoverPrompt is added to the system prompt when the *incoming* message
// already shows the bot is not going to settle this. The sentence itself is
// left to the model, exactly as expiringSoonPrompt does: a scripted line
// pasted onto a reply reads like a system notice, while the model is already
// writing in this customer's register.
//
// There is no counterpart for signals found after the reply: by then the
// customer has already received fallbackReply, which says the team will help.
const handoverPrompt = `Percakapan ini akan diteruskan ke rekan kami yang menangani secara manual. Selain tetap menjawab pertanyaannya sebaik mungkin dengan data yang ada, sisipkan SATU kalimat pendek dengan bahasamu sendiri yang memberi tahu bahwa rekan kami akan menindaklanjuti percakapan ini. Jangan menyalin kalimat ini, jangan mengulanginya, jangan menjanjikan waktu tertentu, dan jangan menyebut kata "supervisor", "eskalasi", atau nama sistem apa pun.`

// promptBlock returns the instruction to append, or "" when there is nothing
// to tell the customer.
func (t *supervisorTurn) promptBlock() string {
	if t == nil || !t.onIncoming {
		return ""
	}
	return handoverPrompt
}

// ---------------------------------------------------------------------------
// The model's own escalation tool
// ---------------------------------------------------------------------------

// escalateToolName is the second tool MyAsistant implements itself. It exists
// so the model can say "I am out of my depth" explicitly instead of inventing
// an answer — but calling it does not end the turn, and it cannot bypass any
// of the limits below. The model may ask; Go decides.
const escalateToolName = "eskalasi_ke_supervisor"

var escalateTool = ai.Tool{
	Type: "function",
	Function: ai.ToolFunction{
		Name: escalateToolName,
		Description: "Minta supervisor manusia menindaklanjuti percakapan ini. " +
			"Panggil HANYA kalau permintaan pelanggan benar-benar di luar yang bisa kamu selesaikan: " +
			"keluhan berat, permintaan yang butuh keputusan orang, atau pelanggan yang sudah tidak puas dengan jawabanmu. " +
			"Setelah memanggilnya kamu TETAP WAJIB menjawab pelanggan sekarang juga dengan sebaik-baiknya — " +
			"alat ini bukan cara untuk berhenti menjawab.",
		Parameters: json.RawMessage(`{"type":"object","properties":{` +
			`"alasan":{"type":"string","description":"Satu kalimat singkat: kenapa ini perlu orang"}},` +
			`"required":["alasan"]}`),
	},
}

// escalateToolResult is what the model is told after calling it. It states the
// supervisor has been informed and that an answer is still owed, because a
// tool that ends the turn becomes a give-up button.
const escalateToolResult = `{"ok":true,"status":"Supervisor sudah diberi tahu dan akan menindaklanjuti percakapan ini.",` +
	`"wajib":"Kamu tetap harus menjawab pelanggan SEKARANG dengan kalimat biasa dan sebaik mungkin. Jangan hanya menyuruh menunggu."}`

// runEscalate records the model's request on the turn. It deliberately does no
// sending and no checking: whether the request survives the window, the hourly
// ceiling and the recipient list is decided once, in escalate, after the
// customer has their reply.
func (e *Engine) runEscalate(ctx context.Context, args json.RawMessage) string {
	var in struct {
		Alasan string `json:"alasan"`
	}
	_ = json.Unmarshal(args, &in)
	detail := strings.TrimSpace(in.Alasan)
	if detail == "" {
		detail = "model meminta eskalasi tanpa menyebut alasan"
	}
	supervisorTurnFrom(ctx).mark(reasonAIAsked, clampRunes(detail, 300))
	return escalateToolResult
}

// supervisorToolAllowed reports whether the escalation tool may be offered at
// all. It is only ever reached from the tool path (billing active, private
// chat), and the setting lets an owner take the button away from the model
// without switching the whole feature off.
func (e *Engine) supervisorToolAllowed(ctx context.Context, dev *store.Device, chat *store.Chat) bool {
	if chat == nil || chat.IsGroup || !e.supervisorEnabled(ctx) {
		return false
	}
	cfg := e.supervisorConfigFor(ctx, dev)
	return cfg.usable() && cfg.allowAIRequest
}

// ---------------------------------------------------------------------------
// Configuration
// ---------------------------------------------------------------------------

type supervisorConfig struct {
	enabled        bool
	numbers        []string
	window         time.Duration
	maxPerHour     int
	allowAIRequest bool
	baseURL        string
}

// usable is the cheap gate: the feature is on and somebody can be reached.
func (c supervisorConfig) usable() bool { return c.enabled && len(c.numbers) > 0 }

// supervisorEnabled is the one-query gate for the hot path. Reading the whole
// configuration costs six settings lookups, and the feature is off by default,
// so every reply in every installation that never switched it on should pay
// for exactly one of them.
func (e *Engine) supervisorEnabled(ctx context.Context) bool {
	return e.db != nil && e.db.GetSetting(ctx, "supervisor.enabled", "false") == "true"
}

func (e *Engine) supervisorConfig(ctx context.Context) supervisorConfig {
	if e.db == nil {
		return supervisorConfig{}
	}
	cfg := supervisorConfig{
		enabled:        e.db.GetSetting(ctx, "supervisor.enabled", "false") == "true",
		numbers:        splitNumbers(e.db.GetSetting(ctx, "supervisor.numbers", "")),
		window:         time.Duration(settingInt(ctx, e.db, "supervisor.window_minutes", 60)) * time.Minute,
		maxPerHour:     settingInt(ctx, e.db, "supervisor.max_per_hour", 10),
		allowAIRequest: e.db.GetSetting(ctx, "supervisor.allow_ai_request", "true") == "true",
		baseURL:        strings.TrimRight(strings.TrimSpace(e.db.GetSetting(ctx, "app.base_url", "")), "/"),
	}
	if cfg.window < 0 {
		cfg.window = 0
	}
	return cfg
}

// supervisorConfigFor is supervisorConfig with the device's own recipients
// applied. Everything else -- the master switch, the per-chat window, the
// hourly ceiling -- stays global: those are throttles on how often a human is
// disturbed, and splitting them per device would multiply the fleet ceiling by
// the number of devices, which is the one thing the ceiling exists to prevent.
//
// Only the recipient list is per device, and it REPLACES the global list
// rather than extending it. The reason to set it at all is that this device's
// escalations belong to a different person; a merge would page both.
//
// dev == nil falls back to the global list: a caller without a device in hand
// is asking the fleet-wide question.
func (e *Engine) supervisorConfigFor(ctx context.Context, dev *store.Device) supervisorConfig {
	cfg := e.supervisorConfig(ctx)
	if dev == nil {
		return cfg
	}
	if own := splitNumbers(dev.SupervisorNumbers); len(own) > 0 {
		cfg.numbers = own
	}
	return cfg
}

func settingInt(ctx context.Context, db *store.DB, key string, def int) int {
	n, err := strconv.Atoi(strings.TrimSpace(db.GetSetting(ctx, key, "")))
	if err != nil {
		return def
	}
	return n
}

// splitNumbers parses the comma-separated setting into normalised,
// de-duplicated telephone numbers. Only commas, semicolons and newlines
// separate entries — never a space, because "+62 812 999 000" is one number
// written the way a person writes it, and splitting on the spaces would send
// three messages to three strangers. Anything that normalises to nothing is
// dropped here rather than one layer down in ResolveJID.
func splitNumbers(raw string) []string {
	seen := map[string]bool{}
	var out []string
	for _, part := range strings.FieldsFunc(raw, func(r rune) bool {
		return r == ',' || r == ';' || r == '\n' || r == '\r' || r == '\t'
	}) {
		n := billing.NormalizePhone(part)
		if n == "" || seen[n] {
			continue
		}
		seen[n] = true
		out = append(out, n)
	}
	return out
}

// SupervisorRecipients returns the numbers an escalation for this chat would
// actually reach, with the customer and the device itself already removed. The
// settings page uses it to show an owner who would be messaged.
func (e *Engine) SupervisorRecipients(ctx context.Context, dev *store.Device, chat *store.Chat) []string {
	return e.recipientsFor(ctx, e.supervisorConfigFor(ctx, dev), dev, chat)
}

// recipientsFor drops the supervisor numbers that must never be written to: the
// customer in this very chat (who would read their own escalation) and the
// device's own number (which is the gateway talking to itself, and on some
// WhatsApp accounts a loop). An empty result is a real answer and the caller
// must abandon the escalation on it — not write a row, not take the chat over.
func (e *Engine) recipientsFor(ctx context.Context, cfg supervisorConfig, dev *store.Device, chat *store.Chat) []string {
	skip := map[string]bool{}
	if dev != nil {
		if own := billing.NormalizePhone(dev.JID); own != "" {
			skip[own] = true
		}
	}
	if chat != nil && dev != nil {
		if cust := e.phoneOf(ctx, waChat{deviceID: dev.ID, jid: chat.JID}); cust != "" {
			skip[cust] = true
		}
	}
	var out []string
	for _, n := range cfg.numbers {
		if skip[n] {
			continue
		}
		out = append(out, n)
	}
	return out
}

// ---------------------------------------------------------------------------
// The escalation itself
// ---------------------------------------------------------------------------

// escalateIfStuck is the single hook replyAI calls once the customer's answer
// is on its way. It completes the one signal that can only be seen here — the
// cleaner having thrown the model's answer away — and then decides.
//
// raw is what the model produced; sent is what the customer actually received.
func (e *Engine) escalateIfStuck(ctx context.Context, dev *store.Device, chat *store.Chat, msg *store.Message, usedTools bool, raw, sent string) {
	turn := supervisorTurnFrom(ctx)
	// cleanReply only runs on the tool path, so only there can the answer have
	// been replaced. Comparing against the raw text matters: a model that
	// genuinely wrote the apology itself has not failed at anything.
	if usedTools && sent == fallbackReply && strings.TrimSpace(raw) != fallbackReply {
		turn.mark(reasonDropped, "cleanReply membuang jawaban model, pelanggan menerima balasan cadangan")
	}
	code, detail := turn.reason()
	if code == "" {
		return
	}
	e.escalate(ctx, dev, chat, msg, code, detail)
	// A chat from the customer app has its own humans: billing's CS. They are
	// told too (handoff), whether or not a supervisor was paged above.
	if isAppDevice(dev) {
		e.appHandoff(ctx, dev, chat)
	}
}

// escalate performs the hand-over. It runs inside the per-chat lock that
// HandleIncoming holds, which is what makes the window check below a decision
// rather than a race.
//
// The order is fixed and the comments say why: the customer's reply has
// already gone out, then the row is written, then the supervisor is messaged,
// then delivery is recorded, then the chat is taken over. Nothing in the
// supervisor path may cost the customer their answer.
func (e *Engine) escalate(ctx context.Context, dev *store.Device, chat *store.Chat, msg *store.Message, reason, detail string) {
	if chat == nil || dev == nil || e.db == nil || e.sender == nil {
		return
	}
	// A group reply is read by everyone in it and has no single customer to
	// hand over. Groups never escalate.
	if chat.IsGroup {
		return
	}
	cfg := e.supervisorConfigFor(ctx, dev)
	if !cfg.usable() {
		return // switched off, or nobody configured: return silently
	}

	recipients := e.recipientsFor(ctx, cfg, dev, chat)
	if len(recipients) == 0 {
		// Every configured supervisor turned out to be the customer or the
		// device itself. There is nobody to tell, so muting the chat would
		// only strand the customer with no bot and no human.
		e.log.Warn("bot: eskalasi dibatalkan, tidak ada supervisor yang bisa dihubungi",
			"chat", chat.Name, "reason", reason)
		return
	}

	if cfg.window > 0 {
		last, err := e.db.LastEscalationAt(ctx, chat.ID)
		if err != nil {
			e.log.Error("bot: gagal membaca eskalasi terakhir", "chat_id", chat.ID, "err", err)
		} else if last != nil && time.Since(*last) < cfg.window {
			e.log.Info("bot: eskalasi dilewati, masih dalam jendela chat ini",
				"chat", chat.Name, "reason", reason)
			return
		}
	}
	if cfg.maxPerHour > 0 {
		n, err := e.db.CountEscalationsSince(ctx, time.Now().Add(-time.Hour))
		if err != nil {
			e.log.Error("bot: gagal menghitung eskalasi satu jam terakhir", "err", err)
		} else if n >= cfg.maxPerHour {
			e.log.Warn("bot: batas eskalasi per jam tercapai, eskalasi dilewati",
				"max", cfg.maxPerHour, "chat", chat.Name)
			return
		}
	}

	summary := e.supervisorSummary(ctx, chat, msg)
	minutes := e.supervisorTakeoverMinutes(ctx)
	resumes := time.Now().Add(time.Duration(minutes) * time.Minute)

	row := &store.Escalation{
		ChatID: chat.ID, DeviceID: dev.ID, ChatJID: chat.JID, ChatName: chat.Name,
		Reason: reason, Detail: detail, Summary: summary,
		Recipients: strings.Join(recipients, ","),
	}
	// Written before the send on purpose: this row is what arms the dedupe
	// window, so a failing gateway must not mean an escalation on every single
	// following message.
	if err := e.db.CreateEscalation(ctx, row); err != nil {
		e.log.Error("bot: gagal menyimpan eskalasi", "chat", chat.Name, "err", err)
	}
	// And the message is built after it, so it can carry the number the
	// supervisor will quote back when they answer the bot.
	text := plainWhatsApp(e.supervisorMessage(ctx, cfg, dev, chat, msg, reason, summary, resumes, row.ID))
	e.db.Log(ctx, "bot", "escalation", fmt.Sprintf("Chat %s diteruskan ke supervisor (%s)", chat.Name, reason))

	// Terlihat di ruang kantor: supervisor sedang menangani eskalasi ini.
	arahan := strings.TrimSpace(summary)
	if arahan == "" {
		arahan = strings.TrimSpace(detail)
	}
	e.noteSupervisor("mengarahkan: "+chat.Name, arahan)

	// Sent through the chat's own device: the customer's message just arrived
	// on it, so it is the one device we know is connected.
	delivered, lastErr := 0, ""
	for _, to := range recipients {
		sendCtx, cancel := context.WithTimeout(ctx, supervisorSendTimeout)
		_, err := e.sender.SendText(sendCtx, dev.ID, to, text, store.SourceSystem)
		cancel()
		if err != nil {
			lastErr = err.Error()
			e.log.Error("bot: gagal mengirim pesan eskalasi ke supervisor",
				"to", to, "chat", chat.Name, "err", err)
			continue
		}
		delivered++
	}
	if row.ID != 0 {
		if err := e.db.MarkEscalationDelivered(ctx, row.ID, delivered > 0, lastErr); err != nil {
			e.log.Warn("bot: gagal mencatat status pengiriman eskalasi", "id", row.ID, "err", err)
		}
	}
	if delivered == 0 {
		// No retry queue. The dashboard gets told, and the chat is still taken
		// over — a conversation the bot has given up on must not be left to
		// the bot because a phone was unreachable.
		e.broadcast(realtime.EventNotice, map[string]any{
			"level":   "error",
			"message": "Gagal mengirim eskalasi ke supervisor untuk chat " + chat.Name + ": " + lastErr,
		})
	}

	// Reuses the operator takeover, so the escalated chat gets the guard in
	// HandleIncoming, the inbox badge, the Release button and the scheduler's
	// auto-release for free.
	if err := e.takeoverFor(ctx, chat, "supervisor", minutes); err != nil {
		e.log.Error("bot: gagal menghentikan AI setelah eskalasi", "chat", chat.Name, "err", err)
	}
	e.log.Info("bot: percakapan diteruskan ke supervisor",
		"chat", chat.Name, "reason", reason, "recipients", len(recipients),
		"delivered", delivered, "minutes", minutes)
}

// supervisorTakeoverMinutes is the fix for the trap in Takeover.
//
// bot.takeover_minutes may legitimately be 0, meaning "stay manual until a
// human releases it". Engine.Takeover stores takeover_until = NULL for that,
// and store.ExpireTakeovers only selects rows WHERE takeover_until IS NOT
// NULL — so an operator's 0 is fine (they are looking at the dashboard) while
// an automatic hand-over with 0 would mute the chat forever with nobody
// watching. The floor is applied here, in the supervisor path only, so
// Takeover keeps behaving exactly as it always has.
func (e *Engine) supervisorTakeoverMinutes(ctx context.Context) int {
	mins := e.takeoverMinutes(ctx)
	if mins < supervisorMinTakeover {
		return supervisorMinTakeover
	}
	return mins
}

// ---------------------------------------------------------------------------
// The message
// ---------------------------------------------------------------------------

// supervisorSummaryPrompt is deliberately not Summarize's prompt. That one
// produces a six-section report with bold headings, built for a dashboard
// panel; this one has to fit in a WhatsApp bubble a supervisor reads at a
// traffic light.
const supervisorSummaryPrompt = `Kamu menulis catatan serah terima untuk rekan kerja yang akan mengambil alih percakapan WhatsApp ini.
Tulis MAKSIMAL 3 kalimat dalam bahasa Indonesia, teks biasa, tanpa markdown, tanpa bullet, tanpa judul.
Isinya: apa yang diminta pelanggan, apa yang sudah dicoba oleh asisten, dan apa yang belum selesai.
Jangan menyebut nama alat atau sistem, jangan menulis JSON, jangan menyalin nominal tagihan, alamat, ID pelanggan, kode verifikasi, atau link pembayaran. Jangan mengarang apa pun yang tidak ada di percakapan.`

// reURL strips anything that looks like a link out of the generated summary. A
// payment link is the one piece of billing data a model is most likely to
// repeat, and a WhatsApp message outlives the login session that should have
// been needed to see it.
var reURL = regexp.MustCompile(`(?i)\bhttps?://\S+`)

// supervisorSummary writes the two or three sentences the supervisor reads.
//
// Summarising must never be able to cancel an escalation: every failure path
// here ends in the transcript fallback, not in an error. fallbackSummary is
// not used either — it is a statistics block ("Jumlah pesan: 14"), which tells
// a supervisor nothing about what went wrong.
func (e *Engine) supervisorSummary(ctx context.Context, chat *store.Chat, msg *store.Message) string {
	transcript := e.supervisorTranscript(ctx, chat, msg)
	if strings.TrimSpace(transcript) == "" {
		return ""
	}
	if e.ai == nil || !e.ai.Ready() {
		return transcriptFallback(transcript)
	}
	sumCtx, cancel := context.WithTimeout(ctx, supervisorSummaryTimeout)
	defer cancel()
	out, err := e.ai.Complete(sumCtx, supervisorSummaryPrompt,
		"Percakapan dengan \""+chat.Name+"\":\n\n"+transcript)
	if err != nil {
		// Logged, not broadcast: a failed summary is not an operator problem,
		// and the escalation itself goes out regardless.
		e.log.Warn("bot: gagal merangkum percakapan untuk supervisor", "chat", chat.Name, "err", err)
		return transcriptFallback(transcript)
	}
	s := plainLine(reURL.ReplaceAllString(out, ""))
	if s == "" {
		return transcriptFallback(transcript)
	}
	// A leaked tool name means the model was writing about machinery, not
	// about the customer; the whole sentence goes rather than being patched.
	lower := strings.ToLower(s)
	for _, name := range leakyToolNames {
		if strings.Contains(lower, name) {
			e.log.Warn("bot: ringkasan supervisor menyebut nama alat, memakai cuplikan percakapan", "chat", chat.Name)
			return transcriptFallback(transcript)
		}
	}
	return clampRunes(s, supervisorSummaryLimit)
}

// supervisorTranscript renders the tail of the conversation for the summariser.
func (e *Engine) supervisorTranscript(ctx context.Context, chat *store.Chat, msg *store.Message) string {
	if e.db == nil {
		return ""
	}
	rows, err := e.db.RecentContext(ctx, chat.ID, supervisorHistory)
	if err != nil {
		e.log.Warn("bot: gagal membaca riwayat untuk ringkasan supervisor", "err", err)
	}
	// The message being handled may not be stored yet; the summary is about it
	// above all, so make sure it is in the transcript exactly once.
	if msg != nil && strings.TrimSpace(msg.Body) != "" {
		found := false
		for _, m := range rows {
			if msg.WAMessageID != "" && m.WAMessageID == msg.WAMessageID {
				found = true
				break
			}
		}
		if !found {
			rows = append(rows, msg)
		}
	}
	loc := e.db.Location()
	if loc == nil {
		loc = time.Local
	}
	return buildTranscript(rows, loc)
}

// transcriptFallback is what goes out when the AI is unavailable or its answer
// could not be used: the last few lines of the conversation, truncated. It is
// cruder than a summary and still enough for a supervisor to see what is going
// on, which is the whole requirement.
func transcriptFallback(transcript string) string {
	lines := strings.Split(strings.TrimSpace(transcript), "\n")
	if len(lines) > 3 {
		lines = lines[len(lines)-3:]
	}
	var kept []string
	for _, l := range lines {
		if l = plainLine(l); l != "" {
			kept = append(kept, clampRunes(l, 110))
		}
	}
	return clampRunes("Cuplikan terakhir: "+strings.Join(kept, " / "), supervisorSummaryLimit)
}

// supervisorMessage builds the WhatsApp text.
//
// What is in it: who the customer is, how to call them back, where the
// conversation is, why the bot gave up, when the AI starts again, and a link
// to the room. What is deliberately NOT in it: the customer's address, their
// package, their customer id, bill amounts, payment links, verification codes,
// raw JSON and tool names. The supervisor has the dashboard link for all of
// that, behind a login; a WhatsApp message gets forwarded and outlives any
// session. The phone number and the last message are the two exceptions, and
// they are there on purpose — a supervisor on the road has to be able to call
// back and know what was just said.
//
// No markdown: the result is passed through plainWhatsApp by the caller, which
// strips *, #, > and ---, so none of those are written here.
func (e *Engine) supervisorMessage(ctx context.Context, cfg supervisorConfig, dev *store.Device,
	chat *store.Chat, msg *store.Message, reason, summary string, resumes time.Time, id int64) string {

	loc := time.Local
	if e.db != nil && e.db.Location() != nil {
		loc = e.db.Location()
	}
	phone := e.phoneOf(ctx, waChat{deviceID: dev.ID, jid: chat.JID})

	// Nama dan ID pelanggan diambil dari tautan billing, aturan yang sama
	// persis dengan daftar Tindak Lanjut: begitu billing mengenali nomornya,
	// nama akun dan ID-nya menang atas nama WhatsApp. Tanpa ini supervisor
	// membaca nama panggilan yang dipasang sendiri oleh pengirim, lalu
	// mencarinya di billing dan tidak menemukan apa-apa.
	namaBilling, idPelanggan := e.pelangganTerdaftar(ctx, phone)
	name := namaBilling
	if name == "" {
		name = strings.TrimSpace(msg.SenderName)
	}
	if name == "" {
		name = strings.TrimSpace(chat.Name)
	}
	if name == "" {
		name = "Tanpa nama"
	}
	if phone == "" {
		phone = "nomor tidak diketahui"
	}
	words := reasonWords[reason]
	if words == "" {
		words = reason
	}

	// Satu blok identitas, satu blok keterangan, dipisah baris kosong. Dulu
	// semuanya satu tumpukan label dan nama chat diulang padahal hampir
	// selalu sama dengan nama pelanggannya.
	head := "Bot butuh bantuan Anda.\n"
	if id > 0 {
		// "no." and not "#": a test forbids every markdown character in this
		// message, and weakening that guard to get a nicer label would be a
		// bad trade -- the number is just as quotable either way.
		head += "Masalah no. " + strconv.FormatInt(id, 10) + "\n"
	}
	head += "\nPelanggan: " + name + "\n"
	if idPelanggan != "" {
		head += "ID pelanggan: " + idPelanggan + "\n"
	}
	head += "Nomor: " + phone + "\n"
	// Nama chat hanya disebut kalau memang berbeda dari nama pelanggannya;
	// mengulang nama yang sama dua kali hanya memanjangkan pesan.
	if ch := displayName(chat.Name); ch != "" && !strings.EqualFold(ch, name) {
		head += "Chat: " + ch + "\n"
	}
	head += "Perangkat: " + displayName(dev.Name) + "\n" +
		"Alasan: " + words + "\n" +
		"Waktu: " + time.Now().In(loc).Format("02 Jan 2006 15:04") + "\n"

	tail := "\nBot berhenti membalas chat ini sampai " + resumes.In(loc).Format("15:04") +
		", atau sampai Anda melepasnya dari dashboard."
	// The way back. Without this line the supervisor has no way of knowing the
	// bot will now read their answer, and the feature stays unused.
	tail += "\nBalas pesan ini untuk memberi arahan — mis. \"sudah bisa dicoba lagi\" — dan saya teruskan ke pelanggan, " +
		"atau tulis \"sudah selesai\" untuk menutup masalah ini."
	// Kalimat ini hanya muncul kalau alatnya memang hidup. Menawarkan
	// pembuatan tiket di pesan lalu menolaknya saat supervisor memintanya
	// lebih buruk daripada tidak menawarkan apa pun: supervisor sudah
	// berhenti membuka dashboard karena percaya kalimat ini.
	if e.ticketToolOn(ctx) {
		tail += "\nBisa juga minta tiket gangguan langsung dibuat di billing, mis. \"buatkan tiket, jadwalkan kunjungan besok pagi\"."
	}
	// Omitted entirely when app.base_url is empty: a "http://localhost:3010/…"
	// link on somebody's phone is worse than no link at all.
	if cfg.baseURL != "" {
		tail += "\nBuka chat: " + cfg.baseURL + "/inbox?chat=" + strconv.FormatInt(chat.ID, 10)
	}

	// The two variable-length parts share whatever the fixed parts leave of
	// the budget, rather than the whole message being cut at the end — a
	// truncated final line would take the dashboard link with it, which is
	// the one thing in here that leads to everything else. The quoted message
	// is served first because it is what the supervisor answers.
	// Hasil pengecekan diambil lebih dulu dan dianggarkan bersama yang lain.
	// Ia diberi tempat SEBELUM ringkasan dan kutipan, karena angka koneksi
	// adalah hal yang paling menentukan apa yang akan dilakukan supervisor.
	cek := barisPengecekan(e.cekKoneksiSupervisor(ctx, dev, chat))
	budget := supervisorMessageLimit - len([]rune(head)) - len([]rune(tail)) - len([]rune(cek)) - 2
	if budget < 0 {
		// Pesan tanpa ruang sisa: yang dikorbankan kutipan dan ringkasan,
		// bukan hasil pengecekannya.
		budget = 0
	}
	quote := ""
	if last := plainLine(msg.Body); last != "" && budget > 40 {
		room := budget - 30 // the label and the quotes
		if room > supervisorQuoteLimit {
			room = supervisorQuoteLimit
		}
		quote = "\nPesan terakhir: \"" + clampRunes(last, room) + "\"\n"
		budget -= len([]rune(quote))
	}
	note := ""
	if summary != "" && budget > 40 {
		room := budget - 12 // the label
		if room > supervisorSummaryLimit {
			room = supervisorSummaryLimit
		}
		note = "\nRingkasan: " + clampRunes(summary, room) + "\n"
	}
	// Written in reading order; only the budget was allocated quote-first.
	return head + cek + note + quote + tail
}

// reInlineMarkdown is what is left of markdown once a paragraph has been
// folded onto one line. plainWhatsApp anchors its heading, quote and rule
// rules to the start of a line, which is correct for a reply but useless here:
// the summary and the quoted message are squeezed into single lines of a
// bigger message, so a "###" that was at the start of its own line ends up in
// the middle of ours.
var (
	// Kept narrow on purpose: plainWhatsApp has already resolved the paired
	// forms, and an underscore or a tilde is more often part of what the
	// customer actually wrote than a leftover of formatting.
	reInlineMarkdown = regexp.MustCompile("[*#`>]+")
	reInlineDashes   = regexp.MustCompile(`-{2,}`)
)

// plainLine folds arbitrary text onto one line with no markdown left in it.
// Used for the two parts of the supervisor message that come from outside:
// the generated summary and the customer's own last message.
func plainLine(s string) string {
	s = plainWhatsApp(s)
	s = reInlineMarkdown.ReplaceAllString(s, "")
	s = reInlineDashes.ReplaceAllString(s, " ")
	return strings.Join(strings.Fields(s), " ")
}

func displayName(s string) string {
	if s = strings.TrimSpace(s); s != "" {
		return s
	}
	return "-"
}

// clampRunes truncates on rune boundaries, so a cut never lands inside a
// multi-byte character and produces a replacement glyph on the supervisor's
// screen.
func clampRunes(s string, max int) string {
	r := []rune(s)
	if max <= 1 || len(r) <= max {
		return s
	}
	return strings.TrimRight(string(r[:max-1]), " \n\t") + "…"
}

// ---------------------------------------------------------------------------
// What the HTTP layer needs
// ---------------------------------------------------------------------------

// RecentEscalations lists the newest hand-overs for the dashboard.
func (e *Engine) RecentEscalations(ctx context.Context, limit int) ([]*store.Escalation, error) {
	if e.db == nil {
		return nil, nil
	}
	return e.db.ListEscalations(ctx, limit)
}

// SendSupervisorTest sends one test message to every configured supervisor and
// reports who it reached. It is the settings page's "try it" button.
//
// It is intentionally not the escalation path: it writes no row, consumes no
// window, counts against no ceiling and takes no chat over, so an owner can
// press it as often as they like without arming anything. deviceID may be
// empty, in which case the first connected device is used.
func (e *Engine) SendSupervisorTest(ctx context.Context, deviceID string) ([]string, error) {
	if e.db == nil || e.sender == nil {
		return nil, fmt.Errorf("supervisor: gateway belum siap")
	}
	// The device comes first: its own list is what a test must prove, so
	// resolving it before reading the configuration is the whole point of the
	// deviceID argument. A device with its own numbers is testable even when
	// the global field is empty.
	dev, err := e.connectedDevice(ctx, deviceID)
	if err != nil {
		return nil, err
	}
	cfg := e.supervisorConfigFor(ctx, dev)
	if len(cfg.numbers) == 0 {
		return nil, fmt.Errorf("supervisor: belum ada nomor supervisor yang diisi")
	}
	// Only the device itself is filtered here: there is no customer in a test,
	// and an owner who put their own number in should still see the message.
	own := billing.NormalizePhone(dev.JID)
	// Saying which list was used matters: an owner testing a per-device number
	// needs to know the test proved that device's list and not the global one.
	scope := "Daftar nomor: pengaturan umum."
	if len(splitNumbers(dev.SupervisorNumbers)) > 0 {
		scope = "Daftar nomor: khusus perangkat ini."
	}
	text := plainWhatsApp("Tes pesan supervisor dari asisten WhatsApp.\n" +
		"Kalau Anda menerima ini, nomor Anda sudah benar dan akan dikabari saat bot butuh bantuan.\n" +
		"Dikirim lewat perangkat " + displayName(dev.Name) + " pada " + time.Now().Format("02 Jan 2006 15:04") + ".\n" +
		scope)

	var sent []string
	var lastErr error
	for _, to := range cfg.numbers {
		if own != "" && to == own {
			continue
		}
		sendCtx, cancel := context.WithTimeout(ctx, supervisorSendTimeout)
		_, err := e.sender.SendText(sendCtx, dev.ID, to, text, store.SourceSystem)
		cancel()
		if err != nil {
			lastErr = err
			e.log.Warn("bot: tes pesan supervisor gagal", "to", to, "err", err)
			continue
		}
		sent = append(sent, to)
	}
	if len(sent) == 0 {
		if lastErr != nil {
			return nil, lastErr
		}
		return nil, fmt.Errorf("supervisor: tidak ada nomor yang bisa dikirimi (nomor perangkat sendiri dilewati)")
	}
	return sent, nil
}

// connectedDevice picks the device a test message goes out through.
func (e *Engine) connectedDevice(ctx context.Context, deviceID string) (*store.Device, error) {
	if id := strings.TrimSpace(deviceID); id != "" {
		dev, err := e.db.DeviceByID(ctx, id)
		if err != nil {
			return nil, err
		}
		if dev.Status != store.DeviceConnected {
			return nil, fmt.Errorf("supervisor: perangkat %s sedang tidak terhubung", displayName(dev.Name))
		}
		return dev, nil
	}
	devs, err := e.db.ListDevices(ctx)
	if err != nil {
		return nil, err
	}
	for _, d := range devs {
		if d.Status == store.DeviceConnected {
			return d, nil
		}
	}
	return nil, fmt.Errorf("supervisor: tidak ada perangkat WhatsApp yang terhubung")
}

// connectedDeviceAmong prefers a connected device from the given set and falls
// back to any connected device in the fleet. The preference is what makes a
// per-device digest arrive from the number the supervisor actually watches;
// the fallback is there because a report from another number still beats a
// report nobody sends.
func (e *Engine) connectedDeviceAmong(ctx context.Context, ids []string) (*store.Device, error) {
	if len(ids) == 0 {
		return e.connectedDevice(ctx, "")
	}
	devs, err := e.db.ListDevices(ctx)
	if err != nil {
		return nil, err
	}
	want := make(map[string]bool, len(ids))
	for _, id := range ids {
		want[id] = true
	}
	var any *store.Device
	for _, d := range devs {
		if d.Status != store.DeviceConnected {
			continue
		}
		if want[d.ID] {
			return d, nil
		}
		if any == nil {
			any = d
		}
	}
	if any != nil {
		return any, nil
	}
	return nil, fmt.Errorf("supervisor: tidak ada perangkat WhatsApp yang terhubung")
}

// pelangganTerdaftar mengembalikan nama akun dan ID pelanggan dari tautan
// billing untuk satu nomor, atau dua string kosong.
//
// Aturannya sengaja sama persis dengan yang dipakai daftar Tindak Lanjut:
// tautan yang masa verifikasinya sudah lewat tidak lagi menjamin namanya,
// jadi ia diperlakukan seperti tidak ada. Kalau kedua tempat memakai aturan
// berbeda, satu pelanggan bisa muncul dengan dua nama di dua halaman dan
// tidak ada yang tahu mana yang benar.
func (e *Engine) pelangganTerdaftar(ctx context.Context, phone string) (nama, id string) {
	if e.db == nil || strings.TrimSpace(phone) == "" {
		return "", ""
	}
	l, err := e.db.CustomerLinkByPhone(ctx, phone)
	if err != nil || l == nil {
		return "", ""
	}
	if l.ExpiresAt != nil && !l.ExpiresAt.After(time.Now()) {
		return "", ""
	}
	return strings.TrimSpace(l.Name), strings.TrimSpace(l.CustomerID)
}

// cekKoneksiSupervisor mengumpulkan hasil pengecekan koneksi untuk dilampirkan
// ke pesan eskalasi.
//
// Dua sumber, berurutan. Pertama jejak alat giliran ini: kalau bot memang
// sudah mengecek koneksi saat menjawab, hasilnya sudah ada dan tidak perlu
// bertanya dua kali ke billing. Kalau belum, baru satu panggilan dilakukan di
// sini. Eskalasi jarang terjadi, jadi satu panggilan tambahan murah; dan
// supervisor yang dipanggil tengah malam tidak boleh menerima pesan tanpa
// angka hanya karena kebetulan bot menjawab tanpa memanggil alat.
func (e *Engine) cekKoneksiSupervisor(ctx context.Context, dev *store.Device, chat *store.Chat) *connStatusResult {
	for _, tr := range supervisorTurnFrom(ctx).traces() {
		if tr.Name != connToolName {
			continue
		}
		var cs connStatusResult
		if json.Unmarshal([]byte(tr.Result), &cs) == nil && (cs.Radius.BisaDicek || cs.Onu.BisaDicek) {
			return &cs
		}
	}
	bc := e.activeBilling(ctx)
	if bc == nil || !bc.Ready() {
		return nil
	}
	phone := e.phoneOf(ctx, waChat{deviceID: dev.ID, jid: chat.JID})
	if phone == "" {
		return nil
	}
	raw, err := bc.Execute(ctx, phone, connToolName, json.RawMessage(`{}`))
	if err != nil {
		e.log.Warn("bot: gagal mengecek koneksi untuk eskalasi", "chat", chat.Name, "err", err)
		return nil
	}
	var cs connStatusResult
	if json.Unmarshal(raw, &cs) != nil {
		return nil
	}
	if !cs.Radius.BisaDicek && !cs.Onu.BisaDicek {
		return nil
	}
	return &cs
}

// barisPengecekan menyusun blok hasil pengecekan untuk pesan supervisor.
//
// Yang tidak terbaca ditulis apa adanya sebagai "tidak terbaca", bukan
// dihilangkan: supervisor yang melihat baris redaman kosong akan mengira
// redamannya nol, sedangkan "tidak terbaca" mengatakan yang sebenarnya, yaitu
// bahwa OLT-nya tidak menjawab.
func barisPengecekan(cs *connStatusResult) string {
	if cs == nil {
		return ""
	}
	var b strings.Builder
	b.WriteString("\nHasil pengecekan:\n")

	if !cs.Radius.BisaDicek {
		b.WriteString("- Sesi PPPoE: tidak terbaca\n")
	} else if strings.EqualFold(strings.TrimSpace(cs.Radius.Status), "online") {
		baris := "- Sesi PPPoE: online"
		if t := strings.TrimSpace(cs.Radius.Sejak); t != "" {
			baris += " sejak " + t
		}
		if ip := strings.TrimSpace(cs.Radius.IP); ip != "" {
			baris += ", IP " + ip
		}
		b.WriteString(baris + "\n")
	} else {
		baris := "- Sesi PPPoE: putus"
		if t := strings.TrimSpace(cs.Radius.TerakhirTerlihat); t != "" {
			baris += " sejak " + t
		}
		if sebab := strings.TrimSpace(cs.Radius.PenyebabPutus); sebab != "" {
			baris += ", penyebab " + sebab
		}
		b.WriteString(baris + "\n")
	}

	switch {
	case !cs.Onu.BisaDicek:
		b.WriteString("- Redaman ONU: tidak terbaca\n")
	case strings.TrimSpace(cs.Onu.RedamanText) != "":
		baris := "- Redaman ONU: " + strings.TrimSpace(cs.Onu.RedamanText)
		if st := strings.TrimSpace(cs.Onu.Status); st != "" && !strings.EqualFold(st, "online") {
			baris += " (ONU " + st + ")"
		}
		b.WriteString(baris + "\n")
	default:
		st := strings.TrimSpace(cs.Onu.Status)
		if st == "" {
			st = "tidak diketahui"
		}
		b.WriteString("- ONU: " + st + ", redaman tidak terbaca\n")
	}
	return b.String()
}
