package httpapi

import (
	"encoding/json"
	"net/http"
	"net/http/httptest"
	"strconv"
	"strings"
	"testing"

	"github.com/ragil/myasistant/internal/store"
)

func TestTechnicianCRUD(t *testing.T) {
	srv, db := newTestServer(t)
	ts := httptest.NewServer(srv.Handler())
	defer ts.Close()
	cookie := loginCookie(t, db)

	for name, body := range map[string]string{
		"tanpa nama":   `{"phone":"08123456789"}`,
		"tanpa nomor":  `{"name":"Andi"}`,
		"nomor huruf":  `{"name":"Andi","phone":"halo"}`,
		"nomor pendek": `{"name":"Andi","phone":"1234"}`,
	} {
		if code, resp := apiCall(t, ts, cookie, http.MethodPost, "/api/technicians", body); code != http.StatusBadRequest {
			t.Errorf("%s: %d %s", name, code, resp)
		}
	}
	code, resp := apiCall(t, ts, cookie, http.MethodPost, "/api/technicians", `{"name":"Andi Lapangan","phone":"0812 3456 789","area":"Cibinong"}`)
	if code != http.StatusCreated {
		t.Fatalf("create: %d %s", code, resp)
	}
	var tech store.Technician
	_ = json.Unmarshal([]byte(resp), &tech)
	if tech.Phone != "628123456789" || !tech.Enabled || tech.CreatedBy == "" {
		t.Fatalf("row = %+v", tech)
	}
	if code, _ = apiCall(t, ts, cookie, http.MethodPost, "/api/technicians", `{"name":"Lain","phone":"628123456789"}`); code != http.StatusBadRequest {
		t.Errorf("duplikat: %d", code)
	}
	id := strconv.FormatInt(tech.ID, 10)
	code, resp = apiCall(t, ts, cookie, http.MethodPatch, "/api/technicians/"+id, `{"enabled":false}`)
	if code != http.StatusOK || !strings.Contains(resp, `"enabled":false`) {
		t.Errorf("patch: %d %s", code, resp)
	}
	code, resp = apiCall(t, ts, cookie, http.MethodGet, "/api/technicians", "")
	if code != http.StatusOK || !strings.Contains(resp, `"name":"Andi Lapangan"`) {
		t.Errorf("list: %d %s", code, resp)
	}
	if code, _ = apiCall(t, ts, cookie, http.MethodDelete, "/api/technicians/"+id, ""); code != http.StatusOK {
		t.Fatalf("delete: %d", code)
	}
	req, _ := http.NewRequest(http.MethodGet, ts.URL+"/technicians", nil)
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
