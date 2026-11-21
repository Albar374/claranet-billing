package bot

import (
	"context"
	"strings"
	"testing"
	"time"

	"github.com/ragil/myasistant/internal/store"
)

// Riwayat yang dibaca model dibatasi jendela waktu: pesan kemarin tidak ikut,
// hanya pesan dalam beberapa menit terakhir — tetapi pesan yang sedang dibalas
// selalu disertakan.
func TestHistoryWindowDropsOldMessages(t *testing.T) {
	eng, db, _, dev, chat := pipelineFixture(t)
	ctx := context.Background()
	save := func(body string, ts time.Time) *store.Message {
		m := &store.Message{DeviceID: dev.ID, ChatID: chat.ID, ChatJID: chat.JID, Body: body, Timestamp: ts}
		if err := db.SaveMessage(ctx, m); err != nil {
			t.Fatal(err)
		}
		return m
	}
	save("pesan kemarin", time.Now().Add(-24*time.Hour))
	save("pesan baru", time.Now().Add(-30*time.Second))
	cur := save("halo sekarang", time.Now())

	joined := func() string {
		var sb strings.Builder
		for _, m := range eng.history(ctx, chat, 50, cur) {
			sb.WriteString(m.Content)
			sb.WriteString("\n")
		}
		return sb.String()
	}

	// Jendela bawaan 2 menit.
	got := joined()
	if strings.Contains(got, "pesan kemarin") {
		t.Errorf("pesan kemarin tidak boleh ikut dalam jendela 2 menit:\n%s", got)
	}
	if !strings.Contains(got, "pesan baru") || !strings.Contains(got, "halo sekarang") {
		t.Errorf("pesan dalam 2 menit (termasuk yang sedang dibalas) harus ikut:\n%s", got)
	}

	// Jendela 0 = tanpa batas waktu: pesan lama ikut lagi.
	if err := db.SetSetting(ctx, "bot.history_window_minutes", "0"); err != nil {
		t.Fatal(err)
	}
	if got = joined(); !strings.Contains(got, "pesan kemarin") {
		t.Errorf("dengan jendela 0, pesan lama harus ikut:\n%s", got)
	}
}
