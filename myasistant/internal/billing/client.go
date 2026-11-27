// Package billing is the narrow machine gateway between MyAsistant and the
// MyPandawa billing application.
//
// MyAsistant deliberately owns no business logic about customers, invoices,
// RADIUS or MikroTik: billing stays the single source of truth. This client
// only forwards calls to the AI tool catalogue billing already exposes
// (app/Services/AiAssistantTools.php) and hands the answers back to the model.
//
// Two safety properties are load-bearing and are enforced here rather than
// trusted from the other side:
//
//   - the allow list. Billing's catalogue also contains tools that can read
//     source files, run SQL or reconfigure an OLT. A customer-facing WhatsApp
//     bot must never reach those, so the deny decision is made locally, before
//     any network call.
//   - the result size. A tool answering with thousands of rows would blow up
//     the next prompt (and its cost), so every result is cut to a fixed budget.
package billing

import (
	"bytes"
	"context"
	"encoding/json"
	"errors"
	"fmt"
	"io"
	"log/slog"
	"net/http"
	"sort"
	"strconv"
	"strings"
	"sync"
	"time"
	"unicode/utf8"

	"github.com/ragil/myasistant/internal/ai"
)

const (
	// DefaultTimeout is the per-request budget. Billing runs local SQL, so a
	// healthy call is fast; 20s only covers a loaded server, never a hang.
	DefaultTimeout = 20 * time.Second

	// MaxResultChars caps a single tool result. Anything longer is cut on a
	// rune boundary and marked, so the model sees that data is missing instead
	// of silently reasoning over half a row.
	MaxResultChars = 8000

	maxErrBody  = 400
	maxReadBody = 4 << 20
)

// allowedTools is the complete set a customer-facing bot may call. It is a
// hard-coded allow list, not a filter over what billing offers: if billing ever
// starts advertising a dangerous tool (run_sql, read_code_file, olt_send_cli,
// generate_chart …) it is refused here anyway. Adding a name to this map is a
// deliberate, reviewable act.
// It mirrors the gateway's own ALLOWED_TOOLS (docs/integrasi-myasistant.md):
// every entry is scoped to the sender's own account. The company-wide reports
// (search_customers, search_invoices, unpaid_aging, outstanding_summary,
// mikrotik_status, stats_tickets) are deliberately absent — billing answers 403
// for them, and a customer-facing bot has no business reading them anyway.
var allowedTools = map[string]bool{
	"get_customer":        true, // identitas, paket, status layanan + 5 invoice terakhir
	"tagihan_saya":        true, // tunggakan + daftar invoice belum lunas
	"riwayat_pembayaran":  true, // invoice yang sudah lunas
	"link_pembayaran":     true, // link bayar online untuk invoice sendiri
	"tiket_saya":          true, // tiket/laporan gangguan milik pengirim
	"status_koneksi_saya": true, // sesi PPPoE di RADIUS + status ONU milik pengirim
	"putus_sesi_saya":     true, // putus sesi PPPoE sendiri agar modem tersambung ulang (billing minta konfirmasi + jeda)
	"list_packages":       true, // katalog paket, bukan data pelanggan
	// kontrak_saya: kontrak digital milik pengirim (status, nomor, tanggal
	// tanda tangan, link tanda tangan atau PDF). Billing hanya menawarkannya
	// selama fitur Kontrak aktif; selama tidak, nama ini tidak pernah muncul
	// di katalog dan izinnya di sini tidak membuka apa pun.
	"kontrak_saya": true,
	// Dua alat calon pelanggan. Berbeda dari semua alat di atas, keduanya
	// boleh dipanggil nomor yang BELUM pelanggan (lihat publicTools di paket
	// bot): link_pendaftaran hanya link formulir + katalog paket, dan
	// status_pendaftaran dibatasi billing ke pendaftaran atas nomor
	// X-Pengirim sendiri — argumen model diabaikan di sana.
	"link_pendaftaran":   true,
	"status_pendaftaran": true,
}

// supervisorTools is the fleet-wide set an operational supervisor may reach.
// Read-only but for buat_tiket, whose comment below explains itself.
// It is a second list rather than an addition to the first,
// because the two are governed by different things: allowedTools is what a
// paying customer may learn about their own account, and this is what a member
// of staff may learn about the network.
//
// Everything here is a database read in the billing app. The tools that drive
// hardware (olt_register_ont, olt_send_cli) and the ones that read company
// finances (outstanding_summary, unpaid_aging) are deliberately absent: a
// WhatsApp conversation is the wrong place to provision an ONU, and a
// supervisor's phone is the wrong place for the company's receivables. Both
// stay in the dashboard, where there is a person and an audit trail.
var supervisorTools = map[string]bool{
	"mikrotik_status": true, // perangkat MikroTik: aktif, terakhir terhubung
	"list_olts":       true, // perangkat OLT: nama, host, status
	"stats_tickets":   true, // jumlah tiket per status dan per jenis
	// cek_coverage: jangkauan satu titik — ODP terdekat, pelanggan terdekat
	// beserta redamannya, dan kesimpulan tercover atau tidak. Ada di sini
	// karena supervisor adalah peran paling senior, dan janggal kalau admin
	// kantor serta sales bisa menjawab "lokasi ini bisa dipasang tidak"
	// sementara atasannya tidak. Satu nomor yang terdaftar sebagai supervisor
	// DAN pelanggan selalu dilayani sebagai supervisor, jadi tanpa ini orang
	// itu kehilangan jawabannya sama sekali.
	"cek_coverage": true,
	// buat_tiket adalah SATU-SATUNYA alat tulis di daftar ini, dan satu-satunya
	// yang memakai argumen. Ia ada karena arahan supervisor yang paling sering
	// muncul saat bot menyerah bukan "balas pelanggannya", tapi "jadwalkan
	// kunjungan": tanpa alat ini supervisor harus membuka dashboard untuk satu
	// tiket, dan tiketnya sering tidak pernah dibuat.
	//
	// Yang menahannya ada tiga, dan ketiganya di luar model: saklar billing
	// (`tiket_supervisor`, mati secara bawaan), saklar aplikasi ini
	// (`supervisor.buat_tiket`, juga mati secara bawaan), dan billing sendiri
	// menolak membuat tiket untuk pelanggan yang tidak ditemukan atau yang
	// nomornya cocok ke lebih dari satu pelanggan. Tiket yang menempel ke
	// pelanggan salah mengirim teknisi ke rumah orang lain.
	"buat_tiket": true,
}

// technicianTools are the field-staff tools billing exposes under the
// "teknisi" role. Every one of them is a read about ONE customer the
// technician names (id or registered number), or a coverage check around a
// point; there is no free search and no finance.
var technicianTools = map[string]bool{
	"cek_pelanggan":            true,
	"status_koneksi_pelanggan": true,
	"lokasi_pelanggan":         true,
	"foto_pelanggan":           true,
	"cek_coverage":             true,
	"putus_sesi_pelanggan":     true, // satu-satunya alat tulis: putus sesi PPPoE pelanggan yang disebut
	// tiket_petugas: tiket yang ditugaskan ke nomor pengirim sendiri. Billing
	// yang menentukan "milik siapa" dari X-Pengirim, bukan dari argumen model,
	// jadi satu petugas tidak bisa membaca tiket petugas lain dengan menyebut
	// nama orang itu. Alat ini belum ada di gerbang billing saat baris ini
	// ditulis; selama belum ada, ia tidak muncul di katalog dan model tidak
	// pernah melihatnya. Lihat docs/PROMPT-UNTUK-BILLING-TIKET-PETUGAS.md.
	"tiket_petugas": true,
}

// helpdeskTools adalah set untuk staf yang menerima keluhan masuk. Sama
// dengan teknisi dikurangi foto lapangan: helpdesk tidak berdiri di lokasi,
// jadi foto rumah dan foto pemasangan pelanggan tidak punya kegunaan di
// percakapan mereka, sementara itu justru data yang paling tidak enak kalau
// bocor. Memutus sesi tetap ada karena itu tindakan pemulihan pertama yang
// paling sering mereka perlukan, dan billing menahannya dengan konfirmasi.
var helpdeskTools = map[string]bool{
	"cek_pelanggan":            true,
	"status_koneksi_pelanggan": true,
	"lokasi_pelanggan":         true,
	"cek_coverage":             true,
	"putus_sesi_pelanggan":     true,
	"tiket_petugas":            true,
	// kontrak_pelanggan: kontrak digital pelanggan yang disebut. Helpdesk
	// yang paling sering ditanya "kontrak saya mana?". Billing menawarkannya
	// hanya selama fitur Kontrak aktif.
	"kontrak_pelanggan": true,
}

// salesTools sengaja sempit. Pekerjaan sales adalah calon pelanggan, bukan
// pelanggan yang sudah jalan: jangkauan di satu titik dan katalog paket sudah
// menjawab hampir semua pertanyaan mereka. Data teknis, lokasi, foto, dan
// status koneksi pelanggan yang sudah berlangganan TIDAK diberikan di sini,
// karena tidak ada pertanyaan sales yang membutuhkannya dan setiap satu
// tambahan adalah satu jalan kebocoran baru.
var salesTools = map[string]bool{
	"cek_coverage":  true,
	"list_packages": true,
	"tiket_petugas": true,
}

// adminTools adalah gabungan pandangan lapangan dan pandangan jaringan untuk
// staf kantor yang mengoordinasi keduanya.
//
// Yang tetap TIDAK ada, dan bukan karena terlupa: keuangan perusahaan
// (search_invoices, unpaid_aging, outstanding_summary), pencarian pelanggan
// bebas (search_customers), dan apa pun yang menulis ke perangkat
// (olt_register_ont, olt_send_cli). Tiga-tiganya tetap di dashboard, tempat
// ada orang yang bisa dimintai pertanggungjawaban dan ada jejak auditnya.
var adminTools = map[string]bool{
	"cek_pelanggan":            true,
	"status_koneksi_pelanggan": true,
	"lokasi_pelanggan":         true,
	"foto_pelanggan":           true,
	"cek_coverage":             true,
	"putus_sesi_pelanggan":     true,
	"tiket_petugas":            true,
	"mikrotik_status":          true,
	"list_olts":                true,
	"stats_tickets":            true,
	"kontrak_pelanggan":        true, // kontrak digital pelanggan yang disebut (selama fitur Kontrak aktif)
}

// StaffTools memilih daftar izin untuk satu peran petugas.
//
// Peran yang tidak dikenal mendapat daftar teknisi, yang paling sempit di
// antara peran lapangan — bukan daftar admin. Nilai peran yang rusak di
// database tidak boleh berubah menjadi kenaikan hak akses.
func StaffTools(role string) map[string]bool {
	switch strings.ToLower(strings.TrimSpace(role)) {
	case RoleSales:
		return salesTools
	case RoleAdminStaf:
		return adminTools
	case RoleHelpdesk:
		return helpdeskTools
	}
	return technicianTools
}

// StaffTool melaporkan apakah satu alat boleh dipanggil untuk peran ini.
func StaffTool(role, name string) bool {
	return StaffTools(role)[strings.TrimSpace(name)]
}

// AnyStaffTool melaporkan apakah nama ini milik salah satu peran petugas mana
// pun. Dipakai pengarah alat untuk menangkap nama petugas lebih dulu, supaya
// tidak jatuh ke jalur pelanggan; izin untuk peran yang sedang bicara tetap
// diperiksa setelahnya dengan StaffTool.
func AnyStaffTool(name string) bool {
	n := strings.TrimSpace(name)
	return technicianTools[n] || helpdeskTools[n] || salesTools[n] || adminTools[n]
}

// StaffFieldRole melaporkan apakah peran ini bertugas di lapangan, yaitu boleh
// masuk ke modem pelanggan dari jarak jauh. Sales dan helpdesk tidak: mereka
// tidak berdiri di depan perangkatnya, dan membaca konfigurasi modem orang
// bukan bagian pekerjaan mereka.
func StaffFieldRole(role string) bool {
	switch NormalizeStaffRole(role) {
	case RoleTechnician, RoleAdminStaf:
		return true
	}
	return false
}

// StaffToolNames mendaftar set itu, untuk halaman pengaturan dan prompt.
func StaffToolNames(role string) []string {
	m := StaffTools(role)
	out := make([]string, 0, len(m))
	for n := range m {
		out = append(out, n)
	}
	sort.Strings(out)
	return out
}

// TechnicianTool reports whether a tool name may be called for a technician.
func TechnicianTool(name string) bool { return technicianTools[strings.TrimSpace(name)] }

// TechnicianToolNames lists that set.
func TechnicianToolNames() []string {
	out := make([]string, 0, len(technicianTools))
	for n := range technicianTools {
		out = append(out, n)
	}
	sort.Strings(out)
	return out
}

// Roles billing recognises in X-Peran.
//
// RoleAdminStaf memakai nilai "admin" di protokol, tapi namanya di Go dibuat
// berbeda supaya tidak tertukar dengan store.RoleAdmin, yang peran login
// dashboard dan sama sekali bukan hal yang sama.
const (
	RoleSupervisor = "supervisor"
	RoleTechnician = "teknisi"
	RoleSales      = "sales"
	RoleAdminStaf  = "admin"
	RoleHelpdesk   = "helpdesk"
	// RoleOwner adalah pemilik usaha: ringkasan bisnis, tunggakan, kondisi
	// jaringan, dan analitik SEMUA perusahaan, baca-saja. Sengaja tidak lewat
	// NormalizeStaffRole — owner bukan petugas, dan nilai peran petugas yang
	// rusak tidak boleh pernah berubah menjadi owner.
	RoleOwner = "owner"
)

// ownerTools adalah alat billing untuk peran owner. Keempatnya MEMBACA; tidak
// ada satu pun alat tulis, dan itu keputusan, bukan kelalaian: owner yang
// ingin mengubah sesuatu punya dashboard billing, tempat ada jejak auditnya.
// Gerbang billing memegang salinannya sendiri beserta saklar `owner`.
var ownerTools = map[string]bool{
	"ringkasan_bisnis":  true, // pemasukan, tagihan terbit, tunggakan, pelanggan, tiket per periode
	"tunggakan_teratas": true, // pelanggan dengan tunggakan terbesar
	"kondisi_jaringan":  true, // ringkasan MikroTik + OLT + tiket
	"analitik_bisnis":   true, // risiko churn + proyeksi pendapatan
}

// OwnerTool melaporkan apakah satu alat boleh dipanggil atas nama owner.
func OwnerTool(name string) bool { return ownerTools[strings.TrimSpace(name)] }

// OwnerToolNames mendaftar set itu, untuk halaman pengaturan dan uji.
func OwnerToolNames() []string {
	out := make([]string, 0, len(ownerTools))
	for n := range ownerTools {
		out = append(out, n)
	}
	sort.Strings(out)
	return out
}

// supervisorWriteTools adalah bagian dari daftar supervisor yang MENULIS ke
// billing. Dipisah sebagai daftar tersendiri supaya aturan "alat supervisor
// itu bacaan" tetap bisa dinyatakan di uji: yang di sini dikecualikan dengan
// sengaja, bukan karena terlewat.
//
// Alat tulis TIDAK diwariskan ke peran admin staf. Gerbang billing pun hanya
// mengenalinya untuk peran supervisor, jadi menaruhnya di daftar admin hanya
// akan menawarkan alat yang pasti ditolak di seberang.
var supervisorWriteTools = map[string]bool{
	"buat_tiket": true,
}

// SupervisorWriteTool melaporkan apakah alat supervisor ini menulis.
func SupervisorWriteTool(name string) bool {
	return supervisorWriteTools[strings.TrimSpace(name)]
}

// SupervisorTool reports whether a tool name may be called on behalf of a
// supervisor. The billing gateway enforces its own copy of this list; this one
// exists so a model's invented tool name never leaves the building.
func SupervisorTool(name string) bool { return supervisorTools[strings.TrimSpace(name)] }

// SupervisorToolNames lists that set, for the settings page and the prompt.
func SupervisorToolNames() []string {
	out := make([]string, 0, len(supervisorTools))
	for n := range supervisorTools {
		out = append(out, n)
	}
	sort.Strings(out)
	return out
}

// AllowedTool reports whether a tool name may be called from the customer bot.
// Exported so the HTTP layer can show operators the same list the bot enforces.
func AllowedTool(name string) bool {
	return allowedTools[strings.TrimSpace(name)]
}

// AllowedToolNames lists the customer set. Dipakai penyaring balasan di paket
// bot untuk menyusun daftar nama yang tidak boleh bocor ke teks jawaban —
// daftar itu harus diturunkan dari sumber ini, bukan diketik ulang, karena
// daftar yang diketik ulang akan tertinggal tanpa ada yang menyadarinya.
func AllowedToolNames() []string {
	out := make([]string, 0, len(allowedTools))
	for n := range allowedTools {
		out = append(out, n)
	}
	sort.Strings(out)
	return out
}

// Config is the runtime configuration of a Client; it mirrors the settings keys
// billing.base_url, billing.service_key and billing.timeout. It is the state a
// Client guards behind its lock, so the three values always change together.
type Config struct {
	BaseURL    string
	ServiceKey string
	Timeout    time.Duration
}

// KodeNotOwned is the gateway's code for "that customer id does not belong to
// the number that is chatting". It is a decision, not a fault, and the bot
// answers it by offering to verify the account rather than by refusing.
const KodeNotOwned = "bukan_milik_pengirim"

// Customer is the slice of a billing customer the bot needs to greet someone by
// name and answer "is my line up?" without a tool call. It is intentionally
// small: anything richer should go through a tool so billing keeps control of
// what leaves its database.
type Customer struct {
	ID            int64  `json:"id"`
	Company       string `json:"company"`
	CustomerID    string `json:"customer_id"`
	Name          string `json:"name"`
	WhatsApp      string `json:"whatsapp"`
	Status        string `json:"status"`
	ServiceStatus string `json:"service_status"`
	Package       string `json:"package"`
	Address       string `json:"address"`
	// Zone, ODP and OLT are the names billing gives the place this customer
	// is served from (its `zones`, `odps` and `olt_devices` tables). They are
	// what an area maintenance is matched against, by exact name, so the
	// list offered to the operator comes from the same source (Client.Areas).
	Zone   string `json:"zone"`
	ZoneID int64  `json:"zone_id"`
	ODP    string `json:"odp"`
	ODPID  int64  `json:"odp_id"`
	OLT    string `json:"olt"`
	OLTID  int64  `json:"olt_id"`
	// Verifikasi is how billing knows this number: "nomor_terdaftar" when the
	// number is stored on the account itself, "id_pelanggan" or "nomor_hp"
	// when the sender proved it once. All count as verified, but only the
	// first one lasts: a proof the sender typed expires, the number on the
	// account does not.
	Verifikasi string `json:"verifikasi"`
}

// How billing recognised a number, as reported in Customer.Verifikasi.
const (
	// VerifRegistered is the number written on the account itself. The
	// strongest signal WhatsApp offers — the message came from that number —
	// so a binding made this way never expires and is never re-checked.
	VerifRegistered = "nomor_terdaftar"
	// VerifCustomerID and VerifPhone are proofs the sender typed once. Billing
	// grants them a window, and when it runs out the sender must prove again.
	VerifCustomerID = "id_pelanggan"
	VerifPhone      = "nomor_hp"
)

// Verification answers the only two questions the bot has about a binding: may
// this number still be served, and how long is left before it has to identify
// itself again. Both answers come from the same pair of facts — how billing
// recognised the number, and until when — so they live in one value instead of
// being re-derived (and disagreed about) at each call site.
type Verification struct {
	// Method is Customer.Verifikasi; an empty one is treated as permanent,
	// because an unknown method is no reason to throw a customer out.
	Method string
	// Until is the end of the window. The zero time means there is none.
	Until time.Time
}

// Permanent reports a binding that never runs out: a registered number, or an
// answer that carried no expiry at all.
func (v Verification) Permanent() bool {
	return v.Method == VerifRegistered || v.Until.IsZero()
}

// ValidAt reports whether the binding may still be served at t.
func (v Verification) ValidAt(t time.Time) bool {
	if v.Permanent() {
		return true
	}
	return v.Until.After(t)
}

// RemainingAt says how much of the window is left at t. ok is false when there
// is nothing to count down — then there is no warning to give either. A window
// that has already run out reports zero, not a negative duration.
func (v Verification) RemainingAt(t time.Time) (d time.Duration, ok bool) {
	if v.Permanent() {
		return 0, false
	}
	if left := v.Until.Sub(t); left > 0 {
		return left, true
	}
	return 0, true
}

// ParseUntil reads the RFC3339 expiry billing sends (it carries its own
// offset). Anything missing or unreadable means "no known expiry": refusing a
// customer because a timestamp could not be parsed would be the worst possible
// reading of a field whose absence already means "never expires".
func ParseUntil(iso string) time.Time {
	iso = strings.TrimSpace(iso)
	if iso == "" || iso == "null" {
		return time.Time{}
	}
	t, err := time.Parse(time.RFC3339, iso)
	if err != nil {
		return time.Time{}
	}
	return t
}

// Summary renders the customer as one short Indonesian line for the system
// prompt. Keeping the formatting here means the bot never has to invent its own
// wording for the same facts.
func (c *Customer) Summary() string {
	if c == nil {
		return ""
	}
	var sb strings.Builder
	sb.WriteString("Nama: " + strings.TrimSpace(c.Name))
	if c.CustomerID != "" {
		sb.WriteString(" | ID pelanggan: " + c.CustomerID)
	}
	if c.Package != "" {
		sb.WriteString(" | Paket: " + c.Package)
	}
	if c.Status != "" {
		sb.WriteString(" | Status: " + c.Status)
	}
	if c.ServiceStatus != "" {
		sb.WriteString(" | Status layanan: " + c.ServiceStatus)
	}
	if c.Address != "" {
		sb.WriteString(" | Alamat: " + c.Address)
	}
	return sb.String()
}

// Lookup is the answer to "whose number is this?". A sender may hold more than
// one service (a home line and an office line, possibly in different companies),
// which is why the gateway returns a list and the bot must be able to ask which
// one the question is about instead of guessing.
type Lookup struct {
	Phone     string     `json:"whatsapp"`
	Count     int        `json:"count"`
	Verified  bool       `json:"terverifikasi"`
	Customers []Customer `json:"pelanggan"`
	Message   string     `json:"message"`

	// Until and UntilISO are the end of the verification window, as billing
	// counts it: not a fresh hour on every lookup, the real remaining expiry.
	// Both are empty when the number is registered on the account, which never
	// expires. UntilISO is the one that is parsed — it carries its offset,
	// Until is the human-readable twin billing also sends.
	Until    string `json:"berlaku_sampai"`
	UntilISO string `json:"berlaku_sampai_iso"`
}

// Verification turns the answer into the binding it implies.
func (l *Lookup) Verification() Verification {
	if l == nil {
		return Verification{}
	}
	v := Verification{Until: ParseUntil(l.UntilISO)}
	if p := l.Primary(); p != nil {
		v.Method = strings.TrimSpace(p.Verifikasi)
	}
	return v
}

// Primary returns the service to assume when the customer has not said which
// one they mean, or nil when the number belongs to nobody.
func (l *Lookup) Primary() *Customer {
	if l == nil || len(l.Customers) == 0 {
		return nil
	}
	return &l.Customers[0]
}

// Summary renders every service the sender owns, one per line. With a single
// service it is exactly Customer.Summary, so the common case stays short.
func (l *Lookup) Summary() string {
	if l == nil || len(l.Customers) == 0 {
		return ""
	}
	if len(l.Customers) == 1 {
		return l.Customers[0].Summary()
	}
	var sb strings.Builder
	sb.WriteString("Nomor ini punya " + strconv.Itoa(len(l.Customers)) + " layanan terdaftar:")
	for i := range l.Customers {
		sb.WriteString("\n" + strconv.Itoa(i+1) + ". " + l.Customers[i].Summary())
	}
	return sb.String()
}

// Client calls the billing gateway. It is safe for concurrent use and can be
// reconfigured while requests are in flight, because operators change the base
// URL and the service key from the settings page at runtime — the same contract
// the AI client already honours.
type Client struct {
	mu  sync.RWMutex
	cfg Config

	http *http.Client
	log  *slog.Logger

	deniedMu  sync.Mutex
	deniedLog map[string]bool // tool name -> already logged, so a looping model logs once
}

// New builds a client. An empty base URL or service key simply leaves it not
// Ready, which switches the whole integration off rather than failing. The log
// may be nil.
func New(baseURL, serviceKey string, log *slog.Logger) *Client {
	if log == nil {
		log = slog.Default()
	}
	return &Client{
		cfg: Config{
			BaseURL:    normalizeBase(baseURL),
			ServiceKey: strings.TrimSpace(serviceKey),
			Timeout:    DefaultTimeout,
		},
		http:      &http.Client{Timeout: DefaultTimeout},
		log:       log,
		deniedLog: map[string]bool{},
	}
}

func normalizeBase(u string) string {
	return strings.TrimRight(strings.TrimSpace(u), "/")
}

// Configure swaps the base URL and service key at runtime, after the settings
// page saves them.
func (c *Client) Configure(baseURL, serviceKey string) {
	c.mu.Lock()
	defer c.mu.Unlock()
	c.cfg.BaseURL = normalizeBase(baseURL)
	c.cfg.ServiceKey = strings.TrimSpace(serviceKey)
}

// SetTimeout applies the billing.timeout setting. A non-positive duration
// restores the default rather than disabling the timeout, because an unbounded
// request would pin a WhatsApp reply goroutine forever.
func (c *Client) SetTimeout(d time.Duration) {
	if d <= 0 {
		d = DefaultTimeout
	}
	c.mu.Lock()
	defer c.mu.Unlock()
	c.cfg.Timeout = d
	c.http.Timeout = d
}

// Config returns the current base URL and whether a service key is set. The key
// itself is never returned: it must not leak into the settings API response.
func (c *Client) Config() (baseURL string, keySet bool) {
	c.mu.RLock()
	defer c.mu.RUnlock()
	return c.cfg.BaseURL, c.cfg.ServiceKey != ""
}

// Ready reports whether the integration is usable at all. Everything else in
// the bot checks this first and falls back to a plain AI reply when it is false.
func (c *Client) Ready() bool {
	c.mu.RLock()
	defer c.mu.RUnlock()
	return c.cfg.BaseURL != "" && c.cfg.ServiceKey != ""
}

func (c *Client) snapshot() (base, key string, timeout time.Duration) {
	c.mu.RLock()
	defer c.mu.RUnlock()
	return c.cfg.BaseURL, c.cfg.ServiceKey, c.cfg.Timeout
}

// do performs one request with a single retry. Billing is usually on the same
// network, so a failure is either transient (dropped connection, restarting
// php-fpm, 5xx) and worth exactly one more try, or permanent and not worth
// hammering while a customer waits.
func (c *Client) do(ctx context.Context, method, path string, payload []byte) ([]byte, int, error) {
	return c.doWith(ctx, method, path, payload, nil)
}

// doWith is do plus request headers. The only caller that needs them is
// tools/execute, which must name the sender so billing can scope the tool to
// that customer's own data.
func (c *Client) doWith(ctx context.Context, method, path string, payload []byte, extra map[string]string) ([]byte, int, error) {
	return c.doAttempts(ctx, method, path, payload, extra, 2)
}

// doOnce never retries. It is for a request the server counts: replaying a
// verification attempt whose answer was lost would burn two of the customer's
// five tries and lock them out early.
func (c *Client) doOnce(ctx context.Context, method, path string, payload []byte) ([]byte, int, error) {
	return c.doAttempts(ctx, method, path, payload, nil, 1)
}

func (c *Client) doAttempts(ctx context.Context, method, path string, payload []byte, extra map[string]string, attempts int) ([]byte, int, error) {
	base, key, timeout := c.snapshot()
	if base == "" {
		return nil, 0, errors.New("billing: URL billing belum diatur")
	}
	if key == "" {
		return nil, 0, errors.New("billing: kunci layanan belum diatur")
	}

	var lastErr error
	for attempt := 0; attempt < attempts; attempt++ {
		if attempt > 0 {
			select {
			case <-ctx.Done():
				return nil, 0, ctx.Err()
			case <-time.After(400 * time.Millisecond):
			}
		}
		reqCtx, cancel := context.WithTimeout(ctx, timeout)
		var body io.Reader
		if payload != nil {
			body = bytes.NewReader(payload)
		}
		req, err := http.NewRequestWithContext(reqCtx, method, base+path, body)
		if err != nil {
			cancel()
			return nil, 0, err
		}
		req.Header.Set("X-Service-Key", key)
		req.Header.Set("Accept", "application/json")
		req.Header.Set("User-Agent", "MyAsistant")
		if payload != nil {
			req.Header.Set("Content-Type", "application/json")
		}
		for k, v := range extra {
			if v != "" {
				req.Header.Set(k, v)
			}
		}

		resp, err := c.http.Do(req)
		if err != nil {
			cancel()
			if ctx.Err() != nil {
				return nil, 0, ctx.Err()
			}
			lastErr = fmt.Errorf("billing: %s gagal dihubungi: %w", path, err)
			c.log.Warn("billing request failed", "path", path, "attempt", attempt+1, "err", err)
			continue
		}
		data, rerr := io.ReadAll(io.LimitReader(resp.Body, maxReadBody))
		resp.Body.Close()
		cancel()
		if rerr != nil {
			lastErr = fmt.Errorf("billing: gagal membaca jawaban %s: %w", path, rerr)
			continue
		}
		if resp.StatusCode >= 200 && resp.StatusCode < 300 {
			return data, resp.StatusCode, nil
		}
		snippet := strings.TrimSpace(string(data))
		if len(snippet) > maxErrBody {
			snippet = snippet[:maxErrBody]
		}
		lastErr = fmt.Errorf("billing: HTTP %d dari %s: %s", resp.StatusCode, path, snippet)
		if resp.StatusCode >= 500 {
			c.log.Warn("billing server error", "path", path, "status", resp.StatusCode, "attempt", attempt+1)
			continue
		}
		return data, resp.StatusCode, lastErr
	}
	return nil, 0, lastErr
}

// Ping checks that billing answers and accepts the service key. Used by the
// settings page's "Tes koneksi" button.
// AreaOf is the place a customer is served from, as the maintenance and
// report features understand it: the linked zone, else the ODP, else the OLT.
func AreaOf(c *Customer) string {
	if c == nil {
		return ""
	}
	for _, v := range []string{c.Zone, c.ODP, c.OLT} {
		if v = strings.TrimSpace(v); v != "" {
			return v
		}
	}
	return ""
}

// Area is one entry of GET /api/integrasi/areas: a zone, an ODP or an OLT
// as billing names it, with how many customers hang off it.
type Area struct {
	Kind      string `json:"kind"` // zona | odp | olt
	ID        int64  `json:"id"`
	Name      string `json:"name"`
	Company   string `json:"company"`
	Zone      string `json:"zone,omitempty"`
	Customers int    `json:"customers"`
}

// ErrAreasUnsupported is returned when the billing installation predates the
// areas endpoint. Callers fall back to whatever area names they have seen.
var ErrAreasUnsupported = errors.New("billing: endpoint daftar area belum tersedia di billing ini")

// Areas lists the zones, ODPs and OLTs billing knows, for the maintenance
// area picker. A 404 is reported as ErrAreasUnsupported rather than a
// generic failure, so the dashboard can say what is missing.
func (c *Client) Areas(ctx context.Context) ([]Area, error) {
	data, status, err := c.do(ctx, http.MethodGet, "/api/integrasi/areas", nil)
	if status == http.StatusNotFound || status == http.StatusMethodNotAllowed {
		return nil, ErrAreasUnsupported
	}
	if err != nil {
		return nil, err
	}
	var out struct {
		OK    bool   `json:"ok"`
		Areas []Area `json:"areas"`
	}
	if err := json.Unmarshal(data, &out); err != nil {
		return nil, fmt.Errorf("billing: jawaban daftar area tidak bisa dibaca: %w", err)
	}
	if out.Areas == nil {
		out.Areas = []Area{}
	}
	return out.Areas, nil
}

func (c *Client) Ping(ctx context.Context) error {
	_, _, err := c.do(ctx, http.MethodGet, "/api/integrasi/ping", nil)
	return err
}

// toolEnvelope accepts every reasonable shape billing might use: a bare array,
// {"tools":[…]} or {"data":[…]}. Being generous here costs nothing and means a
// harmless change on their side cannot silently disable the integration.
type toolEnvelope struct {
	Tools []rawTool `json:"tools"`
	Data  []rawTool `json:"data"`
}

// rawTool accepts both the nested OpenAI form ({"type","function":{…}}) and a
// flattened one ({"name","description","parameters"}).
type rawTool struct {
	Type     string `json:"type"`
	Function *struct {
		Name        string          `json:"name"`
		Description string          `json:"description"`
		Parameters  json.RawMessage `json:"parameters"`
	} `json:"function"`
	Name        string          `json:"name"`
	Description string          `json:"description"`
	Parameters  json.RawMessage `json:"parameters"`
}

func (r rawTool) normalize() (ai.Tool, bool) {
	name, desc, params := r.Name, r.Description, r.Parameters
	if r.Function != nil && r.Function.Name != "" {
		name, desc, params = r.Function.Name, r.Function.Description, r.Function.Parameters
	}
	name = strings.TrimSpace(name)
	if name == "" {
		return ai.Tool{}, false
	}
	if len(bytes.TrimSpace(params)) == 0 {
		params = json.RawMessage(`{"type":"object","properties":{}}`)
	}
	return ai.Tool{
		Type:     "function",
		Function: ai.ToolFunction{Name: name, Description: desc, Parameters: params},
	}, true
}

// Tools fetches the catalogue and returns only the tools the bot is allowed to
// call. Filtering happens here, not in the prompt: a definition the model never
// sees is a call it can never make.
func (c *Client) Tools(ctx context.Context) ([]ai.Tool, error) {
	data, _, err := c.do(ctx, http.MethodGet, "/api/integrasi/tools", nil)
	if err != nil {
		return nil, err
	}
	return c.filterTools(data, AllowedTool)
}

// TechnicianTools fetches the catalogue billing offers under the technician
// role: the definitions come from billing (so parameter wording stays in one
// place) and are filtered through this side's own allow list.
func (c *Client) TechnicianTools(ctx context.Context) ([]ai.Tool, error) {
	data, _, err := c.doWith(ctx, http.MethodGet, "/api/integrasi/tools", nil, map[string]string{"X-Peran": RoleTechnician})
	if err != nil {
		return nil, err
	}
	return c.filterTools(data, TechnicianTool)
}

// StaffTools fetches the catalogue billing offers for one internal role.
//
// Dua lapis, dan keduanya perlu: billing menentukan definisi dan katanya di
// satu tempat lewat X-Peran, lalu daftar izin di sisi ini membuang apa pun
// yang tidak kita setujui. Definisi yang tidak pernah dilihat model adalah
// panggilan yang tidak pernah bisa ia lakukan.
func (c *Client) StaffToolsFor(ctx context.Context, role string) ([]ai.Tool, error) {
	peran := NormalizeStaffRole(role)
	data, _, err := c.doWith(ctx, http.MethodGet, "/api/integrasi/tools", nil, map[string]string{"X-Peran": peran})
	if err != nil {
		return nil, err
	}
	return c.filterTools(data, func(name string) bool { return StaffTool(peran, name) })
}

// OwnerTools mengambil katalog yang billing tawarkan untuk peran owner, lalu
// menyaringnya lewat daftar izin owner di sisi ini. Definisi dan kata-katanya
// tetap milik billing (satu tempat), sama seperti peran petugas. Billing yang
// saklar `owner`-nya mati menjawab 403, dan itu sampai ke sini sebagai galat:
// pemanggil lalu tidak menawarkan alat apa pun.
func (c *Client) OwnerTools(ctx context.Context) ([]ai.Tool, error) {
	data, _, err := c.doWith(ctx, http.MethodGet, "/api/integrasi/tools", nil, map[string]string{"X-Peran": RoleOwner})
	if err != nil {
		return nil, err
	}
	return c.filterTools(data, OwnerTool)
}

// ExecuteOwner menjalankan satu alat owner. Pintu masuk tersendiri, dengan
// alasan yang sama seperti ExecuteSupervisor: tidak ada jalur yang melayani
// pelanggan bisa mencapainya hanya dengan mengganti satu argumen. sender
// adalah nomor owner sendiri, untuk log audit billing.
func (c *Client) ExecuteOwner(ctx context.Context, sender, name string, args json.RawMessage) (json.RawMessage, error) {
	return c.execute(ctx, sender, name, args, RoleOwner)
}

// NormalizeStaffRole memetakan peran apa pun ke salah satu nilai yang dikenal
// protokol. Tidak dikenal berarti teknisi, peran lapangan yang paling sempit.
func NormalizeStaffRole(role string) string {
	switch strings.ToLower(strings.TrimSpace(role)) {
	case RoleSales:
		return RoleSales
	case RoleAdminStaf:
		return RoleAdminStaf
	case RoleHelpdesk:
		return RoleHelpdesk
	}
	return RoleTechnician
}

func (c *Client) filterTools(data []byte, allowed func(string) bool) ([]ai.Tool, error) {
	raw, err := decodeTools(data)
	if err != nil {
		return nil, err
	}
	out := make([]ai.Tool, 0, len(raw))
	for _, rt := range raw {
		t, ok := rt.normalize()
		if !ok {
			continue
		}
		if !allowed(t.Function.Name) {
			c.logDenied(t.Function.Name, "katalog")
			continue
		}
		out = append(out, t)
	}
	return out, nil
}

func decodeTools(data []byte) ([]rawTool, error) {
	trimmed := bytes.TrimSpace(data)
	if len(trimmed) == 0 {
		return nil, errors.New("billing: daftar alat kosong")
	}
	if trimmed[0] == '[' {
		var bare []rawTool
		if err := json.Unmarshal(trimmed, &bare); err != nil {
			return nil, fmt.Errorf("billing: daftar alat tidak bisa dibaca: %w", err)
		}
		return bare, nil
	}
	var env toolEnvelope
	if err := json.Unmarshal(trimmed, &env); err != nil {
		return nil, fmt.Errorf("billing: daftar alat tidak bisa dibaca: %w", err)
	}
	if len(env.Tools) > 0 {
		return env.Tools, nil
	}
	return env.Data, nil
}

// logDenied records a refused tool once per name. A model that keeps asking for
// the same forbidden tool would otherwise flood the log.
func (c *Client) logDenied(name, where string) {
	c.deniedMu.Lock()
	already := c.deniedLog[name]
	if !already {
		c.deniedLog[name] = true
	}
	c.deniedMu.Unlock()
	if !already {
		c.log.Warn("billing: alat di luar daftar izin ditolak", "tool", name, "sumber", where)
	}
}

// Execute runs one tool through billing and returns its JSON result.
//
// A name outside the allow list is refused before any network call — that is
// the whole point of the local deny list. The result is always valid JSON, even
// when it had to be cut, so it can be dropped straight into a role:"tool"
// message.
func (c *Client) Execute(ctx context.Context, sender, name string, args json.RawMessage) (json.RawMessage, error) {
	return c.execute(ctx, sender, name, args, "")
}

// ExecuteSupervisor runs one of the fleet-wide tools on behalf of a supervisor.
// All but one of them read; buat_tiket writes, and the comment on
// supervisorTools says what holds it back.
//
// It is a separate entry point, not a flag on Execute, so that no code path
// that serves a customer can reach it by passing a different argument. The
// sender is still required and still travels in X-Pengirim: billing logs who
// asked, and "a supervisor asked" is exactly the kind of thing that has to be
// attributable afterwards.
func (c *Client) ExecuteSupervisor(ctx context.Context, sender, name string, args json.RawMessage) (json.RawMessage, error) {
	return c.execute(ctx, sender, name, args, RoleSupervisor)
}

// ExecuteTechnician runs one of the technician tools on behalf of a field
// engineer. sender is the technician's own number, for billing's audit log;
// the customer the tool is about travels in args, as billing requires.
func (c *Client) ExecuteTechnician(ctx context.Context, sender, name string, args json.RawMessage) (json.RawMessage, error) {
	return c.execute(ctx, sender, name, args, RoleTechnician)
}

// ExecuteStaff runs one tool on behalf of an internal staff member in a given
// role. Pintu masuk tersendiri, bukan bendera di Execute, supaya tidak ada
// jalur yang melayani pelanggan bisa mencapainya hanya dengan mengganti satu
// argumen.
func (c *Client) ExecuteStaff(ctx context.Context, sender, role, name string, args json.RawMessage) (json.RawMessage, error) {
	return c.execute(ctx, sender, name, args, NormalizeStaffRole(role))
}

func (c *Client) execute(ctx context.Context, sender, name string, args json.RawMessage, role string) (json.RawMessage, error) {
	name = strings.TrimSpace(name)
	allowed := AllowedTool(name)
	switch role {
	case RoleSupervisor:
		allowed = SupervisorTool(name)
	case RoleOwner:
		allowed = OwnerTool(name)
	case RoleTechnician, RoleSales, RoleAdminStaf, RoleHelpdesk:
		allowed = StaffTool(role, name)
	}
	if !allowed {
		c.logDenied(name, "permintaan model")
		return nil, fmt.Errorf("billing: alat %q tidak diizinkan", name)
	}
	// The sender is what scopes every tool to one account, so it comes from the
	// incoming WhatsApp message — never from the model, which could otherwise
	// name somebody else's number.
	from := NormalizePhone(sender)
	if from == "" {
		return nil, errors.New("billing: nomor pengirim tidak diketahui")
	}
	if len(bytes.TrimSpace(args)) == 0 {
		args = json.RawMessage(`{}`)
	}
	if !json.Valid(args) {
		return nil, fmt.Errorf("billing: argumen alat %q bukan JSON yang sah", name)
	}
	payload, err := json.Marshal(struct {
		Name      string          `json:"name"`
		Arguments json.RawMessage `json:"arguments"`
	}{Name: name, Arguments: args})
	if err != nil {
		return nil, err
	}
	headers := map[string]string{"X-Pengirim": from}
	if role != "" {
		// The role is declared, not inferred. Billing checks it against its own
		// allowlist and its own switch, so this header widens what the service
		// key may read only as far as the billing side has agreed to.
		headers["X-Peran"] = role
	}
	data, status, err := c.doWith(ctx, http.MethodPost, "/api/integrasi/tools/execute", payload, headers)

	// A 403 is billing deciding, not billing breaking: the sender is not a
	// customer, or the model reached for an account that is not theirs. The
	// gateway's message explains what to do next, so it is handed to the model
	// as the tool result instead of being flattened into a generic failure.
	if status == http.StatusForbidden {
		if res, ok := refusalResult(data); ok {
			return res, nil
		}
	}
	if err != nil {
		return nil, err
	}
	if !json.Valid(bytes.TrimSpace(data)) {
		// Billing answered with something that is not JSON (an HTML error page,
		// typically). Wrap it so the model still gets a well-formed turn.
		return truncateResult([]byte(strconv.Quote(strings.TrimSpace(string(data))))), nil
	}
	return truncateResult(unwrapResult(bytes.TrimSpace(data))), nil
}

// resultEnvelope is what the gateway wraps every tool answer in.
type resultEnvelope struct {
	OK      *bool           `json:"ok"`
	Kode    string          `json:"kode"`
	Message string          `json:"message"`
	Result  json.RawMessage `json:"result"`
}

// toolError digs out the reason a tool refused. The gateway reports it inside
// the result as {"result":{"error":"Invoice … sudah lunas."}} and sends no
// top-level message at all, so reading only `message` turns every ordinary
// refusal into a false "billing is down".
func (e resultEnvelope) toolError() string {
	var inner struct {
		Error string `json:"error"`
	}
	if len(bytes.TrimSpace(e.Result)) > 0 {
		_ = json.Unmarshal(e.Result, &inner)
	}
	if msg := strings.TrimSpace(inner.Error); msg != "" {
		return msg
	}
	return strings.TrimSpace(e.Message)
}

// unwrapResult hands the model the tool's own payload instead of the transport
// envelope. The envelope's fields (ok, name, company) are bookkeeping that only
// invites the model to quote machinery at the customer.
func unwrapResult(data []byte) []byte {
	var env resultEnvelope
	if err := json.Unmarshal(data, &env); err != nil || env.OK == nil {
		return data // not the gateway's shape; pass it through untouched
	}
	if *env.OK && len(bytes.TrimSpace(env.Result)) > 0 {
		return env.Result
	}
	if !*env.OK {
		msg := env.toolError()
		if msg == "" {
			msg = "Data tidak bisa diambil dari sistem billing saat ini."
		}
		if out, err := json.Marshal(map[string]string{"error": msg}); err == nil {
			return out
		}
	}
	return data
}

// refusalResult turns a 403 body into a tool result the model can act on.
func refusalResult(data []byte) (json.RawMessage, bool) {
	var env resultEnvelope
	if err := json.Unmarshal(bytes.TrimSpace(data), &env); err != nil {
		return nil, false
	}
	msg := env.toolError()
	if msg == "" {
		return nil, false
	}
	res := map[string]string{"error": msg, "kode": env.Kode}
	// "That account is not yours" is not the end of the conversation. One
	// person often holds several subscriptions on different numbers, so the
	// useful next move is to let them prove this one rather than to refuse
	// them. Without this line the model reads a flat refusal and passes it on
	// as "maaf, tidak bisa".
	if env.Kode == KodeNotOwned {
		res["lanjutkan"] = "Kalau pelanggan memang punya langganan lain atas ID itu, panggil verifikasi_pelanggan dengan ID tersebut lalu ulangi permintaannya."
	}
	out, err := json.Marshal(res)
	if err != nil {
		return nil, false
	}
	return truncateResult(out), true
}

// truncateResult keeps a tool result inside MaxResultChars. Cutting raw JSON in
// half would produce a parse error at the model, so an oversized result is
// re-wrapped in a small object whose marker says plainly that data is missing.
func truncateResult(data []byte) json.RawMessage {
	if utf8.RuneCount(data) <= MaxResultChars {
		return json.RawMessage(data)
	}
	runes := []rune(string(data))
	cut := string(runes[:MaxResultChars])
	wrapped, err := json.Marshal(struct {
		Truncated bool   `json:"truncated"`
		Note      string `json:"note"`
		Partial   string `json:"partial"`
	}{
		Truncated: true,
		Note:      "Hasil dipotong di 8000 karakter. Data tidak lengkap; minta rentang yang lebih sempit bila perlu.",
		Partial:   cut,
	})
	if err != nil {
		return json.RawMessage(`{"truncated":true,"note":"Hasil dipotong."}`)
	}
	return json.RawMessage(wrapped)
}

// customerEnvelope accepts every shape the gateway has used: the current
// {"count":n,"pelanggan":[…]} list, and the single-object forms
// {"customer":{…}}, {"data":{…}} or a bare object.
type customerEnvelope struct {
	Pelanggan []Customer `json:"pelanggan"`
	Count     *int       `json:"count"`
	Verified  *bool      `json:"terverifikasi"`
	WhatsApp  string     `json:"whatsapp"`
	Message   string     `json:"message"`
	Until     string     `json:"berlaku_sampai"`
	UntilISO  string     `json:"berlaku_sampai_iso"`

	Customer *Customer `json:"customer"`
	Data     *Customer `json:"data"`
	Found    *bool     `json:"found"`
}

// FindCustomer looks up the customer behind a WhatsApp number.
//
// It returns (nil, nil) when billing says nobody matches — including a plain
// HTTP 404 — because "this chat is not a customer" is an ordinary outcome, not
// a failure the bot should apologise for. Only a real transport or server fault
// returns an error.
func (c *Client) FindCustomer(ctx context.Context, phone string) (*Customer, error) {
	res, err := c.Lookup(ctx, phone)
	if err != nil {
		return nil, err
	}
	return res.Primary(), nil
}

// Lookup asks billing who owns a number and returns every service it answers
// with. A number nobody owns yields an empty Lookup, not an error: "this chat
// is not a customer" is an ordinary outcome the bot has a reply for.
func (c *Client) Lookup(ctx context.Context, phone string) (*Lookup, error) {
	num := NormalizePhone(phone)
	if num == "" {
		return &Lookup{}, nil
	}
	payload, err := json.Marshal(map[string]string{"whatsapp": num})
	if err != nil {
		return nil, err
	}
	data, status, err := c.do(ctx, http.MethodPost, "/api/integrasi/pelanggan/cari", payload)
	// A 404 is NOT "nobody owns this number": the gateway answers an unmatched
	// number with 200 and count 0. A 404 means the URL is wrong or the route
	// moved, and swallowing it would quietly turn every customer into a
	// stranger and delete the bindings that prove otherwise.
	if status == http.StatusUnprocessableEntity {
		// Billing rejected the number itself (too short, too long). Nobody can
		// own an unusable number, so this is an empty answer, not a fault.
		c.log.Warn("billing: nomor pengirim ditolak saat pencarian pelanggan", "phone", num)
		return &Lookup{Phone: num}, nil
	}
	if err != nil {
		return nil, err
	}
	trimmed := bytes.TrimSpace(data)
	if len(trimmed) == 0 || bytes.Equal(trimmed, []byte("null")) {
		return &Lookup{Phone: num}, nil
	}
	var env customerEnvelope
	if err := json.Unmarshal(trimmed, &env); err != nil {
		return nil, fmt.Errorf("billing: data pelanggan tidak bisa dibaca: %w", err)
	}

	out := &Lookup{Phone: num, Message: env.Message}
	if env.WhatsApp != "" {
		out.Phone = env.WhatsApp
	}
	switch {
	case len(env.Pelanggan) > 0:
		out.Customers = env.Pelanggan
	case env.Customer != nil:
		out.Customers = []Customer{*env.Customer}
	case env.Data != nil:
		out.Customers = []Customer{*env.Data}
	default:
		// A bare customer object, which is also what an empty list decodes to;
		// the emptiness check below sorts the two apart.
		var bare Customer
		if err := json.Unmarshal(trimmed, &bare); err == nil && (bare.CustomerID != "" || bare.Name != "" || bare.ID != 0) {
			out.Customers = []Customer{bare}
		}
	}
	// An explicit negative answer beats whatever decoded above.
	if (env.Count != nil && *env.Count == 0) || (env.Found != nil && !*env.Found) {
		out.Customers = nil
	}
	out.Count = len(out.Customers)
	out.Verified = out.Count > 0
	if env.Verified != nil && out.Count > 0 {
		out.Verified = *env.Verified
	}
	if out.Count > 0 {
		// Both keys are null for a registered number, which is exactly the
		// "no known expiry" case the empty strings stand for.
		out.Until, out.UntilISO = strings.TrimSpace(env.Until), strings.TrimSpace(env.UntilISO)
	}
	return out, nil
}

// Staff is what billing knows about an internal staff number: whether the
// number belongs to a petugas at all, and if so which role (teknisi, helpdesk,
// sales, admin), plus a display name and area for the prompt's context line.
// A zero Staff (Found == false) means "billing does not know this number as
// staff" — an ordinary answer, not a failure.
type Staff struct {
	Found bool   `json:"found"`
	Role  string `json:"role"`
	Name  string `json:"name"`
	Area  string `json:"area"`
	Phone string `json:"phone"`
}

// staffEnvelope accepts the shapes billing may answer petugas/cari with: a flat
// object, a nested {"petugas":{…}}, Indonesian or English field names, and an
// explicit {"ditemukan":false} or {"error":"…"} for a number that is not staff.
type staffEnvelope struct {
	Ditemukan *bool  `json:"ditemukan"`
	Found     *bool  `json:"found"`
	Peran     string `json:"peran"`
	Role      string `json:"role"`
	Nama      string `json:"nama"`
	Name      string `json:"name"`
	Area      string `json:"area"`
	Error     string `json:"error"`
	Petugas   *struct {
		Peran string `json:"peran"`
		Role  string `json:"role"`
		Nama  string `json:"nama"`
		Name  string `json:"name"`
		Area  string `json:"area"`
	} `json:"petugas"`
}

// LookupStaff asks billing whether a WhatsApp number is an internal staff
// member and, if so, what role it holds. It is how MyAsistant recognises
// petugas without anyone retyping their number into the local Petugas table.
//
// A number billing does not know as staff yields a zero Staff, not an error —
// the caller falls through to the local table. So does a 404: the endpoint is
// optional on the billing side, and until it is deployed every lookup simply
// says "not staff" and nothing changes. Only a real transport or server fault
// returns an error, which the caller logs before falling back.
func (c *Client) LookupStaff(ctx context.Context, phone string) (*Staff, error) {
	num := NormalizePhone(phone)
	if num == "" {
		return &Staff{}, nil
	}
	payload, err := json.Marshal(map[string]string{"whatsapp": num})
	if err != nil {
		return nil, err
	}
	data, status, err := c.do(ctx, http.MethodPost, "/api/integrasi/petugas/cari", payload)
	switch status {
	case http.StatusNotFound, http.StatusMethodNotAllowed, http.StatusUnprocessableEntity:
		// Endpoint not deployed yet, or billing rejected the number itself.
		// Both mean "not staff according to billing", not a fault to shout
		// about: the caller quietly uses the local Petugas table instead.
		return &Staff{Phone: num}, nil
	}
	if err != nil {
		return nil, err
	}
	trimmed := bytes.TrimSpace(data)
	if len(trimmed) == 0 || bytes.Equal(trimmed, []byte("null")) {
		return &Staff{Phone: num}, nil
	}
	var env staffEnvelope
	if err := json.Unmarshal(trimmed, &env); err != nil {
		return nil, fmt.Errorf("billing: data petugas tidak bisa dibaca: %w", err)
	}

	peran, nama, area := env.Peran, env.Nama, env.Area
	if peran == "" {
		peran = env.Role
	}
	if nama == "" {
		nama = env.Name
	}
	if env.Petugas != nil {
		if p := firstNonEmpty(env.Petugas.Peran, env.Petugas.Role); p != "" {
			peran = p
		}
		if n := firstNonEmpty(env.Petugas.Nama, env.Petugas.Name); n != "" {
			nama = n
		}
		if env.Petugas.Area != "" {
			area = env.Petugas.Area
		}
	}

	found := env.Petugas != nil || strings.TrimSpace(peran) != ""
	if env.Ditemukan != nil {
		found = *env.Ditemukan
	} else if env.Found != nil {
		found = *env.Found
	}
	// An explicit error message is billing saying "not a petugas"; it wins over
	// anything a stray role field might imply.
	if strings.TrimSpace(env.Error) != "" {
		found = false
	}
	if !found {
		return &Staff{Phone: num}, nil
	}
	return &Staff{
		Found: true,
		Role:  NormalizeStaffRole(peran),
		Name:  strings.TrimSpace(nama),
		Area:  strings.TrimSpace(area),
		Phone: num,
	}, nil
}

func firstNonEmpty(vals ...string) string {
	for _, v := range vals {
		if s := strings.TrimSpace(v); s != "" {
			return s
		}
	}
	return ""
}

// VerifyResult is the outcome of proving ownership of an account. It is a
// value rather than an error because every case — not found, locked out, more
// information needed — is something the customer must be told about in plain
// words.
type VerifyResult struct {
	OK        bool            `json:"ok"`
	Kode      string          `json:"kode"`
	Message   string          `json:"message"`
	Pelanggan json.RawMessage `json:"pelanggan"`
	// Until and UntilISO carry the same window a lookup reports, in the same
	// shape, so a fresh verification and a later lookup are stored by one code
	// path. Both are empty for a number that is registered on the account.
	Until     string `json:"berlaku_sampai"`
	UntilISO  string `json:"berlaku_sampai_iso"`
	Remaining *int   `json:"sisa_percobaan"`

	// Customers is Pelanggan decoded. Verifying by registered phone number can
	// match more than one service, so this is a list even though verifying by
	// customer id matches exactly one.
	Customers []Customer `json:"-"`
}

// decode fills Customers from whichever shape billing used.
func (v *VerifyResult) decode() {
	raw := bytes.TrimSpace(v.Pelanggan)
	if len(raw) == 0 || bytes.Equal(raw, []byte("null")) {
		return
	}
	var list []Customer
	if err := json.Unmarshal(raw, &list); err == nil {
		v.Customers = list
		return
	}
	var one Customer
	if err := json.Unmarshal(raw, &one); err == nil {
		v.Customers = []Customer{one}
	}
}

// Lookup turns a successful verification into the same value a lookup returns,
// so the caller can store it with the code that already handles identities.
func (v *VerifyResult) Lookup(phone string) *Lookup {
	if v == nil || !v.OK || len(v.Customers) == 0 {
		return nil
	}
	return &Lookup{Phone: phone, Count: len(v.Customers), Verified: true, Customers: v.Customers,
		Until: strings.TrimSpace(v.Until), UntilISO: strings.TrimSpace(v.UntilISO)}
}

// Verification is the binding a successful verification created.
func (v *VerifyResult) Verification() Verification {
	return v.Lookup("").Verification()
}

// Verify proves that an unregistered number belongs to a customer.
//
// Billing decides what counts as proof, and it has a setting for it: normally
// one identifier is enough — the customer id, or the phone number registered on
// the account — while strict mode also wants the last four digits of that
// number. The bot therefore sends whatever the customer gave and lets billing
// judge, instead of hard-coding one rule that may not be the one in force.
//
// The sender comes from the incoming message; only the identifiers come from
// what the customer typed. Billing rate-limits and locks out repeated attempts
// on its own side, per sender and per account.
func (c *Client) Verify(ctx context.Context, sender, customerID, nomor, kode string) (*VerifyResult, error) {
	num := NormalizePhone(sender)
	if num == "" {
		return nil, errors.New("billing: nomor pengirim tidak diketahui")
	}
	body := map[string]string{"whatsapp": num}
	if customerID = strings.TrimSpace(customerID); customerID != "" {
		body["customer_id"] = customerID
	}
	if nomor = NormalizePhone(nomor); nomor != "" {
		body["nomor"] = nomor
	}
	if kode = strings.TrimSpace(kode); kode != "" {
		body["kode"] = kode
	}
	if customerID == "" && nomor == "" {
		return &VerifyResult{Kode: "tidak_lengkap",
			Message: "Minta salah satu saja: ID pelanggan, atau nomor HP yang terdaftar di akunnya."}, nil
	}
	payload, err := json.Marshal(body)
	if err != nil {
		return nil, err
	}
	data, status, err := c.doOnce(ctx, http.MethodPost, "/api/integrasi/pelanggan/verifikasi", payload)
	// 422 and 429 are answers, not faults: the identifier did not match, more
	// was needed, or there were too many tries. All three carry a message.
	if err != nil && status != http.StatusUnprocessableEntity && status != http.StatusTooManyRequests {
		return nil, err
	}
	var res VerifyResult
	if uerr := json.Unmarshal(bytes.TrimSpace(data), &res); uerr != nil {
		if err != nil {
			return nil, err
		}
		return nil, fmt.Errorf("billing: jawaban verifikasi tidak bisa dibaca: %w", uerr)
	}
	res.decode()
	// Two different things answer 429 here: the gateway's own lockout, which
	// carries kode "terkunci", and the bot's global rate limit, which carries
	// no kode at all. Without this they are indistinguishable, and a throttled
	// bot ends up asking the customer for their id again and again.
	if status == http.StatusTooManyRequests && strings.TrimSpace(res.Kode) == "" {
		res.Kode = "sibuk"
		if strings.TrimSpace(res.Message) == "" {
			res.Message = "Sistem sedang sibuk. Coba lagi sebentar lagi."
		}
	}
	if res.OK && len(res.Customers) == 0 {
		// Billing said yes but named nobody; treat it as a failure rather than
		// marking the number verified with no account behind it.
		res.OK = false
		if res.Message == "" {
			res.Message = "Verifikasi tidak bisa diselesaikan."
		}
	}
	return &res, nil
}

// NormalizePhone turns a WhatsApp JID or a locally written number into the bare
// international digits billing stores (62…). Exported because the bot resolves
// chat JIDs before asking, and both sides must agree on the shape.
func NormalizePhone(s string) string {
	s = strings.TrimSpace(s)
	// A "@lid" address is WhatsApp's hidden identity, not a telephone number.
	// Its digits look like one — fifteen of them — so stripping the server and
	// prefixing 62 produces a plausible-looking number that belongs to nobody.
	// Billing then answers "Nomor WhatsApp tidak valid" and the customer is
	// treated as a stranger. Refusing here means the caller must resolve the
	// real number first instead of silently asking about a fake one.
	if i := strings.IndexByte(s, '@'); i >= 0 && strings.EqualFold(s[i+1:], "lid") {
		return ""
	}
	// An "@app" address is a customer-app chat (see store.AppJID): its digits
	// are a company and a customer id, never a telephone number. The real
	// number travels separately and is looked up by the app channel.
	if i := strings.IndexByte(s, '@'); i >= 0 && strings.EqualFold(s[i+1:], "app") {
		return ""
	}
	if i := strings.IndexAny(s, "@:"); i >= 0 {
		s = s[:i]
	}
	var digits strings.Builder
	for _, r := range s {
		if r >= '0' && r <= '9' {
			digits.WriteRune(r)
		}
	}
	// Mirror Customer::normalizePhoneNumber() in the billing app exactly: one
	// leading zero is replaced by 62, an existing 62 is kept, and anything else
	// is prefixed. Disagreeing here does not fail loudly — billing re-normalises
	// whatever arrives — it just means the two systems file the same person
	// under two different numbers, and the stored binding never matches again.
	num := digits.String()
	switch {
	case num == "":
		return ""
	case strings.HasPrefix(num, "0"):
		return "62" + num[1:]
	case strings.HasPrefix(num, "62"):
		return num
	default:
		return "62" + num
	}
}
