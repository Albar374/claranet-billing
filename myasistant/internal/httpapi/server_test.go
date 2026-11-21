package httpapi

import (
	"context"
	"encoding/json"
	"io"
	"log/slog"
	"net/http"
	"net/http/httptest"
	"net/url"
	"path/filepath"
	"strconv"
	"strings"
	"testing"
	"testing/fstest"
	"time"

	"github.com/ragil/myasistant/internal/config"
	"github.com/ragil/myasistant/internal/realtime"
	"github.com/ragil/myasistant/internal/scheduler"
	"github.com/ragil/myasistant/internal/store"
	"github.com/ragil/myasistant/internal/wa"
)

// testWeb builds the smallest template tree that satisfies the renderer.
func testWeb() fstest.MapFS {
	fsys := fstest.MapFS{
		"templates/layout.html": &fstest.MapFile{Data: []byte(
			`{{define "layout"}}<!doctype html><html><head><title>{{.Title}}</title></head>` +
				`<body data-page="{{.Page}}">{{template "nav" .}}{{template "content" .}}</body></html>{{end}}`)},
		"templates/partials/nav.html": &fstest.MapFile{Data: []byte(
			`{{define "nav"}}<nav>{{.Brand}} {{.Version}}</nav>{{end}}`)},
		"static/app.css": &fstest.MapFile{Data: []byte("body{}")},
	}
	for _, page := range pageNames {
		fsys["templates/pages/"+page+".html"] = &fstest.MapFile{Data: []byte(
			`{{define "content"}}<main>` + page + ` {{.Error}}</main>{{end}}`)}
	}
	return fsys
}

// newTestServer spins up a server backed by a throwaway SQLite database.
func newTestServer(t *testing.T) (*Server, *store.DB) {
	t.Helper()

	dsn := "file:" + filepath.Join(t.TempDir(), "test.db") + "?_pragma=busy_timeout(5000)&_pragma=foreign_keys(1)"
	db, err := store.Open(dsn, time.UTC)
	if err != nil {
		t.Fatalf("store.Open: %v", err)
	}
	t.Cleanup(func() { _ = db.Close() })

	user := &store.User{
		Username:    "admin",
		Email:       "admin@example.com",
		DisplayName: "Administrator",
		Role:        store.RoleAdmin,
		IsActive:    true,
	}
	if err := db.CreateUser(context.Background(), user, "rahasia12345"); err != nil {
		t.Fatalf("CreateUser: %v", err)
	}

	log := slog.New(slog.NewTextHandler(io.Discard, nil))
	srv, err := New(Deps{
		Cfg: &config.Config{
			AppName: "MyAsistant",
			Env:     "development",
			// Media lands under DataDir; a throwaway one keeps the attachment
			// tests from touching the repository.
			DataDir:  t.TempDir(),
			Timezone: "UTC",
		},
		DB:      db,
		Hub:     realtime.NewHub(log),
		Log:     log,
		Web:     testWeb(),
		Version: "test",
	})
	if err != nil {
		t.Fatalf("New: %v", err)
	}
	return srv, db
}

func TestLoginFlowSetsSessionCookie(t *testing.T) {
	srv, _ := newTestServer(t)
	ts := httptest.NewServer(srv.Handler())
	defer ts.Close()

	// The login page renders for anonymous visitors.
	res, err := http.Get(ts.URL + "/login")
	if err != nil {
		t.Fatalf("GET /login: %v", err)
	}
	body, _ := io.ReadAll(res.Body)
	_ = res.Body.Close()
	if res.StatusCode != http.StatusOK {
		t.Fatalf("GET /login status = %d, mau %d", res.StatusCode, http.StatusOK)
	}
	if !strings.Contains(string(body), "login") {
		t.Fatalf("halaman login tidak dirender: %q", string(body))
	}

	client := &http.Client{
		CheckRedirect: func(*http.Request, []*http.Request) error { return http.ErrUseLastResponse },
	}
	form := url.Values{"username": {"admin"}, "password": {"rahasia12345"}, "next": {"/inbox"}}
	res, err = client.PostForm(ts.URL+"/login", form)
	if err != nil {
		t.Fatalf("POST /login: %v", err)
	}
	defer res.Body.Close()

	if res.StatusCode != http.StatusSeeOther {
		t.Fatalf("POST /login status = %d, mau %d", res.StatusCode, http.StatusSeeOther)
	}
	if got := res.Header.Get("Location"); got != "/inbox" {
		t.Fatalf("redirect ke %q, mau %q", got, "/inbox")
	}

	var session *http.Cookie
	for _, c := range res.Cookies() {
		if c.Name == sessionCookie {
			session = c
		}
	}
	if session == nil {
		t.Fatalf("cookie %s tidak diset", sessionCookie)
	}
	if session.Value == "" {
		t.Fatal("cookie sesi kosong")
	}
	if !session.HttpOnly {
		t.Error("cookie sesi harus HttpOnly")
	}
	if session.SameSite != http.SameSiteLaxMode {
		t.Errorf("SameSite = %v, mau Lax", session.SameSite)
	}
	if session.Path != "/" {
		t.Errorf("Path = %q, mau \"/\"", session.Path)
	}

	// The cookie really authenticates an API call.
	req, _ := http.NewRequest(http.MethodGet, ts.URL+"/api/stats", nil)
	req.AddCookie(session)
	res2, err := client.Do(req)
	if err != nil {
		t.Fatalf("GET /api/stats: %v", err)
	}
	defer res2.Body.Close()
	if res2.StatusCode != http.StatusOK {
		b, _ := io.ReadAll(res2.Body)
		t.Fatalf("GET /api/stats dengan sesi = %d (%s), mau 200", res2.StatusCode, strings.TrimSpace(string(b)))
	}
}

func TestLoginWrongPassword(t *testing.T) {
	srv, _ := newTestServer(t)
	ts := httptest.NewServer(srv.Handler())
	defer ts.Close()

	client := &http.Client{
		CheckRedirect: func(*http.Request, []*http.Request) error { return http.ErrUseLastResponse },
	}
	res, err := client.PostForm(ts.URL+"/login", url.Values{
		"username": {"admin"},
		"password": {"salah-sekali"},
	})
	if err != nil {
		t.Fatalf("POST /login: %v", err)
	}
	defer res.Body.Close()
	if res.StatusCode != http.StatusUnauthorized {
		t.Fatalf("status = %d, mau %d", res.StatusCode, http.StatusUnauthorized)
	}
	for _, c := range res.Cookies() {
		if c.Name == sessionCookie && c.Value != "" {
			t.Fatal("cookie sesi tidak boleh diset saat gagal masuk")
		}
	}
}

func TestUnauthenticatedStatsIsUnauthorized(t *testing.T) {
	srv, _ := newTestServer(t)
	ts := httptest.NewServer(srv.Handler())
	defer ts.Close()

	res, err := http.Get(ts.URL + "/api/stats")
	if err != nil {
		t.Fatalf("GET /api/stats: %v", err)
	}
	defer res.Body.Close()
	if res.StatusCode != http.StatusUnauthorized {
		t.Fatalf("status = %d, mau %d", res.StatusCode, http.StatusUnauthorized)
	}
	if ct := res.Header.Get("Content-Type"); !strings.HasPrefix(ct, "application/json") {
		t.Fatalf("Content-Type = %q, mau JSON", ct)
	}
}

func TestUnauthenticatedPageRedirectsToLogin(t *testing.T) {
	srv, _ := newTestServer(t)
	ts := httptest.NewServer(srv.Handler())
	defer ts.Close()

	client := &http.Client{
		CheckRedirect: func(*http.Request, []*http.Request) error { return http.ErrUseLastResponse },
	}
	res, err := client.Get(ts.URL + "/inbox?chat=12")
	if err != nil {
		t.Fatalf("GET /inbox: %v", err)
	}
	defer res.Body.Close()
	if res.StatusCode != http.StatusSeeOther {
		t.Fatalf("status = %d, mau %d", res.StatusCode, http.StatusSeeOther)
	}
	loc := res.Header.Get("Location")
	if !strings.HasPrefix(loc, "/login?next=") {
		t.Fatalf("Location = %q, mau diawali /login?next=", loc)
	}
	if !strings.Contains(loc, url.QueryEscape("/inbox?chat=12")) {
		t.Fatalf("Location = %q tidak membawa tujuan asal", loc)
	}
}

func TestGatewayRejectsBadKey(t *testing.T) {
	srv, _ := newTestServer(t)
	ts := httptest.NewServer(srv.Handler())
	defer ts.Close()

	body := strings.NewReader(`{"to":"628123456789","message":"halo"}`)
	req, _ := http.NewRequest(http.MethodPost, ts.URL+"/api/v1/send", body)
	req.Header.Set("Content-Type", "application/json")
	req.Header.Set("X-API-Key", "kunci-palsu")

	res, err := http.DefaultClient.Do(req)
	if err != nil {
		t.Fatalf("POST /api/v1/send: %v", err)
	}
	defer res.Body.Close()
	if res.StatusCode != http.StatusUnauthorized {
		t.Fatalf("status = %d, mau %d", res.StatusCode, http.StatusUnauthorized)
	}

	// A missing key is rejected the same way.
	req2, _ := http.NewRequest(http.MethodGet, ts.URL+"/api/v1/status", nil)
	res2, err := http.DefaultClient.Do(req2)
	if err != nil {
		t.Fatalf("GET /api/v1/status: %v", err)
	}
	defer res2.Body.Close()
	if res2.StatusCode != http.StatusUnauthorized {
		t.Fatalf("status tanpa key = %d, mau %d", res2.StatusCode, http.StatusUnauthorized)
	}
}

func TestMutatingAPINeedsFetchHeader(t *testing.T) {
	srv, db := newTestServer(t)
	ts := httptest.NewServer(srv.Handler())
	defer ts.Close()

	sess, err := db.CreateSession(context.Background(), 1, time.Hour, "test", "127.0.0.1")
	if err != nil {
		t.Fatalf("CreateSession: %v", err)
	}
	cookie := &http.Cookie{Name: sessionCookie, Value: sess.ID}

	req, _ := http.NewRequest(http.MethodPost, ts.URL+"/api/devices", strings.NewReader(`{"name":"Sales"}`))
	req.Header.Set("Content-Type", "application/json")
	req.AddCookie(cookie)
	res, err := http.DefaultClient.Do(req)
	if err != nil {
		t.Fatalf("POST /api/devices: %v", err)
	}
	defer res.Body.Close()
	if res.StatusCode != http.StatusForbidden {
		t.Fatalf("status tanpa X-Requested-With = %d, mau %d", res.StatusCode, http.StatusForbidden)
	}
}

func TestReadOnlyRoutesAnswerWithSession(t *testing.T) {
	srv, db := newTestServer(t)
	ts := httptest.NewServer(srv.Handler())
	defer ts.Close()

	sess, err := db.CreateSession(context.Background(), 1, time.Hour, "test", "127.0.0.1")
	if err != nil {
		t.Fatalf("CreateSession: %v", err)
	}
	cookie := &http.Cookie{Name: sessionCookie, Value: sess.ID}

	// Both the collection path and its trailing-slash form must route.
	paths := []string{
		"/api/me", "/api/activity", "/api/stats",
		"/api/devices", "/api/devices/", "/api/chats", "/api/agents", "/api/rules",
		"/api/schedules", "/api/report-jobs", "/api/reports",
		"/api/settings", "/api/users", "/api/keys",
	}
	for _, p := range paths {
		req, _ := http.NewRequest(http.MethodGet, ts.URL+p, nil)
		req.AddCookie(cookie)
		res, err := http.DefaultClient.Do(req)
		if err != nil {
			t.Fatalf("GET %s: %v", p, err)
		}
		body, _ := io.ReadAll(res.Body)
		_ = res.Body.Close()
		if res.StatusCode != http.StatusOK {
			t.Errorf("GET %s = %d (%s), mau 200", p, res.StatusCode, strings.TrimSpace(string(body)))
		}
	}
}

func TestAuthenticatedPagesRender(t *testing.T) {
	srv, db := newTestServer(t)
	ts := httptest.NewServer(srv.Handler())
	defer ts.Close()

	sess, err := db.CreateSession(context.Background(), 1, time.Hour, "test", "127.0.0.1")
	if err != nil {
		t.Fatalf("CreateSession: %v", err)
	}
	cookie := &http.Cookie{Name: sessionCookie, Value: sess.ID}

	for _, p := range []string{"/", "/inbox", "/devices", "/schedules", "/reports", "/agents", "/rules", "/users", "/settings", "/profile"} {
		req, _ := http.NewRequest(http.MethodGet, ts.URL+p, nil)
		req.AddCookie(cookie)
		res, err := http.DefaultClient.Do(req)
		if err != nil {
			t.Fatalf("GET %s: %v", p, err)
		}
		_ = res.Body.Close()
		if res.StatusCode != http.StatusOK {
			t.Errorf("GET %s = %d, mau 200", p, res.StatusCode)
		}
	}

	// A missing report renders the error page rather than a blank 500.
	req, _ := http.NewRequest(http.MethodGet, ts.URL+"/reports/999", nil)
	req.AddCookie(cookie)
	res, err := http.DefaultClient.Do(req)
	if err != nil {
		t.Fatalf("GET /reports/999: %v", err)
	}
	defer res.Body.Close()
	if res.StatusCode != http.StatusNotFound {
		t.Errorf("GET /reports/999 = %d, mau 404", res.StatusCode)
	}
}

func TestViewerCannotMutate(t *testing.T) {
	srv, db := newTestServer(t)
	ts := httptest.NewServer(srv.Handler())
	defer ts.Close()

	ctx := context.Background()
	viewer := &store.User{Username: "pemantau", DisplayName: "Pemantau", Role: store.RoleViewer, IsActive: true}
	if err := db.CreateUser(ctx, viewer, "rahasia12345"); err != nil {
		t.Fatalf("CreateUser: %v", err)
	}
	sess, err := db.CreateSession(ctx, viewer.ID, time.Hour, "test", "127.0.0.1")
	if err != nil {
		t.Fatalf("CreateSession: %v", err)
	}

	req, _ := http.NewRequest(http.MethodPost, ts.URL+"/api/devices", strings.NewReader(`{"name":"Sales"}`))
	req.Header.Set("Content-Type", "application/json")
	req.Header.Set("X-Requested-With", "fetch")
	req.AddCookie(&http.Cookie{Name: sessionCookie, Value: sess.ID})
	res, err := http.DefaultClient.Do(req)
	if err != nil {
		t.Fatalf("POST /api/devices: %v", err)
	}
	defer res.Body.Close()
	if res.StatusCode != http.StatusForbidden {
		t.Fatalf("viewer POST = %d, mau 403", res.StatusCode)
	}

	// …and the admin-only pages stay closed for them.
	req2, _ := http.NewRequest(http.MethodGet, ts.URL+"/api/users", nil)
	req2.AddCookie(&http.Cookie{Name: sessionCookie, Value: sess.ID})
	res2, err := http.DefaultClient.Do(req2)
	if err != nil {
		t.Fatalf("GET /api/users: %v", err)
	}
	defer res2.Body.Close()
	if res2.StatusCode != http.StatusForbidden {
		t.Fatalf("viewer GET /api/users = %d, mau 403", res2.StatusCode)
	}
}

func TestLoginRateLimited(t *testing.T) {
	srv, _ := newTestServer(t)
	ts := httptest.NewServer(srv.Handler())
	defer ts.Close()

	client := &http.Client{
		CheckRedirect: func(*http.Request, []*http.Request) error { return http.ErrUseLastResponse },
	}
	form := url.Values{"username": {"admin"}, "password": {"salah"}}
	var last int
	for i := 0; i < 7; i++ {
		res, err := client.PostForm(ts.URL+"/login", form)
		if err != nil {
			t.Fatalf("POST /login: %v", err)
		}
		last = res.StatusCode
		_ = res.Body.Close()
	}
	if last != http.StatusTooManyRequests {
		t.Fatalf("status terakhir = %d, mau %d", last, http.StatusTooManyRequests)
	}
}

func TestMissingPageTemplateFailsNew(t *testing.T) {
	fsys := testWeb()
	delete(fsys, "templates/pages/settings.html")

	log := slog.New(slog.NewTextHandler(io.Discard, nil))
	dsn := "file:" + filepath.Join(t.TempDir(), "test.db") + "?_pragma=busy_timeout(5000)"
	db, err := store.Open(dsn, time.UTC)
	if err != nil {
		t.Fatalf("store.Open: %v", err)
	}
	defer db.Close()

	_, err = New(Deps{Cfg: &config.Config{AppName: "MyAsistant"}, DB: db, Log: log, Web: fsys})
	if err == nil {
		t.Fatal("New harus gagal ketika template halaman hilang")
	}
	if !strings.Contains(err.Error(), "settings") {
		t.Fatalf("pesan error tidak menyebut halaman yang hilang: %v", err)
	}
}

// apiCall sends one session-authenticated JSON request and returns the status
// and body.
func apiCall(t *testing.T, ts *httptest.Server, cookie *http.Cookie, method, path, body string) (int, string) {
	t.Helper()
	req, _ := http.NewRequest(method, ts.URL+path, strings.NewReader(body))
	req.Header.Set("Content-Type", "application/json")
	req.Header.Set("X-Requested-With", "fetch")
	req.AddCookie(cookie)
	res, err := http.DefaultClient.Do(req)
	if err != nil {
		t.Fatalf("%s %s: %v", method, path, err)
	}
	defer res.Body.Close()
	raw, _ := io.ReadAll(res.Body)
	return res.StatusCode, strings.TrimSpace(string(raw))
}

// seedChat creates a device and one chat for the validation tests.
func seedChat(t *testing.T, db *store.DB) *store.Chat {
	t.Helper()
	ctx := context.Background()
	dev := &store.Device{Name: "Uji", Status: store.DeviceConnected}
	if err := db.CreateDevice(ctx, dev); err != nil {
		t.Fatalf("CreateDevice: %v", err)
	}
	c, err := db.EnsureChat(ctx, dev.ID, "628111@s.whatsapp.net", "Budi", false)
	if err != nil {
		t.Fatalf("EnsureChat: %v", err)
	}
	return c
}

func TestEditMessageValidation(t *testing.T) {
	srv, db := newTestServer(t)
	ts := httptest.NewServer(srv.Handler())
	defer ts.Close()

	ctx := context.Background()
	c := seedChat(t, db)
	sess, err := db.CreateSession(ctx, 1, time.Hour, "test", "127.0.0.1")
	if err != nil {
		t.Fatalf("CreateSession: %v", err)
	}
	cookie := &http.Cookie{Name: sessionCookie, Value: sess.ID}

	save := func(waID string, fromMe bool, age time.Duration) *store.Message {
		m := &store.Message{
			DeviceID: c.DeviceID, ChatID: c.ID, ChatJID: c.JID, WAMessageID: waID,
			FromMe: fromMe, Body: "halo", Source: store.SourceManual,
			Timestamp: time.Now().Add(-age),
		}
		if err := db.SaveMessage(ctx, m); err != nil {
			t.Fatalf("SaveMessage: %v", err)
		}
		return m
	}
	incoming := save("IN1", false, time.Minute)
	old := save("OLD1", true, 16*time.Minute)

	// Both must be rejected by validation, before the (nil) WA manager is used.
	for name, m := range map[string]*store.Message{"bukan from_me": incoming, "lewat 15 menit": old} {
		code, body := apiCall(t, ts, cookie, http.MethodPatch, "/api/messages/"+strconv.FormatInt(m.ID, 10), `{"text":"baru"}`)
		if code != http.StatusBadRequest {
			t.Errorf("%s: status = %d (%s), mau 400", name, code, body)
		}
	}
}

func TestForwardTooManyTargets(t *testing.T) {
	srv, db := newTestServer(t)
	ts := httptest.NewServer(srv.Handler())
	defer ts.Close()

	c := seedChat(t, db)
	sess, err := db.CreateSession(context.Background(), 1, time.Hour, "test", "127.0.0.1")
	if err != nil {
		t.Fatalf("CreateSession: %v", err)
	}
	cookie := &http.Cookie{Name: sessionCookie, Value: sess.ID}

	ids := make([]string, 21)
	for i := range ids {
		ids[i] = strconv.Itoa(i + 1)
	}
	body := `{"message_id":1,"targets":[` + strings.Join(ids, ",") + `]}`
	code, resp := apiCall(t, ts, cookie, http.MethodPost, "/api/chats/"+strconv.FormatInt(c.ID, 10)+"/forward", body)
	if code != http.StatusBadRequest {
		t.Fatalf("status = %d (%s), mau 400", code, resp)
	}
}

func TestSendLocationRejectsBadLatitude(t *testing.T) {
	srv, db := newTestServer(t)
	ts := httptest.NewServer(srv.Handler())
	defer ts.Close()

	c := seedChat(t, db)
	sess, err := db.CreateSession(context.Background(), 1, time.Hour, "test", "127.0.0.1")
	if err != nil {
		t.Fatalf("CreateSession: %v", err)
	}
	cookie := &http.Cookie{Name: sessionCookie, Value: sess.ID}

	code, resp := apiCall(t, ts, cookie, http.MethodPost, "/api/chats/"+strconv.FormatInt(c.ID, 10)+"/location", `{"lat":120,"lon":106.8}`)
	if code != http.StatusBadRequest {
		t.Fatalf("status = %d (%s), mau 400", code, resp)
	}
}

func TestGatewayLocationNeedsKey(t *testing.T) {
	srv, _ := newTestServer(t)
	ts := httptest.NewServer(srv.Handler())
	defer ts.Close()

	req, _ := http.NewRequest(http.MethodPost, ts.URL+"/api/v1/send-location",
		strings.NewReader(`{"to":"628123456789","lat":-6.2,"lon":106.8}`))
	req.Header.Set("Content-Type", "application/json")
	res, err := http.DefaultClient.Do(req)
	if err != nil {
		t.Fatalf("POST /api/v1/send-location: %v", err)
	}
	defer res.Body.Close()
	if res.StatusCode != http.StatusUnauthorized {
		t.Fatalf("status = %d, mau %d", res.StatusCode, http.StatusUnauthorized)
	}
}

func TestBillingSettingsValidationAndMasking(t *testing.T) {
	srv, db := newTestServer(t)
	ts := httptest.NewServer(srv.Handler())
	defer ts.Close()

	sess, err := db.CreateSession(context.Background(), 1, time.Hour, "test", "127.0.0.1")
	if err != nil {
		t.Fatalf("CreateSession: %v", err)
	}
	cookie := &http.Cookie{Name: sessionCookie, Value: sess.ID}

	bad := map[string]string{
		"skema salah":       `{"billing.base_url":"ftp://billing.example.com"}`,
		"tanpa host":        `{"billing.base_url":"http://"}`,
		"timeout kecil":     `{"billing.timeout":"4"}`,
		"timeout besar":     `{"billing.timeout":"121"}`,
		"timeout bukan int": `{"billing.timeout":"7.5"}`,
		"enabled ngawur":    `{"billing.enabled":"ya"}`,
	}
	for name, body := range bad {
		if code, resp := apiCall(t, ts, cookie, http.MethodPut, "/api/settings", body); code != http.StatusBadRequest {
			t.Errorf("%s: status = %d (%s), mau 400", name, code, resp)
		}
	}

	ok := `{"billing.base_url":"https://billing.example.com","billing.service_key":"rahasia-billing","billing.enabled":"true","billing.timeout":"30"}`
	code, resp := apiCall(t, ts, cookie, http.MethodPut, "/api/settings", ok)
	if code != http.StatusOK {
		t.Fatalf("PUT settings = %d (%s), mau 200", code, resp)
	}
	if strings.Contains(resp, "rahasia-billing") {
		t.Fatalf("kunci layanan bocor di respons: %s", resp)
	}
	if !strings.Contains(resp, `"billing.service_key_set":true`) {
		t.Errorf("billing.service_key_set hilang: %s", resp)
	}

	// An empty key keeps the stored one.
	if code, resp = apiCall(t, ts, cookie, http.MethodPut, "/api/settings", `{"billing.service_key":""}`); code != http.StatusOK {
		t.Fatalf("PUT kunci kosong = %d (%s)", code, resp)
	}
	if v := db.GetSetting(context.Background(), "billing.service_key", ""); v != "rahasia-billing" {
		t.Errorf("kunci tersimpan berubah menjadi %q", v)
	}

	code, resp = apiCall(t, ts, cookie, http.MethodGet, "/api/settings", "")
	if code != http.StatusOK || strings.Contains(resp, "rahasia-billing") || !strings.Contains(resp, `"billing":{`) {
		t.Errorf("GET settings = %d (%s)", code, resp)
	}
}

func TestBillingTestWithoutClientIs503(t *testing.T) {
	srv, db := newTestServer(t)
	ts := httptest.NewServer(srv.Handler())
	defer ts.Close()

	sess, err := db.CreateSession(context.Background(), 1, time.Hour, "test", "127.0.0.1")
	if err != nil {
		t.Fatalf("CreateSession: %v", err)
	}
	cookie := &http.Cookie{Name: sessionCookie, Value: sess.ID}
	if code, resp := apiCall(t, ts, cookie, http.MethodPost, "/api/settings/billing-test", `{}`); code != http.StatusServiceUnavailable {
		t.Errorf("status = %d (%s), mau 503", code, resp)
	}
}

// TestSupervisorSettingsValidation covers the escalation settings. The number
// list is the dangerous one: a number stored in the shape an operator typed it
// rather than the shape WhatsApp dials fails without a single error anywhere.
func TestSupervisorSettingsValidation(t *testing.T) {
	srv, db := newTestServer(t)
	ts := httptest.NewServer(srv.Handler())
	defer ts.Close()

	sess, err := db.CreateSession(context.Background(), 1, time.Hour, "test", "127.0.0.1")
	if err != nil {
		t.Fatalf("CreateSession: %v", err)
	}
	cookie := &http.Cookie{Name: sessionCookie, Value: sess.ID}

	bad := map[string]string{
		"nomor berisi huruf":      `{"supervisor.numbers":"08123456789, halo"}`,
		"nomor terlalu pendek":    `{"supervisor.numbers":"1234"}`,
		"nomor grup":              `{"supervisor.numbers":"120363021234567890@g.us"}`,
		"jendela terlalu kecil":   `{"supervisor.window_minutes":"4"}`,
		"jendela terlalu besar":   `{"supervisor.window_minutes":"1441"}`,
		"jendela pecahan":         `{"supervisor.window_minutes":"7.5"}`,
		"batas nol":               `{"supervisor.max_per_hour":"0"}`,
		"batas terlalu besar":     `{"supervisor.max_per_hour":"201"}`,
		"switch ngawur":           `{"supervisor.enabled":"ya"}`,
		"izin ai ngawur":          `{"supervisor.allow_ai_request":"mungkin"}`,
		"aktif tanpa nomor":       `{"supervisor.enabled":"true","supervisor.numbers":""}`,
		"base url skema salah":    `{"app.base_url":"ftp://dash.example.com"}`,
		"base url tanpa host":     `{"app.base_url":"https://"}`,
		"jam laporan ngawur":      `{"supervisor.digest_times":"17"}`,
		"jam laporan 25":          `{"supervisor.digest_times":"25:00"}`,
		"jam laporan 7 kali":      `{"supervisor.digest_times":"01:00,02:00,03:00,04:00,05:00,06:00,07:00"}`,
		"rentang laporan nol":     `{"supervisor.digest_window_hours":"0"}`,
		"rentang laporan 8 hari":  `{"supervisor.digest_window_hours":"169"}`,
		"laporan aktif tanpa jam": `{"supervisor.digest_enabled":"true","supervisor.digest_times":""}`,
		"switch laporan ngawur":   `{"supervisor.digest_enabled":"kadang"}`,
	}
	for name, body := range bad {
		code, resp := apiCall(t, ts, cookie, http.MethodPut, "/api/settings", body)
		if code != http.StatusBadRequest {
			t.Errorf("%s: status = %d (%s), mau 400", name, code, resp)
		}
	}

	// The rejection must name the entry at fault, otherwise an operator with
	// four numbers in the box has nothing to go on.
	code, resp := apiCall(t, ts, cookie, http.MethodPut, "/api/settings",
		`{"supervisor.numbers":"08123456789,08xx"}`)
	if code != http.StatusBadRequest {
		t.Fatalf("status = %d (%s), mau 400", code, resp)
	}
	if !strings.Contains(resp, "08xx") {
		t.Errorf("pesan kesalahan tidak menyebut entri yang salah: %s", resp)
	}

	// A valid payload round-trips, and the local 08… form is stored as 62….
	ok := `{"supervisor.enabled":"true","supervisor.numbers":"08123456789, +62 812 3456 780,628123456789",` +
		`"supervisor.window_minutes":"90","supervisor.max_per_hour":"25","supervisor.allow_ai_request":"false",` +
		`"supervisor.digest_enabled":"true","supervisor.digest_times":"8:0, 17:30","supervisor.digest_window_hours":"12",` +
		`"app.base_url":"https://asisten.example.com"}`
	if code, resp = apiCall(t, ts, cookie, http.MethodPut, "/api/settings", ok); code != http.StatusOK {
		t.Fatalf("PUT settings = %d (%s), mau 200", code, resp)
	}
	// The duplicate written twice collapses, so the supervisor is paged once.
	if got := db.GetSetting(context.Background(), "supervisor.numbers", ""); got != "628123456789,628123456780" {
		t.Errorf("nomor tersimpan = %q, mau %q", got, "628123456789,628123456780")
	}

	code, resp = apiCall(t, ts, cookie, http.MethodGet, "/api/settings", "")
	if code != http.StatusOK {
		t.Fatalf("GET settings = %d (%s)", code, resp)
	}
	for _, want := range []string{
		`"supervisor.numbers":"628123456789,628123456780"`,
		`"supervisor.enabled":"true"`,
		`"supervisor.window_minutes":"90"`,
		`"supervisor.max_per_hour":"25"`,
		`"supervisor.allow_ai_request":"false"`,
		`"supervisor.digest_enabled":"true"`,
		`"supervisor.digest_times":"08:00, 17:30"`,
		`"supervisor.digest_window_hours":"12"`,
		`"app.base_url":"https://asisten.example.com"`,
	} {
		if !strings.Contains(resp, want) {
			t.Errorf("GET /api/settings kehilangan %s: %s", want, resp)
		}
	}
}

// TestCactiSettingsValidationAndMasking covers the Cacti credentials. The
// password is a secret and must behave exactly like the AI and billing keys:
// never returned, and an empty value in a PUT keeps the stored one rather than
// wiping the only copy.
func TestCactiSettingsValidationAndMasking(t *testing.T) {
	srv, db := newTestServer(t)
	ts := httptest.NewServer(srv.Handler())
	defer ts.Close()

	sess, err := db.CreateSession(context.Background(), 1, time.Hour, "test", "127.0.0.1")
	if err != nil {
		t.Fatalf("CreateSession: %v", err)
	}
	cookie := &http.Cookie{Name: sessionCookie, Value: sess.ID}

	bad := map[string]string{
		"alamat tanpa skema": `{"cacti.base_url":"mrtg.example.com/cacti"}`,
		"alamat skema salah": `{"cacti.base_url":"ftp://mrtg.example.com/cacti"}`,
		"alamat tanpa host":  `{"cacti.base_url":"https://"}`,
		"mode tidak dikenal": `{"cacti.auth":"ntlm"}`,
		"mode salah ketik":   `{"cacti.auth":"Basic "}`,
		"basic tanpa nama":   `{"cacti.auth":"basic","cacti.username":""}`,
		"session tanpa nama": `{"cacti.auth":"session","cacti.username":"   "}`,
	}
	for name, body := range bad {
		if code, resp := apiCall(t, ts, cookie, http.MethodPut, "/api/settings", body); code != http.StatusBadRequest {
			t.Errorf("%s: status = %d (%s), mau 400", name, code, resp)
		}
	}

	// The rejection has to name the field that is missing, or the operator is
	// left guessing which of the two credentials the server wanted.
	code, resp := apiCall(t, ts, cookie, http.MethodPut, "/api/settings",
		`{"cacti.auth":"basic","cacti.username":""}`)
	if !strings.Contains(resp, "cacti.username") {
		t.Errorf("pesan kesalahan tidak menyebut field yang kosong: %s", resp)
	}

	// cacti.base_url is the one setting every id-and-range schedule is built
	// on, so it has to survive the round trip verbatim — a trailing slash eaten
	// here would change every address the scheduler builds.
	const cactiBase = "https://mrtg.example.com/cacti"
	if code, resp := apiCall(t, ts, cookie, http.MethodPut, "/api/settings",
		`{"cacti.base_url":"`+cactiBase+`"}`); code != http.StatusOK {
		t.Fatalf("PUT cacti.base_url = %d (%s), mau 200", code, resp)
	}
	if v := db.GetSetting(context.Background(), "cacti.base_url", ""); v != cactiBase {
		t.Errorf("cacti.base_url tersimpan sebagai %q, mau %q", v, cactiBase)
	}

	ok := `{"cacti.auth":"basic","cacti.username":"monitoring","cacti.password":"rahasia-cacti"}`
	if code, resp = apiCall(t, ts, cookie, http.MethodPut, "/api/settings", ok); code != http.StatusOK {
		t.Fatalf("PUT settings = %d (%s), mau 200", code, resp)
	}
	if strings.Contains(resp, "rahasia-cacti") {
		t.Fatalf("kata sandi Cacti bocor di respons PUT: %s", resp)
	}
	if !strings.Contains(resp, `"cacti.password_set":true`) {
		t.Errorf("cacti.password_set hilang dari respons PUT: %s", resp)
	}

	// An empty password keeps the stored one.
	if code, resp = apiCall(t, ts, cookie, http.MethodPut, "/api/settings",
		`{"cacti.auth":"basic","cacti.username":"monitoring","cacti.password":""}`); code != http.StatusOK {
		t.Fatalf("PUT kata sandi kosong = %d (%s)", code, resp)
	}
	if v := db.GetSetting(context.Background(), "cacti.password", ""); v != "rahasia-cacti" {
		t.Errorf("kata sandi tersimpan berubah menjadi %q", v)
	}

	code, resp = apiCall(t, ts, cookie, http.MethodGet, "/api/settings", "")
	if code != http.StatusOK {
		t.Fatalf("GET settings = %d (%s)", code, resp)
	}
	if strings.Contains(resp, "rahasia-cacti") {
		t.Fatalf("kata sandi Cacti bocor di GET /api/settings: %s", resp)
	}
	for _, want := range []string{
		`"cacti.password_set":true`,
		`"cacti.auth":"basic"`,
		`"cacti.username":"monitoring"`,
		`"cacti.base_url":"` + cactiBase + `"`,
	} {
		if !strings.Contains(resp, want) {
			t.Errorf("GET /api/settings kehilangan %s: %s", want, resp)
		}
	}
	// The key itself must not appear even as an empty string.
	if strings.Contains(resp, `"cacti.password"`) {
		t.Errorf("GET /api/settings masih memuat kunci cacti.password: %s", resp)
	}
}

// TestGraphScheduleValidation covers the two new schedule fields. A graph
// schedule without a usable URL would be accepted and then fail silently at
// every run, so both halves are rejected at the door.
func TestGraphScheduleValidation(t *testing.T) {
	srv, db := newTestServer(t)
	ts := httptest.NewServer(srv.Handler())
	defer ts.Close()

	sess, err := db.CreateSession(context.Background(), 1, time.Hour, "test", "127.0.0.1")
	if err != nil {
		t.Fatalf("CreateSession: %v", err)
	}
	cookie := &http.Cookie{Name: sessionCookie, Value: sess.ID}

	chat := seedChat(t, db)
	base := func(extra string) string {
		return `{"device_id":"` + chat.DeviceID + `","name":"Grafik trafik","target_jid":"` + chat.JID +
			`","message":"Trafik 24 jam terakhir","mode":"cron","cron_expr":"0 7 * * *"` + extra + `}`
	}

	bad := map[string]string{
		"jenis tidak dikenal": base(`,"kind":"video"`),
		"grafik tanpa url":    base(`,"kind":"graph"`),
		"grafik url kosong":   base(`,"kind":"graph","source_url":"   "`),
		"grafik bukan url":    base(`,"kind":"graph","source_url":"graph_image.php?local_graph_id=12"`),
		"grafik skema salah":  base(`,"kind":"graph","source_url":"ftp://cacti.example.com/g.png"`),
		"grafik tanpa host":   base(`,"kind":"graph","source_url":"https://"`),
	}
	for name, body := range bad {
		if code, resp := apiCall(t, ts, cookie, http.MethodPost, "/api/schedules", body); code != http.StatusBadRequest {
			t.Errorf("%s: status = %d (%s), mau 400", name, code, resp)
		}
	}

	// A valid graph schedule is accepted and echoes both fields back.
	graphURL := "https://cacti.example.com/graph_image.php?local_graph_id=12&graph_start=-86400"
	code, resp := apiCall(t, ts, cookie, http.MethodPost, "/api/schedules",
		base(`,"kind":"graph","source_url":"`+graphURL+`"`))
	if code != http.StatusCreated {
		t.Fatalf("jadwal grafik yang sah = %d (%s), mau 201", code, resp)
	}
	// Compared after decoding: encoding/json escapes the & in the query string.
	if got := decodeSchedule(t, resp); got.Kind != "graph" || got.SourceURL != graphURL {
		t.Errorf("jadwal grafik tersimpan sebagai kind=%q source_url=%q", got.Kind, got.SourceURL)
	}

	// A text schedule round-trips unchanged, with or without an explicit kind.
	for _, body := range []string{base(""), base(`,"kind":"text"`)} {
		code, resp = apiCall(t, ts, cookie, http.MethodPost, "/api/schedules", body)
		if code != http.StatusCreated {
			t.Fatalf("jadwal teks = %d (%s), mau 201", code, resp)
		}
		for _, want := range []string{`"name":"Grafik trafik"`, `"message":"Trafik 24 jam terakhir"`,
			`"mode":"cron"`, `"cron_expr":"0 7 * * *"`, `"status":"active"`,
			`"kind":"text"`, `"source_url":""`} {
			if !strings.Contains(resp, want) {
				t.Errorf("jadwal teks kehilangan %s: %s", want, resp)
			}
		}
	}

	// A PATCH that touches neither field leaves a graph schedule a graph.
	code, resp = apiCall(t, ts, cookie, http.MethodPost, "/api/schedules",
		base(`,"kind":"graph","source_url":"`+graphURL+`"`))
	if code != http.StatusCreated {
		t.Fatalf("jadwal grafik kedua = %d (%s)", code, resp)
	}
	id := decodeSchedule(t, resp).ID
	code, resp = apiCall(t, ts, cookie, http.MethodPatch,
		"/api/schedules/"+strconv.FormatInt(id, 10), `{"name":"Grafik trafik pagi"}`)
	if code != http.StatusOK {
		t.Fatalf("PATCH jadwal grafik = %d (%s)", code, resp)
	}
	if got := decodeSchedule(t, resp); got.Kind != "graph" || got.SourceURL != graphURL {
		t.Errorf("PATCH menghapus jenis grafik: kind=%q source_url=%q", got.Kind, got.SourceURL)
	}

	// Switching back to text clears the URL rather than leaving a stale one.
	code, resp = apiCall(t, ts, cookie, http.MethodPatch,
		"/api/schedules/"+strconv.FormatInt(id, 10), `{"kind":"text"}`)
	if code != http.StatusOK {
		t.Fatalf("PATCH kembali ke teks = %d (%s)", code, resp)
	}
	if got := decodeSchedule(t, resp); got.Kind != "text" || got.SourceURL != "" {
		t.Errorf("kembali ke teks menyisakan kind=%q source_url=%q", got.Kind, got.SourceURL)
	}
}

// TestGraphScheduleIDAndRange covers the id-and-range form of a graph
// schedule, the one an operator now fills in. The point of the pair is that
// the only two values that ever differ between graph schedules are the ones
// being typed, so both have to survive a round trip and a PATCH, and a
// mistyped id has to be caught here rather than at 07:00 in a customer group.
func TestGraphScheduleIDAndRange(t *testing.T) {
	srv, db := newTestServer(t)
	ts := httptest.NewServer(srv.Handler())
	defer ts.Close()

	sess, err := db.CreateSession(context.Background(), 1, time.Hour, "test", "127.0.0.1")
	if err != nil {
		t.Fatalf("CreateSession: %v", err)
	}
	cookie := &http.Cookie{Name: sessionCookie, Value: sess.ID}

	chat := seedChat(t, db)
	base := func(extra string) string {
		return `{"device_id":"` + chat.DeviceID + `","name":"Grafik trafik","target_jid":"` + chat.JID +
			`","message":"Trafik 24 jam terakhir","mode":"cron","cron_expr":"0 7 * * *"` + extra + `}`
	}

	bad := map[string]string{
		"id bukan angka":      base(`,"kind":"graph","graph_id":"2570a","graph_range":86400`),
		"id berisi alamat":    base(`,"kind":"graph","graph_id":"https://mrtg/cacti?id=2570","graph_range":86400`),
		"id dengan spasi":     base(`,"kind":"graph","graph_id":"25 70","graph_range":86400`),
		"rentang negatif":     base(`,"kind":"graph","graph_id":"2570","graph_range":-3600`),
		"tanpa id tanpa url":  base(`,"kind":"graph","graph_id":"","source_url":""`),
		"tanpa keduanya diam": base(`,"kind":"graph"`),
	}
	for name, body := range bad {
		if code, resp := apiCall(t, ts, cookie, http.MethodPost, "/api/schedules", body); code != http.StatusBadRequest {
			t.Errorf("%s: status = %d (%s), mau 400", name, code, resp)
		}
	}

	// The rejection names both ways out, or the operator cannot tell which of
	// the two fields the server was waiting for.
	_, resp := apiCall(t, ts, cookie, http.MethodPost, "/api/schedules", base(`,"kind":"graph"`))
	for _, want := range []string{"ID grafik", "URL grafik"} {
		if !strings.Contains(resp, want) {
			t.Errorf("pesan penolakan tidak menyebut %q: %s", want, resp)
		}
	}

	// An id with a range is accepted and echoes both fields back.
	code, resp := apiCall(t, ts, cookie, http.MethodPost, "/api/schedules",
		base(`,"kind":"graph","graph_id":"2570","graph_range":3600`))
	if code != http.StatusCreated {
		t.Fatalf("jadwal id+rentang = %d (%s), mau 201", code, resp)
	}
	for _, want := range []string{`"kind":"graph"`, `"graph_id":"2570"`, `"graph_range":3600`, `"source_url":""`} {
		if !strings.Contains(resp, want) {
			t.Errorf("jadwal id+rentang kehilangan %s: %s", want, resp)
		}
	}
	id := decodeSchedule(t, resp).ID

	// A PATCH that touches neither field leaves the id and the window alone.
	code, resp = apiCall(t, ts, cookie, http.MethodPatch,
		"/api/schedules/"+strconv.FormatInt(id, 10), `{"name":"Grafik trafik pagi"}`)
	if code != http.StatusOK {
		t.Fatalf("PATCH nama = %d (%s)", code, resp)
	}
	for _, want := range []string{`"graph_id":"2570"`, `"graph_range":3600`} {
		if !strings.Contains(resp, want) {
			t.Errorf("PATCH nama menghapus %s: %s", want, resp)
		}
	}

	// Only the window moves, and only the window changes.
	code, resp = apiCall(t, ts, cookie, http.MethodPatch,
		"/api/schedules/"+strconv.FormatInt(id, 10), `{"graph_range":604800}`)
	if code != http.StatusOK {
		t.Fatalf("PATCH rentang = %d (%s)", code, resp)
	}
	if !strings.Contains(resp, `"graph_range":604800`) || !strings.Contains(resp, `"graph_id":"2570"`) {
		t.Errorf("PATCH rentang tidak sesuai: %s", resp)
	}

	// An id with no range at all falls back to 24 hours rather than to zero,
	// which would ask Cacti for an empty window.
	code, resp = apiCall(t, ts, cookie, http.MethodPost, "/api/schedules",
		base(`,"kind":"graph","graph_id":"88"`))
	if code != http.StatusCreated {
		t.Fatalf("jadwal id tanpa rentang = %d (%s), mau 201", code, resp)
	}
	if !strings.Contains(resp, `"graph_range":86400`) {
		t.Errorf("rentang bawaan bukan 24 jam: %s", resp)
	}

	// Switching back to text clears all three rather than leaving a stale id.
	code, resp = apiCall(t, ts, cookie, http.MethodPatch,
		"/api/schedules/"+strconv.FormatInt(id, 10), `{"kind":"text"}`)
	if code != http.StatusOK {
		t.Fatalf("PATCH kembali ke teks = %d (%s)", code, resp)
	}
	for _, want := range []string{`"kind":"text"`, `"graph_id":""`, `"graph_range":0`, `"source_url":""`} {
		if !strings.Contains(resp, want) {
			t.Errorf("kembali ke teks menyisakan nilai grafik, kehilangan %s: %s", want, resp)
		}
	}
}

// TestLegacyGraphScheduleStillWorks pins the two graph schedules that already
// run in production. They carry a pasted source_url and no id, and the whole
// point of the id-and-range change is that they keep working and stay
// editable: an operator must never be made to retype a URL that has been
// delivering a graph for months.
func TestLegacyGraphScheduleStillWorks(t *testing.T) {
	srv, db := newTestServer(t)
	ts := httptest.NewServer(srv.Handler())
	defer ts.Close()

	sess, err := db.CreateSession(context.Background(), 1, time.Hour, "test", "127.0.0.1")
	if err != nil {
		t.Fatalf("CreateSession: %v", err)
	}
	cookie := &http.Cookie{Name: sessionCookie, Value: sess.ID}

	chat := seedChat(t, db)
	legacy := "https://mrtg.pgt.net.id/cacti/graph_image.php?local_graph_id=2570&rra_id=0&graph_start=-86400&graph_end=0"
	body := `{"device_id":"` + chat.DeviceID + `","name":"Grafik lama","target_jid":"` + chat.JID +
		`","message":"Trafik","mode":"cron","cron_expr":"0 7 * * *","kind":"graph","source_url":"` + legacy + `"}`

	code, resp := apiCall(t, ts, cookie, http.MethodPost, "/api/schedules", body)
	if code != http.StatusCreated {
		t.Fatalf("jadwal grafik lama = %d (%s), mau 201", code, resp)
	}
	got := decodeSchedule(t, resp)
	if got.SourceURL != legacy {
		t.Fatalf("source_url berubah menjadi %q", got.SourceURL)
	}
	if got.GraphID != "" || got.GraphRange != 0 {
		t.Errorf("jadwal lama diberi id/rentang karangan: graph_id=%q graph_range=%d", got.GraphID, got.GraphRange)
	}
	id := got.ID

	// Editing anything else must not disturb the URL: this is the edit an
	// operator makes most often, and losing the URL here would silently stop
	// the graph.
	code, resp = apiCall(t, ts, cookie, http.MethodPatch,
		"/api/schedules/"+strconv.FormatInt(id, 10), `{"cron_expr":"30 6 * * *"}`)
	if code != http.StatusOK {
		t.Fatalf("PATCH cron jadwal lama = %d (%s)", code, resp)
	}
	if got = decodeSchedule(t, resp); got.SourceURL != legacy || got.Kind != "graph" {
		t.Errorf("PATCH merusak jadwal lama: kind=%q source_url=%q", got.Kind, got.SourceURL)
	}

	// Re-saving the whole form the way the edit dialog does — kind, URL and an
	// empty id together — still leaves the URL in place.
	code, resp = apiCall(t, ts, cookie, http.MethodPatch, "/api/schedules/"+strconv.FormatInt(id, 10),
		`{"kind":"graph","source_url":"`+legacy+`","graph_id":"","graph_range":0}`)
	if code != http.StatusOK {
		t.Fatalf("PATCH form lengkap = %d (%s)", code, resp)
	}
	if got = decodeSchedule(t, resp); got.SourceURL != legacy || got.GraphID != "" {
		t.Errorf("simpan ulang form merusak jadwal lama: source_url=%q graph_id=%q", got.SourceURL, got.GraphID)
	}

	// Converting it: once an id arrives the pasted URL is dropped, so there is
	// exactly one source of truth for the address a run fetches.
	code, resp = apiCall(t, ts, cookie, http.MethodPatch, "/api/schedules/"+strconv.FormatInt(id, 10),
		`{"kind":"graph","graph_id":"2570","graph_range":86400,"source_url":"`+legacy+`"}`)
	if code != http.StatusOK {
		t.Fatalf("PATCH konversi = %d (%s)", code, resp)
	}
	if got = decodeSchedule(t, resp); got.GraphID != "2570" || got.GraphRange != 86400 || got.SourceURL != "" {
		t.Errorf("konversi tidak bersih: graph_id=%q graph_range=%d source_url=%q",
			got.GraphID, got.GraphRange, got.SourceURL)
	}
}

// decodeSchedule reads a schedule out of an API response body.
func decodeSchedule(t *testing.T, body string) *store.Schedule {
	t.Helper()
	var sc store.Schedule
	if err := json.Unmarshal([]byte(body), &sc); err != nil {
		t.Fatalf("baca jadwal dari %s: %v", body, err)
	}
	return &sc
}

// seedTestReports stores n reports so the listing has something to page.
func seedTestReports(t *testing.T, db *store.DB, deviceID string, names []string) {
	t.Helper()
	ctx := context.Background()
	base := time.Now().UTC().Add(-time.Hour)
	for i, name := range names {
		r := &store.Report{
			DeviceID:    deviceID,
			ChatJID:     "jid-" + strconv.Itoa(i) + "@g.us",
			ChatName:    name,
			PeriodStart: base.Add(time.Duration(i) * time.Minute),
			PeriodEnd:   base.Add(time.Duration(i+1) * time.Minute),
			Summary:     "ringkasan",
		}
		if err := db.SaveReport(ctx, r); err != nil {
			t.Fatalf("SaveReport: %v", err)
		}
	}
}

// getReports performs an authenticated GET /api/reports and returns the
// response alongside its body.
func getReports(t *testing.T, ts *httptest.Server, cookie *http.Cookie, query string) (*http.Response, []byte) {
	t.Helper()
	req, _ := http.NewRequest(http.MethodGet, ts.URL+"/api/reports?"+query, nil)
	req.AddCookie(cookie)
	res, err := http.DefaultClient.Do(req)
	if err != nil {
		t.Fatalf("GET /api/reports?%s: %v", query, err)
	}
	body, _ := io.ReadAll(res.Body)
	_ = res.Body.Close()
	if res.StatusCode != http.StatusOK {
		t.Fatalf("GET /api/reports?%s = %d (%s)", query, res.StatusCode, strings.TrimSpace(string(body)))
	}
	return res, body
}

func TestListReportsReportsTotal(t *testing.T) {
	srv, db := newTestServer(t)
	ts := httptest.NewServer(srv.Handler())
	defer ts.Close()

	names := make([]string, 0, 25)
	for i := 0; i < 25; i++ {
		names = append(names, "Grup "+strconv.Itoa(i))
	}
	seedTestReports(t, db, "dev-a", names)
	seedTestReports(t, db, "dev-b", []string{"NOC Medan", "NOC Palu"})

	sess, err := db.CreateSession(context.Background(), 1, time.Hour, "test", "127.0.0.1")
	if err != nil {
		t.Fatalf("CreateSession: %v", err)
	}
	cookie := &http.Cookie{Name: sessionCookie, Value: sess.ID}

	cases := []struct {
		name      string
		query     string
		wantRows  int
		wantTotal int
	}{
		{"halaman pertama", "limit=10&offset=0", 10, 27},
		{"halaman tengah", "limit=10&offset=10", 10, 27},
		{"halaman terakhir", "limit=10&offset=20", 7, 27},
		{"di luar jangkauan", "limit=10&offset=100", 0, 27},
		{"filter perangkat", "limit=10&device_id=dev-b", 2, 2},
		{"filter pencarian", "limit=10&q=noc", 2, 2},
		{"pencarian tanpa hasil", "limit=10&q=zzz", 0, 0},
		{"pencarian dan perangkat", "limit=10&device_id=dev-a&q=noc", 0, 0},
	}
	for _, tc := range cases {
		t.Run(tc.name, func(t *testing.T) {
			res, body := getReports(t, ts, cookie, tc.query)
			if got := res.Header.Get("X-Total-Count"); got != strconv.Itoa(tc.wantTotal) {
				t.Errorf("X-Total-Count = %q, mau %q", got, strconv.Itoa(tc.wantTotal))
			}
			// A client that ignores the total still receives a bare array.
			var rows []map[string]any
			if err := json.Unmarshal(body, &rows); err != nil {
				t.Fatalf("respons bukan array JSON: %v (%s)", err, string(body))
			}
			if len(rows) != tc.wantRows {
				t.Fatalf("dapat %d baris, mau %d", len(rows), tc.wantRows)
			}

			// The same request with with_total=1 carries the total in the body.
			res, body = getReports(t, ts, cookie, tc.query+"&with_total=1")
			if got := res.Header.Get("X-Total-Count"); got != strconv.Itoa(tc.wantTotal) {
				t.Errorf("X-Total-Count (with_total) = %q, mau %q", got, strconv.Itoa(tc.wantTotal))
			}
			var env struct {
				Items  []map[string]any `json:"items"`
				Total  int              `json:"total"`
				Limit  int              `json:"limit"`
				Offset int              `json:"offset"`
			}
			if err := json.Unmarshal(body, &env); err != nil {
				t.Fatalf("amplop bukan objek JSON: %v (%s)", err, string(body))
			}
			if env.Total != tc.wantTotal {
				t.Errorf("total = %d, mau %d", env.Total, tc.wantTotal)
			}
			if len(env.Items) != tc.wantRows {
				t.Errorf("items = %d baris, mau %d", len(env.Items), tc.wantRows)
			}
			if env.Limit != 10 {
				t.Errorf("limit = %d, mau 10", env.Limit)
			}
		})
	}
}

func TestListReportsEmptyResultStillHasTotal(t *testing.T) {
	srv, db := newTestServer(t)
	ts := httptest.NewServer(srv.Handler())
	defer ts.Close()

	sess, err := db.CreateSession(context.Background(), 1, time.Hour, "test", "127.0.0.1")
	if err != nil {
		t.Fatalf("CreateSession: %v", err)
	}
	cookie := &http.Cookie{Name: sessionCookie, Value: sess.ID}

	res, body := getReports(t, ts, cookie, "limit=10")
	if got := res.Header.Get("X-Total-Count"); got != "0" {
		t.Errorf("X-Total-Count = %q, mau %q", got, "0")
	}
	if strings.TrimSpace(string(body)) != "[]" {
		t.Errorf("body = %q, mau %q", strings.TrimSpace(string(body)), "[]")
	}
}

func TestListReportsPagingUnchangedForOldClient(t *testing.T) {
	srv, db := newTestServer(t)
	ts := httptest.NewServer(srv.Handler())
	defer ts.Close()

	names := make([]string, 0, 30)
	for i := 0; i < 30; i++ {
		names = append(names, "Grup "+strconv.Itoa(i))
	}
	seedTestReports(t, db, "dev-a", names)

	sess, err := db.CreateSession(context.Background(), 1, time.Hour, "test", "127.0.0.1")
	if err != nil {
		t.Fatalf("CreateSession: %v", err)
	}
	cookie := &http.Cookie{Name: sessionCookie, Value: sess.ID}

	// This mirrors the "Muat lebih banyak" loop: fetch pages of 24 until a
	// short page arrives, exactly as reports.js does today.
	seen := map[float64]bool{}
	offset, pages := 0, 0
	for {
		_, body := getReports(t, ts, cookie, "limit=24&offset="+strconv.Itoa(offset))
		var rows []map[string]any
		if err := json.Unmarshal(body, &rows); err != nil {
			t.Fatalf("respons bukan array JSON: %v", err)
		}
		for _, r := range rows {
			id, _ := r["id"].(float64)
			if seen[id] {
				t.Fatalf("laporan %v terkirim dua kali", id)
			}
			seen[id] = true
		}
		offset += len(rows)
		pages++
		if len(rows) < 24 {
			break
		}
		if pages > 5 {
			t.Fatal("perulangan muat lebih banyak tidak berhenti")
		}
	}
	if len(seen) != 30 {
		t.Fatalf("mengumpulkan %d laporan unik, mau 30", len(seen))
	}
}

// scheduleByID fetches one schedule back out of the list endpoint, so the
// assertions below read what the database returned rather than the struct the
// handler happened to still hold in memory.
func scheduleByID(t *testing.T, ts *httptest.Server, cookie *http.Cookie, id int64) *store.Schedule {
	t.Helper()
	code, resp := apiCall(t, ts, cookie, http.MethodGet, "/api/schedules", "")
	if code != http.StatusOK {
		t.Fatalf("GET /api/schedules = %d (%s)", code, resp)
	}
	var rows []*store.Schedule
	if err := json.Unmarshal([]byte(resp), &rows); err != nil {
		t.Fatalf("baca daftar jadwal: %v (%s)", err, resp)
	}
	for _, r := range rows {
		if r.ID == id {
			return r
		}
	}
	t.Fatalf("jadwal %d tidak ada di daftar: %s", id, resp)
	return nil
}

// targetJIDs flattens a targets list for comparison in one line.
func targetJIDs(list []store.ScheduleTarget) []string {
	out := make([]string, 0, len(list))
	for _, t := range list {
		out = append(out, t.JID)
	}
	return out
}

// TestScheduleMultipleTargets covers the whole multi-destination contract:
// a list round-trips, target_jid mirrors its first entry so every reader that
// predates the field keeps working, a bad entry rejects the request by name,
// duplicates collapse because one run must not message a group twice, and the
// cap is enforced before anything is stored.
func TestScheduleMultipleTargets(t *testing.T) {
	srv, db := newTestServer(t)
	ts := httptest.NewServer(srv.Handler())
	defer ts.Close()

	sess, err := db.CreateSession(context.Background(), 1, time.Hour, "test", "127.0.0.1")
	if err != nil {
		t.Fatalf("CreateSession: %v", err)
	}
	cookie := &http.Cookie{Name: sessionCookie, Value: sess.ID}

	chat := seedChat(t, db)
	base := func(targets string) string {
		return `{"device_id":"` + chat.DeviceID + `","name":"Pengumuman pagi",` +
			`"targets":` + targets + `,"message":"Selamat pagi","mode":"cron","cron_expr":"0 7 * * *"}`
	}

	// --- several targets round-trip, and the first is mirrored -------------
	three := `[{"jid":"` + chat.JID + `","name":"Budi"},` +
		`{"jid":"12036@g.us","name":"Grup Ops"},` +
		`{"jid":"62822@s.whatsapp.net","name":"Siti"}]`
	code, resp := apiCall(t, ts, cookie, http.MethodPost, "/api/schedules", base(three))
	if code != http.StatusCreated {
		t.Fatalf("jadwal tiga tujuan = %d (%s), mau 201", code, resp)
	}
	id := decodeSchedule(t, resp).ID

	got := scheduleByID(t, ts, cookie, id)
	want := []string{chat.JID, "12036@g.us", "62822@s.whatsapp.net"}
	if gotJIDs := targetJIDs(got.Targets); !equalStrings(gotJIDs, want) {
		t.Errorf("targets terbaca %v, mau %v", gotJIDs, want)
	}
	if got.Targets[1].Name != "Grup Ops" {
		t.Errorf("nama tujuan kedua hilang: %q", got.Targets[1].Name)
	}
	// The mirror is what the gateway, the scheduler and the old dashboard read.
	if got.TargetJID != chat.JID || got.TargetName != "Budi" {
		t.Errorf("target_jid/target_name tidak mencerminkan tujuan pertama: %q / %q",
			got.TargetJID, got.TargetName)
	}

	// --- a PATCH that never mentions targets leaves them alone -------------
	code, resp = apiCall(t, ts, cookie, http.MethodPatch,
		"/api/schedules/"+strconv.FormatInt(id, 10), `{"name":"Pengumuman pagi tim"}`)
	if code != http.StatusOK {
		t.Fatalf("PATCH nama = %d (%s)", code, resp)
	}
	got = scheduleByID(t, ts, cookie, id)
	if gotJIDs := targetJIDs(got.Targets); !equalStrings(gotJIDs, want) {
		t.Errorf("PATCH nama mengubah targets jadi %v, mau %v", gotJIDs, want)
	}
	if got.Name != "Pengumuman pagi tim" {
		t.Errorf("PATCH nama tidak tersimpan: %q", got.Name)
	}

	// --- a PATCH that does name targets replaces the list -------------------
	code, resp = apiCall(t, ts, cookie, http.MethodPatch, "/api/schedules/"+strconv.FormatInt(id, 10),
		`{"targets":[{"jid":"12036@g.us","name":"Grup Ops"}]}`)
	if code != http.StatusOK {
		t.Fatalf("PATCH targets = %d (%s)", code, resp)
	}
	got = scheduleByID(t, ts, cookie, id)
	if gotJIDs := targetJIDs(got.Targets); !equalStrings(gotJIDs, []string{"12036@g.us"}) {
		t.Errorf("PATCH targets tidak menggantikan daftar: %v", gotJIDs)
	}
	if got.TargetJID != "12036@g.us" {
		t.Errorf("mirror tidak ikut pindah: %q", got.TargetJID)
	}

	// --- duplicates collapse ------------------------------------------------
	dup := `[{"jid":"12036@g.us","name":"Grup Ops"},` +
		`{"jid":"` + chat.JID + `","name":"Budi"},` +
		`{"jid":"12036@g.us","name":"Grup Ops (lagi)"}]`
	code, resp = apiCall(t, ts, cookie, http.MethodPost, "/api/schedules", base(dup))
	if code != http.StatusCreated {
		t.Fatalf("jadwal dengan duplikat = %d (%s), mau 201", code, resp)
	}
	got = scheduleByID(t, ts, cookie, decodeSchedule(t, resp).ID)
	if gotJIDs := targetJIDs(got.Targets); !equalStrings(gotJIDs, []string{"12036@g.us", chat.JID}) {
		t.Errorf("duplikat tidak digabung: %v", gotJIDs)
	}
	// The first spelling wins, so the order the operator built is preserved.
	if got.Targets[0].Name != "Grup Ops" {
		t.Errorf("duplikat kedua menimpa yang pertama: %q", got.Targets[0].Name)
	}

	// --- a bad entry rejects the request, and the message names it ----------
	bad := `[{"jid":"` + chat.JID + `","name":"Budi"},` +
		`{"jid":"   ","name":"Grup Ops Malam"},` +
		`{"jid":"62822@s.whatsapp.net","name":"Siti"}]`
	code, resp = apiCall(t, ts, cookie, http.MethodPost, "/api/schedules", base(bad))
	if code != http.StatusBadRequest {
		t.Fatalf("tujuan tidak valid = %d (%s), mau 400", code, resp)
	}
	for _, want := range []string{"Grup Ops Malam", "ke-2"} {
		if !strings.Contains(resp, want) {
			t.Errorf("penolakan tidak menyebut %q: %s", want, resp)
		}
	}
	// Rejecting one entry rejects the whole request: nothing was stored.
	code, resp = apiCall(t, ts, cookie, http.MethodGet, "/api/schedules", "")
	if code != http.StatusOK {
		t.Fatalf("GET /api/schedules = %d (%s)", code, resp)
	}
	if strings.Contains(resp, "Grup Ops Malam") {
		t.Errorf("jadwal dengan tujuan tidak valid tersimpan sebagian: %s", resp)
	}

	// --- over the cap is rejected -------------------------------------------
	var b strings.Builder
	b.WriteString("[")
	for i := 0; i <= store.MaxScheduleTargets; i++ {
		if i > 0 {
			b.WriteString(",")
		}
		b.WriteString(`{"jid":"6281` + strconv.Itoa(1000+i) + `@s.whatsapp.net","name":"Tujuan ` +
			strconv.Itoa(i) + `"}`)
	}
	b.WriteString("]")
	code, resp = apiCall(t, ts, cookie, http.MethodPost, "/api/schedules", base(b.String()))
	if code != http.StatusBadRequest {
		t.Fatalf("melebihi batas = %d (%s), mau 400", code, resp)
	}
	if !strings.Contains(resp, strconv.Itoa(store.MaxScheduleTargets)) {
		t.Errorf("penolakan tidak menyebut batas %d: %s", store.MaxScheduleTargets, resp)
	}

	// Exactly at the cap is fine -- the limit is a maximum, not a near-miss.
	atCap := b.String()[:strings.LastIndex(b.String(), ",{")] + "]"
	code, resp = apiCall(t, ts, cookie, http.MethodPost, "/api/schedules", base(atCap))
	if code != http.StatusCreated {
		t.Fatalf("tepat di batas = %d (%s), mau 201", code, resp)
	}
	if n := len(scheduleByID(t, ts, cookie, decodeSchedule(t, resp).ID).Targets); n != store.MaxScheduleTargets {
		t.Errorf("jumlah tujuan tersimpan %d, mau %d", n, store.MaxScheduleTargets)
	}
}

// TestLegacySingleTargetScheduleUnchanged pins the shape every schedule had
// before targets existed, and that the gateway's /schedule endpoint still
// writes. It has to keep working byte for byte: an empty targets list means
// "one destination, the one in target_jid", not "no destinations".
func TestLegacySingleTargetScheduleUnchanged(t *testing.T) {
	srv, db := newTestServer(t)
	ts := httptest.NewServer(srv.Handler())
	defer ts.Close()

	sess, err := db.CreateSession(context.Background(), 1, time.Hour, "test", "127.0.0.1")
	if err != nil {
		t.Fatalf("CreateSession: %v", err)
	}
	cookie := &http.Cookie{Name: sessionCookie, Value: sess.ID}

	chat := seedChat(t, db)
	code, resp := apiCall(t, ts, cookie, http.MethodPost, "/api/schedules",
		`{"device_id":"`+chat.DeviceID+`","name":"Pengingat","target_jid":"`+chat.JID+
			`","target_name":"Budi","message":"Halo","mode":"cron","cron_expr":"0 9 * * *"}`)
	if code != http.StatusCreated {
		t.Fatalf("jadwal satu tujuan = %d (%s), mau 201", code, resp)
	}
	id := decodeSchedule(t, resp).ID

	got := scheduleByID(t, ts, cookie, id)
	if got.TargetJID != chat.JID || got.TargetName != "Budi" {
		t.Errorf("jadwal lama berubah: %q / %q", got.TargetJID, got.TargetName)
	}
	if len(got.Targets) != 0 {
		t.Errorf("jadwal satu tujuan menumbuhkan daftar targets: %v", targetJIDs(got.Targets))
	}
	// EffectiveTargets is what the sender reads, and it has to see the one
	// destination rather than none.
	if eff := got.EffectiveTargets(); len(eff) != 1 || eff[0].JID != chat.JID {
		t.Errorf("EffectiveTargets jadwal lama = %v", eff)
	}

	// Moving only target_jid still works and still leaves no list behind.
	code, resp = apiCall(t, ts, cookie, http.MethodPatch,
		"/api/schedules/"+strconv.FormatInt(id, 10), `{"target_jid":"12036@g.us","target_name":"Grup Ops"}`)
	if code != http.StatusOK {
		t.Fatalf("PATCH target_jid = %d (%s)", code, resp)
	}
	got = scheduleByID(t, ts, cookie, id)
	if got.TargetJID != "12036@g.us" || len(got.Targets) != 0 {
		t.Errorf("PATCH satu tujuan = %q, targets %v", got.TargetJID, targetJIDs(got.Targets))
	}

	// A single-target PATCH on a multi-target schedule collapses the list
	// rather than leaving target_jid pointing at a destination the schedule no
	// longer sends to first.
	code, resp = apiCall(t, ts, cookie, http.MethodPost, "/api/schedules",
		`{"device_id":"`+chat.DeviceID+`","name":"Banyak","targets":[{"jid":"`+chat.JID+
			`","name":"Budi"},{"jid":"12036@g.us","name":"Grup Ops"}],`+
			`"message":"Halo","mode":"cron","cron_expr":"0 9 * * *"}`)
	if code != http.StatusCreated {
		t.Fatalf("jadwal dua tujuan = %d (%s)", code, resp)
	}
	multi := decodeSchedule(t, resp).ID
	code, resp = apiCall(t, ts, cookie, http.MethodPatch,
		"/api/schedules/"+strconv.FormatInt(multi, 10), `{"target_jid":"62899@s.whatsapp.net"}`)
	if code != http.StatusOK {
		t.Fatalf("PATCH target_jid pada jadwal banyak tujuan = %d (%s)", code, resp)
	}
	got = scheduleByID(t, ts, cookie, multi)
	if got.TargetJID != "62899@s.whatsapp.net" || len(got.Targets) != 0 {
		t.Errorf("pengirim lama tidak menciutkan daftar: %q, targets %v",
			got.TargetJID, targetJIDs(got.Targets))
	}

	// An explicit empty list means the same thing: one destination, the
	// mirrored one.
	code, resp = apiCall(t, ts, cookie, http.MethodPost, "/api/schedules",
		`{"device_id":"`+chat.DeviceID+`","name":"Kosong","target_jid":"`+chat.JID+
			`","targets":[],"message":"Halo","mode":"cron","cron_expr":"0 9 * * *"}`)
	if code != http.StatusCreated {
		t.Fatalf("targets kosong = %d (%s), mau 201", code, resp)
	}
	got = scheduleByID(t, ts, cookie, decodeSchedule(t, resp).ID)
	if got.TargetJID != chat.JID || len(got.Targets) != 0 {
		t.Errorf("targets kosong = %q / %v", got.TargetJID, targetJIDs(got.Targets))
	}
}

// equalStrings compares two slices element by element.
func equalStrings(a, b []string) bool {
	if len(a) != len(b) {
		return false
	}
	for i := range a {
		if a[i] != b[i] {
			return false
		}
	}
	return true
}

// A schedule may carry fifty destinations paced two seconds apart, so the
// manual run must not ride on the request context: a closed tab would cancel
// it with some targets already messaged, the rest abandoned, and the write
// that records what happened cancelled too — leaving the operator to press
// the button again and double-message whoever already got it.
func TestRunScheduleDoesNotRideOnTheRequestContext(t *testing.T) {
	srv, db := newTestServer(t)
	ts := httptest.NewServer(srv.Handler())
	defer ts.Close()

	sess, err := db.CreateSession(context.Background(), 1, time.Hour, "test", "127.0.0.1")
	if err != nil {
		t.Fatalf("CreateSession: %v", err)
	}
	cookie := &http.Cookie{Name: sessionCookie, Value: sess.ID}

	// The shared harness wires no scheduler, and without one the handler
	// answers 503 before it can reach the behaviour under test. A real
	// Scheduler over a sender that does nothing is enough: this test is about
	// the HTTP contract, not about delivery.
	srv.scheduler = scheduler.New(db, noopSender{}, nil, realtime.NewHub(nil), time.UTC, nil)

	chat := seedChat(t, db)
	code, resp := apiCall(t, ts, cookie, http.MethodPost, "/api/schedules",
		`{"device_id":"`+chat.DeviceID+`","name":"Kirim pagi","target_jid":"`+chat.JID+`",`+
			`"target_name":"Budi","message":"halo","mode":"once","run_at":"2030-01-01T07:00:00Z"}`)
	if code != http.StatusCreated {
		t.Fatalf("buat jadwal = %d (%s)", code, resp)
	}
	var created struct {
		ID int64 `json:"id"`
	}
	if err := json.Unmarshal([]byte(resp), &created); err != nil {
		t.Fatal(err)
	}

	// Accepted, not awaited: the run is detached so a closed tab cannot cancel
	// it half way through a fifty-target list.
	code, resp = apiCall(t, ts, cookie, http.MethodPost,
		"/api/schedules/"+strconv.FormatInt(created.ID, 10)+"/run", "")
	if code != http.StatusAccepted {
		t.Fatalf("jalankan sekarang = %d (%s), mau 202", code, resp)
	}

	// A bad id is still an immediate 404, not a silent background no-op.
	code, _ = apiCall(t, ts, cookie, http.MethodPost, "/api/schedules/999999/run", "")
	if code != http.StatusNotFound {
		t.Errorf("jadwal tidak dikenal = %d, mau 404", code)
	}
}

// noopSender satisfies scheduler.Sender without touching WhatsApp.
type noopSender struct{}

func (noopSender) SendText(context.Context, string, string, string, string) (*store.Message, error) {
	return &store.Message{}, nil
}
func (noopSender) SendImage(context.Context, string, string, wa.Attachment, string, string) (*store.Message, error) {
	return &store.Message{}, nil
}
func (noopSender) SendDocument(context.Context, string, string, wa.Attachment, string, string) (*store.Message, error) {
	return &store.Message{}, nil
}
