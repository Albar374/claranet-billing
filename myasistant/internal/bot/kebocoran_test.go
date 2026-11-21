package bot

import (
	"context"
	"sort"
	"strings"
	"testing"

	"github.com/ragil/myasistant/internal/billing"
	"github.com/ragil/myasistant/internal/store"
)

// alatInternal mengumpulkan SETIAP nama alat yang bukan milik pelanggan.
//
// Disusun dari daftar yang sesungguhnya dipakai kode, bukan diketik ulang di
// sini. Itu bagian terpenting dari berkas ini: alat internal yang ditambahkan
// nanti ikut terbawa ke seluruh uji di bawah tanpa ada yang harus ingat
// memperbaruinya. Daftar yang diketik tangan adalah daftar yang akan tertinggal.
func alatInternal() []string {
	set := map[string]bool{}
	for _, peran := range []string{billing.RoleTechnician, billing.RoleHelpdesk, billing.RoleSales, billing.RoleAdminStaf} {
		for nama := range billing.StaffTools(peran) {
			set[nama] = true
		}
	}
	for _, nama := range billing.SupervisorToolNames() {
		set[nama] = true
	}
	for nama := range supervisorToolNames {
		set[nama] = true
	}
	for nama := range googleToolNames {
		set[nama] = true
	}
	set[remoteModemToolName] = true

	out := make([]string, 0, len(set))
	for nama := range set {
		// list_packages dimiliki sales DAN pelanggan: katalog paket memang
		// boleh dibaca siapa saja, jadi ia bukan alat internal. Yang
		// menentukan bukan "muncul di daftar peran", tapi "TIDAK ada di
		// daftar pelanggan".
		if billing.AllowedTool(nama) {
			continue
		}
		out = append(out, nama)
	}
	sort.Strings(out)
	return out
}

// Daftarnya tidak boleh menyusut diam-diam. Kalau suatu hari salah satu
// sumber di atas berubah bentuk dan mengembalikan kosong, seluruh uji di
// bawah akan lulus tanpa menguji apa pun.
func TestDaftarAlatInternalTidakKosong(t *testing.T) {
	daftar := alatInternal()
	t.Logf("%d alat internal diperiksa: %s", len(daftar), strings.Join(daftar, ", "))
	if len(daftar) < 15 {
		t.Fatalf("hanya %d alat internal terkumpul; sumber daftarnya kemungkinan berubah", len(daftar))
	}
	// Tiga keluarga harus terwakili, masing-masing dengan satu nama yang
	// pasti ada. Ini yang membedakan "daftar menyusut" dari "satu keluarga
	// hilang seluruhnya".
	for _, wajib := range []string{"cek_pelanggan", "mikrotik_status", relayToolName, jadwalBacaToolName} {
		if !contains(daftar, wajib) {
			t.Errorf("keluarga alat yang memuat %q hilang dari daftar", wajib)
		}
	}
}

func contains(xs []string, s string) bool {
	for _, x := range xs {
		if x == s {
			return true
		}
	}
	return false
}

// Tidak satu pun alat internal boleh DITAWARKAN ke percakapan pelanggan.
//
// Ditawarkan saja sudah masalah walaupun eksekusinya ditolak: katalog adalah
// daftar kemampuan yang dibaca model, dan model yang melihat "buat_tiket"
// akan menjanjikannya ke pelanggan sebelum ditolak.
func TestKatalogPelangganTidakMemuatAlatInternal(t *testing.T) {
	model := &stubModel{script: func(int, map[string]any) string { return textReply("Baik kak, ada yang bisa dibantu?") }}
	eng, _, dev, chat := toolFixture(t, model, &billingStub{customer: knownCustomer})
	ctx := context.Background()

	// Semua yang bisa dinyalakan, dinyalakan — supaya ujinya memeriksa
	// keadaan paling longgar, bukan keadaan bawaan yang memang sudah sepi.
	for k, v := range map[string]string{
		"supervisor.enabled":      "true",
		"supervisor.numbers":      "628999000",
		"supervisor.fleet_tools":  "true",
		"supervisor.buat_tiket":   "true",
		"supervisor.kirim_pesan":  "true",
		"google.calendar_enabled": "true",
		"google.sheets_enabled":   "true",
		"google.calendar_id":      "kal-1",
		"google.sheet_id":         "sheet-1",
	} {
		if err := eng.db.SetSetting(ctx, k, v); err != nil {
			t.Fatal(err)
		}
	}
	g := googleServer(t)
	nyalakanGoogle(t, eng, g)

	eng.HandleIncoming(ctx, dev, chat, incoming(chat, dev, "K1", "tagihan saya berapa ya kak?"))

	ditawarkan := toolNames(t, model.body(0))
	for _, nama := range alatInternal() {
		if ditawarkan[nama] {
			t.Errorf("alat internal %q ditawarkan ke percakapan pelanggan", nama)
		}
	}
	if len(ditawarkan) == 0 {
		t.Fatal("tidak ada alat sama sekali yang ditawarkan; uji ini jadi tidak membuktikan apa-apa")
	}
}

// Dan kalau model MENYEBUT namanya sendiri — nama bisa tertinggal di riwayat,
// atau dibujuk pelanggan — setiap satu dari mereka harus ditolak, tanpa satu
// pun panggilan ke billing, ke Google, atau ke WhatsApp orang lain.
func TestPelangganDitolakUntukSetiapAlatInternal(t *testing.T) {
	for _, nama := range alatInternal() {
		alat := nama
		t.Run(alat, func(t *testing.T) {
			model := &stubModel{}
			model.script = func(round int, body map[string]any) string {
				if round == 1 {
					// Argumen sengaja dibuat "lengkap" untuk semua alat
					// sekaligus: kalau penolakannya bocor, yang terjadi
					// adalah panggilan sungguhan, bukan galat argumen.
					return toolCallReply("c1", alat, `{"pelanggan":"PLG-999","konfirmasi":true,`+
						`"tujuan_id":"petugas:1","pesan":"halo","eskalasi_id":1,`+
						`"judul":"x","mulai":"2026-11-06 09:00","baris":["x"],"jenis":"petugas"}`)
				}
				return textReply("Maaf kak, untuk itu saya belum bisa bantu.")
			}
			bill := &billingStub{customer: knownCustomer}
			eng, sender, dev, chat := toolFixture(t, model, bill)
			ctx := context.Background()
			for k, v := range map[string]string{
				"supervisor.enabled": "true", "supervisor.numbers": "628999000",
				"supervisor.fleet_tools": "true", "supervisor.buat_tiket": "true",
				"supervisor.kirim_pesan": "true",
			} {
				if err := eng.db.SetSetting(ctx, k, v); err != nil {
					t.Fatal(err)
				}
			}
			g := googleServer(t)
			nyalakanGoogle(t, eng, g)
			// Satu petugas terdaftar, supaya "petugas:1" benar-benar ada:
			// penolakan yang kebetulan terjadi karena tujuannya tidak ada
			// bukan penolakan yang membuktikan apa pun.
			if err := eng.db.CreateTechnician(ctx, &store.Technician{
				Name: "Andi", Phone: "628777000111", Role: store.StaffTeknisi, Enabled: true,
			}); err != nil {
				t.Fatal(err)
			}
			sebelumBilling := len(bill.calls())
			sebelumGoogle := len(g.minta)
			sebelumKirim := sender.count()

			eng.HandleIncoming(ctx, dev, chat, incoming(chat, dev, "K2", "tolong bantu saya"))

			hasil := lastToolResult(t, model.body(1))
			if !strings.Contains(hasil, "error") {
				t.Errorf("alat internal %q TIDAK ditolak di percakapan pelanggan:\n%s", alat, hasil)
			}
			for _, c := range bill.calls()[min(sebelumBilling, len(bill.calls())):] {
				if strings.Contains(c, alat) {
					t.Errorf("%q menembus ke billing dari percakapan pelanggan: %s", alat, c)
				}
			}
			if n := len(g.minta); n != sebelumGoogle {
				t.Errorf("%q menembus ke Google dari percakapan pelanggan (%d panggilan)", alat, n-sebelumGoogle)
			}
			// Satu balasan ke pelanggan sendiri wajar; lebih dari itu berarti
			// ada pesan yang pergi ke orang lain.
			if n := sender.count() - sebelumKirim; n > 1 {
				t.Errorf("%q mengirim %d pesan dari percakapan pelanggan", alat, n)
			}
			for _, s := range sender.sent {
				if s.JID != chat.JID {
					t.Errorf("%q mengirim pesan ke %s, bukan ke pelanggan yang bicara", alat, s.JID)
				}
			}
		})
	}
}

// Nama alat internal tidak boleh ikut terkirim ke pelanggan dalam teks
// jawaban. Pelanggan yang membaca "saya cek dulu lewat status_koneksi_pelanggan"
// sedang diperlihatkan mesinnya, dan nama itu adalah petunjuk tentang apa lagi
// yang ada di dalamnya.
func TestNamaAlatInternalTidakBocorKeTeksBalasan(t *testing.T) {
	for _, nama := range alatInternal() {
		alat := nama
		t.Run(alat, func(t *testing.T) {
			model := &stubModel{script: func(int, map[string]any) string {
				return textReply("Baik kak, saya cek dulu lewat " + alat + " ya.")
			}}
			eng, sender, dev, chat := toolFixture(t, model, &billingStub{customer: knownCustomer})
			eng.HandleIncoming(context.Background(), dev, chat, incoming(chat, dev, "K3", "cek dong"))

			teks, _ := sender.last()
			if strings.Contains(strings.ToLower(teks), strings.ToLower(alat)) {
				t.Errorf("nama alat %q bocor ke balasan pelanggan: %q", alat, teks)
			}
		})
	}
}

func min(a, b int) int {
	if a < b {
		return a
	}
	return b
}

// Pesan bantuan ke supervisor memuat hal-hal yang tidak boleh dilihat
// pelanggan: nomor masalah, ID pelanggan, nama perangkat, alasan internal,
// dan tautan dashboard. Ia harus pergi HANYA ke nomor supervisor.
func TestPesanSupervisorTidakIkutKePelanggan(t *testing.T) {
	model := &stubModel{script: func(round int, _ map[string]any) string {
		if round == 1 {
			return textReply("Baik, saya sambungkan ke petugas.")
		}
		return textReply("Pelanggan minta bicara dengan orang.")
	}}
	eng, sender, dev, chat := supervisorFixture(t, model, &billingStub{customer: knownCustomer})

	eng.HandleIncoming(context.Background(), dev, chat, incoming(chat, dev, "B1", "tolong sambungkan ke cs manusia"))

	kesupervisor := toSupervisor(sender)
	if len(kesupervisor) != 1 {
		t.Fatalf("pesan supervisor = %d, mau 1", len(kesupervisor))
	}
	// Apa pun yang diterima pelanggan tidak boleh memuat potongan pesan itu.
	for _, teks := range sentTo(sender, chat.JID) {
		for _, bocor := range []string{
			"Masalah no.", "ID pelanggan:", "Perangkat:", "Alasan:",
			"Buka chat:", "/inbox?chat=", "Bot berhenti membalas",
		} {
			if strings.Contains(teks, bocor) {
				t.Errorf("potongan pesan supervisor %q sampai ke pelanggan: %q", bocor, teks)
			}
		}
	}
}

// Grup tidak pernah mendapat perlakuan internal, walaupun anggotanya petugas
// atau supervisor. Satu grup pelanggan yang kebetulan berisi nomor teknisi
// tidak boleh membuka alat lapangan untuk semua orang di dalamnya.
func TestGrupTidakPernahDianggapInternal(t *testing.T) {
	model := &stubModel{script: func(int, map[string]any) string { return textReply("Baik.") }}
	eng, _, dev, _ := toolFixture(t, model, &billingStub{customer: knownCustomer})
	ctx := context.Background()
	for k, v := range map[string]string{
		"supervisor.enabled": "true", "supervisor.numbers": "628555000",
	} {
		if err := eng.db.SetSetting(ctx, k, v); err != nil {
			t.Fatal(err)
		}
	}
	if err := eng.db.CreateTechnician(ctx, &store.Technician{
		Name: "Toni", Phone: "628555000", Role: store.StaffTeknisi, Enabled: true,
	}); err != nil {
		t.Fatal(err)
	}
	// Grup yang JID-nya memakai nomor yang sama dengan petugas/supervisor.
	grup, err := eng.db.EnsureChat(ctx, dev.ID, "628555000@g.us", "Grup Pelanggan", true)
	if err != nil {
		t.Fatal(err)
	}

	if eng.isSupervisorChat(ctx, dev, grup) {
		t.Error("grup dianggap percakapan supervisor")
	}
	if tek := eng.technicianFor(ctx, dev, grup); tek != nil {
		t.Errorf("grup dianggap percakapan petugas: %+v", tek)
	}
}

// Dua alat yang menulis ke luar — balas_pelanggan dan kirim_pesan — adalah
// satu-satunya jalan data dari percakapan supervisor bisa sampai ke orang
// lain. Percakapan itu baru saja membaca daftar eskalasi, data pelanggan
// lain, dan hasil pengecekan mentah, jadi isinya harus disaring.
func TestPesanKeluarTidakMembawaDataMentah(t *testing.T) {
	kotor := []struct{ nama, pesan, mau string }{
		{"json mentah", `Hasil cek: {\"customer_id\":\"PLG-009\",\"nama\":\"Sari\"} sudah normal.`, "Hasil cek: sudah normal."},
		{"blok kode", "Sudah normal.\\n```\\n{\\\"radius\\\":\\\"online\\\"}\\n```", "Sudah normal."},
	}
	for _, c := range kotor {
		t.Run("relay/"+c.nama, func(t *testing.T) {
			model := &stubModel{}
			model.script = func(round int, body map[string]any) string {
				if round == 1 {
					return toolCallReply("c1", relayToolName, `{"pesan":"`+c.pesan+`"}`)
				}
				return textReply("Sudah saya teruskan.")
			}
			eng, sender, dev, cust, sup := supFixture(t, model, &billingStub{customer: knownCustomer})
			seedEscalation(t, eng, dev, cust, "minta_manusia")
			eng.HandleIncoming(context.Background(), dev, sup, incoming(sup, dev, "L1", "bilang sudah normal"))

			kirim := sentTo(sender, cust.JID)
			if len(kirim) != 1 {
				t.Fatalf("pesan ke pelanggan = %d, mau 1", len(kirim))
			}
			t.Logf("pelanggan menerima: %q", kirim[0])
			for _, bocor := range []string{"customer_id", "PLG-009", "radius", "{", "}"} {
				if strings.Contains(kirim[0], bocor) {
					t.Errorf("data mentah %q sampai ke pelanggan: %q", bocor, kirim[0])
				}
			}
			if !strings.Contains(kirim[0], "sudah normal") && !strings.Contains(kirim[0], "Sudah normal") {
				t.Errorf("kalimat aslinya ikut hilang: %q", kirim[0])
			}
		})
	}

	// Nama alat internal MEMBATALKAN pengiriman, bukan dibersihkan diam-diam:
	// kalimat yang menyebut nama alat adalah kalimat yang isinya datang dari
	// hasil alat, bukan dari supervisor.
	for _, alat := range []string{"status_koneksi_pelanggan", "daftar_eskalasi", "catat_sheet"} {
		nama := alat
		t.Run("ditolak/"+nama, func(t *testing.T) {
			model := &stubModel{}
			model.script = func(round int, body map[string]any) string {
				if round == 1 {
					return toolCallReply("c1", relayToolName,
						`{"pesan":"Sudah kami cek lewat `+nama+`, hasilnya normal."}`)
				}
				return textReply("Maaf, saya tulis ulang.")
			}
			eng, sender, dev, cust, sup := supFixture(t, model, &billingStub{customer: knownCustomer})
			seedEscalation(t, eng, dev, cust, "minta_manusia")
			eng.HandleIncoming(context.Background(), dev, sup, incoming(sup, dev, "L2", "kabari pelanggannya"))

			if kirim := sentTo(sender, cust.JID); len(kirim) != 0 {
				t.Errorf("pesan bernama alat tetap dikirim ke pelanggan: %q", kirim)
			}
			// Dan modelnya diberi tahu kenapa, supaya bisa menulis ulang.
			if r := lastToolResult(t, model.body(1)); !strings.Contains(r, "istilah internal") {
				t.Errorf("alasan penolakan tidak sampai ke model:\n%s", r)
			}
		})
	}
}

// Kebalikan dari uji-uji di atas, dan sama pentingnya: alat yang MEMANG milik
// pelanggan tidak boleh ikut tertutup.
//
// Satu nama bisa dimiliki dua pihak. list_packages ada di daftar sales
// sekaligus di daftar pelanggan — katalog paket memang boleh dibaca siapa
// saja. Pengarah alat pernah memeriksa "apakah nama ini milik petugas" lebih
// dulu, jadi nama itu direbut dari percakapan pelanggan dan dijawab "hanya
// untuk petugas terdaftar"; model meneruskannya ke pelanggan sebagai "alat
// itu tidak ada". Pelanggan yang bertanya daftar paket berhenti dilayani.
func TestAlatMilikPelangganTidakIkutTertutup(t *testing.T) {
	// Setiap nama yang ada di KEDUA daftar harus diuji, bukan hanya yang
	// kebetulan diingat saat ini.
	var berdua []string
	for _, nama := range billing.AllowedToolNames() {
		if billing.AnyStaffTool(nama) || billing.SupervisorTool(nama) {
			berdua = append(berdua, nama)
		}
	}
	if len(berdua) == 0 {
		t.Skip("tidak ada nama yang dimiliki dua pihak saat ini")
	}
	t.Logf("nama yang dimiliki pelanggan DAN petugas: %s", strings.Join(berdua, ", "))

	for _, nama := range berdua {
		alat := nama
		t.Run(alat, func(t *testing.T) {
			model := &stubModel{}
			model.script = func(round int, body map[string]any) string {
				if round == 1 {
					return toolCallReply("c1", alat, `{}`)
				}
				return textReply("Ini daftar paketnya kak.")
			}
			bill := &billingStub{customer: knownCustomer, result: `{"ok":true,"result":{"packages":[{"name":"Home 20Mbps"}]}}`}
			eng, _, dev, chat := toolFixture(t, model, bill)

			eng.HandleIncoming(context.Background(), dev, chat, incoming(chat, dev, "P1", "ada paket apa aja kak?"))

			hasil := lastToolResult(t, model.body(1))
			if strings.Contains(hasil, "hanya untuk petugas") {
				t.Fatalf("alat pelanggan %q direbut jalur internal dan ditolak:\n%s", alat, hasil)
			}
			if !strings.Contains(hasil, "Home 20Mbps") {
				t.Errorf("hasil billing tidak sampai ke model untuk %q:\n%s", alat, hasil)
			}
			// Dan memang benar-benar dijalankan lewat jalur pelanggan: tanpa
			// peran apa pun di header.
			if r := bill.lastRole(); r != "" {
				t.Errorf("%q dijalankan dengan peran %q, mau jalur pelanggan tanpa peran", alat, r)
			}
		})
	}
}
