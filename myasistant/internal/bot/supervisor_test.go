package bot

import (
	"context"
	"errors"
	"strings"
	"testing"
	"time"

	"github.com/ragil/myasistant/internal/billing"
	"github.com/ragil/myasistant/internal/store"
)

// supervisorNumber is the only number the fixture tells the bot about, so any
// send addressed to it is an escalation and anything else is a customer reply.
const supervisorNumber = "628999000"

// supervisorFixture is toolFixture with the feature switched on. Pass a nil
// billingStub for the plain reply path.
func supervisorFixture(t *testing.T, model *stubModel, bill *billingStub) (*Engine, *fakeSender, *store.Device, *store.Chat) {
	t.Helper()
	eng, sender, dev, chat := toolFixture(t, model, bill)
	set(t, eng, "supervisor.enabled", "true")
	set(t, eng, "supervisor.numbers", supervisorNumber)
	set(t, eng, "app.base_url", "https://asisten.example.id")
	return eng, sender, dev, chat
}

func set(t *testing.T, eng *Engine, key, value string) {
	t.Helper()
	if err := eng.db.SetSetting(context.Background(), key, value); err != nil {
		t.Fatalf("setting %s: %v", key, err)
	}
}

// toSupervisor returns every message addressed to the supervisor's number.
func toSupervisor(f *fakeSender) []string {
	f.mu.Lock()
	defer f.mu.Unlock()
	var out []string
	for _, s := range f.sent {
		if s.JID == supervisorNumber {
			out = append(out, s.Text)
		}
	}
	return out
}

// toCustomer returns every message addressed to the chat itself.
func toCustomer(f *fakeSender, chat *store.Chat) []string {
	f.mu.Lock()
	defer f.mu.Unlock()
	var out []string
	for _, s := range f.sent {
		if s.JID == chat.JID {
			out = append(out, s.Text)
		}
	}
	return out
}

// hookSender wraps the shared double so a test can watch, or break, one send.
type hookSender struct {
	*fakeSender
	hook func(toJID string) error
}

func (h *hookSender) SendText(ctx context.Context, deviceID, toJID, text, source string) (*store.Message, error) {
	if h.hook != nil {
		if err := h.hook(toJID); err != nil {
			return nil, err
		}
	}
	return h.fakeSender.SendText(ctx, deviceID, toJID, text, source)
}

func rows(t *testing.T, eng *Engine) []*store.Escalation {
	t.Helper()
	got, err := eng.db.ListEscalations(context.Background(), 50)
	if err != nil {
		t.Fatalf("list escalations: %v", err)
	}
	return got
}

func reload(t *testing.T, eng *Engine, chat *store.Chat) *store.Chat {
	t.Helper()
	fresh, err := eng.db.ChatByID(context.Background(), chat.ID)
	if err != nil {
		t.Fatalf("reload chat: %v", err)
	}
	return fresh
}

// answers is a model that always replies in prose, for both the customer turn
// and the supervisor summary.
func answers(texts ...string) *stubModel {
	return &stubModel{script: func(round int, _ map[string]any) string {
		if round <= len(texts) {
			return textReply(texts[round-1])
		}
		return textReply(texts[len(texts)-1])
	}}
}

// ---------------------------------------------------------------------------
// The five triggers
// ---------------------------------------------------------------------------

func TestSupervisorTriggerCustomerAsksForAHuman(t *testing.T) {
	model := answers("Baik kak, saya bantu dulu ya.", "Pelanggan minta ditangani orang. Asisten sudah menawarkan bantuan. Belum ada solusi.")
	eng, sender, dev, chat := supervisorFixture(t, model, nil)

	eng.HandleIncoming(context.Background(), dev, chat, incoming(chat, dev, "S1", "tolong sambungkan saya ke cs manusia"))

	if got := toCustomer(sender, chat); len(got) != 1 {
		t.Fatalf("the customer must get exactly one reply, got %d", len(got))
	}
	msgs := toSupervisor(sender)
	if len(msgs) != 1 {
		t.Fatalf("expected one supervisor message, got %d", len(msgs))
	}
	got := rows(t, eng)
	if len(got) != 1 || got[0].Reason != reasonAskHuman {
		t.Fatalf("escalation rows = %+v", got)
	}
	if !got[0].Delivered {
		t.Errorf("a successful send was not recorded as delivered")
	}

	// The customer is told, in the model's own words, inside the answer they
	// were already waiting for.
	if !strings.Contains(systemOf(t, model, 0), handoverPrompt) {
		t.Error("the hand-over instruction was not added to the system prompt")
	}

	fresh := reload(t, eng, chat)
	if fresh.AIMode != store.AIModeManual || fresh.TakeoverBy != "supervisor" {
		t.Fatalf("chat was not taken over: mode=%q by=%q", fresh.AIMode, fresh.TakeoverBy)
	}
	if fresh.TakeoverUntil == nil {
		t.Fatal("an escalated chat was muted with no expiry; nobody would ever release it")
	}
}

func TestSupervisorTriggerCleanedReplyWasThrownAway(t *testing.T) {
	// The model leaks a tool name, so cleanReply replaces the whole answer.
	model := &stubModel{script: func(round int, _ map[string]any) string {
		if round == 1 {
			return textReply("Hasil get_customer: status aktif, tagihan 150000.")
		}
		return textReply("Pelanggan menanyakan tagihan. Asisten gagal menyusun jawaban yang layak. Belum terjawab.")
	}}
	eng, sender, dev, chat := supervisorFixture(t, model, &billingStub{customer: knownCustomer})

	eng.HandleIncoming(context.Background(), dev, chat, incoming(chat, dev, "S2", "tagihan saya berapa ya bulan ini"))

	cust := toCustomer(sender, chat)
	if len(cust) != 1 || cust[0] != fallbackReply {
		t.Fatalf("customer reply = %q", cust)
	}
	if len(toSupervisor(sender)) != 1 {
		t.Fatalf("a discarded answer must reach a supervisor, got %d", len(toSupervisor(sender)))
	}
	if got := rows(t, eng); len(got) != 1 || got[0].Reason != reasonDropped {
		t.Fatalf("escalation rows = %+v", got)
	}
	// Nothing was detected on the incoming message, so no extra instruction
	// was added: the customer already received fallbackReply, which says the
	// team will help.
	if strings.Contains(systemOf(t, model, 0), handoverPrompt) {
		t.Error("a post-reply signal must not add the hand-over instruction")
	}
}

func TestSupervisorTriggerToolRoundBudgetExhausted(t *testing.T) {
	model := &stubModel{script: func(round int, _ map[string]any) string {
		if round <= maxToolRounds {
			return toolCallReply("call_x", "get_customer", `{"customer_id":"PLG-007"}`)
		}
		if round == maxToolRounds+1 {
			return textReply("Maaf kak, saya cek dulu ya.")
		}
		return textReply("Pelanggan menanyakan status layanan. Asisten berputar mencari data. Belum ada jawaban pasti.")
	}}
	eng, sender, dev, chat := supervisorFixture(t, model, &billingStub{customer: knownCustomer})

	eng.HandleIncoming(context.Background(), dev, chat, incoming(chat, dev, "S3", "kenapa internet saya mati terus"))

	if len(toCustomer(sender, chat)) != 1 {
		t.Fatalf("the customer lost their answer: %v", toCustomer(sender, chat))
	}
	if got := rows(t, eng); len(got) != 1 || got[0].Reason != reasonToolLimit {
		t.Fatalf("escalation rows = %+v", got)
	}
}

func TestSupervisorTriggerSameQuestionThreeTimes(t *testing.T) {
	model := answers("Saya cek dulu ya kak.", "Pelanggan mengulang pertanyaan yang sama. Asisten belum memberi jawaban yang memuaskan.")
	eng, sender, dev, chat := supervisorFixture(t, model, nil)
	ctx := context.Background()

	const question = "kapan internet saya diperbaiki ya pak"
	for i, id := range []string{"R1", "R2"} {
		m := incoming(chat, dev, id, question)
		m.Timestamp = time.Now().Add(time.Duration(i-5) * time.Minute)
		if err := eng.db.SaveMessage(ctx, m); err != nil {
			t.Fatalf("save: %v", err)
		}
	}

	eng.HandleIncoming(ctx, dev, chat, incoming(chat, dev, "R3", question+"?"))

	if len(toSupervisor(sender)) != 1 {
		t.Fatalf("the third identical question did not escalate (%d supervisor messages)", len(toSupervisor(sender)))
	}
	if got := rows(t, eng); len(got) != 1 || got[0].Reason != reasonRepeat {
		t.Fatalf("escalation rows = %+v", got)
	}
}

func TestSupervisorTriggerModelCallsTheTool(t *testing.T) {
	model := &stubModel{script: func(round int, _ map[string]any) string {
		if round == 1 {
			return toolCallReply("call_e", escalateToolName, `{"alasan":"pelanggan marah dan minta kompensasi"}`)
		}
		if round == 2 {
			return textReply("Mohon maaf atas ketidaknyamanannya kak, saya catat keluhannya.")
		}
		return textReply("Pelanggan komplain berat. Asisten minta bantuan orang. Belum ada keputusan kompensasi.")
	}}
	eng, sender, dev, chat := supervisorFixture(t, model, &billingStub{customer: knownCustomer})

	eng.HandleIncoming(context.Background(), dev, chat, incoming(chat, dev, "S5", "saya kecewa sekali dengan layanan ini"))

	// Calling the tool does not excuse the model from answering.
	cust := toCustomer(sender, chat)
	if len(cust) != 1 || cust[0] == "" {
		t.Fatalf("the customer must still get an answer, got %v", cust)
	}
	if len(toSupervisor(sender)) != 1 {
		t.Fatalf("the model's request did not reach a supervisor")
	}
	got := rows(t, eng)
	if len(got) != 1 || got[0].Reason != reasonAIAsked {
		t.Fatalf("escalation rows = %+v", got)
	}
	if !strings.Contains(got[0].Detail, "kompensasi") {
		t.Errorf("the model's reason was not stored: %q", got[0].Detail)
	}
	// The tool must be offered on the tool path, and its result must insist on
	// an answer rather than ending the turn.
	body := model.body(0)
	if !strings.Contains(flatten(body["tools"]), escalateToolName) {
		t.Error("the escalation tool was not offered on the tool path")
	}
	if !strings.Contains(flatten(model.body(1)["messages"]), "tetap harus menjawab pelanggan") {
		t.Error("the tool result did not order the model to answer anyway")
	}
}

// flatten renders any decoded JSON value as a searchable string.
func flatten(v any) string { return strings.ToLower(strings.Join(strings.Fields(sprint(v)), " ")) }

func sprint(v any) string {
	switch t := v.(type) {
	case string:
		return t
	case []any:
		parts := make([]string, 0, len(t))
		for _, e := range t {
			parts = append(parts, sprint(e))
		}
		return strings.Join(parts, " ")
	case map[string]any:
		parts := make([]string, 0, len(t))
		for k, e := range t {
			parts = append(parts, k+" "+sprint(e))
		}
		return strings.Join(parts, " ")
	default:
		return ""
	}
}

// ---------------------------------------------------------------------------
// False positives — the half of the feature that decides whether it is usable
// ---------------------------------------------------------------------------

func TestSupervisorIgnoresAnOrdinaryConversation(t *testing.T) {
	model := answers("Halo kak, ada yang bisa dibantu?")
	eng, sender, dev, chat := supervisorFixture(t, model, nil)

	eng.HandleIncoming(context.Background(), dev, chat, incoming(chat, dev, "N1", "halo kak, selamat pagi"))

	if n := len(toSupervisor(sender)); n != 0 {
		t.Fatalf("an ordinary greeting escalated (%d supervisor messages)", n)
	}
	if len(rows(t, eng)) != 0 {
		t.Fatal("an ordinary greeting wrote an escalation row")
	}
	if reload(t, eng, chat).AIMode != store.AIModeAuto {
		t.Fatal("an ordinary greeting took the chat away from the AI")
	}
}

// TestSupervisorIgnoresTheBotsOwnPromise is the regression test for the worst
// possible version of this feature. Three separate prompts order the bot to
// offer "akan saya teruskan ke tim kami"; matching that on a reply would
// escalate nearly every correctly-behaved answer in the system.
func TestSupervisorIgnoresTheBotsOwnPromise(t *testing.T) {
	ownWords := []string{
		"Baik kak, akan saya teruskan ke tim kami ya.",
		"Maaf, datanya belum bisa saya buka. Tim kami akan membantu Anda.",
		defaultSystemPrompt,
		toolGuardPrompt,
		undeterminedCustomerPrompt,
		unknownCustomerPrompt,
		verifiedCustomerPrompt,
		fallbackReply,
		sessionClosedMessage,
		handoverPrompt,
	}
	for _, s := range ownWords {
		if askedForHuman(s) {
			t.Errorf("the bot's own wording was read as a request for a human:\n%s", s)
		}
	}

	// And end to end: the model follows its instructions, the customer asked
	// nothing unusual, nobody is woken up.
	model := answers("Maaf kak, datanya belum bisa saya buka. Tim kami akan membantu Anda.")
	eng, sender, dev, chat := supervisorFixture(t, model, nil)
	eng.HandleIncoming(context.Background(), dev, chat, incoming(chat, dev, "N2", "boleh minta info paket internetnya?"))
	if n := len(toSupervisor(sender)); n != 0 {
		t.Fatalf("the bot's own promise escalated the chat (%d supervisor messages)", n)
	}
}

func TestAskedForHumanMatchesOnlyRealRequests(t *testing.T) {
	yes := []string{
		"tolong sambungkan saya ke cs manusia",
		"saya mau bicara dengan manusia",
		"bisa chat sama admin?",
		"adminnya mana sih",
		"ini bukan bot kan?",
		"saya capek sama bot ini",
		"ada petugasnya?",
		"I want to speak to a human",
		"please connect me to a real person",
	}
	for _, s := range yes {
		if !askedForHuman(s) {
			t.Errorf("missed a request for a human: %q", s)
		}
	}
	no := []string{
		"halo kak", "ok", "siap pak", "berapa tagihan saya bulan ini?",
		"terima kasih infonya", "saya sudah chat admin kemarin",
		"botnya pintar juga ya", "paket 20mbps harganya berapa",
		"kemarin teknisi sudah datang ke rumah",
	}
	for _, s := range no {
		if askedForHuman(s) {
			t.Errorf("escalated an ordinary message: %q", s)
		}
	}
}

func TestSupervisorIgnoresShortRepeats(t *testing.T) {
	model := answers("Sama-sama kak.")
	eng, sender, dev, chat := supervisorFixture(t, model, nil)
	ctx := context.Background()

	for i, id := range []string{"K1", "K2"} {
		m := incoming(chat, dev, id, "ok")
		m.Timestamp = time.Now().Add(time.Duration(i-5) * time.Minute)
		if err := eng.db.SaveMessage(ctx, m); err != nil {
			t.Fatalf("save: %v", err)
		}
	}
	eng.HandleIncoming(ctx, dev, chat, incoming(chat, dev, "K3", "ok"))

	if n := len(toSupervisor(sender)); n != 0 {
		t.Fatalf("three \"ok\" in a row escalated (%d supervisor messages)", n)
	}
	// The same guard, without the database: too short to be a question.
	if normalizeQuestion("pak?") != "pak" {
		t.Errorf("normalizeQuestion = %q", normalizeQuestion("pak?"))
	}
	for _, s := range []string{"ok", "ya", "pak?", "halo", "siap"} {
		if len([]rune(normalizeQuestion(s))) >= repeatMinRunes {
			t.Errorf("%q is long enough to trigger a repeat; the floor is too low", s)
		}
	}
}

func TestSupervisorIgnoresABillingOutage(t *testing.T) {
	model := answers("Maaf kak, data tagihan belum bisa saya buka sekarang. Tim kami akan membantu.")
	eng, sender, dev, chat := supervisorFixture(t, model, nil)
	// A gateway that is configured but answers nothing at all.
	eng.SetBilling(billing.New("http://127.0.0.1:1", "kunci", nil))

	eng.HandleIncoming(context.Background(), dev, chat, incoming(chat, dev, "B1", "tagihan saya berapa bulan ini"))

	if len(toCustomer(sender, chat)) != 1 {
		t.Fatalf("the customer got no reply during a billing outage")
	}
	if n := len(toSupervisor(sender)); n != 0 {
		t.Fatalf("a billing outage escalated (%d supervisor messages) — forty customers would mean forty of these", n)
	}
	if len(rows(t, eng)) != 0 {
		t.Fatal("a billing outage wrote an escalation row")
	}
}

func TestSupervisorIgnoresAnAIError(t *testing.T) {
	model := &stubModel{
		script: func(int, map[string]any) string { return `{"error":{"message":"upstream kaput"}}` },
		status: func(int, map[string]any) int { return 502 },
	}
	eng, sender, dev, chat := supervisorFixture(t, model, nil)

	eng.HandleIncoming(context.Background(), dev, chat, incoming(chat, dev, "A1", "halo kak"))

	if sender.count() != 0 {
		t.Fatalf("a failing model still produced %d sends", sender.count())
	}
	if len(rows(t, eng)) != 0 {
		t.Fatal("an AI error escalated; it is a fleet-wide condition, not a stuck conversation")
	}
}

func TestSupervisorNeverEscalatesAGroupChat(t *testing.T) {
	model := answers("Baik, saya bantu.")
	eng, sender, dev, _ := supervisorFixture(t, model, nil)
	ctx := context.Background()
	group, err := eng.db.EnsureChat(ctx, dev.ID, "120363777@g.us", "Tim Ops", true)
	if err != nil {
		t.Fatalf("group: %v", err)
	}

	eng.HandleIncoming(ctx, dev, group, incoming(group, dev, "G9", "tolong sambungkan saya ke cs manusia"))

	if n := len(toSupervisor(sender)); n != 0 {
		t.Fatalf("a group chat escalated (%d supervisor messages)", n)
	}
	if len(rows(t, eng)) != 0 {
		t.Fatal("a group chat wrote an escalation row")
	}
	if reload(t, eng, group).AIMode != store.AIModeAuto {
		t.Fatal("a group chat was taken over")
	}
}

func TestSupervisorAbandonsWhenTheOnlyNumberIsTheCustomer(t *testing.T) {
	model := answers("Baik kak.")
	eng, sender, dev, chat := supervisorFixture(t, model, nil)
	// The chat is 628111222@s.whatsapp.net.
	set(t, eng, "supervisor.numbers", "628111222")

	eng.HandleIncoming(context.Background(), dev, chat, incoming(chat, dev, "C9", "tolong sambungkan saya ke cs manusia"))

	if sender.count() != 1 {
		t.Fatalf("the customer must not be sent their own escalation (%d sends)", sender.count())
	}
	if len(rows(t, eng)) != 0 {
		t.Fatal("a row was written although nobody could be told")
	}
	if reload(t, eng, chat).AIMode != store.AIModeAuto {
		t.Fatal("the chat was muted although no supervisor could be reached; the customer now has neither bot nor human")
	}
}

func TestSupervisorAbandonsWhenTheOnlyNumberIsTheDeviceItself(t *testing.T) {
	model := answers("Baik kak.")
	eng, sender, dev, chat := supervisorFixture(t, model, nil)
	dev.JID = supervisorNumber + ":17@s.whatsapp.net"
	if err := eng.db.UpdateDevice(context.Background(), dev); err != nil {
		t.Fatalf("device: %v", err)
	}

	eng.HandleIncoming(context.Background(), dev, chat, incoming(chat, dev, "D9", "tolong sambungkan saya ke cs manusia"))

	if n := len(toSupervisor(sender)); n != 0 {
		t.Fatalf("the gateway messaged its own number (%d sends)", n)
	}
	if len(rows(t, eng)) != 0 {
		t.Fatal("a row was written although the only recipient was the device itself")
	}
}

func TestSupervisorOnlyEscalatesOncePerWindow(t *testing.T) {
	model := answers("Baik kak, saya bantu.")
	eng, sender, dev, chat := supervisorFixture(t, model, nil)
	ctx := context.Background()
	set(t, eng, "supervisor.window_minutes", "60")

	eng.HandleIncoming(ctx, dev, chat, incoming(chat, dev, "W1", "tolong sambungkan saya ke cs manusia"))
	if len(toSupervisor(sender)) != 1 {
		t.Fatalf("the first escalation did not go out")
	}

	// An operator releases the chat and the customer asks again straight away.
	if err := eng.Release(ctx, reload(t, eng, chat)); err != nil {
		t.Fatalf("release: %v", err)
	}
	eng.HandleIncoming(ctx, dev, reload(t, eng, chat), incoming(chat, dev, "W2", "halo, saya mau bicara dengan manusia"))

	if n := len(toSupervisor(sender)); n != 1 {
		t.Fatalf("a second escalation inside the window went out (%d supervisor messages)", n)
	}
	if n := len(rows(t, eng)); n != 1 {
		t.Fatalf("a second row was written inside the window (%d rows)", n)
	}
	if reload(t, eng, chat).AIMode != store.AIModeAuto {
		t.Fatal("a suppressed escalation still took the chat over")
	}
}

func TestSupervisorRespectsTheHourlyCeiling(t *testing.T) {
	model := answers("Baik kak.")
	eng, sender, dev, chat := supervisorFixture(t, model, nil)
	ctx := context.Background()
	set(t, eng, "supervisor.max_per_hour", "2")

	// Two other chats already used up the hour.
	for i := 0; i < 2; i++ {
		if err := eng.db.CreateEscalation(ctx, &store.Escalation{
			ChatID: int64(900 + i), Reason: reasonAskHuman, CreatedAt: time.Now().Add(-10 * time.Minute),
		}); err != nil {
			t.Fatalf("seed: %v", err)
		}
	}

	eng.HandleIncoming(ctx, dev, chat, incoming(chat, dev, "H1", "tolong sambungkan saya ke cs manusia"))

	if n := len(toSupervisor(sender)); n != 0 {
		t.Fatalf("the hourly ceiling was ignored (%d supervisor messages)", n)
	}
	if n := len(rows(t, eng)); n != 2 {
		t.Fatalf("a row was written past the ceiling (%d rows)", n)
	}
	if reload(t, eng, chat).AIMode != store.AIModeAuto {
		t.Fatal("a chat blocked by the ceiling was still taken over")
	}
}

func TestSupervisorStaysSilentWhenSwitchedOff(t *testing.T) {
	model := answers("Baik kak.")
	eng, sender, dev, chat := supervisorFixture(t, model, nil)
	set(t, eng, "supervisor.enabled", "false")

	eng.HandleIncoming(context.Background(), dev, chat, incoming(chat, dev, "O1", "tolong sambungkan saya ke cs manusia"))

	if sender.count() != 1 {
		t.Fatalf("the feature is off but produced %d sends", sender.count())
	}
	if len(rows(t, eng)) != 0 {
		t.Fatal("the feature is off but wrote a row")
	}
	// The customer must not be promised a colleague nobody will tell.
	if strings.Contains(systemOf(t, model, 0), handoverPrompt) {
		t.Error("the hand-over promise was added although the feature is off")
	}
	if reload(t, eng, chat).AIMode != store.AIModeAuto {
		t.Fatal("the feature is off but the chat was taken over")
	}
}

func TestSupervisorToolIsNotOfferedWhenTheOwnerForbidsIt(t *testing.T) {
	model := answers("Halo kak.")
	eng, _, dev, chat := supervisorFixture(t, model, &billingStub{customer: knownCustomer})
	set(t, eng, "supervisor.allow_ai_request", "false")

	eng.HandleIncoming(context.Background(), dev, chat, incoming(chat, dev, "P1", "halo"))

	if strings.Contains(flatten(model.body(0)["tools"]), escalateToolName) {
		t.Error("the escalation tool was offered although supervisor.allow_ai_request is false")
	}
}

func TestSupervisorToolIsNeverOfferedOnThePlainPath(t *testing.T) {
	// No billing stub means no catalogue, which means no tools at all.
	model := answers("Halo kak.")
	eng, _, dev, chat := supervisorFixture(t, model, nil)

	eng.HandleIncoming(context.Background(), dev, chat, incoming(chat, dev, "P2", "halo"))

	if got := model.body(0)["tools"]; got != nil {
		t.Errorf("the plain path was offered tools: %v", got)
	}
	// And the gate itself says so for a group.
	group := &store.Chat{ID: 2, IsGroup: true}
	if eng.supervisorToolAllowed(context.Background(), dev, group) {
		t.Error("the escalation tool is allowed in a group chat")
	}
}

// ---------------------------------------------------------------------------
// The message
// ---------------------------------------------------------------------------

func TestSupervisorMessageLeaksNoBillingDataAndNoMarkdown(t *testing.T) {
	// The summariser does its best to smuggle formatting and a payment link in.
	model := &stubModel{script: func(round int, _ map[string]any) string {
		if round == 1 {
			return textReply("Baik Pak Budi, saya bantu ya.")
		}
		return textReply("**Pelanggan** menanyakan status layanan. ### Asisten sudah mengecek data. " +
			"Bayar di https://bayar.example.id/inv/99 --- belum selesai.")
	}}
	eng, sender, dev, chat := supervisorFixture(t, model, &billingStub{customer: knownCustomer})

	eng.HandleIncoming(context.Background(), dev, chat, incoming(chat, dev, "M1", "tolong sambungkan saya ke cs manusia"))

	msgs := toSupervisor(sender)
	if len(msgs) != 1 {
		t.Fatalf("expected one supervisor message, got %d", len(msgs))
	}
	text := msgs[0]
	t.Logf("supervisor message:\n%s", text)

	// ID pelanggan sengaja BOLEH ada sejak 2026-11-01: supervisor memerlukannya
	// untuk mencari akun itu di billing, dan ia sekadar penunjuk, bukan isi
	// akunnya. Yang tetap tidak boleh ikut adalah isi akun itu sendiri —
	// alamat, paket, nominal, tautan bayar — dan jejak alat.
	for _, forbidden := range []string{"Jl. Melati", "Home 20Mbps", "150000", "bayar.example.id", "{", "}", "get_customer"} {
		if strings.Contains(text, forbidden) {
			t.Errorf("the supervisor message leaks %q:\n%s", forbidden, text)
		}
	}
	// Nama dan ID dibaca dari tautan billing, aturan yang sama dengan daftar
	// Tindak Lanjut, bukan nama panggilan WhatsApp yang dipasang pengirim.
	for _, want := range []string{"Budi Santoso", "ID pelanggan: PLG-007"} {
		if !strings.Contains(text, want) {
			t.Errorf("the supervisor message is missing %q:\n%s", want, text)
		}
	}
	for _, md := range []string{"*", "#", "---", "`"} {
		if strings.Contains(text, md) {
			t.Errorf("the supervisor message contains markdown %q:\n%s", md, text)
		}
	}
	// What must be there: who to call back, what they said, when the AI resumes.
	for _, want := range []string{"628111222", "tolong sambungkan saya ke cs manusia", "Bot berhenti membalas"} {
		if !strings.Contains(text, want) {
			t.Errorf("the supervisor message is missing %q:\n%s", want, text)
		}
	}
	if n := len([]rune(text)); n > supervisorMessageLimit {
		t.Errorf("the supervisor message is %d runes, over the %d budget", n, supervisorMessageLimit)
	}
}

func TestSupervisorMessageLinkPresentAndAbsent(t *testing.T) {
	model := answers("Baik kak.", "Pelanggan minta orang. Belum selesai.")
	eng, sender, dev, chat := supervisorFixture(t, model, nil)

	eng.HandleIncoming(context.Background(), dev, chat, incoming(chat, dev, "L1", "tolong sambungkan saya ke cs manusia"))
	msgs := toSupervisor(sender)
	if len(msgs) != 1 {
		t.Fatalf("expected one supervisor message, got %d", len(msgs))
	}
	want := "https://asisten.example.id/inbox?chat=" + itoa(chat.ID)
	if !strings.Contains(msgs[0], want) {
		t.Errorf("the chat link is missing (%q):\n%s", want, msgs[0])
	}

	// With no base URL the line goes entirely, rather than sending somebody a
	// localhost address.
	model2 := answers("Baik kak.", "Pelanggan minta orang. Belum selesai.")
	eng2, sender2, dev2, chat2 := supervisorFixture(t, model2, nil)
	set(t, eng2, "app.base_url", "")
	eng2.HandleIncoming(context.Background(), dev2, chat2, incoming(chat2, dev2, "L2", "tolong sambungkan saya ke cs manusia"))
	msgs2 := toSupervisor(sender2)
	if len(msgs2) != 1 {
		t.Fatalf("expected one supervisor message, got %d", len(msgs2))
	}
	if strings.Contains(msgs2[0], "Buka chat") || strings.Contains(msgs2[0], "http") {
		t.Errorf("a link was sent although app.base_url is empty:\n%s", msgs2[0])
	}
}

func itoa(n int64) string {
	if n == 0 {
		return "0"
	}
	var b []byte
	for n > 0 {
		b = append([]byte{byte('0' + n%10)}, b...)
		n /= 10
	}
	return string(b)
}

func TestSupervisorSummaryFallsBackToTheTranscript(t *testing.T) {
	// Round 1 answers the customer; round 2 (the summary) hands back a tool
	// name, which must be thrown away rather than forwarded.
	model := &stubModel{script: func(round int, _ map[string]any) string {
		if round == 1 {
			return textReply("Baik kak.")
		}
		return textReply("Panggil tagihan_saya lalu jelaskan hasilnya.")
	}}
	eng, sender, dev, chat := supervisorFixture(t, model, nil)

	eng.HandleIncoming(context.Background(), dev, chat, incoming(chat, dev, "F1", "tolong sambungkan saya ke cs manusia"))

	msgs := toSupervisor(sender)
	if len(msgs) != 1 {
		t.Fatalf("expected one supervisor message, got %d", len(msgs))
	}
	if strings.Contains(msgs[0], "tagihan_saya") {
		t.Errorf("a leaked tool name reached the supervisor:\n%s", msgs[0])
	}
	if !strings.Contains(msgs[0], "Cuplikan terakhir") {
		t.Errorf("the transcript fallback was not used:\n%s", msgs[0])
	}
	// fallbackSummary is for dashboard reports and must never appear here.
	if strings.Contains(msgs[0], "Jumlah pesan") {
		t.Errorf("fallbackSummary was used for a WhatsApp message:\n%s", msgs[0])
	}
}

// ---------------------------------------------------------------------------
// Ordering and failure
// ---------------------------------------------------------------------------

func TestSupervisorWritesTheRowBeforeSending(t *testing.T) {
	model := answers("Baik kak.", "Pelanggan minta orang.")
	eng, sender, dev, chat := supervisorFixture(t, model, nil)

	seen := -1
	eng.sender = &hookSender{fakeSender: sender, hook: func(toJID string) error {
		if toJID != supervisorNumber {
			return nil
		}
		// The dedupe window has to be armed before the send, so that a send
		// that fails cannot mean an escalation on every following message.
		seen = len(rows(t, eng))
		return nil
	}}

	eng.HandleIncoming(context.Background(), dev, chat, incoming(chat, dev, "Z1", "tolong sambungkan saya ke cs manusia"))

	if seen != 1 {
		t.Fatalf("the escalation row did not exist when the message was sent (saw %d rows)", seen)
	}
}

func TestSupervisorTakesOverEvenWhenTheSendFails(t *testing.T) {
	model := answers("Baik kak.", "Pelanggan minta orang.")
	eng, sender, dev, chat := supervisorFixture(t, model, nil)

	eng.sender = &hookSender{fakeSender: sender, hook: func(toJID string) error {
		if toJID == supervisorNumber {
			return errors.New("gateway menolak")
		}
		return nil
	}}

	eng.HandleIncoming(context.Background(), dev, chat, incoming(chat, dev, "Z2", "tolong sambungkan saya ke cs manusia"))

	if len(toCustomer(sender, chat)) != 1 {
		t.Fatal("the customer lost their answer because the supervisor send failed")
	}
	got := rows(t, eng)
	if len(got) != 1 {
		t.Fatalf("expected one row, got %d", len(got))
	}
	if got[0].Delivered {
		t.Error("a failed send was recorded as delivered")
	}
	if !strings.Contains(got[0].LastError, "gateway menolak") {
		t.Errorf("the send error was not recorded: %q", got[0].LastError)
	}
	fresh := reload(t, eng, chat)
	if fresh.AIMode != store.AIModeManual || fresh.TakeoverBy != "supervisor" {
		t.Fatalf("a chat the bot gave up on was left to the bot: mode=%q by=%q", fresh.AIMode, fresh.TakeoverBy)
	}
}

// ---------------------------------------------------------------------------
// The takeover trap
// ---------------------------------------------------------------------------

// TestTakeoverKeepsItsOpenEndedZero pins the behaviour the operator path
// depends on: bot.takeover_minutes = 0 means "manual until somebody releases
// it", and Takeover must keep storing NULL for that.
func TestTakeoverKeepsItsOpenEndedZero(t *testing.T) {
	eng, _, _, chat := supervisorFixture(t, answers("x"), nil)
	ctx := context.Background()
	set(t, eng, "bot.takeover_minutes", "0")

	if err := eng.Takeover(ctx, chat, "operator"); err != nil {
		t.Fatalf("takeover: %v", err)
	}
	fresh := reload(t, eng, chat)
	if fresh.AIMode != store.AIModeManual {
		t.Fatalf("mode = %q", fresh.AIMode)
	}
	if fresh.TakeoverUntil != nil {
		t.Fatalf("an operator takeover with 0 minutes must stay open-ended, got %v", fresh.TakeoverUntil)
	}
	// ExpireTakeovers only selects rows with a takeover_until, which is why
	// the supervisor path may not reuse this value.
	expired, err := eng.db.ExpireTakeovers(ctx)
	if err != nil {
		t.Fatalf("expire: %v", err)
	}
	if len(expired) != 0 {
		t.Fatalf("an open-ended takeover was auto-released (%d chats)", len(expired))
	}
}

// TestSupervisorTakeoverIsNeverOpenEnded is the other half: the same zero must
// not mute an escalated chat forever, because nobody is watching it.
func TestSupervisorTakeoverIsNeverOpenEnded(t *testing.T) {
	model := answers("Baik kak.", "Pelanggan minta orang.")
	eng, _, dev, chat := supervisorFixture(t, model, nil)
	ctx := context.Background()
	set(t, eng, "bot.takeover_minutes", "0")

	if got := eng.supervisorTakeoverMinutes(ctx); got != supervisorMinTakeover {
		t.Fatalf("supervisorTakeoverMinutes = %d, want the %d-minute floor", got, supervisorMinTakeover)
	}

	eng.HandleIncoming(ctx, dev, chat, incoming(chat, dev, "T0", "tolong sambungkan saya ke cs manusia"))

	fresh := reload(t, eng, chat)
	if fresh.AIMode != store.AIModeManual {
		t.Fatalf("mode = %q", fresh.AIMode)
	}
	if fresh.TakeoverUntil == nil {
		t.Fatal("an escalated chat was muted forever; ExpireTakeovers would never pick it up")
	}
	left := time.Until(*fresh.TakeoverUntil)
	if left < 25*time.Minute || left > 35*time.Minute {
		t.Errorf("escalated takeover ends in %v, expected about %d minutes", left, supervisorMinTakeover)
	}

	// A longer operator setting is respected rather than overridden.
	set(t, eng, "bot.takeover_minutes", "120")
	if got := eng.supervisorTakeoverMinutes(ctx); got != 120 {
		t.Errorf("a longer configured window was clamped to %d", got)
	}
}

// ---------------------------------------------------------------------------
// Configuration plumbing
// ---------------------------------------------------------------------------

func TestSupervisorConfigDefaultsAndNumberParsing(t *testing.T) {
	eng, _, _, _ := toolFixture(t, answers("x"), nil)
	ctx := context.Background()

	cfg := eng.supervisorConfig(ctx)
	if cfg.enabled {
		t.Error("the feature must default to off")
	}
	if cfg.window != 60*time.Minute || cfg.maxPerHour != 10 || !cfg.allowAIRequest {
		t.Errorf("defaults = %+v", cfg)
	}
	if cfg.usable() {
		t.Error("a configuration with no numbers must not be usable")
	}

	set(t, eng, "supervisor.numbers", " 08123456789 , 628123456789;+62 812 999 000 ,, bukan-nomor ")
	got := eng.supervisorConfig(ctx).numbers
	want := []string{"628123456789", "62812999000"}
	if len(got) != len(want) {
		t.Fatalf("numbers = %v, want %v (duplicates folded, junk dropped)", got, want)
	}
	for i := range want {
		if got[i] != want[i] {
			t.Fatalf("numbers = %v, want %v", got, want)
		}
	}
}

// TestSupervisorMessageKeepsTheLinkWhenEverythingIsLong checks the length
// budget: a rambling summary and a wall-of-text customer message must be the
// parts that get cut, never the dashboard link on the last line.
func TestSupervisorMessageKeepsTheLinkWhenEverythingIsLong(t *testing.T) {
	long := strings.Repeat("keluhan panjang sekali ", 60)
	model := &stubModel{script: func(round int, _ map[string]any) string {
		if round == 1 {
			return textReply("Baik kak.")
		}
		return textReply(strings.Repeat("Ringkasan yang jauh terlalu panjang untuk satu bubble WhatsApp. ", 20))
	}}
	eng, sender, dev, chat := supervisorFixture(t, model, nil)

	eng.HandleIncoming(context.Background(), dev, chat,
		incoming(chat, dev, "X1", "tolong sambungkan saya ke cs manusia. "+long))

	msgs := toSupervisor(sender)
	if len(msgs) != 1 {
		t.Fatalf("expected one supervisor message, got %d", len(msgs))
	}
	if n := len([]rune(msgs[0])); n > supervisorMessageLimit {
		t.Errorf("message is %d runes, over the %d budget", n, supervisorMessageLimit)
	}
	if !strings.HasSuffix(msgs[0], "/inbox?chat="+itoa(chat.ID)) {
		t.Errorf("the dashboard link was truncated away:\n%s", msgs[0])
	}
	for _, want := range []string{"Pelanggan:", "Alasan:", "Bot berhenti membalas"} {
		if !strings.Contains(msgs[0], want) {
			t.Errorf("the fixed part %q was lost:\n%s", want, msgs[0])
		}
	}
}
