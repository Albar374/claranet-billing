package bot

import (
	"context"
	"strings"
	"testing"

	"github.com/ragil/myasistant/internal/store"
)

// A registered technician is answered as staff: the technician persona, the
// billing technician tools under the teknisi role, no customer lookup, and
// the verification rule in the prompt.
func TestTechnicianChatUsesTechnicianTools(t *testing.T) {
	model := &stubModel{script: func(round int, body map[string]any) string {
		if round == 1 {
			return toolCallReply("call_1", "status_koneksi_pelanggan", `{"pelanggan":"PLG-007"}`)
		}
		return textReply("PLG-007 Budi: PPPoE offline sejak 06:12, ONU LOS, redaman -28.1 dBm. Cek drop core dari ODP.")
	}}
	bill := &billingStub{result: `{"pelanggan":{"customer_id":"PLG-007","name":"Budi"},"radius":{"status":"offline","bisa_dicek":true,"ip":null,"terakhir_terlihat":"06:12"},"onu":{"status":"offline","bisa_dicek":true,"redaman_text":"-28.1 dBm"}}`}
	eng, sender, dev, chat := toolFixture(t, model, bill)
	ctx := context.Background()
	tech := &store.Technician{Name: "Andi Lapangan", Phone: "628111222", Area: "Cibinong", Enabled: true}
	if err := eng.db.CreateTechnician(ctx, tech); err != nil {
		t.Fatal(err)
	}
	eng.HandleIncoming(ctx, dev, chat, incoming(chat, dev, "T1", "cek koneksi PLG-007 dong, LOS merah di rumah"))
	eng.WaitBackground()

	if sender.count() != 1 {
		t.Fatalf("balasan = %d", sender.count())
	}
	text, _ := sender.last()
	if !strings.Contains(text, "-28.1 dBm") {
		t.Errorf("jawaban tidak memuat data alat: %q", text)
	}
	sys := model.body(0)["messages"].([]any)[0].(map[string]any)["content"].(string)
	for _, want := range []string{"TEKNISI LAPANGAN", "ATURAN VERIFIKASI", "Andi Lapangan", "area Cibinong", "BATAS TUGAS"} {
		if !strings.Contains(sys, want) {
			t.Errorf("prompt teknisi tidak memuat %q", want)
		}
	}
	offered := map[string]bool{}
	for _, raw := range model.body(0)["tools"].([]any) {
		offered[raw.(map[string]any)["function"].(map[string]any)["name"].(string)] = true
	}
	if !offered["cek_pelanggan"] || !offered["status_koneksi_pelanggan"] || offered["search_customers"] || offered["get_customer"] || offered["eskalasi_ke_supervisor"] {
		t.Errorf("alat yang ditawarkan = %v", offered)
	}
	if got := bill.calls(); len(got) != 1 || got[0] != "status_koneksi_pelanggan" {
		t.Fatalf("eksekusi billing = %v", got)
	}
	bill.mu.Lock()
	role := bill.roles[0]
	lookups := bill.lookups
	bill.mu.Unlock()
	if role != "teknisi" {
		t.Errorf("X-Peran = %q, mau teknisi", role)
	}
	if lookups != 0 {
		t.Errorf("nomor teknisi dicari sebagai pelanggan %d kali", lookups)
	}
}

// A disabled technician is a customer again.
func TestDisabledTechnicianIsNotStaff(t *testing.T) {
	model := &stubModel{script: func(int, map[string]any) string { return textReply("Halo kak, ada yang bisa dibantu?") }}
	eng, _, dev, chat := toolFixture(t, model, nil)
	ctx := context.Background()
	_ = eng.db.CreateTechnician(ctx, &store.Technician{Name: "Andi", Phone: "628111222", Enabled: false})
	eng.HandleIncoming(ctx, dev, chat, incoming(chat, dev, "T2", "halo"))
	eng.WaitBackground()
	sys := model.body(0)["messages"].([]any)[0].(map[string]any)["content"].(string)
	if strings.Contains(sys, "TEKNISI LAPANGAN") {
		t.Error("teknisi nonaktif masih dilayani sebagai staf")
	}
}
