package bot

import (
	"context"
	"encoding/json"
	"errors"
	"io"
	"net/http"
	"net/http/httptest"
	"strings"
	"sync"
	"testing"

	"github.com/ragil/myasistant/internal/ai"
	"github.com/ragil/myasistant/internal/billing"
	"github.com/ragil/myasistant/internal/store"
)

// knownCustomer is the record billing returns for the fixture's chat number.
const knownCustomer = `{"ok":true,"whatsapp":"628111222","count":1,"terverifikasi":true,"pelanggan":[
	{"company":"a","id":7,"customer_id":"PLG-007","name":"Budi Santoso","whatsapp":"628111222",
	 "status":"active","service_status":"aktif","package":"Home 20Mbps","address":"Jl. Melati 4",
	 "verifikasi":"nomor_terdaftar"}]}`

// twoServices is the same sender holding a home line and an office line.
const twoServices = `{"ok":true,"whatsapp":"628111222","count":2,"terverifikasi":true,"pelanggan":[
	{"company":"a","customer_id":"PLG-007","name":"Budi Santoso","package":"Home 20Mbps","service_status":"aktif"},
	{"company":"b","customer_id":"PLG-900","name":"Budi Santoso (Kantor)","package":"Bisnis 50Mbps","service_status":"isolir"}]}`

// systemOf returns the system prompt of the model call at index i.
func systemOf(t *testing.T, model *stubModel, i int) string {
	t.Helper()
	body := model.body(i)
	if body == nil {
		t.Fatalf("model was never called %d time(s)", i+1)
	}
	msgs, _ := body["messages"].([]any)
	if len(msgs) == 0 {
		t.Fatal("model call carried no messages")
	}
	s, _ := msgs[0].(map[string]any)["content"].(string)
	return s
}

func TestVerifiedCustomerIsNeverAskedToIdentifyAgain(t *testing.T) {
	model := &stubModel{script: func(round int, body map[string]any) string {
		return textReply("Halo Pak Budi, ada yang bisa saya bantu?")
	}}
	bill := &billingStub{customer: knownCustomer}
	eng, sender, dev, chat := toolFixture(t, model, bill)

	eng.HandleIncoming(context.Background(), dev, chat, incoming(chat, dev, "C1", "halo"))

	if sender.count() != 1 {
		t.Fatalf("expected one reply, got %d", sender.count())
	}
	system := systemOf(t, model, 0)
	for _, want := range []string{"PLG-007", "Budi Santoso", "Home 20Mbps", "JANGAN meminta ID pelanggan"} {
		if !strings.Contains(system, want) {
			t.Errorf("system prompt is missing %q:\n%s", want, system)
		}
	}
	if strings.Contains(system, unknownCustomerPrompt) {
		t.Errorf("a registered number was described as unregistered:\n%s", system)
	}

	// The match is persisted, which is what makes the verification outlive the
	// process rather than only this conversation.
	link, err := eng.db.CustomerLinkByPhone(context.Background(), "628111222")
	if err != nil {
		t.Fatalf("the verified number was not stored: %v", err)
	}
	if link.CustomerID != "PLG-007" || link.Name != "Budi Santoso" {
		t.Errorf("stored link = %+v", link)
	}
}

func TestVerifiedNameReplacesTheWhatsAppPushName(t *testing.T) {
	model := &stubModel{script: func(round int, body map[string]any) string { return textReply("Siap.") }}
	bill := &billingStub{customer: knownCustomer}
	eng, _, dev, chat := toolFixture(t, model, bill)

	ctx := context.Background()
	// An agent prompt that actually uses the placeholder.
	ag, err := eng.db.DefaultAgent(ctx)
	if err != nil {
		t.Fatal(err)
	}
	ag.SystemPrompt = "Sapa pelanggan bernama {{name}}."
	if err := eng.db.UpdateAgent(ctx, ag); err != nil {
		t.Fatal(err)
	}

	eng.HandleIncoming(ctx, dev, chat, incoming(chat, dev, "C2", "halo"))

	system := systemOf(t, model, 0)
	if !strings.Contains(system, "Sapa pelanggan bernama Budi Santoso.") {
		t.Errorf("{{name}} did not take the registered name:\n%s", system)
	}
}

func TestCustomerLookupIsCachedAcrossMessages(t *testing.T) {
	model := &stubModel{script: func(round int, body map[string]any) string { return textReply("Baik.") }}
	bill := &billingStub{customer: knownCustomer}
	eng, sender, dev, chat := toolFixture(t, model, bill)

	ctx := context.Background()
	eng.HandleIncoming(ctx, dev, chat, incoming(chat, dev, "C3a", "halo"))
	eng.HandleIncoming(ctx, dev, chat, incoming(chat, dev, "C3b", "masih di sana?"))

	if sender.count() != 2 {
		t.Fatalf("expected two replies, got %d", sender.count())
	}
	if n := bill.lookupCount(); n != 1 {
		t.Errorf("billing was asked who this is %d times, want 1 within the cache TTL", n)
	}
	// Both prompts must still carry the identity.
	for i := 0; i < 2; i++ {
		if !strings.Contains(systemOf(t, model, i), "PLG-007") {
			t.Errorf("message %d lost the verified identity", i+1)
		}
	}
}

func TestVerifiedCustomerSurvivesRestartAndBillingOutage(t *testing.T) {
	model := &stubModel{script: func(round int, body map[string]any) string { return textReply("Baik.") }}
	bill := &billingStub{customer: knownCustomer}
	eng, _, dev, chat := toolFixture(t, model, bill)

	ctx := context.Background()
	eng.HandleIncoming(ctx, dev, chat, incoming(chat, dev, "C4", "halo"))

	// Restart: a brand new engine on the same database, with no memory cache,
	// talking to a billing server that is down.
	dead := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {}))
	dead.Close()
	fresh := New(eng.db, nil, nil, nil, nil)
	bc := billing.New(dead.URL, "kunci-billing", nil)
	fresh.SetBilling(bc)

	cust, known := fresh.resolveCustomer(ctx, bc, waChat{deviceID: dev.ID, jid: chat.JID})
	if cust == nil || !known {
		t.Fatal("a billing outage demoted a verified customer back to a stranger")
	}
	if p := cust.Primary(); p.CustomerID != "PLG-007" || p.Name != "Budi Santoso" || p.Package != "Home 20Mbps" {
		t.Errorf("stored identity came back incomplete: %+v", p)
	}
	if !strings.Contains(customerBlock(cust, known), "JANGAN meminta ID pelanggan") {
		t.Error("the stored identity did not produce the no-verification instructions")
	}
}

func TestBillingSayingUnknownClearsTheStoredLink(t *testing.T) {
	model := &stubModel{script: func(round int, body map[string]any) string { return textReply("Baik.") }}
	bill := &billingStub{customer: knownCustomer}
	eng, _, dev, chat := toolFixture(t, model, bill)

	ctx := context.Background()
	eng.HandleIncoming(ctx, dev, chat, incoming(chat, dev, "C5a", "halo"))
	if _, err := eng.db.CustomerLinkByPhone(ctx, "628111222"); err != nil {
		t.Fatalf("precondition: link should exist, got %v", err)
	}

	// The account is closed in billing. That is the one authoritative "not a
	// customer" there is, so the binding must go.
	bill.mu.Lock()
	bill.customer = ""
	bill.mu.Unlock()
	eng.forgetCustomers()

	eng.HandleIncoming(ctx, dev, chat, incoming(chat, dev, "C5b", "halo lagi"))

	if _, err := eng.db.CustomerLinkByPhone(ctx, "628111222"); !errors.Is(err, store.ErrNotFound) {
		t.Errorf("link survived billing saying the number is unknown: %v", err)
	}
	if system := systemOf(t, model, 1); !strings.Contains(system, unknownCustomerPrompt) {
		t.Errorf("an unknown number was still treated as verified:\n%s", system)
	}
}

func TestToolCallNamesTheSenderAndFillsTheCustomer(t *testing.T) {
	model := &stubModel{script: func(round int, body map[string]any) string {
		if round == 1 {
			// The model calls the tool with nothing at all, exactly as it
			// should: it was told never to ask the customer for an id.
			return toolCallReply("call_1", "get_customer", `{}`)
		}
		return textReply("Tagihan Anda sudah saya cek ya.")
	}}
	bill := &billingStub{customer: knownCustomer}
	eng, sender, dev, chat := toolFixture(t, model, bill)

	eng.HandleIncoming(context.Background(), dev, chat, incoming(chat, dev, "C6", "tagihan saya?"))

	if sender.count() != 1 {
		t.Fatalf("expected one reply, got %d", sender.count())
	}
	if args := bill.lastArgs(); !strings.Contains(args, "PLG-007") {
		t.Errorf("the known customer id was not filled in: %s", args)
	}
}

func TestCustomerBinder(t *testing.T) {
	one := &billing.Lookup{Count: 1, Verified: true, Customers: []billing.Customer{
		{CustomerID: "PLG-007", Name: "Budi", WhatsApp: "628111222"}}}
	tools := []ai.Tool{
		{Function: ai.ToolFunction{Name: "get_customer",
			Parameters: json.RawMessage(`{"type":"object","properties":{"customer_id":{"type":"string"}}}`)}},
		{Function: ai.ToolFunction{Name: "tagihan_saya",
			Parameters: json.RawMessage(`{"type":"object","properties":{"whatsapp":{"type":"string"},"status":{"type":"string"}}}`)}},
		{Function: ai.ToolFunction{Name: "list_packages",
			Parameters: json.RawMessage(`{"type":"object","properties":{"id":{"type":"integer"}}}`)}},
	}
	b := newCustomerBinder(tools, one, "628111222", nil)

	cases := []struct {
		name, tool, in, want string
	}{
		{"fills a missing id", "get_customer", `{}`, `{"customer_id":"PLG-007"}`},
		{"fills an empty id", "get_customer", `{"customer_id":""}`, `{"customer_id":"PLG-007"}`},
		{"keeps unrelated arguments", "tagihan_saya", `{"status":"unpaid"}`,
			`{"status":"unpaid","whatsapp":"628111222"}`},
		{"never touches a tool it was not given", "stats_tickets", `{"customer_id":"PLG-999"}`,
			`{"customer_id":"PLG-999"}`},
		{"never rewrites a non-identity field", "list_packages", `{"id":3}`, `{"id":3}`},
		{"passes unparseable arguments through", "get_customer", `not json`, `not json`},
		// Billing refuses another customer's account itself, with a message
		// that tells the model what went wrong. Rewriting the argument here
		// would hide that, and would break a sender choosing their own second
		// service.
		{"leaves a choice the model made", "get_customer", `{"customer_id":"PLG-999"}`,
			`{"customer_id":"PLG-999"}`},
	}
	for _, tc := range cases {
		t.Run(tc.name, func(t *testing.T) {
			got := string(b.bind(tc.tool, json.RawMessage(tc.in)))
			if !sameJSONOrText(got, tc.want) {
				t.Errorf("bind(%s, %s) = %s, want %s", tc.tool, tc.in, got, tc.want)
			}
		})
	}

	// With two services there is a real choice to make, so the id is left for
	// the model to ask about rather than guessed.
	two := &billing.Lookup{Count: 2, Verified: true, Customers: []billing.Customer{
		{CustomerID: "PLG-007", Name: "Budi"}, {CustomerID: "PLG-900", Name: "Budi Kantor"}}}
	multi := newCustomerBinder(tools, two, "628111222", nil)
	if got := string(multi.bind("get_customer", json.RawMessage(`{}`))); got != `{}` {
		t.Errorf("with several services the id must not be guessed, got %s", got)
	}

	// The verification tool carries what the customer typed; pinning it would
	// make verification impossible.
	withVerify := append(append([]ai.Tool(nil), tools...), verifyTool)
	vb := newCustomerBinder(withVerify, one, "628111222", nil)
	if got := string(vb.bind(verifyToolName, json.RawMessage(`{"customer_id":"PLG-900","kode":"1234"}`))); !strings.Contains(got, "PLG-900") {
		t.Errorf("the verification call was rewritten: %s", got)
	}

	// With nobody verified there is nothing to pin to, and the binder must be
	// a no-op rather than a surprise.
	if nilBinder := newCustomerBinder(tools, nil, "628111222", nil); nilBinder != nil {
		t.Error("a binder was built without a verified customer")
	}
	var none *customerBinder
	if got := string(none.bind("get_customer", json.RawMessage(`{"a":1}`))); got != `{"a":1}` {
		t.Errorf("nil binder changed the arguments: %s", got)
	}
}

// sameJSONOrText compares two tool argument strings, ignoring key order when
// both sides are JSON objects.
func sameJSONOrText(a, b string) bool {
	var ma, mb map[string]any
	if json.Unmarshal([]byte(a), &ma) == nil && json.Unmarshal([]byte(b), &mb) == nil {
		return len(ma) == len(mb) && jsonEqual(ma, mb)
	}
	return a == b
}

func jsonEqual(a, b map[string]any) bool {
	ra, _ := json.Marshal(a)
	rb, _ := json.Marshal(b)
	return string(ra) == string(rb)
}

// gatewayStub mimics the real MyPandawa gateway closely enough to prove the
// four things a customer asks about end to end: tagihan, status layanan, link
// pembayaran, and tiket.
type gatewayStub struct {
	mu       sync.Mutex
	senders  []string // X-Pengirim of every execute call
	executed []string
	known    bool // is the sender a registered customer?
	verified bool // did they pass the identity check?
	lookups  int  // how many times a number was looked up
	// verifyBodies records what was sent to pelanggan/verifikasi.
	verifyBodies []map[string]string
}

func (g *gatewayStub) handler(t *testing.T) http.HandlerFunc {
	t.Helper()
	return func(w http.ResponseWriter, r *http.Request) {
		w.Header().Set("Content-Type", "application/json")
		switch r.URL.Path {
		case "/api/integrasi/tools":
			_, _ = io.WriteString(w, `{"tools":[
				{"type":"function","function":{"name":"get_customer","description":"Detail pelanggan pengirim. Panggil tanpa argumen.","parameters":{"type":"object","properties":{"customer_id":{"type":"string"}}}}},
				{"type":"function","function":{"name":"tagihan_saya","description":"Tunggakan pengirim","parameters":{"type":"object","properties":{}}}},
				{"type":"function","function":{"name":"link_pembayaran","description":"Link bayar","parameters":{"type":"object","properties":{"invoice_number":{"type":"string"}}}}},
				{"type":"function","function":{"name":"riwayat_pembayaran","description":"Invoice lunas","parameters":{"type":"object","properties":{"limit":{"type":"integer"}}}}},
				{"type":"function","function":{"name":"tiket_saya","description":"Tiket pengirim","parameters":{"type":"object","properties":{}}}},
				{"type":"function","function":{"name":"list_packages","description":"Paket","parameters":{"type":"object","properties":{}}}},
				{"type":"function","function":{"name":"search_customers","description":"Cari pelanggan mana pun","parameters":{"type":"object"}}},
				{"type":"function","function":{"name":"run_sql","description":"SQL","parameters":{"type":"object"}}}
			]}`)
		case "/api/integrasi/pelanggan/cari":
			g.mu.Lock()
			g.lookups++
			known := g.known || g.verified
			g.mu.Unlock()
			if !known {
				_, _ = io.WriteString(w, `{"ok":true,"whatsapp":"628111222","count":0,"terverifikasi":false,"pelanggan":[],"message":"Nomor tidak terdaftar."}`)
				return
			}
			_, _ = io.WriteString(w, knownCustomer)
		case "/api/integrasi/petugas/cari":
			// These are customer tests: the sender is never staff.
			_, _ = io.WriteString(w, `{"ditemukan":false}`)
		case "/api/integrasi/pelanggan/verifikasi":
			body, _ := io.ReadAll(r.Body)
			var in map[string]string
			_ = json.Unmarshal(body, &in)
			g.mu.Lock()
			g.verifyBodies = append(g.verifyBodies, in)
			g.mu.Unlock()
			// Either identifier on its own is enough, which is what the real
			// gateway does unless strict mode is switched on.
			if in["customer_id"] != "PLG-007" && in["nomor"] != "628555444333" {
				w.WriteHeader(http.StatusUnprocessableEntity)
				_, _ = io.WriteString(w, `{"ok":false,"kode":"tidak_cocok","sisa_percobaan":4,"message":"ID pelanggan atau nomor tersebut tidak terdaftar."}`)
				return
			}
			g.mu.Lock()
			g.verified = true
			g.mu.Unlock()
			_, _ = io.WriteString(w, `{"ok":true,"count":1,"pelanggan":[{"company":"a","customer_id":"PLG-007","name":"Budi Santoso","verifikasi":"id_pelanggan"}],"berlaku_sampai":"2026-10-24 10:00:00","message":"Verifikasi berhasil."}`)
		case "/api/integrasi/tools/execute":
			body, _ := io.ReadAll(r.Body)
			var req struct {
				Name string `json:"name"`
			}
			_ = json.Unmarshal(body, &req)
			g.mu.Lock()
			g.executed = append(g.executed, req.Name)
			g.senders = append(g.senders, r.Header.Get("X-Pengirim"))
			known := g.known || g.verified
			g.mu.Unlock()
			if !known {
				w.WriteHeader(http.StatusForbidden)
				_, _ = io.WriteString(w, `{"ok":false,"kode":"belum_terverifikasi","message":"Nomor pengirim tidak terdaftar sebagai pelanggan."}`)
				return
			}
			switch req.Name {
			case "tagihan_saya":
				_, _ = io.WriteString(w, `{"ok":true,"name":"tagihan_saya","result":{"total_tunggakan":250000,"total_tunggakan_text":"Rp 250.000","jumlah_belum_lunas":2,"invoices":[{"nomor_invoice":"INV-2608-0012","periode":"Agustus 2026","jatuh_tempo":"10/08/2026","sisa_text":"Rp 150.000","link_pembayaran":"https://billing.test/inv/Ab12/pay"}]}}`)
			case "link_pembayaran":
				_, _ = io.WriteString(w, `{"ok":true,"name":"link_pembayaran","result":{"nomor_invoice":"INV-2608-0012","sisa_text":"Rp 150.000","link_pembayaran":"https://billing.test/inv/Ab12/pay"}}`)
			case "get_customer":
				_, _ = io.WriteString(w, `{"ok":true,"name":"get_customer","result":{"customer_id":"PLG-007","name":"Budi Santoso","status":"active","service_status":"isolir","package":"Home 20Mbps"}}`)
			case "tiket_saya":
				_, _ = io.WriteString(w, `{"ok":true,"name":"tiket_saya","result":{"tiket":[{"nomor":"TKT-0091","tipe":"Gangguan koneksi","status":"in_progress","dibuat":"21/10/2026","catatan":"Teknisi dijadwalkan besok"}]}}`)
			default:
				_, _ = io.WriteString(w, `{"ok":true,"name":"`+req.Name+`","result":{}}`)
			}
		default:
			t.Errorf("unexpected gateway path %q", r.URL.Path)
			w.WriteHeader(http.StatusNotFound)
		}
	}
}

func (g *gatewayStub) lookupCount() int {
	g.mu.Lock()
	defer g.mu.Unlock()
	return g.lookups
}

func (g *gatewayStub) ran() []string {
	g.mu.Lock()
	defer g.mu.Unlock()
	return append([]string(nil), g.executed...)
}

// gatewayFixture wires the pipeline to a scripted model and the gateway stub.
func gatewayFixture(t *testing.T, model *stubModel, gw *gatewayStub) (*Engine, *fakeSender, *store.Device, *store.Chat) {
	t.Helper()
	eng, sender, dev, chat := toolFixture(t, model, nil)
	srv := httptest.NewServer(gw.handler(t))
	t.Cleanup(srv.Close)
	eng.SetBilling(billing.New(srv.URL, "kunci-billing", nil))
	return eng, sender, dev, chat
}

func TestCustomerAsksTheFourThings(t *testing.T) {
	cases := []struct {
		name, question, tool, reply string
		want                        []string
	}{
		{"tagihan", "tagihan saya berapa ya?", "tagihan_saya",
			"Tagihan Anda Rp 250.000, dua invoice belum lunas. Yang paling lama jatuh tempo 10 Agustus 2026.",
			[]string{"250.000"}},
		{"status layanan", "internet saya mati, kenapa ya?", "get_customer",
			"Layanan Anda sedang terisolir karena tagihan belum lunas. Setelah pembayaran masuk, koneksi aktif kembali otomatis.",
			[]string{"terisolir"}},
		{"link pembayaran", "minta link pembayaran dong", "link_pembayaran",
			"Silakan bayar lewat tautan ini: https://billing.test/inv/Ab12/pay senilai Rp 150.000.",
			[]string{"https://billing.test/inv/Ab12/pay"}},
		{"tiket", "tiket gangguan saya sudah diproses belum?", "tiket_saya",
			"Tiket TKT-0091 sedang dikerjakan, teknisi dijadwalkan besok.",
			[]string{"TKT-0091"}},
	}
	for _, tc := range cases {
		t.Run(tc.name, func(t *testing.T) {
			model := &stubModel{}
			model.script = func(round int, body map[string]any) string {
				if round == 1 {
					return toolCallReply("call_1", tc.tool, `{}`)
				}
				return textReply(tc.reply)
			}
			gw := &gatewayStub{known: true}
			eng, sender, dev, chat := gatewayFixture(t, model, gw)

			eng.HandleIncoming(context.Background(), dev, chat, incoming(chat, dev, "Q-"+tc.name, tc.question))

			if sender.count() != 1 {
				t.Fatalf("expected one reply, got %d", sender.count())
			}
			text, _ := sender.last()
			for _, want := range tc.want {
				if !strings.Contains(text, want) {
					t.Errorf("the live answer never reached the customer (%q): %q", want, text)
				}
			}
			if got := gw.ran(); len(got) != 1 || got[0] != tc.tool {
				t.Fatalf("tools executed = %v, want [%s]", got, tc.tool)
			}
			gw.mu.Lock()
			from := gw.senders[0]
			gw.mu.Unlock()
			if from != "628111222" {
				t.Errorf("the tool ran for %q, not for the number that is chatting", from)
			}
			// The prompt must advertise exactly the four capabilities.
			system := systemOf(t, model, 0)
			for _, want := range []string{"Tagihan:", "Pembayaran:", "Status layanan:", "Tiket"} {
				if !strings.Contains(system, want) {
					t.Errorf("capability %q missing from the prompt:\n%s", want, system)
				}
			}
		})
	}
}

func TestCompanyWideToolsAreNeverOffered(t *testing.T) {
	model := &stubModel{script: func(round int, body map[string]any) string { return textReply("Halo.") }}
	gw := &gatewayStub{known: true}
	eng, _, dev, chat := gatewayFixture(t, model, gw)

	eng.HandleIncoming(context.Background(), dev, chat, incoming(chat, dev, "C7", "halo"))

	tools, _ := model.body(0)["tools"].([]any)
	if len(tools) == 0 {
		t.Fatal("a verified customer must be offered the account tools")
	}
	for _, raw := range tools {
		name := raw.(map[string]any)["function"].(map[string]any)["name"].(string)
		if name == "search_customers" || name == "run_sql" {
			t.Errorf("tool %q was offered to a customer-facing chat", name)
		}
	}
}

func TestUnregisteredNumberIsVerifiedOnceThenServed(t *testing.T) {
	gw := &gatewayStub{known: false}
	model := &stubModel{}
	model.script = func(round int, body map[string]any) string {
		switch round {
		case 1:
			return textReply("Boleh saya minta ID pelanggan dan 4 digit terakhir nomor WhatsApp yang terdaftar?")
		case 2:
			return toolCallReply("call_v", verifyToolName, `{"customer_id":"PLG-007"}`)
		default:
			return textReply("Terima kasih, sudah terverifikasi. Ada yang bisa saya bantu?")
		}
	}
	eng, sender, dev, chat := gatewayFixture(t, model, gw)
	ctx := context.Background()

	// First message: a stranger. Only the public tools and the identity check
	// may be offered, and no account data may be fetched.
	eng.HandleIncoming(ctx, dev, chat, incoming(chat, dev, "V1", "tagihan saya berapa?"))
	offered := map[string]bool{}
	for _, raw := range model.body(0)["tools"].([]any) {
		offered[raw.(map[string]any)["function"].(map[string]any)["name"].(string)] = true
	}
	if !offered[verifyToolName] {
		t.Error("an unregistered number was not offered a way to identify itself")
	}
	for _, forbidden := range []string{"tagihan_saya", "get_customer", "link_pembayaran", "tiket_saya"} {
		if offered[forbidden] {
			t.Errorf("account tool %q was offered to an unregistered number", forbidden)
		}
	}
	if !strings.Contains(systemOf(t, model, 0), unknownCustomerPrompt) {
		t.Error("the prompt did not say the number is unregistered")
	}

	// Second message: the customer supplies the two values and is verified.
	eng.HandleIncoming(ctx, dev, chat, incoming(chat, dev, "V2", "ID saya PLG-007"))
	if sender.count() != 2 {
		t.Fatalf("expected two replies, got %d", sender.count())
	}
	if _, err := eng.db.CustomerLinkByPhone(ctx, "628111222"); err != nil {
		t.Errorf("a successful verification was not remembered: %v", err)
	}

	// Third message: the identity holds, and the account tools are open.
	eng.HandleIncoming(ctx, dev, chat, incoming(chat, dev, "V3", "tagihan saya berapa?"))
	last := systemOf(t, model, model.rounds()-1)
	if !strings.Contains(last, "JANGAN meminta ID pelanggan") {
		t.Errorf("a verified customer was still treated as a stranger:\n%s", last)
	}
	after := map[string]bool{}
	for _, raw := range model.body(model.rounds() - 1)["tools"].([]any) {
		after[raw.(map[string]any)["function"].(map[string]any)["name"].(string)] = true
	}
	if !after["tagihan_saya"] {
		t.Error("the account tools stayed closed after a successful verification")
	}
}

func TestWrongVerificationCodeIsExplainedNotLeaked(t *testing.T) {
	gw := &gatewayStub{known: false}
	model := &stubModel{}
	model.script = func(round int, body map[string]any) string {
		if round == 1 {
			return toolCallReply("call_v", verifyToolName, `{"customer_id":"SALAH"}`)
		}
		return textReply("Maaf, ID atau 4 digit terakhirnya belum cocok. Boleh dicek lagi?")
	}
	eng, sender, dev, chat := gatewayFixture(t, model, gw)

	eng.HandleIncoming(context.Background(), dev, chat, incoming(chat, dev, "V4", "ID saya 12345 deh"))

	if sender.count() != 1 {
		t.Fatalf("expected one reply, got %d", sender.count())
	}
	msgs := model.body(1)["messages"].([]any)
	result := msgs[len(msgs)-1].(map[string]any)["content"].(string)
	if !strings.Contains(result, "tidak_cocok") || !strings.Contains(result, "sisa_percobaan") {
		t.Errorf("the model was not told why verification failed: %s", result)
	}
	text, _ := sender.last()
	for _, leak := range []string{"tidak_cocok", "{", "}", verifyToolName} {
		if strings.Contains(text, leak) {
			t.Errorf("verification machinery leaked to the customer: %q", text)
		}
	}
	if _, err := eng.db.CustomerLinkByPhone(context.Background(), "628111222"); !errors.Is(err, store.ErrNotFound) {
		t.Error("a failed verification must not create a customer link")
	}
}

func TestGroupChatGetsNoCustomerData(t *testing.T) {
	model := &stubModel{script: func(round int, body map[string]any) string { return textReply("Halo semua.") }}
	gw := &gatewayStub{known: true}
	eng, sender, dev, _ := gatewayFixture(t, model, gw)

	ctx := context.Background()
	group, err := eng.db.EnsureChat(ctx, dev.ID, "628999000@g.us", "Grup Warga", true)
	if err != nil {
		t.Fatal(err)
	}
	eng.HandleIncoming(ctx, dev, group, incoming(group, dev, "G1", "tagihan saya berapa?"))

	if sender.count() != 1 {
		t.Fatalf("expected one reply, got %d", sender.count())
	}
	if _, ok := model.body(0)["tools"]; ok {
		t.Error("billing tools were offered in a group, where any answer is public")
	}
	if got := gw.ran(); len(got) != 0 {
		t.Errorf("customer data was fetched for a group chat: %v", got)
	}
}

func TestUnreachableBillingNeverCallsAnyoneUnregistered(t *testing.T) {
	model := &stubModel{script: func(round int, body map[string]any) string {
		return textReply("Baik, saya bantu ya.")
	}}
	dead := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {}))
	dead.Close()

	eng, sender, dev, chat := toolFixture(t, model, nil)
	eng.SetBilling(billing.New(dead.URL, "kunci-billing", nil))

	eng.HandleIncoming(context.Background(), dev, chat, incoming(chat, dev, "U1", "tagihan saya berapa?"))

	if sender.count() != 1 {
		t.Fatalf("expected one reply, got %d", sender.count())
	}
	system := systemOf(t, model, 0)
	if strings.Contains(system, unknownCustomerPrompt) {
		t.Errorf("an unreachable billing was reported as 'not a customer':\n%s", system)
	}
	if !strings.Contains(system, undeterminedCustomerPrompt) {
		t.Errorf("the prompt did not say the data could not be checked:\n%s", system)
	}
	if _, ok := model.body(0)["tools"]; ok {
		t.Error("tools were offered although billing is unreachable")
	}
}

func TestStrangerIsAskedForOneIdentifierOnly(t *testing.T) {
	gw := &gatewayStub{known: false}
	model := &stubModel{}
	model.script = func(round int, body map[string]any) string {
		if round == 1 {
			// Only the registered phone number — no customer id, no code.
			return toolCallReply("call_v", verifyToolName, `{"nomor":"0855 5444 333"}`)
		}
		return textReply("Terima kasih Pak Budi, nomor Anda sudah dikenali.")
	}
	eng, sender, dev, chat := gatewayFixture(t, model, gw)
	ctx := context.Background()

	// The prompt must ask for one thing, and must not demand a second.
	eng.HandleIncoming(ctx, dev, chat, incoming(chat, dev, "S1", "nomor HP saya yang terdaftar 085554 44333"))

	if sender.count() != 1 {
		t.Fatalf("expected one reply, got %d", sender.count())
	}
	system := systemOf(t, model, 0)
	for _, want := range []string{"SATU hal saja", "ATAU nomor HP"} {
		if !strings.Contains(system, want) {
			t.Errorf("the prompt did not ask for a single identifier (%q):\n%s", want, system)
		}
	}

	gw.mu.Lock()
	bodies := append([]map[string]string(nil), gw.verifyBodies...)
	gw.mu.Unlock()
	if len(bodies) != 1 {
		t.Fatalf("verification attempts = %d, want 1", len(bodies))
	}
	if bodies[0]["nomor"] != "628555444333" {
		t.Errorf("the registered number was not normalised before sending: %#v", bodies[0])
	}
	if bodies[0]["customer_id"] != "" || bodies[0]["kode"] != "" {
		t.Errorf("the customer was made to supply more than one thing: %#v", bodies[0])
	}
	if _, err := eng.db.CustomerLinkByPhone(ctx, "628111222"); err != nil {
		t.Errorf("verifying by phone number alone was not remembered: %v", err)
	}

	// And the next message is served without any identity question.
	eng.HandleIncoming(ctx, dev, chat, incoming(chat, dev, "S2", "tagihan saya berapa?"))
	last := systemOf(t, model, model.rounds()-1)
	if !strings.Contains(last, "JANGAN meminta ID pelanggan") {
		t.Errorf("a verified customer was asked to identify themselves again:\n%s", last)
	}
}

func TestStrictModeAsksForTheCodeInPlainWords(t *testing.T) {
	// A gateway configured to want the id plus four digits answers 422 with a
	// message full of field names. The customer must never see that.
	srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		w.Header().Set("Content-Type", "application/json")
		switch r.URL.Path {
		case "/api/integrasi/tools":
			_, _ = io.WriteString(w, `{"tools":[{"type":"function","function":{"name":"list_packages","description":"Paket","parameters":{"type":"object","properties":{}}}}]}`)
		case "/api/integrasi/pelanggan/cari":
			_, _ = io.WriteString(w, `{"ok":true,"count":0,"terverifikasi":false,"pelanggan":[]}`)
		case "/api/integrasi/petugas/cari":
			_, _ = io.WriteString(w, `{"ditemukan":false}`)
		case "/api/integrasi/pelanggan/verifikasi":
			w.WriteHeader(http.StatusUnprocessableEntity)
			_, _ = io.WriteString(w, `{"ok":false,"message":"Isi 'customer_id' dan 'kode' (4 digit terakhir nomor WhatsApp yang terdaftar)."}`)
		default:
			t.Errorf("unexpected path %q", r.URL.Path)
		}
	}))
	defer srv.Close()

	model := &stubModel{}
	model.script = func(round int, body map[string]any) string {
		if round == 1 {
			return toolCallReply("call_v", verifyToolName, `{"nomor":"628555444333"}`)
		}
		return textReply("Untuk keamanan, boleh sebutkan ID pelanggan dan 4 digit terakhir nomor yang terdaftar?")
	}
	eng, sender, dev, chat := toolFixture(t, model, nil)
	eng.SetBilling(billing.New(srv.URL, "kunci-billing", nil))

	eng.HandleIncoming(context.Background(), dev, chat, incoming(chat, dev, "S3", "nomor saya 628555444333"))

	msgs := model.body(1)["messages"].([]any)
	result := msgs[len(msgs)-1].(map[string]any)["content"].(string)
	if !strings.Contains(result, "4 digit terakhir") {
		t.Errorf("the model was not told what to ask for next: %s", result)
	}
	if strings.Contains(result, "customer_id") {
		t.Errorf("a request field name was handed to the model: %s", result)
	}
	text, _ := sender.last()
	if strings.Contains(text, "customer_id") || strings.Contains(text, "{") {
		t.Errorf("machinery leaked to the customer: %q", text)
	}
}

// lidSender is a sender that also knows the number behind a hidden address.
type lidSender struct {
	fakeSender
	phones map[string]string
}

func (s *lidSender) PhoneForJID(ctx context.Context, deviceID, jid string) string {
	return s.phones[jid]
}

func TestHiddenAddressIsResolvedBeforeAskingBilling(t *testing.T) {
	model := &stubModel{script: func(round int, body map[string]any) string { return textReply("Baik.") }}
	gw := &gatewayStub{known: true}
	eng, _, dev, _ := gatewayFixture(t, model, gw)

	ctx := context.Background()
	// A chat addressed the way WhatsApp increasingly does it: no phone number
	// anywhere in the JID.
	hidden, err := eng.db.EnsureChat(ctx, dev.ID, "144315498123305@lid", "Budi", false)
	if err != nil {
		t.Fatal(err)
	}

	// Without a resolver the bot must not invent a number from the LID.
	if got := eng.phoneOf(ctx, waChat{deviceID: dev.ID, jid: hidden.JID}); got != "" {
		t.Errorf("a LID was turned into the phone number %q", got)
	}

	// With one, the real number is what billing is asked about.
	eng.sender = &lidSender{phones: map[string]string{hidden.JID: "628111222"}}
	if got := eng.phoneOf(ctx, waChat{deviceID: dev.ID, jid: hidden.JID}); got != "628111222" {
		t.Fatalf("phoneOf = %q, want the resolved number", got)
	}
	cust, known := eng.resolveCustomer(ctx, eng.Billing(), waChat{deviceID: dev.ID, jid: hidden.JID})
	if !known || cust.Count != 1 || cust.Primary().CustomerID != "PLG-007" {
		t.Fatalf("the customer behind a hidden address was not found: %+v (known=%v)", cust, known)
	}
}

func TestUnresolvedHiddenAddressNeverReachesBilling(t *testing.T) {
	model := &stubModel{script: func(round int, body map[string]any) string { return textReply("Baik.") }}
	gw := &gatewayStub{known: true}
	eng, _, dev, _ := gatewayFixture(t, model, gw)

	ctx := context.Background()
	hidden, err := eng.db.EnsureChat(ctx, dev.ID, "216217277223067@lid", "Tanpa Nomor", false)
	if err != nil {
		t.Fatal(err)
	}
	cust, known := eng.resolveCustomer(ctx, eng.Billing(), waChat{deviceID: dev.ID, jid: hidden.JID})
	if known || cust != nil {
		t.Errorf("an unmapped hidden address was resolved anyway: %+v", cust)
	}
	if n := gw.lookupCount(); n != 0 {
		t.Errorf("billing was asked about a fabricated number %d times", n)
	}
}

// The capability list is built from the tools billing really offers, so the
// bot never promises an answer it has no way to fetch. A gateway without the
// connection tool must not advertise it.
func TestConnectionCapabilityFollowsTheTool(t *testing.T) {
	withTool := []ai.Tool{
		{Function: ai.ToolFunction{Name: "status_koneksi_saya"}},
		{Function: ai.ToolFunction{Name: "tagihan_saya"}},
	}
	got := intentPrompt(withTool)
	if !strings.Contains(got, "Koneksi:") {
		t.Errorf("the connection capability was not announced:\n%s", got)
	}
	if !strings.Contains(got, "Tagihan:") {
		t.Errorf("an existing capability went missing:\n%s", got)
	}

	without := []ai.Tool{{Function: ai.ToolFunction{Name: "tagihan_saya"}}}
	if got := intentPrompt(without); strings.Contains(got, "Koneksi:") {
		t.Errorf("a capability billing does not offer was promised anyway:\n%s", got)
	}
}

// One person often holds several subscriptions on different numbers — a house
// and a shop, or a line taken out for a relative. Before this, a customer whose
// number billing already knew was never offered the identity tool, so the bot
// could only ever serve the one account their number happened to be registered
// to: a recognised customer was worse off than a stranger.
func TestKnownCustomerCanProveASecondSubscription(t *testing.T) {
	gw := &gatewayStub{known: true}
	model := &stubModel{}
	model.script = func(round int, body map[string]any) string {
		if round == 1 {
			return toolCallReply("call_v", verifyToolName, `{"customer_id":"PLG-007"}`)
		}
		return textReply("Sudah saya cek, kedua langganan Anda aman.")
	}
	eng, sender, dev, chat := gatewayFixture(t, model, gw)

	eng.HandleIncoming(context.Background(), dev, chat,
		incoming(chat, dev, "M1", "saya juga punya langganan di toko, ID-nya PLG-007"))

	if sender.count() != 1 {
		t.Fatalf("replies = %d, want 1", sender.count())
	}

	// The identity tool must be on offer even though the number is known.
	offered := map[string]bool{}
	for _, raw := range model.body(0)["tools"].([]any) {
		offered[raw.(map[string]any)["function"].(map[string]any)["name"].(string)] = true
	}
	if !offered[verifyToolName] {
		t.Fatalf("a known customer was not offered a way to prove a second account: %v", offered)
	}
	if !offered["tagihan_saya"] {
		t.Errorf("the account tools were withdrawn from a known customer: %v", offered)
	}

	// And the prompt tells the model what to do with an id that is not theirs.
	system := systemOf(t, model, 0)
	if !strings.Contains(system, "jangan menuduh") {
		t.Errorf("the prompt does not cover a customer naming another account:\n%s", system)
	}

	gw.mu.Lock()
	bodies := append([]map[string]string(nil), gw.verifyBodies...)
	gw.mu.Unlock()
	if len(bodies) != 1 || bodies[0]["customer_id"] != "PLG-007" {
		t.Fatalf("verification attempts = %#v", bodies)
	}
}

// Billing refuses an account the sender has not proven. That refusal must read
// as "prove it then", not as a dead end.
func TestNotYoursRefusalPointsAtVerification(t *testing.T) {
	srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		w.Header().Set("Content-Type", "application/json")
		w.WriteHeader(http.StatusForbidden)
		_, _ = io.WriteString(w, `{"ok":false,"kode":"bukan_milik_pengirim",
			"message":"ID pelanggan 'PLG-900' bukan milik nomor pengirim. Layanan milik pengirim: PLG-007."}`)
	}))
	defer srv.Close()

	c := billing.New(srv.URL, "k", nil)
	out, err := c.Execute(context.Background(), "628111222", "get_customer",
		json.RawMessage(`{"customer_id":"PLG-900"}`))
	if err != nil {
		t.Fatalf("a refusal is an answer, not a fault: %v", err)
	}
	var got map[string]string
	if err := json.Unmarshal(out, &got); err != nil {
		t.Fatal(err)
	}
	if got["kode"] != billing.KodeNotOwned {
		t.Fatalf("result = %s", out)
	}
	if !strings.Contains(got["lanjutkan"], "verifikasi_pelanggan") {
		t.Errorf("the model was not told it can offer to verify the account: %s", out)
	}
}
