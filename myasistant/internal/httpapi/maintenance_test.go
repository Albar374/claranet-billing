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

func TestMaintenanceCRUD(t *testing.T) {
	srv, db := newTestServer(t)
	ts := httptest.NewServer(srv.Handler())
	defer ts.Close()
	cookie := loginCookie(t, db)
	ctx := context.Background()

	bad := map[string]string{
		"tanpa judul":    `{"areas_text":"Cibinong"}`,
		"tanpa area":     `{"title":"X","areas_text":""}`,
		"area pendek":    `{"title":"X","areas_text":"Ci"}`,
		"waktu terbalik": `{"title":"X","areas_text":"Cibinong","starts_at":"2026-10-25T12:00","ends_at":"2026-10-25T09:00"}`,
		"waktu ngawur":   `{"title":"X","areas_text":"Cibinong","starts_at":"besok"}`,
	}
	for name, body := range bad {
		if code, resp := apiCall(t, ts, cookie, http.MethodPost, "/api/maintenances", body); code != http.StatusBadRequest {
			t.Errorf("%s: %d %s", name, code, resp)
		}
	}

	code, resp := apiCall(t, ts, cookie, http.MethodPost, "/api/maintenances",
		`{"title":"Perbaikan backbone","areas_text":"Cibinong, odp-07 ; Cibinong","description":"Kabel putus","time_known":true,"starts_at":"2026-10-25T09:00","ends_at":"2026-10-25T12:00","notice":"Teknisi di lokasi"}`)
	if code != http.StatusCreated {
		t.Fatalf("create: %d %s", code, resp)
	}
	var m store.Maintenance
	_ = json.Unmarshal([]byte(resp), &m)
	if m.ID == 0 || m.Status != "active" || len(m.Areas) != 2 || m.Areas[1] != "odp-07" || m.StartsAt == nil || m.EndsAt == nil || m.CreatedBy == "" {
		t.Fatalf("row = %+v", m)
	}
	id := strconv.FormatInt(m.ID, 10)

	code, resp = apiCall(t, ts, cookie, http.MethodGet, "/api/maintenances?status=active", "")
	if code != http.StatusOK || !strings.Contains(resp, `"title":"Perbaikan backbone"`) || !strings.Contains(resp, `"hits":0`) {
		t.Errorf("list: %d %s", code, resp)
	}
	code, resp = apiCall(t, ts, cookie, http.MethodPatch, "/api/maintenances/"+id, `{"time_known":false,"starts_at":"","ends_at":""}`)
	if code != http.StatusOK || !strings.Contains(resp, `"time_known":false`) || !strings.Contains(resp, `"starts_at":null`) {
		t.Errorf("patch: %d %s", code, resp)
	}
	code, resp = apiCall(t, ts, cookie, http.MethodGet, "/api/maintenances/"+id+"/hits", "")
	if code != http.StatusOK || strings.TrimSpace(resp) != "[]" {
		t.Errorf("hits: %d %s", code, resp)
	}
	code, resp = apiCall(t, ts, cookie, http.MethodGet, "/api/stats", "")
	if code != http.StatusOK || !strings.Contains(resp, `"active_maintenances":1`) {
		t.Errorf("stats: %d %s", code, resp)
	}

	// Close needs the bot; the test server has none, so a 503 is the honest
	// answer here and the close path itself is covered in the bot package.
	if code, _ = apiCall(t, ts, cookie, http.MethodPost, "/api/maintenances/"+id+"/close", `{"message":"ok"}`); code != http.StatusServiceUnavailable && code != http.StatusOK {
		t.Errorf("close: %d", code)
	}
	code, resp = apiCall(t, ts, cookie, http.MethodPost, "/api/maintenances/"+id+"/reopen", "")
	if code != http.StatusOK || !strings.Contains(resp, `"status":"active"`) {
		t.Errorf("reopen: %d %s", code, resp)
	}
	if code, _ = apiCall(t, ts, cookie, http.MethodDelete, "/api/maintenances/"+id, ""); code != http.StatusOK {
		t.Fatalf("delete: %d", code)
	}
	if _, err := db.MaintenanceByID(ctx, m.ID); err == nil {
		t.Fatal("baris masih ada")
	}
	req, _ := http.NewRequest(http.MethodGet, ts.URL+"/maintenance", nil)
	req.AddCookie(cookie)
	res, err := http.DefaultClient.Do(req)
	if err != nil {
		t.Fatal(err)
	}
	defer res.Body.Close()
	if res.StatusCode != http.StatusOK {
		t.Fatalf("halaman: %d", res.StatusCode)
	}
}

// Without a billing gateway the picker still gets a list: the names seen on
// verified customers and follow-up rows, marked as local.
func TestMaintenanceAreasLocalFallback(t *testing.T) {
	srv, db := newTestServer(t)
	ts := httptest.NewServer(srv.Handler())
	defer ts.Close()
	cookie := loginCookie(t, db)
	ctx := context.Background()

	if err := db.UpsertCustomerLink(ctx, &store.CustomerLink{Phone: "628111222333", CustomerID: "PLG-1", Name: "Budi",
		Payload: `{"pelanggan":[{"customer_id":"PLG-1","name":"Budi","zone":"Cibinong","odp":"ODP-CBN-07","olt":"OLT-1"}]}`}); err != nil {
		t.Fatal(err)
	}
	if err := db.UpsertCustomerLink(ctx, &store.CustomerLink{Phone: "628111222334", CustomerID: "PLG-2", Name: "Sari",
		Payload: `{"pelanggan":[{"customer_id":"PLG-2","name":"Sari","zone":"cibinong","odp":"ODP-CBN-08"}]}`}); err != nil {
		t.Fatal(err)
	}
	if err := db.CreateFollowup(ctx, &store.Followup{CustomerName: "Tono", Issue: "mati", Area: "POP Cileungsi"}); err != nil {
		t.Fatal(err)
	}
	code, resp := apiCall(t, ts, cookie, http.MethodGet, "/api/maintenances/areas", "")
	if code != http.StatusOK || !strings.Contains(resp, `"source":"local"`) {
		t.Fatalf("areas: %d %s", code, resp)
	}
	for _, want := range []string{`"kind":"zona","name":"Cibinong","customers":2`, `"kind":"odp","name":"ODP-CBN-07"`, `"kind":"odp","name":"ODP-CBN-08"`, `"kind":"olt","name":"OLT-1"`, `"kind":"","name":"POP Cileungsi"`} {
		if !strings.Contains(resp, want) {
			t.Errorf("daftar area tidak memuat %s:\n%s", want, resp)
		}
	}
}
