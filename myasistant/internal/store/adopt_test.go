package store

import (
	"context"
	"testing"
	"time"
)

func TestDeleteDeviceLeavesTombstoneAndRepairAdoptsChats(t *testing.T) {
	db := testDB(t)
	ctx := context.Background()

	old := &Device{Name: "Helpdesk", Status: DeviceConnected}
	if err := db.CreateDevice(ctx, old); err != nil {
		t.Fatal(err)
	}
	if err := db.SetDeviceStatus(ctx, old.ID, DeviceConnected, "62851@s.whatsapp.net", "Helpdesk"); err != nil {
		t.Fatal(err)
	}
	a, _ := db.EnsureChat(ctx, old.ID, "628111@s.whatsapp.net", "Andi", false)
	b, _ := db.EnsureChat(ctx, old.ID, "628222@s.whatsapp.net", "Budi", false)
	for i, c := range []*Chat{a, b} {
		if err := db.SaveMessage(ctx, &Message{DeviceID: old.ID, ChatID: c.ID, ChatJID: c.JID, WAMessageID: "M" + string(rune('A'+i)),
			Body: "lama", Source: SourceIncoming, Status: "received", Timestamp: time.Now().Add(-time.Hour)}); err != nil {
			t.Fatal(err)
		}
	}
	if err := db.CreateFollowup(ctx, &Followup{ChatID: a.ID, DeviceID: old.ID, Issue: "mati"}); err != nil {
		t.Fatal(err)
	}

	// Delete without purge: the chats stay, a tombstone remembers the number.
	if _, _, err := db.DeleteDevice(ctx, old.ID, "", false); err != nil {
		t.Fatal(err)
	}

	// The number is paired again on a fresh row, and the customer Budi has
	// already written once to the new row before adoption runs.
	nw := &Device{Name: "Helpdesk baru", Status: DeviceConnected}
	if err := db.CreateDevice(ctx, nw); err != nil {
		t.Fatal(err)
	}
	b2, _ := db.EnsureChat(ctx, nw.ID, "628222@s.whatsapp.net", "Budi", false)
	if err := db.SaveMessage(ctx, &Message{DeviceID: nw.ID, ChatID: b2.ID, ChatJID: b2.JID, WAMessageID: "MNEW",
		Body: "baru", Source: SourceIncoming, Status: "received", Timestamp: time.Now()}); err != nil {
		t.Fatal(err)
	}

	n, err := db.AdoptOrphanChats(ctx, nw.ID, "62851@s.whatsapp.net")
	if err != nil {
		t.Fatal(err)
	}
	if n != 2 {
		t.Fatalf("chat yang diadopsi = %d, mau 2", n)
	}
	// Andi moved whole; Budi merged into the new row with both messages.
	if c, err := db.ChatByJID(ctx, nw.ID, "628111@s.whatsapp.net"); err != nil || c.ID != a.ID {
		t.Fatalf("chat Andi tidak pindah: %v %v", c, err)
	}
	if _, err := db.ChatByJID(ctx, old.ID, "628222@s.whatsapp.net"); err == nil {
		t.Fatalf("chat yatim Budi masih ada")
	}
	rows, _ := db.ListMessages(ctx, b2.ID, 10, 0)
	if len(rows) != 2 {
		t.Fatalf("pesan Budi setelah gabung = %d, mau 2", len(rows))
	}
	for _, r := range rows {
		if r.DeviceID != nw.ID {
			t.Fatalf("pesan masih menunjuk perangkat lama: %+v", r)
		}
	}
	f, _ := db.OpenFollowupForChat(ctx, a.ID)
	if f == nil || f.DeviceID != nw.ID {
		t.Fatalf("tindak lanjut tidak ikut pindah: %+v", f)
	}
	if n, _ := db.count(ctx, `SELECT COUNT(*) FROM device_tombstones`); n != 0 {
		t.Fatalf("tombstone tidak dibersihkan: %d", n)
	}
	// Running again is a no-op.
	if n, err := db.AdoptOrphanChats(ctx, nw.ID, "62851@s.whatsapp.net"); err != nil || n != 0 {
		t.Fatalf("adopsi ulang: n=%d err=%v", n, err)
	}
}
