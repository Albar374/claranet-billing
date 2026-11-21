package modem

import (
	"context"
	"net/http"
	"net/http/httptest"
	"strings"
	"sync/atomic"
	"testing"
	"time"
)

// A modem with a menu: WAN (PPPoE), WLAN, LAN clients, optical status, and
// two links that must never be followed.
func fakeConfigModem(t *testing.T) (*httptest.Server, *int32) {
	t.Helper()
	var danger int32
	mux := http.NewServeMux()
	page := func(title, body string) string {
		return `<html><head><title>` + title + `</title></head><body><div id="menu">
			<a href="/wan.html">Internet</a> <a href="/wlan.html">WLAN</a> <a href="/lan.html">LAN</a>
			<a onclick="location='/getpage.gch?pid=1002&nextpage=pon_status_t.gch'">Optical</a>
			<a href="/reboot.html">Reboot</a> <a href="/logout.html">Logout</a> <a href="/style.css">x</a></div>` + body + `</body></html>`
	}
	mux.HandleFunc("/", func(w http.ResponseWriter, r *http.Request) {
		w.Header().Set("Content-Type", "text/html")
		_, _ = w.Write([]byte(page("ONT Home", `<h1>Device Info</h1><table><tr><td>Model</td><td>F609 V3</td></tr><tr><td>Uptime</td><td>1 day 02:03:04</td></tr></table>`)))
	})
	mux.HandleFunc("/wan.html", func(w http.ResponseWriter, r *http.Request) {
		w.Header().Set("Content-Type", "text/html")
		_, _ = w.Write([]byte(page("WAN", `<form><table>
			<tr><td>Connection Type</td><td><select name="WANMode"><option>IPoE</option><option selected>PPPoE</option></select></td></tr>
			<tr><td>Username</td><td><input type="text" name="UserName" value="budi@pandawa.net"></td></tr>
			<tr><td>Password</td><td><input type="password" name="Password" value="rahasia123"></td></tr>
			<tr><td>WAN IP</td><td>10.20.30.40</td></tr></table></form>`)))
	})
	mux.HandleFunc("/wlan.html", func(w http.ResponseWriter, r *http.Request) {
		w.Header().Set("Content-Type", "text/html")
		_, _ = w.Write([]byte(page("WLAN 2.4G", `<form><table>
			<tr><td>SSID Name</td><td><input type="text" id="ESSID" name="ESSID" value="PandawaNet-Budi"></td></tr>
			<tr><td>Channel</td><td><select id="Channel"><option>Auto</option><option selected>6</option></select></td></tr>
			<tr><td>Security</td><td><select id="BeaconType"><option selected>WPA2-PSK</option></select></td></tr>
			<tr><td>Key</td><td><input type="password" id="KeyPassphrase" value="wifi12345"></td></tr></table></form>`)))
	})
	mux.HandleFunc("/lan.html", func(w http.ResponseWriter, r *http.Request) {
		w.Header().Set("Content-Type", "text/html")
		_, _ = w.Write([]byte(page("LAN Clients", `<table><tr><th>Host</th><th>MAC</th><th>IP</th></tr>
			<tr><td>HP-Budi</td><td>AA:BB:CC:DD:EE:01</td><td>192.168.1.2</td></tr>
			<tr><td>TV</td><td>aa:bb:cc:dd:ee:02</td><td>192.168.1.3</td></tr></table>`)))
	})
	mux.HandleFunc("/getpage.gch", func(w http.ResponseWriter, r *http.Request) {
		w.Header().Set("Content-Type", "text/html")
		_, _ = w.Write([]byte(page("PON", `<div>PON State: O5</div><div>Rx Optical Power: -23.7 dBm</div><div>Tx Optical Power: 2.4 dBm</div>`)))
	})
	for _, bad := range []string{"/reboot.html", "/logout.html"} {
		mux.HandleFunc(bad, func(w http.ResponseWriter, r *http.Request) { atomic.AddInt32(&danger, 1) })
	}
	srv := httptest.NewServer(mux)
	t.Cleanup(srv.Close)
	return srv, &danger
}

func TestInspectCrawlsMenuWithoutTouchingActions(t *testing.T) {
	if !BrowserAvailable() {
		t.Skip("Chrome tidak tersedia di mesin ini")
	}
	srv, danger := fakeConfigModem(t)
	host := strings.TrimPrefix(srv.URL, "http://")
	c := New(t.TempDir())
	in, err := c.Inspect(context.Background(), Target{Host: host}, Profile{Name: "uji", Scheme: "http", LoginPath: "/"},
		InspectOptions{MaxPages: 10, Budget: 60 * time.Second})
	if err != nil {
		t.Fatal(err)
	}
	if !in.LoggedIn || len(in.Pages) < 5 {
		t.Fatalf("halaman terbaca = %d, logged_in=%v note=%q", len(in.Pages), in.LoggedIn, in.Note)
	}
	if atomic.LoadInt32(danger) != 0 {
		t.Fatalf("tautan berbahaya ikut dibuka %d kali", *danger)
	}
	cfg := Extract(in)
	want := map[string]string{"pppoe_user": cfg.PPPoEUser, "pppoe_pass": cfg.PPPoEPass, "rx": cfg.RxPower, "tx": cfg.TxPower}
	for k, v := range map[string]string{"pppoe_user": "budi@pandawa.net", "pppoe_pass": "rahasia123", "rx": "-23.7 dBm", "tx": "2.4 dBm"} {
		if want[k] != v {
			t.Errorf("%s = %q, mau %q", k, want[k], v)
		}
	}
	if len(cfg.WiFi) != 1 || cfg.WiFi[0].SSID != "PandawaNet-Budi" || cfg.WiFi[0].Password != "wifi12345" || cfg.WiFi[0].Channel != "6" || cfg.WiFi[0].Security != "WPA2-PSK" {
		t.Errorf("wifi = %+v", cfg.WiFi)
	}
	if len(cfg.Clients) != 2 || cfg.Clients[0].MAC != "AA:BB:CC:DD:EE:01" || cfg.Clients[0].IP != "192.168.1.2" {
		t.Errorf("clients = %+v", cfg.Clients)
	}
	shots := 0
	for _, p := range in.Pages {
		if len(p.Shot) > 0 {
			shots++
		}
	}
	if shots == 0 {
		t.Errorf("tidak ada tangkapan layar")
	}
}

func TestExtractFromSyntheticPages(t *testing.T) {
	in := &Inspection{LoggedIn: true, Pages: []PageDump{
		{URL: "http://m/wan_ppp.html", Inputs: []InputDump{
			{Name: "pppUserName", Type: "text", Value: "cust01@isp"},
			{Name: "pppPassword", Type: "password", Value: "pw"},
			{Name: "Frm_Username", Type: "text", Value: "admin"},
		}},
		{URL: "http://m/wlan5g.html", Inputs: []InputDump{{ID: "ESSID_5G", Type: "text", Value: "Net-5G"}, {ID: "Key5G", Label: "WPA Key", Type: "password", Value: "k5"}}},
		{URL: "http://m/status.html", Text: "Input Optical Power: -27,1 dBm\nOutput Optical Power: 1.9 dBm\nhp-anak 11:22:33:44:55:66 192.168.1.9"},
	}}
	cfg := Extract(in)
	if cfg.PPPoEUser != "cust01@isp" || cfg.PPPoEPass != "pw" {
		t.Fatalf("pppoe = %q/%q", cfg.PPPoEUser, cfg.PPPoEPass)
	}
	if cfg.RxPower != "-27.1 dBm" || cfg.TxPower != "1.9 dBm" {
		t.Fatalf("optik = %q/%q", cfg.RxPower, cfg.TxPower)
	}
	if len(cfg.WiFi) != 1 || cfg.WiFi[0].Band != "5 GHz" || cfg.WiFi[0].SSID != "Net-5G" || cfg.WiFi[0].Password != "k5" {
		t.Fatalf("wifi = %+v", cfg.WiFi)
	}
	if len(cfg.Clients) != 1 || cfg.Clients[0].IP != "192.168.1.9" || cfg.Clients[0].Name != "hp-anak" {
		t.Fatalf("clients = %+v", cfg.Clients)
	}
	m := Merge(cfg, Config{Model: "F670L", PPPoEUser: "salah", WiFi: []WiFi{{Band: "5 GHz", Channel: "36"}}, Clients: []Host{{MAC: "11:22:33:44:55:66", Iface: "WiFi 2.4G"}}})
	if m.Model != "F670L" || m.PPPoEUser != "cust01@isp" || m.WiFi[0].Channel != "36" || m.Clients[0].Iface != "WiFi 2.4G" || m.Sumber["model"] != "ai" {
		t.Fatalf("merge = %+v", m)
	}
}
