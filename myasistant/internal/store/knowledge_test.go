package store

import (
	"context"
	"strings"
	"testing"
)

func addKnow(t *testing.T, db *DB, kind, title, body, status string) *Knowledge {
	t.Helper()
	k := &Knowledge{Kind: kind, Title: title, Body: body, Status: status, Category: "gangguan"}
	if err := db.CreateKnowledge(context.Background(), k); err != nil {
		t.Fatalf("create %q: %v", title, err)
	}
	return k
}

// The keyword index decides what gets retrieved, so the words that match
// everything have to be gone from it.
func TestKnowledgeKeywords(t *testing.T) {
	got := KnowledgeKeywords("Internet saya mati total sejak pagi", "Cek lampu LOS pada ONU")
	for _, want := range []string{"internet", "mati", "total", "pagi", "lampu", "onu"} {
		if !strings.Contains(got, want) {
			t.Errorf("kata %q hilang dari %q", want, got)
		}
	}
	for _, bad := range []string{"saya", "pada", "yang"} {
		if strings.Contains(got, " "+bad+" ") || strings.HasPrefix(got, bad+" ") {
			t.Errorf("stop word %q ikut terindeks: %q", bad, got)
		}
	}
	// Two-letter noise and duplicates are dropped, and the result is stable.
	if KnowledgeKeywords("ya ya ok internet") != KnowledgeKeywords("internet ok ya") {
		t.Error("urutan kata mengubah hasil; indeks harus stabil")
	}
}

func TestCreateKnowledgeValidates(t *testing.T) {
	ctx := context.Background()
	db := testDB(t)

	if err := db.CreateKnowledge(ctx, &Knowledge{Kind: "karangan", Title: "a", Body: "b"}); err == nil {
		t.Error("jenis yang tidak dikenal harus ditolak")
	}
	if err := db.CreateKnowledge(ctx, &Knowledge{Kind: KnowledgeFAQ, Title: "  ", Body: "b"}); err == nil {
		t.Error("judul kosong harus ditolak")
	}
	if err := db.CreateKnowledge(ctx, &Knowledge{Kind: KnowledgeFAQ, Title: "a", Body: " "}); err == nil {
		t.Error("isi kosong harus ditolak")
	}
	// An unknown status becomes a draft rather than slipping through as
	// approved: nothing reaches a customer by accident.
	k := &Knowledge{Kind: KnowledgeFAQ, Title: "Internet mati", Body: "Cek LOS", Status: "apa_saja"}
	if err := db.CreateKnowledge(ctx, k); err != nil {
		t.Fatal(err)
	}
	if k.Status != KnowledgeDraft {
		t.Errorf("status = %q, mau draft", k.Status)
	}
	if k.Keywords == "" {
		t.Error("kata kunci tidak dibangun saat menyimpan")
	}
	long := strings.Repeat("x", MaxKnowledgeBody+500)
	k2 := &Knowledge{Kind: KnowledgeFAQ, Title: long, Body: long}
	if err := db.CreateKnowledge(ctx, k2); err != nil {
		t.Fatal(err)
	}
	if len([]rune(k2.Title)) > MaxKnowledgeTitle || len([]rune(k2.Body)) > MaxKnowledgeBody {
		t.Error("panjang entri tidak dibatasi; entri ikut ke dalam prompt")
	}
}

// Retrieval is what puts knowledge in front of a customer, so the rule that
// only approved entries qualify is the one that matters most.
func TestFindKnowledgeForOnlyApproved(t *testing.T) {
	ctx := context.Background()
	db := testDB(t)

	approved := addKnow(t, db, KnowledgeFAQ, "Internet mati total setelah hujan",
		"Cek lampu LOS di ONU, kalau merah laporkan gangguan.", KnowledgeApproved)
	addKnow(t, db, KnowledgeFAQ, "Internet mati karena kabel digigit tikus",
		"Jangan dipakai, ini masih draft.", KnowledgeDraft)
	addKnow(t, db, KnowledgeTerm, "ODP adalah titik distribusi", "Kotak bagi di tiang.", KnowledgeApproved)

	got, err := db.FindKnowledgeFor(ctx, "pak internet saya mati total nih sejak hujan tadi", 3)
	if err != nil {
		t.Fatalf("find: %v", err)
	}
	if len(got) == 0 {
		t.Fatal("tidak ada entri yang cocok padahal kata kuncinya sama")
	}
	if got[0].ID != approved.ID {
		t.Errorf("entri pertama = %q, mau yang paling banyak kata cocok", got[0].Title)
	}
	for _, k := range got {
		if k.Status != KnowledgeApproved {
			t.Fatalf("entri %q berstatus %q ikut terambil", k.Title, k.Status)
		}
	}
	// A question about something else retrieves nothing rather than the
	// nearest entry: an irrelevant block in the prompt is worse than none.
	if other, _ := db.FindKnowledgeFor(ctx, "berapa harga paket bulanan", 3); len(other) != 0 {
		t.Errorf("pertanyaan tak berkaitan mengambil %d entri", len(other))
	}
	if none, _ := db.FindKnowledgeFor(ctx, "   ", 3); len(none) != 0 {
		t.Error("teks kosong tidak boleh mengambil apa pun")
	}
}

// A second learning run must recognise what it already wrote, or the base
// fills with the same lesson in five wordings and nobody reviews it.
func TestSimilarKnowledgeFindsTheSameLesson(t *testing.T) {
	ctx := context.Background()
	db := testDB(t)
	first := addKnow(t, db, KnowledgeMistake, "Bot menyuruh pelanggan restart modem padahal ONU LOS",
		"Kalau LOS merah, jangan suruh restart; langsung buat tiket gangguan.", KnowledgeApproved)

	same, err := db.SimilarKnowledge(ctx, KnowledgeMistake,
		"Bot menyuruh restart modem padahal ONU sedang LOS",
		"Jangan suruh restart kalau LOS merah, buat tiket gangguan.")
	if err != nil {
		t.Fatalf("similar: %v", err)
	}
	if same == nil || same.ID != first.ID {
		t.Fatalf("entri serupa tidak ditemukan: %+v", same)
	}
	// A different lesson of the same kind is not a duplicate.
	other, _ := db.SimilarKnowledge(ctx, KnowledgeMistake,
		"Bot menyebut nominal tagihan tanpa verifikasi",
		"Minta ID pelanggan dulu sebelum menyebut angka tagihan.")
	if other != nil {
		t.Errorf("pelajaran berbeda dianggap duplikat: %q", other.Title)
	}
	// And neither is the same wording under a different kind.
	if x, _ := db.SimilarKnowledge(ctx, KnowledgeFAQ, first.Title, first.Body); x != nil {
		t.Error("jenis berbeda tidak boleh dianggap duplikat")
	}
}

func TestKnowledgeStatsAndUsage(t *testing.T) {
	ctx := context.Background()
	db := testDB(t)
	a := addKnow(t, db, KnowledgeFAQ, "Internet mati", "Cek LOS.", KnowledgeApproved)
	addKnow(t, db, KnowledgeMistake, "Salah menyebut tagihan", "Verifikasi dulu.", KnowledgeDraft)
	addKnow(t, db, KnowledgeTerm, "ODP", "Kotak bagi.", KnowledgeRejected)

	if err := db.MarkKnowledgeUsed(ctx, []int64{a.ID, a.ID}); err != nil {
		t.Fatalf("mark used: %v", err)
	}
	st, err := db.KnowledgeStatsFor(ctx, 7)
	if err != nil {
		t.Fatalf("stats: %v", err)
	}
	if st.Total != 3 || st.Approved != 1 || st.Draft != 1 || st.Rejected != 1 {
		t.Fatalf("hitungan status = %+v", st)
	}
	if st.Uses != 2 || st.InUse != 1 {
		t.Errorf("pemakaian = %d entri terpakai %d kali", st.InUse, st.Uses)
	}
	if len(st.Growth) != 7 {
		t.Errorf("grafik pertumbuhan = %d hari, mau 7 (termasuk hari kosong)", len(st.Growth))
	}
	if len(st.ByKind) == 0 {
		t.Error("komposisi jenis kosong")
	}
	// Bumping evidence keeps one row instead of adding another.
	if err := db.BumpKnowledgeHits(ctx, a.ID, 2, &KnowledgeExample{ChatName: "Budi", Quote: "internet mati lagi"}); err != nil {
		t.Fatalf("bump: %v", err)
	}
	again, _ := db.KnowledgeByID(ctx, a.ID)
	if again.Hits != 3 || len(again.Examples) != 1 {
		t.Fatalf("bukti = %d hits, %d contoh", again.Hits, len(again.Examples))
	}
}

func TestListKnowledgePutsDraftsFirst(t *testing.T) {
	ctx := context.Background()
	db := testDB(t)
	addKnow(t, db, KnowledgeFAQ, "Sudah disetujui", "x", KnowledgeApproved)
	addKnow(t, db, KnowledgeFAQ, "Menunggu review", "y", KnowledgeDraft)

	rows, err := db.ListKnowledge(ctx, KnowledgeFilter{})
	if err != nil {
		t.Fatalf("list: %v", err)
	}
	if len(rows) != 2 || rows[0].Status != KnowledgeDraft {
		t.Fatalf("urutan = %+v; draft harus di atas karena itu yang perlu tindakan", rows)
	}
	only, _ := db.ListKnowledge(ctx, KnowledgeFilter{Status: KnowledgeApproved})
	if len(only) != 1 || only[0].Status != KnowledgeApproved {
		t.Errorf("saringan status tidak bekerja: %+v", only)
	}
	found, _ := db.ListKnowledge(ctx, KnowledgeFilter{Search: "menunggu"})
	if len(found) != 1 {
		t.Errorf("pencarian = %d hasil", len(found))
	}
}
