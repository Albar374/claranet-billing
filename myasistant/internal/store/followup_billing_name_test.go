package store

import (
	"context"
	"testing"
	"time"
)

func TestFollowupAndReportUseBillingNameOnceLinked(t *testing.T) {
	db := testDB(t)
	ctx := context.Background()

	f := &Followup{ChatID: 5, ChatJID: "628555@s.whatsapp.net", Phone: "628555", CustomerName: "nama wa", Issue: "lemot", Category: "gangguan"}
	if err := db.CreateFollowup(ctx, f); err != nil {
		t.Fatal(err)
	}
	g := &Followup{ChatID: 6, ChatJID: "777@lid", Phone: "", CustomerName: "~profil", Issue: "mati", Category: "gangguan"}
	if err := db.CreateFollowup(ctx, g); err != nil {
		t.Fatal(err)
	}
	// Not linked yet: the stored name stands.
	if r, _ := db.FollowupByID(ctx, f.ID); r.CustomerName != "nama wa" {
		t.Fatalf("sebelum tertaut: %q", r.CustomerName)
	}

	future := time.Now().Add(time.Hour)
	for _, l := range []*CustomerLink{
		{Phone: "628555", CustomerID: "PLG-55", Name: "Siti Aminah", Verifikasi: "nomor_terdaftar"},
		{Phone: "628777", CustomerID: "PLG-77", Name: "Tono Lid", Verifikasi: "id_pelanggan", ExpiresAt: &future, ChatJID: "777@lid"},
	} {
		if err := db.UpsertCustomerLink(ctx, l); err != nil {
			t.Fatal(err)
		}
	}
	r, _ := db.FollowupByID(ctx, f.ID)
	if r.CustomerName != "Siti Aminah" || r.CustomerID != "PLG-55" {
		t.Fatalf("tindak lanjut tidak memakai nama billing: %q %q", r.CustomerName, r.CustomerID)
	}
	if r, _ := db.FollowupByID(ctx, g.ID); r.CustomerName != "Tono Lid" {
		t.Fatalf("chat @lid tidak memakai nama billing: %q", r.CustomerName)
	}
	rows, err := db.ListFollowups(ctx, FollowupFilter{Status: "active", Limit: 10})
	if err != nil || len(rows) != 2 {
		t.Fatalf("list: %d %v", len(rows), err)
	}
	rep, err := db.ChatReportFor(ctx, time.Now().Add(-time.Hour), time.Now().Add(time.Hour), "")
	if err != nil {
		t.Fatal(err)
	}
	found := false
	for _, it := range rep.Items {
		if it.ID == f.ID {
			found = true
			if it.CustomerName != "Siti Aminah" || it.CustomerID != "PLG-55" {
				t.Fatalf("laporan chat tidak memakai nama billing: %q %q", it.CustomerName, it.CustomerID)
			}
		}
	}
	if !found {
		t.Fatalf("baris tidak masuk laporan chat")
	}
}
