package bot

import (
	"context"
	"encoding/json"
	"strconv"
	"strings"
	"testing"

	"github.com/ragil/myasistant/internal/billing"
	"github.com/ragil/myasistant/internal/store"
)

// nyalakanOutreach menyalakan saklar dan menyiapkan satu petugas dan satu grup
// sebagai tujuan yang sah.
func nyalakanOutreach(t *testing.T, eng *Engine, dev *store.Device) (*store.Technician, *store.Chat) {
	t.Helper()
	ctx := context.Background()
	if err := eng.db.SetSetting(ctx, "supervisor.kirim_pesan", "true"); err != nil {
		t.Fatal(err)
	}
	tek := &store.Technician{Name: "Andi Lapangan", Phone: "628777000111", Role: store.StaffTeknisi, Enabled: true}
	if err := eng.db.CreateTechnician(ctx, tek); err != nil {
		t.Fatal(err)
	}
	grup, err := eng.db.EnsureChat(ctx, dev.ID, "120363000000000000@g.us", "Grup Teknisi", true)
	if err != nil {
		t.Fatal(err)
	}
	return tek, grup
}

// Supervisor menyuruh, bot menghubungi. Urutannya daftar_tujuan lalu
// kirim_pesan, dan yang sampai adalah kalimat untuk penerimanya, bukan
// potongan percakapan supervisor.
func TestSupervisorMenyuruhBotMenghubungiPetugas(t *testing.T) {
	model := &stubModel{}
	model.script = func(round int, body map[string]any) string {
		switch round {
		case 1:
			return toolCallReply("c1", daftarTujuanToolName, `{"jenis":"petugas","cari":"andi"}`)
		case 2:
			id := tujuanPertama(t, lastToolResult(t, body))
			return toolCallReply("c2", kirimPesanToolName,
				`{"tujuan_id":"`+id+`","pesan":"Pak Andi, tolong ke lokasi PLG-007 hari ini, pelanggan masih putus."}`)
		}
		return textReply("Sudah saya teruskan ke Andi Lapangan.")
	}
	bill := &billingStub{customer: knownCustomer}
	eng, sender, dev, _, sup := supFixture(t, model, bill)
	tek, _ := nyalakanOutreach(t, eng, dev)
	sebelum := len(bill.calls())

	eng.HandleIncoming(context.Background(), dev, sup,
		incoming(sup, dev, "O1", "hubungi teknisi andi, suruh ke lokasi PLG-007"))

	// Menghubungi orang adalah urusan WhatsApp milik aplikasi ini; billing
	// tidak terlibat sama sekali. Kalau suatu saat salah satu nama alat ini
	// masuk ke daftar alat billing, pengarah akan diam-diam mengirimkannya ke
	// sana, dan uji ini yang menangkapnya.
	if n := len(bill.calls()); n != sebelum {
		t.Errorf("billing dipanggil %d kali untuk menghubungi orang: %v", n-sebelum, bill.calls()[sebelum:])
	}
	for _, nama := range []string{daftarTujuanToolName, kirimPesanToolName} {
		if billing.SupervisorTool(nama) || billing.AnyStaffTool(nama) {
			t.Errorf("%q masuk daftar alat billing; pengarah akan mengirimkannya ke gerbang, bukan ke penangan lokal", nama)
		}
	}

	kirim := sentTo(sender, tek.Phone)
	if len(kirim) != 1 {
		t.Fatalf("pesan ke petugas = %d, mau 1 (semua kiriman: %+v)", len(kirim), sender.sent)
	}
	if !strings.Contains(kirim[0], "tolong ke lokasi PLG-007") {
		t.Errorf("isi pesan ke petugas = %q", kirim[0])
	}
	// Penerima tidak boleh melihat kata-kata yang hanya berarti di dalam
	// percakapan supervisor.
	for _, bocor := range []string{"supervisor", "tujuan_id", "petugas:"} {
		if strings.Contains(strings.ToLower(kirim[0]), strings.ToLower(bocor)) {
			t.Errorf("pesan ke penerima memuat %q: %s", bocor, kirim[0])
		}
	}
}

// Notifikasi ke grup: jenis tujuan lain, jalur yang sama.
func TestSupervisorMenyuruhNotifikasiKeGrup(t *testing.T) {
	model := &stubModel{}
	model.script = func(round int, body map[string]any) string {
		switch round {
		case 1:
			return toolCallReply("c1", daftarTujuanToolName, `{"jenis":"grup"}`)
		case 2:
			id := tujuanPertama(t, lastToolResult(t, body))
			return toolCallReply("c2", kirimPesanToolName,
				`{"tujuan_id":"`+id+`","pesan":"Pemberitahuan: ada perbaikan jaringan malam ini pukul 23.00."}`)
		}
		return textReply("Notifikasi sudah dikirim ke Grup Teknisi.")
	}
	eng, sender, dev, _, sup := supFixture(t, model, &billingStub{customer: knownCustomer})
	_, grup := nyalakanOutreach(t, eng, dev)

	eng.HandleIncoming(context.Background(), dev, sup,
		incoming(sup, dev, "O2", "buatkan notifikasi ke grup teknisi soal perbaikan malam ini"))

	kirim := sentTo(sender, grup.JID)
	if len(kirim) != 1 {
		t.Fatalf("pesan ke grup = %d, mau 1", len(kirim))
	}
	if !strings.Contains(kirim[0], "perbaikan jaringan malam ini") {
		t.Errorf("isi notifikasi = %q", kirim[0])
	}
}

// Pagar yang paling penting: model TIDAK bisa menyebut nomor telepon sendiri.
// Inilah yang menggantikan aturan lama "tidak ada alat yang mengirim ke nomor
// sembarang", jadi kalau uji ini jatuh, pagarnya hilang.
func TestKirimPesanMenolakTujuanKarangan(t *testing.T) {
	for _, karangan := range []string{
		`{"tujuan_id":"628999888777","pesan":"halo"}`,
		`{"tujuan_id":"petugas:Andi","pesan":"halo"}`,
		`{"tujuan_id":"chat:999999","pesan":"halo"}`,
		`{"tujuan_id":"nomor:628999888777","pesan":"halo"}`,
		`{"tujuan_id":"","pesan":"halo"}`,
	} {
		args := karangan
		model := &stubModel{}
		model.script = func(round int, body map[string]any) string {
			if round == 1 {
				return toolCallReply("c1", kirimPesanToolName, args)
			}
			return textReply("Maaf, tujuannya belum jelas.")
		}
		eng, sender, dev, _, sup := supFixture(t, model, &billingStub{customer: knownCustomer})
		nyalakanOutreach(t, eng, dev)

		eng.HandleIncoming(context.Background(), dev, sup, incoming(sup, dev, "O3", "kirim pesan"))

		if n := len(sentTo(sender, "628999888777")); n != 0 {
			t.Errorf("args %s: bot mengirim ke nomor karangan", args)
		}
		if r := lastToolResult(t, model.body(1)); !strings.Contains(r, "error") {
			t.Errorf("args %s: tujuan karangan tidak ditolak:\n%s", args, r)
		}
	}
}

// Mati secara bawaan, dan matinya berlapis: katalog tidak menawarkan, dan
// jalur eksekusi menolak lagi kalau namanya datang dari riwayat.
func TestOutreachMatiSecaraBawaan(t *testing.T) {
	model := &stubModel{}
	model.script = func(round int, body map[string]any) string {
		if round == 1 {
			return toolCallReply("c1", kirimPesanToolName, `{"tujuan_id":"petugas:1","pesan":"halo"}`)
		}
		return textReply("Belum bisa.")
	}
	eng, sender, dev, _, sup := supFixture(t, model, &billingStub{customer: knownCustomer})
	tek := &store.Technician{Name: "Andi Lapangan", Phone: "628777000111", Role: store.StaffTeknisi, Enabled: true}
	if err := eng.db.CreateTechnician(context.Background(), tek); err != nil {
		t.Fatal(err)
	}

	eng.HandleIncoming(context.Background(), dev, sup, incoming(sup, dev, "O4", "hubungi andi"))

	names := toolNames(t, model.body(0))
	if names[kirimPesanToolName] || names[daftarTujuanToolName] {
		t.Error("alat menghubungi ditawarkan padahal saklarnya mati")
	}
	if n := len(sentTo(sender, tek.Phone)); n != 0 {
		t.Error("pesan terkirim padahal saklarnya mati")
	}
	if r := lastToolResult(t, model.body(1)); !strings.Contains(r, "tidak diaktifkan") {
		t.Errorf("saklar mati tidak menahan eksekusinya:\n%s", r)
	}
}

// Satu kalimat supervisor tidak boleh berubah menjadi pesan massal.
func TestKirimPesanDibatasiPerGiliran(t *testing.T) {
	model := &stubModel{}
	model.script = func(round int, body map[string]any) string {
		if round <= outreachMaxPerTurn+1 {
			return toolCallReply("c"+strconv.Itoa(round), kirimPesanToolName,
				`{"tujuan_id":"petugas:1","pesan":"Mohon segera ke lokasi, pelanggan menunggu."}`)
		}
		return textReply("Sebagian sudah saya kabari.")
	}
	eng, sender, dev, _, sup := supFixture(t, model, &billingStub{customer: knownCustomer})
	tek, _ := nyalakanOutreach(t, eng, dev)

	eng.HandleIncoming(context.Background(), dev, sup, incoming(sup, dev, "O5", "kabari semua teknisi"))

	if n := len(sentTo(sender, tek.Phone)); n != outreachMaxPerTurn {
		t.Errorf("terkirim %d pesan, batas per giliran %d", n, outreachMaxPerTurn)
	}
	if r := lastToolResult(t, model.body(outreachMaxPerTurn+1)); !strings.Contains(r, "batasnya") {
		t.Errorf("batas tidak dijelaskan ke model:\n%s", r)
	}
}

// Petugas yang dinonaktifkan di halaman Petugas benar-benar tidak dihubungi:
// kalau tidak, menonaktifkan nomor tidak berarti apa-apa.
func TestPetugasNonaktifTidakDihubungi(t *testing.T) {
	model := &stubModel{}
	model.script = func(round int, body map[string]any) string {
		switch round {
		case 1:
			return toolCallReply("c1", daftarTujuanToolName, `{"jenis":"petugas"}`)
		case 2:
			return toolCallReply("c2", kirimPesanToolName, `{"tujuan_id":"petugas:1","pesan":"Tolong ke lokasi."}`)
		}
		return textReply("Tidak bisa dihubungi.")
	}
	eng, sender, dev, _, sup := supFixture(t, model, &billingStub{customer: knownCustomer})
	ctx := context.Background()
	if err := eng.db.SetSetting(ctx, "supervisor.kirim_pesan", "true"); err != nil {
		t.Fatal(err)
	}
	tek := &store.Technician{Name: "Andi Nonaktif", Phone: "628777000222", Role: store.StaffTeknisi, Enabled: false}
	if err := eng.db.CreateTechnician(ctx, tek); err != nil {
		t.Fatal(err)
	}

	eng.HandleIncoming(ctx, dev, sup, incoming(sup, dev, "O6", "hubungi andi"))

	// Tidak muncul di daftar...
	if r := lastToolResult(t, model.body(1)); strings.Contains(r, "Andi Nonaktif") {
		t.Errorf("petugas nonaktif muncul di daftar tujuan:\n%s", r)
	}
	// ...dan tetap ditolak kalau idnya ditebak.
	if n := len(sentTo(sender, tek.Phone)); n != 0 {
		t.Error("petugas nonaktif tetap dihubungi")
	}
	if r := lastToolResult(t, model.body(2)); !strings.Contains(r, "dinonaktifkan") {
		t.Errorf("penolakan tidak menyebut alasannya:\n%s", r)
	}
}

// tujuanPertama membaca tujuan_id pertama dari hasil daftar_tujuan.
func tujuanPertama(t *testing.T, hasil string) string {
	t.Helper()
	var out struct {
		Tujuan []struct {
			ID string `json:"tujuan_id"`
		} `json:"tujuan"`
	}
	if err := json.Unmarshal([]byte(hasil), &out); err != nil {
		t.Fatalf("hasil daftar_tujuan tidak terbaca: %v\n%s", err, hasil)
	}
	if len(out.Tujuan) == 0 {
		t.Fatalf("daftar_tujuan kosong:\n%s", hasil)
	}
	return out.Tujuan[0].ID
}
