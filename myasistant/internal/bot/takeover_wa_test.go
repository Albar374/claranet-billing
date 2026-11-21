package bot

import (
	"context"
	"strings"
	"testing"
	"time"

	"github.com/ragil/myasistant/internal/store"
)

// phoneReply is the row internal/wa stores for a message typed in the WhatsApp
// app on the linked phone: ours, but not sent by this application.
func phoneReply(chat *store.Chat, dev *store.Device, id string, at time.Time) *store.Message {
	return &store.Message{
		DeviceID: dev.ID, ChatID: chat.ID, ChatJID: chat.JID, WAMessageID: id,
		SenderJID: dev.JID, SenderName: "CS", FromMe: true,
		Body: "sudah saya cek ya pak", Source: store.SourcePhone,
		Status: "sent", Timestamp: at,
	}
}

func TestPhoneReplyTakesChatOverManually(t *testing.T) {
	eng, db, _, dev, chat := pipelineFixture(t)
	ctx := context.Background()

	eng.NoteOutgoingFromPhone(ctx, dev, chat, phoneReply(chat, dev, "P1", time.Now()))

	fresh, err := db.ChatByID(ctx, chat.ID)
	if err != nil {
		t.Fatalf("ChatByID: %v", err)
	}
	if fresh.AIMode != store.AIModeManual {
		t.Fatalf("chat tidak dialihkan ke manual: %q", fresh.AIMode)
	}
	if fresh.TakeoverBy != takeoverByPhone {
		t.Fatalf("label takeover salah: %q", fresh.TakeoverBy)
	}
	if fresh.TakeoverUntil == nil {
		t.Fatal("jendela takeover tidak diisi, chat akan diam selamanya")
	}

	// The audit entry names the conversation; the customer's words stay out of it.
	acts, err := db.ListActivity(ctx, 10)
	if err != nil || len(acts) == 0 {
		t.Fatalf("aktivitas tidak tercatat: %v (%d)", err, len(acts))
	}
	if acts[0].Action != "takeover.phone" {
		t.Fatalf("aksi aktivitas salah: %q", acts[0].Action)
	}
	if acts[0].Detail == "" || strings.Contains(acts[0].Detail, "sudah saya cek") {
		t.Fatalf("isi pesan ikut tercatat di log aktivitas: %q", acts[0].Detail)
	}
}

// TestPhoneReplyStopsTheBot is the behaviour the owner actually asked for.
func TestPhoneReplyStopsTheBot(t *testing.T) {
	eng, _, sender, dev, chat := pipelineFixture(t)
	ctx := context.Background()

	eng.NoteOutgoingFromPhone(ctx, dev, chat, phoneReply(chat, dev, "P2", time.Now()))
	eng.HandleIncoming(ctx, dev, chat, incoming(chat, dev, "P2-IN", "halo kak"))

	if n := sender.count(); n != 0 {
		t.Fatalf("AI masih menjawab setelah dibalas manusia dari HP: %d pesan", n)
	}
}

// TestHistorySyncedPhoneReplyIsIgnored: an own-message replayed on reconnect
// must not silence a conversation that nobody is handling right now.
func TestHistorySyncedPhoneReplyIsIgnored(t *testing.T) {
	eng, db, _, dev, chat := pipelineFixture(t)
	ctx := context.Background()

	old := time.Now().Add(-phoneTakeoverMaxAge - time.Minute)
	eng.NoteOutgoingFromPhone(ctx, dev, chat, phoneReply(chat, dev, "P3", old))

	fresh, err := db.ChatByID(ctx, chat.ID)
	if err != nil {
		t.Fatalf("ChatByID: %v", err)
	}
	if fresh.AIMode != store.AIModeAuto {
		t.Fatalf("pesan lama mengambil alih chat: %q oleh %q", fresh.AIMode, fresh.TakeoverBy)
	}
}

// TestPhoneReplyLeavesAnOffChatOff: "off" is a standing decision and has no
// expiry; a manual window written over it would hand the chat back to the bot.
func TestPhoneReplyLeavesAnOffChatOff(t *testing.T) {
	eng, db, _, dev, chat := pipelineFixture(t)
	ctx := context.Background()

	if err := db.SetChatAIMode(ctx, chat.ID, store.AIModeOff, "", nil); err != nil {
		t.Fatalf("SetChatAIMode: %v", err)
	}
	eng.NoteOutgoingFromPhone(ctx, dev, chat, phoneReply(chat, dev, "P4", time.Now()))

	fresh, err := db.ChatByID(ctx, chat.ID)
	if err != nil {
		t.Fatalf("ChatByID: %v", err)
	}
	if fresh.AIMode != store.AIModeOff {
		t.Fatalf("chat yang dimatikan ikut berubah: %q", fresh.AIMode)
	}
	if fresh.TakeoverBy != "" {
		t.Fatalf("chat yang dimatikan diberi label takeover: %q", fresh.TakeoverBy)
	}
}

// TestPhoneReplyRefreshesEscalationWithoutStealingIt: an escalated chat is
// already manual, so the reply only pushes the window out — "supervisor" has
// its own badge in the dashboard and must survive.
func TestPhoneReplyRefreshesEscalationWithoutStealingIt(t *testing.T) {
	eng, db, _, dev, chat := pipelineFixture(t)
	ctx := context.Background()

	soon := time.Now().Add(time.Minute)
	if err := db.SetChatAIMode(ctx, chat.ID, store.AIModeManual, "supervisor", &soon); err != nil {
		t.Fatalf("SetChatAIMode: %v", err)
	}
	eng.NoteOutgoingFromPhone(ctx, dev, chat, phoneReply(chat, dev, "P5", time.Now()))

	fresh, err := db.ChatByID(ctx, chat.ID)
	if err != nil {
		t.Fatalf("ChatByID: %v", err)
	}
	if fresh.TakeoverBy != "supervisor" {
		t.Fatalf("label eskalasi tertimpa: %q", fresh.TakeoverBy)
	}
	if fresh.TakeoverUntil == nil || !fresh.TakeoverUntil.After(soon) {
		t.Fatalf("jendela manual tidak diperpanjang: %v", fresh.TakeoverUntil)
	}
}

// TestPhoneReplyInGroupKeepsTheBot: the bot only speaks in a group when the
// trigger word appears, so the owner chatting there is not a hand-over.
func TestPhoneReplyInGroupKeepsTheBot(t *testing.T) {
	eng, db, _, dev, _ := pipelineFixture(t)
	ctx := context.Background()

	group, err := db.EnsureChat(ctx, dev.ID, "628111-1234@g.us", "Tim Teknisi", true)
	if err != nil {
		t.Fatalf("EnsureChat: %v", err)
	}
	eng.NoteOutgoingFromPhone(ctx, dev, group, phoneReply(group, dev, "P6", time.Now()))

	fresh, err := db.ChatByID(ctx, group.ID)
	if err != nil {
		t.Fatalf("ChatByID: %v", err)
	}
	if fresh.AIMode != store.AIModeAuto {
		t.Fatalf("grup ikut dialihkan ke manual: %q", fresh.AIMode)
	}
}
