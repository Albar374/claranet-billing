package wa

import (
	"context"
	"testing"
	"time"

	"go.mau.fi/whatsmeow/types/events"

	"github.com/ragil/myasistant/internal/store"
)

// A history sync replay fills the gap a re-scan left: stored, deduplicated,
// never answered by the bot, and never counted as fresh unread.
func TestImportHistoryStoresReplaysWithoutHooks(t *testing.T) {
	m, dev, inbound, outgoing := newHookManager(t)
	ctx := context.Background()

	// A live message already in the inbox: the replay must not duplicate it.
	m.onMessageEvent(dev.ID, textEvent("LIVE1", "halo", false, time.Now().Add(-2*time.Hour)))
	m.wg.Wait()

	msgs := []*events.Message{
		textEvent("LIVE1", "halo", false, time.Now().Add(-2*time.Hour)),                          // duplicate
		textEvent("GAP1", "internet saya mati sejak semalam", false, time.Now().Add(-time.Hour)), // missed while logged out
		textEvent("GAP2", "sudah kami cek ya pak", true, time.Now().Add(-50*time.Minute)),        // typed on the phone meanwhile
		textEvent("OLD1", "pesan tahun lalu", false, time.Now().Add(-120*24*time.Hour)),          // beyond historyMaxAge
	}
	added := m.importHistory(dev.ID, msgs, map[string]string{"628111222333@s.whatsapp.net": "Budi Pelanggan"})
	m.wg.Wait()

	if added != 2 {
		t.Fatalf("baris yang dipulihkan = %d, mau 2", added)
	}
	// Exactly one pipeline run: the live message above. None for the replays.
	if n := len(inbound.all()); n != 1 {
		t.Fatalf("pipeline balasan dipanggil %d kali, mau 1 (hanya pesan live)", n)
	}
	if n := len(outgoing.all()); n != 0 {
		t.Fatalf("replay memicu alih manual: %d panggilan", n)
	}
	chat, err := m.db.ChatByJID(ctx, dev.ID, "628111222333@s.whatsapp.net")
	if err != nil {
		t.Fatal(err)
	}
	if chat.Name != "Budi Pelanggan" {
		t.Fatalf("nama chat dari buku kontak ponsel tidak dipakai: %q", chat.Name)
	}
	if chat.Unread != 1 {
		t.Fatalf("unread harus tetap 1 (hanya pesan live), dapat %d", chat.Unread)
	}
	rows, err := m.db.ListMessages(ctx, chat.ID, 10, 0)
	if err != nil {
		t.Fatal(err)
	}
	if len(rows) != 3 {
		t.Fatalf("pesan tersimpan = %d, mau 3 (live + 2 replay)", len(rows))
	}
	var phone *store.Message
	for _, r := range rows {
		if r.WAMessageID == "GAP2" {
			phone = r
		}
	}
	if phone == nil || phone.Source != store.SourcePhone || !phone.FromMe {
		t.Fatalf("balasan ponsel dari riwayat harus bersumber phone: %+v", phone)
	}
	if chat.LastPreview == "" || chat.LastMessageAt == nil || chat.LastMessageAt.Before(time.Now().Add(-55*time.Minute)) {
		t.Fatalf("ringkasan chat tidak maju ke pesan replay terbaru: %q %v", chat.LastPreview, chat.LastMessageAt)
	}
}
