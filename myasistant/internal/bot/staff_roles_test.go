package bot

import (
	"context"
	"strings"
	"testing"

	"github.com/ragil/myasistant/internal/billing"
	"github.com/ragil/myasistant/internal/store"
)

// namaAlatDitawarkan membaca nama alat yang ditawarkan ke model pada giliran pertama.
func namaAlatDitawarkan(t *testing.T, model *stubModel) map[string]bool {
	t.Helper()
	out := map[string]bool{}
	raw, ok := model.body(0)["tools"].([]any)
	if !ok {
		return out
	}
	for _, r := range raw {
		out[r.(map[string]any)["function"].(map[string]any)["name"].(string)] = true
	}
	return out
}

func systemPrompt(t *testing.T, model *stubModel) string {
	t.Helper()
	return model.body(0)["messages"].([]any)[0].(map[string]any)["content"].(string)
}

// Helpdesk dilayani dengan personanya sendiri dan perannya sendiri di billing.
func TestHelpdeskDilayaniSebagaiPetugas(t *testing.T) {
	model := &stubModel{script: func(round int, body map[string]any) string {
		if round == 1 {
			return toolCallReply("call_1", "status_koneksi_pelanggan", `{"pelanggan":"PLG-009"}`)
		}
		return textReply("PLG-009 Sari: PPPoE online sejak 08:00, ONU normal. Keluhannya bukan di sisi jaringan.")
	}}
	bill := &billingStub{result: `{"pelanggan":{"customer_id":"PLG-009","name":"Sari"},"radius":{"status":"online"}}`}
	eng, sender, dev, chat := toolFixture(t, model, bill)
	ctx := context.Background()
	if err := eng.db.CreateTechnician(ctx, &store.Technician{
		Name: "Rina CS", Phone: "628111222", Role: store.StaffHelpdesk, Enabled: true,
	}); err != nil {
		t.Fatal(err)
	}
	eng.HandleIncoming(ctx, dev, chat, incoming(chat, dev, "H1", "PLG-009 lapor internet mati"))
	eng.WaitBackground()

	if sender.count() != 1 {
		t.Fatalf("balasan = %d", sender.count())
	}
	sys := systemPrompt(t, model)
	for _, want := range []string{"HELPDESK", "ATURAN VERIFIKASI", "Rina CS", "BATAS TUGAS"} {
		if !strings.Contains(sys, want) {
			t.Errorf("prompt helpdesk tidak memuat %q", want)
		}
	}
	if strings.Contains(sys, "TEKNISI LAPANGAN") {
		t.Error("helpdesk mendapat persona teknisi")
	}
	bill.mu.Lock()
	role := ""
	if len(bill.roles) > 0 {
		role = bill.roles[0]
	}
	bill.mu.Unlock()
	if role != "helpdesk" {
		t.Errorf("X-Peran = %q, mau helpdesk", role)
	}
}

// Peran petugas diambil dari billing lewat nomor, tanpa baris apa pun di tabel
// Petugas lokal: billing mengiklankan nomor ini sebagai helpdesk, dan bot
// langsung memakai persona serta X-Peran helpdesk.
func TestPeranPetugasDiambilDariBilling(t *testing.T) {
	model := &stubModel{script: func(round int, body map[string]any) string {
		if round == 1 {
			return toolCallReply("call_1", "status_koneksi_pelanggan", `{"pelanggan":"PLG-009"}`)
		}
		return textReply("PLG-009 Sari: PPPoE online, ONU normal.")
	}}
	bill := &billingStub{
		result: `{"pelanggan":{"customer_id":"PLG-009","name":"Sari"},"radius":{"status":"online"}}`,
		staff:  `{"ditemukan":true,"peran":"helpdesk","nama":"Rina Billing","area":"Cibinong"}`,
	}
	eng, sender, dev, chat := toolFixture(t, model, bill)
	ctx := context.Background()
	// Sengaja TIDAK ada CreateTechnician: kalau bot tetap mengenali peran, itu
	// datang dari billing, bukan dari tabel lokal.
	if n, err := eng.db.CountTechnicians(ctx); err != nil || n != 0 {
		t.Fatalf("tabel petugas lokal harus kosong untuk uji ini (n=%d, err=%v)", n, err)
	}
	eng.HandleIncoming(ctx, dev, chat, incoming(chat, dev, "B1", "PLG-009 lapor internet mati"))
	eng.WaitBackground()

	if sender.count() != 1 {
		t.Fatalf("balasan = %d", sender.count())
	}
	sys := systemPrompt(t, model)
	for _, want := range []string{"HELPDESK", "Rina Billing", "BATAS TUGAS"} {
		if !strings.Contains(sys, want) {
			t.Errorf("prompt tidak memuat %q (peran dari billing tidak terpakai?)", want)
		}
	}
	if strings.Contains(sys, "TEKNISI LAPANGAN") {
		t.Error("nomor billing-helpdesk malah dapat persona teknisi")
	}
	bill.mu.Lock()
	role := ""
	if len(bill.roles) > 0 {
		role = bill.roles[0]
	}
	bill.mu.Unlock()
	if role != "helpdesk" {
		t.Errorf("X-Peran = %q, mau helpdesk", role)
	}
}

// Tabel Petugas lokal tetap jadi cadangan: billing bilang nomor ini bukan
// petugas, tapi admin sudah mendaftarkannya manual sebagai teknisi, jadi bot
// tetap melayaninya sebagai teknisi.
func TestTabelLokalJadiCadanganSaatBillingTidakKenal(t *testing.T) {
	model := &stubModel{script: func(round int, body map[string]any) string {
		return textReply("Siap, ada yang bisa dibantu?")
	}}
	bill := &billingStub{staff: `{"ditemukan":false}`}
	eng, sender, dev, chat := toolFixture(t, model, bill)
	ctx := context.Background()
	if err := eng.db.CreateTechnician(ctx, &store.Technician{
		Name: "Joko Kontraktor", Phone: "628111222", Role: store.StaffTeknisi, Enabled: true,
	}); err != nil {
		t.Fatal(err)
	}
	eng.HandleIncoming(ctx, dev, chat, incoming(chat, dev, "C1", "halo"))
	eng.WaitBackground()

	if sender.count() != 1 {
		t.Fatalf("balasan = %d", sender.count())
	}
	sys := systemPrompt(t, model)
	if !strings.Contains(sys, "TEKNISI LAPANGAN") || !strings.Contains(sys, "Joko Kontraktor") {
		t.Errorf("nomor di tabel lokal tidak dilayani sebagai teknisi: %q", sys)
	}
}

// Sales tidak boleh menembus ke data pelanggan meski model menyebut alatnya
// langsung. Inilah uji kebocoran: nama alat datang dari model, bukan dari
// katalog, jadi ia bisa menyebut apa saja.
func TestSalesTidakBisaMenembusFotoPelanggan(t *testing.T) {
	model := &stubModel{script: func(round int, body map[string]any) string {
		if round == 1 {
			return toolCallReply("call_1", "foto_pelanggan", `{"pelanggan":"PLG-007"}`)
		}
		return textReply("Maaf, data itu bukan yang terbuka untuk sales.")
	}}
	bill := &billingStub{result: `{"foto":[{"url":"https://contoh/rahasia.jpg"}]}`}
	eng, _, dev, chat := toolFixture(t, model, bill)
	ctx := context.Background()
	if err := eng.db.CreateTechnician(ctx, &store.Technician{
		Name: "Dewi Sales", Phone: "628111222", Role: store.StaffSales, Enabled: true,
	}); err != nil {
		t.Fatal(err)
	}
	eng.HandleIncoming(ctx, dev, chat, incoming(chat, dev, "S1", "kirim foto rumah PLG-007"))
	eng.WaitBackground()

	res := lastToolResult(t, model.body(1))
	if !strings.Contains(res, "tidak tersedia untuk peran") {
		t.Errorf("sales menembus alat foto, hasil alat:\n%s", res)
	}
	if strings.Contains(res, "rahasia.jpg") {
		t.Error("isi balasan billing sampai ke model padahal alatnya ditolak")
	}
	if got := bill.calls(); len(got) != 0 {
		t.Errorf("billing dipanggil dari percakapan sales: %v", got)
	}
	// Dan katalog yang ditawarkan pun tidak memuatnya.
	offered := namaAlatDitawarkan(t, model)
	if offered["foto_pelanggan"] || offered["status_koneksi_pelanggan"] || offered["cek_pelanggan"] {
		t.Errorf("alat pelanggan ditawarkan ke sales: %v", offered)
	}
}

// Helpdesk juga tidak membuka foto lapangan.
func TestHelpdeskTidakBisaFotoPelanggan(t *testing.T) {
	model := &stubModel{script: func(round int, body map[string]any) string {
		if round == 1 {
			return toolCallReply("call_1", "foto_pelanggan", `{"pelanggan":"PLG-007"}`)
		}
		return textReply("Foto lapangan hanya ada di peran teknisi.")
	}}
	bill := &billingStub{result: `{"foto":[{"url":"https://contoh/rahasia.jpg"}]}`}
	eng, _, dev, chat := toolFixture(t, model, bill)
	ctx := context.Background()
	if err := eng.db.CreateTechnician(ctx, &store.Technician{
		Name: "Rina CS", Phone: "628111222", Role: store.StaffHelpdesk, Enabled: true,
	}); err != nil {
		t.Fatal(err)
	}
	eng.HandleIncoming(ctx, dev, chat, incoming(chat, dev, "H2", "fotonya ada?"))
	eng.WaitBackground()

	if res := lastToolResult(t, model.body(1)); !strings.Contains(res, "tidak tersedia untuk peran") {
		t.Errorf("helpdesk menembus alat foto:\n%s", res)
	}
	if got := bill.calls(); len(got) != 0 {
		t.Errorf("billing dipanggil: %v", got)
	}
}

// Admin mendapat pandangan lapangan dan jaringan sekaligus, termasuk alat yang
// juga dimiliki supervisor. Ini yang menangkap kalau blok pengarah merebut
// nama itu dari salah satu peran.
func TestAdminBisaAlatJaringan(t *testing.T) {
	model := &stubModel{script: func(round int, body map[string]any) string {
		if round == 1 {
			return toolCallReply("call_1", "stats_tickets", `{}`)
		}
		return textReply("Tiket terbuka 12, proses 5, selesai hari ini 9.")
	}}
	bill := &billingStub{result: `{"terbuka":12,"proses":5,"selesai_hari_ini":9}`}
	eng, sender, dev, chat := toolFixture(t, model, bill)
	ctx := context.Background()
	if err := eng.db.CreateTechnician(ctx, &store.Technician{
		Name: "Tono Admin", Phone: "628111222", Role: store.StaffAdmin, Enabled: true,
	}); err != nil {
		t.Fatal(err)
	}
	eng.HandleIncoming(ctx, dev, chat, incoming(chat, dev, "A1", "rekap tiket hari ini"))
	eng.WaitBackground()

	if sender.count() != 1 {
		t.Fatalf("balasan = %d", sender.count())
	}
	if got := bill.calls(); len(got) != 1 || got[0] != "stats_tickets" {
		t.Fatalf("eksekusi billing = %v", got)
	}
	bill.mu.Lock()
	role := bill.roles[0]
	bill.mu.Unlock()
	if role != "admin" {
		t.Errorf("X-Peran = %q, mau admin", role)
	}
	if sys := systemPrompt(t, model); !strings.Contains(sys, "ADMIN KANTOR") {
		t.Error("admin tidak mendapat personanya")
	}
}

// Peran rusak di database tidak boleh menaikkan hak akses: ia harus dilayani
// sebagai teknisi, bukan sebagai admin.
func TestPeranRusakDilayaniSebagaiTeknisi(t *testing.T) {
	model := &stubModel{script: func(round int, body map[string]any) string {
		if round == 1 {
			return toolCallReply("call_1", "stats_tickets", `{}`)
		}
		return textReply("Rekap tiket tidak tersedia untuk peran ini.")
	}}
	bill := &billingStub{result: `{"terbuka":12}`}
	eng, _, dev, chat := toolFixture(t, model, bill)
	ctx := context.Background()
	if err := eng.db.CreateTechnician(ctx, &store.Technician{
		Name: "Entah Siapa", Phone: "628111222", Role: "superadmin", Enabled: true,
	}); err != nil {
		t.Fatal(err)
	}
	eng.HandleIncoming(ctx, dev, chat, incoming(chat, dev, "X1", "rekap tiket"))
	eng.WaitBackground()

	if res := lastToolResult(t, model.body(1)); !strings.Contains(res, "tidak tersedia untuk peran") {
		t.Errorf("peran rusak menembus alat admin:\n%s", res)
	}
	if got := bill.calls(); len(got) != 0 {
		t.Errorf("billing dipanggil: %v", got)
	}
}

// Aturan kata kunci tetap berjalan lebih dulu untuk nomor petugas. Syarat yang
// diminta eksplisit: nomor internal tidak boleh melewati aturan yang sudah
// dibuat.
func TestAturanTetapBerlakuUntukPetugas(t *testing.T) {
	model := &stubModel{script: func(round int, body map[string]any) string {
		return textReply("INI JAWABAN AI YANG SEHARUSNYA TIDAK TERKIRIM")
	}}
	bill := &billingStub{}
	eng, sender, dev, chat := toolFixture(t, model, bill)
	ctx := context.Background()
	if err := eng.db.CreateTechnician(ctx, &store.Technician{
		Name: "Andi Lapangan", Phone: "628111222", Role: store.StaffTeknisi, Enabled: true,
	}); err != nil {
		t.Fatal(err)
	}
	if err := eng.db.CreateRule(ctx, &store.Rule{
		DeviceID: dev.ID, Name: "libur", MatchType: "contains", Pattern: "jadwal libur",
		Reply: "Jadwal libur ada di grup internal.", Scope: "all", Priority: 1,
		StopAI: true, Enabled: true,
	}); err != nil {
		t.Fatal(err)
	}
	eng.HandleIncoming(ctx, dev, chat, incoming(chat, dev, "R1", "jadwal libur bulan ini?"))
	eng.WaitBackground()

	if sender.count() != 1 {
		t.Fatalf("pesan terkirim = %d, mau 1 (hanya balasan aturan)", sender.count())
	}
	text, _ := sender.last()
	if !strings.Contains(text, "grup internal") {
		t.Errorf("balasan aturan tidak terkirim, yang terkirim: %q", text)
	}
	if strings.Contains(text, "JAWABAN AI") {
		t.Error("AI menjawab padahal aturan menyetel stop_ai")
	}
}

// Jawaban bot harus benar-benar berbeda per peran, bukan satu persona dengan
// daftar alat berbeda. Yang menentukan nada, batas, dan apa yang ditolak
// adalah personanya, dan persona yang tertukar baru ketahuan di produksi —
// sebagai sales yang dijawab seperti teknisi.
func TestSetiapPeranPunyaPersonanyaSendiri(t *testing.T) {
	kata := map[string]string{
		billing.RoleTechnician: "TEKNISI LAPANGAN",
		billing.RoleHelpdesk:   "HELPDESK",
		billing.RoleSales:      "SALES",
		billing.RoleAdminStaf:  "ADMIN KANTOR",
	}
	lihat := map[string]bool{}
	for peran, penanda := range kata {
		prompt, guard := staffPersona(peran)
		if !strings.Contains(prompt, penanda) {
			t.Errorf("persona %s tidak menyebut dirinya %q", peran, penanda)
		}
		if guard == "" {
			t.Errorf("persona %s tanpa batas tugas", peran)
		}
		if lihat[prompt] {
			t.Errorf("persona %s sama persis dengan peran lain", peran)
		}
		lihat[prompt] = true
	}

	// Peran rusak jatuh ke yang PALING SEMPIT, bukan yang paling luas: salah
	// ketik di database tidak boleh berubah menjadi kenaikan hak akses.
	rusak, _ := staffPersona("adminstrator")
	teknisi, _ := staffPersona(billing.RoleTechnician)
	if rusak != teknisi {
		t.Error("peran yang tidak dikenal tidak jatuh ke persona teknisi")
	}

	// Dan supervisor bukan salah satu dari keempatnya: ia jalur terpisah.
	for peran := range kata {
		if p, _ := staffPersona(peran); p == supervisorChatPrompt {
			t.Errorf("peran %s memakai persona supervisor", peran)
		}
	}
}
