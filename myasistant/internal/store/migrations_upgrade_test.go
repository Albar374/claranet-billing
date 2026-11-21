package store_test

import (
	"context"
	"path/filepath"
	"testing"
	"time"

	"github.com/ragil/myasistant/internal/store"
)

// TestUpgradeFromPreviousBuild guards the append-only migration rule, which is
// not a style preference: this slice is applied by position, so an entry
// inserted in the middle re-runs an ALTER that already ran and the service
// dies on boot with "duplicate column name".
//
// It simulates a database written by the previous build -- every migration
// applied except the last, and the devices table without the column that
// migration adds -- and checks that opening it applies exactly one migration
// and leaves the existing rows intact.
func TestUpgradeFromPreviousBuild(t *testing.T) {
	ctx := context.Background()
	path := filepath.Join(t.TempDir(), "old.db")
	dsn := "file:" + path + "?_pragma=busy_timeout(5000)"

	db, err := store.Open(dsn, time.UTC)
	if err != nil {
		t.Fatalf("open: %v", err)
	}
	dev := &store.Device{Name: "CS lama", Status: store.DeviceConnected}
	if err := db.CreateDevice(ctx, dev); err != nil {
		t.Fatalf("create device: %v", err)
	}
	tech := &store.Technician{Name: "Teknisi lama", Phone: "628111000111", Enabled: true}
	if err := db.CreateTechnician(ctx, tech); err != nil {
		t.Fatalf("create technician: %v", err)
	}
	// Roll the schema back to what the previous build left behind: whatever the
	// LAST migration added is undone, and the version drops one step.
	//
	// Baris-baris di bawah ini harus diperbarui setiap kali satu migrasi
	// ditambahkan di akhir slice, karena yang diundo adalah migrasi terakhir
	// itu. Kalau lupa, uji ini gagal dengan "duplicate column" — yang memang
	// pesan yang sama dengan kegagalan sesungguhnya yang hendak dicegahnya,
	// jadi kegagalannya tidak pernah membingungkan.
	for _, q := range []string{
		`ALTER TABLE followups DROP COLUMN needs_visit`,
		`DELETE FROM schema_version WHERE version = (SELECT MAX(version) FROM schema_version)`,
	} {
		if _, err := db.ExecContext(ctx, q); err != nil {
			t.Fatalf("rollback %q: %v", q, err)
		}
	}
	var before int
	if err := db.QueryRowContext(ctx, `SELECT MAX(version) FROM schema_version`).Scan(&before); err != nil {
		t.Fatalf("version: %v", err)
	}
	if err := db.Close(); err != nil {
		t.Fatalf("close: %v", err)
	}

	// Reopening is what the service does on boot.
	up, err := store.Open(dsn, time.UTC)
	if err != nil {
		t.Fatalf("reopen (migration failed): %v", err)
	}
	defer up.Close()

	var after int
	if err := up.QueryRowContext(ctx, `SELECT MAX(version) FROM schema_version`).Scan(&after); err != nil {
		t.Fatalf("version: %v", err)
	}
	if after != before+1 {
		t.Errorf("schema_version = %d, mau %d (tepat satu migrasi baru)", after, before+1)
	}
	got, err := up.DeviceByID(ctx, dev.ID)
	if err != nil {
		t.Fatalf("device after upgrade: %v", err)
	}
	if got.Name != "CS lama" {
		t.Errorf("nama perangkat = %q, mau %q", got.Name, "CS lama")
	}
	if got.SupervisorNumbers != "" {
		t.Errorf("perangkat lama dapat nomor supervisor %q, mau kosong (pakai daftar umum)", got.SupervisorNumbers)
	}
	// Dan baris petugas yang ditulis sebelum kolom peran ada harus terbaca
	// sebagai teknisi, bukan kosong: peran kosong berarti tidak ada daftar
	// alat yang cocok dan petugas lama mendadak tidak bisa apa-apa.
	// Agen yang ditulis sebelum kolom tugas ada harus terbaca sebagai tanpa
	// tugas, bukan nil yang bikin panik saat dibaca halaman.
	agents, err := up.ListAgents(ctx)
	if err != nil {
		t.Fatalf("agents after upgrade: %v", err)
	}
	for _, a := range agents {
		if a.Tasks == nil {
			t.Errorf("agen %q punya tasks nil, mau daftar kosong", a.Name)
		}
	}

	gotTech, err := up.TechnicianByPhone(ctx, "628111000111")
	if err != nil {
		t.Fatalf("technician after upgrade: %v", err)
	}
	if gotTech == nil {
		t.Fatal("petugas lama hilang setelah migrasi")
	}
	if gotTech.Role != store.StaffTeknisi {
		t.Errorf("peran petugas lama = %q, mau %q", gotTech.Role, store.StaffTeknisi)
	}
	if gotTech.Name != "Teknisi lama" {
		t.Errorf("nama petugas = %q, mau %q", gotTech.Name, "Teknisi lama")
	}
}
