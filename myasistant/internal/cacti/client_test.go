package cacti

import (
	"context"
	"errors"
	"io"
	"log/slog"
	"net/http"
	"net/http/httptest"
	"strings"
	"sync/atomic"
	"testing"
	"time"
)

// loginPage is what Cacti really answers when the session is gone: HTTP 200,
// Content-Type text/html, a form. Nothing about it says "unauthorized".
const loginPage = `<!DOCTYPE html><html><head><title>Login to Cacti</title></head><body>
<form method="post" action="index.php"><input name="login_username"><input type="password" name="login_password">
</form></body></html>`

// csrfToken and csrfLoginPage mirror what Cacti 1.2 serves on its login page.
const csrfToken = "sid:abc123def456"

var csrfLoginPage = `<html><body><form method='post'>` +
	`<input type='hidden' name='__csrf_magic' value='` + csrfToken + `'>` +
	`<input name='login_username'><input name='login_password' type='password'></form></body></html>`

func fakePNG(size int) []byte {
	png := []byte{0x89, 'P', 'N', 'G', '\r', '\n', 0x1a, '\n'}
	if size <= len(png) {
		return png
	}
	return append(png, make([]byte, size-len(png))...)
}

func testClient(t *testing.T) *Client {
	t.Helper()
	return New(slog.New(slog.NewTextHandler(io.Discard, nil)))
}

func TestFetchPNG(t *testing.T) {
	want := fakePNG(2048)
	srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		w.Header().Set("Content-Type", "application/octet-stream") // header lies; bytes win
		_, _ = w.Write(want)
	}))
	defer srv.Close()

	data, mime, err := testClient(t).Fetch(context.Background(), srv.URL+"/graph_image.php?local_graph_id=12")
	if err != nil {
		t.Fatalf("fetch: %v", err)
	}
	if mime != "image/png" {
		t.Fatalf("mime = %q", mime)
	}
	if len(data) != len(want) {
		t.Fatalf("bytes = %d, mau %d", len(data), len(want))
	}
}

// TestFetchLoginPageIsAuthError is the reason this package exists: HTTP 200
// plus an HTML login page must never be stored as a graph.
func TestFetchLoginPageIsAuthError(t *testing.T) {
	srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		w.Header().Set("Content-Type", "text/html; charset=utf-8")
		w.WriteHeader(http.StatusOK) // Cacti's own behaviour, not a typo
		_, _ = io.WriteString(w, loginPage)
	}))
	defer srv.Close()

	data, mime, err := testClient(t).Fetch(context.Background(), srv.URL+"/graph_image.php?local_graph_id=12")
	if err == nil {
		t.Fatalf("halaman login diterima sebagai gambar: %d byte %q", len(data), mime)
	}
	if !errors.Is(err, ErrAuth) {
		t.Fatalf("mau ErrAuth, dapat %v", err)
	}
	if data != nil {
		t.Fatalf("tidak boleh mengembalikan byte apa pun, dapat %d", len(data))
	}
	for _, kata := range []string{"autentikasi", "login", "password"} {
		if !strings.Contains(strings.ToLower(err.Error()), kata) {
			t.Fatalf("pesan %q tidak menyebut %q", err, kata)
		}
	}
}

// TestFetchLoginPageWithoutDoctype covers a login page that starts with a PHP
// notice, so DetectContentType reports text/plain instead of text/html.
func TestFetchLoginPageWithoutDoctype(t *testing.T) {
	srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		_, _ = io.WriteString(w, "PHP Notice: session start\n<form><input name=\"login_password\"></form>")
	}))
	defer srv.Close()

	if _, _, err := testClient(t).Fetch(context.Background(), srv.URL+"/graph_image.php"); !errors.Is(err, ErrAuth) {
		t.Fatalf("mau ErrAuth, dapat %v", err)
	}
}

func TestFetchSessionLoginThenRetryOnce(t *testing.T) {
	var logins, graphs int32
	srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		switch {
		case strings.HasSuffix(r.URL.Path, "/index.php"):
			// One login is now a GET for the csrf-magic token followed by the
			// POST that uses it, so only the POST counts as an attempt.
			if r.Method == http.MethodGet {
				w.Header().Set("Content-Type", "text/html")
				_, _ = io.WriteString(w, csrfLoginPage)
				return
			}
			atomic.AddInt32(&logins, 1)
			if err := r.ParseForm(); err != nil {
				t.Errorf("parse form: %v", err)
			}
			if r.Form.Get("action") != "login" || r.Form.Get("login_username") != "admin" || r.Form.Get("login_password") != "rahasia" {
				t.Errorf("form login salah: %v", r.Form)
			}
			if r.Form.Get("__csrf_magic") != csrfToken {
				t.Errorf("token csrf tidak ikut dikirim: %q", r.Form.Get("__csrf_magic"))
			}
			http.SetCookie(w, &http.Cookie{Name: "Cacti", Value: "sess-1", Path: "/"})
			w.WriteHeader(http.StatusOK)
		default:
			n := atomic.AddInt32(&graphs, 1)
			if n == 1 {
				// The cookie was accepted but Cacti had already expired it.
				_, _ = io.WriteString(w, loginPage)
				return
			}
			if c, err := r.Cookie("Cacti"); err != nil || c.Value != "sess-1" {
				t.Errorf("cookie tidak dikirim ulang: %v %v", c, err)
			}
			_, _ = w.Write(fakePNG(512))
		}
	}))
	defer srv.Close()

	c := testClient(t)
	c.Configure("session", "admin", "rahasia")
	data, mime, err := c.Fetch(context.Background(), srv.URL+"/cacti/graph_image.php?local_graph_id=3")
	if err != nil {
		t.Fatalf("fetch: %v", err)
	}
	if mime != "image/png" || len(data) != 512 {
		t.Fatalf("mime %q bytes %d", mime, len(data))
	}
	if logins != 2 || graphs != 2 {
		t.Fatalf("logins=%d graphs=%d, mau 2 dan 2", logins, graphs)
	}
}

func TestFetchSessionGivesUpAfterSecondLoginPage(t *testing.T) {
	var logins, graphs int32
	srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		if strings.HasSuffix(r.URL.Path, "/index.php") {
			// Only the POST is an attempt; the GET fetches the csrf token.
			if r.Method == http.MethodGet {
				w.Header().Set("Content-Type", "text/html")
				_, _ = io.WriteString(w, csrfLoginPage)
				return
			}
			atomic.AddInt32(&logins, 1)
			w.WriteHeader(http.StatusOK)
			return
		}
		atomic.AddInt32(&graphs, 1)
		_, _ = io.WriteString(w, loginPage) // wrong password: always the login page
	}))
	defer srv.Close()

	c := testClient(t)
	c.Configure("session", "admin", "salah")
	_, _, err := c.Fetch(context.Background(), srv.URL+"/cacti/graph_image.php")
	if !errors.Is(err, ErrAuth) {
		t.Fatalf("mau ErrAuth, dapat %v", err)
	}
	if logins != 2 || graphs != 2 {
		t.Fatalf("logins=%d graphs=%d, mau berhenti setelah satu kali coba ulang", logins, graphs)
	}
}

func TestFetchBasicAuthHeader(t *testing.T) {
	srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		u, p, ok := r.BasicAuth()
		if !ok || u != "ops" || p != "rahasia" {
			w.WriteHeader(http.StatusUnauthorized)
			return
		}
		_, _ = w.Write(fakePNG(300))
	}))
	defer srv.Close()

	c := testClient(t)
	c.Configure("basic", "ops", "rahasia")
	if _, _, err := c.Fetch(context.Background(), srv.URL+"/graph_image.php"); err != nil {
		t.Fatalf("fetch: %v", err)
	}

	// Wrong password: the 401 is an authentication problem too.
	c.Configure("basic", "ops", "salah")
	if _, _, err := c.Fetch(context.Background(), srv.URL+"/graph_image.php"); !errors.Is(err, ErrAuth) {
		t.Fatalf("mau ErrAuth, dapat %v", err)
	}
}

func TestFetchRejectsNonImage(t *testing.T) {
	srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		w.Header().Set("Content-Type", "image/png") // claims PNG, is not
		_, _ = w.Write([]byte("%PDF-1.7\n%bukan grafik"))
	}))
	defer srv.Close()

	_, _, err := testClient(t).Fetch(context.Background(), srv.URL+"/graph_image.php")
	if err == nil {
		t.Fatal("mau error")
	}
	if errors.Is(err, ErrAuth) {
		t.Fatalf("PDF bukan masalah autentikasi: %v", err)
	}
	if !strings.Contains(err.Error(), "bukan gambar") {
		t.Fatalf("pesan tidak jelas: %v", err)
	}
}

// A logged-in session still gets a short text error when the graph id is gone
// or the account may not view it. That is not an auth failure — the session
// worked for every other graph — and the operator must see Cacti's own words
// and the offending id, not a bare "text/plain, 19 byte".
func TestFetchGraphRejectionShowsCactiMessage(t *testing.T) {
	const msg = "FATAL: You are not allowed to view this graph."
	srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		_, _ = w.Write([]byte(msg))
	}))
	defer srv.Close()

	_, _, err := testClient(t).Fetch(context.Background(), srv.URL+"/graph_image.php?local_graph_id=2613")
	if err == nil {
		t.Fatal("mau error")
	}
	if errors.Is(err, ErrAuth) {
		t.Fatalf("penolakan per-grafik bukan masalah autentikasi: %v", err)
	}
	if !strings.Contains(err.Error(), msg) {
		t.Fatalf("pesan harus memuat balasan asli Cacti: %v", err)
	}
	if !strings.Contains(err.Error(), "2613") {
		t.Fatalf("pesan harus menyebut ID grafik: %v", err)
	}
}

func TestFetchRejectsOversized(t *testing.T) {
	srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		_, _ = w.Write(fakePNG(MaxImageBytes + 1024))
	}))
	defer srv.Close()

	_, _, err := testClient(t).Fetch(context.Background(), srv.URL+"/graph_image.php")
	if err == nil || !strings.Contains(err.Error(), "melebihi batas") {
		t.Fatalf("mau error ukuran, dapat %v", err)
	}
}

func TestFetchRejectsEmptyBody(t *testing.T) {
	srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {}))
	defer srv.Close()

	if _, _, err := testClient(t).Fetch(context.Background(), srv.URL+"/graph_image.php"); err == nil ||
		!strings.Contains(err.Error(), "kosong") {
		t.Fatalf("mau error body kosong, dapat %v", err)
	}
}

func TestFetchRejectsNonHTTPScheme(t *testing.T) {
	for _, raw := range []string{"file:///etc/passwd", "ftp://host/graph.png", "/var/www/graph.png", "", "   "} {
		_, _, err := testClient(t).Fetch(context.Background(), raw)
		if err == nil {
			t.Fatalf("%q diterima", raw)
		}
		if raw != "" && strings.TrimSpace(raw) != "" && !strings.Contains(err.Error(), "URL grafik") {
			t.Fatalf("%q: pesan %v", raw, err)
		}
	}
}

func TestFetchTimeout(t *testing.T) {
	release := make(chan struct{})
	srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		<-release
		_, _ = w.Write(fakePNG(100))
	}))
	defer func() { close(release); srv.Close() }()

	c := testClient(t)
	c.timeout = 50 * time.Millisecond
	start := time.Now()
	_, _, err := c.Fetch(context.Background(), srv.URL+"/graph_image.php")
	if err == nil || !strings.Contains(err.Error(), "Waktu tunggu habis") && !strings.Contains(err.Error(), "waktu tunggu habis") {
		t.Fatalf("mau error timeout, dapat %v", err)
	}
	if took := time.Since(start); took > 5*time.Second {
		t.Fatalf("terlalu lama menunggu: %v", took)
	}
}

func TestFetchHTTPErrorStatus(t *testing.T) {
	srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		http.Error(w, "boom", http.StatusInternalServerError)
	}))
	defer srv.Close()

	_, _, err := testClient(t).Fetch(context.Background(), srv.URL+"/graph_image.php")
	if err == nil || !strings.Contains(err.Error(), "HTTP 500") {
		t.Fatalf("mau error status, dapat %v", err)
	}
}

// TestErrorsNeverLeakCredentials checks the two ways a secret could escape:
// the configured password, and a token sitting in the URL itself.
func TestErrorsNeverLeakCredentials(t *testing.T) {
	const secret = "sup3r-rahasia"
	srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		if strings.HasSuffix(r.URL.Path, "/index.php") {
			w.WriteHeader(http.StatusOK)
			return
		}
		_, _ = io.WriteString(w, loginPage)
	}))
	defer srv.Close()

	c := testClient(t)
	c.Configure("session", "admin", secret)
	withUser := strings.Replace(srv.URL, "http://", "http://admin:"+secret+"@", 1)
	_, _, err := c.Fetch(context.Background(), withUser+"/cacti/graph_image.php?local_graph_id=9&auth_token=abcd1234")
	if err == nil {
		t.Fatal("mau error")
	}
	msg := err.Error()
	for _, leak := range []string{secret, "abcd1234", "admin:"} {
		if strings.Contains(msg, leak) {
			t.Fatalf("pesan membocorkan %q: %s", leak, msg)
		}
	}
	if !strings.Contains(msg, "local_graph_id=9") {
		t.Fatalf("URL seharusnya tetap bisa dikenali operator: %s", msg)
	}
}

func TestSafeURLRedaction(t *testing.T) {
	u, err := parseGraphURL("https://user:pw@cacti.example.net/cacti/graph_image.php?local_graph_id=4&token=zzz&rra_id=1")
	if err != nil {
		t.Fatal(err)
	}
	got := safeURL(u)
	for _, leak := range []string{"pw", "zzz"} {
		if strings.Contains(got, leak) {
			t.Fatalf("%s masih mengandung %q", got, leak)
		}
	}
	if !strings.Contains(got, "local_graph_id=4") || !strings.Contains(got, "rra_id=1") {
		t.Fatalf("parameter wajar ikut terhapus: %s", got)
	}
}

func TestLoginURLFor(t *testing.T) {
	cases := map[string]string{
		"https://host/cacti/graph_image.php?x=1": "https://host/cacti/index.php",
		"http://host/graph_image.php":            "http://host/index.php",
		"http://host:8080/a/b/graph_image.php":   "http://host:8080/a/b/index.php",
	}
	for in, want := range cases {
		u, err := parseGraphURL(in)
		if err != nil {
			t.Fatalf("%s: %v", in, err)
		}
		if got := loginURLFor(u).String(); got != want {
			t.Fatalf("%s -> %s, mau %s", in, got, want)
		}
	}
}

// Both failures arrive as HTML with status 200, and telling an operator to
// check a password that was never wrong wastes their afternoon. The address
// pasted here is the real one from the field: the Cacti page for *editing* a
// graph, copied out of the browser.
func TestFetchWebInterfacePageBlamesTheURLNotTheCredentials(t *testing.T) {
	const editPage = `<!DOCTYPE html><html><head><title>Cacti</title></head>
<body><div id="navigation">Graph Management</div><form id="graph_edit">
<input name="title_format" value="Traffic - eth0"></form></body></html>`

	srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		w.Header().Set("Content-Type", "text/html")
		_, _ = io.WriteString(w, editPage)
	}))
	defer srv.Close()

	c := New(nil)
	_, _, err := c.Fetch(context.Background(), srv.URL+"/cacti/graphs.php?action=graph_edit&id=2570")
	if err == nil {
		t.Fatal("an HTML page was accepted as a graph")
	}
	if errors.Is(err, ErrAuth) {
		t.Errorf("a wrong URL was reported as an authentication failure: %v", err)
	}
	if !errors.Is(err, ErrNotGraphURL) {
		t.Fatalf("err = %v, want the URL to be blamed", err)
	}
	// The corrected address is worth more than a description of it.
	msg := err.Error()
	for _, want := range []string{"graph_image.php", "local_graph_id=2570", "graph_start=-86400"} {
		if !strings.Contains(msg, want) {
			t.Errorf("the suggestion is missing %q: %s", want, msg)
		}
	}
}

// The login page must still be read as a credentials problem, including when
// it is served from a page URL rather than from graph_image.php.
func TestFetchLoginPageStillBlamesCredentials(t *testing.T) {
	srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		w.Header().Set("Content-Type", "text/html")
		_, _ = io.WriteString(w, `<!DOCTYPE html><html><body><form method="post">
<input name="login_username"><input name="login_password" type="password"></form></body></html>`)
	}))
	defer srv.Close()

	c := New(nil)
	_, _, err := c.Fetch(context.Background(), srv.URL+"/cacti/graphs.php?action=graph_edit&id=2570")
	if !errors.Is(err, ErrAuth) {
		t.Fatalf("err = %v, want an authentication failure", err)
	}
	if errors.Is(err, ErrNotGraphURL) {
		t.Errorf("a login page was blamed on the URL: %v", err)
	}
}

// Cacti 1.2 guards its login form with csrf-magic. A POST without the token is
// discarded *quietly* — the login answers 200, no session is created, and the
// only symptom is that every later fetch says the caller is not logged in.
// Found against a real 1.2.27 server, where login had silently never worked.
func TestSessionLoginSendsTheCSRFToken(t *testing.T) {
	const token = "sid:abc123def456"
	var gotToken, gotUser string
	var authed bool

	srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		switch {
		case r.URL.Path == "/cacti/index.php" && r.Method == http.MethodGet:
			w.Header().Set("Content-Type", "text/html")
			_, _ = io.WriteString(w, `<html><body><form method='post'>`+
				`<input type='hidden' name='__csrf_magic' value='`+token+`'>`+
				`<input name='login_username'><input name='login_password'></form></body></html>`)
		case r.URL.Path == "/cacti/index.php" && r.Method == http.MethodPost:
			_ = r.ParseForm()
			gotToken, gotUser = r.PostFormValue("__csrf_magic"), r.PostFormValue("login_username")
			if gotToken != token {
				// What the real server does: accept the request, create nothing.
				w.WriteHeader(http.StatusOK)
				_, _ = io.WriteString(w, "<html>login page again</html>")
				return
			}
			authed = true
			http.SetCookie(w, &http.Cookie{Name: "Cacti", Value: "ok", Path: "/"})
			_, _ = io.WriteString(w, "<html>ok</html>")
		default:
			if !authed {
				// graph_image.php does not serve the login form: it answers
				// this one line of plain text.
				_, _ = io.WriteString(w, "FATAL: You must be logged in to access this area of Cacti.")
				return
			}
			w.Header().Set("Content-Type", "image/png")
			_, _ = w.Write(fakePNG(64))
		}
	}))
	defer srv.Close()

	c := New(nil)
	c.Configure(AuthSession, "admin", "rahasia")
	data, mime, err := c.Fetch(context.Background(), srv.URL+"/cacti/graph_image.php?local_graph_id=2570")
	if err != nil {
		t.Fatalf("login with a csrf token still failed: %v", err)
	}
	if gotToken != token || gotUser != "admin" {
		t.Errorf("login posted token=%q user=%q", gotToken, gotUser)
	}
	if mime != "image/png" || len(data) == 0 {
		t.Errorf("fetched %q, %d bytes", mime, len(data))
	}
}

// "FATAL: You must be logged in" is 58 bytes of plain text, not HTML, so it
// sniffs as text/plain and used to be reported as "not an image" — sending the
// operator to fix a URL that was already correct.
func TestFatalNotLoggedInIsAnAuthFailure(t *testing.T) {
	srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		_, _ = io.WriteString(w, "FATAL: You must be logged in to access this area of Cacti.")
	}))
	defer srv.Close()

	c := New(nil)
	_, _, err := c.Fetch(context.Background(), srv.URL+"/cacti/graph_image.php?local_graph_id=1")
	if !errors.Is(err, ErrAuth) {
		t.Fatalf("err = %v, want an authentication failure", err)
	}
}

// Many Cacti installations render SVG by default; WhatsApp cannot show it.
// The request asks for PNG unless the operator chose a format themselves.
func TestFetchAsksForPNGAndNamesSVGWhenItArrives(t *testing.T) {
	var gotFormat string
	srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		gotFormat = r.URL.Query().Get("image_format")
		if gotFormat == "png" {
			w.Header().Set("Content-Type", "image/png")
			_, _ = w.Write(fakePNG(64))
			return
		}
		w.Header().Set("Content-Type", "image/svg+xml")
		_, _ = io.WriteString(w, `<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg"><rect/></svg>`)
	}))
	defer srv.Close()

	c := New(nil)
	if _, mime, err := c.Fetch(context.Background(), srv.URL+"/cacti/graph_image.php?local_graph_id=1"); err != nil || mime != "image/png" {
		t.Fatalf("png was not requested: mime=%q err=%v (image_format=%q)", mime, err, gotFormat)
	}

	// A server that ignores the parameter still gets a message naming the fix.
	_, _, err := c.Fetch(context.Background(), srv.URL+"/cacti/graph_image.php?local_graph_id=1&image_format=svg")
	if err == nil || !strings.Contains(err.Error(), "image_format=png") {
		t.Fatalf("an SVG answer did not name the fix: %v", err)
	}
}
