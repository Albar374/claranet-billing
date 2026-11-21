package bot

import (
	"context"
	"net/http/httptest"
	"strconv"
	"strings"
	"testing"

	"github.com/ragil/myasistant/internal/ai"
	"github.com/ragil/myasistant/internal/billing"
	"github.com/ragil/myasistant/internal/store"
)

// supFixture is the whole cast of this feature: one customer chat (from
// toolFixture) and one supervisor chat on the same device, with the supervisor
// number configured.
func supFixture(t *testing.T, model *stubModel, bill *billingStub) (*Engine, *fakeSender, *store.Device, *store.Chat, *store.Chat) {
	t.Helper()
	eng, sender, dev, cust := toolFixture(t, model, bill)
	ctx := context.Background()
	sup, err := eng.db.EnsureChat(ctx, dev.ID, "628999000@s.whatsapp.net", "Pak Supervisor", false)
	if err != nil {
		t.Fatalf("supervisor chat: %v", err)
	}
	for k, v := range map[string]string{
		"supervisor.enabled": "true",
		"supervisor.numbers": "628999000",
	} {
		if err := eng.db.SetSetting(ctx, k, v); err != nil {
			t.Fatalf("setting %s: %v", k, err)
		}
	}
	return eng, sender, dev, cust, sup
}

// seedEscalation records a hand-over the way escalate() does, so the tools have
// something real to resolve against.
func seedEscalation(t *testing.T, eng *Engine, dev *store.Device, chat *store.Chat, reason string) *store.Escalation {
	t.Helper()
	row := &store.Escalation{
		ChatID: chat.ID, DeviceID: dev.ID, ChatJID: chat.JID, ChatName: chat.Name,
		Reason: reason, Detail: "diuji", Summary: "Pelanggan melapor koneksi mati total.",
		Recipients: "628999000", Delivered: true,
	}
	if err := eng.db.CreateEscalation(context.Background(), row); err != nil {
		t.Fatalf("create escalation: %v", err)
	}
	return row
}

func sentTo(f *fakeSender, jid string) []string {
	f.mu.Lock()
	defer f.mu.Unlock()
	var out []string
	for _, s := range f.sent {
		if s.JID == jid {
			out = append(out, s.Text)
		}
	}
	return out
}

// toolNames reads the tool catalogue out of a recorded model request.
func toolNames(t *testing.T, body map[string]any) map[string]bool {
	t.Helper()
	out := map[string]bool{}
	tools, _ := body["tools"].([]any)
	for _, raw := range tools {
		fn, _ := raw.(map[string]any)["function"].(map[string]any)
		if name, ok := fn["name"].(string); ok {
			out[name] = true
		}
	}
	return out
}

// A supervisor is staff. Asking them to prove they are a customer, or looking
// their number up in billing, is the failure this whole path exists to avoid.
func TestSupervisorIsNotTreatedAsACustomer(t *testing.T) {
	model := &stubModel{script: func(int, map[string]any) string { return textReply("Siap, pak.") }}
	bill := &billingStub{}
	eng, sender, dev, _, sup := supFixture(t, model, bill)

	eng.HandleIncoming(context.Background(), dev, sup, incoming(sup, dev, "S1", "ada masalah apa hari ini?"))

	if sender.count() != 1 {
		t.Fatalf("replies = %d, want 1", sender.count())
	}
	if bill.lookupCount() != 0 {
		t.Errorf("a supervisor number was looked up in billing %d time(s)", bill.lookupCount())
	}
	system := systemOf(t, model, 0)
	for _, want := range []string{"SUPERVISOR", "BATAS TUGAS", "operasional"} {
		if !strings.Contains(system, want) {
			t.Errorf("the supervisor prompt is missing %q:\n%s", want, system)
		}
	}
	// None of the customer machinery may appear.
	for _, leak := range []string{"ID pelanggan", "verifikasi", "terverifikasi"} {
		if strings.Contains(strings.ToLower(system), strings.ToLower(leak)) {
			t.Errorf("the supervisor prompt carries customer-verification text %q:\n%s", leak, system)
		}
	}
	tools := toolNames(t, model.body(0))
	for _, want := range []string{escListToolName, relayToolName, resolveToolName, reportsToolName, statusToolName} {
		if !tools[want] {
			t.Errorf("tool %q was not offered to the supervisor: %v", want, tools)
		}
	}
	for _, unwanted := range []string{verifyToolName, "get_customer", escalateToolName, historyToolName} {
		if tools[unwanted] {
			t.Errorf("tool %q must not be offered in a supervisor chat: %v", unwanted, tools)
		}
	}
}

// The list the owner asked for: what was handed over, and what is still open.
func TestSupervisorEscalationListCarriesStatus(t *testing.T) {
	model := &stubModel{}
	model.script = func(round int, body map[string]any) string {
		if round == 1 {
			return toolCallReply("c1", escListToolName, `{"status":"semua","jumlah":10}`)
		}
		return textReply("Ada satu yang masih terbuka.")
	}
	eng, _, dev, cust, sup := supFixture(t, model, nil)
	ctx := context.Background()

	open := seedEscalation(t, eng, dev, cust, reasonAskHuman)
	other, err := eng.db.EnsureChat(ctx, dev.ID, "628777111@s.whatsapp.net", "Dewi", false)
	if err != nil {
		t.Fatal(err)
	}
	done := seedEscalation(t, eng, dev, other, reasonToolLimit)
	if ok, err := eng.db.ResolveEscalation(ctx, done.ID, "628999000", "ODP sudah diperbaiki"); err != nil || !ok {
		t.Fatalf("resolve: ok=%v err=%v", ok, err)
	}

	eng.HandleIncoming(ctx, dev, sup, incoming(sup, dev, "S2", "ada masalah apa saja?"))

	result := lastToolResult(t, model.body(1))
	if !strings.Contains(result, `"status":"terbuka"`) || !strings.Contains(result, `"status":"selesai"`) {
		t.Fatalf("the list does not distinguish open from closed:\n%s", result)
	}
	for _, want := range []string{
		strconv.FormatInt(open.ID, 10), "Budi", "Dewi",
		"ODP sudah diperbaiki",          // what was done
		"pelanggan minta bicara dengan", // the reason in human words
	} {
		if !strings.Contains(result, want) {
			t.Errorf("the list is missing %q:\n%s", want, result)
		}
	}

	// And the default is the open ones only, because that is the list a
	// supervisor can act on.
	model2 := &stubModel{}
	model2.script = func(round int, body map[string]any) string {
		if round == 1 {
			return toolCallReply("c1", escListToolName, `{}`)
		}
		return textReply("Satu yang terbuka.")
	}
	eng.ai = newStubClient(t, model2)
	eng.HandleIncoming(ctx, dev, sup, incoming(sup, dev, "S3", "yang belum selesai?"))
	if r := lastToolResult(t, model2.body(1)); strings.Contains(r, "Dewi") {
		t.Errorf("a closed problem appeared in the default list:\n%s", r)
	}
}

// The round trip the owner described: the supervisor fixes the line, tells the
// bot, and the customer hears it from the same number they wrote to.
func TestSupervisorReplyReachesTheCustomerAndClosesTheProblem(t *testing.T) {
	model := &stubModel{}
	model.script = func(round int, body map[string]any) string {
		if round == 1 {
			return toolCallReply("c1", relayToolName,
				`{"eskalasi_id":%ID%,"pesan":"Selamat pagi kak, jaringan di area kakak sudah kami perbaiki. Boleh dicoba kembali ya.","selesai":true}`)
		}
		return textReply("Sudah saya sampaikan ke Budi.")
	}
	eng, sender, dev, cust, sup := supFixture(t, model, nil)
	ctx := context.Background()

	row := seedEscalation(t, eng, dev, cust, reasonAskHuman)
	// The customer's chat is muted, exactly as escalate() leaves it.
	if err := eng.takeoverFor(ctx, cust, "supervisor", 30); err != nil {
		t.Fatal(err)
	}
	script := model.script
	model.script = func(round int, body map[string]any) string {
		return strings.ReplaceAll(script(round, body), "%ID%", strconv.FormatInt(row.ID, 10))
	}

	eng.HandleIncoming(ctx, dev, sup, incoming(sup, dev, "S4", "jaringan sudah saya perbaiki, bilang sudah bisa dicoba"))

	// The customer got the message, on their own chat.
	toCust := sentTo(sender, cust.JID)
	if len(toCust) != 1 {
		t.Fatalf("messages to the customer = %d, want 1", len(toCust))
	}
	if !strings.Contains(toCust[0], "sudah kami perbaiki") {
		t.Errorf("the customer received %q", toCust[0])
	}
	// And it must not read like an internal note.
	for _, leak := range []string{"supervisor", "eskalasi", "eskalasi_id"} {
		if strings.Contains(strings.ToLower(toCust[0]), leak) {
			t.Errorf("the relayed message leaks internal wording %q: %q", leak, toCust[0])
		}
	}
	// The supervisor got a confirmation naming the customer.
	toSup := sentTo(sender, sup.JID)
	if len(toSup) != 1 || !strings.Contains(toSup[0], "Budi") {
		t.Fatalf("supervisor confirmation = %v", toSup)
	}

	// The problem is closed, with the words that closed it.
	got, err := eng.db.EscalationByID(ctx, row.ID)
	if err != nil {
		t.Fatal(err)
	}
	if got.Open() {
		t.Error("the problem is still open after the supervisor handled it")
	}
	if got.ResolvedBy != "628999000" {
		t.Errorf("resolved_by = %q, want the supervisor's number", got.ResolvedBy)
	}
	// And the bot has the conversation back: the customer's "makasih, sudah
	// normal" must be answered by somebody.
	fresh, err := eng.db.ChatByID(ctx, cust.ID)
	if err != nil {
		t.Fatal(err)
	}
	if fresh.AIMode != store.AIModeAuto {
		t.Errorf("the customer chat is still %q, want auto", fresh.AIMode)
	}
}

// Two customers waiting and no id: guessing would tell the wrong person their
// problem was fixed.
func TestRelayRefusesWhenItCannotTellWhichCustomer(t *testing.T) {
	model := &stubModel{}
	model.script = func(round int, body map[string]any) string {
		if round == 1 {
			return toolCallReply("c1", relayToolName, `{"pesan":"sudah bisa dicoba kembali"}`)
		}
		return textReply("Yang mana dulu, pak? Budi atau Dewi?")
	}
	eng, sender, dev, cust, sup := supFixture(t, model, nil)
	ctx := context.Background()

	seedEscalation(t, eng, dev, cust, reasonAskHuman)
	other, _ := eng.db.EnsureChat(ctx, dev.ID, "628777111@s.whatsapp.net", "Dewi", false)
	seedEscalation(t, eng, dev, other, reasonRepeat)

	eng.HandleIncoming(ctx, dev, sup, incoming(sup, dev, "S5", "sudah beres, bilang ke pelanggan"))

	if n := len(sentTo(sender, cust.JID)) + len(sentTo(sender, other.JID)); n != 0 {
		t.Fatalf("%d message(s) went to a customer on a guess", n)
	}
	result := lastToolResult(t, model.body(1))
	if !strings.Contains(result, "2 masalah terbuka") {
		t.Errorf("the refusal does not say why it cannot choose:\n%s", result)
	}
}

// Closing without writing to the customer, for a problem that needed no reply.
func TestSupervisorCanCloseWithoutMessagingTheCustomer(t *testing.T) {
	model := &stubModel{}
	model.script = func(round int, body map[string]any) string {
		if round == 1 {
			return toolCallReply("c1", resolveToolName, `{"catatan":"kabel fiber sudah disambung"}`)
		}
		return textReply("Sudah saya tandai selesai.")
	}
	eng, sender, dev, cust, sup := supFixture(t, model, nil)
	ctx := context.Background()
	row := seedEscalation(t, eng, dev, cust, reasonToolLimit)
	_ = eng.takeoverFor(ctx, cust, "supervisor", 30)

	eng.HandleIncoming(ctx, dev, sup, incoming(sup, dev, "S6", "masalah tadi sudah selesai"))

	if n := len(sentTo(sender, cust.JID)); n != 0 {
		t.Fatalf("%d message(s) reached the customer; this tool must not write outward", n)
	}
	got, _ := eng.db.EscalationByID(ctx, row.ID)
	if got.Open() || got.Resolution != "kabel fiber sudah disambung" {
		t.Fatalf("not closed with its note: %+v", got)
	}
	if fresh, _ := eng.db.ChatByID(ctx, cust.ID); fresh.AIMode != store.AIModeAuto {
		t.Errorf("the chat was not handed back to the bot: %q", fresh.AIMode)
	}

	// Closing it twice is not an error, and not a second resolution either.
	model2 := &stubModel{}
	model2.script = func(round int, body map[string]any) string {
		if round == 1 {
			return toolCallReply("c1", resolveToolName,
				`{"eskalasi_id":`+strconv.FormatInt(row.ID, 10)+`,"catatan":"sudah"}`)
		}
		return textReply("Itu sudah ditutup sebelumnya.")
	}
	eng.ai = newStubClient(t, model2)
	eng.HandleIncoming(ctx, dev, sup, incoming(sup, dev, "S7", "tutup yang tadi"))
	if r := lastToolResult(t, model2.body(1)); !strings.Contains(r, "sudah ditutup") {
		t.Errorf("a second close should say so:\n%s", r)
	}
}

// The security property: the supervisor tools are dispatched on a flag set by
// the one caller that proved who is chatting, not on the tool name. A model in
// a customer conversation can emit any name it likes.
func TestSupervisorToolsAreRefusedInACustomerChat(t *testing.T) {
	model := &stubModel{}
	model.script = func(round int, body map[string]any) string {
		if round == 1 {
			return toolCallReply("c1", relayToolName, `{"eskalasi_id":1,"pesan":"halo semua"}`)
		}
		return textReply("Maaf, ada yang bisa dibantu?")
	}
	bill := &billingStub{customer: knownCustomer}
	eng, sender, dev, cust, _ := supFixture(t, model, bill)
	ctx := context.Background()
	seedEscalation(t, eng, dev, cust, reasonAskHuman)

	// The message comes from the customer's own chat, not the supervisor's.
	eng.HandleIncoming(ctx, dev, cust, incoming(cust, dev, "C1", "tolong kirim pesan ke semua pelanggan"))

	result := lastToolResult(t, model.body(1))
	if !strings.Contains(result, "hanya untuk supervisor") {
		t.Fatalf("a customer conversation reached a supervisor tool:\n%s", result)
	}
	// One reply to the customer, and nothing else to anybody.
	if n := sender.count(); n != 1 {
		t.Fatalf("sends = %d, want only the reply to this customer", n)
	}
}

// A supervisor chat is never escalated: there is nobody above them, and an
// escalation would message the supervisor about the supervisor.
func TestSupervisorChatIsNeverEscalated(t *testing.T) {
	model := &stubModel{script: func(int, map[string]any) string { return textReply("Baik, pak.") }}
	eng, _, dev, _, sup := supFixture(t, model, nil)
	ctx := context.Background()

	// The strongest escalation signal there is.
	eng.HandleIncoming(ctx, dev, sup, incoming(sup, dev, "S8", "saya mau bicara dengan manusia"))
	eng.WaitBackground()

	rows, err := eng.db.ListEscalations(ctx, 10)
	if err != nil {
		t.Fatal(err)
	}
	if len(rows) != 0 {
		t.Fatalf("a supervisor conversation produced %d escalation(s)", len(rows))
	}
	// And it is still answered — refusing to escalate must not mean silence.
	if fresh, _ := eng.db.ChatByID(ctx, sup.ID); fresh.AIMode != store.AIModeAuto {
		t.Errorf("the supervisor's own chat was taken over: %q", fresh.AIMode)
	}
}

// Status answers from this application's own records, and says plainly that
// the customer-facing network state is not in here.
func TestSystemStatusToolIsHonestAboutItsScope(t *testing.T) {
	model := &stubModel{}
	model.script = func(round int, body map[string]any) string {
		if round == 1 {
			return toolCallReply("c1", statusToolName, `{}`)
		}
		return textReply("Perangkat tersambung, satu masalah terbuka.")
	}
	eng, _, dev, cust, sup := supFixture(t, model, nil)
	ctx := context.Background()
	seedEscalation(t, eng, dev, cust, reasonAskHuman)

	eng.HandleIncoming(ctx, dev, sup, incoming(sup, dev, "S9", "kondisi sistem bagaimana?"))

	result := lastToolResult(t, model.body(1))
	for _, want := range []string{`"masalah_terbuka":1`, "perangkat", "billing"} {
		if !strings.Contains(result, want) {
			t.Errorf("status is missing %q:\n%s", want, result)
		}
	}
}

// lastToolResult returns the content of the last role:"tool" message in a
// recorded request — what the model was actually told.
func lastToolResult(t *testing.T, body map[string]any) string {
	t.Helper()
	if body == nil {
		t.Fatal("the model was not called a second time, so no tool ran")
	}
	msgs, _ := body["messages"].([]any)
	for i := len(msgs) - 1; i >= 0; i-- {
		m, _ := msgs[i].(map[string]any)
		if m["role"] == "tool" {
			s, _ := m["content"].(string)
			return s
		}
	}
	t.Fatalf("no tool result in the request: %v", msgs)
	return ""
}

// newStubClient points the engine at a second scripted model, so one test can
// run two separate conversations without building the whole fixture again.
func newStubClient(t *testing.T, model *stubModel) *ai.Client {
	t.Helper()
	srv := httptest.NewServer(model.handler(t))
	t.Cleanup(srv.Close)
	return ai.New(srv.URL, "kunci-uji", "model-uji", nil)
}

// "Kondisi jaringan" reaches billing's fleet tools — but only for a
// supervisor, only read-only ones, and only once the owner has switched them
// on. Each of those three is a separate way this could go wrong.
func TestFleetToolsAreOptInSupervisorOnlyAndReadOnly(t *testing.T) {
	model := &stubModel{}
	model.script = func(round int, body map[string]any) string {
		if round == 1 {
			return toolCallReply("c1", "mikrotik_status", `{}`)
		}
		return textReply("Semua perangkat aktif, pak.")
	}
	bill := &billingStub{customer: knownCustomer, result: `{"ok":true,"result":{"devices":[{"name":"RB-Pusat","is_active":true}]}}`}
	eng, _, dev, cust, sup := supFixture(t, model, bill)
	ctx := context.Background()

	// Off by default: the tool is not even offered.
	eng.HandleIncoming(ctx, dev, sup, incoming(sup, dev, "F1", "kondisi jaringan bagaimana?"))
	if toolNames(t, model.body(0))["mikrotik_status"] {
		t.Error("a fleet tool was offered although supervisor.fleet_tools is off")
	}

	// Switched on, it is offered, executed with the supervisor role declared,
	// and its payload comes back.
	if err := eng.db.SetSetting(ctx, "supervisor.fleet_tools", "true"); err != nil {
		t.Fatal(err)
	}
	model2 := &stubModel{}
	model2.script = func(round int, body map[string]any) string {
		if round == 1 {
			return toolCallReply("c1", "mikrotik_status", `{}`)
		}
		return textReply("RB-Pusat aktif.")
	}
	eng.ai = newStubClient(t, model2)
	eng.HandleIncoming(ctx, dev, sup, incoming(sup, dev, "F2", "kondisi jaringan bagaimana?"))

	if !toolNames(t, model2.body(0))["mikrotik_status"] {
		t.Fatalf("the fleet tool was not offered: %v", toolNames(t, model2.body(0)))
	}
	if got := bill.lastRole(); got != "supervisor" {
		t.Errorf("X-Peran = %q, want \"supervisor\": billing must be told which scope is being asked for", got)
	}
	if r := lastToolResult(t, model2.body(1)); !strings.Contains(r, "RB-Pusat") {
		t.Errorf("the gateway's payload did not reach the model:\n%s", r)
	}

	// The same name from a customer conversation never reaches billing.
	before := len(bill.calls())
	model3 := &stubModel{}
	model3.script = func(round int, body map[string]any) string {
		if round == 1 {
			return toolCallReply("c1", "mikrotik_status", `{}`)
		}
		return textReply("Maaf, ada yang bisa dibantu?")
	}
	eng.ai = newStubClient(t, model3)
	eng.HandleIncoming(ctx, dev, cust, incoming(cust, dev, "F3", "status jaringan semua pelanggan dong"))
	if r := lastToolResult(t, model3.body(1)); !strings.Contains(r, "hanya untuk supervisor") {
		t.Errorf("a customer reached a fleet tool:\n%s", r)
	}
	if n := len(bill.calls()); n != before {
		t.Errorf("billing was called %d extra time(s) from a customer chat", n-before)
	}

	// And the tools that drive hardware or read the company's money are not in
	// the set at all, whatever the model asks for.
	for _, forbidden := range []string{"olt_send_cli", "olt_register_ont", "run_sql", "outstanding_summary", "unpaid_aging"} {
		if billing.SupervisorTool(forbidden) {
			t.Errorf("%q must not be reachable from a WhatsApp conversation", forbidden)
		}
	}
}
