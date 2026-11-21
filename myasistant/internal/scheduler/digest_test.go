package scheduler

import (
	"context"
	"testing"
	"time"
)

func TestParseDigestTimes(t *testing.T) {
	got, err := ParseDigestTimes(" 17:00, 8:5 ;17:00\n23:59")
	if err != nil {
		t.Fatal(err)
	}
	if s := FormatDigestTimes(got); s != "08:05, 17:00, 23:59" {
		t.Fatalf("parsed = %q", s)
	}
	for _, bad := range []string{"17", "25:00", "17:60", "tujuh belas", "17:00,x"} {
		if _, err := ParseDigestTimes(bad); err == nil {
			t.Errorf("%q diterima, mau ditolak", bad)
		}
	}
	if got, _ := ParseDigestTimes(""); len(got) != 0 {
		t.Errorf("kosong = %v", got)
	}
}

func TestDigestDue(t *testing.T) {
	loc := jakarta(t)
	times, _ := ParseDigestTimes("08:00, 17:00")
	day := func(h, m int) time.Time { return time.Date(2026, 10, 24, h, m, 0, 0, loc) }
	var never time.Time

	// Before the first slot: nothing.
	if _, ok := digestDue(times, day(7, 59), never, loc); ok {
		t.Error("07:59 jatuh tempo, mau belum")
	}
	// Right at the slot, never run before: due at 08:00.
	if at, ok := digestDue(times, day(8, 0), never, loc); !ok || !at.Equal(day(8, 0)) {
		t.Errorf("08:00 = %v %v", at, ok)
	}
	// Already fired at 08:00: not again at 08:01.
	if _, ok := digestDue(times, day(8, 1), day(8, 0), loc); ok {
		t.Error("08:01 dikirim ulang")
	}
	// Restarted at 17:20 after a 17:00 miss: still due.
	if at, ok := digestDue(times, day(17, 20), day(8, 0), loc); !ok || !at.Equal(day(17, 0)) {
		t.Errorf("17:20 = %v %v", at, ok)
	}
	// Restarted at 21:00: the 17:00 slot is past its grace, nothing is sent.
	if _, ok := digestDue(times, day(21, 0), day(8, 0), loc); ok {
		t.Error("21:00 mengirim laporan basi")
	}
	// A 23:30 slot checked just after midnight is yesterday's slot.
	late, _ := ParseDigestTimes("23:30")
	if at, ok := digestDue(late, day(0, 10).AddDate(0, 0, 1), never, loc); !ok || !at.Equal(day(23, 30)) {
		t.Errorf("00:10 = %v %v", at, ok)
	}
	// Last run recorded in another zone still compares correctly.
	if _, ok := digestDue(times, day(8, 30), day(8, 0).UTC(), loc); ok {
		t.Error("waktu terakhir dalam UTC tidak dikenali")
	}
}

// Switched off, or with no engine, the tick is a no-op and nothing is written.
func TestRunDueDigestOffIsSilent(t *testing.T) {
	s, send, _ := fastScheduler(t)
	ctx := context.Background()
	_ = s.db.SetSetting(ctx, settingDigestTimes, "00:00, 23:59")
	s.runDueDigest(ctx)
	if len(send.texts) != 0 || s.db.GetSetting(ctx, settingDigestLastRun, "") != "" {
		t.Fatal("laporan nonaktif tetap berjalan")
	}
}

func TestDigestWindowClamped(t *testing.T) {
	s, _, _ := fastScheduler(t)
	ctx := context.Background()
	if got := s.DigestWindow(ctx); got != 24*time.Hour {
		t.Errorf("default = %v", got)
	}
	_ = s.db.SetSetting(ctx, settingDigestWindow, "12")
	if got := s.DigestWindow(ctx); got != 12*time.Hour {
		t.Errorf("12 jam = %v", got)
	}
	_ = s.db.SetSetting(ctx, settingDigestWindow, "999")
	if got := s.DigestWindow(ctx); got != 24*time.Hour {
		t.Errorf("di luar batas = %v", got)
	}
}
