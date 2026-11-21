package store

import (
	"context"
	"testing"
	"time"
)

func TestChatCarriesBillingNameFromCustomerLink(t *testing.T) {
	db := testDB(t)
	ctx := context.Background()
	dev := &Device{Name: "Uji", Status: DeviceConnected}
	if err := db.CreateDevice(ctx, dev); err != nil {
		t.Fatal(err)
	}
	reg, _ := db.EnsureChat(ctx, dev.ID, "628111@s.whatsapp.net", "budi wa", false)
	lid, _ := db.EnsureChat(ctx, dev.ID, "99887766@lid", "~Budi", false)
	exp, _ := db.EnsureChat(ctx, dev.ID, "628333@s.whatsapp.net", "Cici", false)
	none, _ := db.EnsureChat(ctx, dev.ID, "628444@s.whatsapp.net", "Dedi", false)

	past := time.Now().Add(-time.Hour)
	future := time.Now().Add(time.Hour)
	for _, l := range []*CustomerLink{
		{Phone: "628111", CustomerID: "PLG-1", Name: "Budi Santoso", Verifikasi: "nomor_terdaftar"},
		{Phone: "628222", CustomerID: "PLG-2", Name: "Budi Lid", Verifikasi: "id_pelanggan", ExpiresAt: &future, DeviceID: dev.ID, ChatJID: "99887766@lid"},
		{Phone: "628333", CustomerID: "PLG-3", Name: "Cici Lama", Verifikasi: "id_pelanggan", ExpiresAt: &past},
	} {
		if err := db.UpsertCustomerLink(ctx, l); err != nil {
			t.Fatal(err)
		}
	}

	check := func(id int64, wantName, wantID string) {
		t.Helper()
		c, err := db.ChatByID(ctx, id)
		if err != nil {
			t.Fatal(err)
		}
		if c.CustomerName != wantName || c.CustomerID != wantID {
			t.Fatalf("chat %d: customer=%q/%q, mau %q/%q", id, c.CustomerName, c.CustomerID, wantName, wantID)
		}
	}
	check(reg.ID, "Budi Santoso", "PLG-1") // registered number, by phone in the JID
	check(lid.ID, "Budi Lid", "PLG-2")     // @lid chat, by the chat JID the link was made in
	check(exp.ID, "", "")                  // verification ran out
	check(none.ID, "", "")                 // never linked

	rows, err := db.ListChats(ctx, ChatFilter{Limit: 10})
	if err != nil {
		t.Fatal(err)
	}
	named := 0
	for _, c := range rows {
		if c.CustomerName != "" {
			named++
		}
	}
	if named != 2 {
		t.Fatalf("daftar chat dengan nama billing = %d, mau 2", named)
	}
}
