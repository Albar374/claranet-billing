package wa

import (
	"context"
	"io"
	"log/slog"
	"path/filepath"
	"sync"
	"testing"
	"time"

	"go.mau.fi/whatsmeow/proto/waE2E"
	"go.mau.fi/whatsmeow/proto/waWeb"
	"go.mau.fi/whatsmeow/types"
	"go.mau.fi/whatsmeow/types/events"
	"google.golang.org/protobuf/proto"

	"github.com/ragil/myasistant/internal/store"
)

// hookRecorder collects what a hook was handed, from whichever goroutine the
// manager ran it on.
type hookRecorder struct {
	mu   sync.Mutex
	msgs []*store.Message
}

func (h *hookRecorder) note(_ context.Context, _ *store.Device, _ *store.Chat, msg *store.Message) {
	h.mu.Lock()
	defer h.mu.Unlock()
	h.msgs = append(h.msgs, msg)
}

func (h *hookRecorder) all() []*store.Message {
	h.mu.Lock()
	defer h.mu.Unlock()
	return append([]*store.Message(nil), h.msgs...)
}

// newHookManager builds a Manager on a throwaway database with both hooks
// recorded and no WhatsApp session at all.
func newHookManager(t *testing.T) (*Manager, *store.Device, *hookRecorder, *hookRecorder) {
	t.Helper()
	dir := t.TempDir()
	db, err := store.Open("file:"+filepath.Join(dir, "hooks.db"), time.UTC)
	if err != nil {
		t.Fatalf("store.Open: %v", err)
	}
	t.Cleanup(func() { _ = db.Close() })

	dev := &store.Device{Name: "Uji", Status: store.DeviceConnected, AutoReply: true, ReplyPrivate: true}
	if err := db.CreateDevice(context.Background(), dev); err != nil {
		t.Fatalf("CreateDevice: %v", err)
	}
	m := New(Options{
		DB:       db,
		Log:      slog.New(slog.NewTextHandler(io.Discard, nil)),
		MediaDir: filepath.Join(dir, "media"),
	})
	inbound, outgoing := &hookRecorder{}, &hookRecorder{}
	m.SetMessageHook(inbound.note)
	m.SetOutgoingHook(outgoing.note)
	return m, dev, inbound, outgoing
}

// textEvent fakes one plain text message in a private chat.
func textEvent(waID, body string, fromMe bool, ts time.Time) *events.Message {
	chat, _ := types.ParseJID("628111222333@s.whatsapp.net")
	return &events.Message{
		Info: types.MessageInfo{
			ID:            waID,
			Timestamp:     ts,
			PushName:      "Budi",
			MessageSource: types.MessageSource{Chat: chat, Sender: chat, IsFromMe: fromMe},
		},
		Message: &waE2E.Message{Conversation: proto.String(body)},
	}
}

// TestPhoneTypedReplyReachesOutgoingHook is the signal the manual takeover
// hangs off: an own-message this application never sent.
func TestPhoneTypedReplyReachesOutgoingHook(t *testing.T) {
	m, dev, inbound, outgoing := newHookManager(t)

	m.onMessageEvent(dev.ID, textEvent("PHONE1", "sudah saya cek ya pak", true, time.Now()))
	m.wg.Wait()

	got := outgoing.all()
	if len(got) != 1 {
		t.Fatalf("balasan dari aplikasi WhatsApp tidak sampai ke hook: %d panggilan", len(got))
	}
	if !got[0].FromMe || got[0].Source != store.SourcePhone {
		t.Fatalf("baris pesan salah: from_me=%v source=%q", got[0].FromMe, got[0].Source)
	}
	if n := len(inbound.all()); n != 0 {
		t.Fatalf("pesan keluar tidak boleh menjalankan pipeline balasan: %d panggilan", n)
	}
}

// TestOwnSendEchoDoesNotReachOutgoingHook covers the duplicate path: every
// message this application sends is stored at send time, so the echo WhatsApp
// delivers afterwards must stop at store.ErrDuplicate.
func TestOwnSendEchoDoesNotReachOutgoingHook(t *testing.T) {
	m, dev, _, outgoing := newHookManager(t)
	ctx := context.Background()

	jid, _ := types.ParseJID("628111222333@s.whatsapp.net")
	if _, err := m.storeOutgoing(ctx, dev.ID, jid, "ECHO1", time.Now(),
		"Halo, ada yang bisa dibantu?", "", "", store.SourceAI, nil); err != nil {
		t.Fatalf("storeOutgoing: %v", err)
	}

	m.onMessageEvent(dev.ID, textEvent("ECHO1", "Halo, ada yang bisa dibantu?", true, time.Now()))
	m.wg.Wait()

	if n := len(outgoing.all()); n != 0 {
		t.Fatalf("pesan yang kita kirim sendiri dianggap balasan manual: %d panggilan", n)
	}
}

// TestHistorySyncedOwnMessageDoesNotReachOutgoingHook guards the replay: a
// message rebuilt from a WebMessageInfo is old news, not a hand-over.
func TestHistorySyncedOwnMessageDoesNotReachOutgoingHook(t *testing.T) {
	m, dev, _, outgoing := newHookManager(t)

	evt := textEvent("HIST1", "iya pak besok kami datang", true, time.Now().Add(-72*time.Hour))
	evt.SourceWebMsg = &waWeb.WebMessageInfo{}

	m.onMessageEvent(dev.ID, evt)
	m.wg.Wait()

	if n := len(outgoing.all()); n != 0 {
		t.Fatalf("pesan hasil sinkronisasi riwayat memicu alih manual: %d panggilan", n)
	}
}

// TestInboundMessageDoesNotReachOutgoingHook keeps the two hooks apart.
func TestInboundMessageDoesNotReachOutgoingHook(t *testing.T) {
	m, dev, inbound, outgoing := newHookManager(t)

	m.onMessageEvent(dev.ID, textEvent("IN1", "internet saya mati", false, time.Now()))
	m.wg.Wait()

	if n := len(inbound.all()); n != 1 {
		t.Fatalf("pesan masuk tidak sampai ke pipeline balasan: %d panggilan", n)
	}
	if n := len(outgoing.all()); n != 0 {
		t.Fatalf("pesan masuk memicu alih manual: %d panggilan", n)
	}
}
