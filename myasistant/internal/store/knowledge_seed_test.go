package store

import (
	"context"
	"testing"
)

// TestEnsureSystemKnowledge covers the one rule that matters here: the shipped
// text stays correctable, and an operator's version is never overwritten.
func TestEnsureSystemKnowledge(t *testing.T) {
	db := testDB(t)
	ctx := context.Background()

	want := []*Knowledge{
		{Kind: KnowledgeFlow, Title: "Alur isolir", Category: "tagihan", Body: "Isolir setelah tiga hari."},
		{Kind: KnowledgeTerm, Title: "ODP", Category: "gangguan", Body: "Titik distribusi di tiang."},
	}
	res, err := db.EnsureSystemKnowledge(ctx, want)
	if err != nil {
		t.Fatalf("seed pertama: %v", err)
	}
	if res.Added != 2 || res.Updated != 0 {
		t.Fatalf("seed pertama = %+v", res)
	}
	list, err := db.ListKnowledge(ctx, KnowledgeFilter{})
	if err != nil || len(list) != 2 {
		t.Fatalf("daftar = %d (%v)", len(list), err)
	}
	for _, k := range list {
		if k.Source != KnowledgeSourceSystem || k.Status != KnowledgeApproved {
			t.Fatalf("entri bawaan = %+v", k)
		}
		if k.Keywords == "" {
			t.Fatalf("kata kunci kosong: %+v", k)
		}
	}

	// Seeding again changes nothing at all.
	if res, err = db.EnsureSystemKnowledge(ctx, want); err != nil || res.Added != 0 || res.Updated != 0 || res.Kept != 2 {
		t.Fatalf("seed kedua = %+v (%v)", res, err)
	}

	// A corrected flow reaches the row that nobody has touched.
	want[0].Body = "Isolir setelah toleransi keterlambatan."
	if res, err = db.EnsureSystemKnowledge(ctx, want); err != nil || res.Updated != 1 || res.Kept != 1 {
		t.Fatalf("koreksi = %+v (%v)", res, err)
	}
	got := findByTitle(t, db, "Alur isolir")
	if got.Body != "Isolir setelah toleransi keterlambatan." {
		t.Fatalf("isi tidak ikut terkoreksi: %q", got.Body)
	}

	// An operator edit takes the row over: the next seed must not undo it.
	got.Body = "Isolir hanya setelah ditelepon dulu."
	got.ReviewedBy = "admin"
	if err := db.UpdateKnowledge(ctx, got); err != nil {
		t.Fatalf("UpdateKnowledge: %v", err)
	}
	want[0].Body = "Isolir setelah toleransi keterlambatan."
	if res, err = db.EnsureSystemKnowledge(ctx, want); err != nil || res.Updated != 0 || res.Kept != 2 {
		t.Fatalf("seed setelah diedit operator = %+v (%v)", res, err)
	}
	if got = findByTitle(t, db, "Alur isolir"); got.Body != "Isolir hanya setelah ditelepon dulu." {
		t.Fatalf("edit operator tertimpa: %q", got.Body)
	}

	// A rejected shipped entry stays rejected — the seeder never re-approves
	// something an operator threw out.
	term := findByTitle(t, db, "ODP")
	if err := db.SetKnowledgeStatus(ctx, term.ID, KnowledgeRejected, "admin"); err != nil {
		t.Fatalf("SetKnowledgeStatus: %v", err)
	}
	if _, err = db.EnsureSystemKnowledge(ctx, want); err != nil {
		t.Fatalf("seed setelah ditolak: %v", err)
	}
	if term = findByTitle(t, db, "ODP"); term.Status != KnowledgeRejected {
		t.Fatalf("status entri yang ditolak = %q", term.Status)
	}
	if n := len(mustList(t, db)); n != 2 {
		t.Fatalf("entri ganda muncul: %d", n)
	}
}

func findByTitle(t *testing.T, db *DB, title string) *Knowledge {
	t.Helper()
	for _, k := range mustList(t, db) {
		if k.Title == title {
			return k
		}
	}
	t.Fatalf("entri %q tidak ada", title)
	return nil
}

func mustList(t *testing.T, db *DB) []*Knowledge {
	t.Helper()
	list, err := db.ListKnowledge(context.Background(), KnowledgeFilter{Limit: 100})
	if err != nil {
		t.Fatalf("ListKnowledge: %v", err)
	}
	return list
}
