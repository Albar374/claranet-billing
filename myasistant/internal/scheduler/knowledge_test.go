package scheduler

import (
	"context"
	"testing"
	"time"

	"github.com/ragil/myasistant/internal/store"
)

// TestLearningFollowsTheConfiguredPeriod is the scheduler half of the settable
// period: one tick runs the pass when the period has elapsed and leaves it
// alone when it has not. It uses the real engine against a local stub model,
// so the whole path — setting, due check, run, watermark — is exercised.
func TestLearningFollowsTheConfiguredPeriod(t *testing.T) {
	model := newFakeModel(t)
	s, _ := reportScheduler(t, model)
	ctx := context.Background()

	// Learning needs a corpus above the floor, and a run consumes it by
	// moving the watermark. Every case below therefore seeds fresh messages
	// first, so the only thing deciding whether a pass runs is the period —
	// not an empty backlog.
	c, err := s.db.EnsureChat(ctx, "dev1", "628111@s.whatsapp.net", "Budi", false)
	if err != nil {
		t.Fatal(err)
	}
	seq := 0
	seedCorpus := func() {
		t.Helper()
		for i := 0; i < 30; i++ {
			seq++
			if err := s.db.SaveMessage(ctx, &store.Message{
				DeviceID: "dev1", ChatID: c.ID, ChatJID: c.JID, SenderName: "Budi",
				Body: "internet mati pak, lampu merah", Source: store.SourceIncoming,
				Timestamp: time.Now().Add(-time.Duration(seq) * time.Second),
			}); err != nil {
				t.Fatal(err)
			}
		}
	}
	seedCorpus()
	set := func(k, v string) {
		if err := s.db.SetSetting(ctx, k, v); err != nil {
			t.Fatal(err)
		}
	}
	set("knowledge.auto", "true")

	// Period one hour, last run two hours ago: this tick learns.
	set("knowledge.interval_hours", "1")
	set("knowledge.last_learn_at", time.Now().Add(-2*time.Hour).Format(time.RFC3339))
	before := model.count()
	s.tick(ctx)
	if model.count() == before {
		t.Fatal("periode 1 jam sudah terlewat tetapi pembelajaran tidak jalan")
	}
	last := s.db.GetSetting(ctx, "knowledge.last_learn_at", "")
	if t0, err := time.Parse(time.RFC3339, last); err != nil || time.Since(t0) > time.Minute {
		t.Fatalf("catatan waktu belajar tidak diperbarui: %q (%v)", last, err)
	}

	// Fresh messages waiting, period now a day: the next tick must not spend
	// a call — the backlog is not the reason, the period is.
	seedCorpus()
	set("knowledge.interval_hours", "24")
	before = model.count()
	s.tick(ctx)
	if model.count() != before {
		t.Fatalf("periode sehari tetapi jalan lagi: %d -> %d panggilan", before, model.count())
	}

	// Shorten the period below the elapsed time and it runs again — the point
	// of the setting is that it takes effect without a restart.
	set("knowledge.last_learn_at", time.Now().Add(-3*time.Hour).Format(time.RFC3339))
	set("knowledge.interval_hours", "2")
	seedCorpus()
	before = model.count()
	s.tick(ctx)
	if model.count() == before {
		t.Fatal("periode diperpendek ke 2 jam tetapi pembelajaran tidak jalan")
	}

	// Switched off, nothing runs however long it has been.
	set("knowledge.auto", "false")
	set("knowledge.last_learn_at", time.Now().Add(-100*time.Hour).Format(time.RFC3339))
	seedCorpus()
	before = model.count()
	s.tick(ctx)
	if model.count() != before {
		t.Fatal("belajar otomatis dimatikan tetapi tetap jalan")
	}
}
