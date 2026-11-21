package modem

import (
	"context"
	"net/http"
	"net/http/httptest"
	"strings"
	"testing"
	"time"
)

// fakeModem is a tiny ONT web UI: a login form (with a frameset-free page
// that swaps to a status view after login) and one status page behind a
// cookie. Both modes have to get through it.
func fakeModem(t *testing.T) *httptest.Server {
	t.Helper()
	mux := http.NewServeMux()
	loggedIn := func(r *http.Request) bool {
		c, err := r.Cookie("sid")
		return err == nil && c.Value == "ok"
	}
	mux.HandleFunc("/", func(w http.ResponseWriter, r *http.Request) {
		w.Header().Set("Content-Type", "text/html")
		if loggedIn(r) {
			_, _ = w.Write([]byte(`<html><head><title>ONT Home</title></head><body><h1>Device Info</h1>
				<table><tr><td>WAN Status</td><td>Connected</td></tr><tr><td>WAN IP</td><td>10.20.30.40</td></tr></table>
				<a href="/status.html">status</a></body></html>`))
			return
		}
		_, _ = w.Write([]byte(`<html><head><title>ONT Login</title></head><body>
			<form method="post" action="/login"><input type="text" name="Frm_Username" id="Frm_Username">
			<input type="password" name="Frm_Password" id="Frm_Password"><input type="hidden" name="action" value="login">
			<input type="submit" id="LoginId" value="Login"></form></body></html>`))
	})
	mux.HandleFunc("/login", func(w http.ResponseWriter, r *http.Request) {
		_ = r.ParseForm()
		if r.Form.Get("Frm_Username") == "admin" && r.Form.Get("Frm_Password") == "rahasia" {
			http.SetCookie(w, &http.Cookie{Name: "sid", Value: "ok", Path: "/"})
			http.Redirect(w, r, "/", http.StatusFound)
			return
		}
		w.Header().Set("Content-Type", "text/html")
		_, _ = w.Write([]byte(`<html><body><p>Login gagal</p><form method="post" action="/login"><input type="text" name="Frm_Username"><input type="password" name="Frm_Password"></form></body></html>`))
	})
	var ssid, key = "PandawaNet-Budi", "lama12345"
	mux.HandleFunc("/wlan.html", func(w http.ResponseWriter, r *http.Request) {
		w.Header().Set("Content-Type", "text/html")
		if !loggedIn(r) {
			http.Redirect(w, r, "/", http.StatusFound)
			return
		}
		if r.Method == http.MethodPost {
			_ = r.ParseForm()
			if v := r.Form.Get("ESSID"); v != "" {
				ssid = v
			}
			if v := r.Form.Get("KeyPassphrase"); v != "" {
				key = v
			}
		}
		_, _ = w.Write([]byte(`<html><head><title>WLAN</title></head><body><form method="post" action="/wlan.html">
			SSID <input type="text" id="ESSID" name="ESSID" value="` + ssid + `">
			Key <input type="password" id="KeyPassphrase" name="KeyPassphrase" value="` + key + `">
			<input type="submit" id="Btn_apply" value="Apply"></form></body></html>`))
	})
	mux.HandleFunc("/status.html", func(w http.ResponseWriter, r *http.Request) {
		w.Header().Set("Content-Type", "text/html")
		if !loggedIn(r) {
			http.Redirect(w, r, "/", http.StatusFound)
			return
		}
		_, _ = w.Write([]byte(`<html><head><title>PON Status</title></head><body><script>var x=1;</script>
			<div>PON State: O5 (Operation)</div><div>Rx Optical Power: -24.3 dBm</div><div>Tx Optical Power: 2.1 dBm</div>
			<div>Uptime: 2 days 03:14:55</div></body></html>`))
	})
	srv := httptest.NewServer(mux)
	t.Cleanup(srv.Close)
	return srv
}

func profile(srv *httptest.Server, pass string) (Target, Profile) {
	host := strings.TrimPrefix(srv.URL, "http://")
	return Target{Host: host}, Profile{Name: "ZTE uji", Username: "admin", Password: pass, Scheme: "http", LoginPath: "/", StatusPaths: []string{"/status.html"}}
}

func TestBaseURL(t *testing.T) {
	for _, c := range []struct {
		t    Target
		p    Profile
		want string
	}{
		{Target{Host: "10.1.2.3"}, Profile{Scheme: "http", Port: 80}, "http://10.1.2.3"},
		{Target{Host: "10.1.2.3:8080"}, Profile{Scheme: "http", Port: 80}, "http://10.1.2.3:8080"},
		{Target{Host: "http://10.1.2.3/"}, Profile{Scheme: "https", Port: 443}, "https://10.1.2.3"},
		{Target{Host: "modem.local", Port: 8443, Scheme: "https"}, Profile{}, "https://modem.local:8443"},
	} {
		got, err := BaseURL(c.t, c.p)
		if err != nil || got != c.want {
			t.Errorf("%+v -> %q %v, mau %q", c.t, got, err, c.want)
		}
	}
	if _, err := BaseURL(Target{}, Profile{}); err == nil {
		t.Error("alamat kosong diterima")
	}
}

func TestCheckHTTPLogsInAndReadsStatus(t *testing.T) {
	srv := fakeModem(t)
	tg, pf := profile(srv, "rahasia")
	res, err := New("").CheckHTTP(context.Background(), tg, pf)
	if err != nil {
		t.Fatal(err)
	}
	if !res.LoggedIn || res.Mode != ModeHTTP {
		t.Fatalf("hasil = %+v", res)
	}
	for _, want := range []string{"Device Info", "10.20.30.40", "Rx Optical Power: -24.3 dBm", "Uptime"} {
		if !strings.Contains(res.Text, want) {
			t.Errorf("teks tidak memuat %q:\n%s", want, res.Text)
		}
	}
	if strings.Contains(res.Text, "var x=1") {
		t.Error("script ikut terbaca sebagai teks")
	}
	// Wrong password: the form is still there afterwards.
	bad, err := New("").CheckHTTP(context.Background(), tg, Profile{Username: "admin", Password: "salah", Scheme: "http", LoginPath: "/"})
	if err != nil || bad.LoggedIn || !strings.Contains(bad.Note, "username/password") {
		t.Errorf("sandi salah = %+v %v", bad, err)
	}
}

func TestCheckBrowserLogsInAndReadsStatus(t *testing.T) {
	if !BrowserAvailable() {
		t.Skip("Chrome tidak tersedia di mesin ini")
	}
	srv := fakeModem(t)
	tg, pf := profile(srv, "rahasia")
	c := New(t.TempDir())
	c.Timeout = 60 * time.Second
	res, err := c.CheckBrowser(context.Background(), tg, pf)
	if err != nil {
		t.Fatal(err)
	}
	if !res.LoggedIn || res.Mode != ModeBrowser || len(res.Screenshot) == 0 {
		t.Fatalf("hasil = logged_in=%v mode=%s shot=%d note=%q", res.LoggedIn, res.Mode, len(res.Screenshot), res.Note)
	}
	for _, want := range []string{"Device Info", "10.20.30.40", "Rx Optical Power: -24.3 dBm"} {
		if !strings.Contains(res.Text, want) {
			t.Errorf("teks tidak memuat %q:\n%s", want, res.Text)
		}
	}
}

func TestSetWiFiChangesNameAndKey(t *testing.T) {
	if !BrowserAvailable() {
		t.Skip("Chrome tidak tersedia di mesin ini")
	}
	srv := fakeModem(t)
	tg, pf := profile(srv, "rahasia")
	c := New(t.TempDir())
	c.Timeout = 60 * time.Second
	// No profile selectors: the heuristics have to find ESSID/KeyPassphrase.
	res, err := c.SetWiFi(context.Background(), tg, pf, "/wlan.html", "", "", "", WiFiChange{SSID: "Rumah Budi", Password: "baru12345"})
	if err != nil {
		t.Fatalf("set wifi: %v (%+v)", err, res)
	}
	if !res.Applied || !res.Verified || res.SSIDBefore != "PandawaNet-Budi" || res.SSIDAfter != "Rumah Budi" {
		t.Fatalf("hasil = %+v", res)
	}
	// Without a WiFi page nothing is touched.
	if _, err := c.SetWiFi(context.Background(), tg, pf, "", "", "", "", WiFiChange{SSID: "X"}); err == nil || !strings.Contains(err.Error(), "halaman WiFi") {
		t.Errorf("tanpa path harus ditolak: %v", err)
	}
	// Wrong modem password: no change.
	bad := Profile{Username: "admin", Password: "salah", Scheme: "http", LoginPath: "/"}
	if r, err := c.SetWiFi(context.Background(), tg, bad, "/wlan.html", "", "", "", WiFiChange{SSID: "Y"}); err == nil || (r != nil && r.Applied) {
		applied := r != nil && r.Applied
		t.Errorf("login salah harus gagal tanpa perubahan: err=%v applied=%v", err, applied)
	}
}
