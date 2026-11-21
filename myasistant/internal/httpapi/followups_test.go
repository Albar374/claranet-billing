package httpapi

import (
	"context"
	"encoding/json"
	"net/http"
	"net/http/httptest"
	"strconv"
	"strings"
	"testing"

	"github.com/ragil/myasistant/internal/store"
)

func TestFollowupCRUD(t *testing.T) {
	srv, db := newTestServer(t)
	ts := httptest.NewServer(srv.Handler())
	defer ts.Close()
	cookie := loginCookie(t, db)
	ctx := context.Background()

	// Manual create needs an issue and some identity.
	code, resp := apiCall(t, ts, cookie, http.MethodPost, "/api/followups", `{"customer_name":"Budi"}`)
	if code != http.StatusBadRequest {
		t.Fatalf("tanpa kendala: %d %s", code, resp)
	}
	code, resp = apiCall(t, ts, cookie, http.MethodPost, "/api/followups",
		`{"customer_name":"Budi","customer_id":"PLG-007","phone":"628111222","address":"Jl. Melati 3","area":"POP Cibinong",
		  "issue":"Internet mati","conn_status":"offline","ip":"10.0.0.7","signal":"-28 dBm","category":"gangguan","priority":"tinggi"}`)
	if code != http.StatusCreated {
		t.Fatalf("create: %d %s", code, resp)
	}
	var f store.Followup
	_ = json.Unmarshal([]byte(resp), &f)
	if f.ID == 0 || f.Source != "manual" || f.Status != "open" || f.Area != "POP Cibinong" {
		t.Fatalf("row = %+v", f)
	}

	// Search hits the customer id, the address and the ip.
	for _, q := range []string{"plg-007", "melati", "10.0.0.7", "Budi", "628111"} {
		code, resp = apiCall(t, ts, cookie, http.MethodGet, "/api/followups?q="+q, "")
		if code != http.StatusOK || !strings.Contains(resp, `"customer_id":"PLG-007"`) {
			t.Errorf("cari %q: %d %s", q, code, resp)
		}
	}
	code, resp = apiCall(t, ts, cookie, http.MethodGet, "/api/followups?q=tidakada", "")
	if code != http.StatusOK || !strings.Contains(resp, `"items":[]`) || !strings.Contains(resp, `"total":0`) {
		t.Errorf("cari kosong: %d %s", code, resp)
	}
	// Facet filters narrow; a wrong value is refused.
	for _, q := range []string{"category=gangguan", "priority=tinggi", "conn=offline", "from=2020-01-01", "to=2099-12-31"} {
		code, resp = apiCall(t, ts, cookie, http.MethodGet, "/api/followups?"+q, "")
		if code != http.StatusOK || !strings.Contains(resp, `"total":1`) {
			t.Errorf("filter %s: %d %s", q, code, resp)
		}
	}
	for _, q := range []string{"category=tagihan", "priority=rendah", "conn=online", "conn=none", "to=2020-01-01"} {
		code, resp = apiCall(t, ts, cookie, http.MethodGet, "/api/followups?"+q, "")
		if code != http.StatusOK || !strings.Contains(resp, `"total":0`) {
			t.Errorf("filter %s harus kosong: %d %s", q, code, resp)
		}
	}
	for _, q := range []string{"category=x", "priority=urgent", "conn=mati", "from=kemarin", "from=2026-02-02&to=2026-01-01"} {
		if code, _ = apiCall(t, ts, cookie, http.MethodGet, "/api/followups?"+q, ""); code != http.StatusBadRequest {
			t.Errorf("filter %s: %d, mau 400", q, code)
		}
	}
	// Paging carries the total and respects the offset.
	code, resp = apiCall(t, ts, cookie, http.MethodGet, "/api/followups?limit=1&offset=1", "")
	if code != http.StatusOK || !strings.Contains(resp, `"items":[]`) || !strings.Contains(resp, `"total":1`) {
		t.Errorf("paging: %d %s", code, resp)
	}
	// The PDF export answers with a real PDF and the download header.
	req, _ := http.NewRequest(http.MethodGet, ts.URL+"/api/followups/export.pdf?q=melati", nil)
	req.AddCookie(cookie)
	res, err := http.DefaultClient.Do(req)
	if err != nil {
		t.Fatal(err)
	}
	pdfBytes := make([]byte, 5)
	_, _ = res.Body.Read(pdfBytes)
	_ = res.Body.Close()
	if res.StatusCode != http.StatusOK || res.Header.Get("Content-Type") != "application/pdf" ||
		!strings.HasPrefix(res.Header.Get("Content-Disposition"), "attachment") || string(pdfBytes) != "%PDF-" {
		t.Errorf("export: %d %q %q %q", res.StatusCode, res.Header.Get("Content-Type"), res.Header.Get("Content-Disposition"), pdfBytes)
	}
	if res, err = http.Get(ts.URL + "/api/followups/export.pdf"); err == nil {
		_ = res.Body.Close()
		if res.StatusCode == http.StatusOK {
			t.Error("ekspor tanpa sesi harus ditolak")
		}
	}

	// Invalid values are refused.
	id := strconv.FormatInt(f.ID, 10)
	for name, body := range map[string]string{
		"status ngawur":   `{"status":"selesai"}`,
		"koneksi ngawur":  `{"conn_status":"mati"}`,
		"kategori ngawur": `{"category":"x"}`,
	} {
		if code, resp = apiCall(t, ts, cookie, http.MethodPatch, "/api/followups/"+id, body); code != http.StatusBadRequest {
			t.Errorf("%s: %d %s", name, code, resp)
		}
	}

	// Done records who and when; the active list drops it; "all" keeps it.
	code, resp = apiCall(t, ts, cookie, http.MethodPost, "/api/followups/"+id+"/status", `{"status":"done","note":"kabel diganti"}`)
	if code != http.StatusOK {
		t.Fatalf("status: %d %s", code, resp)
	}
	got, _ := db.FollowupByID(ctx, f.ID)
	if got.Status != "done" || got.ResolvedAt == nil || got.ResolvedBy == "" || got.Note != "kabel diganti" {
		t.Fatalf("after done = %+v", got)
	}
	code, resp = apiCall(t, ts, cookie, http.MethodGet, "/api/followups", "")
	if code != http.StatusOK || !strings.Contains(resp, `"total":0`) {
		t.Errorf("daftar aktif masih memuat yang selesai: %s", resp)
	}
	code, resp = apiCall(t, ts, cookie, http.MethodGet, "/api/followups?status=all", "")
	if code != http.StatusOK || !strings.Contains(resp, `"status":"done"`) {
		t.Errorf("daftar semua: %d %s", code, resp)
	}
	// Reopen clears the resolution.
	code, _ = apiCall(t, ts, cookie, http.MethodPost, "/api/followups/"+id+"/status", `{"status":"open"}`)
	if code != http.StatusOK {
		t.Fatalf("reopen: %d", code)
	}
	got, _ = db.FollowupByID(ctx, f.ID)
	if got.ResolvedAt != nil || got.ResolvedBy != "" {
		t.Errorf("reopen tidak membersihkan: %+v", got)
	}

	// The stats carry the open count for the sidebar badge.
	code, resp = apiCall(t, ts, cookie, http.MethodGet, "/api/stats", "")
	if code != http.StatusOK || !strings.Contains(resp, `"open_followups":1`) {
		t.Errorf("stats: %d %s", code, resp)
	}

	// Delete is admin-only; the seeded account is admin.
	code, _ = apiCall(t, ts, cookie, http.MethodDelete, "/api/followups/"+id, "")
	if code != http.StatusOK {
		t.Fatalf("delete: %d", code)
	}
	if _, err := db.FollowupByID(ctx, f.ID); err == nil {
		t.Fatal("baris masih ada setelah dihapus")
	}

	// The page itself renders for a signed-in user.
	req, _ = http.NewRequest(http.MethodGet, ts.URL+"/followups", nil)
	req.AddCookie(cookie)
	res, err = http.DefaultClient.Do(req)
	if err != nil {
		t.Fatal(err)
	}
	defer res.Body.Close()
	if res.StatusCode != http.StatusOK {
		t.Fatalf("halaman: %d", res.StatusCode)
	}
}
