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

	"github.com/ragil/myasistant/internal/billing"
	"github.com/ragil/myasistant/internal/store"
)

// onlineSrv is a billing stand-in whose status_koneksi_pelanggan answer can be
// flipped per customer between phases of a test, so the online gate on the
// maintenance notify can be exercised both ways.
type onlineSrv struct {
	srv    *httptest.Server
	mu     sync.Mutex
	online map[string]bool
}

func newOnlineSrv(t *testing.T) *onlineSrv {
	o := &onlineSrv{online: map[string]bool{}}
	o.srv = httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		w.Header().Set("Content-Type", "application/json")
		if r.URL.Path != "/api/integrasi/tools/execute" {
			_, _ = io.WriteString(w, `{"ok":true,"count":0}`)
			return
		}
		body, _ := io.ReadAll(r.Body)
		var req struct {
			Name      string          `json:"name"`
			Arguments json.RawMessage `json:"arguments"`
		}
		_ = json.Unmarshal(body, &req)
		var a struct {
			Pelanggan string `json:"pelanggan"`
		}
		_ = json.Unmarshal(req.Arguments, &a)
		o.mu.Lock()
		up := o.online[a.Pelanggan]
		o.mu.Unlock()
		status := "offline"
		if up {
			status = "online"
		}
		_, _ = io.WriteString(w, `{"radius":{"status":"`+status+`","bisa_dicek":true}}`)
	}))
	t.Cleanup(o.srv.Close)
	return o
}

func (o *onlineSrv) set(ref string, up bool) {
	o.mu.Lock()
	o.online[ref] = up
	o.mu.Unlock()
}

func hitByCustomer(hits []*store.MaintenanceHit, id string) *store.MaintenanceHit {
	for _, h := range hits {
		if h.CustomerID == id {
			return h
		}
	}
	return nil
}

func quietModel() *stubModel {
	return &stubModel{script: func(int, map[string]any) string { return textReply("ok") }}
}

// With a service number set and billing reachable, closing a mass issue only
// messages the customers verified back online; one still offline is left pending
// with a waiting note, for the recheck to pick up.
func TestMaintenanceOnlineGateOnlyNotifiesOnline(t *testing.T) {
	eng, sender, _, _ := toolFixture(t, quietModel(), &billingStub{})
	ctx := context.Background()
	eng.SetSendDelay(-1)
	_ = eng.db.SetSetting(ctx, "supervisor.numbers", "628900000001")
	o := newOnlineSrv(t)
	o.set("PLG-ONLINE", true) // PLG-OFFLINE stays false
	eng.SetBilling(billing.New(o.srv.URL, "k", nil))

	m := &store.Maintenance{Title: "Gangguan A", Areas: []string{"zona:A"}}
	if err := eng.db.CreateMaintenance(ctx, m); err != nil {
		t.Fatal(err)
	}
	for _, h := range []*store.MaintenanceHit{
		{MaintenanceID: m.ID, ChatID: 101, ChatJID: "on@s.whatsapp.net", DeviceID: "dev", CustomerID: "PLG-ONLINE", CustomerName: "Onny"},
		{MaintenanceID: m.ID, ChatID: 102, ChatJID: "off@s.whatsapp.net", DeviceID: "dev", CustomerID: "PLG-OFFLINE", CustomerName: "Offa"},
	} {
		if err := eng.db.RecordMaintenanceHit(ctx, h); err != nil {
			t.Fatal(err)
		}
	}

	if _, queued, err := eng.CloseMaintenance(ctx, m.ID, "admin", ""); err != nil || queued != 2 {
		t.Fatalf("close: %v queued=%d", err, queued)
	}
	eng.WaitBackground()

	if sender.count() != 1 {
		t.Fatalf("terkirim %d, mau 1 (hanya yang online)", sender.count())
	}
	hits, _ := eng.db.ListMaintenanceHits(ctx, m.ID)
	if on := hitByCustomer(hits, "PLG-ONLINE"); on == nil || on.NotifiedAt == nil {
		t.Errorf("pelanggan online belum dikabari: %+v", on)
	}
	off := hitByCustomer(hits, "PLG-OFFLINE")
	if off == nil || off.NotifiedAt != nil {
		t.Errorf("pelanggan offline malah dikabari: %+v", off)
	} else if !strings.Contains(off.NotifyError, "menunggu") {
		t.Errorf("catatan offline = %q", off.NotifyError)
	}
}

// A customer offline at close time is messaged by the recheck once they come
// back online.
func TestMaintenanceRecheckNotifiesWhenBackOnline(t *testing.T) {
	eng, sender, _, _ := toolFixture(t, quietModel(), &billingStub{})
	ctx := context.Background()
	eng.SetSendDelay(-1)
	_ = eng.db.SetSetting(ctx, "supervisor.numbers", "628900000001")
	o := newOnlineSrv(t)
	o.set("PLG-LATE", false) // still offline at close
	eng.SetBilling(billing.New(o.srv.URL, "k", nil))

	m := &store.Maintenance{Title: "Gangguan B", Areas: []string{"zona:B"}}
	if err := eng.db.CreateMaintenance(ctx, m); err != nil {
		t.Fatal(err)
	}
	if err := eng.db.RecordMaintenanceHit(ctx, &store.MaintenanceHit{
		MaintenanceID: m.ID, ChatID: 201, ChatJID: "late@s.whatsapp.net", DeviceID: "dev", CustomerID: "PLG-LATE", CustomerName: "Lala",
	}); err != nil {
		t.Fatal(err)
	}

	if _, _, err := eng.CloseMaintenance(ctx, m.ID, "admin", ""); err != nil {
		t.Fatal(err)
	}
	eng.WaitBackground()
	if sender.count() != 0 {
		t.Fatalf("masih offline tapi terkirim %d", sender.count())
	}

	// Comes back online; the periodic recheck reaches them (runs synchronously).
	o.set("PLG-LATE", true)
	eng.RecheckMaintenanceAudiences(ctx)
	if sender.count() != 1 {
		t.Fatalf("setelah online, terkirim %d, mau 1", sender.count())
	}
	hits, _ := eng.db.ListMaintenanceHits(ctx, m.ID)
	if h := hitByCustomer(hits, "PLG-LATE"); h == nil || h.NotifiedAt == nil {
		t.Errorf("pelanggan yang sudah online belum dikabari: %+v", h)
	}
}

// With no service number configured, the online gate is skipped and everyone is
// messaged (back-compat), even though billing would report them offline.
func TestMaintenanceNoServiceSenderNotifiesEveryone(t *testing.T) {
	eng, sender, _, _ := toolFixture(t, quietModel(), &billingStub{})
	ctx := context.Background()
	eng.SetSendDelay(-1)
	// Deliberately NO supervisor.numbers.
	o := newOnlineSrv(t)
	o.set("PLG-X", false) // offline, but gate is off so it is ignored
	eng.SetBilling(billing.New(o.srv.URL, "k", nil))

	m := &store.Maintenance{Title: "Gangguan C", Areas: []string{"zona:C"}}
	if err := eng.db.CreateMaintenance(ctx, m); err != nil {
		t.Fatal(err)
	}
	if err := eng.db.RecordMaintenanceHit(ctx, &store.MaintenanceHit{
		MaintenanceID: m.ID, ChatID: 301, ChatJID: "x@s.whatsapp.net", DeviceID: "dev", CustomerID: "PLG-X", CustomerName: "Xena",
	}); err != nil {
		t.Fatal(err)
	}

	if _, _, err := eng.CloseMaintenance(ctx, m.ID, "admin", ""); err != nil {
		t.Fatal(err)
	}
	eng.WaitBackground()
	if sender.count() != 1 {
		t.Fatalf("tanpa nomor layanan harus tetap mengabari semua, terkirim %d", sender.count())
	}
}
