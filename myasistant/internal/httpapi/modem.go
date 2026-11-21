package httpapi

import (
	"context"
	"database/sql"
	"encoding/json"
	"errors"
	"fmt"
	"net/http"
	"os"
	"path/filepath"
	"regexp"
	"strconv"
	"strings"
	"time"

	"github.com/ragil/myasistant/internal/modem"
	"github.com/ragil/myasistant/internal/modemsvc"
	"github.com/ragil/myasistant/internal/store"
)

// The "Maintenance → Bot" page: credential profiles per modem model, a form
// to check one modem now, and the history of checks.

func (s *Server) pageModemBot(w http.ResponseWriter, r *http.Request) {
	s.renderPage(w, r, "modem_bot", "Bot Modem", map[string]any{})
}

func (s *Server) modemChecker() *modem.Checker {
	return modem.New(filepath.Join(s.cfg.DataDir, "chrome"))
}

// modemService is the shared "log in, read, record" path, which the bot uses
// too; see internal/modemsvc.
func (s *Server) modemService() *modemsvc.Service {
	return &modemsvc.Service{DB: s.db, AI: s.ai, MediaDir: s.cfg.MediaDir(), DataDir: s.cfg.DataDir, Log: s.log}
}

// apiModemStatus answers GET /api/modem/status: which mode this server can run.
func (s *Server) apiModemStatus(w http.ResponseWriter, r *http.Request) {
	path := modem.BrowserPath()
	writeJSON(w, http.StatusOK, map[string]any{
		"browser": path != "", "browser_path": path, "ai": s.ai != nil && s.ai.Ready(),
	})
}

// ---- profiles

func (s *Server) apiListModemProfiles(w http.ResponseWriter, r *http.Request) {
	rows, err := s.db.ListModemProfiles(r.Context())
	if err != nil {
		s.fail(w, r, err, "gagal memuat profil modem")
		return
	}
	// Passwords stay on the server; the page shows a mask and sends a new
	// value only when the operator types one.
	if userFrom(r.Context()) == nil || userFrom(r.Context()).Role != store.RoleAdmin {
		for _, p := range rows {
			p.Password = ""
		}
	}
	writeJSON(w, http.StatusOK, rows)
}

type modemProfileRequest struct {
	Name           *string  `json:"name"`
	Vendor         *string  `json:"vendor"`
	Username       *string  `json:"username"`
	Password       *string  `json:"password"`
	Scheme         *string  `json:"scheme"`
	Port           *int     `json:"port"`
	LoginPath      *string  `json:"login_path"`
	UserSelector   *string  `json:"user_selector"`
	PassSelector   *string  `json:"pass_selector"`
	SubmitSelector *string  `json:"submit_selector"`
	StatusPaths    []string `json:"status_paths"`
	StatusText     *string  `json:"status_paths_text"`
	Hint           *string  `json:"hint"`
	Notes          *string  `json:"notes"`
	IsDefault      *bool    `json:"is_default"`
	WiFiPath       *string  `json:"wifi_path"`
	WiFiSSIDSel    *string  `json:"wifi_ssid_selector"`
	WiFiPassSel    *string  `json:"wifi_pass_selector"`
	WiFiSaveSel    *string  `json:"wifi_save_selector"`
	NetworkPath    *string  `json:"network_path"`
}

func (req *modemProfileRequest) apply(p *store.ModemProfile) {
	set := func(dst *string, src *string, max int) {
		if src != nil {
			*dst = clampStr(strings.TrimSpace(*src), max)
		}
	}
	set(&p.Name, req.Name, 120)
	set(&p.Vendor, req.Vendor, 80)
	set(&p.Username, req.Username, 120)
	if req.Password != nil && *req.Password != "" {
		p.Password = clampStr(*req.Password, 200)
	}
	set(&p.Scheme, req.Scheme, 8)
	if req.Port != nil {
		p.Port = *req.Port
	}
	set(&p.LoginPath, req.LoginPath, 200)
	set(&p.UserSelector, req.UserSelector, 200)
	set(&p.PassSelector, req.PassSelector, 200)
	set(&p.SubmitSelector, req.SubmitSelector, 200)
	if req.StatusPaths != nil {
		p.StatusPaths = req.StatusPaths
	} else if req.StatusText != nil {
		p.StatusPaths = strings.FieldsFunc(*req.StatusText, func(r rune) bool { return r == ',' || r == '\n' || r == ' ' })
	}
	set(&p.Hint, req.Hint, 1000)
	set(&p.Notes, req.Notes, 1000)
	set(&p.NetworkPath, req.NetworkPath, 200)
	set(&p.WiFiPath, req.WiFiPath, 200)
	set(&p.WiFiSSIDSelector, req.WiFiSSIDSel, 200)
	set(&p.WiFiPassSelector, req.WiFiPassSel, 200)
	set(&p.WiFiSaveSelector, req.WiFiSaveSel, 200)
	if req.IsDefault != nil {
		p.IsDefault = *req.IsDefault
	}
}

func (s *Server) apiCreateModemProfile(w http.ResponseWriter, r *http.Request) {
	var req modemProfileRequest
	if !decodeBody(w, r, &req) {
		return
	}
	p := &store.ModemProfile{Scheme: "http", Port: 80, LoginPath: "/", CreatedBy: actor(r)}
	req.apply(p)
	if err := s.db.CreateModemProfile(r.Context(), p); err != nil {
		writeErr(w, http.StatusBadRequest, err.Error())
		return
	}
	s.audit(r, "modem.profile.create", p.Name)
	writeJSON(w, http.StatusCreated, p)
}

func (s *Server) apiUpdateModemProfile(w http.ResponseWriter, r *http.Request) {
	id, err := idParam(r)
	if err != nil {
		writeErr(w, http.StatusBadRequest, "id tidak valid")
		return
	}
	var req modemProfileRequest
	if !decodeBody(w, r, &req) {
		return
	}
	p, err := s.db.ModemProfileByID(r.Context(), id)
	if err != nil {
		s.fail(w, r, err, "gagal memuat profil modem")
		return
	}
	req.apply(p)
	if err := s.db.UpdateModemProfile(r.Context(), p); err != nil {
		writeErr(w, http.StatusBadRequest, err.Error())
		return
	}
	s.audit(r, "modem.profile.update", p.Name)
	writeJSON(w, http.StatusOK, p)
}

func (s *Server) apiDeleteModemProfile(w http.ResponseWriter, r *http.Request) {
	id, err := idParam(r)
	if err != nil {
		writeErr(w, http.StatusBadRequest, "id tidak valid")
		return
	}
	if err := s.db.DeleteModemProfile(r.Context(), id); err != nil {
		if errors.Is(err, sql.ErrNoRows) {
			writeErr(w, http.StatusNotFound, "profil tidak ditemukan")
			return
		}
		s.fail(w, r, err, "gagal menghapus profil modem")
		return
	}
	s.audit(r, "modem.profile.delete", "Profil #"+strconv.FormatInt(id, 10))
	writeJSON(w, http.StatusOK, map[string]any{"ok": true})
}

// ---- checks

var hostRe = regexp.MustCompile(`^[A-Za-z0-9.\-:\[\]]+$`)

type modemCheckRequest struct {
	Target      string `json:"target"`
	ProfileID   int64  `json:"profile_id"`
	CustomerRef string `json:"customer_ref"`
	Mode        string `json:"mode"` // auto (default) | browser | http
}

// apiRunModemCheck answers POST /api/modem/check. It is synchronous: a check
// takes ten to sixty seconds and the operator is watching.
func (s *Server) apiRunModemCheck(w http.ResponseWriter, r *http.Request) {
	var req modemCheckRequest
	if !decodeBody(w, r, &req) {
		return
	}
	host := strings.TrimSpace(req.Target)
	host = strings.TrimPrefix(strings.TrimPrefix(host, "http://"), "https://")
	host = strings.TrimRight(host, "/")
	if host == "" || !hostRe.MatchString(host) || len(host) > 100 {
		writeErr(w, http.StatusBadRequest, "alamat modem tidak valid, isi IP atau host (boleh dengan :port)")
		return
	}
	var prof *store.ModemProfile
	var err error
	if req.ProfileID > 0 {
		prof, err = s.db.ModemProfileByID(r.Context(), req.ProfileID)
		if err != nil {
			writeErr(w, http.StatusBadRequest, "profil modem tidak ditemukan")
			return
		}
	} else {
		list, _ := s.db.ListModemProfiles(r.Context())
		if len(list) == 0 {
			writeErr(w, http.StatusBadRequest, "belum ada profil modem; tambahkan contoh modem beserta username dan password-nya dulu")
			return
		}
		prof = list[0]
	}
	mode := strings.ToLower(strings.TrimSpace(req.Mode))
	switch mode {
	case "", "auto", modem.ModeBrowser, modem.ModeHTTP:
	default:
		writeErr(w, http.StatusBadRequest, "mode harus auto, browser, atau http")
		return
	}
	if mode == modem.ModeBrowser && !modem.BrowserAvailable() {
		writeErr(w, http.StatusBadRequest, "Chrome belum terpasang di server; pasang Google Chrome lalu coba lagi, atau pakai mode http")
		return
	}

	chk := s.modemChecker()
	tg := modem.Target{Host: host}
	pf := modem.Profile{Name: prof.Name, Username: prof.Username, Password: prof.Password, Scheme: prof.Scheme, Port: prof.Port,
		LoginPath: prof.LoginPath, UserSelector: prof.UserSelector, PassSelector: prof.PassSelector, SubmitSelector: prof.SubmitSelector,
		StatusPaths: prof.StatusPaths}
	start := time.Now()
	ctx, cancel := context.WithTimeout(context.WithoutCancel(r.Context()), 2*time.Minute)
	defer cancel()
	var res *modem.Result
	switch mode {
	case modem.ModeBrowser:
		res, err = chk.CheckBrowser(ctx, tg, pf)
	case modem.ModeHTTP:
		res, err = chk.CheckHTTP(ctx, tg, pf)
	default:
		res, err = chk.Check(ctx, tg, pf)
	}
	rec := &store.ModemCheck{ProfileName: prof.Name, Target: host, CustomerRef: clampStr(strings.TrimSpace(req.CustomerRef), 120),
		CreatedBy: actor(r), DurationMS: time.Since(start).Milliseconds()}
	pid := prof.ID
	rec.ProfileID = &pid
	if res != nil {
		rec.Mode, rec.LoggedIn, rec.Title, rec.PageText = res.Mode, res.LoggedIn, clampStr(res.Title, 200), clampStr(res.Text, 60000)
	}
	if err != nil {
		rec.Error = clampStr(err.Error(), 500)
	} else {
		rec.OK = res.LoggedIn
		if !res.LoggedIn {
			rec.Error = clampStr(res.Note, 500)
		}
	}
	if res != nil && len(res.Screenshot) > 0 {
		if rel, werr := s.saveModemShot(res.Screenshot); werr == nil {
			rec.Screenshot = rel
		} else {
			s.log.Warn("httpapi: gagal menyimpan tangkapan layar modem", "err", werr)
		}
	}
	if res != nil && res.Text != "" {
		summary, metrics := s.summarizeModem(ctx, prof, res)
		rec.Summary, rec.Metrics = summary, metrics
	}
	if err := s.db.CreateModemCheck(r.Context(), rec); err != nil {
		s.fail(w, r, err, "gagal menyimpan hasil pengecekan")
		return
	}
	s.audit(r, "modem.check", host+" via "+prof.Name+" ("+rec.Mode+", ok="+strconv.FormatBool(rec.OK)+")")
	out := map[string]any{"check": rec}
	if res != nil {
		out["note"] = res.Note
		out["pages"] = res.Pages
	}
	writeJSON(w, http.StatusOK, out)
}

// saveModemShot writes a screenshot under media/modem and returns its
// media-relative path.
func (s *Server) saveModemShot(data []byte) (string, error) {
	dir := filepath.Join(s.cfg.MediaDir(), "modem")
	if err := os.MkdirAll(dir, 0o750); err != nil {
		return "", err
	}
	name := time.Now().Format("20060102-150405.000000") + ".png"
	if err := os.WriteFile(filepath.Join(dir, name), data, 0o640); err != nil {
		return "", err
	}
	return "modem/" + name, nil
}

const modemSummaryPrompt = `Kamu teknisi NOC yang membaca halaman web sebuah modem/ONT pelanggan ISP. Dari teks halaman yang diberikan (hasil scraping, bisa berantakan), isi JSON dengan kunci:
- merek_model: merek/model modem bila terlihat, atau "".
- status_wan: "connected" | "disconnected" | "" (tidak terlihat).
- wan_ip: alamat IP WAN/PPPoE bila ada, atau "".
- pon_status: status PON/fiber (mis. "O5 Operation", "LOS"), atau "".
- rx_power: redaman/RX optical power persis seperti tertulis (mis. "-24.3 dBm"), atau "".
- tx_power: TX optical power, atau "".
- uptime: uptime perangkat bila ada, atau "".
- jumlah_perangkat: angka perangkat terhubung (LAN/WiFi) bila ada, atau "".
- ssid: nama WiFi bila ada, atau "".
- ringkasan: 1-2 kalimat untuk teknisi tentang kondisi modem ini.
- saran: langkah berikutnya bila ada masalah (redaman buruk, WAN putus, LOS), atau "" bila normal.
Jangan mengarang nilai yang tidak ada di teks. Jawab HANYA JSON.`

// summarizeModem asks the model to turn the page text into fields; without a
// model the raw text is still saved.
func (s *Server) summarizeModem(ctx context.Context, prof *store.ModemProfile, res *modem.Result) (string, json.RawMessage) {
	if s.ai == nil || !s.ai.Ready() {
		return "", json.RawMessage(`{}`)
	}
	ctx, cancel := context.WithTimeout(ctx, 45*time.Second)
	defer cancel()
	user := "Profil modem: " + prof.Name
	if strings.TrimSpace(prof.Hint) != "" {
		user += "\nPetunjuk operator untuk membaca halaman modem ini: " + prof.Hint
	}
	user += "\nLogin berhasil: " + strconv.FormatBool(res.LoggedIn) + "\nJudul halaman: " + res.Title + "\n\n=== Teks halaman ===\n" + clampStr(res.Text, 12000)
	raw, err := s.ai.Complete(ctx, modemSummaryPrompt, user)
	if err != nil {
		s.log.Warn("httpapi: ringkasan modem gagal", "err", err)
		return "", json.RawMessage(`{}`)
	}
	txt := strings.TrimSpace(raw)
	if i := strings.IndexByte(txt, '{'); i >= 0 {
		if j := strings.LastIndexByte(txt, '}'); j > i {
			txt = txt[i : j+1]
		}
	}
	var m map[string]any
	if json.Unmarshal([]byte(txt), &m) != nil {
		return clampStr(raw, 600), json.RawMessage(`{}`)
	}
	summary, _ := m["ringkasan"].(string)
	b, _ := json.Marshal(m)
	return clampStr(summary, 600), json.RawMessage(b)
}

func (s *Server) apiListModemChecks(w http.ResponseWriter, r *http.Request) {
	rows, err := s.db.ListModemChecks(r.Context(), strings.TrimSpace(r.URL.Query().Get("q")), intQuery(r, "limit", 100, 1, 500))
	if err != nil {
		s.fail(w, r, err, "gagal memuat riwayat pengecekan")
		return
	}
	writeJSON(w, http.StatusOK, rows)
}

func (s *Server) apiModemCheck(w http.ResponseWriter, r *http.Request) {
	id, err := idParam(r)
	if err != nil {
		writeErr(w, http.StatusBadRequest, "id tidak valid")
		return
	}
	c, err := s.db.ModemCheckByID(r.Context(), id)
	if err != nil {
		s.fail(w, r, err, "gagal memuat pengecekan")
		return
	}
	writeJSON(w, http.StatusOK, c)
}

// apiModemShot answers GET /api/modem/checks/{id}/screenshot.
func (s *Server) apiModemShot(w http.ResponseWriter, r *http.Request) {
	id, err := idParam(r)
	if err != nil {
		writeErr(w, http.StatusBadRequest, "id tidak valid")
		return
	}
	c, err := s.db.ModemCheckByID(r.Context(), id)
	if err != nil || c.Screenshot == "" {
		writeErr(w, http.StatusNotFound, "tangkapan layar tidak ada")
		return
	}
	s.serveMediaFile(w, r, id, c.Screenshot, fmt.Sprintf("modem-%d.png", id), "image/png", true)
}

type modemWiFiRequest struct {
	Target      string `json:"target"`
	ProfileID   int64  `json:"profile_id"`
	CustomerRef string `json:"customer_ref"`
	SSID        string `json:"ssid"`
	Password    string `json:"password"`
}

// apiModemWiFi answers POST /api/modem/wifi: change a modem's WiFi name
// and/or password from the dashboard, through the browser.
func (s *Server) apiModemWiFi(w http.ResponseWriter, r *http.Request) {
	var req modemWiFiRequest
	if !decodeBody(w, r, &req) {
		return
	}
	host := strings.TrimSpace(req.Target)
	host = strings.TrimPrefix(strings.TrimPrefix(host, "http://"), "https://")
	host = strings.TrimRight(host, "/")
	if host == "" || !hostRe.MatchString(host) || len(host) > 100 {
		writeErr(w, http.StatusBadRequest, "alamat modem tidak valid")
		return
	}
	req.SSID, req.Password = strings.TrimSpace(req.SSID), strings.TrimSpace(req.Password)
	if req.SSID == "" && req.Password == "" {
		writeErr(w, http.StatusBadRequest, "isi nama WiFi baru, password baru, atau keduanya")
		return
	}
	if req.SSID != "" && len([]rune(req.SSID)) > 32 {
		writeErr(w, http.StatusBadRequest, "nama WiFi maksimal 32 karakter")
		return
	}
	if req.Password != "" && (len(req.Password) < 8 || len(req.Password) > 63) {
		writeErr(w, http.StatusBadRequest, "password WiFi harus 8 sampai 63 karakter")
		return
	}
	if !modem.BrowserAvailable() {
		writeErr(w, http.StatusBadRequest, "mengubah WiFi butuh Chrome di server")
		return
	}
	prof, err := s.db.ModemProfileByID(r.Context(), req.ProfileID)
	if err != nil {
		writeErr(w, http.StatusBadRequest, "profil modem tidak ditemukan")
		return
	}
	if strings.TrimSpace(prof.WiFiPath) == "" {
		writeErr(w, http.StatusBadRequest, "profil ini belum punya halaman WiFi; isi \"Path halaman WiFi\" di profil")
		return
	}
	chk := s.modemChecker()
	chk.Timeout = 2 * time.Minute
	ctx, cancel := context.WithTimeout(context.WithoutCancel(r.Context()), 3*time.Minute)
	defer cancel()
	start := time.Now()
	res, err := chk.SetWiFi(ctx, modem.Target{Host: host}, modem.Profile{
		Name: prof.Name, Username: prof.Username, Password: prof.Password, Scheme: prof.Scheme, Port: prof.Port,
		LoginPath: prof.LoginPath, UserSelector: prof.UserSelector, PassSelector: prof.PassSelector, SubmitSelector: prof.SubmitSelector,
	}, prof.WiFiPath, prof.WiFiSSIDSelector, prof.WiFiPassSelector, prof.WiFiSaveSelector, modem.WiFiChange{SSID: req.SSID, Password: req.Password})
	rec := &store.ModemCheck{Kind: "wifi", ProfileName: prof.Name, Target: host, CustomerRef: clampStr(strings.TrimSpace(req.CustomerRef), 120),
		Mode: modem.ModeBrowser, CreatedBy: actor(r), DurationMS: time.Since(start).Milliseconds()}
	pid := prof.ID
	rec.ProfileID = &pid
	rb, _ := json.Marshal(map[string]any{"nama_wifi": req.SSID, "password_diubah": req.Password != ""})
	rec.Request = string(rb)
	if res != nil {
		rec.LoggedIn, rec.PageText = res.LoggedIn, clampStr(res.Text, 20000)
		rec.Metrics, _ = json.Marshal(map[string]any{"applied": res.Applied, "verified": res.Verified, "ssid_before": res.SSIDBefore, "ssid_after": res.SSIDAfter, "how": res.How})
		if len(res.Screenshot) > 0 {
			if rel, werr := s.saveModemShot(res.Screenshot); werr == nil {
				rec.Screenshot = rel
			}
		}
	}
	if err != nil {
		rec.Error = clampStr(err.Error(), 500)
		rec.Summary = "Perubahan WiFi gagal"
	} else {
		rec.OK = res.Applied
		rec.Summary = "WiFi diubah"
		if req.SSID != "" {
			rec.Summary += " ke \"" + req.SSID + "\""
		}
		if !res.Verified {
			rec.Summary += " (belum terverifikasi)"
		}
	}
	if dberr := s.db.CreateModemCheck(r.Context(), rec); dberr != nil {
		s.fail(w, r, dberr, "gagal menyimpan riwayat")
		return
	}
	s.audit(r, "modem.wifi", host+" via "+prof.Name+" ok="+strconv.FormatBool(rec.OK))
	out := map[string]any{"check": rec}
	if res != nil {
		out["note"] = res.Note
	}
	if err != nil {
		out["error"] = err.Error()
	}
	writeJSON(w, http.StatusOK, out)
}
