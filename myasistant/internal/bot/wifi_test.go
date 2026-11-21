package bot

import (
	"context"
	"net/http"
	"net/http/httptest"
	"strings"
	"testing"

	"github.com/ragil/myasistant/internal/billing"
	"github.com/ragil/myasistant/internal/modem"
	"github.com/ragil/myasistant/internal/store"
)

var billingStubCustomer = billing.Customer{CustomerID: "PLG-007", Name: "Budi", WhatsApp: "628111222"}

// fakeONT is a modem web UI with a login form and a WLAN page.
func fakeONT(t *testing.T) (*httptest.Server, func() string) {
	t.Helper()
	ssid := "PandawaNet-Budi"
	mux := http.NewServeMux()
	loggedIn := func(r *http.Request) bool { c, err := r.Cookie("sid"); return err == nil && c.Value == "ok" }
	mux.HandleFunc("/", func(w http.ResponseWriter, r *http.Request) {
		w.Header().Set("Content-Type", "text/html")
		if loggedIn(r) {
			_, _ = w.Write([]byte(`<html><title>ONT</title><body>Device Info</body></html>`))
			return
		}
		_, _ = w.Write([]byte(`<html><body><form method="post" action="/login"><input type="text" name="Frm_Username"><input type="password" name="Frm_Password"><input type="submit" id="LoginId" value="Login"></form></body></html>`))
	})
	mux.HandleFunc("/login", func(w http.ResponseWriter, r *http.Request) {
		_ = r.ParseForm()
		if r.Form.Get("Frm_Username") == "admin" && r.Form.Get("Frm_Password") == "rahasia" {
			http.SetCookie(w, &http.Cookie{Name: "sid", Value: "ok", Path: "/"})
			http.Redirect(w, r, "/", http.StatusFound)
			return
		}
		http.Redirect(w, r, "/", http.StatusFound)
	})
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
		}
		_, _ = w.Write([]byte(`<html><body><form method="post" action="/wlan.html">SSID <input type="text" id="ESSID" name="ESSID" value="` + ssid + `"> Key <input type="password" id="KeyPassphrase" name="KeyPassphrase" value="x"><input type="submit" id="Btn_apply" value="Apply"></form></body></html>`))
	})
	srv := httptest.NewServer(mux)
	t.Cleanup(srv.Close)
	return srv, func() string { return ssid }
}

// A verified customer confirms a new WiFi name, the model calls ubah_wifi,
// and the bot changes it on the modem billing says is theirs.
func TestVerifiedCustomerCanRenameWiFiThroughChat(t *testing.T) {
	if !modem.BrowserAvailable() {
		t.Skip("Chrome tidak tersedia di mesin ini")
	}
	ont, currentSSID := fakeONT(t)
	host := strings.TrimPrefix(ont.URL, "http://")
	model := &stubModel{script: func(round int, body map[string]any) string {
		msgs, _ := body["messages"].([]any)
		sys, _ := msgs[0].(map[string]any)["content"].(string)
		if strings.Contains(sys, "analis NOC") {
			return textReply(`{"perlu_tindak_lanjut": false}`)
		}
		if round == 1 {
			return toolCallReply("call_1", "ubah_wifi", `{"nama_wifi":"Rumah Budi","konfirmasi":true}`)
		}
		return textReply("Sudah kak, nama WiFi sekarang Rumah Budi. Sambungkan ulang semua perangkat ya.")
	}}
	bill := &billingStub{
		customer: `{"ok":true,"count":1,"terverifikasi":true,"pelanggan":[{"company":"a","id":7,"customer_id":"PLG-007","name":"Budi","whatsapp":"628111222","status":"active","service_status":"aktif","package":"Home","address":"Jl. Melati 3","verifikasi":"nomor_terdaftar"}]}`,
		result:   `{"radius":{"status":"online","bisa_dicek":true,"ip":"` + host + `"},"onu":{"status":"online","bisa_dicek":true}}`,
	}
	eng, sender, dev, chat := toolFixture(t, model, bill)
	ctx := context.Background()
	eng.SetMediaDir(t.TempDir())
	_ = eng.db.SetSetting(ctx, wifiSettingEnabled, "true")
	_ = eng.db.CreateModemProfile(ctx, &store.ModemProfile{Name: "ONT Uji", Username: "admin", Password: "rahasia", Scheme: "http", Port: 80, LoginPath: "/", WiFiPath: "/wlan.html", IsDefault: true})

	eng.HandleIncoming(ctx, dev, chat, incoming(chat, dev, "W1", "ya, ganti nama wifi jadi Rumah Budi"))
	eng.WaitBackground()

	if currentSSID() != "Rumah Budi" {
		t.Fatalf("SSID di modem = %q", currentSSID())
	}
	text, _ := sender.last()
	if !strings.Contains(text, "Rumah Budi") {
		t.Errorf("balasan = %q", text)
	}
	// The tool was offered with its guard, and the run is in the history.
	sys := model.body(0)["messages"].([]any)[0].(map[string]any)["content"].(string)
	if !strings.Contains(sys, "ubah_wifi") || !strings.Contains(sys, "konfirmasi=true") {
		t.Errorf("prompt tidak memuat aturan ubah WiFi")
	}
	rows, _ := eng.db.ListModemChecks(ctx, "", 10)
	if len(rows) != 1 || rows[0].Kind != "wifi" || !rows[0].OK || !strings.Contains(rows[0].CustomerRef, "PLG-007") || !strings.HasPrefix(rows[0].CreatedBy, "pelanggan") {
		t.Fatalf("riwayat = %+v", rows)
	}
	// The cooldown refuses a second change right away.
	out := eng.runWiFiChange(ctx, eng.activeBilling(ctx), waChat{deviceID: dev.ID, jid: chat.JID, chatID: chat.ID}, "628111222",
		&billingStubCustomer, []byte(`{"nama_wifi":"Lagi","konfirmasi":true}`))
	if !strings.Contains(out, "baru saja diubah") {
		t.Errorf("jeda tidak berlaku: %s", out)
	}
	// Without confirmation nothing runs.
	out = eng.runWiFiChange(ctx, eng.activeBilling(ctx), waChat{deviceID: dev.ID, jid: chat.JID, chatID: chat.ID}, "628111222",
		&billingStubCustomer, []byte(`{"nama_wifi":"Lagi","konfirmasi":false}`))
	if !strings.Contains(out, "Belum dikonfirmasi") {
		t.Errorf("tanpa konfirmasi harus ditolak: %s", out)
	}
}

// The tool is not offered when the switch is off or the customer is unknown.
func TestWiFiToolOnlyForVerifiedWithSwitchOn(t *testing.T) {
	model := &stubModel{script: func(int, map[string]any) string { return textReply("Halo kak.") }}
	bill := &billingStub{customer: `{"ok":true,"count":1,"terverifikasi":true,"pelanggan":[{"company":"a","id":7,"customer_id":"PLG-007","name":"Budi","whatsapp":"628111222","status":"active","service_status":"aktif","package":"Home","verifikasi":"nomor_terdaftar"}]}`}
	eng, _, dev, chat := toolFixture(t, model, bill)
	ctx := context.Background()
	_ = eng.db.CreateModemProfile(ctx, &store.ModemProfile{Name: "ONT", Username: "a", Password: "b", WiFiPath: "/w"})
	eng.HandleIncoming(ctx, dev, chat, incoming(chat, dev, "W2", "halo"))
	eng.WaitBackground()
	sys := model.body(0)["messages"].([]any)[0].(map[string]any)["content"].(string)
	if strings.Contains(sys, "ubah_wifi") {
		t.Error("alat WiFi ditawarkan padahal saklar mati")
	}
}
