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

func TestChatReportAndProspectsAPI(t *testing.T) {
	srv, db := newTestServer(t)
	ts := httptest.NewServer(srv.Handler())
	defer ts.Close()
	cookie := loginCookie(t, db)
	ctx := context.Background()
	c := seedChat(t, db)
	_ = db.SaveMessage(ctx, &store.Message{DeviceID: c.DeviceID, ChatID: c.ID, ChatJID: c.JID, WAMessageID: "r1", Body: "mati", Source: store.SourceIncoming, Timestamp: time.Now()})
	_ = db.SaveMessage(ctx, &store.Message{DeviceID: c.DeviceID, ChatID: c.ID, ChatJID: c.JID, WAMessageID: "r2", FromMe: true, Body: "ok", Source: store.SourceAI, Timestamp: time.Now()})
	_ = db.CreateFollowup(ctx, &store.Followup{ChatID: c.ID, CustomerName: "Budi", Category: "gangguan", Kind: "redaman", Cause: "kabel tertekuk", Issue: "mati", Status: store.FollowupOpen})

	code, resp := apiCall(t, ts, cookie, http.MethodGet, "/api/reports/chat", "")
	if code != http.StatusOK || !strings.Contains(resp, `"chats":1`) || !strings.Contains(resp, `"unhandled":1`) || !strings.Contains(resp, `"label":"Redaman tinggi"`) {
		t.Errorf("laporan: %d %s", code, resp)
	}
	code, resp = apiCall(t, ts, cookie, http.MethodGet, "/api/reports/chat?status=done", "")
	if code != http.StatusOK || !strings.Contains(resp, `"problems":0`) || !strings.Contains(resp, `"unhandled":1`) || !strings.Contains(resp, `"status":"done"`) {
		t.Errorf("filter selesai: %d %s", code, resp)
	}
	if code, _ = apiCall(t, ts, cookie, http.MethodGet, "/api/reports/chat?status=nanti", ""); code != http.StatusBadRequest {
		t.Errorf("status ngawur: %d", code)
	}
	req, _ := http.NewRequest(http.MethodGet, ts.URL+"/api/reports/chat/export.pdf?status=open", nil)
	req.AddCookie(cookie)
	res, err := http.DefaultClient.Do(req)
	if err != nil {
		t.Fatal(err)
	}
	head := make([]byte, 5)
	_, _ = res.Body.Read(head)
	_ = res.Body.Close()
	if res.StatusCode != http.StatusOK || res.Header.Get("Content-Type") != "application/pdf" || string(head) != "%PDF-" ||
		!strings.Contains(res.Header.Get("Content-Disposition"), "-open.pdf") {
		t.Errorf("export: %d %q %q %q", res.StatusCode, res.Header.Get("Content-Type"), res.Header.Get("Content-Disposition"), head)
	}
	for _, q := range []string{"from=kemarin", "from=2026-02-02&to=2026-01-01", "from=2020-01-01&to=2026-12-31"} {
		if code, _ = apiCall(t, ts, cookie, http.MethodGet, "/api/reports/chat?"+q, ""); code != http.StatusBadRequest {
			t.Errorf("rentang %s: %d, mau 400", q, code)
		}
	}

	// Prospects.
	if code, resp = apiCall(t, ts, cookie, http.MethodPost, "/api/prospects", `{"address":"x"}`); code != http.StatusBadRequest {
		t.Errorf("tanpa nama/nomor: %d %s", code, resp)
	}
	code, resp = apiCall(t, ts, cookie, http.MethodPost, "/api/prospects", `{"name":"Dedi","phone":"0812 999 888","address":"Jl. Mawar","area":"Cibinong","package":"50 Mbps"}`)
	if code != http.StatusCreated {
		t.Fatalf("create: %d %s", code, resp)
	}
	var p store.Prospect
	_ = json.Unmarshal([]byte(resp), &p)
	if p.Phone != "62812999888" || p.Status != "baru" || p.Source != "manual" {
		t.Fatalf("row = %+v", p)
	}
	id := strconv.FormatInt(p.ID, 10)
	code, resp = apiCall(t, ts, cookie, http.MethodGet, "/api/prospects?q=mawar", "")
	if code != http.StatusOK || !strings.Contains(resp, `"total":1`) {
		t.Errorf("cari: %d %s", code, resp)
	}
	if code, _ = apiCall(t, ts, cookie, http.MethodPost, "/api/prospects/"+id+"/status", `{"status":"nanti"}`); code != http.StatusBadRequest {
		t.Errorf("status ngawur: %d", code)
	}
	code, resp = apiCall(t, ts, cookie, http.MethodPost, "/api/prospects/"+id+"/status", `{"status":"terpasang","note":"dipasang 26/10"}`)
	if code != http.StatusOK || !strings.Contains(resp, `"status":"terpasang"`) || !strings.Contains(resp, "dipasang 26/10") {
		t.Errorf("status: %d %s", code, resp)
	}
	code, resp = apiCall(t, ts, cookie, http.MethodGet, "/api/prospects", "")
	if code != http.StatusOK || !strings.Contains(resp, `"total":0`) {
		t.Errorf("daftar aktif masih memuat yang terpasang: %s", resp)
	}
	if code, _ = apiCall(t, ts, cookie, http.MethodDelete, "/api/prospects/"+id, ""); code != http.StatusOK {
		t.Errorf("delete: %d", code)
	}
	for _, path := range []string{"/reports/chat", "/sales/prospects"} {
		req, _ = http.NewRequest(http.MethodGet, ts.URL+path, nil)
		req.AddCookie(cookie)
		res, err = http.DefaultClient.Do(req)
		if err != nil {
			t.Fatal(err)
		}
		_ = res.Body.Close()
		if res.StatusCode != http.StatusOK {
			t.Errorf("halaman %s: %d", path, res.StatusCode)
		}
	}
}
