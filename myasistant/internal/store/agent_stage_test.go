package store

import (
	"context"
	"testing"
	"time"
)

func mkAgent(t *testing.T, db *DB, name string, def bool) *Agent {
	t.Helper()
	a := &Agent{Name: name, Model: "gpt-4o-mini", SystemPrompt: "persona " + name,
		Temperature: 0.3, MaxTokens: 200, HistoryLimit: 8, Enabled: true, IsDefault: def}
	if err := db.CreateAgent(context.Background(), a); err != nil {
		t.Fatalf("create agent %q: %v", name, err)
	}
	return a
}

func mkDevice(t *testing.T, db *DB, id, name, status string, agentID *int64) {
	t.Helper()
	ctx := context.Background()
	d := &Device{ID: id, Name: name, Status: status}
	if err := db.CreateDevice(ctx, d); err != nil {
		t.Fatalf("create device %q: %v", name, err)
	}
	if _, err := db.ExecContext(ctx, `UPDATE devices SET status = ?, agent_id = ? WHERE id = ?`,
		status, agentID, d.ID); err != nil {
		t.Fatalf("set device %q: %v", name, err)
	}
}

// mkReply menulis satu balasan bot pada waktu tertentu.
func mkReply(t *testing.T, db *DB, deviceID string, at time.Time) {
	t.Helper()
	_, err := db.ExecContext(context.Background(),
		`INSERT INTO messages (device_id, chat_id, chat_jid, from_me, body, source, status, timestamp, created_at)
		 VALUES (?, 1, 'x@s.whatsapp.net', 1, 'balasan', ?, 'sent', ?, ?)`,
		deviceID, SourceAI, formatTime(at), formatTime(at))
	if err != nil {
		t.Fatalf("insert reply: %v", err)
	}
}

func stageByName(items []*AgentStageItem, name string) *AgentStageItem {
	for _, it := range items {
		if it.Name == name {
			return it
		}
	}
	return nil
}

// Perangkat tanpa agen sendiri ikut agen bawaan, persis seperti yang dilakukan
// bot saat memilih persona. Kalau panggung memakai aturan yang berbeda, angka
// yang ditampilkan bukan beban kerja yang sebenarnya.
func TestAgentStageDeviceTanpaAgenIkutBawaan(t *testing.T) {
	db := testDB(t)
	ctx := context.Background()
	mkAgent(t, db, "Utama", true)
	khusus := mkAgent(t, db, "Khusus", false)

	mkDevice(t, db, "dev-a", "CS A", DeviceConnected, nil)
	mkDevice(t, db, "dev-b", "Teknisi B", DeviceConnected, &khusus.ID)
	mkDevice(t, db, "dev-c", "Mati C", DeviceDisconnected, nil)

	items, err := db.AgentStage(ctx)
	if err != nil {
		t.Fatal(err)
	}
	u := stageByName(items, "Utama")
	k := stageByName(items, "Khusus")
	if u == nil || k == nil {
		t.Fatal("agen tidak ada di panggung")
	}
	if len(u.Devices) != 2 {
		t.Errorf("agen bawaan dapat %d perangkat, mau 2", len(u.Devices))
	}
	if u.Connected != 1 {
		t.Errorf("agen bawaan tersambung = %d, mau 1 (satu perangkat mati)", u.Connected)
	}
	for _, d := range u.Devices {
		if !d.Inherited {
			t.Errorf("perangkat %q seharusnya ditandai ikut agen bawaan", d.Name)
		}
	}
	if len(k.Devices) != 1 || k.Devices[0].Inherited {
		t.Errorf("agen khusus: %d perangkat, inherited=%v", len(k.Devices), k.Devices[0].Inherited)
	}
}

// Tanpa agen bawaan, perangkat tanpa agen tidak boleh digantungkan ke agen
// pertama yang kebetulan ada: itu menampilkan beban kerja yang bukan miliknya.
func TestAgentStageTanpaBawaanTidakDiklaimSiapaPun(t *testing.T) {
	db := testDB(t)
	a := mkAgent(t, db, "Bukan Bawaan", false)
	mkDevice(t, db, "dev-a", "CS A", DeviceConnected, nil)
	mkReply(t, db, "dev-a", time.Now().Add(-2*time.Minute))

	items, err := db.AgentStage(context.Background())
	if err != nil {
		t.Fatal(err)
	}
	it := stageByName(items, a.Name)
	if it == nil {
		t.Fatal("agen hilang")
	}
	if len(it.Devices) != 0 || it.Replies24h != 0 || it.Busy {
		t.Errorf("agen non-bawaan mengklaim perangkat tanpa agen: perangkat=%d balasan=%d busy=%v",
			len(it.Devices), it.Replies24h, it.Busy)
	}
}

// Dua jendela waktu dihitung terpisah, dan "sedang bekerja" hanya 15 menit.
func TestAgentStageJendelaWaktu(t *testing.T) {
	db := testDB(t)
	a := mkAgent(t, db, "Sibuk", true)
	mkDevice(t, db, "dev-a", "CS A", DeviceConnected, &a.ID)

	now := time.Now()
	mkReply(t, db, "dev-a", now.Add(-3*time.Minute)) // masuk 15m dan 24j
	mkReply(t, db, "dev-a", now.Add(-2*time.Hour))   // hanya 24j
	mkReply(t, db, "dev-a", now.Add(-30*time.Hour))  // di luar dua-duanya

	items, err := db.AgentStage(context.Background())
	if err != nil {
		t.Fatal(err)
	}
	it := stageByName(items, "Sibuk")
	if it.Replies24h != 2 {
		t.Errorf("balasan 24 jam = %d, mau 2", it.Replies24h)
	}
	if it.Replies15m != 1 {
		t.Errorf("balasan 15 menit = %d, mau 1", it.Replies15m)
	}
	if !it.Busy {
		t.Error("agen dengan balasan 3 menit lalu seharusnya sedang bekerja")
	}
	if it.LastReplyAt == nil {
		t.Fatal("waktu balasan terakhir kosong")
	}
	if d := now.Sub(*it.LastReplyAt); d < 0 || d > 5*time.Minute {
		t.Errorf("balasan terakhir %v lalu, mau sekitar 3 menit", d)
	}
}

// Agen yang balasannya hanya lama tidak boleh terlihat sedang bekerja.
func TestAgentStageDiamTidakTerlihatBekerja(t *testing.T) {
	db := testDB(t)
	a := mkAgent(t, db, "Diam", true)
	mkDevice(t, db, "dev-a", "CS A", DeviceConnected, &a.ID)
	mkReply(t, db, "dev-a", time.Now().Add(-90*time.Minute))

	items, _ := db.AgentStage(context.Background())
	it := stageByName(items, "Diam")
	if it.Busy || it.Replies15m != 0 {
		t.Errorf("busy=%v balasan15m=%d, mau diam", it.Busy, it.Replies15m)
	}
	if it.Replies24h != 1 {
		t.Errorf("balasan 24 jam = %d, mau 1", it.Replies24h)
	}
}

// Pesan dari perangkat yang sudah dihapus tidak boleh dihitung ke agen mana
// pun. Kalau ikut terhitung, satu agen bisa terlihat sibuk karena pekerjaan
// perangkat yang sudah tidak ada.
func TestAgentStageMengabaikanPerangkatYangHilang(t *testing.T) {
	db := testDB(t)
	a := mkAgent(t, db, "Utama", true)
	mkDevice(t, db, "dev-a", "CS A", DeviceConnected, &a.ID)
	mkReply(t, db, "dev-a", time.Now().Add(-1*time.Minute))
	mkReply(t, db, "dev-hilang", time.Now().Add(-1*time.Minute))

	items, _ := db.AgentStage(context.Background())
	it := stageByName(items, "Utama")
	if it.Replies24h != 1 {
		t.Errorf("balasan 24 jam = %d, mau 1 (pesan perangkat hilang tidak dihitung)", it.Replies24h)
	}
}

// Hanya balasan bot yang dihitung. Pesan masuk, pesan manual operator, dan
// balasan aturan bukan pekerjaan agen AI.
func TestAgentStageHanyaMenghitungBalasanAI(t *testing.T) {
	db := testDB(t)
	ctx := context.Background()
	a := mkAgent(t, db, "Utama", true)
	mkDevice(t, db, "dev-a", "CS A", DeviceConnected, &a.ID)

	now := formatTime(time.Now().Add(-1 * time.Minute))
	for _, src := range []string{SourceIncoming, SourceManual, SourceRule, SourceScheduled, SourceAPI} {
		if _, err := db.ExecContext(ctx,
			`INSERT INTO messages (device_id, chat_id, chat_jid, from_me, body, source, status, timestamp, created_at)
			 VALUES ('dev-a', 1, 'x@s.whatsapp.net', 1, 'bukan ai', ?, 'sent', ?, ?)`, src, now, now); err != nil {
			t.Fatal(err)
		}
	}
	items, _ := db.AgentStage(ctx)
	it := stageByName(items, "Utama")
	if it.Replies24h != 0 || it.Busy {
		t.Errorf("sumber selain ai ikut dihitung: balasan=%d busy=%v", it.Replies24h, it.Busy)
	}
}
