package httpapi

import (
	"context"
	"crypto/rand"
	"crypto/rsa"
	"crypto/x509"
	"encoding/json"
	"encoding/pem"
	"net/http"
	"net/http/httptest"
	"strings"
	"testing"
	"time"
)

// kredensialUji membuat berkas service account yang bentuknya sah.
func kredensialUji(t *testing.T) string {
	t.Helper()
	key, err := rsa.GenerateKey(rand.Reader, 1024)
	if err != nil {
		t.Fatal(err)
	}
	der, err := x509.MarshalPKCS8PrivateKey(key)
	if err != nil {
		t.Fatal(err)
	}
	raw, err := json.Marshal(map[string]string{
		"type":         "service_account",
		"client_email": "asisten@uji.iam.gserviceaccount.com",
		"private_key":  string(pem.EncodeToMemory(&pem.Block{Type: "PRIVATE KEY", Bytes: der})),
		"token_uri":    "https://oauth2.googleapis.com/token",
	})
	if err != nil {
		t.Fatal(err)
	}
	return string(raw)
}

// Kredensial Google diperiksa bentuknya saat disimpan, bukan nanti saat alat
// dipanggil. Berkas yang salah tempel harus ketahuan di layar orang yang
// menempelkan, bukan di depan teknisi yang sedang di lapangan.
func TestKredensialGoogleDiperiksaSaatDisimpan(t *testing.T) {
	srv, db := newTestServer(t)
	ts := httptest.NewServer(srv.Handler())
	defer ts.Close()
	sess, err := db.CreateSession(context.Background(), 1, time.Hour, "test", "127.0.0.1")
	if err != nil {
		t.Fatal(err)
	}
	cookie := &http.Cookie{Name: sessionCookie, Value: sess.ID}

	salah := map[string]string{
		"bukan json":    `{"google.credentials":"bukan json"}`,
		"oauth client":  `{"google.credentials":"{\"type\":\"authorized_user\",\"client_email\":\"a@b\",\"private_key\":\"x\"}"}`,
		"tanpa kunci":   `{"google.credentials":"{\"type\":\"service_account\",\"client_email\":\"a@b\"}"}`,
		"saklar ngawur": `{"google.calendar_enabled":"ya"}`,
	}
	for nama, body := range salah {
		if code, resp := apiCall(t, ts, cookie, http.MethodPut, "/api/settings", body); code != http.StatusBadRequest {
			t.Errorf("%s: status = %d (%s), mau 400", nama, code, resp)
		}
	}

	// Yang sah tersimpan, tapi isinya tidak pernah dikirim balik.
	creds := kredensialUji(t)
	body, err := json.Marshal(map[string]string{
		"google.credentials":      creds,
		"google.calendar_id":      "kal-1@group.calendar.google.com",
		"google.calendar_enabled": "true",
	})
	if err != nil {
		t.Fatal(err)
	}
	code, resp := apiCall(t, ts, cookie, http.MethodPut, "/api/settings", string(body))
	if code != http.StatusOK {
		t.Fatalf("PUT = %d (%s)", code, resp)
	}
	if strings.Contains(resp, "PRIVATE KEY") || strings.Contains(resp, "asisten@uji.iam") {
		t.Fatalf("kredensial bocor di respons: %s", resp)
	}
	if !strings.Contains(resp, `"google.credentials_set":true`) {
		t.Errorf("google.credentials_set hilang: %s", resp)
	}

	// Kosong berarti "pertahankan", bukan "hapus" — sama dengan kunci billing.
	if code, resp = apiCall(t, ts, cookie, http.MethodPut, "/api/settings", `{"google.credentials":""}`); code != http.StatusOK {
		t.Fatalf("PUT kredensial kosong = %d (%s)", code, resp)
	}
	if v := db.GetSetting(context.Background(), "google.credentials", ""); v != creds {
		t.Error("kredensial terhapus oleh nilai kosong")
	}

	// GET juga tidak boleh membocorkannya.
	if code, resp = apiCall(t, ts, cookie, http.MethodGet, "/api/settings", ""); code != http.StatusOK {
		t.Fatalf("GET settings = %d", code)
	}
	if strings.Contains(resp, "PRIVATE KEY") {
		t.Errorf("kredensial bocor di GET: %s", resp)
	}
}

// Tes sambungan menolak dengan jelas sebelum menyentuh jaringan kalau
// kredensialnya belum ada.
func TestTesGoogleTanpaKredensial(t *testing.T) {
	srv, db := newTestServer(t)
	ts := httptest.NewServer(srv.Handler())
	defer ts.Close()
	sess, err := db.CreateSession(context.Background(), 1, time.Hour, "test", "127.0.0.1")
	if err != nil {
		t.Fatal(err)
	}
	cookie := &http.Cookie{Name: sessionCookie, Value: sess.ID}

	code, resp := apiCall(t, ts, cookie, http.MethodPost, "/api/settings/google-test", "{}")
	if code != http.StatusServiceUnavailable {
		t.Fatalf("status = %d (%s), mau 503", code, resp)
	}
	if !strings.Contains(resp, "belum diisi") {
		t.Errorf("alasan tidak jelas: %s", resp)
	}
}
