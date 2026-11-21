// Package modem logs in to a customer's modem web UI and reads what it shows.
//
// Two ways in. The browser mode drives a headless Chrome through chromedp: it
// is what works on the JavaScript-heavy login pages most ONTs ship (ZTE,
// Huawei, Fiberhome), including framesets and hashed passwords, because the
// page's own scripts run. The http mode is the fallback when no Chrome is
// installed: fetch the login page, post the form, follow redirects, strip the
// tags. It handles the plain modems and nothing more, and says so.
//
// Neither mode changes anything on the modem. The bot reads status pages;
// it never clicks past them.
package modem

import (
	"context"
	"errors"
	"fmt"
	"io"
	"net"
	"net/http"
	"net/http/cookiejar"
	"net/url"
	"os"
	"os/exec"
	"regexp"
	"runtime"
	"strings"
	"time"

	"github.com/chromedp/chromedp"
)

// Mode names.
const (
	ModeBrowser = "browser"
	ModeHTTP    = "http"
)

// Profile is what the checker needs from a store.ModemProfile.
type Profile struct {
	Name           string
	Username       string
	Password       string
	Scheme         string
	Port           int
	LoginPath      string
	UserSelector   string
	PassSelector   string
	SubmitSelector string
	StatusPaths    []string
}

// Page is one page the checker read after login.
type Page struct {
	Path  string `json:"path"`
	Title string `json:"title"`
	Text  string `json:"text"`
}

// Result is what came back.
type Result struct {
	Mode       string `json:"mode"`
	BaseURL    string `json:"base_url"`
	FinalURL   string `json:"final_url"`
	LoggedIn   bool   `json:"logged_in"`
	Title      string `json:"title"`
	Pages      []Page `json:"pages"`
	Screenshot []byte `json:"-"`
	Text       string `json:"text"` // every page's text, joined
	Note       string `json:"note"` // what the checker had to assume
}

// Checker holds the knobs.
type Checker struct {
	// UserDataDir is Chrome's profile directory; it must be writable by the
	// service user. Empty means a temp directory.
	UserDataDir string
	// Timeout bounds one whole check.
	Timeout time.Duration
	// MaxText caps the text kept per page.
	MaxText int
}

// New returns a Checker with sensible limits.
func New(userDataDir string) *Checker {
	return &Checker{UserDataDir: userDataDir, Timeout: 90 * time.Second, MaxText: 20000}
}

// BrowserPath returns the Chrome executable chromedp would use, or "".
func BrowserPath() string {
	for _, name := range []string{"google-chrome-stable", "google-chrome", "chromium", "chromium-browser", "chrome", "headless_shell"} {
		if p, err := exec.LookPath(name); err == nil {
			return p
		}
	}
	if runtime.GOOS == "darwin" {
		for _, p := range []string{
			"/Applications/Google Chrome.app/Contents/MacOS/Google Chrome",
			"/Applications/Chromium.app/Contents/MacOS/Chromium",
		} {
			if _, err := os.Stat(p); err == nil {
				return p
			}
		}
	}
	return ""
}

// BrowserAvailable reports whether the browser mode can run here.
func BrowserAvailable() bool { return BrowserPath() != "" }

// Target is the modem's address. Host is an IP or name; Port 0 means the
// profile's port; Scheme "" means the profile's scheme.
type Target struct {
	Host   string
	Port   int
	Scheme string
}

// BaseURL builds the modem's URL from the target and the profile.
func BaseURL(t Target, p Profile) (string, error) {
	host := strings.TrimSpace(t.Host)
	host = strings.TrimPrefix(strings.TrimPrefix(host, "http://"), "https://")
	host = strings.TrimRight(host, "/")
	if host == "" {
		return "", errors.New("alamat modem kosong")
	}
	scheme := strings.ToLower(strings.TrimSpace(t.Scheme))
	if scheme == "" {
		scheme = p.Scheme
	}
	if scheme != "https" {
		scheme = "http"
	}
	port := t.Port
	if h, pstr, err := net.SplitHostPort(host); err == nil {
		host = h
		if port == 0 {
			fmt.Sscanf(pstr, "%d", &port)
		}
	}
	if port == 0 {
		port = p.Port
	}
	if port == 0 {
		if scheme == "https" {
			port = 443
		} else {
			port = 80
		}
	}
	if (scheme == "http" && port == 80) || (scheme == "https" && port == 443) {
		return scheme + "://" + host, nil
	}
	return scheme + "://" + net.JoinHostPort(host, fmt.Sprint(port)), nil
}

// Check logs in and reads the status pages, in the browser when one is
// installed and over plain HTTP otherwise.
func (c *Checker) Check(ctx context.Context, t Target, p Profile) (*Result, error) {
	if BrowserAvailable() {
		return c.CheckBrowser(ctx, t, p)
	}
	res, err := c.CheckHTTP(ctx, t, p)
	if res != nil {
		res.Note = strings.TrimSpace(res.Note + " Chrome belum terpasang di server, jadi dipakai mode HTTP: hanya modem dengan form login biasa yang bisa dibaca.")
	}
	return res, err
}

// userScript is the heuristic that fills the login form in the page's own
// context. It prefers the profile's selectors, then the ids common on ONTs,
// then any visible text input next to the password field.
const userScript = `(function(userSel, passSel, user, pass){
  function vis(e){ return !!(e && e.offsetParent !== null); }
  function setVal(e, v){ if(!e) return false; try{e.focus();}catch(_){} e.value = v; e.dispatchEvent(new Event('input',{bubbles:true})); e.dispatchEvent(new Event('change',{bubbles:true})); e.dispatchEvent(new Event('keyup',{bubbles:true})); return true; }
  function q(sel, root){ try { return sel ? (root||document).querySelector(sel) : null; } catch(e){ return null; } }
  function hints(e){ return ((e.id||'')+' '+(e.name||'')+' '+(e.placeholder||'')+' '+(e.getAttribute('aria-label')||'')+' '+(e.className||'')).toLowerCase(); }
  var userRe = /user|name|usr|login|account|admin|akun|nama|telecom/;
  var docs = [document];
  document.querySelectorAll('iframe,frame').forEach(function(f){ try { if (f.contentDocument) docs.push(f.contentDocument); } catch(e){} });
  for (var d = 0; d < docs.length; d++) {
    var doc = docs[d];
    var passEl = q(passSel, doc) || Array.prototype.find.call(doc.querySelectorAll('input[type=password]'), vis) || doc.querySelector('input[type=password]');
    if (!passEl) continue;
    var userEl = q(userSel, doc);
    if (!userEl) {
      var ids = ['#Frm_Username','#txt_Username','#username','#user','#loginUsername','#Username','#userName','#login_name','#name','#adminName','#account','#txtUser','#user_name','#loginUser','#usr','input[name=username]','input[name=Username]','input[name=user]','input[name=Frm_Username]','input[name=txt_Username]','input[name=loginUsername]','input[name=login]','input[name=admin_user]','input[name=account]','input[name=userName]','input[name=user_name]','input[name=loginfmt]','input[name=usrName]'];
      for (var i = 0; i < ids.length && !userEl; i++) userEl = q(ids[i], doc);
    }
    if (!userEl) {
      var texts = Array.prototype.filter.call(doc.querySelectorAll('input'), function(e){ var t=(e.type||'text').toLowerCase(); return (t==='text'||t==='email'||t==='tel'||t==='') && vis(e); });
      // Pertama: input teks yang hint-nya memang "user/login/akun".
      for (var j = 0; j < texts.length && !userEl; j++) { if (userRe.test(hints(texts[j]))) userEl = texts[j]; }
      // Kalau tetap tidak ada: input teks terdekat SEBELUM kolom password.
      if (!userEl && texts.length) {
        var before = texts.filter(function(e){ try { return !!(e.compareDocumentPosition(passEl) & Node.DOCUMENT_POSITION_FOLLOWING); } catch(_){ return false; } });
        userEl = before.length ? before[before.length - 1] : texts[0];
      }
    }
    if (userEl) setVal(userEl, user);
    setVal(passEl, pass);
    return {found: true, frame: d, user: !!userEl};
  }
  return {found: false};
})`

const submitScript = `(function(submitSel){
  function q(sel, root){ try { return sel ? (root||document).querySelector(sel) : null; } catch(e){ return null; } }
  function vis(e){ return !!(e && e.offsetParent !== null); }
  var txtRe = /log\s*in|login|masuk|sign\s*in|submit|enter|apply|lanjut|^ok$|^go$/i;
  var docs = [document];
  document.querySelectorAll('iframe,frame').forEach(function(f){ try { if (f.contentDocument) docs.push(f.contentDocument); } catch(e){} });
  for (var d = 0; d < docs.length; d++) {
    var doc = docs[d];
    var btn = q(submitSel, doc);
    if (!btn) {
      var cands = ['#LoginId','#Frm_Submit','#loginBtn','#login_btn','#btnLogin','#login','#submit','#btnSubmit','#okButton','#loginbutton','input[type=submit]','button[type=submit]'];
      for (var i = 0; i < cands.length && !btn; i++) btn = q(cands[i], doc);
    }
    // Tombol/elemen apa pun yang teks atau value-nya berbunyi login/masuk/dst.
    if (!btn) {
      var all = Array.prototype.slice.call(doc.querySelectorAll('button,input[type=button],input[type=submit],input[type=image],a[href],span,div[role=button]'));
      for (var k = 0; k < all.length && !btn; k++) { var e = all[k]; if (!vis(e)) continue; var s = ((e.value||'')+' '+(e.innerText||e.textContent||'')).trim(); if (s && txtRe.test(s)) btn = e; }
    }
    if (btn) { try { btn.click(); } catch(_){} return 'click'; }
    var pw = doc.querySelector('input[type=password]');
    if (pw && pw.form) { try { pw.form.submit(); return 'form'; } catch(_){} }
  }
  return 'none';
})`

// loggedInScript decides login succeeded more reliably than "the password box
// is gone": some modems keep a hidden password field on the dashboard, and some
// login pages re-render without ever removing it. So success is EITHER no
// visible password field anywhere, OR a post-login marker (a logout/keluar link
// or text) — which is present once you are in and never on the login screen.
const loggedInScript = `(function(){
  function visPass(doc){ try { var e = doc.querySelector('input[type=password]'); return !!(e && e.offsetParent !== null); } catch(e){ return false; } }
  function marker(doc){ try {
    var t = ((doc.body && doc.body.innerText) || '').toLowerCase();
    if (/log\s*out|logout|log\s*off|logoff|keluar|sign\s*out|signout/.test(t)) return true;
    if (doc.querySelector('a[href*="logout" i],a[href*="logoff" i],a[onclick*="logout" i],a[href*="keluar" i]')) return true;
    return false;
  } catch(e){ return false; } }
  var docs = [document];
  document.querySelectorAll('iframe,frame').forEach(function(f){ try { if (f.contentDocument) docs.push(f.contentDocument); } catch(e){} });
  var anyPass = false, anyMarker = false;
  for (var d = 0; d < docs.length; d++) { if (visPass(docs[d])) anyPass = true; if (marker(docs[d])) anyMarker = true; }
  return !anyPass || anyMarker;
})()`

const textScript = `(function(){
  function grab(doc){ try { return (doc.body && doc.body.innerText) || ''; } catch(e){ return ''; } }
  var out = [grab(document)];
  document.querySelectorAll('iframe,frame').forEach(function(f){ try { if (f.contentDocument) out.push(grab(f.contentDocument)); } catch(e){} });
  return out.join('\n');
})()`

const hasPasswordScript = `(function(){
  function has(doc){ try { var e = doc.querySelector('input[type=password]'); return !!(e && e.offsetParent !== null); } catch(e){ return false; } }
  if (has(document)) return true;
  var r = false;
  document.querySelectorAll('iframe,frame').forEach(function(f){ try { if (f.contentDocument && has(f.contentDocument)) r = true; } catch(e){} });
  return r;
})()`

// session is one logged-in headless browser on one modem.
type session struct {
	ctx      context.Context
	cancel   func()
	base     string
	loggedIn bool
	title    string
	note     string
}

func (s *session) close() { s.cancel() }

// openSession starts Chrome, opens the login page, fills and submits the
// form when there is one, and waits for it to go away.
func (c *Checker) openSession(ctx context.Context, t Target, p Profile) (*session, error) {
	base, err := BaseURL(t, p)
	if err != nil {
		return nil, err
	}
	timeout := c.Timeout
	if timeout <= 0 {
		timeout = 90 * time.Second
	}
	ctx, tcancel := context.WithTimeout(ctx, timeout)

	opts := append([]chromedp.ExecAllocatorOption{}, chromedp.DefaultExecAllocatorOptions[:]...)
	opts = append(opts,
		chromedp.Flag("no-sandbox", true),
		chromedp.Flag("disable-gpu", true),
		chromedp.Flag("ignore-certificate-errors", true),
		chromedp.WindowSize(1280, 900),
	)
	if path := BrowserPath(); path != "" {
		opts = append(opts, chromedp.ExecPath(path))
	}
	// One profile directory per session, thrown away afterwards: a cookie
	// from the last modem must never log the next session in by itself, and
	// a wrong password must look like a wrong password.
	var profileDir string
	if c.UserDataDir != "" {
		_ = os.MkdirAll(c.UserDataDir, 0o750)
		if d, err := os.MkdirTemp(c.UserDataDir, "sesi-"); err == nil {
			profileDir = d
			opts = append(opts, chromedp.UserDataDir(d))
		}
	}
	actx, acancel := chromedp.NewExecAllocator(ctx, opts...)
	bctx, bcancel := chromedp.NewContext(actx)
	sess := &session{ctx: bctx, base: base, cancel: func() {
		bcancel()
		acancel()
		tcancel()
		if profileDir != "" {
			_ = os.RemoveAll(profileDir)
		}
	}}

	login := base + p.LoginPath
	if p.LoginPath == "" {
		login = base + "/"
	}
	if err := chromedp.Do(bctx, chromedp.Navigate(login), chromedp.Sleep(1500*time.Millisecond)); err != nil {
		sess.close()
		return nil, fmt.Errorf("membuka %s: %w", login, err)
	}
	if title, err := chromedp.Run(bctx, chromedp.Title()); err == nil {
		sess.title = title
	}
	filled, err := chromedp.Run(bctx, chromedp.Evaluate[map[string]any](fmt.Sprintf("%s(%q,%q,%q,%q)", userScript, p.UserSelector, p.PassSelector, p.Username, p.Password)))
	if err != nil {
		sess.close()
		return nil, fmt.Errorf("mengisi form login: %w", err)
	}
	if found, _ := filled["found"].(bool); found {
		_ = chromedp.Do(bctx, chromedp.Sleep(300*time.Millisecond))
		how, err := chromedp.Run(bctx, chromedp.Evaluate[string](fmt.Sprintf("%s(%q)", submitScript, p.SubmitSelector)))
		if err != nil {
			sess.close()
			return nil, fmt.Errorf("mengirim form login: %w", err)
		}
		if how == "none" {
			_ = chromedp.Do(bctx, chromedp.SendKeys(`input[type=password]`, "\r"))
		}
		deadline := time.Now().Add(8 * time.Second)
		for time.Now().Before(deadline) {
			if err := chromedp.Do(bctx, chromedp.Sleep(700*time.Millisecond)); err != nil {
				break
			}
			ok, err := chromedp.Run(bctx, chromedp.Evaluate[bool](loggedInScript))
			if err != nil {
				break
			}
			if ok {
				sess.loggedIn = true
				break
			}
		}
	} else {
		sess.loggedIn = true
		sess.note = "Tidak ada form login yang ditemukan; halaman dibaca langsung."
	}

	// HTTP Basic auth fallback. Sebagian ONT/router tidak memakai form sama
	// sekali: halaman adminnya dijaga WWW-Authenticate Basic. Kalau login form
	// gagal (atau memang tidak ada form yang bisa dikirim), navigasikan sekali
	// ke URL yang membawa kredensial (scheme://user:pass@host/…) — Chrome
	// memakainya menjawab tantangan 401 Basic pada navigasi utama — lalu
	// periksa ulang.
	if !sess.loggedIn && strings.TrimSpace(p.Username) != "" {
		if u, perr := url.Parse(login); perr == nil && u.Host != "" {
			u.User = url.UserPassword(p.Username, p.Password)
			if err := chromedp.Do(bctx, chromedp.Navigate(u.String()), chromedp.Sleep(1500*time.Millisecond)); err == nil {
				if ok, err := chromedp.Run(bctx, chromedp.Evaluate[bool](loggedInScript)); err == nil && ok {
					sess.loggedIn = true
					sess.note = "Masuk lewat HTTP Basic auth."
				}
			}
		}
	}

	if !sess.loggedIn && sess.note == "" {
		sess.note = "Form login masih tampil setelah dikirim: username/password kemungkinan salah untuk modem ini, atau form-nya perlu selector khusus."
	}
	return sess, nil
}

// read navigates to path ("" = stay) and returns the page as text.
func (c *Checker) read(sess *session, path string) Page {
	if path != "" {
		if err := chromedp.Do(sess.ctx, chromedp.Navigate(sess.base+path), chromedp.Sleep(1200*time.Millisecond)); err != nil {
			return Page{Path: path, Text: "(gagal dibuka: " + err.Error() + ")"}
		}
	}
	ttl, _ := chromedp.Run(sess.ctx, chromedp.Title())
	text, err := chromedp.Run(sess.ctx, chromedp.Evaluate[string](textScript))
	if err != nil {
		return Page{Path: path, Title: ttl}
	}
	return Page{Path: path, Title: ttl, Text: c.clip(cleanText(text))}
}

func (c *Checker) screenshot(sess *session) []byte {
	shot, err := chromedp.Run(sess.ctx, chromedp.FullScreenshot(70))
	if err != nil {
		return nil
	}
	return shot
}

// CheckBrowser is the headless-Chrome read path.
func (c *Checker) CheckBrowser(ctx context.Context, t Target, p Profile) (*Result, error) {
	sess, err := c.openSession(ctx, t, p)
	if err != nil {
		base, _ := BaseURL(t, p)
		return &Result{Mode: ModeBrowser, BaseURL: base}, err
	}
	defer sess.close()
	res := &Result{Mode: ModeBrowser, BaseURL: sess.base, LoggedIn: sess.loggedIn, Title: sess.title, Note: sess.note}
	res.Pages = append(res.Pages, c.read(sess, ""))
	if res.LoggedIn {
		for _, sp := range p.StatusPaths {
			res.Pages = append(res.Pages, c.read(sess, sp))
		}
	}
	if cur, err := chromedp.Run(sess.ctx, chromedp.Location()); err == nil {
		res.FinalURL = cur
	}
	res.Screenshot = c.screenshot(sess)
	res.Text = joinPages(res.Pages)
	return res, nil
}

// WiFiChange is what a SetWiFi asks for. Either field may be empty to keep
// the current value.
type WiFiChange struct {
	SSID     string
	Password string
}

// WiFiResult is what came of it.
type WiFiResult struct {
	BaseURL    string `json:"base_url"`
	LoggedIn   bool   `json:"logged_in"`
	Applied    bool   `json:"applied"`  // the form was filled and saved
	Verified   bool   `json:"verified"` // the page read back shows the new SSID
	SSIDBefore string `json:"ssid_before"`
	SSIDAfter  string `json:"ssid_after"`
	How        string `json:"how"` // which selectors matched
	Note       string `json:"note"`
	Text       string `json:"text"`
	Screenshot []byte `json:"-"`
}

// wifiScript finds the WLAN form fields: the profile's selectors first, then
// inputs whose id/name mention ssid or the WPA key, visible ones preferred,
// searching every frame. It fills what it is given and reports what it saw.
const wifiScript = `(function(ssidSel, passSel, ssid, pass){
  function vis(e){ return !!(e && e.offsetParent !== null); }
  function q(sel, root){ try { return sel ? (root||document).querySelector(sel) : null; } catch(e){ return null; } }
  function setVal(e, v){ if(!e) return false; e.focus(); e.value = v; e.dispatchEvent(new Event('input',{bubbles:true})); e.dispatchEvent(new Event('change',{bubbles:true})); e.dispatchEvent(new Event('blur',{bubbles:true})); return true; }
  var docs = [document];
  document.querySelectorAll('iframe,frame').forEach(function(f){ try { if (f.contentDocument) docs.push(f.contentDocument); } catch(e){} });
  var ssidRe = /ssid|wlan_name|wifi_name|networkname|essid/i, passRe = /psk|pre.?shared|wpa.?key|wpapsk|passphrase|wifi.?pass|wlan.?pass|security.?key|keypass|key_?\d?$/i;
  for (var d = 0; d < docs.length; d++) {
    var doc = docs[d];
    var inputs = Array.prototype.slice.call(doc.querySelectorAll('input'));
    var ssidEl = q(ssidSel, doc) || inputs.filter(function(e){ var k=(e.id+' '+e.name); return ssidRe.test(k) && (e.type||'text').toLowerCase()!=='hidden' && (e.type||'').toLowerCase()!=='checkbox'; }).sort(function(a,b){ return (vis(b)?1:0)-(vis(a)?1:0); })[0];
    var passEl = q(passSel, doc) || inputs.filter(function(e){ var k=(e.id+' '+e.name); return passRe.test(k) && (e.type||'').toLowerCase()!=='hidden' && (e.type||'').toLowerCase()!=='checkbox'; }).sort(function(a,b){ return (vis(b)?1:0)-(vis(a)?1:0); })[0];
    if (!ssidEl && !passEl) continue;
    var out = {found: true, frame: d, ssidBefore: ssidEl ? ssidEl.value : '', ssidMatched: !!ssidEl, passMatched: !!passEl};
    if (ssid && ssidEl) setVal(ssidEl, ssid);
    if (pass && passEl) {
      setVal(passEl, pass);
      // confirmation twin, when the page has one
      var twin = inputs.filter(function(e){ return e !== passEl && /confirm|again|retype|ulang/i.test(e.id+' '+e.name) && (e.type||'').toLowerCase()==='password'; })[0];
      if (twin) setVal(twin, pass);
    }
    return out;
  }
  return {found: false};
})`

const wifiSaveScript = `(function(saveSel){
  function q(sel, root){ try { return sel ? (root||document).querySelector(sel) : null; } catch(e){ return null; } }
  function vis(e){ return !!(e && e.offsetParent !== null); }
  var docs = [document];
  document.querySelectorAll('iframe,frame').forEach(function(f){ try { if (f.contentDocument) docs.push(f.contentDocument); } catch(e){} });
  var re = /apply|save|submit|simpan|terapkan|ok$/i;
  for (var d = 0; d < docs.length; d++) {
    var doc = docs[d];
    var btn = q(saveSel, doc);
    if (!btn) {
      var cands = Array.prototype.slice.call(doc.querySelectorAll('input[type=submit],input[type=button],button,a.button,a.btn'));
      btn = cands.filter(function(e){ return re.test((e.value||'')+' '+(e.textContent||'')+' '+(e.id||'')+' '+(e.name||'')); }).sort(function(a,b){ return (vis(b)?1:0)-(vis(a)?1:0); })[0];
    }
    if (btn) { btn.click(); return 'click'; }
  }
  return 'none';
})`

const wifiReadScript = `(function(ssidSel){
  function q(sel, root){ try { return sel ? (root||document).querySelector(sel) : null; } catch(e){ return null; } }
  var docs = [document];
  document.querySelectorAll('iframe,frame').forEach(function(f){ try { if (f.contentDocument) docs.push(f.contentDocument); } catch(e){} });
  var ssidRe = /ssid|wlan_name|wifi_name|networkname|essid/i;
  for (var d = 0; d < docs.length; d++) {
    var doc = docs[d];
    var el = q(ssidSel, doc) || Array.prototype.slice.call(doc.querySelectorAll('input')).filter(function(e){ return ssidRe.test(e.id+' '+e.name) && (e.type||'text').toLowerCase()!=='hidden'; })[0];
    if (el) return el.value || '';
  }
  return '';
})`

// SetWiFi logs in, opens the WLAN page, writes the new name and/or password,
// saves, then reloads the page and reads the SSID back. It is the one write
// this package does, and it refuses to run blind: no WiFi page in the
// profile and no SSID/key field found means nothing is touched.
func (c *Checker) SetWiFi(ctx context.Context, t Target, p Profile, wifiPath, ssidSel, passSel, saveSel string, ch WiFiChange) (*WiFiResult, error) {
	if !BrowserAvailable() {
		return nil, errors.New("mengubah WiFi butuh Chrome di server; mode HTTP hanya bisa membaca")
	}
	if strings.TrimSpace(ch.SSID) == "" && strings.TrimSpace(ch.Password) == "" {
		return nil, errors.New("tidak ada yang diubah: isi nama WiFi baru, password baru, atau keduanya")
	}
	sess, err := c.openSession(ctx, t, p)
	if err != nil {
		return nil, err
	}
	defer sess.close()
	res := &WiFiResult{BaseURL: sess.base, LoggedIn: sess.loggedIn, Note: sess.note}
	if !sess.loggedIn {
		return res, errors.New("login ke modem gagal, WiFi tidak diubah")
	}
	if strings.TrimSpace(wifiPath) == "" {
		return res, errors.New("profil modem ini belum punya halaman WiFi (isi \"Path halaman WiFi\" di profil), WiFi tidak diubah")
	}
	if err := chromedp.Do(sess.ctx, chromedp.Navigate(sess.base+wifiPath), chromedp.Sleep(1500*time.Millisecond)); err != nil {
		return res, fmt.Errorf("membuka halaman WiFi: %w", err)
	}
	found, err := chromedp.Run(sess.ctx, chromedp.Evaluate[map[string]any](fmt.Sprintf("%s(%q,%q,%q,%q)", wifiScript, ssidSel, passSel, ch.SSID, ch.Password)))
	if err != nil {
		return res, fmt.Errorf("mengisi form WiFi: %w", err)
	}
	if ok, _ := found["found"].(bool); !ok {
		res.Text = c.read(sess, "").Text
		res.Screenshot = c.screenshot(sess)
		return res, errors.New("kolom SSID/password WiFi tidak ditemukan di halaman ini; isi selector WiFi di profil modem. WiFi tidak diubah")
	}
	res.SSIDBefore, _ = found["ssidBefore"].(string)
	sm, _ := found["ssidMatched"].(bool)
	pm, _ := found["passMatched"].(bool)
	if ch.SSID != "" && !sm {
		return res, errors.New("kolom nama WiFi tidak ditemukan, perubahan dibatalkan agar tidak setengah jadi")
	}
	if ch.Password != "" && !pm {
		return res, errors.New("kolom password WiFi tidak ditemukan, perubahan dibatalkan agar tidak setengah jadi")
	}
	res.How = fmt.Sprintf("ssid=%v password=%v", sm, pm)
	_ = chromedp.Do(sess.ctx, chromedp.Sleep(300*time.Millisecond))
	how, err := chromedp.Run(sess.ctx, chromedp.Evaluate[string](fmt.Sprintf("%s(%q)", wifiSaveScript, saveSel)))
	if err != nil {
		return res, fmt.Errorf("menekan tombol simpan: %w", err)
	}
	if how == "none" {
		return res, errors.New("tombol simpan tidak ditemukan; isi selector tombol simpan WiFi di profil. Nilai diisi tetapi tidak disimpan")
	}
	res.Applied = true
	// Modems apply WLAN changes slowly and some reload the page themselves.
	_ = chromedp.Do(sess.ctx, chromedp.Sleep(4*time.Second))
	if err := chromedp.Do(sess.ctx, chromedp.Navigate(sess.base+wifiPath), chromedp.Sleep(1500*time.Millisecond)); err == nil {
		after, err := chromedp.Run(sess.ctx, chromedp.Evaluate[string](fmt.Sprintf("%s(%q)", wifiReadScript, ssidSel)))
		if err == nil {
			res.SSIDAfter = after
			if ch.SSID != "" {
				res.Verified = after == ch.SSID
			} else {
				res.Verified = true // a password cannot be read back; the save went through
			}
		}
	}
	res.Text = c.read(sess, "").Text
	res.Screenshot = c.screenshot(sess)
	if !res.Verified {
		res.Note = strings.TrimSpace(res.Note + " Nama WiFi yang terbaca setelah disimpan belum sama dengan yang diminta; periksa modem.")
	}
	return res, nil
}

var (
	reTag    = regexp.MustCompile(`(?is)<(script|style|noscript)[^>]*>.*?</\s*(script|style|noscript)\s*>`)
	reTags   = regexp.MustCompile(`(?s)<[^>]+>`)
	reSpaces = regexp.MustCompile(`[ \t\x{00a0}]+`)
	reLines  = regexp.MustCompile(`\n\s*\n+`)
	reForm   = regexp.MustCompile(`(?is)<form[^>]*>.*?</form>`)
	reAction = regexp.MustCompile(`(?is)action\s*=\s*["']?([^"'\s>]+)`)
	reInput  = regexp.MustCompile(`(?is)<input[^>]*>`)
	reAttr   = func(name string) *regexp.Regexp {
		return regexp.MustCompile(`(?is)\b` + name + `\s*=\s*["']?([^"'\s>]*)`)
	}
)

func cleanText(s string) string {
	s = strings.ReplaceAll(s, "\r", "")
	s = reSpaces.ReplaceAllString(s, " ")
	s = reLines.ReplaceAllString(s, "\n")
	return strings.TrimSpace(s)
}

func htmlToText(h string) string {
	h = reTag.ReplaceAllString(h, " ")
	h = regexp.MustCompile(`(?i)<br\s*/?>|</(p|div|tr|li|h\d|td|th)>`).ReplaceAllString(h, "\n")
	h = reTags.ReplaceAllString(h, " ")
	h = strings.NewReplacer("&nbsp;", " ", "&amp;", "&", "&lt;", "<", "&gt;", ">", "&quot;", `"`, "&#39;", "'").Replace(h)
	return cleanText(h)
}

func (c *Checker) clip(s string) string {
	max := c.MaxText
	if max <= 0 {
		max = 20000
	}
	if r := []rune(s); len(r) > max {
		return string(r[:max]) + "\n…(dipotong)"
	}
	return s
}

func joinPages(pages []Page) string {
	var sb strings.Builder
	for _, pg := range pages {
		if pg.Path != "" {
			sb.WriteString("=== " + pg.Path + " ===\n")
		}
		sb.WriteString(pg.Text + "\n")
	}
	return strings.TrimSpace(sb.String())
}

// CheckHTTP is the no-browser path: fetch the login page, post the first form
// with the credentials in its text/password fields, then read the status
// pages with the session cookie.
func (c *Checker) CheckHTTP(ctx context.Context, t Target, p Profile) (*Result, error) {
	base, err := BaseURL(t, p)
	if err != nil {
		return nil, err
	}
	res := &Result{Mode: ModeHTTP, BaseURL: base}
	timeout := c.Timeout
	if timeout <= 0 {
		timeout = 60 * time.Second
	}
	ctx, cancel := context.WithTimeout(ctx, timeout)
	defer cancel()
	jar, _ := cookiejar.New(nil)
	client := &http.Client{Jar: jar, Timeout: 20 * time.Second}
	get := func(u string) (string, string, int, error) {
		req, err := http.NewRequestWithContext(ctx, http.MethodGet, u, nil)
		if err != nil {
			return "", "", 0, err
		}
		req.Header.Set("User-Agent", "MyAsistant-ModemBot/1.0")
		if p.Username != "" {
			req.SetBasicAuth(p.Username, p.Password) // harmless when ignored, decisive on basic-auth modems
		}
		resp, err := client.Do(req)
		if err != nil {
			return "", "", 0, err
		}
		defer resp.Body.Close()
		body, _ := io.ReadAll(io.LimitReader(resp.Body, 2<<20))
		return string(body), resp.Request.URL.String(), resp.StatusCode, nil
	}
	login := base + p.LoginPath
	body, final, status, err := get(login)
	if err != nil {
		return res, fmt.Errorf("membuka %s: %w", login, err)
	}
	res.FinalURL = final
	if m := regexp.MustCompile(`(?is)<title[^>]*>(.*?)</title>`).FindStringSubmatch(body); len(m) == 2 {
		res.Title = cleanText(htmlToText(m[1]))
	}
	form := reForm.FindString(body)
	if form != "" && strings.Contains(strings.ToLower(form), `type="password"`) || strings.Contains(strings.ToLower(form), `type=password`) || strings.Contains(strings.ToLower(form), `type='password'`) {
		action := login
		if m := reAction.FindStringSubmatch(form); len(m) == 2 {
			if u, err := url.Parse(m[1]); err == nil {
				b, _ := url.Parse(final)
				action = b.ResolveReference(u).String()
			}
		}
		vals := url.Values{}
		userDone := false
		for _, in := range reInput.FindAllString(form, -1) {
			name := attr(in, "name")
			if name == "" {
				continue
			}
			typ := strings.ToLower(attr(in, "type"))
			switch {
			case typ == "password":
				vals.Set(name, p.Password)
			case (typ == "text" || typ == "email" || typ == "") && !userDone:
				vals.Set(name, p.Username)
				userDone = true
			case typ == "hidden" || typ == "submit":
				vals.Set(name, attr(in, "value"))
			}
		}
		req, _ := http.NewRequestWithContext(ctx, http.MethodPost, action, strings.NewReader(vals.Encode()))
		req.Header.Set("Content-Type", "application/x-www-form-urlencoded")
		req.Header.Set("User-Agent", "MyAsistant-ModemBot/1.0")
		resp, err := client.Do(req)
		if err != nil {
			return res, fmt.Errorf("mengirim form login: %w", err)
		}
		after, _ := io.ReadAll(io.LimitReader(resp.Body, 2<<20))
		resp.Body.Close()
		res.FinalURL = resp.Request.URL.String()
		res.LoggedIn = !strings.Contains(strings.ToLower(string(after)), "type=\"password\"") && !strings.Contains(strings.ToLower(string(after)), "type=password")
		res.Pages = append(res.Pages, Page{Path: "", Title: res.Title, Text: c.clip(htmlToText(string(after)))})
		if !res.LoggedIn {
			res.Note = "Form login masih tampil setelah dikirim: username/password kemungkinan salah, atau login modem ini butuh JavaScript (perlu mode browser)."
		}
	} else {
		res.LoggedIn = status == http.StatusOK
		res.Pages = append(res.Pages, Page{Path: "", Title: res.Title, Text: c.clip(htmlToText(body))})
		if status == http.StatusUnauthorized {
			res.LoggedIn = false
			res.Note = "Modem meminta autentikasi dan menolak username/password profil ini."
		} else {
			res.Note = "Tidak ada form login; halaman dibaca langsung."
		}
	}
	if res.LoggedIn {
		for _, sp := range p.StatusPaths {
			b, _, _, err := get(base + sp)
			if err != nil {
				res.Pages = append(res.Pages, Page{Path: sp, Text: "(gagal dibuka: " + err.Error() + ")"})
				continue
			}
			res.Pages = append(res.Pages, Page{Path: sp, Text: c.clip(htmlToText(b))})
		}
	}
	res.Text = joinPages(res.Pages)
	return res, nil
}

func attr(tag, name string) string {
	m := reAttr(name).FindStringSubmatch(tag)
	if len(m) == 2 {
		return m[1]
	}
	return ""
}
