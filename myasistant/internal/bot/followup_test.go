package bot

import (
	"context"
	"encoding/json"
	"strings"
	"testing"

	"github.com/ragil/myasistant/internal/store"
)

func TestParseVerdictTolerant(t *testing.T) {
	raw := "Berikut hasilnya:\n```json\n{\"perlu_tindak_lanjut\": true, \"kategori\": \"gangguan\", \"kendala\": \"Internet mati\", \"redaman\": \"-27.5 dBm\"}\n```"
	v, err := parseVerdict(raw)
	if err != nil {
		t.Fatal(err)
	}
	if !v.Needed || v.Category != "gangguan" || v.Signal != "-27.5 dBm" {
		t.Fatalf("verdict = %+v", v)
	}
	if _, err := parseVerdict("maaf, tidak bisa"); err == nil {
		t.Fatal("teks tanpa JSON harus gagal")
	}
}

func TestExtractFactsFindsConnectionFields(t *testing.T) {
	traces := []toolTrace{
		{Name: customerToolName, Result: `{"pelanggan":{"customer_id":"PLG-007","name":"Budi","address":"Jl. Melati 3","area":"POP Cibinong"}}`},
		{Name: connToolName, Result: `{"ringkasan":"Sesi PPPoE putus sejak pagi, ONU LOS","radius":{"status":"offline","bisa_dicek":true,"sejak":null,"ip":"10.20.30.40","terakhir_terlihat":"24/10 06:12","penyebab_putus":"Lost-Carrier"},"onu":{"status":"offline","bisa_dicek":true,"redaman_rx":-28.1,"redaman_text":"-28.1 dBm","terakhir_sinkron":"24/10 06:15"},"layanan":{"status":"active","service_status":"aktif"}}`},
	}
	f := extractFacts(traces)
	if f.ip != "10.20.30.40" || f.signal != "-28.1 dBm" || f.lastSeen != "24/10 06:12" || f.area != "POP Cibinong" ||
		f.address != "Jl. Melati 3" || f.customerID != "PLG-007" || f.customerName != "Budi" {
		t.Fatalf("facts = %+v", f)
	}
	if normalizeConn(f.conn) != "offline" {
		t.Fatalf("conn = %q", f.conn)
	}
	if !strings.Contains(f.summary, "Sesi PPPoE putus") {
		t.Errorf("summary = %q", f.summary)
	}
}

func TestFollowupWorthy(t *testing.T) {
	m := func(b string) *store.Message { return &store.Message{Body: b} }
	if followupWorthy(m("terima kasih kak"), nil, false, false) {
		t.Error("ucapan terima kasih tanpa kendala terbuka dianggap perlu analisis")
	}
	if !followupWorthy(m("sudah normal kak, terima kasih"), nil, false, true) {
		t.Error("konfirmasi normal pada kendala terbuka tidak memicu")
	}
	if !followupWorthy(m("internet saya mati dari pagi"), nil, false, false) {
		t.Error("keluhan tidak dikenali")
	}
	if !followupWorthy(m("halo"), []toolTrace{{Name: connToolName}}, false, false) {
		t.Error("pengecekan koneksi tidak memicu")
	}
	if !followupWorthy(m("halo"), nil, true, false) {
		t.Error("eskalasi tidak memicu")
	}
}

// A complaint the bot answered with a connection check ends up on the
// follow-up list with the customer's identity and the system's verdict.
func TestComplaintProducesFollowup(t *testing.T) {
	verdict, _ := json.Marshal(map[string]any{
		"perlu_tindak_lanjut": true, "kategori": "gangguan", "prioritas": "tinggi",
		"kendala":          "Internet mati total sejak pagi, restart modem tidak membantu.",
		"hasil_pengecekan": "Sesi PPPoE offline, ONU LOS, redaman -28.1 dBm.",
		"saran":            "Kirim teknisi cek kabel drop dan ODP.",
		"status_koneksi":   "offline", "ip": "", "redaman": "", "area": "",
	})
	model := &stubModel{script: func(round int, body map[string]any) string {
		msgs, _ := body["messages"].([]any)
		sys, _ := msgs[0].(map[string]any)["content"].(string)
		if strings.Contains(sys, "analis NOC") {
			return textReply(string(verdict))
		}
		if round == 1 {
			return toolCallReply("call_1", connToolName, `{}`)
		}
		return textReply("Kak Budi, sambungan terdeteksi offline. Teknisi kami cek ya.")
	}}
	bill := &billingStub{
		customer: `{"ok":true,"count":1,"terverifikasi":true,"pelanggan":[
		{"company":"a","id":7,"customer_id":"PLG-007","name":"Budi","whatsapp":"628111222",
		 "status":"active","service_status":"aktif","package":"Home 20Mbps","address":"Jl. Melati 3","zone":"Zona Cibinong Timur","odp":"ODP-CBN-07","verifikasi":"nomor_terdaftar"}]}`,
		result: `{"sesi":{"online":false,"framed_ip":"10.20.30.40","last_seen":"24/10 06:12"},"onu":{"rx_power":"-28.1 dBm"},"area":"POP Cibinong"}`,
	}
	eng, sender, dev, chat := toolFixture(t, model, bill)
	ctx := context.Background()
	eng.HandleIncoming(ctx, dev, chat, incoming(chat, dev, "F1", "internet saya mati dari pagi, sudah restart modem"))
	eng.WaitBackground()

	if sender.count() != 1 {
		t.Fatalf("balasan = %d", sender.count())
	}
	rows, err := eng.db.ListFollowups(ctx, store.FollowupFilter{Status: "active"})
	if err != nil {
		t.Fatal(err)
	}
	if len(rows) != 1 {
		t.Fatalf("tindak lanjut = %d, mau 1", len(rows))
	}
	f := rows[0]
	if f.CustomerID != "PLG-007" || f.CustomerName != "Budi" || f.Address != "Jl. Melati 3" {
		t.Errorf("identitas = %q %q %q", f.CustomerID, f.CustomerName, f.Address)
	}
	// The area is billing's linked zone, not the tool text's "POP Cibinong".
	if f.ConnStatus != "offline" || f.IP != "10.20.30.40" || f.Signal != "-28.1 dBm" || f.LastSeen != "24/10 06:12" || f.Area != "Zona Cibinong Timur" {
		t.Errorf("koneksi = %+v", f)
	}
	if f.Category != "gangguan" || f.Priority != "tinggi" || !strings.Contains(f.Issue, "mati total") || !strings.Contains(f.Suggestion, "teknisi") {
		t.Errorf("isi = %+v", f)
	}
	if f.CheckedAt == nil || f.Status != store.FollowupOpen || f.ChatID != chat.ID {
		t.Errorf("meta = %+v", f)
	}

	// A second complaint on the same chat refreshes the row instead of
	// opening another.
	eng.HandleIncoming(ctx, dev, chat, incoming(chat, dev, "F2", "masih mati kak"))
	eng.WaitBackground()
	rows, _ = eng.db.ListFollowups(ctx, store.FollowupFilter{Status: "active"})
	if len(rows) != 1 {
		t.Fatalf("setelah keluhan kedua = %d baris, mau 1", len(rows))
	}
}

// A conversation the model judges finished leaves nothing behind.
func TestNoFollowupWhenModelDeclines(t *testing.T) {
	model := &stubModel{script: func(round int, body map[string]any) string {
		msgs, _ := body["messages"].([]any)
		sys, _ := msgs[0].(map[string]any)["content"].(string)
		if strings.Contains(sys, "analis NOC") {
			return textReply(`{"perlu_tindak_lanjut": false}`)
		}
		return textReply("Siap kak, modem sudah normal ya.")
	}}
	eng, _, dev, chat := toolFixture(t, model, nil)
	ctx := context.Background()
	eng.HandleIncoming(ctx, dev, chat, incoming(chat, dev, "F3", "wifi sempat mati tapi sekarang sudah nyala"))
	eng.WaitBackground()
	rows, _ := eng.db.ListFollowups(ctx, store.FollowupFilter{})
	if len(rows) != 0 {
		t.Fatalf("tindak lanjut = %d, mau 0", len(rows))
	}
}

// Once the customer says the service is back, the open follow-up closes by
// itself, with a note that says who closed it.
func TestCustomerConfirmationAutoClosesFollowup(t *testing.T) {
	// The test fixture does not persist incoming messages, so the analysis
	// prompt carries no transcript to key on; the first analysis is the
	// complaint, the second the confirmation.
	analyses := 0
	model := &stubModel{script: func(round int, body map[string]any) string {
		msgs, _ := body["messages"].([]any)
		sys, _ := msgs[0].(map[string]any)["content"].(string)
		if strings.Contains(sys, "analis NOC") {
			analyses++
			if analyses >= 2 {
				return textReply(`{"perlu_tindak_lanjut": false, "sudah_normal": true}`)
			}
			return textReply(`{"perlu_tindak_lanjut": true, "kategori": "gangguan", "prioritas": "tinggi", "kendala": "Internet mati", "saran": "Restart modem 1 menit"}`)
		}
		return textReply("Baik kak.")
	}}
	eng, _, dev, chat := toolFixture(t, model, nil)
	ctx := context.Background()
	eng.HandleIncoming(ctx, dev, chat, incoming(chat, dev, "A1", "internet saya mati total"))
	eng.WaitBackground()
	rows, _ := eng.db.ListFollowups(ctx, store.FollowupFilter{Status: "active"})
	if len(rows) != 1 {
		t.Fatalf("tindak lanjut terbuka = %d", len(rows))
	}
	// A thank-you with no open problem would not even be analysed; with one,
	// the model is asked and the row is closed.
	eng.HandleIncoming(ctx, dev, chat, incoming(chat, dev, "A2", "sudah normal kak, terima kasih"))
	eng.WaitBackground()
	got, _ := eng.db.FollowupByID(ctx, rows[0].ID)
	if got.Status != store.FollowupDone || got.ResolvedAt == nil || got.ResolvedBy != "pelanggan" || !strings.Contains(got.Note, "ditutup otomatis") {
		t.Fatalf("setelah konfirmasi = %+v", got)
	}
	if active, _ := eng.db.ListFollowups(ctx, store.FollowupFilter{Status: "active"}); len(active) != 0 {
		t.Errorf("masih ada %d tindak lanjut terbuka", len(active))
	}
}
