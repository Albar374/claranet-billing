package httpapi

import (
	"context"
	"encoding/json"
	"io"
	"log/slog"
	"net/http"
	"net/http/httptest"
	"strconv"
	"strings"
	"sync"
	"testing"
	"time"

	"github.com/ragil/myasistant/internal/appchat"
	"github.com/ragil/myasistant/internal/billing"
	"github.com/ragil/myasistant/internal/store"
	"github.com/ragil/myasistant/internal/wa"
)

// appFakeWA stands in for wa.Manager behind the app channel.
type appFakeWA struct {
	mu   sync.Mutex
	sent int
}

func (f *appFakeWA) SendText(_ context.Context, deviceID, toJID, text, source string) (*store.Message, error) {
	f.mu.Lock()
	f.sent++
	f.mu.Unlock()
	return &store.Message{DeviceID: deviceID, ChatJID: toJID, Body: text, Source: source, FromMe: true}, nil
}

func (f *appFakeWA) SendTyping(context.Context, string, string, bool) error { return nil }

func (f *appFakeWA) SendImage(_ context.Context, deviceID, toJID string, _ wa.Attachment, caption, source string) (*store.Message, error) {
	return f.SendText(context.Background(), deviceID, toJID, caption, source)
}

func (f *appFakeWA) PhoneForJID(context.Context, string, string) string { return "" }

func (f *appFakeWA) IsConnected(string) bool { return false }

// appTestServer wires an app channel into the test server, with a billing stub
// recording every callback and a hook recording every message handed to the bot.
type appTestServer struct {
	srv     *Server
	db      *store.DB
	ts      *httptest.Server
	key     string
	hooked  chan *store.Message
	mu      sync.Mutex
	replies []map[string]any
	heads   []http.Header
}

func newAppTestServer(t *testing.T) *appTestServer {
	t.Helper()
	srv, db := newTestServer(t)
	a := &appTestServer{srv: srv, db: db, hooked: make(chan *store.Message, 8)}

	bill := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		raw, _ := io.ReadAll(r.Body)
		var body map[string]any
		_ = json.Unmarshal(raw, &body)
		a.mu.Lock()
		a.replies = append(a.replies, body)
		a.heads = append(a.heads, r.Header.Clone())
		a.mu.Unlock()
		w.Header().Set("Content-Type", "application/json")
		_, _ = w.Write([]byte(`{"success":true,"message_id":121}`))
	}))
	t.Cleanup(bill.Close)
	bc := billing.New(bill.URL, "kunci-layanan", nil)

	ch := appchat.New(db, &appFakeWA{}, nil, slog.New(slog.NewTextHandler(io.Discard, nil)))
	ch.SetBilling(func() *billing.Client { return bc })
	ch.SetMessageHook(func(_ context.Context, _ *store.Device, _ *store.Chat, msg *store.Message) {
		a.hooked <- msg
	})
	t.Cleanup(ch.Wait)
	srv.app = ch

	k := &store.APIKey{Name: "billing", Key: "kunci-gateway-uji", Enabled: true}
	if err := db.CreateAPIKey(context.Background(), k); err != nil {
		t.Fatalf("CreateAPIKey: %v", err)
	}
	a.key = k.Key
	a.ts = httptest.NewServer(srv.Handler())
	t.Cleanup(a.ts.Close)
	return a
}

func (a *appTestServer) post(t *testing.T, path, key, body string) (int, map[string]any) {
	t.Helper()
	req, _ := http.NewRequest(http.MethodPost, a.ts.URL+path, strings.NewReader(body))
	req.Header.Set("Content-Type", "application/json")
	if key != "" {
		req.Header.Set("X-API-Key", key)
	}
	res, err := http.DefaultClient.Do(req)
	if err != nil {
		t.Fatalf("POST %s: %v", path, err)
	}
	defer res.Body.Close()
	var out map[string]any
	_ = json.NewDecoder(res.Body).Decode(&out)
	return res.StatusCode, out
}

const inboundBody = `{"channel":"app","company":"a","conversation_id":12,"customer_id":95,"customer_code":"PGT-095","phone":"62812555000","name":"Ahmad","text":"internet mati","message_id":118}`

func TestInboundNeedsAPIKey(t *testing.T) {
	a := newAppTestServer(t)
	if code, _ := a.post(t, "/api/v1/inbound", "", inboundBody); code != http.StatusUnauthorized {
		t.Fatalf("tanpa key = %d, mau 401", code)
	}
	if code, _ := a.post(t, "/api/v1/inbound", "kunci-palsu", inboundBody); code != http.StatusUnauthorized {
		t.Fatalf("key palsu = %d, mau 401", code)
	}
	if code, _ := a.post(t, "/api/v1/inbound/mode", "", `{"channel":"app","company":"a","customer_id":95,"mode":"manual"}`); code != http.StatusUnauthorized {
		t.Fatalf("mode tanpa key = %d, mau 401", code)
	}
	select {
	case <-a.hooked:
		t.Fatal("pesan tanpa key sampai ke bot")
	default:
	}
}

func TestInboundAcceptsAndDispatches(t *testing.T) {
	a := newAppTestServer(t)
	code, out := a.post(t, "/api/v1/inbound", a.key, inboundBody)
	if code != http.StatusAccepted {
		t.Fatalf("status = %d (%v), mau 202", code, out)
	}
	if out["accepted"] != true {
		t.Fatalf("accepted = %v", out["accepted"])
	}
	chatID, ok := out["chat_id"].(float64)
	if !ok || chatID <= 0 {
		t.Fatalf("chat_id = %v", out["chat_id"])
	}
	select {
	case m := <-a.hooked:
		if m.Body != "internet mati" || m.DeviceID != store.AppDeviceID {
			t.Fatalf("pesan ke bot salah: %+v", m)
		}
	case <-time.After(3 * time.Second):
		t.Fatal("bot tidak dipanggil")
	}

	// A retry from billing is acknowledged but not answered twice.
	code, out = a.post(t, "/api/v1/inbound", a.key, inboundBody)
	if code != http.StatusAccepted || out["duplicate"] != true || out["chat_id"] != chatID {
		t.Fatalf("ulang = %d %v", code, out)
	}
	select {
	case <-a.hooked:
		t.Fatal("pesan ulang dijawab dua kali")
	case <-time.After(200 * time.Millisecond):
	}
}

func TestInboundValidation(t *testing.T) {
	a := newAppTestServer(t)
	bad := []string{
		`{"channel":"wa","company":"a","customer_id":95,"text":"x"}`,
		`{"channel":"app","company":"","customer_id":95,"text":"x"}`,
		`{"channel":"app","company":"a","customer_id":0,"text":"x"}`,
		`{"channel":"app","company":"a","customer_id":95,"text":"   "}`,
		`{"channel":"app","company":"a","customer_id":95,"text":"` + strings.Repeat("a", appchat.MaxTextRunes+1) + `"}`,
	}
	for _, body := range bad {
		code, out := a.post(t, "/api/v1/inbound", a.key, body)
		if code != http.StatusUnprocessableEntity {
			t.Errorf("status = %d (%v), mau 422 untuk %.60s", code, out, body)
		}
	}
	if code, _ := a.post(t, "/api/v1/inbound", a.key, `{bukan json`); code != http.StatusBadRequest {
		t.Errorf("JSON rusak = %d, mau 400", code)
	}

	// Switched off: 503, so billing falls back to its own answer.
	_ = a.db.SetSetting(context.Background(), appchat.SettingEnabled, "false")
	if code, _ := a.post(t, "/api/v1/inbound", a.key, inboundBody); code != http.StatusServiceUnavailable {
		t.Errorf("fitur mati = %d, mau 503", code)
	}
}

func TestInboundWithoutChannelIs503(t *testing.T) {
	srv, db := newTestServer(t)
	k := &store.APIKey{Name: "billing", Key: "kunci-gateway-uji", Enabled: true}
	if err := db.CreateAPIKey(context.Background(), k); err != nil {
		t.Fatalf("CreateAPIKey: %v", err)
	}
	ts := httptest.NewServer(srv.Handler())
	defer ts.Close()
	req, _ := http.NewRequest(http.MethodPost, ts.URL+"/api/v1/inbound", strings.NewReader(inboundBody))
	req.Header.Set("X-API-Key", k.Key)
	res, err := http.DefaultClient.Do(req)
	if err != nil {
		t.Fatalf("POST: %v", err)
	}
	defer res.Body.Close()
	if res.StatusCode != http.StatusServiceUnavailable {
		t.Fatalf("status = %d, mau 503", res.StatusCode)
	}
}

func TestInboundMode(t *testing.T) {
	a := newAppTestServer(t)
	_, out := a.post(t, "/api/v1/inbound", a.key, inboundBody)
	chatID := int64(out["chat_id"].(float64))
	<-a.hooked

	code, out := a.post(t, "/api/v1/inbound/mode", a.key, `{"channel":"app","company":"a","conversation_id":12,"customer_id":95,"mode":"manual"}`)
	if code != http.StatusOK || out["applied"] != true {
		t.Fatalf("manual = %d %v", code, out)
	}
	c, _ := a.db.ChatByID(context.Background(), chatID)
	if c.AIMode != store.AIModeManual {
		t.Fatalf("mode = %q, mau manual", c.AIMode)
	}

	code, _ = a.post(t, "/api/v1/inbound/mode", a.key, `{"channel":"app","company":"a","conversation_id":12,"customer_id":95,"mode":"auto"}`)
	if code != http.StatusOK {
		t.Fatalf("auto = %d", code)
	}
	c, _ = a.db.ChatByID(context.Background(), chatID)
	if c.AIMode != store.AIModeAuto {
		t.Fatalf("mode = %q, mau auto", c.AIMode)
	}

	// Best-effort: an unknown conversation is not an error.
	code, out = a.post(t, "/api/v1/inbound/mode", a.key, `{"channel":"app","company":"b","customer_id":7,"mode":"manual"}`)
	if code != http.StatusOK || out["applied"] != false {
		t.Fatalf("tak dikenal = %d %v", code, out)
	}
	if code, _ := a.post(t, "/api/v1/inbound/mode", a.key, `{"channel":"app","company":"a","customer_id":95,"mode":"lain"}`); code != http.StatusUnprocessableEntity {
		t.Fatalf("mode salah = %d, mau 422", code)
	}
}

func TestDashboardReplyToAppChatGoesToBilling(t *testing.T) {
	a := newAppTestServer(t)
	_, out := a.post(t, "/api/v1/inbound", a.key, inboundBody)
	chatID := int64(out["chat_id"].(float64))
	<-a.hooked

	sess, err := a.db.CreateSession(context.Background(), 1, time.Hour, "test", "127.0.0.1")
	if err != nil {
		t.Fatalf("CreateSession: %v", err)
	}
	cookie := &http.Cookie{Name: sessionCookie, Value: sess.ID}
	code, resp := apiCall(t, a.ts, cookie, http.MethodPost, "/api/chats/"+strconv.FormatInt(chatID, 10)+"/messages", `{"text":"Halo, saya bantu cek ya."}`)
	if code != http.StatusCreated {
		t.Fatalf("status = %d (%s), mau 201", code, resp)
	}
	a.mu.Lock()
	defer a.mu.Unlock()
	if len(a.replies) != 1 {
		t.Fatalf("callback billing = %d, mau 1", len(a.replies))
	}
	body, head := a.replies[0], a.heads[0]
	if head.Get("X-Company") != "a" || head.Get("X-Service-Key") != "kunci-layanan" {
		t.Fatalf("header salah: %v", head)
	}
	if body["text"] != "Halo, saya bantu cek ya." || body["source"] != "manual" ||
		body["sender_name"] != "Administrator" || body["conversation_id"] != float64(12) ||
		body["customer_id"] != float64(95) || body["handoff"] != false {
		t.Fatalf("isi callback salah: %#v", body)
	}

	// WhatsApp-only features answer a clear error instead of crashing.
	code, resp = apiCall(t, a.ts, cookie, http.MethodPost, "/api/chats/"+strconv.FormatInt(chatID, 10)+"/location", `{"lat":-6.2,"lon":106.8}`)
	if code < 400 || code >= 500 {
		t.Fatalf("lokasi ke chat aplikasi = %d (%s), mau 4xx", code, resp)
	}
}
