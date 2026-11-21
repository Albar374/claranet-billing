package config

import "testing"

// TestSecureCookiesEscapeHatch guards an internal LAN deployment: a browser
// refuses to store a Secure cookie over plain HTTP, so a production build
// reached at http://10.x.x.x would silently reject every login. SECURE_COOKIE
// must be able to turn the flag off without lying about the environment.
func TestSecureCookiesEscapeHatch(t *testing.T) {
	prod := &Config{Env: "production"}
	if !prod.SecureCookies() {
		t.Fatal("produksi seharusnya memakai cookie Secure secara bawaan")
	}

	t.Setenv("SECURE_COOKIE", "false")
	if prod.SecureCookies() {
		t.Fatal("SECURE_COOKIE=false seharusnya mematikan flag Secure")
	}
	if !prod.IsProduction() {
		t.Fatal("mematikan cookie Secure tidak boleh mengubah label lingkungan")
	}

	t.Setenv("SECURE_COOKIE", "true")
	dev := &Config{Env: "development"}
	if !dev.SecureCookies() {
		t.Fatal("SECURE_COOKIE=true seharusnya menyalakan flag Secure di luar produksi")
	}
}
