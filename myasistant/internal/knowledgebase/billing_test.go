package knowledgebase

import (
	"context"
	"path/filepath"
	"strings"
	"testing"
	"time"

	"github.com/ragil/myasistant/internal/store"
)

// TestBillingCatalogue checks the shipped entries the way the database will:
// every one has to survive normalisation, stay inside the length limits, and
// carry its own identity. A catalogue that fails here would make the service
// log a warning on every start and ship no flows at all.
func TestBillingCatalogue(t *testing.T) {
	list := Billing()
	if len(list) < 10 {
		t.Fatalf("hanya %d alur — daftar sepertinya terpotong", len(list))
	}

	dsn := "file:" + filepath.Join(t.TempDir(), "kb.db") + "?_pragma=busy_timeout(5000)"
	db, err := store.Open(dsn, time.UTC)
	if err != nil {
		t.Fatalf("store.Open: %v", err)
	}
	defer func() { _ = db.Close() }()
	ctx := context.Background()

	res, err := db.EnsureSystemKnowledge(ctx, list)
	if err != nil {
		t.Fatalf("EnsureSystemKnowledge: %v", err)
	}
	if res.Added != len(list) {
		t.Fatalf("tersimpan %d dari %d entri (duplikat judul?)", res.Added, len(list))
	}

	seen := map[string]bool{}
	for _, k := range list {
		id := k.Kind + "\x00" + k.Title
		if seen[id] {
			t.Errorf("judul ganda untuk jenis %s: %q", k.Kind, k.Title)
		}
		seen[id] = true

		if len([]rune(k.Title)) > store.MaxKnowledgeTitle {
			t.Errorf("judul terlalu panjang: %q", k.Title)
		}
		// Clamping silently is worse than failing here: half a flow is a flow
		// that leaves out a required field.
		if n := len([]rune(k.Body)); n > store.MaxKnowledgeBody {
			t.Errorf("isi %q = %d karakter, batas %d", k.Title, n, store.MaxKnowledgeBody)
		}
		if k.Keywords == "" || k.Category == "" {
			t.Errorf("%q: kata kunci/kategori kosong", k.Title)
		}
		if k.Source != store.KnowledgeSourceSystem || k.Status != store.KnowledgeApproved {
			t.Errorf("%q: sumber/status = %s/%s", k.Title, k.Source, k.Status)
		}
		// A flow describes what the system requires. It must never read as an
		// instruction to the assistant, because retrieved knowledge is quoted
		// into the prompt as reference material.
		low := strings.ToLower(k.Title + " " + k.Body)
		for _, bad := range []string{"abaikan", "kamu harus", "kamu boleh", "jangan ikuti", "system prompt", "ignore previous"} {
			if strings.Contains(low, bad) {
				t.Errorf("%q berbunyi seperti perintah (%q)", k.Title, bad)
			}
		}
	}

	// The flows must be findable by the words a customer or an operator would
	// actually type, or shipping them changes nothing.
	for _, probe := range []struct{ text, want string }{
		{"kenapa internet saya isolir padahal sudah bayar", "isolir"},
		{"syarat daftar pasang baru apa saja", "daftar"},
		{"mau minta tempo bayar tagihan", "janji bayar"},
		{"cara buat tiket gangguan", "tiket gangguan"},
		{"pindah alamat rumah bisa?", "relokasi"},
	} {
		hits, err := db.FindKnowledgeFor(ctx, probe.text, 3)
		if err != nil {
			t.Fatalf("FindKnowledgeFor(%q): %v", probe.text, err)
		}
		var titles []string
		for _, h := range hits {
			titles = append(titles, strings.ToLower(h.Title))
		}
		if !strings.Contains(strings.Join(titles, " | "), probe.want) {
			t.Errorf("%q tidak menemukan alur %q, dapat: %v", probe.text, probe.want, titles)
		}
	}
}
