package bot

import (
	"context"
	"encoding/json"
	"errors"
	"net/http"
	"net/http/httptest"
	"strings"
	"testing"
	"time"

	"github.com/ragil/myasistant/internal/billing"
	"github.com/ragil/myasistant/internal/store"
)

// verifiedUntil is what billing answers for a number that proved itself with a
// customer id: the same record as knownCustomer, plus the window that proof
// bought and the method that bought it.
func verifiedUntil(until time.Time) string {
	return `{"ok":true,"whatsapp":"628111222","count":1,"terverifikasi":true,` +
		`"berlaku_sampai":"` + until.Format("2006-01-02 15:04:05") + `",` +
		`"berlaku_sampai_iso":"` + until.Format(time.RFC3339) + `",` +
		`"pelanggan":[{"company":"a","id":7,"customer_id":"PLG-007","name":"Budi Santoso","whatsapp":"628111222",` +
		`"status":"active","service_status":"aktif","package":"Home 20Mbps","verifikasi":"id_pelanggan"}]}`
}

// rewind moves a stored window into the past, which is the only way a test can
// say "an hour went by" without waiting for one.
func rewind(t *testing.T, eng *Engine, phone string, to time.Time) {
	t.Helper()
	ctx := context.Background()
	link, err := eng.db.CustomerLinkByPhone(ctx, phone)
	if err != nil {
		t.Fatalf("no stored binding for %s: %v", phone, err)
	}
	link.ExpiresAt = &to
	if err := eng.db.UpsertCustomerLink(ctx, link); err != nil {
		t.Fatalf("rewind: %v", err)
	}
	// The in-memory copy still holds the old window; an hour of real time
	// would have emptied it long ago.
	eng.forgetCustomers()
}

func TestStoreAndBillingAgreeOnTheRegisteredMethod(t *testing.T) {
	// The store spells the value out itself because it cannot import billing.
	if store.VerifRegistered != billing.VerifRegistered {
		t.Fatalf("store says %q, billing says %q — a registered number would start expiring",
			store.VerifRegistered, billing.VerifRegistered)
	}
}

func TestRegisteredNumberNeverExpiresAndIsNeverWarned(t *testing.T) {
	model := &stubModel{script: func(round int, body map[string]any) string { return textReply("Siap, Pak Budi.") }}
	bill := &billingStub{customer: knownCustomer}
	eng, sender, dev, chat := toolFixture(t, model, bill)
	ctx := context.Background()

	eng.HandleIncoming(ctx, dev, chat, incoming(chat, dev, "E1", "halo"))

	if s := systemOf(t, model, 0); strings.Contains(s, "Masa berlaku verifikasi") {
		t.Errorf("a registered number was warned about an expiry it does not have:\n%s", s)
	}
	link, err := eng.db.CustomerLinkByPhone(ctx, "628111222")
	if err != nil {
		t.Fatalf("the match was not stored: %v", err)
	}
	if link.Verifikasi != billing.VerifRegistered {
		t.Errorf("stored method = %q, want %q", link.Verifikasi, billing.VerifRegistered)
	}
	if link.ExpiresAt != nil {
		t.Errorf("a registered number was given a window: %v", link.ExpiresAt)
	}
	if link.DeviceID != dev.ID || link.ChatJID != chat.JID {
		t.Errorf("the binding does not say where to reach the customer: %+v", link)
	}

	// The sweep must not even look at it, now or in a year.
	eng.ExpireCustomerVerifications(ctx)
	if sender.count() != 1 {
		t.Fatalf("a registered number was sent a closing notice (%d messages)", sender.count())
	}
	if _, err := eng.db.CustomerLinkByPhone(ctx, "628111222"); err != nil {
		t.Errorf("a registered number lost its binding: %v", err)
	}
}

func TestSessionNearItsEndIsMentionedInTheReply(t *testing.T) {
	model := &stubModel{script: func(round int, body map[string]any) string {
		return textReply("Tagihan Anda Rp150.000. Oh ya, verifikasinya sebentar lagi berakhir.")
	}}
	bill := &billingStub{customer: verifiedUntil(time.Now().Add(5 * time.Minute))}
	eng, _, dev, chat := toolFixture(t, model, bill)

	eng.HandleIncoming(context.Background(), dev, chat, incoming(chat, dev, "E2", "tagihan saya?"))

	system := systemOf(t, model, 0)
	for _, want := range []string{"Masa berlaku verifikasi", "5 menit", "SATU kalimat pendek", "ID pelanggan"} {
		if !strings.Contains(system, want) {
			t.Errorf("the prompt never told the model the session is ending (%q):\n%s", want, system)
		}
	}
	// It is still a verified session: the warning must not take the identity
	// or the tools away.
	if !strings.Contains(system, "JANGAN meminta ID pelanggan") {
		t.Error("warning about the end of a session demoted the customer early")
	}
}

func TestSessionWithPlentyOfTimeLeftIsNotMentioned(t *testing.T) {
	model := &stubModel{script: func(round int, body map[string]any) string { return textReply("Baik.") }}
	bill := &billingStub{customer: verifiedUntil(time.Now().Add(50 * time.Minute))}
	eng, _, dev, chat := toolFixture(t, model, bill)

	eng.HandleIncoming(context.Background(), dev, chat, incoming(chat, dev, "E3", "halo"))

	if s := systemOf(t, model, 0); strings.Contains(s, "Masa berlaku verifikasi") {
		t.Errorf("a session with 50 minutes left was announced as ending:\n%s", s)
	}
}

func TestExpiredSessionIsClosedOnceThenAsksForTheIdAgain(t *testing.T) {
	model := &stubModel{script: func(round int, body map[string]any) string {
		return textReply("Boleh sebutkan ID pelanggan atau nomor HP yang terdaftar?")
	}}
	bill := &billingStub{customer: verifiedUntil(time.Now().Add(30 * time.Minute))}
	eng, sender, dev, chat := toolFixture(t, model, bill)
	ctx := context.Background()

	eng.HandleIncoming(ctx, dev, chat, incoming(chat, dev, "E4a", "tagihan saya?"))
	if sender.count() != 1 {
		t.Fatalf("expected one reply, got %d", sender.count())
	}

	// An hour later the window is over, and so is billing's half of it.
	rewind(t, eng, "628111222", time.Now().Add(-time.Minute))
	bill.mu.Lock()
	bill.customer = ""
	bill.mu.Unlock()

	eng.ExpireCustomerVerifications(ctx)

	if sender.count() != 2 {
		t.Fatalf("the customer was not told the session closed (%d messages sent)", sender.count())
	}
	text, source := sender.last()
	if source != store.SourceSystem {
		t.Errorf("closing notice source = %q", source)
	}
	for _, want := range []string{"verifikasi", "berakhir", "ID pelanggan", "nomor HP"} {
		if !strings.Contains(strings.ToLower(text), strings.ToLower(want)) {
			t.Errorf("the closing notice does not say %q: %q", want, text)
		}
	}
	if strings.ContainsAny(text, "*#`") {
		t.Errorf("the notice reached WhatsApp with markdown in it: %q", text)
	}
	if _, err := eng.db.CustomerLinkByPhone(ctx, "628111222"); !errors.Is(err, store.ErrNotFound) {
		t.Errorf("the closed binding was kept, so the notice can repeat: %v", err)
	}

	// Sweeping again must find nothing to say.
	eng.ExpireCustomerVerifications(ctx)
	if sender.count() != 2 {
		t.Fatalf("the closing notice was sent twice (%d messages)", sender.count())
	}

	// And the next message starts the identity check over, exactly as it does
	// for a number nobody ever verified.
	eng.HandleIncoming(ctx, dev, chat, incoming(chat, dev, "E4b", "tagihan saya?"))
	last := systemOf(t, model, model.rounds()-1)
	if !strings.Contains(last, unknownCustomerPrompt) {
		t.Errorf("an expired session was not asked to identify itself again:\n%s", last)
	}
	if strings.Contains(last, "PLG-007") {
		t.Errorf("customer data survived the end of the session:\n%s", last)
	}
	offered := map[string]bool{}
	raw, _ := model.body(model.rounds() - 1)["tools"].([]any)
	for _, tl := range raw {
		offered[tl.(map[string]any)["function"].(map[string]any)["name"].(string)] = true
	}
	if !offered[verifyToolName] {
		t.Error("the customer was given no way to verify themselves again")
	}
	if offered["get_customer"] {
		t.Error("account tools stayed open after the session ended")
	}
}

// deadBilling is a gateway that cannot be reached at all.
func deadBilling(t *testing.T) *billing.Client {
	t.Helper()
	srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {}))
	srv.Close()
	return billing.New(srv.URL, "kunci-billing", nil)
}

// storeLink writes a binding straight to the database, the way a past
// conversation would have left it.
func storeLink(t *testing.T, eng *Engine, dev *store.Device, chat *store.Chat, method string, expires *time.Time) {
	t.Helper()
	payload, err := json.Marshal(&billing.Lookup{
		Phone: "628111222", Count: 1, Verified: true,
		Customers: []billing.Customer{{CustomerID: "PLG-007", Name: "Budi Santoso",
			Package: "Home 20Mbps", WhatsApp: "628111222", Verifikasi: method}},
	})
	if err != nil {
		t.Fatal(err)
	}
	if err := eng.db.UpsertCustomerLink(context.Background(), &store.CustomerLink{
		Phone: "628111222", CustomerID: "PLG-007", Name: "Budi Santoso", Payload: string(payload),
		Verifikasi: method, ExpiresAt: expires, DeviceID: dev.ID, ChatJID: chat.JID}); err != nil {
		t.Fatal(err)
	}
	eng.forgetCustomers()
}

func TestBillingOutageDoesNotExtendAnExpiredSession(t *testing.T) {
	model := &stubModel{script: func(round int, body map[string]any) string { return textReply("Baik.") }}
	eng, _, dev, chat := toolFixture(t, model, nil)
	bc := deadBilling(t)
	eng.SetBilling(bc)
	ctx := context.Background()
	ch := waChat{deviceID: dev.ID, jid: chat.JID}

	// A window that ran out an hour ago. Billing cannot be asked, but the
	// customer was already told the session closed: serving the stored copy
	// would hand it straight back.
	gone := time.Now().Add(-time.Hour)
	storeLink(t, eng, dev, chat, billing.VerifCustomerID, &gone)

	if res := eng.storedLookup(ctx, "628111222"); res != nil {
		t.Errorf("an expired binding was served from the database: %+v", res)
	}
	if cust, known := eng.resolveCustomer(ctx, bc, ch); known || cust != nil {
		t.Errorf("an outage revived an expired session: %+v (known=%v)", cust, known)
	}
	if block := customerBlock(nil, false); strings.Contains(block, "JANGAN meminta ID pelanggan") {
		t.Error("an unreachable billing produced the verified-customer instructions")
	}

	// A window that is still running is a different matter, and so is a
	// registered number: both must survive the same outage.
	soon := time.Now().Add(20 * time.Minute)
	storeLink(t, eng, dev, chat, billing.VerifCustomerID, &soon)
	if cust, known := eng.resolveCustomer(ctx, bc, ch); !known || cust.Primary() == nil {
		t.Error("a verification that is still valid was dropped during an outage")
	}
	storeLink(t, eng, dev, chat, billing.VerifRegistered, nil)
	cust, known := eng.resolveCustomer(ctx, bc, ch)
	if !known || cust.Primary() == nil || cust.Primary().CustomerID != "PLG-007" {
		t.Fatalf("a registered number was demoted by a billing outage: %+v (known=%v)", cust, known)
	}
	if !strings.Contains(customerBlock(cust, known), "JANGAN meminta ID pelanggan") {
		t.Error("the stored registered identity did not produce the no-verification instructions")
	}
}

func TestClosingNoticeIsSkippedWhenTheDeviceCannotSend(t *testing.T) {
	model := &stubModel{script: func(round int, body map[string]any) string { return textReply("Baik.") }}
	eng, sender, dev, chat := toolFixture(t, model, nil)
	ctx := context.Background()
	gone := time.Now().Add(-time.Minute)

	// A device that no longer exists.
	storeLink(t, eng, dev, chat, billing.VerifPhone, &gone)
	if err := eng.db.UpsertCustomerLink(ctx, &store.CustomerLink{
		Phone: "628999888", CustomerID: "PLG-009", Name: "Hilang", Verifikasi: billing.VerifPhone,
		ExpiresAt: &gone, DeviceID: "perangkat-hilang", ChatJID: "628999888@s.whatsapp.net"}); err != nil {
		t.Fatal(err)
	}
	// And one that exists but is offline.
	if err := eng.db.SetDeviceStatus(ctx, dev.ID, store.DeviceDisconnected, "", ""); err != nil {
		t.Fatal(err)
	}

	eng.ExpireCustomerVerifications(ctx)

	if sender.count() != 0 {
		text, _ := sender.last()
		t.Fatalf("a notice was sent through an unusable device: %q", text)
	}
	for _, phone := range []string{"628111222", "628999888"} {
		if _, err := eng.db.CustomerLinkByPhone(ctx, phone); !errors.Is(err, store.ErrNotFound) {
			t.Errorf("binding %s was not cleaned up: %v", phone, err)
		}
	}
}

func TestExpiredBindingIsKeptUntilItsNoticeIsSent(t *testing.T) {
	// Billing stops recognising the number at the same moment the window ends,
	// so a message arriving in between must not delete the row the scheduler
	// still has to send a notice for.
	model := &stubModel{script: func(round int, body map[string]any) string { return textReply("Boleh sebutkan ID pelanggannya?") }}
	bill := &billingStub{} // answers "nobody owns this number"
	eng, sender, dev, chat := toolFixture(t, model, bill)
	ctx := context.Background()

	gone := time.Now().Add(-time.Minute)
	storeLink(t, eng, dev, chat, billing.VerifCustomerID, &gone)

	eng.HandleIncoming(ctx, dev, chat, incoming(chat, dev, "E5", "tagihan saya?"))
	if _, err := eng.db.CustomerLinkByPhone(ctx, "628111222"); err != nil {
		t.Fatalf("the binding was deleted before its closing notice: %v", err)
	}

	eng.ExpireCustomerVerifications(ctx)
	if sender.count() != 2 {
		t.Fatalf("messages sent = %d, want the reply plus one closing notice", sender.count())
	}
	if _, err := eng.db.CustomerLinkByPhone(ctx, "628111222"); !errors.Is(err, store.ErrNotFound) {
		t.Errorf("the binding outlived its notice: %v", err)
	}
}

func TestHumanMinutesNeverSaysZero(t *testing.T) {
	cases := []struct {
		in   time.Duration
		want string
	}{
		{9 * time.Minute, "9 menit"},
		{61 * time.Second, "2 menit"},
		{time.Second, "1 menit"},
		{0, "1 menit"},
	}
	for _, tc := range cases {
		if got := humanMinutes(tc.in); got != tc.want {
			t.Errorf("humanMinutes(%v) = %q, want %q", tc.in, got, tc.want)
		}
	}
}
