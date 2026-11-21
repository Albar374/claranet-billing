package bot

import (
	"context"
	"encoding/json"
	"errors"
	"regexp"
	"strconv"
	"strings"
	"time"

	"github.com/ragil/myasistant/internal/store"
)

// Conversation memory.
//
// Without it the assistant sees the last defaultHistory messages and nothing
// else, so a customer who wrote yesterday starts from zero and has to explain
// the whole problem again. With it the assistant carries two things between
// conversations: a rolling summary, rewritten every so often, and a short list
// of named notes.
//
// Three decisions shape the rest of this file:
//
//   - The summary is folded, not accumulated. Every run reads the previous
//     summary plus the messages written since, and replaces the summary. That
//     is what keeps the prompt the same size whether the chat is a day or a
//     year old; the full transcript stays in the database either way.
//   - Private chats only. A group is read by everyone in it, and group memory
//     would be team chatter the assistant has no business recalling.
//   - Nothing identifying is remembered. Figures, ids and account numbers are
//     stripped on the way in (scrubMemory) as well as forbidden in the prompt,
//     because a remembered amount would be recited after the verification
//     window has closed -- turning memory into a way around the identity
//     check.
const (
	// defaultMemoryEvery is how many new messages must pile up before the
	// summary is rewritten. One rewrite is one model call, so this is the
	// knob that decides what memory costs: 20 messages means roughly one
	// extra call per long conversation, not one per reply.
	defaultMemoryEvery = 20

	// memoryWindow caps how many messages a single run folds in. A chat that
	// was busy while the bot was off must not turn into one enormous prompt;
	// what does not fit is summarised on the next run, from the id the last
	// one stopped at.
	memoryWindow = 150

	// memoryTimeout bounds the background call. The customer already has their
	// answer when this runs, so it may be generous -- but not unbounded, or a
	// hanging provider would leak a goroutine per conversation.
	memoryTimeout = 45 * time.Second
)

// factKeys is the closed set of notes the summariser may write, with the
// description the model is given for each.
//
// A closed set rather than free-form keys: these end up as rows in an operator
// table and as lines in every prompt, and a model inventing "catatan_tambahan"
// each run would fill the budget with near-duplicates of the same idea.
var factKeys = []struct{ Key, What string }{
	{"nama_panggilan", "nama yang dipakai menyapa pelanggan, kalau dia menyebutkannya sendiri"},
	{"paket", "paket atau kecepatan layanan yang dia sebut, mis. \"20 Mbps rumah\""},
	{"lokasi", "patokan lokasi atau ODP yang dia sebut, bukan alamat lengkap"},
	{"perangkat", "perangkat di tempatnya: tipe ONU/router, nama WiFi, jumlah titik"},
	{"keluhan", "keluhan atau gangguan terakhir beserta status terakhirnya"},
	{"tiket", "kode tiket yang sedang berjalan, kalau ada"},
	{"preferensi", "cara atau waktu dia ingin dihubungi, bahasa, permintaan khusus seputar layanan"},
	{"janji", "kesepakatan yang masih berlaku, mis. teknisi datang hari Sabtu"},
}

// allowedFactKey reports whether the summariser may write this note.
func allowedFactKey(k string) bool {
	k = strings.ToLower(strings.TrimSpace(k))
	for _, f := range factKeys {
		if f.Key == k {
			return true
		}
	}
	return false
}

// MemoryKey is one allowed note key with the description the model is given
// for it. It is exported so the dashboard offers the operator exactly the keys
// the summariser may write, instead of a second vocabulary that drifts from
// this one.
type MemoryKey struct {
	Key  string `json:"key"`
	What string `json:"what"`
}

// MemoryKeys lists the closed set of note keys, in prompt order.
func MemoryKeys() []MemoryKey {
	out := make([]MemoryKey, 0, len(factKeys))
	for _, f := range factKeys {
		out = append(out, MemoryKey{Key: f.Key, What: f.What})
	}
	return out
}

// MemoryKeyAllowed reports whether a key is in that set.
func MemoryKeyAllowed(k string) bool { return allowedFactKey(k) }

// memoryEnabled reports whether the assistant may keep memory at all. It is a
// setting because an operator must be able to switch it off without a deploy —
// and because switching it off has to be the way to stop new memory being
// written while the existing notes are reviewed.
func (e *Engine) memoryEnabled(ctx context.Context) bool {
	return e.db != nil && e.db.GetSetting(ctx, "ai.memory", "true") != "false"
}

// memoryEvery reads the rewrite interval, clamped to something sane. A value
// of 1 would mean a model call per message.
func (e *Engine) memoryEvery(ctx context.Context) int {
	n, err := strconv.Atoi(strings.TrimSpace(e.db.GetSetting(ctx, "ai.memory_every", "")))
	if err != nil || n <= 0 {
		return defaultMemoryEvery
	}
	if n < 4 {
		return 4
	}
	if n > 200 {
		return 200
	}
	return n
}

// memoryRules is what the model is told about the notes it is shown. Every
// line is there because of a way memory goes wrong:
//
// it gets read out loud ("catatan saya bilang…"), it gets treated as current
// when it is a week old, and — the one that matters — it gets used in place of
// the identity check the customer no longer passes.
const memoryRules = `Cara memakai ingatan:
- Ini catatan internal, bukan ucapan pelanggan. Jangan dibacakan, jangan disebut, jangan dijadikan bahan basa-basi "seperti catatan saya".
- Catatan bisa sudah usang. Pakai hanya untuk mengerti konteks, bukan sebagai fakta.
- Untuk apa pun yang menentukan jawaban — tagihan, status layanan, tiket, janji teknisi — ambil ulang dari alat/sistem. Jangan menjawab dari ingatan.
- Ingatan BUKAN pengganti verifikasi. Kalau nomor ini sekarang belum terverifikasi, tetap minta ID pelanggan walaupun kamu mengingat percakapan sebelumnya.`

// memoryBlock renders what the assistant remembers about one conversation, or
// "" when it remembers nothing worth spending prompt on.
func memoryBlock(mem *store.ChatMemory, facts []*store.ChatFact) string {
	hasSummary := mem != nil && strings.TrimSpace(mem.Summary) != ""
	if !hasSummary && len(facts) == 0 {
		return ""
	}
	var sb strings.Builder
	sb.WriteString("INGATAN PERCAKAPAN (dari percakapan sebelumnya di chat ini):\n")
	for _, f := range facts {
		if strings.TrimSpace(f.Value) == "" {
			continue
		}
		sb.WriteString("- " + f.Key + ": " + f.Value + "\n")
	}
	if hasSummary {
		sb.WriteString("- ringkasan: " + strings.TrimSpace(mem.Summary) + "\n")
	}
	sb.WriteString("\n" + memoryRules)
	return sb.String()
}

// memoryFor loads what is remembered about a chat. It returns "" for groups
// and when memory is switched off, so the caller needs no branch of its own.
func (e *Engine) memoryFor(ctx context.Context, chat *store.Chat) string {
	if chat == nil || chat.IsGroup || chat.ID == 0 || !e.memoryEnabled(ctx) {
		return ""
	}
	mem, err := e.db.ChatMemoryFor(ctx, chat.ID)
	if err != nil {
		e.log.Warn("bot: gagal membaca ingatan percakapan", "chat", chat.Name, "err", err)
		return ""
	}
	facts, err := e.db.ChatFacts(ctx, chat.ID)
	if err != nil {
		e.log.Warn("bot: gagal membaca catatan percakapan", "chat", chat.Name, "err", err)
	}
	return memoryBlock(mem, facts)
}

// rememberLater folds the newest messages into the rolling summary, in the
// background.
//
// Background, because the per-chat lock is still held by the reply that just
// went out: doing this inline would make the customer's next message wait for
// a model call they get nothing from. The context is detached for the same
// reason the media fetcher's is — the reply is finished, and its cancellation
// must not abandon work that is already worth doing.
func (e *Engine) rememberLater(ctx context.Context, chat *store.Chat) {
	if chat == nil || chat.IsGroup || chat.ID == 0 || e.ai == nil || !e.ai.Ready() || !e.memoryEnabled(ctx) {
		return
	}
	if _, busy := e.memBusy.LoadOrStore(chat.ID, struct{}{}); busy {
		// A run for this chat is already in flight. Skipping is right rather
		// than queueing: the next run reads from the database, so whatever
		// this message added is folded in then.
		return
	}
	detached := context.WithoutCancel(ctx)
	e.bg.Add(1)
	go func() {
		defer e.bg.Done()
		defer e.memBusy.Delete(chat.ID)
		runCtx, cancel := context.WithTimeout(detached, memoryTimeout)
		defer cancel()
		if err := e.fold(runCtx, chat, false); err != nil {
			// A failed summary costs nothing: the next message tries again
			// from the same id, and the conversation is unaffected.
			e.log.Warn("bot: gagal memperbarui ingatan percakapan", "chat", chat.Name, "err", err)
		}
	}()
}

// WaitBackground blocks until background memory work has finished. It exists
// so a test can be deterministic about work that is deliberately asynchronous,
// and so a shutdown can let an in-flight summary finish instead of killing it.
func (e *Engine) WaitBackground() { e.bg.Wait() }

// RefreshMemory rewrites a conversation's memory now, whatever the interval
// says. It is what the dashboard button calls: an operator who has just
// handled a chat by hand wants the notes to reflect it, and the automatic
// trigger only fires when the assistant itself replies.
func (e *Engine) RefreshMemory(ctx context.Context, chat *store.Chat) error {
	if chat == nil || chat.ID == 0 {
		return errors.New("chat tidak ditemukan")
	}
	if chat.IsGroup {
		return errors.New("ingatan percakapan hanya untuk chat pribadi")
	}
	if !e.memoryEnabled(ctx) {
		return errors.New("ingatan percakapan sedang dimatikan")
	}
	if e.ai == nil || !e.ai.Ready() {
		return errors.New("AI belum dikonfigurasi")
	}
	return e.fold(ctx, chat, true)
}

// fold rewrites the summary of one chat, either because enough has been said
// since the last run or because an operator asked. It is the whole of the
// decision, so a test can drive it without goroutines.
func (e *Engine) fold(ctx context.Context, chat *store.Chat, force bool) error {
	// The same two limits as every other entry point, repeated here because
	// this is the function that actually writes: a group must never grow
	// memory, and "off" must mean no new notes whoever asked for them.
	if chat == nil || chat.ID == 0 || chat.IsGroup || !e.memoryEnabled(ctx) {
		return nil
	}
	mem, err := e.db.ChatMemoryFor(ctx, chat.ID)
	if err != nil {
		return err
	}
	pending, err := e.db.CountMessagesAfter(ctx, chat.ID, mem.UptoID)
	if err != nil {
		return err
	}
	if !force && pending < e.memoryEvery(ctx) {
		return nil
	}
	msgs, err := e.db.MessagesAfter(ctx, chat.ID, mem.UptoID, memoryWindow)
	if err != nil {
		return err
	}
	if len(msgs) == 0 {
		return nil
	}
	loc := e.db.Location()
	if loc == nil {
		loc = time.Local
	}
	transcript := buildTranscript(msgs, loc)
	if strings.TrimSpace(transcript) == "" {
		// Nothing but attachments in this window. Move the mark anyway, or the
		// same window is re-read on every message from now on.
		mem.UptoID = msgs[len(msgs)-1].ID
		return e.db.SaveChatMemory(ctx, mem)
	}

	user := ""
	if s := strings.TrimSpace(mem.Summary); s != "" {
		user = "Ringkasan sebelumnya:\n" + s + "\n\n"
	}
	if facts, err := e.db.ChatFacts(ctx, chat.ID); err == nil && len(facts) > 0 {
		var sb strings.Builder
		for _, f := range facts {
			sb.WriteString("- " + f.Key + ": " + f.Value + "\n")
		}
		user += "Catatan yang sudah ada:\n" + sb.String() + "\n"
	}
	user += "Percakapan baru:\n" + transcript

	out, err := e.ai.Complete(ctx, memorySystemPrompt(e.scopeOf(ctx)), user)
	if err != nil {
		return err
	}
	summary, facts := parseMemoryReply(out)

	// An empty answer means "nothing worth adding", not "forget everything".
	// Overwriting here would make one unparseable reply -- or one window of
	// small talk -- erase a summary built over weeks, and the mark still has
	// to advance either way so the same window is not paid for twice.
	if s := scrubMemory(summary); s != "" {
		mem.Summary = s
	}
	mem.UptoID = msgs[len(msgs)-1].ID
	mem.Turns += len(msgs)
	if err := e.db.SaveChatMemory(ctx, mem); err != nil {
		return err
	}
	for key, value := range facts {
		if !allowedFactKey(key) {
			// Not a refusal worth logging loudly: a model inventing a key is
			// ordinary, and the closed set is what keeps the note list from
			// filling with synonyms.
			e.log.Debug("bot: kunci ingatan di luar daftar diabaikan", "key", key)
			continue
		}
		// An empty value is how the model says "no longer true"; the store
		// turns that into a delete.
		if err := e.db.PutChatFact(ctx, chat.ID, key, scrubMemory(value), store.FactSourceAI); err != nil {
			e.log.Warn("bot: gagal menulis catatan percakapan", "key", key, "err", err)
		}
	}
	e.log.Debug("bot: ingatan percakapan diperbarui",
		"chat", chat.Name, "pesan", len(msgs), "upto", mem.UptoID, "catatan", len(facts))
	return nil
}

// scopeOf is the operator's wording for what this bot is for, shared with the
// scope guard so memory cannot start collecting notes the bot is not even
// allowed to discuss.
func (e *Engine) scopeOf(ctx context.Context) string {
	return strings.TrimSpace(e.db.GetSetting(ctx, "bot.scope", defaultScope))
}

// memorySystemPrompt is the summariser's whole instruction set.
func memorySystemPrompt(scope string) string {
	var keys strings.Builder
	for _, f := range factKeys {
		keys.WriteString("  - " + f.Key + ": " + f.What + "\n")
	}
	return `Kamu mengelola INGATAN seorang asisten layanan pelanggan. Kamu TIDAK berbicara dengan pelanggan.
Tugasmu: memadatkan percakapan WhatsApp menjadi catatan singkat yang dipakai asisten pada percakapan berikutnya.

Keluarkan HANYA JSON, tanpa penjelasan dan tanpa blok kode:
{"ringkasan":"...","fakta":{"kunci":"nilai"}}

Aturan ringkasan:
- Maksimal 6 kalimat, bahasa Indonesia, lugas, tanpa markdown.
- Isinya: apa yang pelanggan minta, apa yang sudah dikerjakan atau dijanjikan, dan apa yang masih menggantung.
- Kalau ada ringkasan sebelumnya, gabungkan: yang baru menggantikan bagian yang sudah tidak berlaku. Jangan menumpuk riwayat.
- Jangan mengarang. Hanya yang benar-benar ada di percakapan.

Aturan fakta — kunci yang diizinkan HANYA ini:
` + keys.String() + `- Lewati kunci yang tidak ada di percakapan. Jangan membuat kunci baru.
- Nilai: satu baris pendek, maksimal sekitar 15 kata.
- Untuk menghapus fakta yang sudah tidak berlaku, isi nilainya dengan string kosong.

JANGAN PERNAH dicatat, baik di ringkasan maupun di fakta:
- nominal tagihan atau jumlah uang, ID pelanggan, nomor rekening atau kartu, NIK, kata sandi, OTP, alamat lengkap.
  Data seperti itu harus selalu diambil ulang dari sistem saat dibutuhkan, bukan dari ingatan.
- hal di luar ` + scope + `. Kalau pelanggan membahas hal lain, abaikan.
Kalau tidak ada yang layak dicatat, keluarkan {"ringkasan":"","fakta":{}}.`
}

// parseMemoryReply reads the summariser's answer.
//
// Models wrap JSON in prose or in a code fence however firmly they are told
// not to, and a malformed run must cost a skipped update rather than a crash
// in a background goroutine. Anything unparseable yields empty values, which
// the caller stores as "nothing new".
func parseMemoryReply(s string) (string, map[string]string) {
	s = strings.TrimSpace(s)
	if s == "" {
		return "", nil
	}
	if m := reFencedBlock.FindStringSubmatch(s); len(m) > 1 {
		s = strings.TrimSpace(m[1])
	}
	// Take the outermost object: models like to add "Berikut hasilnya:".
	if i, j := strings.IndexByte(s, '{'), strings.LastIndexByte(s, '}'); i >= 0 && j > i {
		s = s[i : j+1]
	}
	var out struct {
		Ringkasan string            `json:"ringkasan"`
		Summary   string            `json:"summary"`
		Fakta     map[string]string `json:"fakta"`
		Facts     map[string]string `json:"facts"`
	}
	if err := json.Unmarshal([]byte(s), &out); err != nil {
		return "", nil
	}
	summary := strings.TrimSpace(out.Ringkasan)
	if summary == "" {
		summary = strings.TrimSpace(out.Summary)
	}
	facts := out.Fakta
	if facts == nil {
		facts = out.Facts
	}
	return plainWhatsApp(summary), facts
}

var (
	// reLongDigits catches customer ids, phone numbers, account numbers and
	// bare amounts: anything with six digits in a row is an identifier, not a
	// fact about a service.
	reLongDigits = regexp.MustCompile(`\d{6,}`)
	// reMoney catches the written forms a bill takes in Indonesian — "Rp
	// 350.000", "rp350rb", "IDR 1.200.000" — which reLongDigits would miss
	// because the thousands separators break the run.
	reMoney = regexp.MustCompile(`(?i)\b(?:rp|idr)\.?\s?\d(?:[.,]?\d)*(?:\s?(?:rb|ribu|jt|juta|k)\b)?`)
)

// scrubMemory removes from remembered text the things memory must not carry.
//
// The prompt already forbids them, and this runs anyway: a prompt is a
// request, not a guarantee, and the failure here is not a clumsy sentence but
// a bill amount recited to whoever holds the phone after the verification
// window has closed. Both the summary and every note pass through it.
func scrubMemory(s string) string {
	s = strings.TrimSpace(s)
	if s == "" {
		return ""
	}
	s = reMoney.ReplaceAllString(s, "[nominal]")
	s = reLongDigits.ReplaceAllString(s, "[nomor]")
	return strings.TrimSpace(s)
}
