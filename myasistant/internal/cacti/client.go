// Package cacti fetches a single graph image from a Cacti server.
//
// The whole package exists because of one failure mode. Cacti's
// graph_image.php does not answer 401 when the session is missing or expired:
// it answers HTTP 200 with the HTML login page. A fetcher that trusts the
// status code — or the Content-Type header, which the login page serves as
// text/html but a misconfigured proxy may rewrite — stores that HTML and the
// WhatsApp group silently receives a broken image every single day until a
// human notices.
//
// So the bytes decide. Every response is sniffed with http.DetectContentType
// and only something that really is an image is handed back; HTML means
// "authentication failed", reported in Indonesian so the operator fixes the
// credentials instead of the URL.
//
// Nothing secret is ever logged: no password, no cookie, no image bytes. URLs
// are logged only after the query parameters that look like tokens, and any
// user:password embedded in the URL, have been redacted.
package cacti

import (
	"context"
	"errors"
	"fmt"
	"io"
	"log/slog"
	"net/http"
	"net/http/cookiejar"
	"net/url"
	"path"
	"regexp"
	"strings"
	"sync"
	"time"
)

// Auth modes accepted by Configure.
const (
	AuthNone    = "none"    // plain GET: guest account with graph rights, or exported static PNGs
	AuthBasic   = "basic"   // HTTP Basic, for a web server placed in front of Cacti
	AuthSession = "session" // POST the Cacti login form and keep the session cookie
)

const (
	// MaxImageBytes caps a graph response. A Cacti PNG is tens of kilobytes,
	// so 4 MiB is already absurdly generous, and it sits far below
	// wa.MaxMediaBytes (32 MiB) — anything bigger is a mistake or an attack,
	// not a graph, and must never reach the WhatsApp uploader.
	MaxImageBytes = 4 << 20

	// DefaultTimeout is the budget for one graph: login plus fetch. Cacti
	// renders the PNG on demand from RRD files, so a loaded poller can take a
	// few seconds; 20s covers that and still fails long before a scheduler
	// tick piles up.
	DefaultTimeout = 20 * time.Second
)

// ErrAuth marks every failure an operator fixes with credentials rather than
// with a URL. It is the error a login page returned as HTTP 200 produces, and
// the HTTP layer can test for it with errors.Is to colour its test button.
var ErrAuth = errors.New("autentikasi Cacti gagal: server membalas halaman login, bukan gambar. Periksa mode, username dan password Cacti di Pengaturan")

// ErrNotGraphURL marks the other way a Cacti server answers HTML: the URL
// points at a page of the web interface rather than at the image endpoint.
// `graphs.php`, `graph.php` and `graph_view.php` are pages a browser shows;
// only `graph_image.php` returns the picture itself. Copying the address out
// of the browser is the easiest mistake to make here, and it is a URL problem,
// not a credentials problem.
var ErrNotGraphURL = errors.New("URL ini mengembalikan halaman Cacti, bukan gambar grafik. Pakai alamat gambarnya (graph_image.php), bukan alamat yang terlihat di browser")

// Client fetches graph images from one Cacti server. The zero value is not
// usable; call New. A Client is safe for concurrent use.
type Client struct {
	log *slog.Logger

	mu       sync.Mutex // guards the configuration and the http client
	authMode string
	username string
	password string
	timeout  time.Duration
	hc       *http.Client

	// sessMu serialises login+fetch in session mode so two concurrent graphs
	// cannot log in twice over each other and invalidate one another's cookie.
	sessMu   sync.Mutex
	loggedIn bool
}

// New creates a Client in "none" mode with a cookie jar ready for session mode.
func New(log *slog.Logger) *Client {
	if log == nil {
		log = slog.Default()
	}
	c := &Client{log: log, authMode: AuthNone, timeout: DefaultTimeout}
	c.hc = newHTTPClient()
	return c
}

// newHTTPClient builds a client with its own cookie jar. Redirects are
// followed (Cacti bounces index.php -> graph_view.php after login) but capped
// by the stdlib default of 10.
func newHTTPClient() *http.Client {
	jar, err := cookiejar.New(nil)
	if err != nil {
		// cookiejar.New(nil) cannot fail today; without a jar session mode is
		// simply useless, so carry on rather than panic in a scheduler tick.
		jar = nil
	}
	return &http.Client{Jar: jar}
}

// Configure sets the auth mode and credentials. An unknown mode falls back to
// "none". Changing anything drops the current session: the old cookie belongs
// to the old credentials and reusing it would mask a wrong password.
func (c *Client) Configure(authMode, username, password string) {
	mode := strings.ToLower(strings.TrimSpace(authMode))
	switch mode {
	case AuthBasic, AuthSession:
	default:
		mode = AuthNone
	}
	c.mu.Lock()
	changed := mode != c.authMode || username != c.username || password != c.password
	c.authMode, c.username, c.password = mode, username, password
	if changed {
		c.hc = newHTTPClient()
	}
	c.mu.Unlock()
	if changed {
		c.sessMu.Lock()
		c.loggedIn = false
		c.sessMu.Unlock()
		c.log.Info("cacti auth configured", "mode", mode, "user_set", username != "", "password_set", password != "")
	}
}

// Fetch downloads one graph and returns its bytes and the sniffed MIME type.
// It returns an error — and never any bytes — unless what came back really is
// an image.
func (c *Client) Fetch(ctx context.Context, rawURL string) ([]byte, string, error) {
	u, err := parseGraphURL(rawURL)
	if err != nil {
		return nil, "", err
	}
	preferPNG(u)

	c.mu.Lock()
	mode, user, pass, hc, timeout := c.authMode, c.username, c.password, c.hc, c.timeout
	c.mu.Unlock()
	if timeout <= 0 {
		timeout = DefaultTimeout
	}

	ctx, cancel := context.WithTimeout(ctx, timeout)
	defer cancel()

	if mode == AuthSession {
		return c.fetchWithSession(ctx, hc, u, user, pass, timeout)
	}
	return c.get(ctx, hc, u, mode, user, pass, timeout)
}

// fetchWithSession logs in when needed, fetches, and on an HTML answer logs in
// once more and retries exactly once. Two HTML answers mean the credentials
// are wrong, not that the session expired, so it stops instead of looping.
func (c *Client) fetchWithSession(ctx context.Context, hc *http.Client, u *url.URL, user, pass string, timeout time.Duration) ([]byte, string, error) {
	c.sessMu.Lock()
	defer c.sessMu.Unlock()

	if !c.loggedIn {
		if err := c.login(ctx, hc, u, user, pass, timeout); err != nil {
			return nil, "", err
		}
	}
	data, mime, err := c.get(ctx, hc, u, AuthSession, user, pass, timeout)
	if err == nil || !errors.Is(err, ErrAuth) {
		return data, mime, err
	}

	// One retry: the usual cause is a session Cacti expired on its own clock.
	c.loggedIn = false
	c.log.Info("cacti session expired, logging in again", "url", safeURL(u))
	if lerr := c.login(ctx, hc, u, user, pass, timeout); lerr != nil {
		return nil, "", lerr
	}
	data, mime, err = c.get(ctx, hc, u, AuthSession, user, pass, timeout)
	if err != nil && errors.Is(err, ErrAuth) {
		c.loggedIn = false
		return nil, "", fmt.Errorf("%w (URL %s, sudah dicoba login ulang sekali)", ErrAuth, safeURL(u))
	}
	return data, mime, err
}

// login posts the Cacti login form and keeps whatever cookie comes back.
// Success is not asserted here: Cacti answers a wrong password with HTTP 200
// and the login page again, so only the graph fetch can tell the difference.
func (c *Client) login(ctx context.Context, hc *http.Client, graph *url.URL, user, pass string, timeout time.Duration) error {
	if strings.TrimSpace(user) == "" {
		return fmt.Errorf("%w: username Cacti belum diisi", ErrAuth)
	}
	loginURL := loginURLFor(graph)

	// Cacti 1.x guards its forms with csrf-magic: a POST without a valid
	// __csrf_magic token is discarded, and — this is the part that costs an
	// afternoon — it is discarded *quietly*. The login answers 200, the
	// session is never created, and the only symptom is that every later graph
	// fetch says "you must be logged in". So the token is read from the login
	// page first, on the same cookie jar.
	token, err := c.csrfToken(ctx, hc, loginURL, timeout)
	if err != nil {
		return err
	}
	form := url.Values{
		"action":         {"login"},
		"login_username": {user},
		"login_password": {pass},
	}
	if token != "" {
		form.Set("__csrf_magic", token)
	}
	req, err := http.NewRequestWithContext(ctx, http.MethodPost, loginURL.String(), strings.NewReader(form.Encode()))
	if err != nil {
		return fmt.Errorf("siapkan login Cacti ke %s: %w", safeURL(loginURL), err)
	}
	req.Header.Set("Referer", loginURL.String())
	req.Header.Set("Content-Type", "application/x-www-form-urlencoded")

	resp, err := hc.Do(req)
	if err != nil {
		return describeTransportErr(err, loginURL, timeout, "login ke Cacti")
	}
	defer resp.Body.Close()
	// Drain a bounded amount so the connection can be reused; the body itself
	// is of no interest and is never logged.
	_, _ = io.Copy(io.Discard, io.LimitReader(resp.Body, MaxImageBytes))

	if resp.StatusCode >= 400 {
		return fmt.Errorf("login ke Cacti di %s ditolak (HTTP %d)", safeURL(loginURL), resp.StatusCode)
	}
	c.loggedIn = true
	c.log.Debug("cacti login posted", "url", safeURL(loginURL), "status", resp.StatusCode)
	return nil
}

// get performs one GET and validates the answer by sniffing its bytes.
func (c *Client) get(ctx context.Context, hc *http.Client, u *url.URL, mode, user, pass string, timeout time.Duration) ([]byte, string, error) {
	req, err := http.NewRequestWithContext(ctx, http.MethodGet, u.String(), nil)
	if err != nil {
		return nil, "", fmt.Errorf("siapkan permintaan grafik ke %s: %w", safeURL(u), err)
	}
	if mode == AuthBasic {
		req.SetBasicAuth(user, pass)
	}

	resp, err := hc.Do(req)
	if err != nil {
		return nil, "", describeTransportErr(err, u, timeout, "ambil grafik")
	}
	defer resp.Body.Close()

	switch {
	case resp.StatusCode == http.StatusUnauthorized, resp.StatusCode == http.StatusForbidden:
		return nil, "", fmt.Errorf("%w (HTTP %d dari %s)", ErrAuth, resp.StatusCode, safeURL(u))
	case resp.StatusCode != http.StatusOK:
		return nil, "", fmt.Errorf("server Cacti membalas HTTP %d saat mengambil grafik dari %s", resp.StatusCode, safeURL(u))
	}

	// One byte over the ceiling is enough to know the body is too big; the
	// rest is never buffered.
	data, err := io.ReadAll(io.LimitReader(resp.Body, MaxImageBytes+1))
	if err != nil {
		return nil, "", describeTransportErr(err, u, timeout, "baca grafik")
	}
	if len(data) > MaxImageBytes {
		return nil, "", fmt.Errorf("ukuran grafik dari %s melebihi batas %d KB", safeURL(u), MaxImageBytes/1024)
	}
	if len(data) == 0 {
		return nil, "", fmt.Errorf("grafik dari %s kosong (0 byte)", safeURL(u))
	}

	// The bytes, not the header, decide. A proxy can relabel anything and
	// Cacti's login page is served as a perfectly valid text/html 200.
	sniffed := normalizeMIME(http.DetectContentType(data))
	switch {
	case strings.HasPrefix(sniffed, "image/"):
		c.log.Info("cacti graph fetched", "url", safeURL(u), "bytes", len(data), "mime", sniffed)
		return data, sniffed, nil
	case looksLikeSVG(sniffed, data):
		return nil, "", fmt.Errorf("Cacti mengirim grafik dalam bentuk SVG, yang tidak bisa ditampilkan WhatsApp. "+
			"Tambahkan image_format=png pada URL, atau ubah format keluaran grafik di Cacti (URL %s)", safeURL(u))
	case looksLikeHTML(sniffed, data) || looksLikeLogin(data):
		// Both failures arrive as HTML, and blaming the wrong one sends the
		// operator to fix a password that was never broken. Cacti's login form
		// is recognisable; any other Cacti page means the URL points at the
		// web interface instead of the image endpoint — which is what happens
		// when someone copies the address out of their browser.
		if !looksLikeLogin(data) {
			return nil, "", fmt.Errorf("%w (URL %s)%s", ErrNotGraphURL, safeURL(u), suggestGraphURL(u))
		}
		return nil, "", fmt.Errorf("%w (URL %s)", ErrAuth, safeURL(u))
	default:
		// The body is not an image, not SVG, and not a Cacti login page — so it
		// is Cacti refusing this particular graph: an id that no longer exists,
		// or one the login account may not view. Both come back as a short line
		// of text ("FATAL: ...", "You are not allowed...", "does not exist").
		// The old message hid that line and reported only "text/plain, 19 byte",
		// which reads as a mystery; the body of a Cacti error carries no secret
		// (cookies and credentials travel in headers), so showing it is what
		// finally tells the operator what to fix.
		snip := textSnippet(data)
		if snip == "" {
			return nil, "", fmt.Errorf("balasan dari %s bukan gambar (terdeteksi %s, %d byte)", safeURL(u), sniffed, len(data))
		}
		low := strings.ToLower(snip)
		if strings.HasPrefix(low, "fatal") || strings.Contains(low, "not allowed") ||
			strings.Contains(low, "permission") || strings.Contains(low, "does not exist") ||
			strings.Contains(low, "no such") || strings.Contains(low, "not found") {
			id := graphIDOf(u)
			where := "grafik ini"
			if id != "" {
				where = "grafik ID " + id
			}
			return nil, "", fmt.Errorf("Cacti menolak %s: %q. Pastikan ID grafiknya masih ada di Cacti "+
				"dan akun login Cacti punya izin melihatnya (URL %s)", where, snip, safeURL(u))
		}
		return nil, "", fmt.Errorf("balasan dari %s bukan gambar — Cacti menjawab: %q (terdeteksi %s, %d byte)",
			safeURL(u), snip, sniffed, len(data))
	}
}

// textSnippet renders a non-image response body as a short, single-line string
// for an error message, or "" when the body is binary rather than a readable
// message. Whitespace is collapsed so a multi-line page does not wrap the
// dashboard's one-line status cell, and the length is capped.
func textSnippet(data []byte) string {
	const maxRunes = 200
	s := strings.Join(strings.Fields(string(data)), " ")
	if s == "" {
		return ""
	}
	// A blob misidentified as "not an image" is better described by its size
	// than by mojibake, so anything with a replacement rune or a control
	// character is treated as not-text.
	for _, r := range s {
		if r == '�' || (r < 0x20 && r != '\t') {
			return ""
		}
	}
	if r := []rune(s); len(r) > maxRunes {
		s = string(r[:maxRunes]) + "…"
	}
	return s
}

// graphIDOf pulls the graph id out of a graph_image.php URL for an error
// message, accepting the three names Cacti has used for it.
func graphIDOf(u *url.URL) string {
	q := u.Query()
	return firstNonBlank(q.Get("local_graph_id"), q.Get("id"), q.Get("graph_id"))
}

// describeTransportErr turns a transport failure into something an operator
// can act on; a deadline is by far the most common and deserves its own words.
func describeTransportErr(err error, u *url.URL, timeout time.Duration, what string) error {
	if errors.Is(err, context.DeadlineExceeded) || isTimeout(err) {
		return fmt.Errorf("waktu tunggu habis (%s) saat %s dari %s", timeout, what, safeURL(u))
	}
	if errors.Is(err, context.Canceled) {
		return fmt.Errorf("dibatalkan saat %s dari %s", what, safeURL(u))
	}
	return fmt.Errorf("gagal %s dari %s: %w", what, safeURL(u), err)
}

func isTimeout(err error) bool {
	var t interface{ Timeout() bool }
	return errors.As(err, &t) && t.Timeout()
}

// parseGraphURL accepts only absolute http/https URLs. Anything else — file://,
// a bare path, a typo — is refused before a request is built.
func parseGraphURL(rawURL string) (*url.URL, error) {
	raw := strings.TrimSpace(rawURL)
	if raw == "" {
		return nil, errors.New("URL grafik Cacti masih kosong")
	}
	u, err := url.Parse(raw)
	if err != nil {
		return nil, fmt.Errorf("URL grafik tidak valid: %w", err)
	}
	scheme := strings.ToLower(u.Scheme)
	if scheme != "http" && scheme != "https" {
		return nil, fmt.Errorf("URL grafik harus memakai http atau https, bukan %q", u.Scheme)
	}
	if u.Host == "" {
		return nil, errors.New("URL grafik tidak punya host")
	}
	return u, nil
}

// loginURLFor points at index.php next to the graph script, which is where
// Cacti's login form posts.
func loginURLFor(graph *url.URL) *url.URL {
	u := *graph
	u.RawQuery = ""
	u.Fragment = ""
	dir := path.Dir(u.Path)
	if dir == "." || dir == "/" {
		u.Path = "/index.php"
	} else {
		u.Path = dir + "/index.php"
	}
	return &u
}

// secretParam matches query parameter names that may carry a credential.
// Cacti's own graph parameters (local_graph_id, rra_id, graph_start …) are
// harmless, but export links and reverse proxies like to append tokens.
func secretParam(name string) bool {
	n := strings.ToLower(name)
	for _, needle := range []string{"token", "key", "pass", "secret", "auth", "sess", "sid", "hash", "sig", "cred"} {
		if strings.Contains(n, needle) {
			return true
		}
	}
	return false
}

// safeURL renders a URL for a log line or an error message: no userinfo, no
// token-shaped query values. It is the only form of a URL this package prints.
func safeURL(u *url.URL) string {
	if u == nil {
		return ""
	}
	clean := *u
	clean.User = nil
	if q := clean.Query(); len(q) > 0 {
		for k, vs := range q {
			if !secretParam(k) {
				continue
			}
			for i := range vs {
				vs[i] = "***"
			}
			q[k] = vs
		}
		clean.RawQuery = q.Encode()
	}
	return clean.String()
}

func normalizeMIME(mimeType string) string {
	mimeType = strings.ToLower(strings.TrimSpace(mimeType))
	if i := strings.IndexByte(mimeType, ';'); i >= 0 {
		mimeType = strings.TrimSpace(mimeType[:i])
	}
	return mimeType
}

// looksLikeHTML recognises a login page. DetectContentType already answers
// text/html for a document starting with <html or <!DOCTYPE; the extra sniff
// catches a page that begins with a PHP notice or a stray newline and is
// therefore reported as plain text.
// reCSRF pulls the csrf-magic token out of the login page. Cacti writes it as
// a hidden input with single quotes; the double-quoted form is accepted too so
// a themed installation cannot break the login.
var reCSRF = regexp.MustCompile(`name=['"]__csrf_magic['"][^>]*value=['"]([^'"]*)['"]`)

// csrfToken fetches the login page and returns its csrf-magic token. A page
// without one is not an error: older installations and reverse proxies that
// strip the field still accept a plain POST, so the caller simply sends none.
func (c *Client) csrfToken(ctx context.Context, hc *http.Client, loginURL *url.URL, timeout time.Duration) (string, error) {
	req, err := http.NewRequestWithContext(ctx, http.MethodGet, loginURL.String(), nil)
	if err != nil {
		return "", fmt.Errorf("siapkan halaman login Cacti %s: %w", safeURL(loginURL), err)
	}
	resp, err := hc.Do(req)
	if err != nil {
		return "", describeTransportErr(err, loginURL, timeout, "membuka halaman login Cacti")
	}
	defer resp.Body.Close()
	body, err := io.ReadAll(io.LimitReader(resp.Body, 1<<20))
	if err != nil {
		return "", describeTransportErr(err, loginURL, timeout, "membaca halaman login Cacti")
	}
	if m := reCSRF.FindSubmatch(body); m != nil {
		return string(m[1]), nil
	}
	c.log.Debug("cacti login page carries no csrf token", "url", safeURL(loginURL))
	return "", nil
}

// preferPNG asks Cacti for a raster image.
//
// Cacti 1.2 can be configured to render graphs as SVG, and many installations
// are: the graph then comes back as 180 KB of XML. WhatsApp cannot display
// SVG at all, so for this feature PNG is the only useful answer. The parameter
// is added only when the caller did not choose a format themselves, and an
// installation that does not understand it simply ignores it — Cacti drops
// unknown query parameters.
func preferPNG(u *url.URL) {
	if !strings.EqualFold(path.Base(u.Path), "graph_image.php") {
		return
	}
	q := u.Query()
	if q.Get("image_format") != "" {
		return
	}
	q.Set("image_format", "png")
	u.RawQuery = q.Encode()
}

// looksLikeSVG reports whether the body is a vector graph. It sniffs as XML
// rather than as an image, so without naming it the operator is told only
// "not an image" for a response that is, in fact, their graph.
func looksLikeSVG(sniffed string, data []byte) bool {
	if !strings.Contains(sniffed, "xml") {
		return false
	}
	head := strings.ToLower(string(data[:min(len(data), 1024)]))
	return strings.Contains(head, "<svg")
}

// looksLikeLogin reports whether an HTML body is Cacti's login form. The field
// names are part of Cacti's own login POST, so they are a far better marker
// than the page title, which installations rebrand.
func looksLikeLogin(data []byte) bool {
	head := strings.ToLower(string(data[:min(len(data), 4096)]))
	return strings.Contains(head, "login_username") ||
		strings.Contains(head, "login_password") ||
		strings.Contains(head, "login to cacti") ||
		// graph_image.php does not serve the login form at all: it answers
		// "FATAL: You must be logged in to access this area of Cacti." as 58
		// bytes of plain text. Without this line that reads as "the URL is
		// wrong", sending the operator to fix an address that was correct.
		strings.Contains(head, "must be logged in")
}

// suggestGraphURL turns the page address an operator pasted into the image
// address they meant, when the graph id can be read out of it. Returning the
// corrected URL is worth more than describing it: "local_graph_id" and
// "rra_id" are not obvious, and the time window has to be relative or the
// graph freezes on one day forever.
func suggestGraphURL(u *url.URL) string {
	q := u.Query()
	id := firstNonBlank(q.Get("local_graph_id"), q.Get("id"), q.Get("graph_id"))
	if id == "" {
		return ""
	}
	fixed := *u
	fixed.Path = path.Join(path.Dir(u.Path), "graph_image.php")
	fixed.RawQuery = "local_graph_id=" + url.QueryEscape(id) +
		"&rra_id=0&graph_start=-86400&graph_end=0"
	fixed.User = nil
	return ". Coba: " + fixed.String()
}

func firstNonBlank(vals ...string) string {
	for _, v := range vals {
		if s := strings.TrimSpace(v); s != "" {
			return s
		}
	}
	return ""
}

func looksLikeHTML(sniffed string, data []byte) bool {
	if strings.HasPrefix(sniffed, "text/html") {
		return true
	}
	if !strings.HasPrefix(sniffed, "text/") {
		return false
	}
	head := strings.ToLower(string(data[:min(len(data), 1024)]))
	return strings.Contains(head, "<html") || strings.Contains(head, "<!doctype html") ||
		strings.Contains(head, "login_password") || strings.Contains(head, "<form")
}
