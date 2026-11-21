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

// A profile is saved, a check against a fake modem logs in over HTTP, and
// the run lands in the history with its page text.
func TestModemBotProfilesAndCheck(t *testing.T) {
	srv, db := newTestServer(t)
	ts := httptest.NewServer(srv.Handler())
	defer ts.Close()
	cookie := loginCookie(t, db)

	fake := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		w.Header().Set("Content-Type", "text/html")
		if c, err := r.Cookie("sid"); err == nil && c.Value == "ok" {
			_, _ = w.Write([]byte(`<html><title>ONT</title><body>WAN Status: Connected<br>Rx Optical Power: -23.9 dBm</body></html>`))
			return
		}
		if r.Method == http.MethodPost {
			_ = r.ParseForm()
			if r.Form.Get("u") == "admin" && r.Form.Get("p") == "pw" {
				http.SetCookie(w, &http.Cookie{Name: "sid", Value: "ok", Path: "/"})
				http.Redirect(w, r, "/", http.StatusFound)
				return
			}
		}
		_, _ = w.Write([]byte(`<html><body><form method="post" action="/"><input type="text" name="u"><input type="password" name="p"></form></body></html>`))
	}))
	defer fake.Close()

	if code, resp := apiCall(t, ts, cookie, http.MethodPost, "/api/modem/profiles", `{"username":"admin"}`); code != http.StatusBadRequest {
		t.Errorf("tanpa nama: %d %s", code, resp)
	}
	code, resp := apiCall(t, ts, cookie, http.MethodPost, "/api/modem/profiles",
		`{"name":"ONT Uji","vendor":"Uji","username":"admin","password":"pw","status_paths_text":"","is_default":true}`)
	if code != http.StatusCreated {
		t.Fatalf("create: %d %s", code, resp)
	}
	var prof store.ModemProfile
	_ = json.Unmarshal([]byte(resp), &prof)
	if prof.ID == 0 || !prof.IsDefault || prof.Port != 80 || prof.LoginPath != "/" {
		t.Fatalf("profil = %+v", prof)
	}

	for name, body := range map[string]string{
		"alamat kosong": `{"target":"","profile_id":` + strconv.FormatInt(prof.ID, 10) + `}`,
		"alamat aneh":   `{"target":"10.0.0.1; rm -rf","profile_id":` + strconv.FormatInt(prof.ID, 10) + `}`,
		"mode ngawur":   `{"target":"10.0.0.1","profile_id":` + strconv.FormatInt(prof.ID, 10) + `,"mode":"telnet"}`,
	} {
		if code, resp = apiCall(t, ts, cookie, http.MethodPost, "/api/modem/check", body); code != http.StatusBadRequest {
			t.Errorf("%s: %d %s", name, code, resp)
		}
	}
	host := strings.TrimPrefix(fake.URL, "http://")
	code, resp = apiCall(t, ts, cookie, http.MethodPost, "/api/modem/check",
		`{"target":"`+host+`","profile_id":`+strconv.FormatInt(prof.ID, 10)+`,"customer_ref":"PLG-007","mode":"http"}`)
	if code != http.StatusOK {
		t.Fatalf("check: %d %s", code, resp)
	}
	var out struct {
		Check store.ModemCheck `json:"check"`
	}
	_ = json.Unmarshal([]byte(resp), &out)
	if !out.Check.OK || !out.Check.LoggedIn || out.Check.Mode != "http" || out.Check.CustomerRef != "PLG-007" || !strings.Contains(out.Check.PageText, "-23.9 dBm") {
		t.Fatalf("hasil = %+v", out.Check)
	}
	code, resp = apiCall(t, ts, cookie, http.MethodGet, "/api/modem/checks?q=PLG-007", "")
	if code != http.StatusOK || !strings.Contains(resp, `"target":"`+host+`"`) || strings.Contains(resp, "-23.9 dBm") {
		t.Errorf("riwayat harus tanpa teks halaman: %d %s", code, resp)
	}
	code, resp = apiCall(t, ts, cookie, http.MethodGet, "/api/modem/checks/"+strconv.FormatInt(out.Check.ID, 10), "")
	if code != http.StatusOK || !strings.Contains(resp, "-23.9 dBm") {
		t.Errorf("detail: %d %s", code, resp)
	}
	code, resp = apiCall(t, ts, cookie, http.MethodGet, "/api/modem/status", "")
	if code != http.StatusOK || !strings.Contains(resp, `"browser"`) {
		t.Errorf("status: %d %s", code, resp)
	}
	if code, _ = apiCall(t, ts, cookie, http.MethodDelete, "/api/modem/profiles/"+strconv.FormatInt(prof.ID, 10), ""); code != http.StatusOK {
		t.Errorf("delete: %d", code)
	}
	req, _ := http.NewRequest(http.MethodGet, ts.URL+"/maintenance/bot", nil)
	req.AddCookie(cookie)
	res, err := http.DefaultClient.Do(req)
	if err != nil {
		t.Fatal(err)
	}
	_ = res.Body.Close()
	if res.StatusCode != http.StatusOK {
		t.Errorf("halaman: %d", res.StatusCode)
	}
}
