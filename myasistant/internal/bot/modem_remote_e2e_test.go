package bot

import (
	"context"
	"net/http"
	"net/http/httptest"
	"strings"
	"testing"

	"github.com/ragil/myasistant/internal/modem"
	"github.com/ragil/myasistant/internal/store"
)

// fakeONTNetwork is an ONT whose network menu is only reachable by its own
// path — exactly the case the profile's network_path field exists for.
func fakeONTNetwork(t *testing.T) *httptest.Server {
	t.Helper()
	mux := http.NewServeMux()
	ok := func(r *http.Request) bool { c, err := r.Cookie("sid"); return err == nil && c.Value == "ok" }
	mux.HandleFunc("/", func(w http.ResponseWriter, r *http.Request) {
		w.Header().Set("Content-Type", "text/html")
		if ok(r) {
			// Deliberately no link to the network page: a real ONT opens it
			// from a JavaScript menu the crawler cannot follow.
			_, _ = w.Write([]byte(`<html><title>ONT Home</title><body><h1>Device Info</h1>
				<table><tr><td>Model</td><td>ZXHN F609</td></tr><tr><td>Uptime</td><td>3 days 04:12</td></tr></table>
				<a href="/wlan.html">WLAN</a></body></html>`))
			return
		}
		_, _ = w.Write([]byte(`<html><body><form method="post" action="/login">
			<input type="text" name="Frm_Username"><input type="password" name="Frm_Password">
			<input type="submit" id="LoginId" value="Login"></form></body></html>`))
	})
	mux.HandleFunc("/login", func(w http.ResponseWriter, r *http.Request) {
		_ = r.ParseForm()
		if r.Form.Get("Frm_Username") == "admin" && r.Form.Get("Frm_Password") == "rahasia" {
			http.SetCookie(w, &http.Cookie{Name: "sid", Value: "ok", Path: "/"})
		}
		http.Redirect(w, r, "/", http.StatusFound)
	})
	mux.HandleFunc("/net_wan.html", func(w http.ResponseWriter, r *http.Request) {
		w.Header().Set("Content-Type", "text/html")
		if !ok(r) {
			http.Redirect(w, r, "/", http.StatusFound)
			return
		}
		_, _ = w.Write([]byte(`<html><title>Network - WAN</title><body><h2>WAN</h2>
			<form><input type="text" name="PPPUserName" value="budi@pandawa">
			<input type="password" name="PPPPassword" value="rahasiappp"></form>
			<table><tr><td>Optical RX Power</td><td>-21.43 dBm</td></tr></table></body></html>`))
	})
	mux.HandleFunc("/wlan.html", func(w http.ResponseWriter, r *http.Request) {
		w.Header().Set("Content-Type", "text/html")
		if !ok(r) {
			http.Redirect(w, r, "/", http.StatusFound)
			return
		}
		_, _ = w.Write([]byte(`<html><title>WLAN</title><body><form>
			<input type="text" name="ESSID" value="PandawaNet-Budi">
			<input type="password" name="KeyPassphrase" value="budi123456"></form></body></html>`))
	})
	srv := httptest.NewServer(mux)
	t.Cleanup(srv.Close)
	return srv
}

// The whole round trip the owner asked for: a technician asks, the bot takes
// the IP from RADIUS, logs into the modem, reads the network menu, and the
// technician gets the report as a message of its own.
func TestTechnicianRemoteSendsTextReport(t *testing.T) {
	if !modem.BrowserAvailable() {
		t.Skip("Chrome tidak tersedia di mesin ini")
	}
	ont := fakeONTNetwork(t)
	host := strings.TrimPrefix(ont.URL, "http://")

	model := &stubModel{script: func(round int, body map[string]any) string {
		msgs, _ := body["messages"].([]any)
		sys, _ := msgs[0].(map[string]any)["content"].(string)
		if strings.Contains(sys, "analis NOC") || strings.Contains(sys, "teknisi NOC") {
			// The follow-up analyser and the config extractor both ride on
			// this stub; neither is what this test is about.
			return textReply(`{"perlu_tindak_lanjut": false}`)
		}
		if round == 1 {
			return toolCallReply("call_1", remoteModemToolName, `{"pelanggan":"PLG-007"}`)
		}
		return textReply("Sudah saya cek, redaman -21.43 dBm masih wajar.")
	}}
	bill := &billingStub{result: `{"pelanggan":{"customer_id":"PLG-007","name":"Budi Santoso","olt_sn":"ZTEGC8A1B2C3"},` +
		`"radius":{"status":"online","bisa_dicek":true,"ip":"` + host + `","sejak":"08:00"}}`}

	eng, sender, dev, chat := toolFixture(t, model, bill)
	ctx := context.Background()
	eng.SetMediaDir(t.TempDir())
	if err := eng.db.CreateTechnician(ctx, &store.Technician{
		Name: "Andi Lapangan", Phone: "628111222", Area: "Cibinong", Enabled: true}); err != nil {
		t.Fatal(err)
	}
	_ = eng.db.SetSetting(ctx, "app.base_url", "http://10.1.200.16:3010")
	if err := eng.db.CreateModemProfile(ctx, &store.ModemProfile{Name: "ZTE F609", Vendor: "ZTE",
		Username: "admin", Password: "rahasia", Scheme: "http", Port: 80, LoginPath: "/",
		NetworkPath: "/net_wan.html", WiFiPath: "/wlan.html", IsDefault: true}); err != nil {
		t.Fatal(err)
	}

	eng.HandleIncoming(ctx, dev, chat, incoming(chat, dev, "RM1", "remote modem PLG-007 dong"))
	eng.WaitBackground()

	// Two messages: the model's short answer, then the report verbatim.
	if sender.count() < 2 {
		t.Fatalf("pesan terkirim = %d, mau balasan model + laporan", sender.count())
	}
	report, src := sender.last()
	if src != store.SourceSystem {
		t.Errorf("laporan dikirim dengan source %q", src)
	}
	if !strings.HasPrefix(report, "LAPORAN REMOTE MODEM") {
		t.Fatalf("pesan terakhir bukan laporan:\n%s", report)
	}
	// The network menu was read because the profile named it — the home page
	// of this fake ONT does not link to it at all.
	for _, want := range []string{
		"Budi Santoso (PLG-007)", host, "ZTE F609",
		"budi@pandawa / rahasiappp", // from the network page
		"-21.43 dBm",                // from the network page
		"PandawaNet-Budi",           // from the WiFi page
		"/maintenance/modem?check=",
	} {
		if !strings.Contains(report, want) {
			t.Errorf("laporan tidak memuat %q:\n%s", want, report)
		}
	}

	// The run is in the modem history, attributed to the technician.
	rows, _ := eng.db.ListModemChecks(ctx, "", 10)
	if len(rows) != 1 || rows[0].Kind != "config" || !rows[0].OK ||
		!strings.Contains(rows[0].CustomerRef, "PLG-007") || !strings.HasPrefix(rows[0].CreatedBy, "teknisi") {
		t.Fatalf("riwayat = %+v", rows)
	}

	// And the model was told not to repeat the whole list, because the
	// technician already has it.
	sys := model.body(0)["messages"].([]any)[0].(map[string]any)["content"].(string)
	if !strings.Contains(sys, "remote_modem") {
		t.Error("prompt teknisi tidak menawarkan remote_modem")
	}
	if !strings.Contains(sys, "pesan terpisah") {
		t.Error("prompt tidak memberi tahu model bahwa laporan dikirim terpisah")
	}
}
