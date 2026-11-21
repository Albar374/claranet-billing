package bot

import (
	"context"
	"encoding/json"
	"io"
	"net/http"
	"net/http/httptest"
	"strings"
	"sync"
	"testing"

	"github.com/ragil/myasistant/internal/billing"
	"github.com/ragil/myasistant/internal/store"
)

// ownerSummaryJSON mengikuti kontrak gerbang billing untuk ringkasan_bisnis.
const ownerSummaryJSON = `{"periode":"kemarin","periode_label":"Kemarin","dari":"20/11/2026","sampai":"20/11/2026",
 "per_perusahaan":{
  "a":{"perusahaan":"PGT Net","pembayaran_masuk":{"nominal":1500000,"jumlah":3},"tagihan_terbit":{"nominal":2250000.5,"jumlah":9},
       "tunggakan":{"nominal":750000,"jumlah_tagihan":4,"jumlah_pelanggan":3},"pelanggan":{"aktif":120,"isolir":4,"baru":2,"berhenti":1},"tiket":{"terbuka":5,"baru":2}},
  "b":{"perusahaan":"ClaraNet","error":"Koneksi database B gagal."}},
 "total":{"pembayaran_masuk":{"nominal":1500000,"jumlah":3},"tunggakan":{"nominal":750000,"jumlah_tagihan":4,"jumlah_pelanggan":3},"tidak_terbaca":["B"]},
 "catatan":"uji"}`

const ownerAnalyticsJSON = `{"per_perusahaan":{
  "a":{"perusahaan":"PGT Net","churn":{"per_level":{"tinggi":3,"sedang":10,"rendah":107}},
       "proyeksi":{"mrr":18000000,"proyeksi_bulan_depan":{"pemasukan":16500000,"tagihan":18500000},"piutang":{"total":4200000},"pendapatan_hilang_risiko_tinggi":450000}},
  "b":{"perusahaan":"ClaraNet","tersedia":false,"catatan":"Modul analitik belum tersedia."}}}`

// ownerBilling adalah gerbang billing palsu yang mengenal peran owner.
type ownerBilling struct {
	mu       sync.Mutex
	executed []string
	roles    []string
	lookups  int
	refuse   bool // jawab 403 seperti saklar owner billing mati
}

func (b *ownerBilling) handler(t *testing.T) http.HandlerFunc {
	t.Helper()
	return func(w http.ResponseWriter, r *http.Request) {
		w.Header().Set("Content-Type", "application/json")
		switch r.URL.Path {
		case "/api/integrasi/tools":
			if r.Header.Get("X-Peran") == "owner" {
				_, _ = io.WriteString(w, `{"tools":[
					{"type":"function","function":{"name":"ringkasan_bisnis","description":"Ringkasan","parameters":{"type":"object","properties":{"periode":{"type":"string"}}}}},
					{"type":"function","function":{"name":"tunggakan_teratas","description":"Tunggakan","parameters":{"type":"object"}}},
					{"type":"function","function":{"name":"kondisi_jaringan","description":"Jaringan","parameters":{"type":"object"}}},
					{"type":"function","function":{"name":"analitik_bisnis","description":"Analitik","parameters":{"type":"object"}}},
					{"type":"function","function":{"name":"run_sql","description":"SQL","parameters":{"type":"object"}}}
				]}`)
				return
			}
			_, _ = io.WriteString(w, `{"tools":[
				{"type":"function","function":{"name":"get_customer","description":"Detail pelanggan","parameters":{"type":"object"}}}
			]}`)
		case "/api/integrasi/tools/execute":
			raw, _ := io.ReadAll(r.Body)
			var req struct {
				Name string `json:"name"`
			}
			_ = json.Unmarshal(raw, &req)
			b.mu.Lock()
			b.executed = append(b.executed, req.Name)
			b.roles = append(b.roles, r.Header.Get("X-Peran"))
			refuse := b.refuse
			b.mu.Unlock()
			if refuse {
				w.WriteHeader(http.StatusForbidden)
				_, _ = io.WriteString(w, `{"ok":false,"kode":"peran_nonaktif","message":"Peran owner belum diaktifkan di billing."}`)
				return
			}
			res := `{"ok":true}`
			switch req.Name {
			case "ringkasan_bisnis":
				res = ownerSummaryJSON
			case "analitik_bisnis":
				res = ownerAnalyticsJSON
			}
			_, _ = io.WriteString(w, `{"ok":true,"name":"`+req.Name+`","company":null,"customer_id":null,"result":`+res+`}`)
		case "/api/integrasi/pelanggan/cari":
			b.mu.Lock()
			b.lookups++
			b.mu.Unlock()
			_, _ = io.WriteString(w, `{"ok":true,"count":0,"terverifikasi":false,"pelanggan":[]}`)
		case "/api/integrasi/petugas/cari":
			_, _ = io.WriteString(w, `{"ditemukan":false}`)
		default:
			w.WriteHeader(http.StatusNotFound)
		}
	}
}

func (b *ownerBilling) snapshot() ([]string, []string, int) {
	b.mu.Lock()
	defer b.mu.Unlock()
	return append([]string(nil), b.executed...), append([]string(nil), b.roles...), b.lookups
}

// ownerFixture: satu chat pelanggan (Budi) dan satu chat owner pada perangkat
// yang sama, mode owner aktif.
func ownerFixture(t *testing.T, model *stubModel, bill *ownerBilling) (*Engine, *fakeSender, *store.Device, *store.Chat, *store.Chat) {
	t.Helper()
	eng, sender, dev, cust := toolFixture(t, model, nil)
	srv := httptest.NewServer(bill.handler(t))
	t.Cleanup(srv.Close)
	eng.SetBilling(billing.New(srv.URL, "kunci-billing", nil))
	ctx := context.Background()
	owner, err := eng.db.EnsureChat(ctx, dev.ID, "628555000@s.whatsapp.net", "Pak Owner", false)
	if err != nil {
		t.Fatal(err)
	}
	for k, v := range map[string]string{"owner.enabled": "true", "owner.numbers": "628555000"} {
		if err := eng.db.SetSetting(ctx, k, v); err != nil {
			t.Fatal(err)
		}
	}
	return eng, sender, dev, cust, owner
}

// Owner dilayani mode owner: prompt owner, alat owner dari billing (yang lain
// disaring), tanpa pencarian pelanggan, dan alatnya jalan dengan X-Peran owner.
func TestOwnerChatMemakaiAlatOwner(t *testing.T) {
	model := &stubModel{}
	model.script = func(round int, _ map[string]any) string {
		if round == 1 {
			return toolCallReply("c1", "ringkasan_bisnis", `{"periode":"bulan_ini"}`)
		}
		return textReply("Pembayaran masuk PGT Net Rp1.500.000.")
	}
	bill := &ownerBilling{}
	eng, sender, dev, _, owner := ownerFixture(t, model, bill)

	eng.HandleIncoming(context.Background(), dev, owner, incoming(owner, dev, "O1", "pendapatan bulan ini berapa?"))

	if sender.count() != 1 {
		t.Fatalf("balasan = %d, mau 1", sender.count())
	}
	system := systemOf(t, model, 0)
	for _, want := range []string{"OWNER", "Rupiah", "BATAS TUGAS", "semua perusahaan"} {
		if !strings.Contains(system, want) {
			t.Errorf("prompt owner tidak memuat %q", want)
		}
	}
	tools := toolNames(t, model.body(0))
	for _, want := range billing.OwnerToolNames() {
		if !tools[want] {
			t.Errorf("alat %q tidak ditawarkan ke owner: %v", want, tools)
		}
	}
	for _, bad := range []string{"run_sql", "get_customer", verifyToolName, escalateToolName, escListToolName} {
		if tools[bad] {
			t.Errorf("alat %q tidak boleh ditawarkan ke owner", bad)
		}
	}
	executed, roles, lookups := bill.snapshot()
	if len(executed) != 1 || executed[0] != "ringkasan_bisnis" || roles[0] != "owner" {
		t.Errorf("eksekusi = %v peran = %v", executed, roles)
	}
	if lookups != 0 {
		t.Errorf("nomor owner dicari sebagai pelanggan %d kali", lookups)
	}
	if r := lastToolResult(t, model.body(1)); !strings.Contains(r, "per_perusahaan") {
		t.Errorf("hasil alat tidak sampai ke model: %s", r)
	}
}

// Model di percakapan owner meminta alat pelanggan: ditolak tanpa ke billing.
func TestOwnerChatMenolakAlatLain(t *testing.T) {
	model := &stubModel{}
	model.script = func(round int, _ map[string]any) string {
		if round == 1 {
			return toolCallReply("c1", "get_customer", `{"customer_id":"PLG-007"}`)
		}
		return textReply("Maaf, tidak tersedia.")
	}
	bill := &ownerBilling{}
	eng, _, dev, _, owner := ownerFixture(t, model, bill)
	eng.HandleIncoming(context.Background(), dev, owner, incoming(owner, dev, "O2", "cek pelanggan PLG-007"))

	if executed, _, _ := bill.snapshot(); len(executed) != 0 {
		t.Errorf("alat non-owner dijalankan: %v", executed)
	}
	if r := lastToolResult(t, model.body(1)); !strings.Contains(r, "tidak tersedia untuk owner") {
		t.Errorf("penolakan = %s", r)
	}
}

// Pelanggan yang modelnya menyebut alat owner tidak mendapat data bisnis.
func TestAlatOwnerDitolakDiPercakapanPelanggan(t *testing.T) {
	model := &stubModel{}
	model.script = func(round int, _ map[string]any) string {
		if round == 1 {
			return toolCallReply("c1", "ringkasan_bisnis", `{}`)
		}
		return textReply("Maaf kak.")
	}
	bill := &ownerBilling{}
	eng, _, dev, cust, _ := ownerFixture(t, model, bill)
	eng.HandleIncoming(context.Background(), dev, cust, incoming(cust, dev, "C1", "berapa pendapatan kalian?"))

	if executed, _, _ := bill.snapshot(); len(executed) != 0 {
		t.Errorf("alat owner dijalankan dari chat pelanggan: %v", executed)
	}
	if r := lastToolResult(t, model.body(1)); !strings.Contains(r, "hanya untuk owner") {
		t.Errorf("penolakan = %s", r)
	}
}

// Saklar mati: nomor owner dilayani seperti chat biasa, bukan mode owner.
func TestOwnerNonaktifBukanModeOwner(t *testing.T) {
	model := &stubModel{script: func(int, map[string]any) string { return textReply("Halo.") }}
	bill := &ownerBilling{}
	eng, _, dev, _, owner := ownerFixture(t, model, bill)
	_ = eng.db.SetSetting(context.Background(), "owner.enabled", "false")
	eng.HandleIncoming(context.Background(), dev, owner, incoming(owner, dev, "O3", "halo"))
	if strings.Contains(systemOf(t, model, 0), "OWNER (pemilik usaha)") {
		t.Error("mode owner tetap jalan saat saklarnya mati")
	}
	if eng.IsOwnerNumber(context.Background(), "08555000") {
		t.Error("IsOwnerNumber benar saat mode owner mati")
	}
}

// Angka ringkasan harian ditulis kode, persis dari data billing.
func TestOwnerDigestBodyAngkaPersis(t *testing.T) {
	body := ownerDigestBody(json.RawMessage(ownerSummaryJSON), json.RawMessage(ownerAnalyticsJSON))
	for _, want := range []string{
		"*PGT Net*",
		"- Pembayaran masuk: Rp1.500.000 (3 transaksi)",
		"- Tagihan terbit: Rp2.250.001 (9 tagihan)",
		"- Tunggakan: Rp750.000 (3 pelanggan, 4 tagihan)",
		"- Pelanggan: aktif 120, isolir 4, baru 2, berhenti 1",
		"- Tiket terbuka: 5 (baru 2)",
		"*ClaraNet*", "Data tidak terbaca: Koneksi database B gagal.",
		"*Total semua perusahaan*", "Belum termasuk perusahaan B",
		"risiko churn tinggi 3, sedang 10, rendah 107",
		"MRR Rp18.000.000", "proyeksi pemasukan bulan depan Rp16.500.000", "piutang Rp4.200.000",
		"ClaraNet: analitik belum tersedia",
	} {
		if !strings.Contains(body, want) {
			t.Errorf("ringkasan tidak memuat %q:\n%s", want, body)
		}
	}
}

func TestFormatRupiah(t *testing.T) {
	cases := map[float64]string{0: "Rp0", 999: "Rp999", 1000: "Rp1.000", 1250000: "Rp1.250.000",
		-5000: "-Rp5.000", 1234567.6: "Rp1.234.568"}
	for in, want := range cases {
		if got := FormatRupiah(in); got != want {
			t.Errorf("FormatRupiah(%v) = %q, mau %q", in, got, want)
		}
	}
	if got := formatAngka(2.5); got != "2,5" {
		t.Errorf("formatAngka(2.5) = %q", got)
	}
}

// Ringkasan harian sampai ke nomor owner, angka dari billing, sorotan model
// ditempel di bawahnya.
func TestSendOwnerDigest(t *testing.T) {
	model := &stubModel{script: func(int, map[string]any) string {
		return textReply("- Tunggakan PGT Net perlu ditagih.")
	}}
	bill := &ownerBilling{}
	eng, sender, _, _, _ := ownerFixture(t, model, bill)

	res, err := eng.SendOwnerDigest(context.Background())
	if err != nil {
		t.Fatal(err)
	}
	if len(res.Sent) != 1 || res.Sent[0] != "628555000" {
		t.Fatalf("terkirim ke %v", res.Sent)
	}
	got := sentTo(sender, "628555000")
	if len(got) != 1 {
		t.Fatalf("pesan ke owner = %d", len(got))
	}
	for _, want := range []string{"Ringkasan Harian Owner", "Rp1.500.000", "Perlu perhatian", "perlu ditagih"} {
		if !strings.Contains(got[0], want) {
			t.Errorf("ringkasan tidak memuat %q:\n%s", want, got[0])
		}
	}
	executed, roles, _ := bill.snapshot()
	if strings.Join(executed, ",") != "ringkasan_bisnis,analitik_bisnis" {
		t.Errorf("alat dipanggil = %v", executed)
	}
	for _, r := range roles {
		if r != "owner" {
			t.Errorf("peran = %q", r)
		}
	}
}

// Billing menolak peran owner: tidak ada pesan galat yang dikirim ke owner.
func TestSendOwnerDigestDitolakBilling(t *testing.T) {
	model := &stubModel{script: func(int, map[string]any) string { return textReply("-") }}
	bill := &ownerBilling{refuse: true}
	eng, sender, _, _, _ := ownerFixture(t, model, bill)
	if _, err := eng.SendOwnerDigest(context.Background()); err == nil || !strings.Contains(err.Error(), "belum diaktifkan") {
		t.Fatalf("err = %v", err)
	}
	if sender.count() != 0 {
		t.Errorf("pesan tetap dikirim: %d", sender.count())
	}
}
