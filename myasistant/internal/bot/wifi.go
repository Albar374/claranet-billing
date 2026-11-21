package bot

import (
	"context"
	"encoding/json"
	"errors"
	"fmt"
	"os"
	"path/filepath"
	"regexp"
	"strings"
	"time"

	"github.com/ragil/myasistant/internal/ai"
	"github.com/ragil/myasistant/internal/billing"
	"github.com/ragil/myasistant/internal/modem"
	"github.com/ragil/myasistant/internal/store"
)

// WiFi self-service: a verified customer asks the bot to rename their WiFi
// or change its password, and the modem bot does it on their own modem.
//
// What keeps this safe is not the prompt but the plumbing: the modem is
// found from billing's own record of the customer behind the sender's
// number (the PPPoE session IP), never from an address the model or the
// customer typed; the model must send konfirmasi=true, which it is told to
// do only after reading the new values back to the customer; and one
// successful change per cooldown is all a customer gets.
const (
	wifiToolName          = "ubah_wifi"
	wifiSettingEnabled    = "modem.wifi_self_service"
	wifiSettingCooldown   = "modem.wifi_cooldown_minutes"
	wifiDefaultCooldown   = 60
	wifiActionTimeout     = 2 * time.Minute
	wifiMinPasswordLength = 8
	wifiMaxPasswordLength = 63
)

var wifiTool = ai.Tool{Type: "function", Function: ai.ToolFunction{
	Name:        wifiToolName,
	Description: "Mengubah nama WiFi (SSID) dan/atau password WiFi pada modem pelanggan yang sedang chat. HANYA panggil setelah pelanggan menyebut nilai barunya dan menjawab 'ya' saat kamu ulangi; kirim konfirmasi=true saat itu. Modem ditemukan otomatis dari data pelanggan.",
	Parameters: json.RawMessage(`{"type":"object","properties":{
		"nama_wifi":{"type":"string","description":"Nama WiFi baru, 1-32 karakter. Kosongkan bila tidak diubah."},
		"password_wifi":{"type":"string","description":"Password WiFi baru, 8-63 karakter. Kosongkan bila tidak diubah."},
		"konfirmasi":{"type":"boolean","description":"true hanya bila pelanggan sudah mengonfirmasi nilai baru yang kamu ulangi."}
	},"required":["konfirmasi"]}`),
}}

const wifiGuardPrompt = `Pelanggan ini boleh mengganti nama dan password WiFi lewat chat dengan alat ubah_wifi. Aturan:
- Tanyakan nama WiFi baru dan/atau password baru. Password minimal 8 dan maksimal 63 karakter; sarankan kombinasi huruf dan angka.
- Sebelum memanggil alat, ULANGI nilai barunya ke pelanggan dan minta jawaban "ya". Baru setelah pelanggan menjawab ya, panggil ubah_wifi dengan konfirmasi=true. Jangan pernah memanggil dengan konfirmasi=true tanpa jawaban ya dari pelanggan.
- Prosesnya memakan waktu sampai satu menit; katakan itu sebelum memanggil alat.
- Setelah berhasil, beri tahu pelanggan bahwa semua perangkat (HP, laptop, TV) harus disambungkan ulang ke WiFi dengan nama/password baru, dan jangan menuliskan password lama.
- Kalau alat menjawab gagal, sampaikan alasannya apa adanya dan tawarkan bantuan teknisi; jangan mencoba berulang kali.`

var ssidRe = regexp.MustCompile(`^[\pL\pN _.\-]{1,32}$`)

// wifiToolFor returns the tool when this customer may use it: the feature
// switch is on, Chrome is installed, billing is active, and the customer is
// verified (so billing can say which modem is theirs).
func (e *Engine) wifiToolFor(ctx context.Context, bc *billing.Client, cust *billing.Lookup) *ai.Tool {
	if e.db == nil || bc == nil || cust == nil || cust.Count == 0 || cust.Primary() == nil {
		return nil
	}
	if e.db.GetSetting(ctx, wifiSettingEnabled, "false") != "true" || !modem.BrowserAvailable() {
		return nil
	}
	if n, err := e.db.ListModemProfiles(ctx); err != nil || len(n) == 0 {
		return nil
	}
	t := wifiTool
	return &t
}

func (e *Engine) chromeDir() string {
	root := e.mediaRoot()
	if root == "" {
		return ""
	}
	return filepath.Join(filepath.Dir(root), "chrome")
}

// runWiFiChange is the tool. It returns JSON for the model and records the
// run in the modem history either way.
func (e *Engine) runWiFiChange(ctx context.Context, bc *billing.Client, ch waChat, sender string, cust *billing.Customer, args json.RawMessage) string {
	var in struct {
		SSID     string `json:"nama_wifi"`
		Password string `json:"password_wifi"`
		Confirm  bool   `json:"konfirmasi"`
	}
	_ = json.Unmarshal(args, &in)
	in.SSID, in.Password = strings.TrimSpace(in.SSID), strings.TrimSpace(in.Password)
	fail := func(msg string) string { return toolJSON(map[string]any{"ok": false, "error": msg}) }
	if cust == nil || bc == nil {
		return fail("Pelanggan belum terverifikasi; perubahan WiFi hanya untuk pelanggan terverifikasi.")
	}
	if in.SSID == "" && in.Password == "" {
		return fail("Sebutkan nama WiFi baru, password baru, atau keduanya.")
	}
	if in.SSID != "" && !ssidRe.MatchString(in.SSID) {
		return fail("Nama WiFi harus 1-32 karakter: huruf, angka, spasi, titik, strip, atau garis bawah.")
	}
	if in.Password != "" && (len(in.Password) < wifiMinPasswordLength || len(in.Password) > wifiMaxPasswordLength) {
		return fail(fmt.Sprintf("Password WiFi harus %d sampai %d karakter.", wifiMinPasswordLength, wifiMaxPasswordLength))
	}
	if !in.Confirm {
		return fail("Belum dikonfirmasi pelanggan. Ulangi nilai barunya ke pelanggan, minta jawaban ya, lalu panggil lagi dengan konfirmasi=true.")
	}
	cooldown := settingInt(ctx, e.db, wifiSettingCooldown, wifiDefaultCooldown)
	if last, err := e.db.LastModemChangeAt(ctx, cust.CustomerID, ""); err == nil && last != nil && cooldown > 0 {
		if wait := time.Duration(cooldown)*time.Minute - time.Since(*last); wait > 0 {
			return fail(fmt.Sprintf("WiFi baru saja diubah. Perubahan berikutnya bisa dilakukan sekitar %d menit lagi.", int(wait.Minutes())+1))
		}
	}

	// The modem's address is what billing says the customer's session has.
	raw, err := bc.Execute(ctx, sender, connToolName, json.RawMessage(`{"customer_id":`+jsonString(cust.CustomerID)+`}`))
	if err != nil {
		return fail("Status koneksi pelanggan tidak bisa dibaca dari billing, jadi modem tidak bisa ditemukan.")
	}
	var cs connStatusResult
	_ = json.Unmarshal(raw, &cs)
	ip := strings.TrimSpace(cs.Radius.IP)
	if ip == "" || cs.Radius.Status != "online" {
		return fail("Modem pelanggan sedang tidak online (sesi internet tidak aktif), jadi tidak bisa dihubungi. Coba lagi setelah internet tersambung.")
	}

	// Which model: the ONT serial from billing's technician view when it is
	// on, else the default profile.
	serial := ""
	if tr, err := bc.ExecuteTechnician(ctx, sender, "cek_pelanggan", json.RawMessage(`{"pelanggan":`+jsonString(cust.CustomerID)+`}`)); err == nil {
		var pr struct {
			ModemSN string `json:"modem_sn"`
			OltSN   string `json:"olt_sn"`
		}
		_ = json.Unmarshal(tr, &pr)
		serial = pick(pr.OltSN, pr.ModemSN)
	}
	prof, why, err := e.db.ModemProfileForSerial(ctx, serial)
	if err != nil || prof == nil {
		return fail("Belum ada profil modem di dashboard (Maintenance › Bot).")
	}
	if strings.TrimSpace(prof.WiFiPath) == "" {
		return fail("Profil modem \"" + prof.Name + "\" belum punya halaman WiFi; operator perlu mengisinya di Maintenance › Bot.")
	}

	chk := modem.New(e.chromeDir())
	chk.Timeout = wifiActionTimeout
	start := time.Now()
	res, err := chk.SetWiFi(ctx, modem.Target{Host: ip}, modem.Profile{
		Name: prof.Name, Username: prof.Username, Password: prof.Password, Scheme: prof.Scheme, Port: prof.Port,
		LoginPath: prof.LoginPath, UserSelector: prof.UserSelector, PassSelector: prof.PassSelector, SubmitSelector: prof.SubmitSelector,
	}, prof.WiFiPath, prof.WiFiSSIDSelector, prof.WiFiPassSelector, prof.WiFiSaveSelector, modem.WiFiChange{SSID: in.SSID, Password: in.Password})

	rec := &store.ModemCheck{Kind: "wifi", ProfileName: prof.Name + " (" + why + ")", Target: ip, CustomerRef: cust.CustomerID + " " + cust.Name,
		Mode: modem.ModeBrowser, CreatedBy: "pelanggan " + sender, DurationMS: time.Since(start).Milliseconds()}
	pid := prof.ID
	rec.ProfileID = &pid
	req := map[string]any{"nama_wifi": in.SSID, "password_diubah": in.Password != ""}
	rb, _ := json.Marshal(req)
	rec.Request = string(rb)
	if res != nil {
		rec.LoggedIn, rec.PageText = res.LoggedIn, clampRunes(res.Text, 20000)
		rec.Metrics, _ = json.Marshal(map[string]any{"applied": res.Applied, "verified": res.Verified, "ssid_before": res.SSIDBefore, "ssid_after": res.SSIDAfter, "how": res.How})
		if len(res.Screenshot) > 0 {
			if rel, werr := e.saveModemShot(res.Screenshot); werr == nil {
				rec.Screenshot = rel
			}
		}
	}
	if err != nil {
		rec.Error = clampRunes(err.Error(), 500)
		rec.Summary = "Perubahan WiFi gagal"
	} else {
		rec.OK = res.Applied
		rec.Summary = "WiFi diubah"
		if in.SSID != "" {
			rec.Summary += " ke \"" + in.SSID + "\""
		}
		if !res.Verified {
			rec.Summary += " (belum terverifikasi)"
		}
	}
	if dberr := e.db.CreateModemCheck(ctx, rec); dberr != nil {
		e.log.Warn("bot: gagal mencatat perubahan WiFi", "err", dberr)
	}
	e.db.Log(ctx, "bot", "wifi.change", fmt.Sprintf("%s (%s) via %s: ok=%v %s", cust.Name, cust.CustomerID, ip, rec.OK, rec.Error))
	e.broadcast("modem", map[string]any{"id": rec.ID, "kind": "wifi"})
	if err != nil {
		return fail(err.Error())
	}
	out := map[string]any{"ok": res.Applied, "terverifikasi": res.Verified, "nama_wifi_sekarang": res.SSIDAfter, "password_diubah": in.Password != "",
		"catatan": "Semua perangkat harus disambungkan ulang ke WiFi dengan nama/password baru."}
	if !res.Verified {
		out["catatan"] = "Perubahan dikirim ke modem tetapi nama yang terbaca belum sama; minta pelanggan mengecek daftar WiFi dalam 1-2 menit."
	}
	return toolJSON(out)
}

// saveModemShot writes a screenshot under media/modem (same place the
// dashboard's own checks use) and returns the media-relative path.
func (e *Engine) saveModemShot(data []byte) (string, error) {
	root := e.mediaRoot()
	if root == "" {
		return "", errors.New("media dir belum diatur")
	}
	dir := filepath.Join(root, "modem")
	if err := os.MkdirAll(dir, 0o750); err != nil {
		return "", err
	}
	name := time.Now().Format("20060102-150405.000000") + ".png"
	if err := os.WriteFile(filepath.Join(dir, name), data, 0o640); err != nil {
		return "", err
	}
	return "modem/" + name, nil
}

func jsonString(s string) string {
	b, _ := json.Marshal(s)
	return string(b)
}
