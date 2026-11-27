package appchat

import (
	"context"
	"encoding/json"
	"io"
	"log/slog"
	"net/http"
	"net/http/httptest"
	"path/filepath"
	"sync"
	"sync/atomic"
	"testing"
	"time"

	"github.com/ragil/myasistant/internal/billing"
	"github.com/ragil/myasistant/internal/store"
	"github.com/ragil/myasistant/internal/wa"
)

// fakeWA records what would have gone to WhatsApp.
type fakeWA struct {
	mu        sync.Mutex
	sent      []fakeSend
	typing    int
	connected map[string]bool
}

type fakeSend struct{ Device, JID, Text, Source string }

func (f *fakeWA) SendText(_ context.Context, deviceID, toJID, text, source string) (*store.Message, error) {
	f.mu.Lock()
	defer f.mu.Unlock()
	f.sent = append(f.sent, fakeSend{deviceID, toJID, text, source})
	return &store.Message{DeviceID: deviceID, ChatJID: toJID, Body: text, Source: source, FromMe: true}, nil
}

func (f *fakeWA) SendTyping(context.Context, string, string, bool) error {
	f.mu.Lock()
	f.typing++
	f.mu.Unlock()
	return nil
}

func (f *fakeWA) SendImage(_ context.Context, deviceID, toJID string, _ wa.Attachment, caption, source string) (*store.Message, error) {
	return f.SendText(context.Background(), deviceID, toJID, caption, source)
}

func (f *fakeWA) PhoneForJID(_ context.Context, _, jid string) string { return "wa:" + jid }

func (f *fakeWA) IsConnected(id string) bool { return f.connected[id] }

func (f *fakeWA) typings() int {
	f.mu.Lock()
	defer f.mu.Unlock()
	return f.typing
}

func (f *fakeWA) sends() []fakeSend {
	f.mu.Lock()
	defer f.mu.Unlock()
	return append([]fakeSend(nil), f.sent...)
}

// billingStub is billing's /api/integrasi/chat/balas.
type billingStub struct {
	srv    *httptest.Server
	mu     sync.Mutex
	bodies []map[string]any
	heads  []http.Header
	hits   atomic.Int32
	fail   atomic.Int32 // answer 500 to this many requests first
}

func newBillingStub(t *testing.T) *billingStub {
	t.Helper()
	b := &billingStub{}
	b.srv = httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		b.hits.Add(1)
		if r.URL.Path != billing.ChatReplyPath || r.Method != http.MethodPost {
			http.NotFound(w, r)
			return
		}
		if b.fail.Load() > 0 {
			b.fail.Add(-1)
			w.WriteHeader(http.StatusInternalServerError)
			return
		}
		raw, _ := io.ReadAll(r.Body)
		var body map[string]any
		_ = json.Unmarshal(raw, &body)
		b.mu.Lock()
		b.bodies = append(b.bodies, body)
		b.heads = append(b.heads, r.Header.Clone())
		b.mu.Unlock()
		w.Header().Set("Content-Type", "application/json")
		_, _ = w.Write([]byte(`{"success":true,"message_id":121}`))
	}))
	t.Cleanup(b.srv.Close)
	return b
}

func (b *billingStub) last(t *testing.T) (map[string]any, http.Header) {
	t.Helper()
	b.mu.Lock()
	defer b.mu.Unlock()
	if len(b.bodies) == 0 {
		t.Fatal("billing tidak menerima callback")
	}
	return b.bodies[len(b.bodies)-1], b.heads[len(b.heads)-1]
}

func fixture(t *testing.T) (*Channel, *store.DB, *fakeWA, *billingStub) {
	t.Helper()
	dsn := "file:" + filepath.Join(t.TempDir(), "app.db") + "?_pragma=busy_timeout(5000)"
	db, err := store.Open(dsn, time.UTC)
	if err != nil {
		t.Fatalf("open: %v", err)
	}
	t.Cleanup(func() { _ = db.Close() })
	stub := newBillingStub(t)
	bc := billing.New(stub.srv.URL, "kunci-layanan", nil)
	fw := &fakeWA{connected: map[string]bool{}}
	ch := New(db, fw, nil, slog.New(slog.NewTextHandler(io.Discard, nil)))
	ch.SetBilling(func() *billing.Client { return bc })
	return ch, db, fw, stub
}

func validInbound() *InboundRequest {
	return &InboundRequest{
		Channel: "app", Company: "A", ConversationID: 12, CustomerID: 95,
		CustomerCode: "PGT-095", Phone: "0812 3456 789", Name: "Ahmad",
		Text: "  internet saya mati  ", MessageID: 118,
	}
}

func TestAcceptStoresMessageAndRunsHook(t *testing.T) {
	ch, db, _, _ := fixture(t)
	ctx := context.Background()
	got := make(chan *store.Message, 2)
	var gotDev *store.Device
	ch.SetMessageHook(func(_ context.Context, dev *store.Device, chat *store.Chat, msg *store.Message) {
		gotDev = dev
		got <- msg
	})

	req := validInbound()
	if err := req.Validate(); err != nil {
		t.Fatalf("validate: %v", err)
	}
	if req.Company != "a" || req.Text != "internet saya mati" || req.Phone != "628123456789" {
		t.Fatalf("normalisasi salah: %+v", req)
	}
	res, err := ch.Accept(ctx, req)
	if err != nil {
		t.Fatalf("accept: %v", err)
	}
	select {
	case m := <-got:
		if m.Body != "internet saya mati" || m.Source != store.SourceIncoming || m.FromMe {
			t.Fatalf("pesan ke hook salah: %+v", m)
		}
	case <-time.After(3 * time.Second):
		t.Fatal("hook tidak dipanggil")
	}
	ch.Wait()
	if gotDev == nil || gotDev.ID != store.AppDeviceID || gotDev.Status != store.DeviceApp || !gotDev.AutoReply || !gotDev.ReplyPrivate {
		t.Fatalf("perangkat aplikasi salah: %+v", gotDev)
	}

	chat, err := db.ChatByID(ctx, res.ChatID)
	if err != nil {
		t.Fatalf("chat: %v", err)
	}
	if chat.JID != store.AppJID("a", 95) || chat.JID != "app-a-95@app" {
		t.Fatalf("jid = %q", chat.JID)
	}
	if chat.Channel != store.ChannelApp || chat.CustomerName != "Ahmad" || chat.CustomerID != "PGT-095" {
		t.Fatalf("chat app tidak dikenali: %+v", chat)
	}
	ac, err := db.AppChatByChatID(ctx, chat.ID)
	if err != nil {
		t.Fatalf("app chat: %v", err)
	}
	if ac.Company != "a" || ac.CustomerID != 95 || ac.ConversationID != 12 || ac.LastMessageID != 118 || ac.Phone != "628123456789" {
		t.Fatalf("identitas salah: %+v", ac)
	}
	if p := ch.PhoneForJID(ctx, store.AppDeviceID, chat.JID); p != "628123456789" {
		t.Fatalf("PhoneForJID = %q", p)
	}

	// The same message again is stored once and answered once.
	again := validInbound()
	_ = again.Validate()
	res2, err := ch.Accept(ctx, again)
	if err != nil {
		t.Fatalf("accept ulang: %v", err)
	}
	if !res2.Duplicate || res2.ChatID != res.ChatID {
		t.Fatalf("duplikat tidak dikenali: %+v", res2)
	}
	ch.Wait()
	select {
	case <-got:
		t.Fatal("pesan duplikat menjalankan hook lagi")
	default:
	}
	msgs, _ := db.ListMessages(ctx, chat.ID, 10, 0)
	if len(msgs) != 1 {
		t.Fatalf("pesan tersimpan = %d, mau 1", len(msgs))
	}
}

func TestAcceptDisabled(t *testing.T) {
	ch, db, _, _ := fixture(t)
	ctx := context.Background()
	_ = db.SetSetting(ctx, SettingEnabled, "false")
	req := validInbound()
	_ = req.Validate()
	if _, err := ch.Accept(ctx, req); err != ErrDisabled {
		t.Fatalf("err = %v, mau ErrDisabled", err)
	}
}

func TestValidateRejects(t *testing.T) {
	cases := map[string]func(r *InboundRequest){
		"channel wa":       func(r *InboundRequest) { r.Channel = "wa" },
		"tanpa company":    func(r *InboundRequest) { r.Company = "" },
		"company aneh":     func(r *InboundRequest) { r.Company = "a b" },
		"tanpa customer":   func(r *InboundRequest) { r.CustomerID = 0 },
		"teks kosong":      func(r *InboundRequest) { r.Text = "   " },
		"message_id minus": func(r *InboundRequest) { r.MessageID = -1 },
	}
	for name, mutate := range cases {
		r := validInbound()
		mutate(r)
		if err := r.Validate(); err == nil {
			t.Errorf("%s: lolos validasi", name)
		}
	}
}

func TestFlexDecoding(t *testing.T) {
	var r InboundRequest
	raw := `{"channel":"app","company":"b","customer_id":"95","conversation_id":null,"customer_code":12345,"phone":628123,"text":"x","message_id":7,"extra":true}`
	if err := json.Unmarshal([]byte(raw), &r); err != nil {
		t.Fatalf("decode: %v", err)
	}
	if r.CustomerID != 95 || r.ConversationID != 0 || r.CustomerCode != "12345" || r.Phone != "628123" || r.MessageID != 7 {
		t.Fatalf("decode salah: %+v", r)
	}
}

// seedAppChat accepts one message without a hook, so no reply runs.
func seedAppChat(t *testing.T, ch *Channel) *store.Chat {
	t.Helper()
	req := validInbound()
	if err := req.Validate(); err != nil {
		t.Fatalf("validate: %v", err)
	}
	res, err := ch.Accept(context.Background(), req)
	if err != nil {
		t.Fatalf("accept: %v", err)
	}
	c, err := ch.db.ChatByID(context.Background(), res.ChatID)
	if err != nil {
		t.Fatalf("chat: %v", err)
	}
	return c
}

func TestSenderRoutesAppChatToBilling(t *testing.T) {
	ch, db, fw, stub := fixture(t)
	ctx := context.Background()
	chat := seedAppChat(t, ch)

	msg, err := ch.SendText(ctx, store.AppDeviceID, chat.JID, "Baik, kami cek dulu ya.", store.SourceAI)
	if err != nil {
		t.Fatalf("send: %v", err)
	}
	if len(fw.sends()) != 0 {
		t.Fatalf("balasan aplikasi bocor ke WhatsApp: %+v", fw.sends())
	}
	body, head := stub.last(t)
	if head.Get("X-Service-Key") != "kunci-layanan" || head.Get("X-Company") != "a" {
		t.Fatalf("header salah: key=%q company=%q", head.Get("X-Service-Key"), head.Get("X-Company"))
	}
	want := map[string]any{
		"conversation_id": float64(12), "customer_id": float64(95), "text": "Baik, kami cek dulu ya.",
		"source": "ai", "sender_name": "MyAssistant", "handoff": false, "reply_to": float64(118),
		"external_id": "ma-" + itoa(msg.ID),
	}
	for k, v := range want {
		if body[k] != v {
			t.Errorf("%s = %#v, mau %#v", k, body[k], v)
		}
	}
	stored, err := db.MessageByID(ctx, msg.ID)
	if err != nil {
		t.Fatalf("pesan keluar: %v", err)
	}
	if !stored.FromMe || stored.Status != "sent" || stored.WAMessageID != "ma-"+itoa(msg.ID) || stored.DeviceID != store.AppDeviceID {
		t.Fatalf("pesan keluar salah: %+v", stored)
	}

	// Typing is a no-op for the app, and never reaches WhatsApp.
	if err := ch.SendTyping(ctx, store.AppDeviceID, chat.JID, true); err != nil {
		t.Fatalf("typing: %v", err)
	}
	if fw.typings() != 0 {
		t.Fatal("typing aplikasi diteruskan ke WhatsApp")
	}

	// A manual reply carries the operator's name and source manual.
	if _, err := ch.SendManual(ctx, chat, "Halo, saya Rina.", "Rina"); err != nil {
		t.Fatalf("manual: %v", err)
	}
	body, _ = stub.last(t)
	if body["source"] != "manual" || body["sender_name"] != "Rina" {
		t.Fatalf("balasan manual salah: %#v", body)
	}

	// A handoff is a callback with handoff true and no text.
	if err := ch.NotifyHandoff(ctx, store.AppDeviceID, chat.JID); err != nil {
		t.Fatalf("handoff: %v", err)
	}
	body, _ = stub.last(t)
	if body["handoff"] != true || body["text"] != "" {
		t.Fatalf("handoff salah: %#v", body)
	}
}

func TestSenderLeavesWhatsAppUntouched(t *testing.T) {
	ch, _, fw, stub := fixture(t)
	ctx := context.Background()
	if _, err := ch.SendText(ctx, "dev-wa", "628111@s.whatsapp.net", "halo", store.SourceAI); err != nil {
		t.Fatalf("send: %v", err)
	}
	if err := ch.SendTyping(ctx, "dev-wa", "628111@s.whatsapp.net", true); err != nil {
		t.Fatalf("typing: %v", err)
	}
	got := fw.sends()
	if len(got) != 1 || got[0] != (fakeSend{"dev-wa", "628111@s.whatsapp.net", "halo", store.SourceAI}) {
		t.Fatalf("WhatsApp menerima %+v", got)
	}
	if fw.typings() != 1 {
		t.Fatalf("typing WhatsApp = %d, mau 1", fw.typings())
	}
	if p := ch.PhoneForJID(ctx, "dev-wa", "628111@s.whatsapp.net"); p != "wa:628111@s.whatsapp.net" {
		t.Fatalf("PhoneForJID WhatsApp tidak diteruskan: %q", p)
	}
	if stub.hits.Load() != 0 {
		t.Fatal("pesan WhatsApp memanggil billing")
	}
}

func TestSenderCarriesPhoneTargetsOverWhatsApp(t *testing.T) {
	ch, db, fw, stub := fixture(t)
	ctx := context.Background()
	seedAppChat(t, ch)
	wadev := &store.Device{Name: "CS", Status: store.DeviceConnected, AutoReply: true, ReplyPrivate: true}
	if err := db.CreateDevice(ctx, wadev); err != nil {
		t.Fatalf("device: %v", err)
	}
	// Nothing connected: a clear error, nothing sent.
	if _, err := ch.SendText(ctx, store.AppDeviceID, "628999", "eskalasi", store.SourceSystem); err == nil {
		t.Fatal("tanpa perangkat WhatsApp terhubung harus gagal")
	}
	fw.connected[wadev.ID] = true
	if _, err := ch.SendText(ctx, store.AppDeviceID, "628999", "eskalasi", store.SourceSystem); err != nil {
		t.Fatalf("send: %v", err)
	}
	got := fw.sends()
	if len(got) != 1 || got[0].Device != wadev.ID || got[0].JID != "628999" {
		t.Fatalf("eskalasi dari chat aplikasi tidak lewat WhatsApp: %+v", got)
	}
	if stub.hits.Load() != 0 {
		t.Fatal("pesan ke nomor WhatsApp memanggil billing")
	}
}

func TestSenderRetriesAndMarksFailure(t *testing.T) {
	ch, db, _, stub := fixture(t)
	ctx := context.Background()
	chat := seedAppChat(t, ch)

	// One 5xx is absorbed by the retry.
	stub.fail.Store(1)
	if _, err := ch.SendText(ctx, store.AppDeviceID, chat.JID, "satu", store.SourceRule); err != nil {
		t.Fatalf("retry tidak menyelamatkan: %v", err)
	}
	body, _ := stub.last(t)
	if body["source"] != "rule" {
		t.Fatalf("source = %v", body["source"])
	}

	// Billing down for good: an error, and the row says failed.
	stub.fail.Store(10)
	msg, err := ch.SendText(ctx, store.AppDeviceID, chat.JID, "dua", store.SourceAI)
	if err == nil {
		t.Fatal("billing mati harus mengembalikan error")
	}
	if msg == nil {
		t.Fatal("pesan gagal tidak dikembalikan")
	}
	stored, err := db.MessageByID(ctx, msg.ID)
	if err != nil {
		t.Fatalf("pesan: %v", err)
	}
	if stored.Status != "failed" {
		t.Fatalf("status = %q, mau failed", stored.Status)
	}
}

func TestSetMode(t *testing.T) {
	ch, db, _, _ := fixture(t)
	ctx := context.Background()
	chat := seedAppChat(t, ch)

	req := &ModeRequest{Channel: "app", Company: "a", CustomerID: 95, Mode: "manual"}
	if err := req.Validate(); err != nil {
		t.Fatalf("validate: %v", err)
	}
	id, found, err := ch.SetMode(ctx, req)
	if err != nil || !found || id != chat.ID {
		t.Fatalf("SetMode = %d %v %v", id, found, err)
	}
	c, _ := db.ChatByID(ctx, chat.ID)
	if c.AIMode != store.AIModeManual || c.TakeoverUntil != nil {
		t.Fatalf("mode = %q until %v, mau manual tanpa batas", c.AIMode, c.TakeoverUntil)
	}

	req = &ModeRequest{Channel: "app", Company: "a", CustomerID: 95, Mode: "auto"}
	_ = req.Validate()
	if _, _, err := ch.SetMode(ctx, req); err != nil {
		t.Fatalf("auto: %v", err)
	}
	c, _ = db.ChatByID(ctx, chat.ID)
	if c.AIMode != store.AIModeAuto {
		t.Fatalf("mode = %q, mau auto", c.AIMode)
	}

	unknown := &ModeRequest{Channel: "app", Company: "b", CustomerID: 1, Mode: "auto"}
	_ = unknown.Validate()
	if _, found, err := ch.SetMode(ctx, unknown); err != nil || found {
		t.Fatalf("chat tak dikenal: found=%v err=%v", found, err)
	}
	bad := &ModeRequest{Channel: "app", Company: "a", CustomerID: 95, Mode: "entah"}
	if err := bad.Validate(); err == nil {
		t.Fatal("mode tidak dikenal lolos validasi")
	}
}

func itoa(n int64) string {
	b, _ := json.Marshal(n)
	return string(b)
}
