package httpapi

import (
	"context"
	"encoding/json"
	"net/http"
	"net/http/httptest"
	"strconv"
	"strings"
	"testing"
	"time"

	"github.com/ragil/myasistant/internal/store"
)

// Approving is the one action here that changes what a customer hears, so it
// is the one this test is about.
func TestKnowledgeReviewFlow(t *testing.T) {
	srv, db := newTestServer(t)
	ts := httptest.NewServer(srv.Handler())
	defer ts.Close()

	ctx := context.Background()
	sess, err := db.CreateSession(ctx, 1, time.Hour, "test", "127.0.0.1")
	if err != nil {
		t.Fatal(err)
	}
	cookie := &http.Cookie{Name: sessionCookie, Value: sess.ID}

	// A draft the learning run would have filed.
	k := &store.Knowledge{Kind: store.KnowledgeMistake, Status: store.KnowledgeDraft,
		Title: "Bot menyuruh restart padahal ONU LOS", Body: "Buat tiket gangguan, jangan suruh restart.",
		Examples: []store.KnowledgeExample{{ChatName: "Budi", Quote: "lampu los merah pak"}}}
	if err := db.CreateKnowledge(ctx, k); err != nil {
		t.Fatal(err)
	}
	id := strconv.FormatInt(k.ID, 10)

	// A draft is invisible to the assistant until approved.
	if found, _ := db.FindKnowledgeFor(ctx, "lampu los merah onu restart", 3); len(found) != 0 {
		t.Fatal("draft sudah bisa diambil untuk balasan")
	}

	code, body := apiCall(t, ts, cookie, http.MethodPost, "/api/knowledge/"+id+"/review", `{"status":"approved"}`)
	if code != http.StatusOK {
		t.Fatalf("approve status = %d (%s)", code, body)
	}
	after, _ := db.KnowledgeByID(ctx, k.ID)
	if after.Status != store.KnowledgeApproved {
		t.Fatalf("status = %q", after.Status)
	}
	if after.ReviewedBy == "" {
		t.Error("penyetuju tidak dicatat")
	}
	if found, _ := db.FindKnowledgeFor(ctx, "onu los restart modem", 3); len(found) != 1 {
		t.Errorf("entri yang disetujui belum bisa diambil: %d", len(found))
	}

	// A status nobody defined is refused rather than stored.
	if code, _ = apiCall(t, ts, cookie, http.MethodPost, "/api/knowledge/"+id+"/review", `{"status":"mungkin"}`); code != http.StatusBadRequest {
		t.Errorf("status karangan diterima: %d", code)
	}

	// The operator may write one by hand, and theirs needs no review.
	code, body = apiCall(t, ts, cookie, http.MethodPost, "/api/knowledge",
		`{"kind":"istilah","title":"ODP","body":"Kotak bagi di tiang.","category":"lainnya"}`)
	if code != http.StatusCreated {
		t.Fatalf("create status = %d (%s)", code, body)
	}
	var made store.Knowledge
	if err := json.Unmarshal([]byte(body), &made); err != nil {
		t.Fatal(err)
	}
	if made.Status != store.KnowledgeApproved || made.Source != "operator" {
		t.Errorf("entri operator = %q / %q", made.Status, made.Source)
	}

	// The stats the page draws.
	code, body = apiCall(t, ts, cookie, http.MethodGet, "/api/knowledge/stats", "")
	if code != http.StatusOK {
		t.Fatalf("stats status = %d", code)
	}
	var out struct {
		Stats struct {
			Total, Approved int
			Growth          []struct{ Day string }
		} `json:"stats"`
		Auto        bool `json:"auto"`
		AutoApprove bool `json:"autoapprove"`
		Use         bool `json:"use"`
	}
	if err := json.Unmarshal([]byte(body), &out); err != nil {
		t.Fatal(err)
	}
	if out.Stats.Total != 2 || out.Stats.Approved != 2 {
		t.Errorf("stats = %+v", out.Stats)
	}
	if len(out.Stats.Growth) == 0 {
		t.Error("grafik pertumbuhan kosong")
	}
	// The defaults the page shows: learning and using are on, publishing
	// without review is off.
	if !out.Auto || !out.Use || out.AutoApprove {
		t.Errorf("saklar default = auto:%v use:%v autoapprove:%v", out.Auto, out.Use, out.AutoApprove)
	}

	// Deleting is permanent and audited.
	if code, _ = apiCall(t, ts, cookie, http.MethodDelete, "/api/knowledge/"+id, ""); code != http.StatusOK {
		t.Errorf("delete status = %d", code)
	}
	if _, err := db.KnowledgeByID(ctx, k.ID); err == nil {
		t.Error("entri masih ada setelah dihapus")
	}
}

// Export writes the whole base as JSON; import reads it back. A re-import of
// the same file strengthens entries instead of doubling them, and a file with a
// genuinely new entry adds exactly that one.
func TestKnowledgeExportImport(t *testing.T) {
	srv, db := newTestServer(t)
	ts := httptest.NewServer(srv.Handler())
	defer ts.Close()
	cookie := loginCookie(t, db)
	ctx := context.Background()

	for _, k := range []*store.Knowledge{
		{Kind: store.KnowledgeTerm, Status: store.KnowledgeApproved, Source: "operator",
			Title: "ODP", Body: "Kotak bagi optik di tiang dekat rumah pelanggan."},
		{Kind: store.KnowledgeFAQ, Status: store.KnowledgeApproved, Source: "operator",
			Title: "Internet mati total", Body: "Cek lampu LOS; kalau merah buat tiket gangguan."},
	} {
		if err := db.CreateKnowledge(ctx, k); err != nil {
			t.Fatal(err)
		}
	}

	// Export JSON.
	code, body := apiCall(t, ts, cookie, http.MethodGet, "/api/knowledge/export", "")
	if code != http.StatusOK {
		t.Fatalf("export status = %d (%s)", code, body)
	}
	var dump struct {
		Count   int               `json:"count"`
		Entries []store.Knowledge `json:"entries"`
	}
	if err := json.Unmarshal([]byte(body), &dump); err != nil {
		t.Fatalf("decode export: %v", err)
	}
	if dump.Count != 2 || len(dump.Entries) != 2 {
		t.Fatalf("export count = %d, entries = %d", dump.Count, len(dump.Entries))
	}

	// Re-import the same dump: every entry is a near-duplicate, so all bump.
	code, body = apiCall(t, ts, cookie, http.MethodPost, "/api/knowledge/import", body)
	if code != http.StatusOK {
		t.Fatalf("import status = %d (%s)", code, body)
	}
	var res struct{ Added, Bumped, Skipped int }
	if err := json.Unmarshal([]byte(body), &res); err != nil {
		t.Fatal(err)
	}
	if res.Added != 0 || res.Bumped != 2 {
		t.Fatalf("re-import of same base = added:%d bumped:%d, mau 0/2", res.Added, res.Bumped)
	}

	// A file with one genuinely new entry adds exactly that one.
	code, body = apiCall(t, ts, cookie, http.MethodPost, "/api/knowledge/import",
		`{"entries":[{"kind":"pola","title":"Ganti nama WiFi","body":"Minta nama baru lalu konfirmasi sebelum menyetel."}]}`)
	if code != http.StatusOK {
		t.Fatalf("import baru status = %d (%s)", code, body)
	}
	if err := json.Unmarshal([]byte(body), &res); err != nil {
		t.Fatal(err)
	}
	if res.Added != 1 {
		t.Fatalf("import entri baru = added:%d, mau 1", res.Added)
	}

	// The base now holds three; imported entries are owned by the operator.
	rows, err := db.ListKnowledge(ctx, store.KnowledgeFilter{})
	if err != nil {
		t.Fatal(err)
	}
	if len(rows) != 3 {
		t.Fatalf("total entri = %d, mau 3", len(rows))
	}

	// A bare JSON array is accepted too, and CSV export carries a header row.
	code, _ = apiCall(t, ts, cookie, http.MethodPost, "/api/knowledge/import",
		`[{"kind":"faq","title":"Jam operasional","body":"24 jam, kecuali gangguan massal."}]`)
	if code != http.StatusOK {
		t.Fatalf("import array status = %d", code)
	}
	code, body = apiCall(t, ts, cookie, http.MethodGet, "/api/knowledge/export?format=csv", "")
	if code != http.StatusOK || !strings.Contains(body, "id,kind,title,body") {
		t.Fatalf("csv export = %d, mau header kolom (%.60s)", code, body)
	}
}

// Learning needs the AI engine; without it the page has to say so rather than
// appear to work.
func TestKnowledgeLearnWithoutEngine(t *testing.T) {
	srv, db := newTestServer(t)
	ts := httptest.NewServer(srv.Handler())
	defer ts.Close()

	sess, err := db.CreateSession(context.Background(), 1, time.Hour, "test", "127.0.0.1")
	if err != nil {
		t.Fatal(err)
	}
	cookie := &http.Cookie{Name: sessionCookie, Value: sess.ID}
	code, body := apiCall(t, ts, cookie, http.MethodPost, "/api/knowledge/learn", `{}`)
	if code != http.StatusServiceUnavailable {
		t.Fatalf("status = %d (%s), mau 503", code, body)
	}
	if !strings.Contains(body, "AI") {
		t.Errorf("pesan tidak menyebut yang kurang: %s", body)
	}
}

func TestKnowledgeNeedsASession(t *testing.T) {
	srv, _ := newTestServer(t)
	ts := httptest.NewServer(srv.Handler())
	defer ts.Close()

	for _, path := range []string{"/api/knowledge", "/api/knowledge/stats"} {
		req, _ := http.NewRequest(http.MethodGet, ts.URL+path, nil)
		req.Header.Set("X-Requested-With", "fetch")
		res, err := http.DefaultClient.Do(req)
		if err != nil {
			t.Fatal(err)
		}
		_ = res.Body.Close()
		if res.StatusCode != http.StatusUnauthorized {
			t.Errorf("%s status = %d, mau 401: isi chat bukan hal publik", path, res.StatusCode)
		}
	}
}

// TestKnowledgeIntervalSetting covers the settable learning period end to end:
// the stats endpoint reports it with the next run, the settings endpoint
// accepts a sane value and refuses the rest.
func TestKnowledgeIntervalSetting(t *testing.T) {
	srv, db := newTestServer(t)
	ts := httptest.NewServer(srv.Handler())
	defer ts.Close()
	cookie := loginCookie(t, db)
	ctx := context.Background()

	read := func() map[string]any {
		t.Helper()
		code, body := apiCall(t, ts, cookie, http.MethodGet, "/api/knowledge/stats", "")
		if code != http.StatusOK {
			t.Fatalf("stats: %d %s", code, body)
		}
		var out map[string]any
		if err := json.Unmarshal([]byte(body), &out); err != nil {
			t.Fatalf("decode: %v (%s)", err, body)
		}
		return out
	}

	// Default: a day, and no next run yet because nothing has ever learned.
	out := read()
	if out["interval_hours"] != float64(24) {
		t.Fatalf("periode bawaan = %v", out["interval_hours"])
	}
	if out["next_learn"] != nil {
		t.Fatalf("next_learn seharusnya kosong sebelum pernah belajar: %v", out["next_learn"])
	}
	if out["interval_min"] != float64(1) || out["interval_max"] != float64(168) {
		t.Fatalf("batas periode = %v..%v", out["interval_min"], out["interval_max"])
	}

	// An operator sets six hours; the next run is six hours after the last.
	if code, body := apiCall(t, ts, cookie, http.MethodPut, "/api/settings",
		`{"knowledge.interval_hours":"6"}`); code != http.StatusOK {
		t.Fatalf("simpan periode: %d %s", code, body)
	}
	last := time.Now().Add(-time.Hour).UTC().Truncate(time.Second)
	if err := db.SetSetting(ctx, "knowledge.last_learn_at", last.Format(time.RFC3339)); err != nil {
		t.Fatal(err)
	}
	out = read()
	if out["interval_hours"] != float64(6) {
		t.Fatalf("periode = %v", out["interval_hours"])
	}
	nextRaw, _ := out["next_learn"].(string)
	next, err := time.Parse(time.RFC3339, nextRaw)
	if err != nil {
		t.Fatalf("next_learn = %q: %v", nextRaw, err)
	}
	if got := next.Sub(last); got != 6*time.Hour {
		t.Fatalf("next_learn - terakhir = %v, mau 6 jam", got)
	}

	// Learning switched off: the page must not promise a next run.
	if code, body := apiCall(t, ts, cookie, http.MethodPut, "/api/settings",
		`{"knowledge.auto":"false"}`); code != http.StatusOK {
		t.Fatalf("matikan belajar: %d %s", code, body)
	}
	if out = read(); out["next_learn"] != nil || out["auto"] != false {
		t.Fatalf("dimatikan tetapi masih menjanjikan jadwal: auto=%v next=%v", out["auto"], out["next_learn"])
	}
	// The period itself survives the switch, so turning learning back on does
	// not silently fall back to daily.
	if out["interval_hours"] != float64(6) {
		t.Fatalf("periode hilang setelah dimatikan: %v", out["interval_hours"])
	}

	// Out-of-range and non-numeric values are refused, not clamped silently.
	for _, bad := range []string{"0", "-3", "169", "satu jam", "6,5"} {
		code, body := apiCall(t, ts, cookie, http.MethodPut, "/api/settings",
			`{"knowledge.interval_hours":`+strconv.Quote(bad)+`}`)
		if code != http.StatusBadRequest {
			t.Errorf("periode %q diterima: %d %s", bad, code, body)
		}
	}
	if out = read(); out["interval_hours"] != float64(6) {
		t.Fatalf("nilai lama ikut berubah setelah ditolak: %v", out["interval_hours"])
	}
}
