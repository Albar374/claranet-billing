package bot

import (
	"context"
	"testing"
	"time"

	"github.com/ragil/myasistant/internal/store"
)

// Kunci tugas ditentukan kode. Kunci asing tidak boleh lolos, karena tugas
// yang tersimpan tapi tidak ada kodenya berarti operator mengira ada
// pekerjaan berjalan padahal tidak.
func TestKatalogTugasHanyaKunciDikenal(t *testing.T) {
	if !ValidAgentTask(TaskIsolir) {
		t.Error("cek_isolir seharusnya dikenal")
	}
	for _, bad := range []string{"", "  ", "cek_apa_saja", "CEK_ISOLIR", "isolir"} {
		if ValidAgentTask(bad) {
			t.Errorf("kunci %q seharusnya ditolak", bad)
		}
	}
	kat := AgentTaskCatalog()
	if len(kat) == 0 {
		t.Fatal("katalog kosong")
	}
	for _, task := range kat {
		if task.Key == "" || task.Label == "" || task.Desc == "" {
			t.Errorf("tugas tidak lengkap: %+v", task)
		}
	}
}

// Tugas hanya berjalan kalau ada agen yang memegangnya, dan hanya sekali per
// jeda. Tanpa dua pagar itu, satu tugas latar bisa memanggil billing setiap
// tick penjadwal.
func TestTugasIsolirButuhPemegangDanJeda(t *testing.T) {
	model := &stubModel{}
	eng, _, _, _ := toolFixture(t, model, &billingStub{})
	ctx := context.Background()
	now := time.Now()

	// Tanpa agen yang memegang tugas: tidak pernah jatuh tempo.
	if eng.IsolirDue(ctx, now) {
		t.Error("tugas jatuh tempo padahal tidak ada agen yang memegangnya")
	}

	a := mkAgen(t, eng, "Pengawas", "Kamu pengawas.")
	a.Tasks = []string{TaskIsolir}
	if err := eng.db.UpdateAgent(ctx, a); err != nil {
		t.Fatal(err)
	}
	if !eng.IsolirDue(ctx, now) {
		t.Error("tugas tidak jatuh tempo padahal ada pemegang dan belum pernah jalan")
	}

	// Sesudah satu putaran, belum jatuh tempo lagi sebelum jedanya lewat.
	if _, err := eng.RunIsolir(ctx); err != nil {
		t.Fatalf("RunIsolir: %v", err)
	}
	if eng.IsolirDue(ctx, now) {
		t.Error("tugas jatuh tempo lagi tepat setelah dijalankan")
	}
	if !eng.IsolirDue(ctx, now.Add(isolirInterval+time.Minute)) {
		t.Error("tugas tidak jatuh tempo setelah jedanya lewat")
	}
}

// Agen yang nonaktif tidak memegang tugas apa pun, meski kolomnya terisi.
func TestTugasAgenNonaktifTidakDihitung(t *testing.T) {
	model := &stubModel{}
	eng, _, _, _ := toolFixture(t, model, &billingStub{})
	ctx := context.Background()
	a := mkAgen(t, eng, "Pengawas", "Kamu pengawas.")
	a.Tasks = []string{TaskIsolir}
	a.Enabled = false
	if err := eng.db.UpdateAgent(ctx, a); err != nil {
		t.Fatal(err)
	}
	got, err := eng.db.AgentsWithTask(ctx, TaskIsolir)
	if err != nil {
		t.Fatal(err)
	}
	if len(got) != 0 {
		t.Errorf("agen nonaktif ikut terhitung memegang tugas: %d", len(got))
	}
	if eng.IsolirDue(ctx, time.Now()) {
		t.Error("tugas jatuh tempo padahal pemegangnya nonaktif")
	}
}

// Daftar tugas bertahan melewati simpan dan baca ulang, dan baris lama tanpa
// kolom tugas terbaca sebagai daftar kosong, bukan nil yang bikin panik.
func TestTugasTersimpanDanTerbaca(t *testing.T) {
	model := &stubModel{}
	eng, _, _, _ := toolFixture(t, model, &billingStub{})
	ctx := context.Background()

	a := &store.Agent{Name: "Dengan Tugas", Model: "m", SystemPrompt: "p",
		MaxTokens: 100, HistoryLimit: 5, Enabled: true, Tasks: []string{TaskIsolir}}
	if err := eng.db.CreateAgent(ctx, a); err != nil {
		t.Fatal(err)
	}
	ulang, err := eng.db.AgentByID(ctx, a.ID)
	if err != nil {
		t.Fatal(err)
	}
	if len(ulang.Tasks) != 1 || ulang.Tasks[0] != TaskIsolir {
		t.Errorf("tugas setelah dibaca ulang = %v", ulang.Tasks)
	}

	polos := mkAgen(t, eng, "Tanpa Tugas", "p")
	ulang2, err := eng.db.AgentByID(ctx, polos.ID)
	if err != nil {
		t.Fatal(err)
	}
	if ulang2.Tasks == nil {
		t.Error("tugas kosong terbaca nil, mau daftar kosong")
	}
	if len(ulang2.Tasks) != 0 {
		t.Errorf("agen tanpa tugas punya %v", ulang2.Tasks)
	}
}

// Pembaca jawaban diuji terhadap BENTUK NYATA yang dikirim gerbang billing,
// disalin dari app/Services/IntegrasiGateway.php pada repo billing. Versi
// pertama pembaca ini ditulis dari dugaan dan mencari service_status di
// bawah kunci "pelanggan" pada jawaban cek_pelanggan, padahal jawaban itu
// rata; akibatnya tugas berjalan tanpa pernah menemukan apa-apa.
func TestBacaStatusIsolirDariBentukNyata(t *testing.T) {
	for _, c := range []struct {
		nama       string
		jawab      string
		mauStatus  string
		mauOnline  bool
		mauTerbaca bool
	}{
		{
			nama: "isolir tapi sesi masih online",
			jawab: `{"pelanggan":{"customer_id":"PLG-007","name":"Budi","service_status":"isolir"},
			         "radius":{"status":"online","bisa_dicek":true,"ip":"10.1.1.9"},
			         "onu":{"status":"online"},
			         "layanan":{"status":"active","service_status":"isolir"}}`,
			mauStatus: "isolir", mauOnline: true, mauTerbaca: true,
		},
		{
			nama: "isolir dan sudah terputus",
			jawab: `{"radius":{"status":"offline","bisa_dicek":true},
			         "layanan":{"status":"active","service_status":"isolir"}}`,
			mauStatus: "isolir", mauOnline: false, mauTerbaca: true,
		},
		{
			nama: "aktif dan online, bukan temuan",
			jawab: `{"radius":{"status":"online","bisa_dicek":true},
			         "layanan":{"status":"active","service_status":"aktif"}}`,
			mauStatus: "aktif", mauOnline: true, mauTerbaca: true,
		},
		{
			nama: "RADIUS tidak terjangkau: jangan dipercaya",
			jawab: `{"radius":{"status":"unknown","bisa_dicek":false},
			         "layanan":{"service_status":"isolir"}}`,
			mauStatus: "isolir", mauOnline: false, mauTerbaca: false,
		},
		{
			nama:      "pelanggan tidak ditemukan",
			jawab:     `{"error":"Pelanggan 'X' tidak ditemukan."}`,
			mauStatus: "", mauOnline: false, mauTerbaca: false,
		},
		{
			nama:      "service_status hanya di blok pelanggan",
			jawab:     `{"pelanggan":{"service_status":"isolir"},"radius":{"status":"online","bisa_dicek":true}}`,
			mauStatus: "isolir", mauOnline: true, mauTerbaca: true,
		},
	} {
		model := &stubModel{}
		eng, _, _, _ := toolFixture(t, model, &billingStub{result: c.jawab})
		bc := eng.activeBilling(context.Background())
		if bc == nil {
			t.Fatal("billing stub tidak aktif")
		}
		status, online, ok := eng.statusPelanggan(context.Background(), bc, "628111222", "PLG-007")
		if status != c.mauStatus || online != c.mauOnline || ok != c.mauTerbaca {
			t.Errorf("%s: status=%q online=%v terbaca=%v, mau %q/%v/%v",
				c.nama, status, online, ok, c.mauStatus, c.mauOnline, c.mauTerbaca)
		}
	}
}
