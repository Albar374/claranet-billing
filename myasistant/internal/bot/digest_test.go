package bot

import (
	"context"
	"strings"
	"testing"
	"time"

	"github.com/ragil/myasistant/internal/store"
)

func seedDigestChat(t *testing.T, db *store.DB, dev *store.Device, jid, name string, at time.Time, turns ...string) *store.Chat {
	t.Helper()
	ctx := context.Background()
	c, err := db.EnsureChat(ctx, dev.ID, jid, name, false)
	if err != nil {
		t.Fatal(err)
	}
	for i, body := range turns {
		m := &store.Message{DeviceID: dev.ID, ChatID: c.ID, ChatJID: jid, WAMessageID: jid + "-" + string(rune('a'+i)),
			SenderJID: jid, SenderName: name, Body: body, Timestamp: at.Add(time.Duration(i) * time.Minute)}
		if strings.HasPrefix(body, "AI:") {
			m.FromMe, m.Source, m.Body = true, store.SourceAI, strings.TrimPrefix(body, "AI:")
		} else if strings.HasPrefix(body, "OP:") {
			m.FromMe, m.Source, m.Body = true, store.SourceManual, strings.TrimPrefix(body, "OP:")
		} else {
			m.Source = store.SourceIncoming
		}
		if err := db.SaveMessage(ctx, m); err != nil {
			t.Fatal(err)
		}
	}
	return c
}

func TestSupervisorDigestListsAIHandledCustomers(t *testing.T) {
	eng, db, sender, dev, _ := pipelineFixture(t)
	ctx := context.Background()
	now := time.Now()
	_ = db.SetSetting(ctx, "supervisor.numbers", "628111222333")
	_ = db.SetSetting(ctx, "app.base_url", "https://dash.example.com")

	seedDigestChat(t, db, dev, "628555001@s.whatsapp.net", "Budi", now.Add(-3*time.Hour),
		"Internet saya mati dari pagi", "AI:Coba restart modem dulu ya kak.", "masih mati", "AI:Saya buatkan tiket.")
	seedDigestChat(t, db, dev, "628555002@s.whatsapp.net", "Sari", now.Add(-2*time.Hour),
		"Tagihan bulan ini berapa?", "AI:Rp150.000, jatuh tempo 25 Oktober.", "OP:Sudah saya cek juga, kak.")
	// Answered by an operator only: not the bot's customer, not in the list.
	seedDigestChat(t, db, dev, "628555003@s.whatsapp.net", "Tono", now.Add(-time.Hour),
		"Halo", "OP:Halo kak.")
	// Outside the window.
	seedDigestChat(t, db, dev, "628555004@s.whatsapp.net", "Lama", now.Add(-50*time.Hour),
		"Dulu", "AI:Dulu juga.")
	// A group is never a customer.
	g, _ := db.EnsureChat(ctx, dev.ID, "12036@g.us", "NOC", true)
	_ = db.SaveMessage(ctx, &store.Message{DeviceID: dev.ID, ChatID: g.ID, ChatJID: g.JID, WAMessageID: "g1",
		FromMe: true, Source: store.SourceAI, Body: "Balasan grup", Timestamp: now.Add(-time.Hour)})

	res, err := eng.SendSupervisorDigest(ctx, now.Add(-24*time.Hour), now)
	if err != nil {
		t.Fatalf("send: %v", err)
	}
	if len(res.Sent) != 1 || res.Sent[0] != "628111222333" {
		t.Fatalf("sent = %v", res.Sent)
	}
	if res.Chats != 2 || res.Incoming != 3 || res.AIReplies != 3 {
		t.Fatalf("chats=%d incoming=%d ai=%d", res.Chats, res.Incoming, res.AIReplies)
	}
	text, src := sender.last()
	if src != store.SourceSystem {
		t.Errorf("source = %q", src)
	}
	for _, want := range []string{
		"Laporan Pesan Masuk", "Pelanggan dilayani AI: 2", "Pesan masuk: 3", "Balasan AI: 3", "Balasan operator: 1",
		"Budi (628555001)", "\"Internet saya mati dari pagi\"", "Sari (628555002)", "1 operator",
		"https://dash.example.com/inbox",
	} {
		if !strings.Contains(text, want) {
			t.Errorf("laporan tidak memuat %q:\n%s", want, text)
		}
	}
	for _, leak := range []string{"Tono", "Lama", "NOC"} {
		if strings.Contains(text, leak) {
			t.Errorf("laporan memuat %q yang bukan pelanggan AI:\n%s", leak, text)
		}
	}
	// Newest activity first: Sari (2h ago) before Budi (3h ago).
	if strings.Index(text, "Sari") > strings.Index(text, "Budi") {
		t.Errorf("urutan bukan aktivitas terbaru dulu:\n%s", text)
	}
}

func TestSupervisorDigestQuietWindowStillSent(t *testing.T) {
	eng, db, sender, _, _ := pipelineFixture(t)
	ctx := context.Background()
	_ = db.SetSetting(ctx, "supervisor.numbers", "628111222333")
	res, err := eng.SendSupervisorDigest(ctx, time.Now().Add(-24*time.Hour), time.Now())
	if err != nil {
		t.Fatal(err)
	}
	text, _ := sender.last()
	if res.Chats != 0 || !strings.Contains(text, "Tidak ada percakapan pelanggan yang dijawab AI") {
		t.Fatalf("laporan sepi = %q", text)
	}
}

func TestSupervisorDigestNeedsNumbers(t *testing.T) {
	eng, _, sender, _, _ := pipelineFixture(t)
	if _, err := eng.SendSupervisorDigest(context.Background(), time.Now().Add(-time.Hour), time.Now()); err == nil {
		t.Fatal("tanpa nomor supervisor harus gagal")
	}
	if sender.count() != 0 {
		t.Fatal("ada yang terkirim tanpa nomor")
	}
}

func TestDigestTextCapsTheList(t *testing.T) {
	rows := make([]*store.AIHandledChat, 0, maxDigestChats+5)
	for i := 0; i < maxDigestChats+5; i++ {
		rows = append(rows, &store.AIHandledChat{JID: "62800@s.whatsapp.net", Name: "P" + string(rune('A'+i%26)),
			Incoming: 1, AIReplies: 1, FirstQuestion: "tanya"})
	}
	text := digestText("", "", time.Now().Add(-time.Hour), time.Now(), time.UTC, rows, 0, 0, "")
	if !strings.Contains(text, "(+5 pelanggan lain)") {
		t.Errorf("sisa daftar tidak disebut:\n%s", text)
	}
	if n := len([]rune(text)); n > maxDigestRunes {
		t.Errorf("panjang = %d", n)
	}
}
