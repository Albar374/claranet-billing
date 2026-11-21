package bot

import (
	"context"
	"encoding/json"
	"net/http"
	"net/http/httptest"
	"sync"
	"testing"
	"time"

	"github.com/ragil/myasistant/internal/ai"
	"github.com/ragil/myasistant/internal/realtime"
	"github.com/ragil/myasistant/internal/store"
)

// fakeSender records what the pipeline tried to send instead of touching WhatsApp.
type fakeSender struct {
	mu   sync.Mutex
	sent []struct{ JID, Text, Source string }
}

func (f *fakeSender) SendText(_ context.Context, _, toJID, text, source string) (*store.Message, error) {
	f.mu.Lock()
	defer f.mu.Unlock()
	f.sent = append(f.sent, struct{ JID, Text, Source string }{toJID, text, source})
	return &store.Message{ChatJID: toJID, Body: text, Source: source, FromMe: true}, nil
}

func (f *fakeSender) SendTyping(context.Context, string, string, bool) error { return nil }

func (f *fakeSender) count() int {
	f.mu.Lock()
	defer f.mu.Unlock()
	return len(f.sent)
}

func (f *fakeSender) last() (string, string) {
	f.mu.Lock()
	defer f.mu.Unlock()
	if len(f.sent) == 0 {
		return "", ""
	}
	s := f.sent[len(f.sent)-1]
	return s.Text, s.Source
}

// mockAI serves an OpenAI-compatible reply so the pipeline can run offline.
func mockAI(t *testing.T) *ai.Client {
	t.Helper()
	srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		w.Header().Set("Content-Type", "application/json")
		_ = json.NewEncoder(w).Encode(map[string]any{
			"choices": []map[string]any{{"message": map[string]string{"role": "assistant", "content": "Halo, ada yang bisa dibantu?"}}},
			"usage":   map[string]int{"total_tokens": 20},
		})
	}))
	t.Cleanup(srv.Close)
	return ai.New(srv.URL, "kunci-uji", "model-uji", nil)
}

func pipelineFixture(t *testing.T) (*Engine, *store.DB, *fakeSender, *store.Device, *store.Chat) {
	t.Helper()
	db, err := store.Open("file:"+t.TempDir()+"/pipeline.db", time.UTC)
	if err != nil {
		t.Fatalf("open db: %v", err)
	}
	t.Cleanup(func() { _ = db.Close() })

	ctx := context.Background()
	dev := &store.Device{Name: "CS", Status: store.DeviceConnected, AutoReply: true, ReplyPrivate: true, ReplyGroups: true}
	if err := db.CreateDevice(ctx, dev); err != nil {
		t.Fatalf("device: %v", err)
	}
	agent := &store.Agent{Name: "Utama", Model: "model-uji", SystemPrompt: "Jawab ramah.",
		Temperature: 0.5, MaxTokens: 128, HistoryLimit: 6, ReplyDelayMS: 0, IsDefault: true, Enabled: true}
	if err := db.CreateAgent(ctx, agent); err != nil {
		t.Fatalf("agent: %v", err)
	}
	chat, err := db.EnsureChat(ctx, dev.ID, "628111@s.whatsapp.net", "Budi", false)
	if err != nil {
		t.Fatalf("chat: %v", err)
	}
	// Reply immediately in tests; the 5s debounce default would make every
	// HandleIncoming wait 5s before the sender sees anything.
	_ = db.SetSetting(ctx, "bot.debounce_ms", "0")
	sender := &fakeSender{}
	eng := New(db, mockAI(t), sender, realtime.NewHub(nil), nil)
	return eng, db, sender, dev, chat
}

func incoming(chat *store.Chat, dev *store.Device, id, body string) *store.Message {
	return &store.Message{
		DeviceID: dev.ID, ChatID: chat.ID, ChatJID: chat.JID, WAMessageID: id,
		SenderJID: chat.JID, SenderName: "Budi", Body: body,
		Source: store.SourceIncoming, Timestamp: time.Now(),
	}
}

func TestPipelineAnswersWithAI(t *testing.T) {
	eng, _, sender, dev, chat := pipelineFixture(t)
	eng.HandleIncoming(context.Background(), dev, chat, incoming(chat, dev, "M1", "halo kak"))

	if sender.count() != 1 {
		t.Fatalf("expected exactly one AI reply, got %d", sender.count())
	}
	text, source := sender.last()
	if source != store.SourceAI {
		t.Fatalf("reply was attributed to %q, not the AI", source)
	}
	if text == "" {
		t.Fatal("the AI reply was empty")
	}
}

func TestPipelineRulePreemptsAI(t *testing.T) {
	eng, db, sender, dev, chat := pipelineFixture(t)
	ctx := context.Background()
	if err := db.CreateRule(ctx, &store.Rule{
		Name: "Harga", MatchType: "contains", Pattern: "harga",
		Reply: "Halo {{name}}, daftar harga menyusul.", Scope: "all",
		Priority: 1, StopAI: true, Enabled: true,
	}); err != nil {
		t.Fatalf("rule: %v", err)
	}

	eng.HandleIncoming(ctx, dev, chat, incoming(chat, dev, "M2", "berapa HARGA paketnya?"))

	if sender.count() != 1 {
		t.Fatalf("a stopping rule must answer exactly once, got %d sends", sender.count())
	}
	text, source := sender.last()
	if source != store.SourceRule {
		t.Fatalf("expected the rule to answer, got source %q", source)
	}
	if text != "Halo Budi, daftar harga menyusul." {
		t.Fatalf("rule variables were not expanded: %q", text)
	}
}

func TestPipelineRespectsTakeoverAndDuplicates(t *testing.T) {
	eng, db, sender, dev, chat := pipelineFixture(t)
	ctx := context.Background()

	if err := eng.Takeover(ctx, chat, "operator"); err != nil {
		t.Fatalf("takeover: %v", err)
	}
	fresh, _ := db.ChatByID(ctx, chat.ID)
	eng.HandleIncoming(ctx, dev, fresh, incoming(chat, dev, "M3", "halo"))
	if sender.count() != 0 {
		t.Fatalf("the AI answered a chat a human had taken over (%d sends)", sender.count())
	}

	if err := eng.Release(ctx, fresh); err != nil {
		t.Fatalf("release: %v", err)
	}
	fresh, _ = db.ChatByID(ctx, chat.ID)
	if fresh.AIMode != store.AIModeAuto {
		t.Fatalf("release did not hand the chat back, mode is %q", fresh.AIMode)
	}

	msg := incoming(chat, dev, "M4", "halo lagi")
	eng.HandleIncoming(ctx, dev, fresh, msg)
	eng.HandleIncoming(ctx, dev, fresh, msg) // a retried event must not answer twice
	if sender.count() != 1 {
		t.Fatalf("a duplicate delivery produced %d replies", sender.count())
	}
}

func TestPipelineHonoursDeviceSwitches(t *testing.T) {
	eng, db, sender, dev, chat := pipelineFixture(t)
	ctx := context.Background()

	dev.AutoReply = false
	if err := db.UpdateDevice(ctx, dev); err != nil {
		t.Fatalf("update device: %v", err)
	}
	eng.HandleIncoming(ctx, dev, chat, incoming(chat, dev, "M5", "halo"))
	if sender.count() != 0 {
		t.Fatal("the bot replied although auto-reply is off for the device")
	}

	dev.AutoReply = true
	dev.ReplyPrivate = false
	eng.HandleIncoming(ctx, dev, chat, incoming(chat, dev, "M6", "halo"))
	if sender.count() != 0 {
		t.Fatal("the bot replied to a private chat although private replies are off")
	}
}

func TestPipelineGroupTriggerGate(t *testing.T) {
	eng, db, sender, dev, _ := pipelineFixture(t)
	ctx := context.Background()
	group, err := db.EnsureChat(ctx, dev.ID, "120363@g.us", "Tim Ops", true)
	if err != nil {
		t.Fatalf("group chat: %v", err)
	}
	if err := db.SetSetting(ctx, "bot.group_trigger", "@bot"); err != nil {
		t.Fatalf("setting: %v", err)
	}

	eng.HandleIncoming(ctx, dev, group, incoming(group, dev, "G1", "diskusi biasa"))
	if sender.count() != 0 {
		t.Fatal("the bot answered a group message that did not mention the trigger")
	}

	eng.HandleIncoming(ctx, dev, group, incoming(group, dev, "G2", "@bot tolong rangkum"))
	if sender.count() != 1 {
		t.Fatalf("the bot ignored a message containing the trigger (%d sends)", sender.count())
	}
}
