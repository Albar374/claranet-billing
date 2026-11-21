package scheduler

import (
	"context"
	"os"
	"path/filepath"
	"testing"
	"time"
)

// The daily copy is written once the backup hour has passed, only once per
// day, and old daily copies are pruned while anything else in the folder is
// left alone.
func TestDailyBackupWritesOncePerDayAndPrunes(t *testing.T) {
	s, _, _ := fastScheduler(t)
	dir := t.TempDir()
	s.SetBackupDir(dir)
	ctx := context.Background()
	loc := s.loc

	manual := filepath.Join(dir, "myasistant.db.20261024-172921")
	_ = os.WriteFile(manual, []byte("x"), 0o640)
	today := time.Now().In(loc)
	old := filepath.Join(dir, today.AddDate(0, 0, -10).Format(backupPattern))
	_ = os.WriteFile(old, []byte("x"), 0o640)

	early := time.Date(today.Year(), today.Month(), today.Day(), backupHour-1, 30, 0, 0, loc)
	s.dailyBackup(ctx, early)
	if _, err := os.Stat(filepath.Join(dir, today.Format(backupPattern))); err == nil {
		t.Fatal("cadangan ditulis sebelum jam cadangan")
	}

	late := time.Date(today.Year(), today.Month(), today.Day(), backupHour, 5, 0, 0, loc)
	s.dailyBackup(ctx, late)
	path := filepath.Join(dir, today.Format(backupPattern))
	info, err := os.Stat(path)
	if err != nil {
		t.Fatalf("cadangan tidak ditulis: %v", err)
	}
	if info.Size() < 4096 {
		t.Fatalf("cadangan terlalu kecil: %d byte", info.Size())
	}
	if _, err := os.Stat(old); !os.IsNotExist(err) {
		t.Error("cadangan harian lama tidak dihapus")
	}
	if _, err := os.Stat(manual); err != nil {
		t.Error("salinan manual ikut terhapus")
	}
	mod := info.ModTime()
	time.Sleep(20 * time.Millisecond)
	s.dailyBackup(ctx, late.Add(time.Hour))
	if info2, _ := os.Stat(path); !info2.ModTime().Equal(mod) {
		t.Error("cadangan ditulis dua kali dalam sehari")
	}
}
