package modemsvc

import (
	"context"
	"strings"
	"testing"

	"github.com/ragil/myasistant/internal/store"
)

// defaultCredsFor must put the brand's own defaults first, fall back to the
// generic set, de-duplicate, and never exceed the per-host budget.
func TestDefaultCredsForOrderingAndCap(t *testing.T) {
	zte := defaultCredsFor("ZTEGC0FF1234")
	if len(zte) == 0 || len(zte) > maxDefaultAttempts {
		t.Fatalf("jumlah kredensial = %d, mau 1..%d", len(zte), maxDefaultAttempts)
	}
	if zte[0] != (defaultCred{"admin", "admin"}) {
		t.Errorf("urutan pertama = %+v, mau admin/admin", zte[0])
	}
	// A brand-specific pair that is NOT in the generic list proves the brand
	// defaults were put ahead of the generic ones.
	found := false
	seen := map[string]bool{}
	for _, c := range zte {
		if c == (defaultCred{"root", "Zte521"}) {
			found = true
		}
		key := c.User + "\x00" + c.Pass
		if seen[key] {
			t.Errorf("kredensial duplikat: %+v", c)
		}
		seen[key] = true
	}
	if !found {
		t.Error("kredensial khas ZTE (root/Zte521) tidak ada di daftar")
	}

	// Unknown serial → generic set only, still capped.
	gen := defaultCredsFor("")
	if len(gen) == 0 || len(gen) > maxDefaultAttempts {
		t.Fatalf("jumlah generik = %d", len(gen))
	}
	if gen[0] != (defaultCred{"admin", "admin"}) {
		t.Errorf("generik pertama = %+v", gen[0])
	}
}

// defaultCandidates clones the base profile's page layout, swaps only the
// credentials, marks the clones as unsaved (ID 0), and skips a pair a stored
// profile already tried.
func TestDefaultCandidatesCloneAndSkip(t *testing.T) {
	base := &store.ModemProfile{
		Name: "ZTE contoh", Vendor: "zte", Username: "operator", Password: "rahasia",
		Scheme: "https", Port: 8080, LoginPath: "/login.html",
		UserSelector: "#u", PassSelector: "#p", SubmitSelector: "#go",
	}
	// Pretend admin/admin was already tried as a stored profile.
	tried := []*store.ModemProfile{{Username: "admin", Password: "admin"}}

	plan, profiles := defaultCandidates(base, "ZTEG0001", tried)
	if len(profiles) == 0 || len(profiles) != len(plan) {
		t.Fatalf("kandidat = %d, plan = %d", len(profiles), len(plan))
	}
	if len(profiles) > maxDefaultAttempts {
		t.Fatalf("melebihi batas: %d", len(profiles))
	}
	for _, p := range profiles {
		if p.ID != 0 {
			t.Errorf("profil default harus ID 0, dapat %d", p.ID)
		}
		if p.Scheme != base.Scheme || p.Port != base.Port || p.LoginPath != base.LoginPath ||
			p.UserSelector != base.UserSelector || p.PassSelector != base.PassSelector {
			t.Errorf("tata letak halaman tidak disalin dari base: %+v", p)
		}
		if p.Username == "admin" && p.Password == "admin" {
			t.Error("admin/admin yang sudah dicoba tidak dilewati")
		}
	}
}

// saveLoginKnowledge stores reusable, NON-SECRET login know-how and must never
// leak customer data — even data sitting in the profile's free-text fields.
func TestSaveLoginKnowledgeHasNoCustomerSecrets(t *testing.T) {
	s := testService(t)
	ctx := context.Background()

	// The profile carries fake customer secrets in its free-text fields; the
	// knowledge entry must not echo any of them.
	const ssid, wifiPass, modemIP = "WifiPelangganRahasia", "superSecret123", "10.11.12.13"
	prof := &store.ModemProfile{
		Name: "ZTE F660", Vendor: "zte", Username: "admin", Password: "admin",
		Scheme: "http", LoginPath: "/", UserSelector: "#Frm_Username", WiFiPath: "/wlan.html",
		Hint:  "SSID " + ssid + " password " + wifiPass,
		Notes: "modem di " + modemIP,
	}

	s.saveLoginKnowledge(ctx, prof, "ZTEGC0FF1234", true)

	list, err := s.DB.ListKnowledge(ctx, store.KnowledgeFilter{})
	if err != nil {
		t.Fatal(err)
	}
	if len(list) != 1 {
		t.Fatalf("entri pengetahuan = %d, mau 1", len(list))
	}
	k := list[0]
	if k.Kind != store.KnowledgePattern || k.Status != store.KnowledgeDraft {
		t.Errorf("kind/status = %s/%s", k.Kind, k.Status)
	}
	if !strings.Contains(strings.ToLower(k.Body), "zte") {
		t.Errorf("body tidak menyebut merek: %q", k.Body)
	}
	if !strings.Contains(k.Body, "#Frm_Username") {
		t.Errorf("body tidak menyebut selektor form: %q", k.Body)
	}
	for _, secret := range []string{ssid, wifiPass, modemIP} {
		if strings.Contains(k.Body, secret) {
			t.Fatalf("RAHASIA PELANGGAN BOCOR ke pengetahuan (%q): %q", secret, k.Body)
		}
	}
	if !strings.Contains(k.Body, "<ip-modem>") {
		t.Errorf("IP asli harus diganti placeholder: %q", k.Body)
	}

	// A second successful login of the same brand bumps the existing row, not a
	// second entry.
	s.saveLoginKnowledge(ctx, prof, "ZTEGC0FF1234", true)
	list2, err := s.DB.ListKnowledge(ctx, store.KnowledgeFilter{})
	if err != nil {
		t.Fatal(err)
	}
	if len(list2) != 1 {
		t.Fatalf("login kedua membuat %d entri, mau tetap 1 (dedup)", len(list2))
	}
}
