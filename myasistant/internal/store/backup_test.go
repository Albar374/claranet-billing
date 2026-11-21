package store

import (
	"context"
	"path/filepath"
	"testing"
	"time"
)

func TestBackupToProducesAUsableCopy(t *testing.T) {
	dir := t.TempDir()
	db, err := Open("file:"+filepath.Join(dir, "live.db"), time.UTC)
	if err != nil {
		t.Fatal(err)
	}
	defer db.Close()
	ctx := context.Background()
	dev := &Device{Name: "CS", Status: DeviceConnected}
	if err := db.CreateDevice(ctx, dev); err != nil {
		t.Fatal(err)
	}
	path := filepath.Join(dir, "copy", "myasistant-20261025.db")
	if err := db.BackupTo(ctx, path); err != nil {
		t.Fatal(err)
	}
	copyDB, err := Open("file:"+path, time.UTC)
	if err != nil {
		t.Fatalf("salinan tidak bisa dibuka: %v", err)
	}
	defer copyDB.Close()
	if got, err := copyDB.DeviceByID(ctx, dev.ID); err != nil || got.Name != "CS" {
		t.Fatalf("isi salinan = %v %v", got, err)
	}
}

// Resetting a device keeps everything that refers to it.
func TestResetDeviceKeepsData(t *testing.T) {
	db, err := Open("file:"+filepath.Join(t.TempDir(), "r.db"), time.UTC)
	if err != nil {
		t.Fatal(err)
	}
	defer db.Close()
	ctx := context.Background()
	dev := &Device{Name: "Helpdesk", Status: DeviceConnected, JID: "628111@s.whatsapp.net"}
	_ = db.CreateDevice(ctx, dev)
	chat, _ := db.EnsureChat(ctx, dev.ID, "628222@s.whatsapp.net", "Budi", false)
	_ = db.SaveMessage(ctx, &Message{DeviceID: dev.ID, ChatID: chat.ID, ChatJID: chat.JID, WAMessageID: "m1", Body: "halo", Timestamp: time.Now()})
	sc := &Schedule{DeviceID: dev.ID, Name: "Grafik", TargetJID: "1@g.us", Message: "x", Kind: "graph", Mode: "cron", CronExpr: "0 9 * * *", Status: "active"}
	if err := db.CreateSchedule(ctx, sc); err != nil {
		t.Fatal(err)
	}
	if err := db.ResetDevice(ctx, dev.ID); err != nil {
		t.Fatal(err)
	}
	got, err := db.DeviceByID(ctx, dev.ID)
	if err != nil || got.Status != DeviceLoggedOut || got.JID != "" {
		t.Fatalf("device after reset = %+v %v", got, err)
	}
	for _, c := range []struct{ q string }{{`SELECT COUNT(*) FROM schedules WHERE device_id = ?`}, {`SELECT COUNT(*) FROM messages WHERE device_id = ?`}, {`SELECT COUNT(*) FROM chats WHERE device_id = ?`}} {
		if n, _ := db.count(ctx, c.q, dev.ID); n != 1 {
			t.Errorf("%s = %d, mau 1", c.q, n)
		}
	}
}

// Deleting a device moves its schedules and report jobs to another device and
// keeps the chat history unless asked to purge it.
func TestDeleteDeviceMovesSchedulesAndKeepsChats(t *testing.T) {
	db, err := Open("file:"+filepath.Join(t.TempDir(), "d.db"), time.UTC)
	if err != nil {
		t.Fatal(err)
	}
	defer db.Close()
	ctx := context.Background()
	old := &Device{Name: "Helpdesk", Status: DeviceConnected}
	keep := &Device{Name: "CS", Status: DeviceConnected}
	_ = db.CreateDevice(ctx, old)
	_ = db.CreateDevice(ctx, keep)
	chat, _ := db.EnsureChat(ctx, old.ID, "628222@s.whatsapp.net", "Budi", false)
	_ = db.SaveMessage(ctx, &Message{DeviceID: old.ID, ChatID: chat.ID, ChatJID: chat.JID, WAMessageID: "m1", Body: "halo", Timestamp: time.Now()})
	_ = db.CreateSchedule(ctx, &Schedule{DeviceID: old.ID, Name: "Grafik", TargetJID: "1@g.us", Message: "x", Kind: "graph", Mode: "cron", CronExpr: "0 9 * * *", Status: "active"})
	_ = db.CreateReportJob(ctx, &ReportJob{DeviceID: old.ID, Name: "Rekap", ChatJID: "1@g.us", CronExpr: "0 17 * * *", WindowHours: 24, DeliverMode: "both", Enabled: true})

	if _, _, err := db.DeleteDevice(ctx, old.ID, old.ID, false); err == nil {
		t.Fatal("memindahkan ke diri sendiri harus ditolak")
	}
	n, j, err := db.DeleteDevice(ctx, old.ID, keep.ID, false)
	if err != nil || n != 1 || j != 1 {
		t.Fatalf("delete: %v %d %d", err, n, j)
	}
	if _, err := db.DeviceByID(ctx, old.ID); err == nil {
		t.Fatal("perangkat masih ada")
	}
	if c, _ := db.count(ctx, `SELECT COUNT(*) FROM schedules WHERE device_id = ?`, keep.ID); c != 1 {
		t.Errorf("jadwal tidak pindah: %d", c)
	}
	if c, _ := db.count(ctx, `SELECT COUNT(*) FROM report_jobs WHERE device_id = ?`, keep.ID); c != 1 {
		t.Errorf("laporan grup tidak pindah: %d", c)
	}
	if c, _ := db.count(ctx, `SELECT COUNT(*) FROM messages WHERE device_id = ?`, old.ID); c != 1 {
		t.Errorf("riwayat chat ikut terhapus: %d", c)
	}
}
