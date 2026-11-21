package billing

import (
	"context"
	"encoding/json"
	"io"
	"net/http"
	"net/http/httptest"
	"strings"
	"sync/atomic"
	"testing"
	"time"
	"unicode/utf8"
)

func newTestClient(t *testing.T, h http.HandlerFunc) (*Client, *httptest.Server) {
	t.Helper()
	srv := httptest.NewServer(h)
	t.Cleanup(srv.Close)
	return New(srv.URL+"/", "rahasia", nil), srv
}

func TestToolsFiltersDeniedTools(t *testing.T) {
	c, _ := newTestClient(t, func(w http.ResponseWriter, r *http.Request) {
		if r.URL.Path != "/api/integrasi/tools" {
			t.Errorf("path = %q", r.URL.Path)
		}
		if r.Header.Get("X-Service-Key") != "rahasia" {
			t.Errorf("service key header missing: %q", r.Header.Get("X-Service-Key"))
		}
		_, _ = w.Write([]byte(`{"tools":[
			{"type":"function","function":{"name":"get_customer","description":"Detail pelanggan","parameters":{"type":"object","properties":{"customer_id":{"type":"string"}}}}},
			{"type":"function","function":{"name":"run_sql","description":"Jalankan SQL","parameters":{"type":"object"}}},
			{"type":"function","function":{"name":"olt_send_cli","description":"Kirim perintah OLT","parameters":{"type":"object"}}},
			{"type":"function","function":{"name":"tagihan_saya","description":"Tunggakan pelanggan","parameters":{"type":"object"}}}
		]}`))
	})

	tools, err := c.Tools(context.Background())
	if err != nil {
		t.Fatal(err)
	}
	if len(tools) != 2 {
		t.Fatalf("got %d tools, want only the two allowed ones: %#v", len(tools), tools)
	}
	for _, tool := range tools {
		if tool.Type != "function" {
			t.Errorf("tool type = %q", tool.Type)
		}
		if !AllowedTool(tool.Function.Name) {
			t.Errorf("denied tool %q survived the filter", tool.Function.Name)
		}
	}
	if tools[0].Function.Name != "get_customer" || tools[1].Function.Name != "tagihan_saya" {
		t.Errorf("unexpected catalogue: %q %q", tools[0].Function.Name, tools[1].Function.Name)
	}
	var schema map[string]any
	if err := json.Unmarshal(tools[0].Function.Parameters, &schema); err != nil {
		t.Fatalf("parameters schema mangled: %v", err)
	}
	if schema["type"] != "object" {
		t.Errorf("schema = %#v", schema)
	}
}

func TestToolsAcceptsBareArray(t *testing.T) {
	c, _ := newTestClient(t, func(w http.ResponseWriter, r *http.Request) {
		_, _ = w.Write([]byte(`[{"name":"list_packages","description":"Daftar paket"},{"name":"search_code"}]`))
	})
	tools, err := c.Tools(context.Background())
	if err != nil {
		t.Fatal(err)
	}
	if len(tools) != 1 || tools[0].Function.Name != "list_packages" {
		t.Fatalf("tools = %#v", tools)
	}
	if !json.Valid(tools[0].Function.Parameters) {
		t.Error("a tool without a schema must still get a valid empty one")
	}
}

func TestExecuteRefusesDeniedToolWithoutRequest(t *testing.T) {
	var hits int32
	c, _ := newTestClient(t, func(w http.ResponseWriter, r *http.Request) {
		atomic.AddInt32(&hits, 1)
		_, _ = w.Write([]byte(`{"ok":true}`))
	})

	for _, name := range []string{"run_sql", "read_code_file", "olt_register_ont", "generate_chart", "tidak_ada"} {
		out, err := c.Execute(context.Background(), "628111", name, json.RawMessage(`{"q":"select 1"}`))
		if err == nil {
			t.Errorf("%s: expected refusal, got %s", name, out)
		}
		if out != nil {
			t.Errorf("%s: a refused tool must return no payload", name)
		}
	}
	if n := atomic.LoadInt32(&hits); n != 0 {
		t.Fatalf("the billing server was contacted %d times for denied tools", n)
	}
}

func TestExecuteSendsNameAndArguments(t *testing.T) {
	var body map[string]any
	c, _ := newTestClient(t, func(w http.ResponseWriter, r *http.Request) {
		if r.Method != http.MethodPost || r.URL.Path != "/api/integrasi/tools/execute" {
			t.Errorf("%s %s", r.Method, r.URL.Path)
		}
		b, _ := io.ReadAll(r.Body)
		_ = json.Unmarshal(b, &body)
		_, _ = w.Write([]byte(`{"ok":true,"result":{"total":150000}}`))
	})

	out, err := c.Execute(context.Background(), "628111", "tagihan_saya", json.RawMessage(`{"customer_id":"PLG-1"}`))
	if err != nil {
		t.Fatal(err)
	}
	if !strings.Contains(string(out), "150000") {
		t.Errorf("result = %s", out)
	}
	if body["name"] != "tagihan_saya" {
		t.Errorf("name = %v", body["name"])
	}
	args, ok := body["arguments"].(map[string]any)
	if !ok || args["customer_id"] != "PLG-1" {
		t.Errorf("arguments = %#v", body["arguments"])
	}
}

func TestExecuteTruncatesLongResult(t *testing.T) {
	c, _ := newTestClient(t, func(w http.ResponseWriter, r *http.Request) {
		// A far-too-chatty tool: ~40k characters of valid JSON.
		_, _ = w.Write([]byte(`{"rows":"` + strings.Repeat("pelanggan ", 4000) + `"}`))
	})

	out, err := c.Execute(context.Background(), "628111", "get_customer", nil)
	if err != nil {
		t.Fatal(err)
	}
	if !json.Valid(out) {
		t.Fatalf("a truncated result must stay valid JSON: %.200s", out)
	}
	var got struct {
		Truncated bool   `json:"truncated"`
		Note      string `json:"note"`
		Partial   string `json:"partial"`
	}
	if err := json.Unmarshal(out, &got); err != nil {
		t.Fatal(err)
	}
	if !got.Truncated || !strings.Contains(got.Note, "dipotong") {
		t.Errorf("missing truncation marker: %+v", got)
	}
	if n := utf8.RuneCountInString(got.Partial); n != MaxResultChars {
		t.Errorf("kept %d characters, want %d", n, MaxResultChars)
	}
}

func TestExecuteTruncatesOnRuneBoundary(t *testing.T) {
	// Multi-byte payload: a naive byte slice would cut a rune in half.
	c, _ := newTestClient(t, func(w http.ResponseWriter, r *http.Request) {
		_, _ = w.Write([]byte(`{"catatan":"` + strings.Repeat("é", 9000) + `"}`))
	})
	out, err := c.Execute(context.Background(), "628111", "tagihan_saya", nil)
	if err != nil {
		t.Fatal(err)
	}
	if !utf8.Valid(out) {
		t.Fatal("truncation produced invalid UTF-8")
	}
	var got struct {
		Partial string `json:"partial"`
	}
	if err := json.Unmarshal(out, &got); err != nil {
		t.Fatal(err)
	}
	if !utf8.ValidString(got.Partial) {
		t.Fatal("partial payload was cut mid-rune")
	}
}

func TestFindCustomer(t *testing.T) {
	var sent map[string]string
	c, _ := newTestClient(t, func(w http.ResponseWriter, r *http.Request) {
		if r.URL.Path != "/api/integrasi/pelanggan/cari" {
			t.Errorf("path = %q", r.URL.Path)
		}
		b, _ := io.ReadAll(r.Body)
		_ = json.Unmarshal(b, &sent)
		_, _ = w.Write([]byte(`{"customer":{"id":7,"customer_id":"PLG-007","name":"Budi","whatsapp":"628111",
			"status":"active","service_status":"aktif","package":"Home 20Mbps","address":"Jl. Melati 3"}}`))
	})

	cust, err := c.FindCustomer(context.Background(), "08111@s.whatsapp.net")
	if err != nil {
		t.Fatal(err)
	}
	if cust == nil {
		t.Fatal("expected a customer")
	}
	if cust.ID != 7 || cust.CustomerID != "PLG-007" || cust.Name != "Budi" || cust.ServiceStatus != "aktif" {
		t.Errorf("customer = %+v", cust)
	}
	if sent["whatsapp"] != "628111" {
		t.Errorf("phone was not normalised before sending: %q", sent["whatsapp"])
	}
	if s := cust.Summary(); !strings.Contains(s, "Budi") || !strings.Contains(s, "Home 20Mbps") {
		t.Errorf("summary = %q", s)
	}
}

func TestLookup404IsAMisconfigurationNotAnEmptyAnswer(t *testing.T) {
	// The gateway answers an unmatched number with 200 and count 0. A 404 means
	// the base URL is wrong or the route moved — and if that were read as
	// "nobody owns this number", every customer would silently become a
	// stranger and their stored binding would be deleted.
	var hits int32
	c, _ := newTestClient(t, func(w http.ResponseWriter, r *http.Request) {
		atomic.AddInt32(&hits, 1)
		w.WriteHeader(http.StatusNotFound)
		_, _ = w.Write([]byte(`{"message":"Tidak ditemukan"}`))
	})

	if _, err := c.FindCustomer(context.Background(), "628999"); err == nil {
		t.Fatal("a 404 must surface as an error, not as an empty lookup")
	}
	if n := atomic.LoadInt32(&hits); n != 1 {
		t.Errorf("a 404 must not be retried, got %d requests", n)
	}
}

func TestLookupUnusableNumberIsAnEmptyAnswer(t *testing.T) {
	// Billing rejects a number that is too short or too long. Nobody can own
	// an unusable number, so that is an answer, not a fault.
	c, _ := newTestClient(t, func(w http.ResponseWriter, r *http.Request) {
		w.WriteHeader(http.StatusUnprocessableEntity)
		_, _ = w.Write([]byte(`{"ok":false,"message":"Nomor WhatsApp tidak valid."}`))
	})
	res, err := c.Lookup(context.Background(), "62123")
	if err != nil {
		t.Fatalf("an unusable number must not look like an outage: %v", err)
	}
	if res.Count != 0 || res.Verified {
		t.Errorf("lookup = %+v", res)
	}
}

func TestFindCustomerEmptyAndGarbage(t *testing.T) {
	c, srv := newTestClient(t, func(w http.ResponseWriter, r *http.Request) {
		_, _ = w.Write([]byte(`{"found":false}`))
	})
	if cust, err := c.FindCustomer(context.Background(), "628999"); err != nil || cust != nil {
		t.Fatalf("found=false should yield (nil, nil), got %+v %v", cust, err)
	}
	srv.Close()

	bad := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		_, _ = w.Write([]byte(`<html>oops</html>`))
	}))
	defer bad.Close()
	c.Configure(bad.URL, "rahasia")
	if _, err := c.FindCustomer(context.Background(), "628999"); err == nil {
		t.Fatal("garbage must surface as an error so the bot can fall back")
	}
}

func TestNotReady(t *testing.T) {
	c := New("", "", nil)
	if c.Ready() {
		t.Fatal("an unconfigured client must not be ready")
	}
	if _, err := c.Tools(context.Background()); err == nil {
		t.Fatal("expected an error without a base URL")
	}
	c.Configure("https://billing.example", "")
	if c.Ready() {
		t.Fatal("a missing service key must leave the client not ready")
	}
	base, keySet := c.Config()
	if base != "https://billing.example" || keySet {
		t.Errorf("Config = %q %v", base, keySet)
	}
	c.Configure("https://billing.example/", "k")
	if base, keySet = c.Config(); base != "https://billing.example" || !keySet {
		t.Errorf("Config = %q %v", base, keySet)
	}
}

func TestExecuteRetriesServerError(t *testing.T) {
	var hits int32
	c, _ := newTestClient(t, func(w http.ResponseWriter, r *http.Request) {
		if atomic.AddInt32(&hits, 1) == 1 {
			w.WriteHeader(http.StatusBadGateway)
			return
		}
		_, _ = w.Write([]byte(`{"ok":true}`))
	})
	out, err := c.Execute(context.Background(), "628111", "tiket_saya", nil)
	if err != nil {
		t.Fatal(err)
	}
	if string(out) != `{"ok":true}` {
		t.Errorf("result = %s", out)
	}
	if n := atomic.LoadInt32(&hits); n != 2 {
		t.Errorf("want exactly one retry, got %d requests", n)
	}
}

func TestNormalizePhone(t *testing.T) {
	cases := map[string]string{
		"628111@s.whatsapp.net":    "628111",
		"08111-222":                "628111222",
		"+62 811 1":                "628111",
		"628111:12@s.whatsapp.net": "628111",
		"":                         "",
		"abc":                      "",
	}
	for in, want := range cases {
		if got := NormalizePhone(in); got != want {
			t.Errorf("NormalizePhone(%q) = %q, want %q", in, got, want)
		}
	}
}

// The gateway's real answer shape, from docs/integrasi-myasistant.md in the
// billing repository. Getting this wrong is silent: every customer looks
// unregistered and the bot starts asking them for an ID they should never be
// asked for.
const gatewayLookupBody = `{"ok":true,"whatsapp":"6281234567890","count":2,"terverifikasi":true,
	"pelanggan":[
		{"company":"a","id":512,"customer_id":"8655211565","name":"Budi","whatsapp":"081234567890",
		 "status":"active","service_status":"active","package":"Home 20 Mbps","address":"Jl. Melati 5","verifikasi":"nomor_terdaftar"},
		{"company":"b","id":77,"customer_id":"9912000123","name":"Budi (Kantor)","whatsapp":"6281234567890",
		 "status":"active","service_status":"isolir","package":"Bisnis 50 Mbps","address":"Ruko Sentosa","verifikasi":"nomor_terdaftar"}
	],"message":null}`

func TestLookupReadsTheGatewayShape(t *testing.T) {
	c, _ := newTestClient(t, func(w http.ResponseWriter, r *http.Request) {
		_, _ = w.Write([]byte(gatewayLookupBody))
	})

	res, err := c.Lookup(context.Background(), "081234567890")
	if err != nil {
		t.Fatal(err)
	}
	if res.Count != 2 || !res.Verified {
		t.Fatalf("lookup = %+v", res)
	}
	if p := res.Primary(); p == nil || p.CustomerID != "8655211565" || p.Company != "a" ||
		p.Verifikasi != "nomor_terdaftar" {
		t.Errorf("primary = %+v", res.Primary())
	}
	sum := res.Summary()
	for _, want := range []string{"2 layanan", "Home 20 Mbps", "Bisnis 50 Mbps", "isolir"} {
		if !strings.Contains(sum, want) {
			t.Errorf("summary missing %q:\n%s", want, sum)
		}
	}
	// FindCustomer must keep working for callers that only need one.
	cust, err := c.FindCustomer(context.Background(), "081234567890")
	if err != nil || cust == nil || cust.CustomerID != "8655211565" {
		t.Errorf("FindCustomer = %+v, %v", cust, err)
	}
}

func TestLookupCountZeroMeansNobody(t *testing.T) {
	c, _ := newTestClient(t, func(w http.ResponseWriter, r *http.Request) {
		_, _ = w.Write([]byte(`{"ok":true,"whatsapp":"628999","count":0,"terverifikasi":false,
			"pelanggan":[],"message":"Nomor tidak terdaftar."}`))
	})
	res, err := c.Lookup(context.Background(), "628999")
	if err != nil {
		t.Fatal(err)
	}
	if res.Count != 0 || res.Verified || res.Primary() != nil {
		t.Fatalf("lookup = %+v", res)
	}
	if res.Message == "" {
		t.Error("the gateway's explanation was dropped")
	}
}

func TestExecuteNamesTheSenderAndUnwrapsTheResult(t *testing.T) {
	var sender string
	c, _ := newTestClient(t, func(w http.ResponseWriter, r *http.Request) {
		sender = r.Header.Get("X-Pengirim")
		_, _ = w.Write([]byte(`{"ok":true,"name":"tagihan_saya","company":"a","customer_id":"8655211565",
			"result":{"total_tunggakan":250000,"total_tunggakan_text":"Rp 250.000"}}`))
	})

	out, err := c.Execute(context.Background(), "08111222333@s.whatsapp.net", "tagihan_saya", nil)
	if err != nil {
		t.Fatal(err)
	}
	if sender != "628111222333" {
		t.Errorf("X-Pengirim = %q, want the normalised sender", sender)
	}
	// The model gets the tool's own payload, not the transport envelope.
	var got map[string]any
	if err := json.Unmarshal(out, &got); err != nil {
		t.Fatal(err)
	}
	if got["total_tunggakan_text"] != "Rp 250.000" {
		t.Errorf("result = %s", out)
	}
	if _, ok := got["ok"]; ok {
		t.Errorf("the envelope leaked into the tool result: %s", out)
	}
}

func TestExecuteWithoutASenderNeverReachesBilling(t *testing.T) {
	var hits int32
	c, _ := newTestClient(t, func(w http.ResponseWriter, r *http.Request) {
		atomic.AddInt32(&hits, 1)
	})
	if _, err := c.Execute(context.Background(), "", "tagihan_saya", nil); err == nil {
		t.Fatal("a tool call with no sender must be refused locally")
	}
	if n := atomic.LoadInt32(&hits); n != 0 {
		t.Errorf("billing was contacted %d times without a sender", n)
	}
}

func TestExecuteForwardsRefusalToTheModel(t *testing.T) {
	c, _ := newTestClient(t, func(w http.ResponseWriter, r *http.Request) {
		w.WriteHeader(http.StatusForbidden)
		_, _ = w.Write([]byte(`{"ok":false,"kode":"bukan_milik_pengirim",
			"message":"ID pelanggan '9912000999' bukan milik nomor pengirim. Layanan milik pengirim: 8655211565."}`))
	})

	out, err := c.Execute(context.Background(), "628111", "get_customer", json.RawMessage(`{"customer_id":"9912000999"}`))
	if err != nil {
		t.Fatalf("a 403 is billing deciding, not failing: %v", err)
	}
	var got map[string]string
	if err := json.Unmarshal(out, &got); err != nil {
		t.Fatal(err)
	}
	if got["kode"] != "bukan_milik_pengirim" || !strings.Contains(got["error"], "bukan milik nomor pengirim") {
		t.Errorf("refusal = %s", out)
	}
}

func TestExecuteTurnsToolErrorIntoAMessage(t *testing.T) {
	c, _ := newTestClient(t, func(w http.ResponseWriter, r *http.Request) {
		_, _ = w.Write([]byte(`{"ok":false,"name":"link_pembayaran","message":"Tidak ada invoice belum lunas."}`))
	})
	out, err := c.Execute(context.Background(), "628111", "link_pembayaran", nil)
	if err != nil {
		t.Fatal(err)
	}
	var got map[string]string
	if err := json.Unmarshal(out, &got); err != nil {
		t.Fatal(err)
	}
	if got["error"] != "Tidak ada invoice belum lunas." {
		t.Errorf("result = %s", out)
	}
}

func TestVerifyAcceptsEitherIdentifier(t *testing.T) {
	var sent map[string]string
	c, srv := newTestClient(t, func(w http.ResponseWriter, r *http.Request) {
		if r.URL.Path != "/api/integrasi/pelanggan/verifikasi" {
			t.Errorf("path = %q", r.URL.Path)
		}
		b, _ := io.ReadAll(r.Body)
		sent = map[string]string{}
		_ = json.Unmarshal(b, &sent)
		// The gateway answers with a list: verifying by registered phone can
		// match more than one service.
		_, _ = w.Write([]byte(`{"ok":true,"whatsapp":"6281277770000","count":1,
			"pelanggan":[{"company":"a","customer_id":"8655211565","name":"Budi","verifikasi":"id_pelanggan"}],
			"berlaku_sampai":"2026-10-24 10:15:00","message":"Verifikasi berhasil."}`))
	})

	// By customer id alone.
	res, err := c.Verify(context.Background(), "081277770000@s.whatsapp.net", "8655211565", "", "")
	if err != nil {
		t.Fatal(err)
	}
	if !res.OK || len(res.Customers) != 1 || res.Customers[0].CustomerID != "8655211565" {
		t.Fatalf("verify = %+v", res)
	}
	if sent["whatsapp"] != "6281277770000" || sent["customer_id"] != "8655211565" {
		t.Errorf("sent = %#v", sent)
	}
	if _, ok := sent["nomor"]; ok {
		t.Errorf("an empty identifier was sent anyway: %#v", sent)
	}
	if l := res.Lookup("6281277770000"); l == nil || l.Count != 1 || !l.Verified {
		t.Errorf("Lookup = %+v", l)
	}

	// By registered phone number alone, which must be normalised on the way out.
	if _, err = c.Verify(context.Background(), "6281277770000", "", "0812-345-6789", ""); err != nil {
		t.Fatal(err)
	}
	if sent["nomor"] != "628123456789" {
		t.Errorf("nomor = %q, want the normalised registered number", sent["nomor"])
	}
	if _, ok := sent["customer_id"]; ok {
		t.Errorf("an empty customer id was sent anyway: %#v", sent)
	}
	srv.Close()

	// Strict mode: billing asks for the code instead of accepting one value.
	strict := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		w.WriteHeader(http.StatusUnprocessableEntity)
		_, _ = w.Write([]byte(`{"ok":false,"message":"Isi 'customer_id' dan 'kode' (4 digit terakhir nomor WhatsApp yang terdaftar)."}`))
	}))
	defer strict.Close()
	c.Configure(strict.URL, "rahasia")
	res, err = c.Verify(context.Background(), "628127777", "8655211565", "", "")
	if err != nil {
		t.Fatalf("422 must come back as a result: %v", err)
	}
	if res.OK {
		t.Error("a request billing rejected was reported as verified")
	}

	// A wrong identifier is an answer the customer must hear.
	wrong := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		w.WriteHeader(http.StatusUnprocessableEntity)
		_, _ = w.Write([]byte(`{"ok":false,"kode":"tidak_cocok","sisa_percobaan":3,
			"message":"ID pelanggan atau nomor tersebut tidak terdaftar."}`))
	}))
	defer wrong.Close()
	c.Configure(wrong.URL, "rahasia")
	res, err = c.Verify(context.Background(), "628127777", "SALAH", "", "")
	if err != nil {
		t.Fatal(err)
	}
	if res.OK || res.Kode != "tidak_cocok" || res.Remaining == nil || *res.Remaining != 3 {
		t.Errorf("verify = %+v", res)
	}

	// No identifier at all never reaches billing.
	var hits int32
	none := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		atomic.AddInt32(&hits, 1)
	}))
	defer none.Close()
	c.Configure(none.URL, "rahasia")
	if res, err = c.Verify(context.Background(), "628127777", "", "", "1234"); err != nil || res.OK {
		t.Errorf("empty input = %+v, %v", res, err)
	}
	if n := atomic.LoadInt32(&hits); n != 0 {
		t.Errorf("billing was asked to verify nothing %d times", n)
	}
}

func TestCompanyWideToolsStayDenied(t *testing.T) {
	for _, name := range []string{"search_customers", "search_invoices", "unpaid_aging",
		"outstanding_summary", "mikrotik_status", "stats_tickets", "run_sql", "olt_send_cli"} {
		if AllowedTool(name) {
			t.Errorf("%q must not be callable from a customer-facing bot", name)
		}
	}
	for _, name := range []string{"get_customer", "tagihan_saya", "riwayat_pembayaran",
		"link_pembayaran", "tiket_saya", "list_packages"} {
		if !AllowedTool(name) {
			t.Errorf("%q is a customer-scoped tool and must be allowed", name)
		}
	}
}

func TestToolRefusalKeepsTheRealReason(t *testing.T) {
	// The gateway puts the reason inside result.error and sends no top-level
	// message. Reading only `message` turned "that invoice is already paid"
	// into "the billing system is unavailable" — a wrong answer on an
	// everyday question.
	c, _ := newTestClient(t, func(w http.ResponseWriter, r *http.Request) {
		_, _ = w.Write([]byte(`{"ok":false,"name":"link_pembayaran","company":"a","customer_id":"8655211565",
			"result":{"error":"Invoice INV-ZZ-JUL sudah lunas."}}`))
	})

	out, err := c.Execute(context.Background(), "628111", "link_pembayaran",
		json.RawMessage(`{"invoice_number":"INV-ZZ-JUL"}`))
	if err != nil {
		t.Fatal(err)
	}
	var got map[string]string
	if err := json.Unmarshal(out, &got); err != nil {
		t.Fatal(err)
	}
	if got["error"] != "Invoice INV-ZZ-JUL sudah lunas." {
		t.Errorf("the tool's own reason was lost: %s", out)
	}
}

func TestVerifyThrottleIsNotMistakenForAWrongAnswer(t *testing.T) {
	// Two different things answer 429: the gateway's lockout (kode "terkunci")
	// and the bot's global rate limit (no kode). Telling them apart is what
	// stops a throttled bot from asking the customer for their id forever.
	c, _ := newTestClient(t, func(w http.ResponseWriter, r *http.Request) {
		w.WriteHeader(http.StatusTooManyRequests)
		_, _ = w.Write([]byte(`{"ok":false,"message":"Terlalu banyak permintaan. Coba lagi dalam 30 detik."}`))
	})

	res, err := c.Verify(context.Background(), "628111", "PLG-007", "", "")
	if err != nil {
		t.Fatal(err)
	}
	if res.OK {
		t.Fatal("a throttled request was reported as verified")
	}
	if res.Kode != "sibuk" {
		t.Errorf("kode = %q, want a marker the bot can tell from a wrong identifier", res.Kode)
	}
}

func TestVerifyIsNeverRetried(t *testing.T) {
	// Billing counts every attempt against a five-strike lockout. A retry of a
	// request whose answer was lost would burn two of the customer's tries.
	var hits int32
	c, _ := newTestClient(t, func(w http.ResponseWriter, r *http.Request) {
		atomic.AddInt32(&hits, 1)
		w.WriteHeader(http.StatusInternalServerError)
	})
	if _, err := c.Verify(context.Background(), "628111", "PLG-007", "", ""); err == nil {
		t.Fatal("expected the 500 to surface")
	}
	if n := atomic.LoadInt32(&hits); n != 1 {
		t.Errorf("verification was attempted %d times, want exactly 1", n)
	}
}

func TestNormalizePhoneAgreesWithBilling(t *testing.T) {
	// Mirrors Customer::normalizePhoneNumber() in the billing app. A
	// disagreement here does not fail loudly: billing re-normalises whatever
	// arrives, so the two systems simply file the same person under two
	// different numbers and the stored binding stops matching.
	cases := map[string]string{
		"08123456789":  "628123456789", // one leading zero becomes 62
		"628123456789": "628123456789", // already correct
		"8123456789":   "628123456789", // bare local number gets the prefix
		"60123456789":  "6260123456789",
		"00628123456":  "620628123456", // exactly one zero is stripped, not all
	}
	for in, want := range cases {
		if got := NormalizePhone(in); got != want {
			t.Errorf("NormalizePhone(%q) = %q, want %q", in, got, want)
		}
	}
}

func TestLookupCarriesTheVerificationWindow(t *testing.T) {
	c, _ := newTestClient(t, func(w http.ResponseWriter, r *http.Request) {
		_, _ = io.WriteString(w, `{"ok":true,"count":1,"terverifikasi":true,
			"berlaku_sampai":"2026-10-23 16:05:00","berlaku_sampai_iso":"2026-10-23T16:05:00+07:00",
			"pelanggan":[{"customer_id":"PLG-007","name":"Budi","verifikasi":"id_pelanggan"}]}`)
	})
	res, err := c.Lookup(context.Background(), "628111222")
	if err != nil {
		t.Fatal(err)
	}
	if res.Until != "2026-10-23 16:05:00" || res.UntilISO != "2026-10-23T16:05:00+07:00" {
		t.Fatalf("window not carried: %q / %q", res.Until, res.UntilISO)
	}
	v := res.Verification()
	if v.Permanent() {
		t.Fatal("a window that billing granted must not be read as permanent")
	}
	// The offset is part of the answer: read as UTC this would be seven hours
	// out, and every warning with it.
	if want := time.Date(2026, 10, 23, 9, 5, 0, 0, time.UTC); !v.Until.Equal(want) {
		t.Errorf("Until = %v, want %v", v.Until.UTC(), want)
	}
	before := v.Until.Add(-3 * time.Minute)
	if !v.ValidAt(before) {
		t.Error("a window with three minutes left was reported as over")
	}
	if d, ok := v.RemainingAt(before); !ok || d != 3*time.Minute {
		t.Errorf("RemainingAt = %v, %v", d, ok)
	}
	if v.ValidAt(v.Until.Add(time.Second)) {
		t.Error("a window that has run out was still reported as valid")
	}
	if d, ok := v.RemainingAt(v.Until.Add(time.Hour)); !ok || d != 0 {
		t.Errorf("an elapsed window must report zero left, got %v, %v", d, ok)
	}
}

func TestRegisteredNumberHasNoWindow(t *testing.T) {
	c, _ := newTestClient(t, func(w http.ResponseWriter, r *http.Request) {
		// Both keys are null for a number written on the account itself.
		_, _ = io.WriteString(w, `{"ok":true,"count":1,"terverifikasi":true,
			"berlaku_sampai":null,"berlaku_sampai_iso":null,
			"pelanggan":[{"customer_id":"PLG-007","name":"Budi","verifikasi":"nomor_terdaftar"}]}`)
	})
	res, err := c.Lookup(context.Background(), "628111222")
	if err != nil {
		t.Fatal(err)
	}
	v := res.Verification()
	if !v.Permanent() || !v.ValidAt(time.Now().AddDate(1, 0, 0)) {
		t.Fatalf("a registered number must never expire: %+v", v)
	}
	if _, ok := v.RemainingAt(time.Now()); ok {
		t.Error("a registered number must have nothing to count down")
	}
	// An expiry that billing should never send with a registered number must
	// not be able to end that binding either.
	odd := Verification{Method: VerifRegistered, Until: time.Now().Add(-time.Hour)}
	if !odd.ValidAt(time.Now()) {
		t.Error("a stray expiry revoked a registered number")
	}
}

func TestParseUntilRefusesWhatItCannotRead(t *testing.T) {
	for _, in := range []string{"", "null", "2026-10-23 16:05:00", "besok", "2026-13-45T99:99:99Z"} {
		if got := ParseUntil(in); !got.IsZero() {
			t.Errorf("ParseUntil(%q) = %v, want no known expiry", in, got)
		}
	}
	if ParseUntil(" 2026-10-23T16:05:00+07:00 ").IsZero() {
		t.Error("a valid RFC3339 expiry was rejected")
	}
}

func TestVerifyResultCarriesTheSameWindow(t *testing.T) {
	c, _ := newTestClient(t, func(w http.ResponseWriter, r *http.Request) {
		_, _ = io.WriteString(w, `{"ok":true,"count":1,
			"berlaku_sampai":"2026-10-23 16:05:00","berlaku_sampai_iso":"2026-10-23T16:05:00+07:00",
			"pelanggan":[{"customer_id":"PLG-007","name":"Budi","verifikasi":"id_pelanggan"}]}`)
	})
	res, err := c.Verify(context.Background(), "628111222", "PLG-007", "", "")
	if err != nil {
		t.Fatal(err)
	}
	look := res.Lookup("628111222")
	if look == nil {
		t.Fatal("a successful verification produced no lookup")
	}
	if look.UntilISO != "2026-10-23T16:05:00+07:00" || look.Until != "2026-10-23 16:05:00" {
		t.Fatalf("the window was lost on the way to the lookup: %+v", look)
	}
	if res.Verification().Permanent() {
		t.Error("a typed proof must carry a window")
	}
}

func TestNormalizePhoneRefusesHiddenAddress(t *testing.T) {
	// A "@lid" address is WhatsApp's hidden identity. Its user part is fifteen
	// digits that look like a phone number, so the old code prefixed 62 and
	// asked billing about a number nobody owns — which is how a third of the
	// chats on the live server were being reported as strangers.
	for _, in := range []string{
		"144315498123305@lid",
		"216217277223067@lid",
		"144315498123305:7@lid",
		"144315498123305@LID",
	} {
		if got := NormalizePhone(in); got != "" {
			t.Errorf("NormalizePhone(%q) = %q, want an empty string — a LID is not a telephone number", in, got)
		}
	}
	// A real address must still work.
	if got := NormalizePhone("628111222333@s.whatsapp.net"); got != "628111222333" {
		t.Errorf("a normal address broke: %q", got)
	}
}
