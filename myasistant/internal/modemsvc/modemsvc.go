// Package modemsvc is the one way into a customer's modem: pick the profile
// that fits, log in, read the configuration, and record what happened.
//
// It exists because two callers that must not import each other need exactly
// the same work. The dashboard's "Cek konfigurasi" button is one; the other is
// a technician on WhatsApp asking the bot to remote into a modem whose IP the
// RADIUS session just reported. httpapi already imports bot, so a copy left in
// httpapi could never be reached from there — and two copies of "log in, read,
// store" would drift apart on the first bug fix.
package modemsvc

import (
	"context"
	"encoding/json"
	"errors"
	"fmt"
	"log/slog"
	"os"
	"path/filepath"
	"strings"
	"time"

	"github.com/ragil/myasistant/internal/ai"
	"github.com/ragil/myasistant/internal/modem"
	"github.com/ragil/myasistant/internal/store"
)

const (
	// maxCandidates bounds how many profiles are tried before giving up.
	//
	// Every failed attempt is a real login attempt against somebody's modem
	// and costs a browser session, so this is a budget, not a limit on how
	// many profiles an installation may have. The ordering below is what
	// makes a small number enough: the serial prefix usually names the brand
	// on the first try.
	maxCandidates = 4

	// probeBudget bounds one login probe. A modem that has not answered by
	// then is either unreachable or not the brand we are guessing.
	probeBudget = 45 * time.Second

	// inspectBudget bounds the crawl once a profile is known to work.
	inspectBudget = 3 * time.Minute

	// aiBudget bounds the model call that fills what the forms did not show.
	aiBudget = 60 * time.Second

	maxPageText = 80000
	maxAIText   = 40000
)

// Service holds what the work needs. Every field is optional except DB:
// without AI the configuration still comes back from the form values, and
// without a media directory the screenshots are simply not kept.
type Service struct {
	DB       *store.DB
	AI       *ai.Client
	MediaDir string // where screenshots go; "" keeps none
	DataDir  string // Chrome's profile lives in <DataDir>/chrome
	Log      *slog.Logger
	// Mode forces the login probe's transport: "" picks the browser when one
	// is installed, "http" or "browser" pin it. The crawl always needs the
	// browser, so this only changes detection — which is useful on a server
	// without Chrome, where detection still answers "which profile fits".
	Mode string
}

func (s *Service) log() *slog.Logger {
	if s.Log != nil {
		return s.Log
	}
	return slog.Default()
}

func (s *Service) checker() *modem.Checker {
	dir := ""
	if s.DataDir != "" {
		dir = filepath.Join(s.DataDir, "chrome")
	}
	return modem.New(dir)
}

// Attempt is one profile that was tried, and what came of it.
type Attempt struct {
	ProfileID   int64  `json:"profile_id"`
	ProfileName string `json:"profile_name"`
	// Reason says why this profile was tried in this position, so a
	// technician reading the answer can tell a lucky guess from a known
	// match.
	Reason string `json:"reason"`
	// Tried separates "this profile failed" from "detection stopped before
	// reaching it". Without the distinction an untried candidate reads as a
	// failure, and a technician would be told the bot tried a brand it never
	// touched.
	Tried    bool   `json:"tried"`
	LoggedIn bool   `json:"logged_in"`
	Error    string `json:"error,omitempty"`
	MS       int64  `json:"ms"`
}

// Request is one remote read.
type Request struct {
	// Host is the modem's address: an IP or name, optionally with :port.
	Host string
	// Serial is the ONT serial number when billing knows it. Its first four
	// characters name the vendor (ZTEG, HWTC, FHTT, ALCL…), which is what
	// puts the right profile first.
	Serial string
	// ProfileID forces one profile and skips detection.
	ProfileID int64
	// CustomerRef is whatever identifies the customer in the history list.
	CustomerRef string
	// Actor is who asked, for the audit trail.
	Actor string
}

// Result is what came back.
type Result struct {
	Check    *store.ModemCheck   `json:"check"`
	Config   modem.Config        `json:"config"`
	Profile  *store.ModemProfile `json:"-"`
	Attempts []Attempt           `json:"attempts"`
	Pages    []map[string]any    `json:"pages"`
	Shots    []string            `json:"shots"`
	Note     string              `json:"note"`
}

// Candidates orders the profiles worth trying for this modem.
//
// The order is the whole trick, because each wrong guess costs a login
// attempt: the vendor named by the ONT serial first, then whatever worked on
// this address last time, then the operator's default, then the rest.
func (s *Service) Candidates(ctx context.Context, host, serial string, forceID int64) ([]Attempt, []*store.ModemProfile, error) {
	all, err := s.DB.ListModemProfiles(ctx)
	if err != nil {
		return nil, nil, err
	}
	if len(all) == 0 {
		return nil, nil, errors.New("belum ada profil modem; tambahkan contoh modem beserta username dan password-nya dulu")
	}
	if forceID > 0 {
		for _, p := range all {
			if p.ID == forceID {
				return []Attempt{{ProfileID: p.ID, ProfileName: p.Name, Reason: "dipilih operator"}}, []*store.ModemProfile{p}, nil
			}
		}
		return nil, nil, errors.New("profil modem tidak ditemukan")
	}

	seen := map[int64]bool{}
	var order []*store.ModemProfile
	var plan []Attempt
	add := func(p *store.ModemProfile, reason string) {
		if p == nil || seen[p.ID] || len(order) >= maxCandidates {
			return
		}
		seen[p.ID] = true
		order = append(order, p)
		plan = append(plan, Attempt{ProfileID: p.ID, ProfileName: p.Name, Reason: reason})
	}

	if strings.TrimSpace(serial) != "" {
		if p, why, err := s.DB.ModemProfileForSerial(ctx, serial); err == nil && p != nil &&
			strings.HasPrefix(why, "nomor seri") {
			// Only the serial match is taken from here: that helper falls back
			// to the default and the first profile on its own, and those two
			// belong further down this list with their own reasons.
			add(p, why)
		}
	}
	if p, err := s.DB.LastModemProfileFor(ctx, host); err == nil && p != nil {
		add(p, "berhasil dipakai di alamat ini sebelumnya")
	}
	for _, p := range all {
		if p.IsDefault {
			add(p, "profil default")
		}
	}
	for _, p := range all {
		add(p, "coba urut daftar")
	}
	return plan, order, nil
}

// Detect finds the profile that can actually log in.
//
// The probe is the cheapest thing that answers the question: log in and read
// the page it lands on, with no status pages and no crawl. Detection therefore
// costs one page per candidate instead of one whole inspection, which matters
// because the technician is waiting and the modem is on a home uplink.
func (s *Service) Detect(ctx context.Context, host string, plan []Attempt, profiles []*store.ModemProfile) (int, []Attempt, error) {
	chk := s.checker()
	out := append([]Attempt(nil), plan...)
	for i, p := range profiles {
		if err := ctx.Err(); err != nil {
			return -1, out, err
		}
		probe := toModemProfile(p)
		probe.StatusPaths = nil
		pctx, cancel := context.WithTimeout(ctx, probeBudget)
		out[i].Tried = true
		start := time.Now()
		var res *modem.Result
		var err error
		switch s.Mode {
		case modem.ModeHTTP:
			res, err = chk.CheckHTTP(pctx, modem.Target{Host: host}, probe)
		case modem.ModeBrowser:
			res, err = chk.CheckBrowser(pctx, modem.Target{Host: host}, probe)
		default:
			res, err = chk.Check(pctx, modem.Target{Host: host}, probe)
		}
		cancel()
		out[i].MS = time.Since(start).Milliseconds()
		switch {
		case err != nil:
			out[i].Error = clamp(err.Error(), 200)
		case res != nil && res.LoggedIn:
			out[i].LoggedIn = true
			return i, out, nil
		case res != nil:
			out[i].Error = clamp(res.Note, 200)
			if out[i].Error == "" {
				out[i].Error = "login tidak berhasil"
			}
		}
		s.log().Info("modemsvc: profil tidak cocok", "host", host, "profil", p.Name, "err", out[i].Error)
	}
	return -1, out, nil
}

// Inspect is the whole job: find the profile, read the configuration, store
// the result.
//
// A failure to log in is not an error here — it is a recorded outcome with the
// list of what was tried, which is exactly what a technician needs in order to
// say "this one is a Huawei, add a profile for it".
func (s *Service) Inspect(ctx context.Context, req Request) (*Result, error) {
	host := NormalizeHost(req.Host)
	if host == "" {
		return nil, errors.New("alamat modem kosong")
	}
	if !modem.BrowserAvailable() {
		return nil, errors.New("baca konfigurasi modem butuh Google Chrome di server")
	}
	plan, profiles, err := s.Candidates(ctx, host, req.Serial, req.ProfileID)
	if err != nil {
		return nil, err
	}

	start := time.Now()
	idx, attempts, err := s.Detect(ctx, host, plan, profiles)
	if err != nil {
		return nil, err
	}
	// When no stored profile logs in and the operator has switched it on, sweep
	// a short list of published factory defaults, reusing the best-matching
	// profile's page layout (selectors, scheme, port, path) and only varying the
	// credentials. This is capped and gated because it is still real login
	// traffic against somebody's modem; see settingTryDefaults / maxDefaultAttempts.
	usedDefault := false
	if idx < 0 && req.ProfileID == 0 && len(profiles) > 0 && s.tryDefaultLogins(ctx) {
		dplan, dprofiles := defaultCandidates(profiles[0], req.Serial, profiles)
		if len(dprofiles) > 0 {
			didx, dattempts, derr := s.Detect(ctx, host, dplan, dprofiles)
			if derr != nil {
				return nil, derr
			}
			attempts = append(attempts, dattempts...)
			if didx >= 0 {
				idx, profiles, usedDefault = didx, dprofiles, true
			}
		}
	}
	out := &Result{Attempts: attempts}
	rec := &store.ModemCheck{
		Kind: "config", Target: host, Mode: modem.ModeBrowser,
		CustomerRef: clamp(strings.TrimSpace(req.CustomerRef), 120),
		CreatedBy:   req.Actor,
	}
	if idx < 0 {
		// Nothing logged in. The row is still written: a technician looking at
		// the history must be able to see that the bot tried and which
		// profiles it tried, or they will try the same four by hand.
		rec.Error = clamp(describeAttempts(attempts), 500)
		rec.DurationMS = time.Since(start).Milliseconds()
		out.Note = rec.Error
		if err := s.DB.CreateModemCheck(ctx, rec); err != nil {
			s.log().Warn("modemsvc: gagal menyimpan hasil pengecekan", "err", err)
		}
		out.Check = rec
		return out, nil
	}

	prof := profiles[idx]
	out.Profile = prof
	if prof.ID > 0 {
		pid := prof.ID
		rec.ProfileID, rec.ProfileName = &pid, prof.Name
	} else {
		// A default-credential win has no stored profile row, so the check is
		// recorded with a null profile_id and the credential as its name.
		rec.ProfileName = prof.Name
	}

	pf := toModemProfile(prof)
	// The pages the operator named come first, before anything the crawl
	// discovers: the network menu in particular is often behind a vendor's
	// own JavaScript, and it is the one a technician needs when the
	// connection is dead rather than merely slow.
	extra := append([]string{}, prof.StatusPaths...)
	for _, p := range []string{prof.NetworkPath, prof.WiFiPath} {
		if strings.TrimSpace(p) != "" {
			extra = append(extra, p)
		}
	}
	ictx, cancel := context.WithTimeout(ctx, inspectBudget)
	defer cancel()
	in, ierr := s.checker().Inspect(ictx, modem.Target{Host: host}, pf, modem.InspectOptions{ExtraPaths: extra})
	if in != nil {
		rec.LoggedIn, rec.Title = in.LoggedIn, clamp(in.Title, 200)
		rec.PageText = clamp(in.Text(), maxPageText)
		out.Note = in.Note
	}
	switch {
	case ierr != nil:
		rec.Error = clamp(ierr.Error(), 500)
	case !in.LoggedIn:
		// Detection got in a moment ago, so this is the modem logging the
		// session out or a second login refusing: worth saying plainly rather
		// than reporting an empty configuration as success.
		rec.Error = clamp(firstNonEmpty(in.Note, "login berhasil saat deteksi tetapi gagal saat membaca konfigurasi"), 500)
	default:
		rec.OK = true
		cfg := modem.Extract(in)
		summary, aiCfg := s.configAI(ictx, prof, in)
		cfg = modem.Merge(cfg, aiCfg)
		out.Config = cfg
		rec.Summary = summary
		if rec.Summary == "" {
			rec.Summary = DescribeConfig(cfg, len(in.Pages))
		}
		for i := range in.Pages {
			p := &in.Pages[i]
			entry := map[string]any{"url": p.URL, "title": p.Title, "score": p.Score, "inputs": len(p.Inputs)}
			if len(p.Shot) > 0 {
				if rel, werr := s.SaveShot(p.Shot); werr == nil {
					out.Shots = append(out.Shots, rel)
					entry["shot"] = len(out.Shots) - 1
				}
			}
			out.Pages = append(out.Pages, entry)
		}
		if len(out.Shots) > 0 {
			rec.Screenshot = out.Shots[0]
		}
		metrics := map[string]any{"config": cfg, "pages": out.Pages, "shots": out.Shots,
			"attempts": attempts, "skipped": in.Skipped, "elapsed_ms": in.Elapsed.Milliseconds()}
		if b, merr := json.Marshal(metrics); merr == nil {
			rec.Metrics = b
		}
		// Best-effort: remember HOW this brand of modem was logged into so the
		// pattern is reusable and shows up in the knowledge graph. It records
		// only non-secret operational know-how (brand, profile/default
		// credential, page layout, selectors) and NEVER any customer data (no
		// SSID, WiFi password, modem IP, or customer reference). A write failure
		// must not fail the modem read.
		s.saveLoginKnowledge(ctx, prof, req.Serial, usedDefault)
	}
	rec.DurationMS = time.Since(start).Milliseconds()
	if err := s.DB.CreateModemCheck(ctx, rec); err != nil {
		s.log().Warn("modemsvc: gagal menyimpan hasil pengecekan", "err", err)
	}
	out.Check = rec
	return out, nil
}

// configPrompt is the model's half of the read: the fields no form carried.
const configPrompt = `Kamu teknisi NOC yang membaca hasil scraping SEMUA halaman web sebuah modem/ONT pelanggan ISP (teks halaman dan isian form). Susun konfigurasi modem itu sebagai JSON dengan kunci PERSIS berikut (string kosong bila tidak terlihat; jangan mengarang):
{"model":"","firmware":"","serial":"","uptime":"","lan_ip":"","gateway":"","dns":"","dhcp_range":"awal – akhir","mtu":"","wan_mode":"PPPoE/IPoE/Bridge","wan_status":"connected/disconnected","wan_ip":"","pppoe_user":"","pppoe_pass":"","pon_status":"","onu_state":"working/LOS/dyingGasp/registered/...","rx_power":"-xx.x dBm","tx_power":"x.x dBm",
 "wifi":[{"band":"2.4 GHz|5 GHz","ssid":"","password":"","security":"","channel":"","enabled":"ya/tidak","hidden":"ya/tidak"}],
 "clients":[{"name":"","mac":"","ip":"","iface":"LAN1/LAN2/WiFi 2.4G/WiFi 5G"}],
 "ringkasan":"1-2 kalimat untuk teknisi: kondisi modem, hal yang perlu diperhatikan (redaman, WAN putus, WiFi terbuka, channel bentrok)"}
Aturan: nilai HANYA dari teks yang diberikan. Username admin web modem (mis. admin/user) BUKAN pppoe_user. Password form login web BUKAN pppoe_pass. Satu entri wifi per band/SSID. Jawab HANYA JSON.`

func (s *Service) configAI(ctx context.Context, prof *store.ModemProfile, in *modem.Inspection) (string, modem.Config) {
	if s.AI == nil || !s.AI.Ready() {
		return "", modem.Config{}
	}
	ctx, cancel := context.WithTimeout(ctx, aiBudget)
	defer cancel()
	user := "Profil modem: " + prof.Name
	if strings.TrimSpace(prof.Hint) != "" {
		user += "\nPetunjuk operator: " + prof.Hint
	}
	user += "\n\n" + clamp(in.Text(), maxAIText)
	raw, err := s.AI.Complete(ctx, configPrompt, user)
	if err != nil {
		s.log().Warn("modemsvc: ekstraksi konfigurasi modem gagal", "err", err)
		return "", modem.Config{}
	}
	txt := strings.TrimSpace(raw)
	if i := strings.IndexByte(txt, '{'); i >= 0 {
		if j := strings.LastIndexByte(txt, '}'); j > i {
			txt = txt[i : j+1]
		}
	}
	var got struct {
		modem.Config
		Ringkasan string `json:"ringkasan"`
	}
	if json.Unmarshal([]byte(txt), &got) != nil {
		return "", modem.Config{}
	}
	return clamp(got.Ringkasan, 600), got.Config
}

// DescribeConfig is the summary when no model is configured.
func DescribeConfig(c modem.Config, pages int) string {
	var bits []string
	if c.PPPoEUser != "" {
		bits = append(bits, "PPPoE "+c.PPPoEUser)
	}
	if c.RxPower != "" {
		bits = append(bits, "RX "+c.RxPower)
	}
	for _, w := range c.WiFi {
		if w.SSID != "" {
			bits = append(bits, "WiFi "+w.SSID)
		}
	}
	if n := len(c.Clients); n > 0 {
		bits = append(bits, fmt.Sprintf("%d perangkat terhubung", n))
	}
	if len(bits) == 0 {
		return fmt.Sprintf("%d halaman dibaca, tidak ada konfigurasi yang dikenali otomatis.", pages)
	}
	return fmt.Sprintf("%d halaman dibaca: %s.", pages, strings.Join(bits, ", "))
}

// SaveShot writes a screenshot under media/modem and returns its
// media-relative path. One copy, so the dashboard, the WiFi change and the
// remote read all file their pictures in the same place.
func (s *Service) SaveShot(data []byte) (string, error) {
	if s.MediaDir == "" {
		return "", errors.New("direktori media belum diatur")
	}
	dir := filepath.Join(s.MediaDir, "modem")
	if err := os.MkdirAll(dir, 0o750); err != nil {
		return "", err
	}
	name := time.Now().Format("20060102-150405.000000") + ".png"
	if err := os.WriteFile(filepath.Join(dir, name), data, 0o640); err != nil {
		return "", err
	}
	return filepath.Join("modem", name), nil
}

// NormalizeHost strips what an operator is likely to paste along with an
// address: a scheme, a trailing slash.
func NormalizeHost(raw string) string {
	h := strings.TrimSpace(raw)
	h = strings.TrimPrefix(strings.TrimPrefix(h, "http://"), "https://")
	return strings.TrimRight(h, "/")
}

// toModemProfile converts the stored profile into what the checker needs.
func toModemProfile(p *store.ModemProfile) modem.Profile {
	return modem.Profile{
		Name: p.Name, Username: p.Username, Password: p.Password, Scheme: p.Scheme, Port: p.Port,
		LoginPath: p.LoginPath, UserSelector: p.UserSelector, PassSelector: p.PassSelector,
		SubmitSelector: p.SubmitSelector, StatusPaths: p.StatusPaths,
	}
}

// describeAttempts turns the failed run into one sentence a technician can act
// on: which profiles were tried, and what each one said.
func describeAttempts(attempts []Attempt) string {
	if len(attempts) == 0 {
		return "tidak ada profil modem yang bisa dicoba"
	}
	parts := make([]string, 0, len(attempts))
	for _, a := range attempts {
		if !a.Tried {
			continue
		}
		why := a.Error
		if why == "" {
			why = "login tidak berhasil"
		}
		parts = append(parts, a.ProfileName+": "+why)
	}
	return "tidak ada profil yang bisa login — " + strings.Join(parts, "; ")
}

func firstNonEmpty(v ...string) string {
	for _, s := range v {
		if strings.TrimSpace(s) != "" {
			return s
		}
	}
	return ""
}

func clamp(s string, max int) string {
	r := []rune(s)
	if len(r) <= max {
		return s
	}
	return string(r[:max])
}

// tryDefaultLogins reports whether the operator switched on the factory-default
// credential sweep. Off by default: a run of wrong passwords can lock a modem.
func (s *Service) tryDefaultLogins(ctx context.Context) bool {
	if s.DB == nil {
		return false
	}
	return s.DB.GetSetting(ctx, settingTryDefaults, "false") == "true"
}

// saveLoginKnowledge files the reusable, NON-SECRET way this brand of modem was
// logged into as a knowledge-graph entry, deduped per brand so repeats bump an
// existing row instead of piling up.
//
// What it stores: the brand (from the ONT serial's vendor prefix only), the
// profile or published default credential that worked, the page layout
// (scheme/port/login path) and the form selectors. What it must NEVER store:
// the customer's SSID, WiFi password, the modem's IP/host, or any customer
// reference — none of those are even passed in, so they cannot leak. The modem
// IP appears only as the literal placeholder "<ip-modem>".
func (s *Service) saveLoginKnowledge(ctx context.Context, prof *store.ModemProfile, serial string, usedDefault bool) {
	if s.DB == nil || prof == nil {
		return
	}
	brand := brandFromSerial(serial)
	if brand == "" {
		brand = "umum"
	}
	title := "Login modem " + strings.ToUpper(brand)

	var b strings.Builder
	b.WriteString("Cara login web admin modem merek " + brand)
	if p := strings.ToUpper(strings.TrimSpace(serial)); len(p) >= 4 {
		b.WriteString(" (prefix seri " + p[:4] + ")")
	}
	b.WriteString(". ")

	scheme := strings.TrimSpace(prof.Scheme)
	if scheme == "" {
		scheme = "http"
	}
	b.WriteString("Buka " + scheme + "://<ip-modem>")
	if prof.Port > 0 {
		b.WriteString(fmt.Sprintf(":%d", prof.Port))
	}
	b.WriteString(strings.TrimSpace(prof.LoginPath) + ". ")

	if usedDefault {
		// A default win's credential is a published factory default, safe to keep.
		b.WriteString("Kredensial default yang berhasil: " + prof.Username + " / " + prof.Password + ". ")
	} else {
		// A stored profile may hold a non-default admin password, so only its
		// name and username are recorded, never its password.
		b.WriteString("Profil login yang cocok: " + prof.Name + " (user " + prof.Username + "). ")
	}

	var sels []string
	for _, s := range []struct{ label, val string }{
		{"user", prof.UserSelector}, {"pass", prof.PassSelector}, {"submit", prof.SubmitSelector},
		{"wifi_ssid", prof.WiFiSSIDSelector}, {"wifi_pass", prof.WiFiPassSelector},
	} {
		if strings.TrimSpace(s.val) != "" {
			sels = append(sels, s.label+"="+s.val)
		}
	}
	if len(sels) > 0 {
		b.WriteString("Selektor form: " + strings.Join(sels, ", ") + ". ")
	}
	if wp := strings.TrimSpace(prof.WiFiPath); wp != "" {
		b.WriteString("Halaman WiFi: " + wp + ". ")
	}
	b.WriteString("Catatan: know-how login internal, tanpa data pelanggan.")

	k := &store.Knowledge{
		Kind: store.KnowledgePattern, Title: title, Body: b.String(),
		Category: "modem", Status: store.KnowledgeDraft, Source: "ai",
	}
	same, err := s.DB.SimilarKnowledge(ctx, k.Kind, k.Title, k.Body)
	if err != nil {
		s.log().Warn("modemsvc: cek duplikat pengetahuan login gagal", "err", err)
	}
	if same != nil {
		if err := s.DB.BumpKnowledgeHits(ctx, same.ID, 1, nil); err != nil {
			s.log().Warn("modemsvc: perkuat pengetahuan login gagal", "id", same.ID, "err", err)
		}
		return
	}
	if err := s.DB.CreateKnowledge(ctx, k); err != nil {
		s.log().Warn("modemsvc: simpan pengetahuan login gagal", "err", err)
	}
}
