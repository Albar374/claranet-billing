package bot

import (
	"context"
	"encoding/json"
	"strings"
	"testing"

	"github.com/ragil/myasistant/internal/store"
)

// Someone asking to have internet installed ends up on the sales list, with
// what they said, and does not become a follow-up problem.
func TestNewInstallationChatBecomesProspect(t *testing.T) {
	verdict, _ := json.Marshal(map[string]any{
		"perlu_tindak_lanjut": false, "prospek_pemasangan": true,
		"prospek": map[string]any{"nama": "Dedi", "alamat": "Jl. Mawar 5, Cibinong", "area": "Cibinong", "paket": "50 Mbps", "catatan": "Untuk rumah, minta survey Sabtu"},
	})
	model := &stubModel{script: func(round int, body map[string]any) string {
		msgs, _ := body["messages"].([]any)
		sys, _ := msgs[0].(map[string]any)["content"].(string)
		if strings.Contains(sys, "analis NOC") {
			return textReply(string(verdict))
		}
		return textReply("Halo kak, boleh share alamat lengkapnya ya.")
	}}
	eng, _, dev, chat := toolFixture(t, model, nil)
	ctx := context.Background()
	eng.HandleIncoming(ctx, dev, chat, incoming(chat, dev, "P1", "mau pasang wifi baru di Cibinong, harga paket berapa?"))
	eng.WaitBackground()

	rows, err := eng.db.ListProspects(ctx, store.ProspectFilter{Status: "active"})
	if err != nil {
		t.Fatal(err)
	}
	if len(rows) != 1 {
		t.Fatalf("prospek = %d, mau 1", len(rows))
	}
	p := rows[0]
	if p.Name != "Dedi" || p.Area != "Cibinong" || p.Package != "50 Mbps" || !strings.Contains(p.Summary, "survey") || p.ChatID != chat.ID || p.Phone != "628111222" || p.Status != store.ProspectNew {
		t.Errorf("prospek = %+v", p)
	}
	if fus, _ := eng.db.ListFollowups(ctx, store.FollowupFilter{}); len(fus) != 0 {
		t.Errorf("calon pelanggan dicatat sebagai kendala: %d", len(fus))
	}
	// Writing again refreshes the same row.
	eng.HandleIncoming(ctx, dev, chat, incoming(chat, dev, "P2", "jadi berapa biaya pemasangan?"))
	eng.WaitBackground()
	rows, _ = eng.db.ListProspects(ctx, store.ProspectFilter{Status: "active"})
	if len(rows) != 1 || rows[0].Hits != 2 {
		t.Errorf("setelah pesan kedua = %d baris, hits=%d", len(rows), rows[0].Hits)
	}
}
