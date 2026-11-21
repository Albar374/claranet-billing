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

// hasilCoverage menyusun jawaban cek_coverage dengan bentuk yang sama persis
// dengan yang dikembalikan CoverageService di billing: lima ODP, sepuluh
// pelanggan beserta redamannya, dan satu kesimpulan yang sudah jadi.
//
// Ditulis sebagai JSON mentah, bukan struct, karena yang diuji di sini justru
// apakah bentuk MILIK BILLING selamat melewati pipa ini — struct lokal akan
// menguji struct lokal.
func hasilCoverage() string {
	var odp []string
	for i := 1; i <= 5; i++ {
		odp = append(odp, `{"id":`+strconv.Itoa(i)+`,"nama":"ODP-CV-`+strconv.Itoa(i)+
			`","alamat":"Jl. Contoh No. `+strconv.Itoa(i)+`","lat":-6.2,"lng":106.8,"jarak":`+
			strconv.Itoa(i*60)+`,"kapasitas":8,"terpakai":`+strconv.Itoa(i)+`,"sisa":`+
			strconv.Itoa(8-i)+`,"rx_rata":-23.4,"rx_level":"baik"}`)
	}
	var cust []string
	for i := 1; i <= 10; i++ {
		cust = append(cust, `{"nama":"Pe***** Co****** `+strconv.Itoa(i)+
			`","lat":-6.2,"lng":106.8,"jarak":`+strconv.Itoa(i*20)+`,"rx":-22.`+strconv.Itoa(i)+
			`,"rx_level":"baik","odp":"ODP-CV-1","status":"Aktif"}`)
	}
	return `{"titik":{"lat":-6.2,"lng":106.8},` +
		`"status":{"kode":"tercover","label":"Tercover","pesan":"ODP ODP-CV-1 berjarak ±60 m dan masih ada port kosong."},` +
		`"rekomendasi":{"kode":"tercover","label":"Tercover",` +
		`"ringkas":"Tercover. ODP ODP-CV-1 berjarak ±60 m dan masih ada port kosong.",` +
		`"bukti":["ODP terdekat ODP-CV-1 ±60 m, sisa 7 port","10 pelanggan dalam 500 m (semuanya aktif)",` +
		`"Redaman pelanggan sekitar rata-rata -22.55 dBm (baik), terburuk -22.9 dBm, terbaik -22.1 dBm"],` +
		`"tindakan":"Bisa dijadwalkan pemasangan."},` +
		`"odps":[` + strings.Join(odp, ",") + `],` +
		`"customers":[` + strings.Join(cust, ",") + `]}`
}

// Seluruh isi jawaban coverage harus sampai utuh ke model: lima ODP, sepuluh
// pelanggan BESERTA redamannya, dan kesimpulannya.
//
// Yang diuji terutama pemotongan. Hasil alat dipangkas di MaxResultChars, dan
// pemangkasan yang memotong daftar pelanggan tidak menimbulkan galat apa pun —
// bot hanya menyebut lebih sedikit orang daripada yang diminta, dan tidak ada
// yang tahu sampai ada yang menghitungnya.
func TestCoverageUtuhSampaiKeModel(t *testing.T) {
	model := &stubModel{}
	model.script = func(round int, body map[string]any) string {
		if round == 1 {
			return toolCallReply("c1", "cek_coverage", `{"lat":-6.2,"lng":106.8}`)
		}
		return textReply("ODP terdekat ODP-CV-1, 60 m, sisa 7 port. Tercover, bisa dijadwalkan pemasangan.")
	}
	bill := &billingStub{result: hasilCoverage()}
	eng, _, dev, chat := toolFixture(t, model, bill)
	ctx := context.Background()
	if err := eng.db.CreateTechnician(ctx, &store.Technician{
		Name: "Toni Lapangan", Phone: "628111222", Role: store.StaffTeknisi, Enabled: true,
	}); err != nil {
		t.Fatal(err)
	}

	eng.HandleIncoming(ctx, dev, chat, incoming(chat, dev, "CV1", "cek coverage di -6.2, 106.8"))

	hasil := lastToolResult(t, model.body(1))
	// Ukurannya dicatat supaya jarak ke batas pemotongan terlihat: nama dan
	// alamat ODP sungguhan lebih panjang daripada contoh di sini, dan
	// pemotongan tidak menimbulkan galat apa pun — ia hanya membuat bot
	// menyebut lebih sedikit orang daripada yang diminta.
	t.Logf("hasil coverage %d karakter, batas %d", len([]rune(hasil)), billing.MaxResultChars)
	if strings.Contains(hasil, `"truncated":true`) {
		t.Fatalf("hasil coverage dipotong sebelum sampai ke model:\n%s", hasil)
	}
	var out struct {
		Odps      []map[string]any `json:"odps"`
		Customers []struct {
			Nama  string   `json:"nama"`
			Jarak int      `json:"jarak"`
			RX    *float64 `json:"rx"`
		} `json:"customers"`
		Rekomendasi struct {
			Kode     string   `json:"kode"`
			Ringkas  string   `json:"ringkas"`
			Bukti    []string `json:"bukti"`
			Tindakan string   `json:"tindakan"`
		} `json:"rekomendasi"`
	}
	if err := json.Unmarshal([]byte(hasil), &out); err != nil {
		t.Fatalf("hasil coverage tidak utuh sebagai JSON (kemungkinan terpotong): %v\n%s", err, hasil)
	}
	if len(out.Odps) != 5 {
		t.Errorf("ODP sampai ke model = %d, mau 5", len(out.Odps))
	}
	if len(out.Customers) != 10 {
		t.Fatalf("pelanggan terdekat sampai ke model = %d, mau 10", len(out.Customers))
	}
	for i, c := range out.Customers {
		if c.RX == nil {
			t.Errorf("pelanggan ke-%d sampai tanpa redaman", i+1)
		}
		if !strings.Contains(c.Nama, "*") {
			t.Errorf("nama pelanggan ke-%d tidak tersensor: %q", i+1, c.Nama)
		}
	}
	if out.Rekomendasi.Kode != "tercover" || out.Rekomendasi.Tindakan == "" || len(out.Rekomendasi.Bukti) == 0 {
		t.Errorf("kesimpulan tidak sampai utuh: %+v", out.Rekomendasi)
	}
}

// Persona teknisi harus menyuruh bot menyampaikan ketiga bagian itu. Data yang
// lengkap tidak ada gunanya kalau model tidak tahu ia harus mengirimkannya.
func TestPersonaMenyuruhKirimOdpPelangganDanKesimpulan(t *testing.T) {
	for peran, prompt := range map[string]string{
		"teknisi":  technicianChatPrompt,
		"helpdesk": helpdeskChatPrompt,
		"sales":    salesChatPrompt,
		"admin":    adminChatPrompt,
	} {
		for _, wajib := range []string{
			"5 ODP terdekat",
			"10 pelanggan terdekat",
			"REDAMAN",
			"rekomendasi",
			"JANGAN menyimpulkan sendiri",
		} {
			if !strings.Contains(prompt, wajib) {
				t.Errorf("persona %s tidak memuat %q", peran, wajib)
			}
		}
	}
}
