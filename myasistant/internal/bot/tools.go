package bot

import (
	"bytes"
	"context"
	"encoding/json"
	"fmt"
	"log/slog"
	"regexp"
	"sort"
	"strconv"
	"strings"
	"sync"
	"time"

	"github.com/ragil/myasistant/internal/ai"
	"github.com/ragil/myasistant/internal/billing"
	"github.com/ragil/myasistant/internal/store"
)

const (
	// maxToolRounds bounds the conversation the model may have with the billing
	// tools before it must speak. Each round costs a model call and a billing
	// call while a customer waits, and a model that has not solved it in four
	// rounds will not solve it in forty — it will loop.
	maxToolRounds = 4

	// toolCacheTTL keeps the tool catalogue out of the hot path. The catalogue
	// changes when billing is deployed, not between messages.
	toolCacheTTL = 5 * time.Minute

	// toolCacheFailTTL is the much shorter memory for a failed fetch, so a
	// billing outage does not mean one doomed HTTP call per incoming message,
	// yet recovery is noticed within half a minute.
	toolCacheFailTTL = 30 * time.Second

	// customerLookupTimeout bounds the one FindCustomer call made per reply.
	// It is deliberately tighter than the billing default: this call is a
	// convenience, and the bot must not sit on a WhatsApp reply waiting for it.
	customerLookupTimeout = 8 * time.Second

	// customerCacheTTL keeps a resolved identity in memory across the rapid
	// back-and-forth of a single conversation. It is short because the record
	// carries live fields (status, service status) that an operator may change
	// mid-chat, and the database binding — not this cache — is what makes the
	// verification durable.
	customerCacheTTL = 2 * time.Minute

	// customerCacheCap bounds the identity cache. It is a convenience, not a
	// store: when it grows past this it is simply emptied.
	customerCacheCap = 1024

	// expiryWarnWindow is how much of a verification window may be left before
	// the customer is warned it is about to end. Long enough to finish the
	// question they are asking, short enough that the warning is not repeated
	// through a whole conversation.
	expiryWarnWindow = 10 * time.Minute
)

// toolGuardPrompt is appended to the system prompt whenever tools are offered.
// The tool results are raw JSON; without this the model happily pastes them
// into WhatsApp.
const toolGuardPrompt = `Kamu punya akses ke data sistem billing lewat alat internal. Aturan wajib:
- JANGAN pernah menyebut nama alat, parameter, atau menampilkan JSON, kode, atau pesan error mentah kepada pelanggan.
- Sampaikan hasilnya sebagai kalimat biasa bahasa Indonesia yang ringkas dan sopan.
- Jawab hanya tentang pelanggan yang sedang chat; jangan membagikan data pelanggan lain.
- Jika data tidak bisa diambil, minta maaf singkat dan tawarkan untuk dibantu tim kami. Jangan mengarang data.`

// verifiedCustomerPrompt is the whole point of resolving the customer up
// front. A number billing already recognises has been verified by the strongest
// signal WhatsApp offers — the message came from that number — so asking the
// person to recite a customer ID proves nothing and only annoys them. The rules
// are spelled out one by one because a model that merely *knows* the identity
// will still open with "boleh saya minta ID pelanggannya?" out of habit.
const verifiedCustomerPrompt = `Nomor WhatsApp ini SUDAH COCOK dengan data pelanggan terdaftar di atas, jadi identitasnya sudah terverifikasi. Aturan wajib:
- JANGAN meminta ID pelanggan, nomor pelanggan, nomor kontrak, nama, alamat, atau verifikasi identitas apa pun. Semuanya sudah tertulis di atas.
- JANGAN mengatakan nomor ini belum terdaftar, dan jangan menyuruhnya mendaftar.
- Sapa dengan namanya, lalu langsung bantu permintaannya.
- Alat internal sudah otomatis memakai data pelanggan ini, jadi panggil saja tanpa menanyakan apa pun lebih dulu.
- Kalau dia menyebut ID pelanggan atau layanan lain yang TIDAK ada di daftar di atas, jangan menolak dan jangan menuduh. Orang sering punya beberapa langganan atas nomor yang berbeda — rumah dan toko, atau langganan atas nama keluarga. Panggil alat verifikasi_pelanggan dengan ID yang dia sebutkan; kalau cocok, layanan itu langsung ikut bisa dilayani di percakapan ini.`

// multiServicePrompt is added when one number owns more than one service. The
// model must ask which one instead of silently answering about the first.
const multiServicePrompt = `Nomor ini punya lebih dari satu layanan. Kalau pertanyaannya bisa menyangkut lebih dari satu (tagihan, status, pembayaran), tanyakan dulu layanan yang mana — sebut nama/paket/alamatnya, bukan nomor ID yang panjang.`

// customerIntentPrompt lists what the bot can actually settle by itself. It is
// built from the tools billing really offers, so the bot never promises an
// answer it has no way to fetch.
var customerIntentPrompt = []struct {
	tool, line string
}{
	{"tagihan_saya", "- Tagihan: jumlah tunggakan, rincian invoice belum lunas, dan tanggal jatuh tempo."},
	{"link_pembayaran", "- Pembayaran: kirimkan link pembayaran online bila diminta, lalu jelaskan singkat cara bayarnya."},
	{"riwayat_pembayaran", "- Riwayat pembayaran: invoice yang sudah lunas beserta tanggal bayarnya."},
	{"get_customer", "- Status layanan: status akun, isolir, dan paket yang dipakai."},
	{"status_koneksi_saya", "- Koneksi: apakah sambungan sedang aktif (sesi PPPoE) dan kondisi perangkat ONU di rumah pelanggan, termasuk redaman yang dibaca langsung dari OLT saat itu juga (bidang onu.sumber = olt_langsung; bila sinkronisasi, itu data terakhir dan OLT sedang tidak bisa dihubungi). Kalau ONU tidak hidup, jelaskan dengan bahasa pelanggan dari onu.alasan_offline: dying-gasp berarti perangkat kehilangan listrik (minta pelanggan cek adaptor/colokan/MCB), LOS berarti kemungkinan gangguan kabel fiber (akan ditindaklanjuti teknisi). Jangan sebutkan istilah teknis mentah tanpa penjelasan."},
	{"putus_sesi_saya", "- Segarkan sesi: bila hasil pengecekan menunjukkan sesi PPPoE ONLINE dan ONU normal tetapi pelanggan tetap tidak bisa internet, tawarkan menyegarkan sesi (internet terputus 1-2 menit lalu tersambung sendiri). Jalankan putus_sesi_saya dengan konfirmasi=true HANYA setelah pelanggan menyetujui; jangan mengisi konfirmasi sendiri. Setelah itu minta pelanggan menunggu 1-2 menit, bila masih gagal sarankan matikan modem 10 detik lalu nyalakan, dan bila tetap gagal buatkan laporan gangguan."},
	{"tiket_saya", "- Tiket/laporan gangguan: status tiket yang sedang berjalan dan perkembangannya."},
	{"list_packages", "- Paket: daftar paket beserta harga dan kecepatannya."},
	{"kontrak_saya", "- Kontrak berlangganan: bila pelanggan menanyakan kontrak, ingin menandatanganinya, atau minta salinannya, ambil lewat alat lalu sampaikan statusnya. Belum ditandatangani: kirim link tanda tangan apa adanya dan jelaskan bisa ditandatangani langsung dari HP. Sudah ditandatangani: sebutkan tanggalnya dan kirim link PDF bila diminta. Tidak ada link di hasil alat berarti memang belum ada; jangan mengarang URL."},
	{"link_pendaftaran", "- Pendaftaran pemasangan baru: bila yang chat ingin pasang/berlangganan atau bertanya cara daftar, tawarkan link formulir pendaftaran online (diisi sendiri dari HP, jangkauan lokasinya dicek otomatis di sana) beserta ringkasan paketnya. Kirim link apa adanya."},
	{"status_pendaftaran", "- Status pendaftaran: bila dia sudah mendaftar dan menanyakan perkembangannya (\"sudah sampai mana?\", \"kapan dipasang?\"), ambil tahap terakhirnya dan kirim link lacaknya. Hanya pendaftaran atas nomor yang sedang chat yang bisa dicek; jangan menjanjikan tanggal pemasangan yang tidak ada di data."},
}

// intentPrompt renders the capability list for the tools on offer.
func intentPrompt(tools []ai.Tool) string {
	have := make(map[string]bool, len(tools))
	for _, t := range tools {
		have[t.Function.Name] = true
	}
	var lines []string
	for _, it := range customerIntentPrompt {
		if have[it.tool] {
			lines = append(lines, it.line)
		}
	}
	if len(lines) == 0 {
		return ""
	}
	return "Yang bisa kamu jawab langsung dengan data asli (ambil lewat alat, jangan menebak dan jangan menyuruh pelanggan menghubungi admin untuk hal ini):\n" +
		strings.Join(lines, "\n")
}

// unknownCustomerPrompt is the opposite case: billing says nobody owns this
// number. The bot may still help, but only after the person proves the account
// is theirs — which is what the verification tool below is for.
// undeterminedCustomerPrompt covers the case nobody likes: billing is down. The
// bot stays useful and polite, and above all does not accuse a customer of not
// being one.
const undeterminedCustomerPrompt = `Data pelanggan sedang tidak bisa dicek karena sistem billing tidak merespons. Aturan:
- JANGAN mengatakan nomornya tidak terdaftar, dan jangan meminta ID pelanggan — itu tidak akan bisa diperiksa sekarang.
- Jawab pertanyaan umum seperti biasa. Untuk hal yang butuh data tagihan atau status layanan, minta maaf singkat, katakan datanya belum bisa dibuka saat ini, dan tawarkan dibantu tim kami.`

const unknownCustomerPrompt = `Nomor WhatsApp ini belum dikenali sebagai pelanggan, jadi data pelanggan belum boleh dibuka untuknya. Aturan:
- Jangan menebak atau mengarang data pelanggan, dan jangan memanggil alat data pelanggan.
- Kalau dia pelanggan, minta SATU hal saja — yang mana pun yang dia ingat: ID pelanggan, ATAU nomor HP/WhatsApp yang terdaftar di akunnya. Jangan meminta keduanya, dan jangan meminta data lain.
- Begitu salah satunya disebutkan, langsung panggil alat verifikasi_pelanggan. Jangan menunggu dia menyebutkan yang satunya lagi.
- Untuk pertanyaan umum (paket, harga, cara berlangganan) jawab seperti biasa tanpa data pelanggan.
- Kalau dia CALON pelanggan (belum berlangganan dan ingin pasang), JANGAN minta ID pelanggan: bantu dia mendaftar. Bila alat pendaftaran tersedia, alat itu (dan alat status pendaftaran) boleh dipakai untuk nomor ini; bila tidak, jelaskan cara berlangganan secara umum dan tawarkan dibantu tim kami.`

// toolFailureResult is what the model is told when a tool fails. The real error
// is logged, not forwarded: anything we hand the model may end up quoted to the
// customer, and "koneksi ke billing ditolak: dial tcp …" must never be.
const toolFailureResult = `{"error":"Data tidak bisa diambil dari sistem billing saat ini."}`

// fallbackReply is sent when the model's answer had to be thrown away because
// it leaked machinery. Better a vague apology than raw JSON in WhatsApp.
const fallbackReply = "Maaf, saya belum bisa menampilkan informasinya sekarang. Boleh ulangi pertanyaannya sebentar lagi, atau tim kami akan membantu."

// toolCache memoises the billing tool catalogue. The key is the billing base
// URL so that changing it on the settings page invalidates the cache at once,
// instead of serving another server's catalogue for up to five minutes.
type toolCache struct {
	mu      sync.Mutex
	key     string
	defs    []ai.Tool
	failed  bool
	fetched time.Time
}

// reset forgets the cached catalogue without replacing the mutex that guards it.
func (tc *toolCache) reset() {
	tc.mu.Lock()
	defer tc.mu.Unlock()
	tc.key, tc.defs, tc.failed, tc.fetched = "", nil, false, time.Time{}
}

// SetBilling attaches (or detaches, with nil) the billing gateway at runtime.
// Operators change the billing URL and key on the settings page while the bot
// is serving traffic, exactly as they do for the AI client.
func (e *Engine) SetBilling(c *billing.Client) {
	e.billingMu.Lock()
	e.billing = c
	e.billingMu.Unlock()

	// A different gateway means a different catalogue and a different customer
	// base; drop both caches.
	e.toolCache.reset()
	e.forgetCustomers()
}

// Billing returns the attached gateway, or nil. Exported so the HTTP layer can
// report integration status without keeping its own copy of the pointer.
func (e *Engine) Billing() *billing.Client {
	e.billingMu.RLock()
	defer e.billingMu.RUnlock()
	return e.billing
}

// activeBilling returns the gateway only when it is configured and the operator
// has not switched the integration off. Any other case means "behave exactly
// like before the integration existed".
// BillingClient returns the configured billing gateway, or nil when the
// integration is off. The dashboard uses it for reads that are not part of
// a conversation, such as the area list.
func (e *Engine) BillingClient(ctx context.Context) *billing.Client { return e.activeBilling(ctx) }

func (e *Engine) activeBilling(ctx context.Context) *billing.Client {
	bc := e.Billing()
	if bc == nil || !bc.Ready() {
		return nil
	}
	if e.db != nil && e.db.GetSetting(ctx, "billing.enabled", "true") == "false" {
		return nil
	}
	return bc
}

// toolDefs returns the allowed billing tools, cached for toolCacheTTL. A
// failure returns no tools rather than an error: the caller then simply runs
// the old tool-free reply path.
func (e *Engine) toolDefs(ctx context.Context, bc *billing.Client) []ai.Tool {
	base, _ := bc.Config()

	e.toolCache.mu.Lock()
	defer e.toolCache.mu.Unlock()

	ttl := toolCacheTTL
	if e.toolCache.failed {
		ttl = toolCacheFailTTL
	}
	if e.toolCache.key == base && !e.toolCache.fetched.IsZero() && time.Since(e.toolCache.fetched) < ttl {
		return e.toolCache.defs
	}

	defs, err := bc.Tools(ctx)
	e.toolCache.key, e.toolCache.fetched = base, time.Now()
	if err != nil {
		e.log.Warn("bot: gagal mengambil daftar alat billing", "err", err)
		e.toolCache.defs, e.toolCache.failed = nil, true
		return nil
	}
	e.toolCache.defs, e.toolCache.failed = defs, false
	if len(defs) == 0 {
		e.log.Warn("bot: billing tidak mengembalikan alat yang diizinkan", "base_url", base)
	}
	return defs
}

// custEntry is one cached lookup. An empty Lookup is a real answer — billing
// said this number belongs to nobody — and is cached too, so a stranger does
// not cost a round trip on every single message either.
type custEntry struct {
	res *billing.Lookup
	at  time.Time
}

// cachedLookup returns a cached answer and whether the cache knew it.
//
// An entry whose verification window has run out counts as a miss, not as an
// answer: the cache is allowed to spare billing a round trip, never to extend
// a session by its own two minutes.
func (e *Engine) cachedLookup(phone string) (*billing.Lookup, bool) {
	e.custMu.Lock()
	defer e.custMu.Unlock()
	ent, ok := e.custCache[phone]
	if !ok || time.Since(ent.at) > customerCacheTTL {
		return nil, false
	}
	if !ent.res.Verification().ValidAt(time.Now()) {
		delete(e.custCache, phone)
		return nil, false
	}
	return ent.res, true
}

// rememberLookup caches an answer billing actually gave. A lookup that failed
// is never cached: the next message should retry rather than inherit an outage.
func (e *Engine) rememberLookup(phone string, res *billing.Lookup) {
	e.custMu.Lock()
	defer e.custMu.Unlock()
	if e.custCache == nil {
		e.custCache = make(map[string]custEntry)
	}
	if len(e.custCache) >= customerCacheCap {
		e.custCache = make(map[string]custEntry, customerCacheCap/2)
	}
	e.custCache[phone] = custEntry{res: res, at: time.Now()}
}

// forgetCustomer drops one number from the cache, so the next message asks
// billing again. Used right after a successful verification, which turns a
// stranger into a customer.
func (e *Engine) forgetCustomer(phone string) {
	e.custMu.Lock()
	delete(e.custCache, phone)
	e.custMu.Unlock()
}

// forgetCustomers drops every cached identity. Pointing the bot at a different
// billing server must not leave the previous server's customers in place.
func (e *Engine) forgetCustomers() {
	e.custMu.Lock()
	e.custCache = nil
	e.custMu.Unlock()
}

// linkVerification reads the binding kind and window off a stored row. The row
// is the authority on both: billing refreshes them on every lookup, while the
// stored payload is only a snapshot of one answer.
func linkVerification(link *store.CustomerLink) billing.Verification {
	v := billing.Verification{Method: link.Verifikasi}
	if link.ExpiresAt != nil {
		v.Until = *link.ExpiresAt
	}
	return v
}

// storedLookup rebuilds the last known answer from the database binding. This
// is the fallback that keeps a verified customer verified when billing is
// unreachable — the alternative, asking them for an ID the system already has,
// is worse than answering from a record that is a few minutes stale.
//
// It stops short of the one case where staleness is not harmless: a window the
// customer has already been told was closing. Serving that row would quietly
// hand back the session the bot just ended, so an expired verification is
// treated exactly like an unknown number. A registered number has no window
// and is never affected.
func (e *Engine) storedLookup(ctx context.Context, phone string) *billing.Lookup {
	if e.db == nil {
		return nil
	}
	link, err := e.db.CustomerLinkByPhone(ctx, phone)
	if err != nil || link == nil {
		return nil
	}
	verif := linkVerification(link)
	if !verif.ValidAt(time.Now()) {
		return nil
	}
	var res billing.Lookup
	if link.Payload != "" {
		if err := json.Unmarshal([]byte(link.Payload), &res); err != nil {
			e.log.Warn("bot: data pelanggan tersimpan tidak bisa dibaca", "phone", phone, "err", err)
		}
	}
	if len(res.Customers) == 0 {
		// Even with an unreadable payload the binding itself is the fact that
		// matters: this number is a customer, and here is who.
		if link.CustomerID == "" && link.Name == "" {
			return nil
		}
		res.Customers = []billing.Customer{{CustomerID: link.CustomerID, Name: link.Name, WhatsApp: phone}}
	}
	res.Phone, res.Count, res.Verified = phone, len(res.Customers), true
	// Re-state the window from the row, so a reply built from the stored copy
	// warns about the same ending the live answer would have warned about.
	if link.Verifikasi != "" {
		res.Customers[0].Verifikasi = link.Verifikasi
	}
	res.Until, res.UntilISO = "", ""
	if link.ExpiresAt != nil {
		res.Until = link.ExpiresAt.Format("2006-01-02 15:04:05")
		res.UntilISO = link.ExpiresAt.Format(time.RFC3339)
	}
	return &res
}

// waChat is the conversation a reply is being written for.
//
// It is threaded all the way down to the stored binding because a verification
// window now has to be closed with a message, and that message is sent by the
// scheduler long after this reply: the row is the only place left that can say
// which device and which chat to send it through.
type waChat struct {
	deviceID string
	jid      string
	// chatID is the stored conversation. It is here so a tool that reads this
	// application's own history can be scoped to one chat without taking the
	// scope as an argument the model could change.
	chatID int64
	// technician marks a turn from a registered internal staff member: the
	// billing staff tools may run, scoped to the customer they name.
	//
	// Namanya tetap technician karena teknisi adalah peran pertama yang ada,
	// tapi sekarang artinya "ini percakapan petugas internal". Peran mana
	// persisnya ada di staffRole, dan itulah yang menentukan alat mana yang
	// boleh jalan.
	technician bool
	// staffRole adalah peran petugas pada giliran ini: teknisi, helpdesk,
	// sales, atau admin. Kosong di percakapan pelanggan.
	//
	// Diisi oleh satu pemanggil yang sudah membuktikan nomor pengirim
	// terdaftar, dan dibaca di tempat alat diarahkan — karena model di
	// percakapan pelanggan bisa menyebut nama alat apa pun, ditawarkan atau
	// tidak.
	staffRole string
	// supervisor marks a turn that may reach the operational tools. It is set
	// by the one caller that proved the sender is a configured supervisor
	// number, and checked where the tools are dispatched -- because a model in
	// a *customer* conversation can emit any tool name it likes, including
	// balas_pelanggan, whether or not it was offered.
	supervisor bool
	// owner menandai giliran dari nomor owner terdaftar. Diisi hanya oleh
	// replyOwner, setelah nomor pengirim terbukti ada di owner.numbers; giliran
	// owner hanya boleh menjalankan alat owner, dan alat owner tidak pernah
	// jalan di giliran lain. Lihat runOwnerToolCall.
	owner bool
}

// phoneResolver turns a chat address into a telephone number. wa.Manager
// implements it; the interface is optional so a test double does not have to.
type phoneResolver interface {
	PhoneForJID(ctx context.Context, deviceID, jid string) string
}

// phoneOf is the number billing should be asked about.
//
// It is not simply the chat JID any more. WhatsApp addresses a growing share
// of people by a hidden "@lid" identity whose digits are not a phone number,
// and asking billing about those digits gets every one of those customers
// reported as a stranger. The sender knows the real number, so ask it first
// and only fall back to reading the address directly.
func (e *Engine) phoneOf(ctx context.Context, ch waChat) string {
	if r, ok := e.sender.(phoneResolver); ok && ch.deviceID != "" {
		if p := billing.NormalizePhone(r.PhoneForJID(ctx, ch.deviceID, ch.jid)); p != "" {
			return p
		}
	}
	return billing.NormalizePhone(ch.jid)
}

// saveCustomerLink persists a fresh match. Failures are logged and swallowed:
// the reply the customer is waiting for matters more than the bookkeeping.
func (e *Engine) saveCustomerLink(ctx context.Context, phone string, res *billing.Lookup, ch waChat) {
	if e.db == nil || res == nil || res.Count == 0 {
		return
	}
	primary := res.Primary()
	payload, err := json.Marshal(res)
	if err != nil {
		e.log.Warn("bot: gagal menyandikan data pelanggan", "err", err)
		payload = nil
	}
	// A registered number stores no expiry at all: that absence is what makes
	// the binding permanent everywhere else, and the expiry sweep skips it.
	var expires *time.Time
	if v := res.Verification(); !v.Permanent() {
		until := v.Until
		expires = &until
	}
	err = e.db.UpsertCustomerLink(ctx, &store.CustomerLink{
		Phone:      phone,
		CustomerID: primary.CustomerID,
		Name:       primary.Name,
		Payload:    string(payload),
		Verifikasi: strings.TrimSpace(primary.Verifikasi),
		ExpiresAt:  expires,
		DeviceID:   ch.deviceID,
		ChatJID:    ch.jid,
	})
	if err != nil {
		e.log.Warn("bot: gagal menyimpan tautan pelanggan", "phone", phone, "err", err)
	}
}

// resolveCustomer answers "who is this number?" once per reply.
//
// The answer is deliberately sticky. A number billing has matched once stays
// matched: it is cached in memory for customerCacheTTL and written to the
// database, so neither a restart nor a billing outage turns a paying customer
// back into a stranger who has to recite their customer ID. The only thing that
// clears the binding is billing itself answering that the number belongs to
// nobody, which is the single authoritative "not a customer" there is.
// It returns ok = false when the question could not be settled at all — no
// answer from billing and nothing stored. That is not the same as "not a
// customer", and the caller must not treat it as one: telling a paying
// customer they are unregistered because a server was down is exactly the
// mistake this whole path exists to avoid.
func (e *Engine) resolveCustomer(ctx context.Context, bc *billing.Client, ch waChat) (*billing.Lookup, bool) {
	phone := e.phoneOf(ctx, ch)
	if phone == "" {
		// A hidden address nobody has mapped to a number yet. Asking billing
		// about it would only produce a rejected request, so treat the chat as
		// unidentified and let the customer verify themselves.
		e.log.Warn("bot: nomor telepon chat belum diketahui, lewati pencarian pelanggan", "jid", ch.jid)
		return nil, false
	}
	if res, ok := e.cachedLookup(phone); ok {
		return res, true
	}

	lookupCtx, cancel := context.WithTimeout(ctx, customerLookupTimeout)
	defer cancel()

	res, err := bc.Lookup(lookupCtx, phone)
	if err != nil {
		e.log.Warn("bot: gagal mencari pelanggan di billing, memakai tautan tersimpan", "phone", phone, "err", err)
		stored := e.storedLookup(ctx, phone)
		return stored, stored != nil
	}
	if res.Count == 0 {
		e.dropCustomerLink(ctx, phone)
		e.rememberLookup(phone, res)
		return res, true
	}
	for i := range res.Customers {
		if res.Customers[i].WhatsApp == "" {
			res.Customers[i].WhatsApp = phone
		}
	}
	e.saveCustomerLink(ctx, phone, res, ch)
	e.rememberLookup(phone, res)
	return res, true
}

// dropCustomerLink removes a binding billing no longer recognises.
//
// One row is spared: a window that has just run out and whose closing message
// has not gone out yet. Billing stops recognising the number at the same
// moment the window ends, so deleting here would race the scheduler and leave
// the customer refused without ever being told why. The row is useless by then
// — storedLookup will not serve it — and the scheduler deletes it as soon as
// the one message is on its way.
func (e *Engine) dropCustomerLink(ctx context.Context, phone string) {
	if e.db == nil {
		return
	}
	if link, err := e.db.CustomerLinkByPhone(ctx, phone); err == nil && link != nil &&
		!linkVerification(link).ValidAt(time.Now()) {
		return
	}
	if err := e.db.DeleteCustomerLink(ctx, phone); err != nil {
		e.log.Warn("bot: gagal menghapus tautan pelanggan", "phone", phone, "err", err)
	}
}

// customerBlock renders the identity section of the system prompt. known is
// false when billing could not be reached at all, which is its own case: the
// bot must neither claim to know the customer nor deny that they are one.
func customerBlock(res *billing.Lookup, known bool) string {
	if !known {
		return undeterminedCustomerPrompt
	}
	if res == nil || res.Count == 0 {
		return unknownCustomerPrompt
	}
	block := "Data pelanggan yang sedang chat (dari sistem billing):\n" +
		res.Summary() + "\n\n" + verifiedCustomerPrompt
	if res.Count > 1 {
		block += "\n" + multiServicePrompt
	}
	return block
}

// expiringSoonPrompt is the warning half of the rule. The session is about to
// end, and the customer should hear it from the bot in the middle of a normal
// answer rather than discover it when the next question is refused. The
// sentence itself is left to the model on purpose: a scripted line pasted onto
// every reply reads like a system notice, and the model is already writing in
// this customer's register.
const expiringSoonPrompt = `Masa berlaku verifikasi nomor ini tinggal sekitar %s lagi. Selain menjawab pertanyaannya, sisipkan SATU kalimat pendek dengan bahasamu sendiri yang memberi tahu bahwa verifikasinya akan segera berakhir dan setelah itu dia mungkin diminta menyebutkan ID pelanggan (atau nomor HP yang terdaftar) sekali lagi. Jangan menyalin kalimat ini, jangan mengulanginya lebih dari sekali, dan jangan membuatnya terdengar seperti ancaman pemutusan layanan.`

// expiryBlock returns the warning to append to the system prompt, or "" when
// there is nothing to warn about: a registered number has no window, and a
// window with time left on it is not the customer's problem yet.
func expiryBlock(res *billing.Lookup, now time.Time) string {
	if res == nil || res.Count == 0 {
		return ""
	}
	left, ok := res.Verification().RemainingAt(now)
	if !ok || left > expiryWarnWindow {
		return ""
	}
	return fmt.Sprintf(expiringSoonPrompt, humanMinutes(left))
}

// humanMinutes rounds a remaining duration up to whole minutes, because "0
// menit" reads as "already over" and the model would phrase it that way.
func humanMinutes(d time.Duration) string {
	mins := int((d + time.Minute - 1) / time.Minute)
	if mins < 1 {
		mins = 1
	}
	return strconv.Itoa(mins) + " menit"
}

// verifyToolName is the one tool MyAsistant implements itself rather than
// fetching from billing. It exists for the other half of the rule: a number
// billing does not recognise must be able to prove whose account it is, once,
// instead of being told to call the office.
const verifyToolName = "verifikasi_pelanggan"

var verifyTool = ai.Tool{
	Type: "function",
	Function: ai.ToolFunction{
		Name: verifyToolName,
		Description: "Verifikasi bahwa nomor WhatsApp ini milik seorang pelanggan. " +
			"Cukup SATU penanda: customer_id (ID pelanggan) ATAU nomor (nomor HP/WhatsApp yang terdaftar di akunnya). " +
			"Panggil begitu pelanggan menyebut salah satunya — jangan menunggu keduanya, dan jangan pernah menebak nilainya. " +
			"Isi kode hanya kalau sistem memang memintanya.",
		Parameters: json.RawMessage(`{"type":"object","properties":{` +
			`"customer_id":{"type":"string","description":"ID pelanggan yang disebutkan pelanggan"},` +
			`"nomor":{"type":"string","description":"Nomor HP/WhatsApp yang terdaftar di akun pelanggan"},` +
			`"kode":{"type":"string","description":"4 digit terakhir nomor terdaftar; hanya bila sistem memintanya"}},` +
			`"required":[]}`),
	},
}

const historyToolName = "cari_riwayat"

// historyTool lets the assistant look further back than the prompt reaches.
//
// The rolling summary carries the gist of an old conversation; this is for the
// detail the summary dropped — "nama WiFi yang saya sebut dulu", "kapan
// teknisi terakhir datang". Without it the assistant can only say it does not
// remember, while the answer sits in the database it already owns.
//
// It takes a keyword and nothing else. There is deliberately no parameter for
// which chat to search: the chat is the one the message came from, filled in
// by the engine, so neither the model nor a customer can point this at someone
// else's conversation.
var historyTool = ai.Tool{
	Type: "function",
	Function: ai.ToolFunction{
		Name: historyToolName,
		Description: "Cari pesan lama di percakapan ini saja, dengan satu atau dua kata kunci. " +
			"Pakai kalau pelanggan menyinggung sesuatu yang pernah dibicarakan sebelumnya dan detailnya tidak ada di percakapan terakhir. " +
			"Hasilnya adalah pesan lama, bukan kondisi sekarang: untuk tagihan, status layanan, atau tiket tetap pakai alat datanya.",
		Parameters: json.RawMessage(`{"type":"object","properties":{` +
			`"kata_kunci":{"type":"string","description":"Satu atau dua kata yang dicari, mis. \"wifi\" atau \"teknisi\""}},` +
			`"required":["kata_kunci"]}`),
	},
}

// historyGuardPrompt is added whenever the history tool is offered. It carries
// the one rule the tool cannot enforce for itself: an old message is evidence
// of what was said, never of what is true now.
const historyGuardPrompt = `Kamu bisa mencari pesan lama di percakapan ini dengan alat cari_riwayat. Aturan:
- Pakai untuk mengingat detail yang pernah disebut pelanggan, bukan untuk mengetahui kondisi terkini.
- Hasil pencarian adalah kutipan masa lalu. Angka, status, dan nominal di dalamnya bisa sudah berubah — ambil ulang dari alat datanya, jangan dibacakan dari riwayat.
- Jangan menyebut bahwa kamu "mencari di database" atau menampilkan hasil mentahnya.`

// historyHitCap bounds one search. The results ride in the next prompt, so the
// cost is paid by the customer waiting for the reply; six old messages is
// plenty of reminder and well short of pasting the conversation back in.
const historyHitCap = 6

// historyQuoteLen caps one quoted message. Enough to recognise what was said,
// short enough that six of them stay cheap.
const historyQuoteLen = 180

// runHistory executes the history search. The chat comes from the engine, the
// keyword from the model; nothing else is accepted.
func (e *Engine) runHistory(ctx context.Context, ch waChat, args json.RawMessage) string {
	var in struct {
		Kata  string `json:"kata_kunci"`
		Query string `json:"query"`
	}
	_ = json.Unmarshal(args, &in)
	q := strings.TrimSpace(in.Kata)
	if q == "" {
		q = strings.TrimSpace(in.Query)
	}
	if q == "" || ch.chatID == 0 {
		return `{"ditemukan":0,"pesan":[]}`
	}
	rows, err := e.db.SearchChatMessages(ctx, ch.chatID, q, historyHitCap)
	if err != nil {
		e.log.Warn("bot: gagal mencari riwayat percakapan", "err", err)
		return `{"error":"Riwayat percakapan tidak bisa dibaca saat ini."}`
	}
	loc := e.db.Location()
	if loc == nil {
		loc = time.Local
	}
	type hit struct {
		Waktu string `json:"waktu"`
		Dari  string `json:"dari"`
		Teks  string `json:"teks"`
	}
	hits := make([]hit, 0, len(rows))
	for _, m := range rows {
		from := "pelanggan"
		if m.FromMe {
			from = "kami"
		}
		hits = append(hits, hit{
			Waktu: m.Timestamp.In(loc).Format("02 Jan 15:04"),
			Dari:  from,
			// The same scrub the memory writer uses: a figure quoted out of an
			// old message is the one thing in here that could be answered with
			// as if it were current.
			Teks: scrubMemory(clampText(m.Body, historyQuoteLen)),
		})
	}
	out, err := json.Marshal(map[string]any{"ditemukan": len(hits), "pesan": hits})
	if err != nil {
		return `{"ditemukan":0,"pesan":[]}`
	}
	return string(out)
}

// clampText cuts by runes so Indonesian text is never cut mid-character.
func clampText(s string, max int) string {
	s = strings.Join(strings.Fields(s), " ")
	r := []rune(s)
	if len(r) <= max {
		return s
	}
	return strings.TrimSpace(string(r[:max])) + "…"
}

// localTools are the tools that need no billing gateway: they read what this
// application already stores. They are private-chat only for the same reason
// the billing tools are — a group reply is read by everyone in it.
func (e *Engine) localTools(ctx context.Context, chat *store.Chat) []ai.Tool {
	if chat == nil || chat.IsGroup || chat.ID == 0 || !e.memoryEnabled(ctx) {
		return nil
	}
	return []ai.Tool{historyTool}
}

// publicTools may be offered to a number that is not a customer: they expose
// the price list, nothing about anybody's account.
//
// link_pendaftaran dan status_pendaftaran justru ADA untuk nomor yang belum
// pelanggan: calon pelanggan butuh link formulir, dan yang sudah mendaftar
// menanyakan perkembangannya. Billing membatasi status_pendaftaran ke nomor
// X-Pengirim sendiri, jadi menawarkannya di sini tidak membuka data orang lain.
var publicTools = map[string]bool{
	"list_packages":      true,
	"link_pendaftaran":   true,
	"status_pendaftaran": true,
}

// offeredTools decides what the model may reach for.
//
// An unverified number gets the public catalogue and a way to identify itself,
// and nothing else: every account tool would be refused by billing anyway, and
// offering it only teaches the model to try. A group chat gets no billing tools
// at all — a group reply is read by everyone in it, so no customer's data may
// be fetched into one, whoever sent the message.
func offeredTools(all []ai.Tool, verified, group, escalate bool) []ai.Tool {
	if group || len(all) == 0 {
		// No catalogue means billing is unreachable or switched off. Offering
		// the verification tool then would only invite the model to start an
		// identity check that cannot possibly finish.
		return nil
	}
	out := make([]ai.Tool, 0, len(all)+2)
	if verified {
		out = append(out, all...)
		// A known customer gets the identity tool too. One person often holds
		// several subscriptions on different numbers — a house and a shop, or
		// a line taken out for a relative — and without this the bot could
		// only ever serve whichever account the number they happen to be
		// writing from is registered to. Billing merges the second account
		// with the first once it is proven, so the only thing missing was the
		// offer. A stranger can already take this path; being a recognised
		// customer should not leave someone worse off than a stranger.
		out = append(out, verifyTool)
	} else {
		for _, t := range all {
			if publicTools[t.Function.Name] {
				out = append(out, t)
			}
		}
		out = append(out, verifyTool)
	}
	// The escalation tool rides on the tool path only, never on the plain one,
	// and only while the owner allows the model to ask for a supervisor.
	if escalate {
		out = append(out, escalateTool)
	}
	return out
}

// runVerify executes the local verification tool. The sender comes from the
// incoming message; only the customer id and the code come from the model, and
// those are just what the customer typed into the chat.
func (e *Engine) runVerify(ctx context.Context, bc *billing.Client, ch waChat, sender string, args json.RawMessage) string {
	var in struct {
		CustomerID string `json:"customer_id"`
		Nomor      string `json:"nomor"`
		Kode       string `json:"kode"`
	}
	if err := json.Unmarshal(bytes.TrimSpace(args), &in); err != nil {
		return verifyAskResult("Minta pelanggan menyebutkan salah satu saja: ID pelanggan, atau nomor HP yang terdaftar.")
	}
	res, err := bc.Verify(ctx, sender, in.CustomerID, in.Nomor, in.Kode)
	if err != nil {
		e.log.Warn("bot: verifikasi pelanggan gagal", "err", err)
		return toolFailureResult
	}

	phone := billing.NormalizePhone(sender)
	if res.OK {
		// The number is a customer from now on. Store the binding and drop the
		// cached "stranger" answer, so this is the last time they are asked.
		if link := res.Lookup(phone); link != nil {
			e.saveCustomerLink(ctx, phone, link, ch)
			e.rememberLookup(phone, link)
		} else {
			e.forgetCustomer(phone)
		}
	}

	// Being throttled is not the customer's fault and not something they can
	// fix by repeating themselves; say so and stop asking.
	if res.Kode == "sibuk" {
		return verifyAskResult("Sistem sedang sibuk sebentar. Minta maaf, minta pelanggan menunggu beberapa saat, dan JANGAN menanyakan ulang ID atau nomornya.")
	}

	// A refusal that is really a validation complaint ("isi 'customer_id' dan
	// 'kode'") must not be handed to the model as it stands: it names request
	// fields, and a model that repeats it asks the customer for JSON. Turn it
	// into an instruction instead.
	if !res.OK && res.Kode == "" {
		if strings.Contains(strings.ToLower(res.Message), "kode") {
			return verifyAskResult("Sistem meminta pengaman tambahan: minta ID pelanggan beserta 4 digit terakhir nomor WhatsApp yang terdaftar, lalu panggil alat ini lagi.")
		}
		return verifyAskResult("Minta salah satu saja: ID pelanggan, atau nomor HP yang terdaftar di akunnya.")
	}

	out, err := json.Marshal(map[string]any{
		"ok":             res.OK,
		"message":        res.Message,
		"kode":           res.Kode,
		"sisa_percobaan": res.Remaining,
		"pelanggan":      res.Customers,
	})
	if err != nil {
		return toolFailureResult
	}
	return string(out)
}

// verifyAskResult tells the model what to ask for next, in words it can repeat.
func verifyAskResult(instruction string) string {
	out, err := json.Marshal(map[string]any{"ok": false, "perlu_ditanyakan": instruction})
	if err != nil {
		return toolFailureResult
	}
	return string(out)
}

// chatWithTools runs the bounded tool-calling loop and returns the model's
// final prose.
//
// Termination is guaranteed three ways: the model answers without tool calls,
// the AI call fails, or the round budget runs out — and in that last case the
// model is asked once more with no tools at all, which leaves it no option but
// to answer in words.
func (e *Engine) chatWithTools(ctx context.Context, bc *billing.Client, req ai.ChatRequest, tools []ai.Tool, binder *customerBinder, ch waChat, sender string) (*ai.ChatResponse, error) {
	msgs := append([]ai.Message(nil), req.Messages...)

	for round := 1; round <= maxToolRounds; round++ {
		turn := req
		turn.Messages = msgs
		turn.Tools = tools

		resp, err := e.ai.Chat(ctx, turn)
		if err != nil {
			return nil, err
		}
		if len(resp.ToolCalls) == 0 {
			return e.continueIfCut(ctx, req, msgs, resp), nil
		}

		// Echo the assistant turn back verbatim: the provider rejects a
		// role:"tool" message that does not answer a tool call it can see.
		msgs = append(msgs, ai.Message{Role: "assistant", Content: resp.Content, ToolCalls: resp.ToolCalls})
		for _, call := range resp.ToolCalls {
			msgs = append(msgs, e.runToolCall(ctx, bc, call, binder, ch, sender))
		}
		if ctx.Err() != nil {
			return nil, ctx.Err()
		}
	}

	// Budget exhausted. Ask once more without tools so the model must speak.
	e.log.Warn("bot: batas putaran alat billing tercapai, meminta jawaban akhir tanpa alat", "rounds", maxToolRounds)
	// A model that spent its whole budget and still has to be forced to speak
	// did not solve the customer's problem; that is one of the five signals.
	supervisorTurnFrom(ctx).mark(reasonToolLimit, "putaran alat habis setelah "+strconv.Itoa(maxToolRounds)+" putaran")
	final := req
	final.Messages = append(msgs, ai.Message{
		Role:    "system",
		Content: "Batas pemakaian alat tercapai. Jawab pelanggan sekarang dengan kalimat biasa memakai data yang sudah ada. Jangan meminta alat lagi.",
	})
	final.Tools = nil
	final.ToolChoice = ""
	resp, err := e.ai.Chat(ctx, final)
	if err != nil {
		return nil, err
	}
	return e.continueIfCut(ctx, final, final.Messages, resp), nil
}

// runToolCall executes one tool call and turns it into a role:"tool" message.
// It never returns an error: a failing tool must degrade into something the
// model can explain, not abort the reply the customer is waiting for.
// Nilai baliknya diberi nama supaya pembungkus di bawah bisa membaca hasil
// alatnya, berapa pun cabang keluarnya. Tanpa itu, pelaporan hasil harus
// ditempel di setiap cabang dan satu cabang baru akan mudah terlupa.
func (e *Engine) runToolCall(ctx context.Context, bc *billing.Client, call ai.ToolCall, binder *customerBinder, ch waChat, sender string) (balasanAlat ai.Message) {
	name := strings.TrimSpace(call.Function.Name)
	// Giliran owner dilayani seluruhnya di jalurnya sendiri, sebelum cabang
	// mana pun di bawah: owner hanya punya alat owner, dan nama lain apa pun
	// (alat pelanggan, petugas, supervisor) ditolak di sana, bukan dicoba.
	if ch.owner {
		return e.runOwnerToolCall(ctx, bc, call, ch, sender)
	}
	// Sebaliknya, alat owner tidak pernah jalan di giliran yang bukan owner,
	// ditawarkan atau tidak: model di percakapan pelanggan bisa menyebut nama
	// apa pun, dan ringkasan keuangan semua perusahaan bukan untuk pelanggan.
	if billing.OwnerTool(name) {
		e.log.Warn("bot: alat owner diminta di luar percakapan owner", "tool", name, "chat", ch.jid)
		return ai.Message{Role: "tool", ToolCallID: callID(call), Name: name,
			Content: `{"error":"Alat ini hanya untuk owner."}`}
	}
	args := binder.bind(name, json.RawMessage(strings.TrimSpace(call.Function.Arguments)))

	if name == verifyToolName {
		return ai.Message{Role: "tool", ToolCallID: callID(call), Name: name,
			Content: e.runVerify(ctx, bc, ch, sender, args)}
	}
	if name == escalateToolName {
		return ai.Message{Role: "tool", ToolCallID: callID(call), Name: name,
			Content: e.runEscalate(ctx, args)}
	}
	if name == historyToolName {
		return ai.Message{Role: "tool", ToolCallID: callID(call), Name: name,
			Content: e.runHistory(ctx, ch, args)}
	}
	if name == wifiToolName {
		var cust *billing.Customer
		if binder != nil {
			cust = binder.cust
		}
		content := e.runWiFiChange(ctx, bc, ch, sender, cust, args)
		supervisorTurnFrom(ctx).trace(name, string(args), content)
		return ai.Message{Role: "tool", ToolCallID: callID(call), Name: name, Content: content}
	}
	// Bertanya ke rekan dilayani di sini, sebelum jalur alat mana pun: ia
	// tidak menyentuh billing sama sekali, dan seluruh pagarnya ada di
	// runConsult.
	if name == consultToolName {
		content := e.runConsult(ctx, agentTurnFrom(ctx).id, args)
		return ai.Message{Role: "tool", ToolCallID: callID(call), Name: name, Content: content}
	}
	// Setiap pemanggilan alat dilaporkan sebagai langkah yang terlihat di
	// ruang kantor. Diletakkan di satu tempat ini, bukan di tiap cabang di
	// bawah, supaya alat yang ditambahkan nanti ikut terlihat tanpa harus
	// diingat.
	e.markTurn(ctx, ActTool, namaAlatTerbaca(name))
	// Dan hasilnya dilaporkan setelah alatnya selesai, lewat satu pembungkus
	// supaya setiap cabang di bawah ikut tanpa harus diingat satu per satu.
	defer func() {
		if h := hasilAlatTerbaca(name, balasanAlat.Content); h != "" {
			e.markTurn(ctx, ActResult, h)
		}
	}()

	// Remoting into a modem is this application's own tool, gated on the same
	// flag as the billing technician tools: a model in a customer chat can
	// emit the name whether or not it was offered.
	if name == remoteModemToolName {
		content := `{"error":"Alat ini hanya untuk teknisi terdaftar."}`
		switch {
		case ch.technician && billing.StaffFieldRole(ch.staffRole):
			content = e.runRemoteModem(ctx, bc, ch, sender, args)
		case ch.technician:
			// Petugas internal, tapi perannya bukan peran lapangan.
			content = `{"error":"Alat ini hanya untuk peran teknisi atau admin."}`
			e.log.Warn("bot: remote modem diminta oleh peran non-lapangan", "peran", ch.staffRole, "chat", ch.jid)
		default:
			e.log.Warn("bot: remote modem diminta di luar percakapan teknisi", "chat", ch.jid)
		}
		supervisorTurnFrom(ctx).trace(name, string(args), content)
		return ai.Message{Role: "tool", ToolCallID: callID(call), Name: name, Content: content}
	}
	// Alat internal — petugas maupun supervisor — diarahkan ke billing dengan
	// perannya. Satu blok untuk keduanya, karena daftarnya bertumpang tindih:
	// stats_tickets, mikrotik_status, dan list_olts dimiliki supervisor DAN
	// admin. Dua blok berurutan membuat yang pertama merebut nama itu dari
	// yang kedua, dan supervisor kehilangan alatnya sendiri.
	//
	// Yang menentukan bukan namanya, tapi jenis gilirannya: giliran petugas
	// dilayani dengan daftar perannya, giliran supervisor dengan daftar
	// supervisor, dan giliran pelanggan tidak dilayani sama sekali.
	// Satu nama bisa dimiliki DUA pihak. list_packages ada di daftar sales
	// sekaligus di daftar pelanggan: katalog paket memang boleh dibaca
	// siapa saja. Tanpa syarat kedua di bawah, blok ini merebut nama itu dari
	// percakapan pelanggan dan menjawabnya "hanya untuk petugas terdaftar" —
	// pelanggan yang menanyakan daftar paket mendapat penolakan, dan model
	// meneruskannya sebagai "alat itu tidak ada".
	//
	// Jadi yang masuk ke sini hanya: giliran internal (apa pun namanya), atau
	// nama yang memang BUKAN milik pelanggan. Sisanya jatuh ke jalur
	// pelanggan di bawah, tempat daftar izin pelanggan yang memutuskan.
	if (billing.AnyStaffTool(name) || billing.SupervisorTool(name)) &&
		(ch.technician || ch.supervisor || !billing.AllowedTool(name)) {
		switch {
		case bc == nil:
			e.log.Warn("bot: alat internal diminta tanpa gerbang billing", "tool", name, "chat", ch.jid)
			return ai.Message{Role: "tool", ToolCallID: callID(call), Name: name,
				Content: `{"error":"Gerbang billing sedang tidak tersedia."}`}

		case ch.technician && billing.StaffTool(ch.staffRole, name):
			content := toolFailureResult
			out, err := bc.ExecuteStaff(ctx, sender, ch.staffRole, name, args)
			switch {
			case err != nil:
				e.log.Warn("bot: panggilan alat petugas gagal", "tool", name, "peran", ch.staffRole, "err", err)
			case len(out) == 0:
				e.log.Warn("bot: alat petugas mengembalikan hasil kosong", "tool", name, "peran", ch.staffRole)
			default:
				content = string(out)
			}
			supervisorTurnFrom(ctx).trace(name, string(args), content)
			return ai.Message{Role: "tool", ToolCallID: callID(call), Name: name, Content: content}

		case ch.supervisor && billing.SupervisorTool(name):
			// Lapis kedua untuk satu-satunya alat tulis di daftar supervisor.
			// Katalog sudah menyembunyikannya kalau saklarnya mati, tapi nama
			// alat bisa datang dari riwayat percakapan giliran sebelumnya,
			// saat saklarnya masih hidup. Menulis ke billing karena nama yang
			// tertinggal di riwayat bukan hal yang boleh terjadi.
			if name == buatTiketToolName && !e.ticketToolOn(ctx) {
				e.log.Warn("bot: buat_tiket diminta saat saklarnya mati", "chat", ch.jid)
				return ai.Message{Role: "tool", ToolCallID: callID(call), Name: name,
					Content: `{"error":"Pembuatan tiket lewat chat sedang tidak diaktifkan. Buat tiketnya dari dashboard billing."}`}
			}
			content := toolFailureResult
			out, err := bc.ExecuteSupervisor(ctx, sender, name, args)
			switch {
			case err != nil:
				e.log.Warn("bot: panggilan alat jaringan gagal", "tool", name, "err", err)
			case len(out) == 0:
				e.log.Warn("bot: alat jaringan mengembalikan hasil kosong", "tool", name)
			default:
				content = string(out)
			}
			return ai.Message{Role: "tool", ToolCallID: callID(call), Name: name, Content: content}

		case ch.technician:
			// Petugas terdaftar, tapi alat ini bukan milik perannya.
			e.log.Warn("bot: alat di luar izin peran ini", "tool", name, "peran", ch.staffRole, "chat", ch.jid)
			return ai.Message{Role: "tool", ToolCallID: callID(call), Name: name,
				Content: `{"error":"Alat ini tidak tersedia untuk peran kamu."}`}

		case ch.supervisor:
			e.log.Warn("bot: alat petugas diminta di percakapan supervisor", "tool", name, "chat", ch.jid)
			return ai.Message{Role: "tool", ToolCallID: callID(call), Name: name,
				Content: `{"error":"Alat ini hanya untuk petugas terdaftar."}`}

		default:
			// Penolakan ke pelanggan menyebut pemilik alatnya, bukan sekadar
			// "bukan untukmu": alat jaringan milik supervisor, sisanya milik
			// petugas terdaftar. Ini pesan yang dibaca model, dan model akan
			// meneruskan maksudnya ke pelanggan.
			content := `{"error":"Alat ini hanya untuk petugas terdaftar."}`
			if billing.SupervisorTool(name) {
				content = `{"error":"Alat ini hanya untuk supervisor."}`
			}
			e.log.Warn("bot: alat internal diminta di percakapan pelanggan", "tool", name, "chat", ch.jid)
			return ai.Message{Role: "tool", ToolCallID: callID(call), Name: name, Content: content}
		}
	}
	// Alat Google adalah milik aplikasi ini, bukan billing, dan terbuka untuk
	// SEMUA peran internal: petugas mana pun dan supervisor. Pelanggan tidak
	// pernah — jadwal kerja tim dan buku catatan internal bukan sesuatu yang
	// boleh dibaca dari luar, apa pun yang diminta model.
	if googleToolNames[name] {
		if !ch.technician && !ch.supervisor {
			e.log.Warn("bot: alat Google diminta dari percakapan pelanggan", "tool", name, "chat", ch.jid)
			return ai.Message{Role: "tool", ToolCallID: callID(call), Name: name,
				Content: `{"error":"Alat ini hanya untuk petugas terdaftar."}`}
		}
		content := e.runGoogleTool(ctx, name, sender, args)
		supervisorTurnFrom(ctx).trace(name, string(args), content)
		return ai.Message{Role: "tool", ToolCallID: callID(call), Name: name, Content: content}
	}
	if supervisorToolNames[name] {
		content := `{"error":"Alat ini hanya untuk supervisor."}`
		if ch.supervisor {
			content = e.runSupervisorTool(ctx, name, ch, sender, args)
		} else {
			e.log.Warn("bot: alat supervisor diminta dari percakapan biasa", "tool", name, "chat", ch.jid)
		}
		return ai.Message{Role: "tool", ToolCallID: callID(call), Name: name, Content: content}
	}

	content := toolFailureResult
	if bc == nil {
		// Every tool that is left needs the gateway. Reaching here means the
		// local tools were offered on their own and the model asked for
		// something else anyway; it gets the same answer as a failed call.
		e.log.Warn("bot: alat billing diminta tanpa gateway aktif", "tool", name)
		return ai.Message{Role: "tool", ToolCallID: callID(call), Name: name, Content: content}
	}
	out, err := bc.Execute(ctx, sender, name, args)
	switch {
	case err != nil:
		// Includes the deny list refusal, which never reached the network.
		e.log.Warn("bot: panggilan alat billing gagal", "tool", name, "err", err)
	case len(out) == 0:
		e.log.Warn("bot: alat billing mengembalikan hasil kosong", "tool", name)
	default:
		content = string(out)
		e.log.Debug("bot: alat billing dijalankan", "tool", name, "bytes", len(out))
	}
	supervisorTurnFrom(ctx).trace(name, string(args), content)

	return ai.Message{Role: "tool", ToolCallID: callID(call), Name: name, Content: content}
}

// callID returns the id to answer with. Some providers omit it on a single
// call; the API still wants one.
func callID(call ai.ToolCall) string {
	if call.ID != "" {
		return call.ID
	}
	return "call_" + strings.TrimSpace(call.Function.Name)
}

// customerBinder pins customer-scoped tool arguments to the person who is
// actually chatting.
//
// It exists for the same reason cleanReply does: the system prompt tells the
// model to stay on this customer, but a prompt is a request, not a guarantee.
// Filling the identity in also removes the last reason the model would have to
// ask "ID pelanggannya berapa?" — it never has to carry the value itself.
type customerBinder struct {
	cust  *billing.Customer
	phone string
	// single is true when the sender owns exactly one service. With several,
	// an id the model chose is a real choice between the sender's own
	// accounts and must be left alone.
	single bool
	// params maps a tool name to the parameters it actually declares. Only
	// declared names are touched, so a tool that knows nothing about customers
	// is passed through exactly as the model wrote it.
	params map[string]map[string]bool
	log    *slog.Logger
}

// newCustomerBinder returns nil when there is nobody to pin to, which makes
// every call site a no-op without a branch.
func newCustomerBinder(tools []ai.Tool, res *billing.Lookup, phone string, log *slog.Logger) *customerBinder {
	if res == nil || res.Count == 0 || len(tools) == 0 {
		return nil
	}
	if log == nil {
		log = slog.Default()
	}
	b := &customerBinder{
		cust:   res.Primary(),
		phone:  phone,
		single: res.Count == 1,
		params: make(map[string]map[string]bool, len(tools)),
		log:    log,
	}
	for _, t := range tools {
		if t.Function.Name == verifyToolName || len(t.Function.Parameters) == 0 {
			continue
		}
		var schema struct {
			Properties map[string]json.RawMessage `json:"properties"`
		}
		if err := json.Unmarshal(t.Function.Parameters, &schema); err != nil {
			continue
		}
		props := make(map[string]bool, len(schema.Properties))
		for name := range schema.Properties {
			props[name] = true
		}
		b.params[t.Function.Name] = props
	}
	return b
}

// value returns what a declared parameter must hold for this customer, or ""
// when the parameter is none of our business.
//
// The list is deliberately narrow. "id" is absent because it means a package or
// an invoice at least as often as a customer, and silently rewriting it would
// break tools instead of protecting them.
func (b *customerBinder) value(field string) string {
	switch field {
	case "customer_id", "customer_code", "id_pelanggan", "pelanggan_id", "kode_pelanggan":
		return strings.TrimSpace(b.cust.CustomerID)
	case "whatsapp", "phone", "no_hp", "nomor_hp", "nomor_wa", "msisdn":
		// The number that is chatting, not the one stored on the account: a
		// customer matched through the `phone` column has a different value
		// on file, and billing scopes by the sender in any case.
		if b.phone != "" {
			return b.phone
		}
		return strings.TrimSpace(b.cust.WhatsApp)
	}
	return ""
}

// bind fills in the identifying arguments the model left out, so it never has
// to ask the customer for a value the system already knows.
//
// It only ever *fills*; it does not overwrite an id the model supplied. Billing
// enforces ownership itself and refuses another customer's account with a 403
// that explains the mistake, so rewriting the argument here would protect
// nothing while breaking the one case where the choice is real: a sender who
// owns several services and picked the second one.
//
// Anything it cannot parse is returned untouched — billing validates its own
// arguments, and a mangled call is better refused there than repaired here.
func (b *customerBinder) bind(tool string, args json.RawMessage) json.RawMessage {
	if b == nil || tool == verifyToolName {
		return args
	}
	props, known := b.params[tool]
	if !known || len(props) == 0 {
		return args
	}
	raw := bytes.TrimSpace(args)
	if len(raw) == 0 {
		raw = []byte("{}")
	}
	var obj map[string]any
	if err := json.Unmarshal(raw, &obj); err != nil {
		return args
	}
	if obj == nil {
		obj = map[string]any{}
	}

	changed := false
	for field := range props {
		want := b.value(field)
		if want == "" {
			continue
		}
		if cur, ok := obj[field]; ok {
			s, isStr := cur.(string)
			if !isStr || strings.TrimSpace(s) != "" {
				continue // the model made a choice, or this is not our field
			}
		}
		if !b.single && field != "whatsapp" && field != "phone" {
			// Several services and no choice made: let billing answer for the
			// primary one, or let the model ask which. Guessing here would
			// quietly answer about the wrong line.
			continue
		}
		obj[field] = want
		changed = true
	}
	if !changed {
		return args
	}
	out, err := json.Marshal(obj)
	if err != nil {
		return args
	}
	return json.RawMessage(out)
}

var (
	// reFencedBlock matches a markdown code fence, where a model most often
	// dumps the tool output it was told not to show.
	reFencedBlock = regexp.MustCompile("(?s)```.*?```")
	// reInlineJSON matches a small JSON-ish object left inline in the prose.
	reInlineJSON = regexp.MustCompile(`(?s)\{[^{}]*"[^{}]*\}`)
	// reBlankRun and reSpaceRun collapse the holes the two above leave behind.
	reBlankRun = regexp.MustCompile(`\n{3,}`)
	reSpaceRun = regexp.MustCompile(`[ \t]{2,}`)
)

// cleanReply is the last gate before WhatsApp. The system prompt already tells
// the model not to leak tool output, but a prompt is a request, not a
// guarantee, and a customer must never see raw JSON or a tool name. Anything
// that still looks like machinery is stripped; if nothing readable survives,
// the caller gets the plain fallback sentence instead.
func cleanReply(s string) string {
	s = strings.TrimSpace(s)
	if s == "" {
		return ""
	}
	cleaned := reFencedBlock.ReplaceAllString(s, " ")
	cleaned = reInlineJSON.ReplaceAllString(cleaned, " ")
	cleaned = reBlankRun.ReplaceAllString(cleaned, "\n\n")
	cleaned = reSpaceRun.ReplaceAllString(cleaned, " ")
	cleaned = strings.TrimSpace(cleaned)
	if cleaned == "" {
		return fallbackReply
	}
	// A leaked tool name is a sign the whole answer is machine talk; do not try
	// to patch it up sentence by sentence.
	lower := strings.ToLower(cleaned)
	for _, name := range leakyToolNames {
		if strings.Contains(lower, name) {
			return fallbackReply
		}
	}
	return cleaned
}

// leakyToolNames are the identifiers that must never reach a customer. They are
// the allow list itself: a denied tool is never executed, so only these can
// appear in a model's answer.
// bersihkanKeluar menyiapkan teks yang akan dikirim ke ORANG LAIN — pelanggan,
// petugas, atau grup — atas suruhan supervisor.
//
// cleanReply tidak bisa dipakai di sini. Ia menjaga jawaban yang sedang
// ditunggu lawan bicara, jadi saat menemukan sesuatu yang mencurigakan ia
// MENGGANTI seluruh teks dengan kalimat cadangan: lebih baik jawaban
// seadanya daripada tidak ada jawaban. Untuk pesan yang dikirim ke orang
// ketiga, pertukarannya terbalik — tidak ada yang sedang menunggu, dan
// kalimat cadangan yang tiba-tiba datang dari perusahaan justru lebih buruk
// daripada tidak ada pesan sama sekali.
//
// Jadi di sini: JSON mentah dibuang diam-diam, tapi nama alat internal
// MEMBATALKAN pengiriman. Percakapan supervisor baru saja membaca daftar
// eskalasi, data pelanggan lain, dan hasil pengecekan mentah; satu nama alat
// yang tersisa di kalimatnya adalah tanda bahwa isi kalimat itu datang dari
// sana, bukan dari supervisor. Yang dibatalkan dilaporkan ke model, supaya ia
// menuliskannya ulang — bukan dikirim setengah jadi dan bukan diam-diam
// diganti.
func bersihkanKeluar(s string) (teks, tolak string) {
	s = strings.TrimSpace(s)
	if s == "" {
		return "", "Isi pesannya masih kosong."
	}
	lower := strings.ToLower(s)
	for _, nama := range leakyToolNames {
		if strings.Contains(lower, nama) {
			return "", "Pesannya memuat istilah internal (\"" + nama + "\"). Tulis ulang sebagai kalimat biasa untuk penerimanya, tanpa menyebut sistem atau nama alat."
		}
	}
	bersih := reFencedBlock.ReplaceAllString(s, " ")
	bersih = reInlineJSON.ReplaceAllString(bersih, " ")
	bersih = reBlankRun.ReplaceAllString(bersih, "\n\n")
	bersih = reSpaceRun.ReplaceAllString(bersih, " ")
	bersih = strings.TrimSpace(bersih)
	if bersih == "" {
		return "", "Setelah data mentahnya dibuang, pesannya tidak menyisakan kalimat apa pun. Tulis ulang sebagai kalimat biasa."
	}
	return bersih, ""
}

// leakyToolNames disusun dari daftar alat yang sesungguhnya, bukan diketik
// ulang.
//
// Dulu ia daftar tangan, dan daftar tangan itu tertinggal: saat alat
// supervisor, pembuat tiket, penghubung, dan alat Google ditambahkan, tidak
// ada yang ingat menambahkan namanya ke sini — jadi lima belas nama alat
// internal bisa ikut terkirim ke pelanggan di dalam teks jawaban. Menyusunnya
// dari sumbernya membuat alat yang ditambahkan nanti ikut terlindungi tanpa
// ada yang harus ingat.
var leakyToolNames = func() []string {
	set := map[string]bool{
		// Nama yang tidak dimiliki daftar mana pun: alat semu yang hanya ada
		// di prompt, dan dua kata yang menandai mesin tool-call itu sendiri.
		"verifikasi_pelanggan": true, "ubah_wifi": true,
		escalateToolName: true,
		// Alat lokal: pelanggan yang diberi tahu bot "mencari di
		// cari_riwayat" sedang diperlihatkan mesinnya.
		historyToolName: true, consultToolName: true,
		"tool_call": true, "tool_calls": true,
	}
	tambah := func(names ...string) {
		for _, n := range names {
			if n = strings.TrimSpace(n); n != "" {
				set[n] = true
			}
		}
	}
	tambah(billing.AllowedToolNames()...)
	tambah(billing.SupervisorToolNames()...)
	tambah(billing.OwnerToolNames()...)
	for _, peran := range []string{billing.RoleTechnician, billing.RoleHelpdesk, billing.RoleSales, billing.RoleAdminStaf} {
		tambah(billing.StaffToolNames(peran)...)
	}
	for n := range supervisorToolNames {
		tambah(n)
	}
	for n := range googleToolNames {
		tambah(n)
	}
	tambah(remoteModemToolName)

	out := make([]string, 0, len(set))
	for n := range set {
		out = append(out, n)
	}
	sort.Strings(out)
	return out
}()

// namaAlatTerbaca mengubah nama alat menjadi sesuatu yang berarti bagi
// operator yang menonton ruang kantor. Nama alat adalah istilah teknis
// internal; "status_koneksi_pelanggan" tidak memberi tahu apa-apa kepada
// orang yang hanya ingin tahu agennya sedang apa.
func namaAlatTerbaca(name string) string {
	switch name {
	case "cek_pelanggan", "get_customer":
		return "data pelanggan"
	case "status_koneksi_pelanggan", "status_koneksi_saya":
		return "status koneksi"
	case "lokasi_pelanggan":
		return "lokasi pelanggan"
	case "foto_pelanggan":
		return "foto lapangan"
	case "cek_coverage":
		return "jangkauan ODP"
	case "putus_sesi_pelanggan", "putus_sesi_saya":
		return "pemutusan sesi"
	case "tagihan_saya":
		return "tagihan"
	case "riwayat_pembayaran":
		return "riwayat pembayaran"
	case "link_pembayaran":
		return "tautan pembayaran"
	case "tiket_saya", "tiket_petugas":
		return "tiket"
	case "list_packages":
		return "katalog paket"
	case "link_pendaftaran":
		return "link pendaftaran"
	case "status_pendaftaran":
		return "status pendaftaran"
	case "kontrak_saya", "kontrak_pelanggan":
		return "kontrak pelanggan"
	case "stats_tickets":
		return "rekap tiket"
	case "mikrotik_status":
		return "perangkat MikroTik"
	case "list_olts":
		return "perangkat OLT"
	case buatTiketToolName:
		return "pembuatan tiket"
	case jadwalBacaToolName:
		return "jadwal kunjungan"
	case jadwalBuatToolName:
		return "penjadwalan kunjungan"
	case sheetBacaToolName:
		return "buku catatan tim"
	case sheetTulisToolName:
		return "pencatatan"
	case "verifikasi_pelanggan":
		return "verifikasi pelanggan"
	case escalateToolName:
		return "eskalasi ke supervisor"
	case remoteModemToolName:
		return "modem pelanggan"
	}
	// Nama yang belum dipetakan tetap bisa dibaca: garis bawah jadi spasi.
	return strings.ReplaceAll(name, "_", " ")
}

// hasilAlatTerbaca membaca hasil satu alat dan mengubahnya menjadi satu
// kalimat pendek tentang APA YANG DITEMUKAN, bukan apa yang dijalankan.
//
// "sedang memeriksa status koneksi" dan "koneksi pelanggan normal" adalah dua
// hal berbeda, dan yang kedua itulah yang ingin dibaca operator saat melirik
// ruang kantor. Hanya alat yang hasilnya bisa disimpulkan dalam satu kalimat
// yang dipetakan; sisanya mengembalikan string kosong dan tidak melaporkan
// apa-apa, karena menebak isi jawaban lebih buruk daripada diam.
func hasilAlatTerbaca(name, content string) string {
	if content == "" || content == toolFailureResult {
		return ""
	}
	var out map[string]any
	if err := json.Unmarshal([]byte(content), &out); err != nil {
		return ""
	}
	if pesan, ok := out["error"].(string); ok && strings.TrimSpace(pesan) != "" {
		return "pemeriksaan gagal"
	}
	teks := func(induk, anak string) string {
		m, _ := out[induk].(map[string]any)
		if m == nil {
			return ""
		}
		v, _ := m[anak].(string)
		return strings.ToLower(strings.TrimSpace(v))
	}
	switch name {
	case "status_koneksi_pelanggan", "status_koneksi_saya":
		radius, onu := teks("radius", "status"), teks("onu", "status")
		switch {
		case radius == "online" && (onu == "" || onu == "online"):
			return "koneksi pelanggan normal"
		case radius == "online":
			return "sesi online tapi ONU " + onu
		case radius != "":
			return "koneksi pelanggan putus"
		}
		return "status koneksi terbaca"
	case "putus_sesi_pelanggan", "putus_sesi_saya":
		return "sesi pelanggan direset"
	case remoteModemToolName:
		return "selesai cek modem pelanggan"
	case "cek_coverage":
		return "jangkauan ODP terbaca"
	case "tiket_petugas", "tiket_saya":
		return "daftar tiket terbaca"
	case "status_pendaftaran":
		if ada, ok := out["ditemukan"].(bool); ok && !ada {
			return "belum ada pendaftaran"
		}
		if tahap, _ := out["tahap"].(string); strings.TrimSpace(tahap) != "" {
			return "pendaftaran: " + clampRunes(strings.TrimSpace(tahap), 40)
		}
		return "status pendaftaran terbaca"
	case "kontrak_saya", "kontrak_pelanggan":
		if ada, ok := out["ada_kontrak"].(bool); ok && !ada {
			return "belum ada kontrak"
		}
		if label, _ := out["status_label"].(string); strings.TrimSpace(label) != "" {
			return "kontrak: " + clampRunes(strings.TrimSpace(label), 40)
		}
		return "kontrak terbaca"
	case jadwalBacaToolName:
		if n, ok := out["jumlah"].(float64); ok && n == 0 {
			return "tidak ada jadwal"
		}
		return "jadwal terbaca"
	case jadwalBuatToolName:
		if judul, _ := out["judul"].(string); strings.TrimSpace(judul) != "" {
			return "jadwal dibuat: " + clampRunes(strings.TrimSpace(judul), 40)
		}
		return "jadwal dibuat"
	case sheetTulisToolName:
		return "satu baris dicatat"
	case buatTiketToolName:
		// Nomor tiketnya ikut, karena itu satu-satunya hal yang dicari
		// operator saat melirik ruangan: tiketnya jadi atau tidak.
		if no, _ := out["tiket"].(string); strings.TrimSpace(no) != "" {
			return "tiket " + strings.TrimSpace(no) + " dibuat"
		}
		if _, ada := out["pilih_salah_satu"]; ada {
			return "pelanggan tiket belum pasti"
		}
		return "tiket belum dibuat"
	}
	return ""
}
