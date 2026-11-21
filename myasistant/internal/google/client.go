// Package google menghubungkan asisten ke Google Calendar dan Google Sheets.
//
// Ditulis dengan pustaka standar saja, tanpa google.golang.org/api. Bukan
// karena pustaka resminya buruk, tapi karena yang dibutuhkan di sini cuma
// empat panggilan REST dan satu cara menandatangani JWT — sementara pustaka
// resminya membawa puluhan paket turunan ke dalam biner yang dideploy ke VPS
// kecil. Repo ini memang bergaya begitu: yang kecil ditulis sendiri.
//
// Autentikasinya SERVICE ACCOUNT, bukan OAuth pengguna. Alasannya operasional:
// OAuth pengguna butuh browser, layar persetujuan, dan refresh token yang bisa
// dicabut tanpa ada yang tahu sampai bot diam-diam berhenti bekerja. Service
// account hanya butuh satu berkas JSON, dan kalender atau spreadsheet-nya
// di-share ke alamat email robotnya seperti membagikan ke rekan kerja.
package google

import (
	"bytes"
	"context"
	"crypto"
	"crypto/rand"
	"crypto/rsa"
	"crypto/sha256"
	"crypto/x509"
	"encoding/base64"
	"encoding/json"
	"encoding/pem"
	"errors"
	"fmt"
	"io"
	"net/http"
	"net/url"
	"strings"
	"sync"
	"time"
)

const (
	// ScopeCalendar dan ScopeSheets diminta sekaligus dalam satu token. Dua
	// token terpisah berarti dua kali tukar-menukar untuk hal yang selalu
	// dipakai bersamaan oleh pemilik yang sama.
	ScopeCalendar = "https://www.googleapis.com/auth/calendar"
	ScopeSheets   = "https://www.googleapis.com/auth/spreadsheets"

	// tokenLifetime adalah umur JWT yang kita tanda tangani. Google menerima
	// paling lama satu jam.
	tokenLifetime = time.Hour

	// tokenEarly adalah jarak aman sebelum kedaluwarsa. Token yang dipakai
	// pada detik terakhir akan ditolak oleh server yang jamnya sedikit maju.
	tokenEarly = 2 * time.Minute

	// maxBody membatasi jawaban yang dibaca. Satu kalender yang penuh bisa
	// mengembalikan daftar yang panjang, dan tidak ada gunanya menahan
	// megabyte di memori untuk sesuatu yang akan dipotong juga.
	maxBody = 2 << 20

	defaultTimeout = 20 * time.Second
)

// Credentials adalah isi berkas JSON service account yang kita perlukan.
type Credentials struct {
	ClientEmail string
	TokenURI    string
	key         *rsa.PrivateKey
}

// Email adalah alamat yang harus diberi akses ke kalender atau spreadsheet.
// Dipakai halaman pengaturan untuk memberi tahu pemilik apa yang harus
// di-share, karena itu satu-satunya langkah yang tidak bisa dikerjakan dari
// dalam aplikasi ini.
func (c *Credentials) Email() string {
	if c == nil {
		return ""
	}
	return c.ClientEmail
}

// ParseCredentials membaca berkas JSON service account.
//
// Galatnya sengaja menyebut APA yang kurang. Pemilik yang menempelkan berkas
// yang salah (OAuth client, bukan service account) akan melihat "bukan berkas
// service account", bukan "gagal memuat" yang tidak bisa ditindaklanjuti.
func ParseCredentials(raw []byte) (*Credentials, error) {
	var f struct {
		Type        string `json:"type"`
		ClientEmail string `json:"client_email"`
		PrivateKey  string `json:"private_key"`
		TokenURI    string `json:"token_uri"`
	}
	if err := json.Unmarshal(bytes.TrimSpace(raw), &f); err != nil {
		return nil, errors.New("berkas kredensial bukan JSON yang sah")
	}
	if f.Type != "" && f.Type != "service_account" {
		return nil, fmt.Errorf("berkas ini bertipe %q, bukan berkas service account", f.Type)
	}
	if strings.TrimSpace(f.ClientEmail) == "" {
		return nil, errors.New("berkas kredensial tidak memuat client_email")
	}
	if strings.TrimSpace(f.PrivateKey) == "" {
		return nil, errors.New("berkas kredensial tidak memuat private_key")
	}
	key, err := parseKey(f.PrivateKey)
	if err != nil {
		return nil, err
	}
	uri := strings.TrimSpace(f.TokenURI)
	if uri == "" {
		uri = "https://oauth2.googleapis.com/token"
	}
	return &Credentials{ClientEmail: strings.TrimSpace(f.ClientEmail), TokenURI: uri, key: key}, nil
}

func parseKey(pemText string) (*rsa.PrivateKey, error) {
	block, _ := pem.Decode([]byte(pemText))
	if block == nil {
		return nil, errors.New("private_key bukan blok PEM yang sah")
	}
	// Google menerbitkan PKCS#8; PKCS#1 tetap diterima karena berkas lama dan
	// kunci yang dibuat ulang dengan openssl bisa berbentuk itu.
	if k, err := x509.ParsePKCS8PrivateKey(block.Bytes); err == nil {
		rk, ok := k.(*rsa.PrivateKey)
		if !ok {
			return nil, errors.New("private_key bukan kunci RSA")
		}
		return rk, nil
	}
	rk, err := x509.ParsePKCS1PrivateKey(block.Bytes)
	if err != nil {
		return nil, errors.New("private_key tidak bisa dibaca")
	}
	return rk, nil
}

// Client memanggil Google atas nama service account.
//
// Base URL-nya bisa diganti supaya uji bisa mengarahkannya ke server palsu.
// Tidak ada uji di repo ini yang boleh menyentuh jaringan sungguhan: uji yang
// butuh internet adalah uji yang akan merah di laptop orang lain.
type Client struct {
	creds *Credentials
	http  *http.Client
	now   func() time.Time

	CalendarBase string
	SheetsBase   string

	mu      sync.Mutex
	token   string
	expires time.Time
}

// New membuat klien dari kredensial yang sudah dibaca.
func New(creds *Credentials) *Client {
	return &Client{
		creds:        creds,
		http:         &http.Client{Timeout: defaultTimeout},
		now:          time.Now,
		CalendarBase: "https://www.googleapis.com/calendar/v3",
		SheetsBase:   "https://sheets.googleapis.com/v4",
	}
}

// accessToken mengembalikan token yang masih berlaku, menukarnya bila perlu.
func (c *Client) accessToken(ctx context.Context) (string, error) {
	c.mu.Lock()
	defer c.mu.Unlock()
	if c.token != "" && c.now().Add(tokenEarly).Before(c.expires) {
		return c.token, nil
	}
	assertion, err := c.signedJWT()
	if err != nil {
		return "", err
	}
	form := url.Values{
		"grant_type": {"urn:ietf:params:oauth:grant-type:jwt-bearer"},
		"assertion":  {assertion},
	}
	req, err := http.NewRequestWithContext(ctx, http.MethodPost, c.creds.TokenURI,
		strings.NewReader(form.Encode()))
	if err != nil {
		return "", err
	}
	req.Header.Set("Content-Type", "application/x-www-form-urlencoded")
	res, err := c.http.Do(req)
	if err != nil {
		return "", fmt.Errorf("google: gagal menukar token: %w", err)
	}
	defer res.Body.Close()
	body, _ := io.ReadAll(io.LimitReader(res.Body, maxBody))
	if res.StatusCode != http.StatusOK {
		return "", fmt.Errorf("google: penukaran token ditolak (%d): %s", res.StatusCode, pesanGalat(body))
	}
	var out struct {
		AccessToken string `json:"access_token"`
		ExpiresIn   int    `json:"expires_in"`
	}
	if err := json.Unmarshal(body, &out); err != nil || strings.TrimSpace(out.AccessToken) == "" {
		return "", errors.New("google: jawaban token tidak bisa dibaca")
	}
	if out.ExpiresIn <= 0 {
		out.ExpiresIn = int(tokenLifetime / time.Second)
	}
	c.token = out.AccessToken
	c.expires = c.now().Add(time.Duration(out.ExpiresIn) * time.Second)
	return c.token, nil
}

// signedJWT menyusun dan menandatangani assertion RS256.
func (c *Client) signedJWT() (string, error) {
	if c.creds == nil || c.creds.key == nil {
		return "", errors.New("google: kredensial belum diisi")
	}
	now := c.now()
	header := map[string]string{"alg": "RS256", "typ": "JWT"}
	claims := map[string]any{
		"iss":   c.creds.ClientEmail,
		"scope": ScopeCalendar + " " + ScopeSheets,
		"aud":   c.creds.TokenURI,
		"iat":   now.Unix(),
		"exp":   now.Add(tokenLifetime).Unix(),
	}
	h, err := json.Marshal(header)
	if err != nil {
		return "", err
	}
	p, err := json.Marshal(claims)
	if err != nil {
		return "", err
	}
	unsigned := b64(h) + "." + b64(p)
	sum := sha256.Sum256([]byte(unsigned))
	sig, err := rsa.SignPKCS1v15(rand.Reader, c.creds.key, crypto.SHA256, sum[:])
	if err != nil {
		return "", fmt.Errorf("google: gagal menandatangani token: %w", err)
	}
	return unsigned + "." + b64(sig), nil
}

func b64(b []byte) string { return base64.RawURLEncoding.EncodeToString(b) }

// do menjalankan satu panggilan API dan membaca jawabannya.
func (c *Client) do(ctx context.Context, method, endpoint string, body any, out any) error {
	tok, err := c.accessToken(ctx)
	if err != nil {
		return err
	}
	var rdr io.Reader
	if body != nil {
		raw, err := json.Marshal(body)
		if err != nil {
			return err
		}
		rdr = bytes.NewReader(raw)
	}
	req, err := http.NewRequestWithContext(ctx, method, endpoint, rdr)
	if err != nil {
		return err
	}
	req.Header.Set("Authorization", "Bearer "+tok)
	if body != nil {
		req.Header.Set("Content-Type", "application/json")
	}
	res, err := c.http.Do(req)
	if err != nil {
		return fmt.Errorf("google: panggilan gagal: %w", err)
	}
	defer res.Body.Close()
	raw, _ := io.ReadAll(io.LimitReader(res.Body, maxBody))
	if res.StatusCode < 200 || res.StatusCode > 299 {
		return &APIError{Status: res.StatusCode, Message: pesanGalat(raw)}
	}
	if out == nil {
		return nil
	}
	if err := json.Unmarshal(raw, out); err != nil {
		return errors.New("google: jawaban tidak bisa dibaca")
	}
	return nil
}

// APIError membawa status HTTP supaya pemanggil bisa membedakan "belum
// di-share" (403/404) dari "sedang rusak" (5xx) — dua hal yang butuh kalimat
// sangat berbeda di layar pemilik.
type APIError struct {
	Status  int
	Message string
}

func (e *APIError) Error() string {
	return fmt.Sprintf("google: ditolak (%d): %s", e.Status, e.Message)
}

// Ditolak melaporkan apakah galat ini soal izin, bukan soal kerusakan.
func Ditolak(err error) bool {
	var ae *APIError
	if errors.As(err, &ae) {
		return ae.Status == http.StatusForbidden || ae.Status == http.StatusNotFound
	}
	return false
}

// pesanGalat menarik kalimat yang berguna dari badan galat Google, dan jatuh
// ke potongan mentah kalau bentuknya tidak dikenal.
func pesanGalat(raw []byte) string {
	// Dua bentuk, dan keduanya memakai kunci "error": endpoint token menjawab
	// dengan string ("invalid_grant"), API menjawab dengan objek
	// ({"message": …}). Dua medan Go dengan tag JSON yang sama akan
	// saling membatalkan dan menghasilkan dua-duanya kosong, jadi kuncinya
	// dibaca mentah dulu lalu dicoba sebagai objek, baru sebagai string.
	var out struct {
		Error            json.RawMessage `json:"error"`
		ErrorDescription string          `json:"error_description"`
	}
	_ = json.Unmarshal(raw, &out)
	if len(out.Error) > 0 {
		var obj struct {
			Message string `json:"message"`
		}
		if json.Unmarshal(out.Error, &obj) == nil && strings.TrimSpace(obj.Message) != "" {
			return potong(strings.TrimSpace(obj.Message), 300)
		}
		var teks string
		if json.Unmarshal(out.Error, &teks) == nil && strings.TrimSpace(teks) != "" {
			if d := strings.TrimSpace(out.ErrorDescription); d != "" {
				return potong(strings.TrimSpace(teks)+": "+d, 300)
			}
			return potong(strings.TrimSpace(teks), 300)
		}
	}
	if d := strings.TrimSpace(out.ErrorDescription); d != "" {
		return potong(d, 300)
	}
	return potong(strings.TrimSpace(string(raw)), 300)
}

func potong(s string, n int) string {
	r := []rune(s)
	if len(r) <= n {
		return s
	}
	return string(r[:n]) + "…"
}
