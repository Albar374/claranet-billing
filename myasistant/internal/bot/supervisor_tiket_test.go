package bot

import (
	"context"
	"strings"
	"testing"
)

// Membuat tiket adalah satu-satunya hal yang boleh ditulis percakapan
// supervisor ke billing, dan setiap lapis yang menahannya diuji di sini:
// katalog, saklar aplikasi ini, dan jalur eksekusinya.
func TestBuatTiketOptInDanHanyaSupervisor(t *testing.T) {
	model := &stubModel{}
	model.script = func(round int, body map[string]any) string {
		if round == 1 {
			return toolCallReply("c1", "buat_tiket",
				`{"pelanggan":"CUST-1","judul":"Internet putus","keterangan":"Jadwalkan kunjungan besok pagi"}`)
		}
		return textReply("Tiket sudah dibuat, pak.")
	}
	bill := &billingStub{customer: knownCustomer,
		result: `{"ok":true,"result":{"ok":true,"tiket":"TKT-00412","status":"open","pelanggan":{"customer_id":"CUST-1","nama":"Budi"}}}`}
	eng, _, dev, cust, sup := supFixture(t, model, bill)
	ctx := context.Background()

	// Mati secara bawaan: alatnya tidak ditawarkan sama sekali.
	eng.HandleIncoming(ctx, dev, sup, incoming(sup, dev, "T1", "buatkan tiket untuk CUST-1"))
	if toolNames(t, model.body(0))["buat_tiket"] {
		t.Error("buat_tiket ditawarkan padahal supervisor.buat_tiket mati")
	}
	// Dan kalau model menyebut namanya juga — nama bisa tertinggal di riwayat
	// dari giliran sebelumnya — billing tidak pernah dipanggil.
	if r := lastToolResult(t, model.body(1)); !strings.Contains(r, "tidak diaktifkan") {
		t.Errorf("saklar mati tidak menahan eksekusinya:\n%s", r)
	}
	for _, c := range bill.calls() {
		if strings.Contains(c, "buat_tiket") {
			t.Fatalf("billing dipanggil untuk buat_tiket padahal saklarnya mati: %s", c)
		}
	}

	// Dinyalakan: ditawarkan, dijalankan dengan peran supervisor, dan hasilnya
	// kembali ke model dengan nomor tiketnya utuh.
	if err := eng.db.SetSetting(ctx, "supervisor.buat_tiket", "true"); err != nil {
		t.Fatal(err)
	}
	model2 := &stubModel{}
	model2.script = func(round int, body map[string]any) string {
		if round == 1 {
			return toolCallReply("c1", "buat_tiket",
				`{"pelanggan":"CUST-1","judul":"Internet putus","keterangan":"Jadwalkan kunjungan besok pagi"}`)
		}
		return textReply("Tiket TKT-00412 sudah dibuat, belum ditugaskan ke teknisi.")
	}
	eng.ai = newStubClient(t, model2)
	eng.HandleIncoming(ctx, dev, sup, incoming(sup, dev, "T2", "gangguan CUST-1 jadwalkan visit besok dan buatkan tiket"))

	if !toolNames(t, model2.body(0))["buat_tiket"] {
		t.Fatalf("buat_tiket tidak ditawarkan setelah saklarnya hidup: %v", toolNames(t, model2.body(0)))
	}
	if got := bill.lastRole(); got != "supervisor" {
		t.Errorf("X-Peran = %q, mau \"supervisor\"", got)
	}
	if r := lastToolResult(t, model2.body(1)); !strings.Contains(r, "TKT-00412") {
		t.Errorf("hasil billing tidak sampai ke model:\n%s", r)
	}

	// Percakapan pelanggan tidak pernah bisa membuat tiket, saklar hidup pun.
	before := len(bill.calls())
	model3 := &stubModel{}
	model3.script = func(round int, body map[string]any) string {
		if round == 1 {
			return toolCallReply("c1", "buat_tiket", `{"pelanggan":"CUST-9","judul":"minta tiket"}`)
		}
		return textReply("Maaf, ada yang bisa dibantu?")
	}
	eng.ai = newStubClient(t, model3)
	eng.HandleIncoming(ctx, dev, cust, incoming(cust, dev, "T3", "buatkan saya tiket gangguan dong"))
	if r := lastToolResult(t, model3.body(1)); !strings.Contains(r, "hanya untuk supervisor") {
		t.Errorf("pelanggan menembus buat_tiket:\n%s", r)
	}
	if n := len(bill.calls()); n != before {
		t.Errorf("billing dipanggil %d kali dari chat pelanggan", n-before)
	}
}

// Pesan bantuan ke supervisor hanya menawarkan pembuatan tiket kalau alatnya
// memang hidup. Menawarkan lalu menolak lebih buruk daripada diam: supervisor
// berhenti membuka dashboard karena percaya kalimat itu.
func TestPesanSupervisorMenyebutTiketHanyaSaatAktif(t *testing.T) {
	naikkan := func(t *testing.T, aktif bool) string {
		t.Helper()
		model := &stubModel{script: func(round int, _ map[string]any) string {
			if round == 1 {
				return textReply("Baik, saya sambungkan ke petugas.")
			}
			return textReply("Pelanggan minta bicara dengan orang.")
		}}
		eng, sender, dev, chat := supervisorFixture(t, model, &billingStub{customer: knownCustomer})
		if aktif {
			if err := eng.db.SetSetting(context.Background(), "supervisor.buat_tiket", "true"); err != nil {
				t.Fatal(err)
			}
		}
		eng.HandleIncoming(context.Background(), dev, chat, incoming(chat, dev, "C1", "tolong sambungkan ke cs manusia"))
		msgs := toSupervisor(sender)
		if len(msgs) != 1 {
			t.Fatalf("pesan supervisor = %d", len(msgs))
		}
		return msgs[0]
	}

	mati := naikkan(t, false)
	if strings.Contains(strings.ToLower(mati), "tiket") {
		t.Errorf("pesan menyebut tiket padahal saklarnya mati:\n%s", mati)
	}

	hidup := naikkan(t, true)
	t.Logf("pesan saat aktif:\n%s", hidup)
	for _, want := range []string{"tiket", "kunjungan"} {
		if !strings.Contains(strings.ToLower(hidup), want) {
			t.Errorf("pesan tidak menyebut %q:\n%s", want, hidup)
		}
	}
	if n := len([]rune(hidup)); n > supervisorMessageLimit {
		t.Errorf("pesan %d rune, melebihi batas %d", n, supervisorMessageLimit)
	}
}

// Nomor yang terdaftar sebagai supervisor DAN pelanggan selalu dilayani
// sebagai supervisor — urutannya memang begitu, dan itu yang diinginkan.
// Akibatnya: apa pun yang tidak ada di daftar supervisor hilang sama sekali
// untuk orang itu. Cek jangkauan dulu termasuk yang hilang.
func TestSupervisorBisaCekJangkauan(t *testing.T) {
	coverage := `{"titik":{"lat":-6.2,"lng":106.8},` +
		`"rekomendasi":{"kode":"tercover","label":"Tercover","ringkas":"Tercover. ODP ODP-1 berjarak ±60 m.",` +
		`"bukti":["ODP terdekat ODP-1 ±60 m, sisa 7 port"],"tindakan":"Bisa dijadwalkan pemasangan."},` +
		`"odps":[{"nama":"ODP-1","jarak":60,"sisa":7}],` +
		`"customers":[{"nama":"Bu** Sa*****","jarak":20,"rx":-22.5,"rx_level":"baik"}]}`

	model := &stubModel{}
	model.script = func(round int, body map[string]any) string {
		if round == 1 {
			return toolCallReply("c1", coverageToolName, `{"lat":-6.2,"lng":106.8}`)
		}
		return textReply("Tercover, pak. ODP-1 sekitar 60 m, sisa 7 port.")
	}
	bill := &billingStub{customer: knownCustomer, result: coverage}
	eng, _, dev, _, sup := supFixture(t, model, bill)
	ctx := context.Background()
	if err := eng.db.SetSetting(ctx, "supervisor.fleet_tools", "true"); err != nil {
		t.Fatal(err)
	}

	eng.HandleIncoming(ctx, dev, sup, incoming(sup, dev, "CV1", "cek coverage di -6.2, 106.8 dong"))

	ditawarkan := toolNames(t, model.body(0))
	if !ditawarkan[coverageToolName] {
		t.Fatalf("cek_coverage tidak ditawarkan ke supervisor: %v", ditawarkan)
	}
	// Parameternya harus ada. Ditawarkan tanpa parameter berarti model
	// memanggilnya tanpa koordinat, dan gagal setiap kali dengan galat yang
	// terdengar seperti alatnya rusak.
	tools, _ := model.body(0)["tools"].([]any)
	var punyaLat bool
	for _, raw := range tools {
		fn, _ := raw.(map[string]any)["function"].(map[string]any)
		if fn == nil || fn["name"] != coverageToolName {
			continue
		}
		par, _ := fn["parameters"].(map[string]any)
		props, _ := par["properties"].(map[string]any)
		_, punyaLat = props["lat"]
	}
	if !punyaLat {
		t.Error("cek_coverage ditawarkan ke supervisor tanpa parameter lat")
	}
	if got := bill.lastRole(); got != "supervisor" {
		t.Errorf("X-Peran = %q, mau \"supervisor\"", got)
	}
	if r := lastToolResult(t, model.body(1)); !strings.Contains(r, "ODP-1") || !strings.Contains(r, "rekomendasi") {
		t.Errorf("hasil jangkauan tidak sampai ke model:\n%s", r)
	}
	// Dan personanya memang menyuruh menyampaikan ketiga bagiannya.
	sys := model.body(0)["messages"].([]any)[0].(map[string]any)["content"].(string)
	for _, mau := range []string{"REDAMAN", "rekomendasi", "JANGAN menyimpulkan sendiri"} {
		if !strings.Contains(sys, mau) {
			t.Errorf("arahan supervisor tidak memuat %q", mau)
		}
	}
}
