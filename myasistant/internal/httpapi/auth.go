package httpapi

import (
	"errors"
	"net/http"
	"net/mail"
	"strings"
	"time"

	"github.com/ragil/myasistant/internal/store"
)

// dummyHash is compared against when the username does not exist so a failed
// sign-in costs the same time whether or not the account is real.
const dummyHash = "$2a$10$N9qo8uLOickgx2ZMRZoMyeIjZAgcfl7p92ldGxad68LJZdL17lhWy"

// maxLoginBody caps the login form body.
const maxLoginBody = 64 << 10

// handleLoginPage renders the sign-in form, or bounces an already signed-in
// visitor to the dashboard.
func (s *Server) handleLoginPage(w http.ResponseWriter, r *http.Request) {
	if u, _ := s.resolveSession(r); u != nil {
		http.Redirect(w, r, "/", http.StatusSeeOther)
		return
	}
	s.renderLogin(w, r, http.StatusOK, "", safeNext(r.URL.Query().Get("next")))
}

// renderLogin draws the login page with an optional Indonesian error.
func (s *Server) renderLogin(w http.ResponseWriter, r *http.Request, status int, errMsg, next string) {
	s.render(w, r, status, PageData{
		Title: "Masuk",
		Page:  "login",
		Error: errMsg,
		Data: map[string]any{
			"next":     next,
			"username": strings.TrimSpace(r.FormValue("username")),
		},
	})
}

// handleLoginSubmit verifies the credentials, throttles brute force attempts
// and issues the session cookie.
func (s *Server) handleLoginSubmit(w http.ResponseWriter, r *http.Request) {
	r.Body = http.MaxBytesReader(w, r.Body, maxLoginBody)
	if err := r.ParseForm(); err != nil {
		s.renderLogin(w, r, http.StatusBadRequest, "Formulir tidak dapat dibaca.", "/")
		return
	}
	username := strings.ToLower(strings.TrimSpace(r.PostFormValue("username")))
	password := r.PostFormValue("password")
	next := safeNext(r.PostFormValue("next"))
	ip := clientIP(r)
	key := loginKey(ip, username)

	if username == "" || password == "" {
		s.renderLogin(w, r, http.StatusBadRequest, "Nama pengguna dan kata sandi wajib diisi.", next)
		return
	}

	if ok, wait := s.logins.Allowed(key); !ok {
		mins := int(wait.Minutes()) + 1
		s.db.Log(r.Context(), username, "auth.throttled", ip)
		s.renderLogin(w, r, http.StatusTooManyRequests,
			"Terlalu banyak percobaan masuk. Coba lagi dalam "+itoa(mins)+" menit.", next)
		return
	}

	user, err := s.db.UserByUsername(r.Context(), username)
	if err != nil && !errors.Is(err, store.ErrNotFound) {
		s.log.Error("httpapi: gagal mencari pengguna", "err", err)
		s.renderLogin(w, r, http.StatusInternalServerError, "Terjadi kesalahan internal. Coba lagi.", next)
		return
	}

	// Always spend the bcrypt time, even for unknown accounts.
	hash := dummyHash
	if user != nil {
		hash = user.Password
	}
	okPassword := store.CheckPassword(hash, password)

	if user == nil || !okPassword || !user.IsActive {
		s.logins.Fail(key)
		s.db.Log(r.Context(), username, "auth.failed", ip)
		s.renderLogin(w, r, http.StatusUnauthorized, "Nama pengguna atau kata sandi salah.", next)
		return
	}

	sess, err := s.db.CreateSession(r.Context(), user.ID, sessionTTL, r.UserAgent(), ip)
	if err != nil {
		s.log.Error("httpapi: gagal membuat sesi", "err", err)
		s.renderLogin(w, r, http.StatusInternalServerError, "Gagal membuat sesi. Coba lagi.", next)
		return
	}

	s.logins.Reset(key)
	if err := s.db.TouchLogin(r.Context(), user.ID); err != nil {
		s.log.Warn("httpapi: gagal mencatat waktu login", "err", err)
	}
	s.db.Log(r.Context(), user.Username, "auth.login", ip)
	s.setSessionCookie(w, sess.ID, sessionTTL)
	http.Redirect(w, r, next, http.StatusSeeOther)
}

// handleLogout destroys the session and clears the cookie.
func (s *Server) handleLogout(w http.ResponseWriter, r *http.Request) {
	if c, err := r.Cookie(sessionCookie); err == nil && c.Value != "" {
		if u, _ := s.resolveSession(r); u != nil {
			s.db.Log(r.Context(), u.Username, "auth.logout", clientIP(r))
		}
		if err := s.db.DeleteSession(r.Context(), c.Value); err != nil {
			s.log.Warn("httpapi: gagal menghapus sesi", "err", err)
		}
	}
	s.setSessionCookie(w, "", -time.Hour)
	http.Redirect(w, r, "/login", http.StatusSeeOther)
}

// setSessionCookie writes (or clears, with a negative ttl) the session cookie.
func (s *Server) setSessionCookie(w http.ResponseWriter, value string, ttl time.Duration) {
	c := &http.Cookie{
		Name:     sessionCookie,
		Value:    value,
		Path:     "/",
		HttpOnly: true,
		SameSite: http.SameSiteLaxMode,
		Secure:   s.cfg.SecureCookies(),
	}
	if ttl > 0 {
		c.Expires = time.Now().Add(ttl)
		c.MaxAge = int(ttl.Seconds())
	} else {
		c.Expires = time.Unix(0, 0)
		c.MaxAge = -1
	}
	http.SetCookie(w, c)
}

// safeNext keeps post-login redirects on this site.
func safeNext(next string) string {
	next = strings.TrimSpace(next)
	if next == "" || !strings.HasPrefix(next, "/") {
		return "/"
	}
	if strings.HasPrefix(next, "//") || strings.HasPrefix(next, "/\\") {
		return "/"
	}
	return next
}

// profileRequest is the body of POST /api/profile.
type profileRequest struct {
	DisplayName *string `json:"display_name"`
	Email       *string `json:"email"`
	Password    string  `json:"password"`
	Current     string  `json:"current_password"`
}

// apiUpdateProfile lets the signed-in user edit their own account.
func (s *Server) apiUpdateProfile(w http.ResponseWriter, r *http.Request) {
	user := userFrom(r.Context())
	if user == nil {
		writeErr(w, http.StatusUnauthorized, "sesi tidak valid")
		return
	}
	var req profileRequest
	if !decodeBody(w, r, &req) {
		return
	}

	fresh, err := s.db.UserByID(r.Context(), user.ID)
	if err != nil {
		s.fail(w, r, err, "gagal memuat profil")
		return
	}

	if req.DisplayName != nil {
		name := strings.TrimSpace(*req.DisplayName)
		if name == "" {
			writeErr(w, http.StatusBadRequest, "nama tampilan wajib diisi")
			return
		}
		fresh.DisplayName = name
	}
	if req.Email != nil {
		email := strings.TrimSpace(*req.Email)
		if email != "" {
			if _, err := mail.ParseAddress(email); err != nil {
				writeErr(w, http.StatusBadRequest, "alamat email tidak valid")
				return
			}
		}
		fresh.Email = email
	}

	newPassword := strings.TrimSpace(req.Password)
	if newPassword != "" {
		if len(newPassword) < 8 {
			writeErr(w, http.StatusBadRequest, "kata sandi baru minimal 8 karakter")
			return
		}
		if !store.CheckPassword(fresh.Password, req.Current) {
			writeErr(w, http.StatusForbidden, "kata sandi saat ini salah")
			return
		}
	}

	if err := s.db.UpdateUser(r.Context(), fresh, newPassword); err != nil {
		s.fail(w, r, err, "gagal menyimpan profil")
		return
	}
	s.db.Log(r.Context(), fresh.Username, "profile.update", clientIP(r))

	updated, err := s.db.UserByID(r.Context(), fresh.ID)
	if err != nil {
		s.fail(w, r, err, "gagal memuat profil")
		return
	}
	writeJSON(w, http.StatusOK, updated)
}

// itoa is a tiny local helper so error strings stay allocation-cheap.
func itoa(n int) string {
	if n <= 0 {
		return "1"
	}
	var buf [20]byte
	i := len(buf)
	for n > 0 {
		i--
		buf[i] = byte('0' + n%10)
		n /= 10
	}
	return string(buf[i:])
}
