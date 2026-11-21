package scheduler

import (
	"encoding/json"
	"testing"
	"time"

	"github.com/ragil/myasistant/internal/store"
)

func jakarta(t *testing.T) *time.Location {
	t.Helper()
	loc, err := time.LoadLocation("Asia/Jakarta")
	if err != nil {
		t.Skipf("tzdata unavailable: %v", err)
	}
	return loc
}

func TestNextRunDaily(t *testing.T) {
	loc := jakarta(t)
	from := time.Date(2026, 10, 22, 8, 0, 0, 0, loc)
	next, err := NextRun("0 9 * * *", from, loc)
	if err != nil {
		t.Fatal(err)
	}
	want := time.Date(2026, 10, 22, 9, 0, 0, 0, loc)
	if !next.Equal(want) {
		t.Fatalf("got %v want %v", next, want)
	}
	// strictly after: from exactly at 09:00 rolls to tomorrow
	next, _ = NextRun("0 9 * * *", want, loc)
	if !next.Equal(want.AddDate(0, 0, 1)) {
		t.Fatalf("got %v", next)
	}
}

func TestNextRunTimezone(t *testing.T) {
	loc := jakarta(t)
	// 03:00 UTC is 10:00 WIB, so next 09:00 WIB is the following day (02:00 UTC).
	from := time.Date(2026, 10, 22, 3, 0, 0, 0, time.UTC)
	next, err := NextRun("0 9 * * *", from, loc)
	if err != nil {
		t.Fatal(err)
	}
	if next.Location().String() != "Asia/Jakarta" {
		t.Fatalf("location %v", next.Location())
	}
	want := time.Date(2026, 10, 23, 2, 0, 0, 0, time.UTC)
	if !next.Equal(want) {
		t.Fatalf("got %v want %v", next.UTC(), want)
	}
}

func TestNextRunDescriptorAndEvery(t *testing.T) {
	loc := jakarta(t)
	from := time.Date(2026, 10, 22, 13, 30, 0, 0, loc)
	next, err := NextRun("@daily", from, loc)
	if err != nil {
		t.Fatal(err)
	}
	if want := time.Date(2026, 10, 23, 0, 0, 0, 0, loc); !next.Equal(want) {
		t.Fatalf("@daily got %v", next)
	}
	next, err = NextRun("*/15 * * * *", from, loc)
	if err != nil {
		t.Fatal(err)
	}
	if want := time.Date(2026, 10, 22, 13, 45, 0, 0, loc); !next.Equal(want) {
		t.Fatalf("*/15 got %v", next)
	}
}

func TestNextRunInvalid(t *testing.T) {
	if _, err := NextRun("not a cron", time.Now(), time.UTC); err == nil {
		t.Fatal("expected error")
	}
}

func TestExpandTemplate(t *testing.T) {
	loc := jakarta(t)
	now := time.Date(2026, 10, 22, 7, 5, 0, 0, loc)
	got := expandTemplate("Halo {{name}}, {{date}} {{time}}", "Budi", now)
	if want := "Halo Budi, 22-10-2026 07:05"; got != want {
		t.Fatalf("got %q want %q", got, want)
	}
}

func TestTopSenders(t *testing.T) {
	msgs := []*store.Message{
		{SenderJID: "a@s", SenderName: "Ani"},
		{SenderJID: "b@s", SenderName: "Budi"},
		{SenderJID: "b@s", SenderName: "Budi"},
		{SenderJID: "c@s"},
		{SenderJID: "b@s", SenderName: "Budi"},
		{SenderJID: "a@s", SenderName: "Ani"},
	}
	n, top := topSenders(msgs, 2)
	if n != 3 {
		t.Fatalf("participants %d", n)
	}
	if len(top) != 2 || top[0].Name != "Budi" || top[0].Count != 3 || top[1].Name != "Ani" || top[1].Count != 2 {
		t.Fatalf("top %+v", top)
	}
	b, _ := json.Marshal(top)
	if string(b) != `[{"name":"Budi","count":3},{"name":"Ani","count":2}]` {
		t.Fatalf("json %s", b)
	}
	if n, top := topSenders(nil, 10); n != 0 || len(top) != 0 {
		t.Fatal("empty input")
	}
}
