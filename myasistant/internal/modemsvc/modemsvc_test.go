package modemsvc

import (
	"context"
	"io"
	"log/slog"
	"net/http"
	"net/http/httptest"
	"strings"
	"testing"
	"time"

	"github.com/ragil/myasistant/internal/modem"
	"github.com/ragil/myasistant/internal/store"
)

func testService(t *testing.T) *Service {
	t.Helper()
	db, err := store.Open("file:"+t.TempDir()+"/modemsvc.db?_pragma=busy_timeout(5000)", time.UTC)
	if err != nil {
		t.Fatalf("open db: %v", err)
	}
	t.Cleanup(func() { _ = db.Close() })
	return &Service{DB: db, Log: slog.New(slog.NewTextHandler(io.Discard, nil)), Mode: modem.ModeHTTP}
}

func addProfile(t *testing.T, s *Service, name, vendor, user, pass string, def bool) *store.ModemProfile {
	t.Helper()
	p := &store.ModemProfile{Name: name, Vendor: vendor, Username: user, Password: pass,
		Scheme: "http", LoginPath: "/", IsDefault: def, CreatedBy: "uji"}
	if err := s.DB.CreateModemProfile(context.Background(), p); err != nil {
		t.Fatalf("create profile %s: %v", name, err)
	}
	return p
}

// fakeModem is a login form that only one username/password pair gets through,
// which is the whole question detection has to answer.
func fakeModem(t *testing.T, user, pass string) *httptest.Server {
	t.Helper()
	mux := http.NewServeMux()
	ok := func(r *http.Request) bool {
		c, err := r.Cookie("sid")
		return err == nil && c.Value == "ok"
	}
	mux.HandleFunc("/", func(w http.ResponseWriter, r *http.Request) {
		w.Header().Set("Content-Type", "text/html")
		if ok(r) {
			_, _ = w.Write([]byte(`<html><head><title>ONT Home</title></head><body><h1>Device Info</h1>
				<table><tr><td>WAN Status</td><td>Connected</td></tr></table></body></html>`))
			return
		}
		_, _ = w.Write([]byte(`<html><head><title>ONT Login</title></head><body>
			<form method="post" action="/login"><input type="text" name="Frm_Username">
			<input type="password" name="Frm_Password"><input type="submit" value="Login"></form></body></html>`))
	})
	mux.HandleFunc("/login", func(w http.ResponseWriter, r *http.Request) {
		_ = r.ParseForm()
		if r.Form.Get("Frm_Username") == user && r.Form.Get("Frm_Password") == pass {
			http.SetCookie(w, &http.Cookie{Name: "sid", Value: "ok", Path: "/"})
			http.Redirect(w, r, "/", http.StatusFound)
			return
		}
		w.Header().Set("Content-Type", "text/html")
		_, _ = w.Write([]byte(`<html><body><p>Login gagal</p>
			<form method="post" action="/login"><input type="text" name="Frm_Username">
			<input type="password" name="Frm_Password"></form></body></html>`))
	})
	srv := httptest.NewServer(mux)
	t.Cleanup(srv.Close)
	return srv
}

// hostOf strips the scheme httptest adds, which is what an operator would
// paste anyway.
func hostOf(srv *httptest.Server) string { return NormalizeHost(srv.URL) }

// The order is the whole trick: every wrong guess is a real login attempt
// against somebody's modem, so the vendor the ONT serial names goes first.
func TestCandidateOrderPutsTheSerialVendorFirst(t *testing.T) {
	s := testService(t)
	ctx := context.Background()
	addProfile(t, s, "Huawei HG8245", "Huawei", "root", "admin", true)
	zte := addProfile(t, s, "ZTE F609", "ZTE", "admin", "rahasia", false)
	addProfile(t, s, "TP-Link XN020", "TP-Link", "admin", "admin", false)

	plan, order, err := s.Candidates(ctx, "10.0.0.1", "ZTEGC8A1B2C3", 0)
	if err != nil {
		t.Fatalf("Candidates: %v", err)
	}
	if len(order) == 0 || order[0].ID != zte.ID {
		t.Fatalf("urutan pertama = %v, mau profil ZTE", order[0].Name)
	}
	if !strings.Contains(plan[0].Reason, "nomor seri") {
		t.Errorf("alasan pertama = %q, mau menyebut nomor seri", plan[0].Reason)
	}
	// The default comes after the serial match, not instead of it.
	if len(order) < 2 || !order[1].IsDefault {
		t.Errorf("urutan kedua = %+v, mau profil default", order[1])
	}
	if len(order) != 3 {
		t.Errorf("kandidat = %d, mau ketiganya dicoba", len(order))
	}
	// No duplicates: a profile that is both the serial match and the default
	// must appear once.
	seen := map[int64]bool{}
	for _, p := range order {
		if seen[p.ID] {
			t.Fatalf("profil %s muncul dua kali", p.Name)
		}
		seen[p.ID] = true
	}
}

// A modem's brand does not change between two visits, so what worked at this
// address beats any prefix rule.
func TestCandidateOrderRemembersWhatWorkedHere(t *testing.T) {
	s := testService(t)
	ctx := context.Background()
	addProfile(t, s, "Huawei HG8245", "Huawei", "root", "admin", true)
	tp := addProfile(t, s, "TP-Link XN020", "TP-Link", "admin", "admin", false)

	// A successful check recorded against this address.
	id := tp.ID
	if err := s.DB.CreateModemCheck(ctx, &store.ModemCheck{ProfileID: &id, ProfileName: tp.Name,
		Target: "10.0.0.9", Kind: "config", OK: true, LoggedIn: true, CreatedBy: "uji"}); err != nil {
		t.Fatal(err)
	}

	plan, order, err := s.Candidates(ctx, "10.0.0.9", "", 0)
	if err != nil {
		t.Fatal(err)
	}
	if order[0].ID != tp.ID {
		t.Fatalf("urutan pertama = %s, mau profil yang pernah berhasil", order[0].Name)
	}
	if !strings.Contains(plan[0].Reason, "sebelumnya") {
		t.Errorf("alasan = %q", plan[0].Reason)
	}
	// Another address does not inherit it.
	_, other, _ := s.Candidates(ctx, "10.0.0.8", "", 0)
	if other[0].ID == tp.ID {
		t.Error("profil alamat lain terbawa; riwayat harus per alamat")
	}
}

func TestCandidatesRefuseWithoutProfiles(t *testing.T) {
	s := testService(t)
	if _, _, err := s.Candidates(context.Background(), "10.0.0.1", "", 0); err == nil {
		t.Fatal("tanpa profil harus menolak, bukan mencoba apa pun")
	}
	// A forced profile that does not exist is refused by name, not silently
	// replaced with another one.
	addProfile(t, s, "ZTE F609", "ZTE", "admin", "rahasia", true)
	if _, _, err := s.Candidates(context.Background(), "10.0.0.1", "", 9999); err == nil {
		t.Fatal("profil yang tidak ada harus ditolak")
	}
}

// What the owner asked for: try the profiles that are already configured and
// find the one that fits.
func TestDetectFindsTheProfileThatLogsIn(t *testing.T) {
	s := testService(t)
	ctx := context.Background()
	srv := fakeModem(t, "admin", "rahasia")

	addProfile(t, s, "Huawei HG8245", "Huawei", "root", "admin", true) // wrong credentials
	zte := addProfile(t, s, "ZTE F609", "ZTE", "admin", "rahasia", false)

	plan, order, err := s.Candidates(ctx, hostOf(srv), "", 0)
	if err != nil {
		t.Fatal(err)
	}
	idx, attempts, err := s.Detect(ctx, hostOf(srv), plan, order)
	if err != nil {
		t.Fatalf("Detect: %v", err)
	}
	if idx < 0 {
		t.Fatalf("tidak ada profil yang cocok, padahal satu benar: %+v", attempts)
	}
	if order[idx].ID != zte.ID {
		t.Fatalf("profil cocok = %s, mau ZTE F609", order[idx].Name)
	}
	if !attempts[idx].LoggedIn {
		t.Error("percobaan yang berhasil tidak ditandai login")
	}
	// The failure before it is recorded with its reason: that list is what
	// tells an operator which brand to add a profile for.
	if idx > 0 {
		if attempts[0].LoggedIn {
			t.Error("profil dengan kredensial salah dilaporkan berhasil")
		}
		if attempts[0].Error == "" {
			t.Error("percobaan gagal tidak menyebutkan alasan")
		}
	}
	// Detection stops at the first match, and the ones it never reached say
	// so rather than looking like failures.
	for i := idx + 1; i < len(attempts); i++ {
		if attempts[i].Tried {
			t.Errorf("profil setelah yang cocok masih dicoba: %s", attempts[i].ProfileName)
		}
	}
	if !attempts[idx].Tried {
		t.Error("percobaan yang cocok tidak ditandai dicoba")
	}
}

func TestDetectReportsEveryFailureWhenNothingFits(t *testing.T) {
	s := testService(t)
	ctx := context.Background()
	srv := fakeModem(t, "admin", "rahasia")
	addProfile(t, s, "Huawei HG8245", "Huawei", "root", "admin", true)
	addProfile(t, s, "TP-Link XN020", "TP-Link", "admin", "admin", false)

	plan, order, _ := s.Candidates(ctx, hostOf(srv), "", 0)
	idx, attempts, err := s.Detect(ctx, hostOf(srv), plan, order)
	if err != nil {
		t.Fatalf("Detect: %v", err)
	}
	if idx >= 0 {
		t.Fatalf("profil %s dilaporkan cocok padahal kredensialnya salah", order[idx].Name)
	}
	if len(attempts) != 2 {
		t.Fatalf("percobaan = %d, mau kedua profil dicoba", len(attempts))
	}
	for _, a := range attempts {
		if a.Error == "" {
			t.Errorf("profil %s gagal tanpa alasan", a.ProfileName)
		}
	}
	// And the sentence a technician reads names the profiles tried.
	msg := describeAttempts(attempts)
	for _, want := range []string{"Huawei HG8245", "TP-Link XN020"} {
		if !strings.Contains(msg, want) {
			t.Errorf("ringkasan kegagalan tidak menyebut %q: %s", want, msg)
		}
	}
}

// An unreachable address must come back as a failed attempt with a reason,
// not as a hang: the technician is waiting and a modem on a home uplink is
// exactly the thing that does not answer.
func TestDetectSurvivesAnUnreachableModem(t *testing.T) {
	s := testService(t)
	ctx := context.Background()
	addProfile(t, s, "ZTE F609", "ZTE", "admin", "rahasia", true)
	plan, order, _ := s.Candidates(ctx, "127.0.0.1:9", "", 0)

	done := make(chan struct{})
	go func() {
		defer close(done)
		idx, attempts, err := s.Detect(ctx, "127.0.0.1:9", plan, order)
		if err != nil {
			t.Errorf("Detect: %v", err)
		}
		if idx >= 0 {
			t.Error("alamat mati dilaporkan cocok")
		}
		if len(attempts) != 1 || attempts[0].Error == "" {
			t.Errorf("percobaan = %+v, mau satu kegagalan beralasan", attempts)
		}
	}()
	select {
	case <-done:
	case <-time.After(probeBudget + 20*time.Second):
		t.Fatal("Detect menggantung pada alamat yang tidak menjawab")
	}
}

func TestDescribeConfigSaysWhatWasFound(t *testing.T) {
	cfg := modem.Config{PPPoEUser: "budi@pandawa", RxPower: "-21.4 dBm",
		WiFi:    []modem.WiFi{{Band: "2.4 GHz", SSID: "PandawaNet-Budi"}},
		Clients: []modem.Host{{Name: "iPhone"}, {Name: "TV"}}}
	got := DescribeConfig(cfg, 7)
	for _, want := range []string{"7 halaman", "budi@pandawa", "-21.4 dBm", "PandawaNet-Budi", "2 perangkat"} {
		if !strings.Contains(got, want) {
			t.Errorf("ringkasan tidak menyebut %q: %s", want, got)
		}
	}
	if empty := DescribeConfig(modem.Config{}, 3); !strings.Contains(empty, "tidak ada konfigurasi") {
		t.Errorf("tanpa temuan = %q", empty)
	}
}
