package bot

import (
	"context"
	"testing"
	"time"

	"github.com/ragil/myasistant/internal/billing"
	"github.com/ragil/myasistant/internal/store"
)

func TestAppLookupKeepsOnlyTheSignedInService(t *testing.T) {
	ac := &store.AppChat{Company: "a", CustomerID: 95, CustomerCode: "PGT-095", Name: "Ahmad"}
	res := &billing.Lookup{Count: 2, Customers: []billing.Customer{
		{ID: 40, Company: "a", CustomerID: "PGT-040", Name: "Ahmad (rumah 2)", Verifikasi: billing.VerifPhone},
		{ID: 95, Company: "a", CustomerID: "PGT-095", Name: "Ahmad", Package: "20 Mbps", Verifikasi: billing.VerifPhone},
	}}
	got := appLookup(ac, "62812", res)
	if got.Count != 1 || !got.Verified || len(got.Customers) != 1 {
		t.Fatalf("lookup = %+v", got)
	}
	c := got.Customers[0]
	if c.ID != 95 || c.Package != "20 Mbps" || c.Verifikasi != billing.VerifRegistered {
		t.Fatalf("layanan terpilih salah: %+v", c)
	}
	if !got.Verification().Permanent() {
		t.Fatal("identitas aplikasi harus permanen, tanpa jendela verifikasi")
	}

	// Billing unreachable or not matching: the app identity stands on its own.
	got = appLookup(ac, "62812", nil)
	if got.Count != 1 || got.Customers[0].CustomerID != "PGT-095" || got.Customers[0].Name != "Ahmad" ||
		got.Customers[0].WhatsApp != "62812" || got.Customers[0].Company != "a" {
		t.Fatalf("identitas sintetis salah: %+v", got.Customers[0])
	}

	// Another company's customer with the same id is never picked.
	other := &billing.Lookup{Count: 1, Customers: []billing.Customer{{ID: 95, Company: "b", CustomerID: "B-095", Name: "Orang lain"}}}
	if got := appLookup(ac, "62812", other); got.Customers[0].Name != "Ahmad" {
		t.Fatalf("pelanggan perusahaan lain terpilih: %+v", got.Customers[0])
	}
}

func TestAppChatRunsThePipelineWithItsOwnDebounce(t *testing.T) {
	eng, db, sender, _, _ := pipelineFixture(t)
	ctx := context.Background()

	if w := eng.debounceWindowFor(ctx, &store.Device{ID: store.AppDeviceID}); w != 1500*time.Millisecond {
		t.Fatalf("debounce aplikasi bawaan = %v, mau 1.5s", w)
	}
	_ = db.SetSetting(ctx, appDebounceSetting, "0")
	if w := eng.debounceWindowFor(ctx, &store.Device{ID: store.AppDeviceID}); w != 0 {
		t.Fatalf("debounce aplikasi = %v, mau 0", w)
	}

	dev, err := db.EnsureAppDevice(ctx)
	if err != nil {
		t.Fatalf("app device: %v", err)
	}
	chat, err := db.EnsureChat(ctx, dev.ID, store.AppJID("a", 95), "Ahmad", false)
	if err != nil {
		t.Fatalf("chat: %v", err)
	}
	if err := db.UpsertAppChat(ctx, &store.AppChat{ChatID: chat.ID, Company: "a", CustomerID: 95, Name: "Ahmad", Phone: "62812555000"}); err != nil {
		t.Fatalf("app chat: %v", err)
	}
	eng.HandleIncoming(ctx, dev, chat, incoming(chat, dev, "app-a-1", "halo kak"))
	if sender.count() != 1 {
		t.Fatalf("balasan = %d, mau 1", sender.count())
	}
	sender.mu.Lock()
	to := sender.sent[0].JID
	sender.mu.Unlock()
	if to != chat.JID {
		t.Fatalf("balasan dikirim ke %q, mau %q", to, chat.JID)
	}
	if p := billing.NormalizePhone(chat.JID); p != "" {
		t.Fatalf("JID aplikasi dibaca sebagai nomor %q", p)
	}
}
