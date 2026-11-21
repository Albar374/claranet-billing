package store

import (
	"context"
	"testing"
	"time"
)

func TestFollowupAutoCloseAndProgress(t *testing.T) {
	db := testDB(t)
	ctx := context.Background()

	open := &Followup{ChatID: 11, Issue: "internet mati"}
	prog := &Followup{ChatID: 12, Issue: "lemot"}
	fresh := &Followup{ChatID: 13, Issue: "baru"}
	for _, f := range []*Followup{open, prog, fresh} {
		if err := db.CreateFollowup(ctx, f); err != nil {
			t.Fatal(err)
		}
		if f.StatusSince.IsZero() {
			t.Fatalf("status_since kosong setelah create")
		}
	}

	// A human reply moves the open row to progress and keeps the reply as note.
	row, err := db.MarkFollowupInProgress(ctx, 12, "Besok pagi teknisi visit ke lokasi", "supervisor")
	if err != nil || row == nil {
		t.Fatalf("mark progress: row=%v err=%v", row, err)
	}
	if row.Status != FollowupProgress || row.Note != "Solusi supervisor: Besok pagi teknisi visit ke lokasi" {
		t.Fatalf("status/note salah: %q %q", row.Status, row.Note)
	}
	// A second reply does not demote or rewrite anything.
	if again, _ := db.MarkFollowupInProgress(ctx, 12, "Sudah ditangani ya", "cs"); again != nil {
		t.Fatalf("baris diproses tidak boleh diubah lagi")
	}

	// Status clock: a recheck-style UpdateFollowup must not reset it.
	before := row.StatusSince
	time.Sleep(1100 * time.Millisecond)
	row.Signal = "-21 dBm"
	if err := db.UpdateFollowup(ctx, row); err != nil {
		t.Fatal(err)
	}
	row, _ = db.FollowupByID(ctx, row.ID)
	if !row.StatusSince.Equal(before) {
		t.Fatalf("status_since bergeser karena update biasa: %v -> %v", before, row.StatusSince)
	}

	// Nothing closes before its time.
	now := time.Now()
	closed, err := db.AutoCloseFollowups(ctx, now.Add(23*time.Hour))
	if err != nil || len(closed) != 0 {
		t.Fatalf("terlalu dini: closed=%d err=%v", len(closed), err)
	}
	// 25 h later: the progress row goes, the open ones stay.
	closed, err = db.AutoCloseFollowups(ctx, now.Add(25*time.Hour))
	if err != nil || len(closed) != 1 || closed[0].ChatID != 12 {
		t.Fatalf("progress 1x24: closed=%v err=%v", closed, err)
	}
	if closed[0].ResolvedBy != FollowupAutoCloseBy || closed[0].Status != FollowupDone {
		t.Fatalf("penutup salah: %+v", closed[0])
	}
	// 49 h later: both open rows go.
	closed, err = db.AutoCloseFollowups(ctx, now.Add(49*time.Hour))
	if err != nil || len(closed) != 2 {
		t.Fatalf("open 2x24: closed=%d err=%v", len(closed), err)
	}
	if n, _ := db.CountOpenFollowups(ctx); n != 0 {
		t.Fatalf("masih ada %d terbuka", n)
	}
}
