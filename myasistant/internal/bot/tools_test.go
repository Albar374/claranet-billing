package bot

import (
	"context"
	"encoding/json"
	"io"
	"net/http"
	"net/http/httptest"
	"strings"
	"sync"
	"testing"
	"time"

	"github.com/ragil/myasistant/internal/ai"
	"github.com/ragil/myasistant/internal/billing"
	"github.com/ragil/myasistant/internal/realtime"
	"github.com/ragil/myasistant/internal/store"
)

// stubModel is an offline OpenAI-compatible endpoint whose answer depends on
// the round, so a whole tool-calling conversation can be scripted.
type stubModel struct {
	mu     sync.Mutex
	bodies []map[string]any
	script func(round int, body map[string]any) string
	// status lets a test answer with an HTTP error for a given round, the way
	// a provider refuses a request it cannot serve. Nil means always 200.
	status func(round int, body map[string]any) int
}

func (s *stubModel) handler(t *testing.T) http.HandlerFunc {
	t.Helper()
	return func(w http.ResponseWriter, r *http.Request) {
		raw, _ := io.ReadAll(r.Body)
		var body map[string]any
		if err := json.Unmarshal(raw, &body); err != nil {
			t.Errorf("model request is not JSON: %v", err)
		}
		s.mu.Lock()
		s.bodies = append(s.bodies, body)
		round := len(s.bodies)
		s.mu.Unlock()
		w.Header().Set("Content-Type", "application/json")
		if s.status != nil {
			if code := s.status(round, body); code >= 400 {
				w.WriteHeader(code)
				_, _ = io.WriteString(w, s.script(round, body))
				return
			}
		}
		_, _ = io.WriteString(w, s.script(round, body))
	}
}

func (s *stubModel) rounds() int {
	s.mu.Lock()
	defer s.mu.Unlock()
	return len(s.bodies)
}

func (s *stubModel) body(i int) map[string]any {
	s.mu.Lock()
	defer s.mu.Unlock()
	if i < 0 || i >= len(s.bodies) {
		return nil
	}
	return s.bodies[i]
}

// toolCallReply is a model turn that asks for one tool.
func toolCallReply(id, name, args string) string {
	payload, _ := json.Marshal(map[string]any{
		"choices": []map[string]any{{
			"finish_reason": "tool_calls",
			"message": map[string]any{
				"role":    "assistant",
				"content": nil,
				"tool_calls": []map[string]any{{
					"id": id, "type": "function",
					"function": map[string]string{"name": name, "arguments": args},
				}},
			},
		}},
	})
	return string(payload)
}

// textReply is a model turn that simply answers.
func textReply(text string) string {
	payload, _ := json.Marshal(map[string]any{
		"choices": []map[string]any{{
			"finish_reason": "stop",
			"message":       map[string]string{"role": "assistant", "content": text},
		}},
	})
	return string(payload)
}

// billingStub is an offline MyPandawa gateway.
type billingStub struct {
	mu       sync.Mutex
	executed []string
	args     []string // the arguments each execution was called with
	roles    []string // the X-Peran header each execution carried
	lookups  int      // how many times a number was looked up
	customer string   // JSON body for pelanggan/cari, empty means 404
	result   string   // JSON body returned by tools/execute
	staff    string   // JSON body for petugas/cari, empty means "not staff"
	catalog  string   // JSON body for the customer catalogue; empty means the default one
}

func (b *billingStub) handler(t *testing.T) http.HandlerFunc {
	t.Helper()
	return func(w http.ResponseWriter, r *http.Request) {
		if r.Header.Get("X-Service-Key") == "" {
			t.Error("billing called without a service key")
		}
		w.Header().Set("Content-Type", "application/json")
		switch r.URL.Path {
		case "/api/integrasi/tools":
			// Gerbang sungguhan mengiklankan katalog per peran. Stub ini
			// menyajikan SATU katalog gabungan untuk setiap peran petugas,
			// lengkap dengan dua alat yang tidak boleh lolos
			// (search_customers, run_sql), supaya yang diuji adalah daftar
			// izin di sisi ini — bukan kemurahan hati stub.
			switch r.Header.Get("X-Peran") {
			case "teknisi", "helpdesk", "sales", "admin":
				_, _ = io.WriteString(w, `{"tools":[
				{"type":"function","function":{"name":"cek_pelanggan","description":"Data pelanggan","parameters":{"type":"object","properties":{"pelanggan":{"type":"string"}},"required":["pelanggan"]}}},
				{"type":"function","function":{"name":"status_koneksi_pelanggan","description":"Koneksi","parameters":{"type":"object","properties":{"pelanggan":{"type":"string"}},"required":["pelanggan"]}}},
				{"type":"function","function":{"name":"foto_pelanggan","description":"Foto","parameters":{"type":"object","properties":{"pelanggan":{"type":"string"}},"required":["pelanggan"]}}},
				{"type":"function","function":{"name":"lokasi_pelanggan","description":"Lokasi","parameters":{"type":"object","properties":{"pelanggan":{"type":"string"}},"required":["pelanggan"]}}},
				{"type":"function","function":{"name":"putus_sesi_pelanggan","description":"Putus sesi","parameters":{"type":"object","properties":{"pelanggan":{"type":"string"},"konfirmasi":{"type":"boolean"}},"required":["pelanggan"]}}},
				{"type":"function","function":{"name":"cek_coverage","description":"Jangkauan","parameters":{"type":"object","properties":{"lat":{"type":"number"},"lon":{"type":"number"}}}}},
				{"type":"function","function":{"name":"list_packages","description":"Paket","parameters":{"type":"object"}}},
				{"type":"function","function":{"name":"tiket_petugas","description":"Tiket milik pengirim","parameters":{"type":"object"}}},
				{"type":"function","function":{"name":"stats_tickets","description":"Rekap tiket","parameters":{"type":"object"}}},
				{"type":"function","function":{"name":"mikrotik_status","description":"MikroTik","parameters":{"type":"object"}}},
				{"type":"function","function":{"name":"list_olts","description":"OLT","parameters":{"type":"object"}}},
				{"type":"function","function":{"name":"search_customers","description":"Cari","parameters":{"type":"object"}}},
				{"type":"function","function":{"name":"run_sql","description":"SQL","parameters":{"type":"object"}}}
			]}`)
				return
			}
			if b.catalog != "" {
				_, _ = io.WriteString(w, b.catalog)
				return
			}
			_, _ = io.WriteString(w, `{"tools":[
				{"type":"function","function":{"name":"get_customer","description":"Detail pelanggan","parameters":{"type":"object","properties":{"customer_id":{"type":"string"}}}}},
				{"type":"function","function":{"name":"run_sql","description":"SQL","parameters":{"type":"object"}}}
			]}`)
		case "/api/integrasi/tools/execute":
			if r.Header.Get("X-Pengirim") == "" {
				t.Error("a tool was executed without naming the sender")
			}
			raw, _ := io.ReadAll(r.Body)
			var req struct {
				Name      string          `json:"name"`
				Arguments json.RawMessage `json:"arguments"`
			}
			_ = json.Unmarshal(raw, &req)
			b.mu.Lock()
			b.executed = append(b.executed, req.Name)
			b.args = append(b.args, string(req.Arguments))
			b.roles = append(b.roles, r.Header.Get("X-Peran"))
			b.mu.Unlock()
			res := b.result
			if res == "" {
				res = `{"customer_id":"PLG-007","outstanding":150000,"due_date":"2026-10-25"}`
			}
			_, _ = io.WriteString(w, res)
		case "/api/integrasi/pelanggan/cari":
			b.mu.Lock()
			b.lookups++
			b.mu.Unlock()
			if b.customer == "" {
				// What the real gateway answers for a number nobody owns: 200
				// with count 0, never a 404.
				_, _ = io.WriteString(w, `{"ok":true,"count":0,"terverifikasi":false,"pelanggan":[],"message":"Nomor tidak terdaftar."}`)
				return
			}
			_, _ = io.WriteString(w, b.customer)
		case "/api/integrasi/petugas/cari":
			// Who is staff, and which role. Empty means the number is not a
			// petugas, which is the ordinary case for a customer test.
			if b.staff == "" {
				_, _ = io.WriteString(w, `{"ditemukan":false}`)
				return
			}
			_, _ = io.WriteString(w, b.staff)
		default:
			t.Errorf("unexpected billing path %q", r.URL.Path)
			w.WriteHeader(http.StatusNotFound)
		}
	}
}

func (b *billingStub) calls() []string {
	b.mu.Lock()
	defer b.mu.Unlock()
	return append([]string(nil), b.executed...)
}

func (b *billingStub) lastRole() string {
	b.mu.Lock()
	defer b.mu.Unlock()
	if len(b.roles) == 0 {
		return ""
	}
	return b.roles[len(b.roles)-1]
}

func (b *billingStub) lastArgs() string {
	b.mu.Lock()
	defer b.mu.Unlock()
	if len(b.args) == 0 {
		return ""
	}
	return b.args[len(b.args)-1]
}

func (b *billingStub) lookupCount() int {
	b.mu.Lock()
	defer b.mu.Unlock()
	return b.lookups
}

// toolFixture builds a pipeline wired to a scripted model and, optionally, to a
// billing stub.
func toolFixture(t *testing.T, model *stubModel, bill *billingStub) (*Engine, *fakeSender, *store.Device, *store.Chat) {
	t.Helper()
	db, err := store.Open("file:"+t.TempDir()+"/tools.db", time.UTC)
	if err != nil {
		t.Fatalf("open db: %v", err)
	}
	t.Cleanup(func() { _ = db.Close() })

	ctx := context.Background()
	dev := &store.Device{Name: "CS", Status: store.DeviceConnected, AutoReply: true, ReplyPrivate: true, ReplyGroups: true}
	if err := db.CreateDevice(ctx, dev); err != nil {
		t.Fatalf("device: %v", err)
	}
	if err := db.CreateAgent(ctx, &store.Agent{Name: "Utama", Model: "model-uji", SystemPrompt: "Jawab ramah.",
		MaxTokens: 128, HistoryLimit: 6, IsDefault: true, Enabled: true}); err != nil {
		t.Fatalf("agent: %v", err)
	}
	chat, err := db.EnsureChat(ctx, dev.ID, "628111222@s.whatsapp.net", "Budi", false)
	if err != nil {
		t.Fatalf("chat: %v", err)
	}

	aiSrv := httptest.NewServer(model.handler(t))
	t.Cleanup(aiSrv.Close)

	// Reply immediately in tests; the 5s debounce default would stall every turn.
	_ = db.SetSetting(ctx, "bot.debounce_ms", "0")
	sender := &fakeSender{}
	eng := New(db, ai.New(aiSrv.URL, "kunci-uji", "model-uji", nil), sender, realtime.NewHub(nil), nil)
	// Memory is rewritten in a goroutine after the reply goes out. Cleanups
	// run last-registered-first, so this one waits for those goroutines before
	// the database above is closed under them.
	t.Cleanup(eng.WaitBackground)

	if bill != nil {
		billSrv := httptest.NewServer(bill.handler(t))
		t.Cleanup(billSrv.Close)
		eng.SetBilling(billing.New(billSrv.URL, "kunci-billing", nil))
	}
	return eng, sender, dev, chat
}

func TestToolLoopAnswersWithLiveData(t *testing.T) {
	model := &stubModel{}
	model.script = func(round int, body map[string]any) string {
		if round == 1 {
			return toolCallReply("call_1", "get_customer", `{"customer_id":"PLG-007"}`)
		}
		return textReply("Halo Budi, tagihan Anda Rp150.000 dan jatuh tempo 25 Oktober 2026.")
	}
	bill := &billingStub{customer: `{"ok":true,"count":1,"terverifikasi":true,"pelanggan":[
		{"company":"a","id":7,"customer_id":"PLG-007","name":"Budi","whatsapp":"628111222",
		 "status":"active","service_status":"aktif","package":"Home 20Mbps","verifikasi":"nomor_terdaftar"}]}`}

	eng, sender, dev, chat := toolFixture(t, model, bill)
	eng.HandleIncoming(context.Background(), dev, chat, incoming(chat, dev, "T1", "tagihan saya berapa?"))

	if sender.count() != 1 {
		t.Fatalf("expected one reply, got %d", sender.count())
	}
	text, source := sender.last()
	if source != store.SourceAI {
		t.Fatalf("source = %q", source)
	}
	if !strings.Contains(text, "150.000") {
		t.Errorf("the live figure never reached the customer: %q", text)
	}
	// What the customer sees must be prose only.
	for _, leak := range []string{"get_customer", "run_sql", "tool_call", "{", "}", "customer_id", "PLG-007"} {
		if strings.Contains(text, leak) {
			t.Errorf("reply leaked %q to the customer: %q", leak, text)
		}
	}

	if got := bill.calls(); len(got) != 1 || got[0] != "get_customer" {
		t.Fatalf("billing executions = %v", got)
	}
	if model.rounds() != 2 {
		t.Fatalf("model rounds = %d, want 2", model.rounds())
	}

	// Round 1 must carry the one allowed billing tool, the identity tool — a
	// known customer may still have a second subscription to prove — and the
	// history tool that reads this chat's own past, and nothing else, plus the
	// guard and the customer context in the prompt.
	first := model.body(0)
	tools, _ := first["tools"].([]any)
	offered := map[string]bool{}
	for _, raw := range tools {
		offered[raw.(map[string]any)["function"].(map[string]any)["name"].(string)] = true
	}
	want := map[string]bool{"get_customer": true, verifyToolName: true, historyToolName: true}
	for name := range want {
		if !offered[name] {
			t.Errorf("tool %q was not offered: %v", name, offered)
		}
	}
	for name := range offered {
		if !want[name] {
			t.Errorf("tool %q was offered and should not have been: %v", name, offered)
		}
	}
	system := first["messages"].([]any)[0].(map[string]any)["content"].(string)
	if !strings.Contains(system, "Home 20Mbps") {
		t.Errorf("customer context missing from the system prompt:\n%s", system)
	}
	if !strings.Contains(system, "JANGAN") {
		t.Errorf("tool guard missing from the system prompt:\n%s", system)
	}

	// Round 2 must replay the assistant turn and the tool result.
	msgs := model.body(1)["messages"].([]any)
	last := msgs[len(msgs)-1].(map[string]any)
	if last["role"] != "tool" || last["tool_call_id"] != "call_1" || last["name"] != "get_customer" {
		t.Fatalf("tool result turn = %#v", last)
	}
	if !strings.Contains(last["content"].(string), "150000") {
		t.Errorf("tool result content = %v", last["content"])
	}
	assistant := msgs[len(msgs)-2].(map[string]any)
	if assistant["role"] != "assistant" {
		t.Fatalf("assistant echo missing: %#v", assistant)
	}
	if _, ok := assistant["tool_calls"]; !ok {
		t.Error("assistant echo lost its tool_calls")
	}
}

func TestToolLoopStopsAfterFourRounds(t *testing.T) {
	model := &stubModel{}
	model.script = func(round int, body map[string]any) string {
		// A model stuck in a loop: it asks for the same tool forever, unless
		// the request arrives without any tools at all.
		if _, ok := body["tools"]; ok {
			return toolCallReply("call_x", "get_customer", `{"customer_id":"PLG-007"}`)
		}
		return textReply("Maaf menunggu, status layanan Anda aktif dan tidak ada tunggakan.")
	}
	bill := &billingStub{}

	eng, sender, dev, chat := toolFixture(t, model, bill)
	eng.HandleIncoming(context.Background(), dev, chat, incoming(chat, dev, "T2", "cek status saya dong"))

	if sender.count() != 1 {
		t.Fatalf("a looping model must still produce exactly one reply, got %d", sender.count())
	}
	text, _ := sender.last()
	if !strings.Contains(text, "status layanan Anda aktif") {
		t.Errorf("final reply = %q", text)
	}
	if n := model.rounds(); n != maxToolRounds+1 {
		t.Fatalf("model was called %d times, want %d tool rounds plus one final call", n, maxToolRounds)
	}
	if n := len(bill.calls()); n != maxToolRounds {
		t.Errorf("billing executed %d times, want %d", n, maxToolRounds)
	}
	if _, ok := model.body(maxToolRounds)["tools"]; ok {
		t.Error("the final call must carry no tools, so the model has to answer in words")
	}
}

func TestToolLoopRefusesDeniedToolAndStillAnswers(t *testing.T) {
	model := &stubModel{}
	model.script = func(round int, body map[string]any) string {
		if round == 1 {
			// The model invents a tool it was never offered.
			return toolCallReply("call_bad", "run_sql", `{"sql":"select * from users"}`)
		}
		return textReply("Maaf, informasi itu tidak bisa saya akses. Tim kami akan membantu ya.")
	}
	bill := &billingStub{}

	eng, sender, dev, chat := toolFixture(t, model, bill)
	eng.HandleIncoming(context.Background(), dev, chat, incoming(chat, dev, "T3", "tolong jalankan query"))

	if sender.count() != 1 {
		t.Fatalf("expected one reply, got %d", sender.count())
	}
	if got := bill.calls(); len(got) != 0 {
		t.Fatalf("a denied tool reached billing: %v", got)
	}
	msgs := model.body(1)["messages"].([]any)
	last := msgs[len(msgs)-1].(map[string]any)
	if !strings.Contains(last["content"].(string), "error") {
		t.Errorf("the model was not told the call failed: %v", last["content"])
	}
	text, _ := sender.last()
	if strings.Contains(text, "run_sql") || strings.Contains(text, "{") {
		t.Errorf("refusal leaked to the customer: %q", text)
	}
}

func TestToolLoopSurvivesBillingOutage(t *testing.T) {
	model := &stubModel{}
	model.script = func(round int, body map[string]any) string {
		return textReply("Halo, ada yang bisa dibantu?")
	}
	// A billing server that is up for the catalogue but dead for everything
	// else would be the kind case; here it is dead outright.
	dead := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		w.WriteHeader(http.StatusInternalServerError)
	}))
	dead.Close()

	eng, sender, dev, chat := toolFixture(t, model, nil)
	eng.SetBilling(billing.New(dead.URL, "kunci-billing", nil))

	eng.HandleIncoming(context.Background(), dev, chat, incoming(chat, dev, "T4", "halo"))

	if sender.count() != 1 {
		t.Fatalf("an unreachable billing must not cost the customer a reply, got %d sends", sender.count())
	}
	text, source := sender.last()
	if source != store.SourceAI || text != "Halo, ada yang bisa dibantu?" {
		t.Fatalf("reply = %q (%s)", text, source)
	}
	if _, ok := model.body(0)["tools"]; ok {
		t.Error("tools were offered although billing is unreachable")
	}
}

func TestPlainPathUnchangedWithoutBilling(t *testing.T) {
	model := &stubModel{}
	model.script = func(round int, body map[string]any) string {
		return textReply("Halo, ada yang bisa dibantu?")
	}
	eng, sender, dev, chat := toolFixture(t, model, nil)

	eng.HandleIncoming(context.Background(), dev, chat, incoming(chat, dev, "T5", "halo"))

	if sender.count() != 1 {
		t.Fatalf("expected one plain reply, got %d", sender.count())
	}
	text, source := sender.last()
	if text != "Halo, ada yang bisa dibantu?" || source != store.SourceAI {
		t.Fatalf("reply = %q (%s)", text, source)
	}
	if model.rounds() != 1 {
		t.Fatalf("the plain path must make exactly one model call, got %d", model.rounds())
	}
	body := model.body(0)
	if _, ok := body["tools"]; ok {
		t.Error("tools must not be sent when billing is unconfigured")
	}
	system := body["messages"].([]any)[0].(map[string]any)["content"].(string)
	if strings.Contains(system, "alat internal") {
		t.Errorf("the tool guard leaked into the tool-free prompt:\n%s", system)
	}
}

func TestBillingDisabledBySetting(t *testing.T) {
	model := &stubModel{}
	model.script = func(round int, body map[string]any) string { return textReply("Halo.") }
	bill := &billingStub{}
	eng, sender, dev, chat := toolFixture(t, model, bill)

	if err := eng.db.SetSetting(context.Background(), "billing.enabled", "false"); err != nil {
		t.Fatal(err)
	}
	eng.HandleIncoming(context.Background(), dev, chat, incoming(chat, dev, "T6", "halo"))

	if sender.count() != 1 {
		t.Fatalf("expected one reply, got %d", sender.count())
	}
	if _, ok := model.body(0)["tools"]; ok {
		t.Error("the integration is switched off, tools must not be offered")
	}
	if got := bill.calls(); len(got) != 0 {
		t.Errorf("billing was touched while disabled: %v", got)
	}
}

func TestToolCatalogueCachedAndInvalidatedByURL(t *testing.T) {
	var fetches int
	var mu sync.Mutex
	srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		mu.Lock()
		fetches++
		mu.Unlock()
		_, _ = io.WriteString(w, `{"tools":[{"type":"function","function":{"name":"list_packages","description":"Paket"}}]}`)
	}))
	defer srv.Close()

	eng := New(nil, nil, nil, nil, nil)
	bc := billing.New(srv.URL, "k", nil)
	eng.SetBilling(bc)

	ctx := context.Background()
	for i := 0; i < 3; i++ {
		if defs := eng.toolDefs(ctx, bc); len(defs) != 1 {
			t.Fatalf("defs = %#v", defs)
		}
	}
	mu.Lock()
	if fetches != 1 {
		t.Errorf("catalogue fetched %d times, want 1 within the TTL", fetches)
	}
	mu.Unlock()

	// Changing the base URL must invalidate the cache even inside the TTL.
	other := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		_, _ = io.WriteString(w, `{"tools":[{"type":"function","function":{"name":"tagihan_saya","description":"Tunggakan"}}]}`)
	}))
	defer other.Close()
	bc.Configure(other.URL, "k")
	defs := eng.toolDefs(ctx, bc)
	if len(defs) != 1 || defs[0].Function.Name != "tagihan_saya" {
		t.Fatalf("stale catalogue served after the URL changed: %#v", defs)
	}
}

func TestCleanReply(t *testing.T) {
	cases := []struct {
		name, in, want string
	}{
		{"plain", "Tagihan Anda Rp150.000.", "Tagihan Anda Rp150.000."},
		{"inline json", `Ini datanya {"total":150000} ya.`, "Ini datanya ya."},
		{"fenced block", "Hasilnya:\n```json\n{\"a\":1}\n```", "Hasilnya:"},
		{"tool name", "Saya panggil get_customer dulu.", fallbackReply},
		{"only json", `{"total":150000}`, fallbackReply},
		{"empty", "   ", ""},
	}
	for _, tc := range cases {
		t.Run(tc.name, func(t *testing.T) {
			if got := cleanReply(tc.in); got != tc.want {
				t.Errorf("cleanReply(%q) = %q, want %q", tc.in, got, tc.want)
			}
		})
	}
}
