package bot

import (
	"context"
	"encoding/json"
	"strings"
	"testing"
)

// Blok hasil pengecekan diuji terhadap BENTUK NYATA jawaban billing, disalin
// dari IntegrasiGateway::connectionStatus. Yang diuji bukan hanya kalimatnya,
// tetapi juga perlakuan terhadap yang TIDAK terbaca: baris yang hilang akan
// dibaca supervisor sebagai nol, sedangkan "tidak terbaca" mengatakan yang
// sebenarnya.
func TestBarisPengecekanDariBentukNyata(t *testing.T) {
	bikin := func(radius, onu string) *connStatusResult {
		var cs connStatusResult
		mustJSON(t, `{"radius":`+radius+`,"onu":`+onu+`}`, &cs)
		return &cs
	}
	for _, c := range []struct {
		nama   string
		cs     *connStatusResult
		memuat []string
		tanpa  []string
	}{
		{
			nama: "online dengan IP dan sejak",
			cs: bikin(`{"status":"online","bisa_dicek":true,"sejak":"09:12","ip":"10.20.1.5"}`,
				`{"status":"online","bisa_dicek":true,"redaman_text":"-24.1 dBm"}`),
			memuat: []string{"Sesi PPPoE: online sejak 09:12, IP 10.20.1.5", "Redaman ONU: -24.1 dBm"},
		},
		{
			nama: "putus dengan waktu dan penyebab",
			cs: bikin(`{"status":"offline","bisa_dicek":true,"terakhir_terlihat":"07:40","penyebab_putus":"User-Request"}`,
				`{"status":"los","bisa_dicek":true,"redaman_text":"-31.0 dBm"}`),
			memuat: []string{"Sesi PPPoE: putus sejak 07:40, penyebab User-Request",
				"Redaman ONU: -31.0 dBm (ONU los)"},
		},
		{
			nama:   "RADIUS tidak terjangkau",
			cs:     bikin(`{"status":"unknown","bisa_dicek":false}`, `{"status":"online","bisa_dicek":true,"redaman_text":"-22 dBm"}`),
			memuat: []string{"Sesi PPPoE: tidak terbaca", "Redaman ONU: -22 dBm"},
			tanpa:  []string{"online sejak", "putus sejak"},
		},
		{
			nama:   "OLT tidak terjangkau",
			cs:     bikin(`{"status":"online","bisa_dicek":true,"ip":"10.1.1.2"}`, `{"status":"","bisa_dicek":false}`),
			memuat: []string{"IP 10.1.1.2", "Redaman ONU: tidak terbaca"},
		},
		{
			nama:   "ONU terbaca tapi redaman kosong",
			cs:     bikin(`{"status":"online","bisa_dicek":true}`, `{"status":"online","bisa_dicek":true,"redaman_text":""}`),
			memuat: []string{"ONU: online, redaman tidak terbaca"},
		},
	} {
		got := barisPengecekan(c.cs)
		if !strings.HasPrefix(got, "\nHasil pengecekan:\n") {
			t.Errorf("%s: blok tidak berjudul:\n%s", c.nama, got)
		}
		for _, w := range c.memuat {
			if !strings.Contains(got, w) {
				t.Errorf("%s: tidak memuat %q:\n%s", c.nama, w, got)
			}
		}
		for _, w := range c.tanpa {
			if strings.Contains(got, w) {
				t.Errorf("%s: seharusnya tidak memuat %q:\n%s", c.nama, w, got)
			}
		}
		// Pesan supervisor dilarang memuat markdown; blok ini bagian darinya.
		for _, md := range []string{"*", "#", "---", "`"} {
			if strings.Contains(got, md) {
				t.Errorf("%s: blok memuat markdown %q", c.nama, md)
			}
		}
	}

	// Tanpa data sama sekali, tidak ada blok yang ditempel.
	if got := barisPengecekan(nil); got != "" {
		t.Errorf("tanpa data seharusnya kosong, dapat %q", got)
	}
}

// Pesan eskalasi benar-benar membawa blok itu saat billing menjawab.
func TestPesanSupervisorMembawaHasilPengecekan(t *testing.T) {
	conn := `{"ringkasan":"Sesi online","radius":{"status":"online","bisa_dicek":true,"sejak":"09:12","ip":"10.20.1.5"},` +
		`"onu":{"status":"online","bisa_dicek":true,"redaman_text":"-24.1 dBm"}}`
	model := &stubModel{script: func(round int, _ map[string]any) string {
		if round == 1 {
			return textReply("Baik, saya sambungkan ke petugas.")
		}
		return textReply("Pelanggan minta bicara dengan orang.")
	}}
	eng, sender, dev, chat := supervisorFixture(t, model, &billingStub{customer: knownCustomer, result: conn})

	eng.HandleIncoming(context.Background(), dev, chat, incoming(chat, dev, "C1", "tolong sambungkan ke cs manusia"))

	msgs := toSupervisor(sender)
	if len(msgs) != 1 {
		t.Fatalf("pesan supervisor = %d", len(msgs))
	}
	text := msgs[0]
	t.Logf("pesan supervisor:\n%s", text)
	for _, want := range []string{"Hasil pengecekan:", "Sesi PPPoE: online sejak 09:12", "IP 10.20.1.5", "Redaman ONU: -24.1 dBm"} {
		if !strings.Contains(text, want) {
			t.Errorf("pesan tidak memuat %q:\n%s", want, text)
		}
	}
	if n := len([]rune(text)); n > supervisorMessageLimit {
		t.Errorf("pesan %d rune, melebihi batas %d", n, supervisorMessageLimit)
	}
}

// mustJSON membaca JSON uji dan menggagalkan uji kalau bentuknya salah, supaya
// contoh yang keliru ketahuan sebagai kesalahan uji, bukan sebagai kegagalan
// kode yang diuji.
func mustJSON(t *testing.T, raw string, v any) {
	t.Helper()
	if err := json.Unmarshal([]byte(raw), v); err != nil {
		t.Fatalf("contoh JSON tidak sah: %v\n%s", err, raw)
	}
}
