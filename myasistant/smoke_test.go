package myasistant_test

import (
	"context"
	"io"
	"io/fs"
	"net/http"
	"net/http/httptest"
	"net/url"
	"os"
	"reflect"
	"strings"
	"testing"
	"time"

	"github.com/ragil/myasistant"
	"github.com/ragil/myasistant/internal/ai"
	"github.com/ragil/myasistant/internal/bot"
	"github.com/ragil/myasistant/internal/config"
	"github.com/ragil/myasistant/internal/httpapi"
	"github.com/ragil/myasistant/internal/realtime"
	"github.com/ragil/myasistant/internal/store"
)

// requiredAssets are the files the dashboard cannot boot without.
var requiredAssets = []string{
	"templates/layout.html",
	"templates/partials/sidebar.html",
	"templates/partials/topbar.html",
	"templates/partials/icons.html",
	"templates/pages/login.html",
	"templates/pages/dashboard.html",
	"templates/pages/inbox.html",
	"templates/pages/devices.html",
	"templates/pages/schedules.html",
	"templates/pages/reports.html",
	"templates/pages/report_detail.html",
	"templates/pages/agents.html",
	"templates/pages/rules.html",
	"templates/pages/users.html",
	"templates/pages/settings.html",
	"templates/pages/profile.html",
	"templates/pages/error.html",
	"static/css/app.css",
	"static/js/app.js",
}

func TestEmbeddedAssetsPresent(t *testing.T) {
	web := myasistant.Web()
	for _, name := range requiredAssets {
		if _, err := fs.Stat(web, name); err != nil {
			t.Errorf("aset wajib tidak ikut ter-embed: %s (%v)", name, err)
		}
	}
}

// bootServer wires the real router against the real embedded assets, which is
// the only way to catch a broken template before a user does.
func bootServer(t *testing.T) (http.Handler, *store.DB, *config.Config) {
	t.Helper()
	t.Setenv("DATA_DIR", t.TempDir())
	t.Setenv("SESSION_KEY", "test-key")
	t.Setenv("APP_ENV", "test")
	cfg, err := config.Load()
	if err != nil {
		t.Fatalf("config: %v", err)
	}
	db, err := store.Open(cfg.DatabaseDSN, time.UTC)
	if err != nil {
		t.Fatalf("store: %v", err)
	}
	t.Cleanup(func() { _ = db.Close() })

	admin := &store.User{Username: "admin", DisplayName: "Admin", Role: store.RoleAdmin, IsActive: true}
	if err := db.CreateUser(context.Background(), admin, "rahasia123"); err != nil {
		t.Fatalf("seed admin: %v", err)
	}

	hub := realtime.NewHub(nil)
	aiClient := ai.New(cfg.AIBaseURL, "", cfg.AIModel, nil)
	engine := bot.New(db, aiClient, nil, hub, nil)

	srv, err := httpapi.New(httpapi.Deps{
		Cfg: cfg, DB: db, Bot: engine, AI: aiClient, Hub: hub,
		Web: myasistant.Web(), Version: myasistant.Version,
	})
	if err != nil {
		t.Fatalf("httpapi.New dengan aset asli: %v", err)
	}
	return srv.Handler(), db, cfg
}

func TestEveryPageRendersWithRealTemplates(t *testing.T) {
	handler, _, _ := bootServer(t)

	// Sign in the way a browser does, then reuse the cookie.
	form := url.Values{"username": {"admin"}, "password": {"rahasia123"}}
	req := httptest.NewRequest(http.MethodPost, "/login", strings.NewReader(form.Encode()))
	req.Header.Set("Content-Type", "application/x-www-form-urlencoded")
	rec := httptest.NewRecorder()
	handler.ServeHTTP(rec, req)
	if rec.Code != http.StatusSeeOther && rec.Code != http.StatusFound {
		t.Fatalf("login gagal: status %d", rec.Code)
	}
	cookies := rec.Result().Cookies()
	if len(cookies) == 0 {
		t.Fatal("login tidak menetapkan cookie sesi")
	}

	pages := []string{"/", "/inbox", "/devices", "/schedules", "/reports", "/agents", "/rules", "/users", "/settings", "/profile"}
	for _, p := range pages {
		t.Run(p, func(t *testing.T) {
			r := httptest.NewRequest(http.MethodGet, p, nil)
			for _, c := range cookies {
				r.AddCookie(c)
			}
			w := httptest.NewRecorder()
			handler.ServeHTTP(w, r)
			if w.Code != http.StatusOK {
				t.Fatalf("%s mengembalikan %d", p, w.Code)
			}
			body, _ := io.ReadAll(w.Result().Body)
			html := string(body)
			if !strings.Contains(html, "</html>") {
				t.Fatalf("%s tidak menghasilkan dokumen HTML utuh", p)
			}
			if strings.Contains(html, "<no value>") {
				t.Errorf("%s memuat placeholder template yang gagal dievaluasi", p)
			}
		})
	}
}

// TestSchedulesPageCarriesCactiBaseURL pins the one piece of template data the
// graph form depends on. The schedule form shows the address an id-and-range
// schedule will fetch, and it reads that address from a data attribute on the
// page rather than calling /api/settings for one string. A key written as
// {{.cacti_base_url}} instead of {{.Data.cacti_base_url}} renders as empty
// here rather than failing, so the preview would silently say the server is
// not configured on a server that is.
func TestSchedulesPageCarriesCactiBaseURL(t *testing.T) {
	handler, db, _ := bootServer(t)
	const base = "https://mrtg.example.com/cacti"
	if err := db.SetSetting(context.Background(), "cacti.base_url", base); err != nil {
		t.Fatalf("SetSetting: %v", err)
	}

	form := url.Values{"username": {"admin"}, "password": {"rahasia123"}}
	req := httptest.NewRequest(http.MethodPost, "/login", strings.NewReader(form.Encode()))
	req.Header.Set("Content-Type", "application/x-www-form-urlencoded")
	rec := httptest.NewRecorder()
	handler.ServeHTTP(rec, req)
	cookies := rec.Result().Cookies()
	if len(cookies) == 0 {
		t.Fatal("login tidak menetapkan cookie sesi")
	}

	r := httptest.NewRequest(http.MethodGet, "/schedules", nil)
	for _, c := range cookies {
		r.AddCookie(c)
	}
	w := httptest.NewRecorder()
	handler.ServeHTTP(w, r)
	if w.Code != http.StatusOK {
		t.Fatalf("/schedules mengembalikan %d", w.Code)
	}
	body, _ := io.ReadAll(w.Result().Body)
	if !strings.Contains(string(body), `data-cacti-base="`+base+`"`) {
		t.Errorf("halaman jadwal tidak memuat data-cacti-base=%q", base)
	}
}

// Halaman Agen AI harus benar-benar MERENDER katalog tugasnya.
//
// Penjaga ini ada karena blok JSON-nya pernah diletakkan di luar
// {{define "content"}}. Go template tidak merender apa pun di luar blok
// define, jadi halamannya terlihat normal, tetapi editor agen melempar
// ReferenceError dan tombol Tambah serta Ubah mati tanpa pesan apa pun.
//
// Diletakkan di sini, bukan di paket httpapi, karena uji di sana memakai
// template tiruan: halaman yang rusak tetap lolos di sana.
func TestHalamanAgenMerenderKatalogTugas(t *testing.T) {
	handler, _, _ := bootServer(t)

	form := url.Values{"username": {"admin"}, "password": {"rahasia123"}}
	req := httptest.NewRequest(http.MethodPost, "/login", strings.NewReader(form.Encode()))
	req.Header.Set("Content-Type", "application/x-www-form-urlencoded")
	rec := httptest.NewRecorder()
	handler.ServeHTTP(rec, req)
	cookies := rec.Result().Cookies()
	if len(cookies) == 0 {
		t.Fatal("login tidak menetapkan cookie sesi")
	}

	r := httptest.NewRequest(http.MethodGet, "/agents", nil)
	for _, c := range cookies {
		r.AddCookie(c)
	}
	w := httptest.NewRecorder()
	handler.ServeHTTP(w, r)
	if w.Code != http.StatusOK {
		t.Fatalf("/agents mengembalikan %d", w.Code)
	}
	body, _ := io.ReadAll(w.Result().Body)
	html := string(body)
	for _, want := range []string{`id="agentTasks"`, "cek_isolir", "Cek status isolir"} {
		if !strings.Contains(html, want) {
			t.Errorf("halaman agen tidak memuat %q", want)
		}
	}
}

// Saklar di halaman Pengaturan hanya berguna kalau tiga tempat sepakat:
// templatnya menggambar kotaknya, JS mengisinya lewat nama yang sama, dan
// server menerima kuncinya. Tombol agen pernah mati persis karena satu dari
// tiga itu meleset tanpa suara.
func TestHalamanPengaturanMerenderSaklarSupervisor(t *testing.T) {
	handler, _, _ := bootServer(t)

	form := url.Values{"username": {"admin"}, "password": {"rahasia123"}}
	req := httptest.NewRequest(http.MethodPost, "/login", strings.NewReader(form.Encode()))
	req.Header.Set("Content-Type", "application/x-www-form-urlencoded")
	rec := httptest.NewRecorder()
	handler.ServeHTTP(rec, req)
	cookies := rec.Result().Cookies()
	if len(cookies) == 0 {
		t.Fatal("login tidak menetapkan cookie sesi")
	}

	r := httptest.NewRequest(http.MethodGet, "/settings", nil)
	for _, c := range cookies {
		r.AddCookie(c)
	}
	w := httptest.NewRecorder()
	handler.ServeHTTP(w, r)
	if w.Code != http.StatusOK {
		t.Fatalf("/settings mengembalikan %d", w.Code)
	}
	body, _ := io.ReadAll(w.Result().Body)
	html := string(body)
	for _, want := range []string{
		`name="supervisor.buat_tiket"`,
		"Supervisor boleh minta dibuatkan tiket gangguan",
		`name="supervisor.kirim_pesan"`,
		"Supervisor boleh menyuruh bot menghubungi orang lain",
		`name="google.credentials"`,
		`name="google.calendar_id"`,
		`name="google.sheet_id"`,
		"Google Calendar",
	} {
		if !strings.Contains(html, want) {
			t.Errorf("halaman pengaturan tidak memuat %q", want)
		}
	}

	// Dan kuncinya memang diterima server, bukan ditolak sebagai nama asing.
	simpan := strings.NewReader(`{"supervisor.buat_tiket":"true","supervisor.kirim_pesan":"true",` +
		`"google.calendar_enabled":"true","google.calendar_id":"kal-1","google.sheet_tab":"Log"}`)
	pr := httptest.NewRequest(http.MethodPut, "/api/settings", simpan)
	pr.Header.Set("Content-Type", "application/json")
	pr.Header.Set("X-Requested-With", "fetch")
	for _, c := range cookies {
		pr.AddCookie(c)
	}
	pw := httptest.NewRecorder()
	handler.ServeHTTP(pw, pr)
	if pw.Code != http.StatusOK {
		b, _ := io.ReadAll(pw.Result().Body)
		t.Fatalf("menyimpan supervisor.buat_tiket mengembalikan %d: %s", pw.Code, b)
	}
}

func TestLoginPageRendersStandalone(t *testing.T) {
	handler, _, _ := bootServer(t)
	r := httptest.NewRequest(http.MethodGet, "/login", nil)
	w := httptest.NewRecorder()
	handler.ServeHTTP(w, r)
	if w.Code != http.StatusOK {
		t.Fatalf("halaman login mengembalikan %d", w.Code)
	}
	body, _ := io.ReadAll(w.Result().Body)
	if !strings.Contains(string(body), "<form") {
		t.Fatal("halaman login tidak memuat formulir")
	}
}

func TestStaticAssetsAreServed(t *testing.T) {
	handler, _, _ := bootServer(t)
	for _, p := range []string{"/static/css/app.css", "/static/js/app.js"} {
		r := httptest.NewRequest(http.MethodGet, p, nil)
		w := httptest.NewRecorder()
		handler.ServeHTTP(w, r)
		if w.Code != http.StatusOK {
			t.Errorf("%s mengembalikan %d", p, w.Code)
		}
	}
}

// TestHiddenAttributeStaysAuthoritative guards a bug that shipped once: the
// scripts show and hide panels with the `hidden` attribute, but a class rule
// setting `display` beats the browser default for [hidden]. That left the modal
// permanently open with its placeholder title, and no close button could help.
func TestHiddenAttributeStaysAuthoritative(t *testing.T) {
	css, err := fs.ReadFile(myasistant.Web(), "static/css/app.css")
	if err != nil {
		t.Fatalf("baca stylesheet: %v", err)
	}
	if !strings.Contains(string(css), "[hidden] { display:none !important; }") {
		t.Fatal("stylesheet kehilangan aturan [hidden] yang membuat atribut hidden menang atas display")
	}
}

// TestInboxFillsViewportWithoutFixedHeights guards the chat room layout. The
// thread must scroll inside itself so the composer stays on screen. That only
// works when the page shell is exactly one viewport tall and the main region is
// allowed to shrink. A flex item defaults to min-height:auto, so without the
// override the whole document grew to fit the transcript and pushed the message
// box far below the fold.
func TestInboxFillsViewportWithoutFixedHeights(t *testing.T) {
	raw, err := fs.ReadFile(myasistant.Web(), "static/css/app.css")
	if err != nil {
		t.Fatalf("baca stylesheet: %v", err)
	}
	css := string(raw)
	for _, want := range []string{
		`body[data-page="inbox"] .shell { height:100dvh; min-height:0; }`,
		`min-height:0; height:auto;`,
	} {
		if !strings.Contains(css, want) {
			t.Errorf("aturan tata letak inbox hilang: %s", want)
		}
	}
	if strings.Contains(css, `height:calc(100dvh - var(--topbar-h))`) {
		t.Error("tinggi inbox kembali dihitung manual dari tinggi topbar; pakai flex yang bisa menyusut")
	}
}

// TestEveryDepIsWired guards the seam between packages. httpapi.Deps is a plain
// struct, so forgetting one field compiles cleanly and fails only at runtime:
// the billing client was once left out, which made the settings page save
// happily while the connection test answered "not configured" forever. This
// reads the real wiring and insists every dependency is mentioned there.
func TestEveryDepIsWired(t *testing.T) {
	main, err := os.ReadFile("cmd/myasistant/main.go")
	if err != nil {
		t.Fatalf("baca main.go: %v", err)
	}
	wiring := string(main)

	deps := reflect.TypeOf(httpapi.Deps{})
	for i := range deps.NumField() {
		name := deps.Field(i).Name
		if !strings.Contains(wiring, name+":") {
			t.Errorf("httpapi.Deps.%s tidak pernah diisi di cmd/myasistant/main.go", name)
		}
	}
}
