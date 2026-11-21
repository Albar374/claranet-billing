package httpapi

import (
	"bufio"
	"context"
	"errors"
	"fmt"
	"log/slog"
	"net"
	"net/http"
	"net/url"
	"runtime/debug"
	"strings"
	"sync"
	"time"

	"github.com/ragil/myasistant/internal/store"
)

// ctxKey is the private type of every value this package puts on a context.
type ctxKey int

const (
	ctxUser ctxKey = iota
	ctxSessionID
	ctxAPIKey
)

// userFrom returns the signed-in dashboard user, or nil when the request is
// unauthenticated.
func userFrom(ctx context.Context) *store.User {
	u, _ := ctx.Value(ctxUser).(*store.User)
	return u
}

// sessionIDFrom returns the session cookie value attached to the request.
func sessionIDFrom(ctx context.Context) string {
	id, _ := ctx.Value(ctxSessionID).(string)
	return id
}

// apiKeyFrom returns the gateway API key that authenticated the request.
func apiKeyFrom(ctx context.Context) *store.APIKey {
	k, _ := ctx.Value(ctxAPIKey).(*store.APIKey)
	return k
}

// responseRecorder captures the status code while staying transparent for
// websocket hijacking and streaming.
type responseRecorder struct {
	http.ResponseWriter
	status int
	bytes  int
	wrote  bool
}

func (w *responseRecorder) WriteHeader(code int) {
	if !w.wrote {
		w.status = code
		w.wrote = true
	}
	w.ResponseWriter.WriteHeader(code)
}

func (w *responseRecorder) Write(b []byte) (int, error) {
	if !w.wrote {
		w.status = http.StatusOK
		w.wrote = true
	}
	n, err := w.ResponseWriter.Write(b)
	w.bytes += n
	return n, err
}

// Hijack lets the websocket upgrader take over the connection.
func (w *responseRecorder) Hijack() (net.Conn, *bufio.ReadWriter, error) {
	h, ok := w.ResponseWriter.(http.Hijacker)
	if !ok {
		return nil, nil, errors.New("httpapi: koneksi tidak mendukung hijack")
	}
	w.wrote = true
	return h.Hijack()
}

// Flush forwards streaming flushes.
func (w *responseRecorder) Flush() {
	if f, ok := w.ResponseWriter.(http.Flusher); ok {
		f.Flush()
	}
}

// Unwrap exposes the original writer to http.ResponseController.
func (w *responseRecorder) Unwrap() http.ResponseWriter { return w.ResponseWriter }

// requestLogger emits one structured slog line per request.
func (s *Server) requestLogger(next http.Handler) http.Handler {
	return http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		start := time.Now()
		rec := &responseRecorder{ResponseWriter: w, status: http.StatusOK}
		next.ServeHTTP(rec, r)

		actor := "-"
		if u := userFrom(r.Context()); u != nil {
			actor = u.Username
		} else if k := apiKeyFrom(r.Context()); k != nil {
			actor = "apikey:" + k.Name
		}
		level := slogLevelFor(rec.status)
		s.log.Log(r.Context(), level, "http",
			"method", r.Method,
			"path", r.URL.Path,
			"status", rec.status,
			"duration_ms", time.Since(start).Milliseconds(),
			"user", actor,
			"ip", clientIP(r),
		)
	})
}

// recoverer turns a panic into a 500 instead of killing the connection.
func (s *Server) recoverer(next http.Handler) http.Handler {
	return http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		defer func() {
			rec := recover()
			if rec == nil {
				return
			}
			if err, ok := rec.(error); ok && errors.Is(err, http.ErrAbortHandler) {
				panic(rec) // let net/http handle the deliberate abort
			}
			s.log.Error("httpapi: panic saat menangani permintaan",
				"path", r.URL.Path,
				"method", r.Method,
				"panic", fmt.Sprintf("%v", rec),
				"stack", string(debug.Stack()),
			)
			if wantsJSON(r) {
				writeErr(w, http.StatusInternalServerError, "terjadi kesalahan internal")
				return
			}
			s.renderErrorPage(w, r, http.StatusInternalServerError, "Terjadi kesalahan internal pada server.")
		}()
		next.ServeHTTP(w, r)
	})
}

// noStore stops browsers and proxies from caching dynamic responses.
func (s *Server) noStore(next http.Handler) http.Handler {
	return http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		h := w.Header()
		h.Set("Cache-Control", "no-store, no-cache, must-revalidate, private")
		h.Set("Pragma", "no-cache")
		h.Set("X-Content-Type-Options", "nosniff")
		h.Set("X-Frame-Options", "DENY")
		h.Set("Referrer-Policy", "same-origin")
		next.ServeHTTP(w, r)
	})
}

// resolveSession loads the user behind the session cookie, if any.
func (s *Server) resolveSession(r *http.Request) (*store.User, string) {
	c, err := r.Cookie(sessionCookie)
	if err != nil || c.Value == "" {
		return nil, ""
	}
	u, err := s.db.UserBySession(r.Context(), c.Value)
	if err != nil {
		if !errors.Is(err, store.ErrNotFound) {
			s.log.Warn("httpapi: gagal membaca sesi", "err", err)
		}
		return nil, c.Value
	}
	return u, c.Value
}

// withUser attaches the resolved session to the request context.
func withUser(r *http.Request, u *store.User, sid string) *http.Request {
	ctx := context.WithValue(r.Context(), ctxUser, u)
	ctx = context.WithValue(ctx, ctxSessionID, sid)
	return r.WithContext(ctx)
}

// sessionPage guards HTML pages: anonymous visitors go to the login page with a
// `next` parameter so they come back where they wanted to be.
func (s *Server) sessionPage(next http.Handler) http.Handler {
	return http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		u, sid := s.resolveSession(r)
		if u == nil {
			target := r.URL.Path
			if r.URL.RawQuery != "" {
				target += "?" + r.URL.RawQuery
			}
			http.Redirect(w, r, "/login?next="+url.QueryEscape(target), http.StatusSeeOther)
			return
		}
		next.ServeHTTP(w, withUser(r, u, sid))
	})
}

// sessionAPI guards JSON routes: anonymous callers get a 401 document.
func (s *Server) sessionAPI(next http.Handler) http.Handler {
	return http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		u, sid := s.resolveSession(r)
		if u == nil {
			writeErr(w, http.StatusUnauthorized, "sesi tidak valid, silakan masuk kembali")
			return
		}
		next.ServeHTTP(w, withUser(r, u, sid))
	})
}

// requireRoleAPI rejects JSON callers that do not hold the given role.
func (s *Server) requireRoleAPI(role string) func(http.Handler) http.Handler {
	return func(next http.Handler) http.Handler {
		return http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
			u := userFrom(r.Context())
			if u == nil || u.Role != role {
				writeErr(w, http.StatusForbidden, "akses ditolak, butuh peran "+roleLabel(role))
				return
			}
			next.ServeHTTP(w, r)
		})
	}
}

// requireRolePage rejects page visitors that do not hold the given role.
func (s *Server) requireRolePage(role string) func(http.Handler) http.Handler {
	return func(next http.Handler) http.Handler {
		return http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
			u := userFrom(r.Context())
			if u == nil || u.Role != role {
				s.renderErrorPage(w, r, http.StatusForbidden,
					"Halaman ini hanya untuk "+roleLabel(role)+".")
				return
			}
			next.ServeHTTP(w, r)
		})
	}
}

// readOnlyGuard forbids every state-changing API call for viewer accounts.
func (s *Server) readOnlyGuard(next http.Handler) http.Handler {
	return http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		if u := userFrom(r.Context()); u != nil && u.Role == store.RoleViewer && !isSafeMethod(r.Method) {
			writeErr(w, http.StatusForbidden, "akun pemantau hanya dapat membaca data")
			return
		}
		next.ServeHTTP(w, r)
	})
}

// requireFetchHeader is the CSRF guard: every mutating dashboard call has to
// carry the `X-Requested-With: fetch` header that the frontend always sends.
func (s *Server) requireFetchHeader(next http.Handler) http.Handler {
	return http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		if !isSafeMethod(r.Method) && !strings.EqualFold(r.Header.Get("X-Requested-With"), "fetch") {
			writeErr(w, http.StatusForbidden, "permintaan ditolak: header X-Requested-With wajib diisi")
			return
		}
		next.ServeHTTP(w, r)
	})
}

// apiKeyAuth authenticates `/api/v1` callers with `X-API-Key` or a bearer token.
func (s *Server) apiKeyAuth(next http.Handler) http.Handler {
	return http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		raw := strings.TrimSpace(r.Header.Get("X-API-Key"))
		if raw == "" {
			auth := strings.TrimSpace(r.Header.Get("Authorization"))
			if len(auth) > 7 && strings.EqualFold(auth[:7], "bearer ") {
				raw = strings.TrimSpace(auth[7:])
			}
		}
		if raw == "" {
			writeErr(w, http.StatusUnauthorized, "API key wajib diisi")
			return
		}
		key, err := s.db.APIKeyByValue(r.Context(), raw)
		if err != nil || key == nil {
			writeErr(w, http.StatusUnauthorized, "API key tidak valid")
			return
		}
		if !key.Enabled {
			writeErr(w, http.StatusForbidden, "API key dinonaktifkan")
			return
		}
		if err := s.db.TouchAPIKey(r.Context(), key.ID); err != nil {
			s.log.Warn("httpapi: gagal memperbarui last_used_at API key", "err", err, "key_id", key.ID)
		}
		next.ServeHTTP(w, r.WithContext(context.WithValue(r.Context(), ctxAPIKey, key)))
	})
}

// slogLevelFor maps an HTTP status onto a log level.
func slogLevelFor(status int) slog.Level {
	switch {
	case status >= 500:
		return slog.LevelError
	case status >= 400:
		return slog.LevelWarn
	default:
		return slog.LevelInfo
	}
}

// isSafeMethod reports whether a method only reads state.
func isSafeMethod(m string) bool {
	switch m {
	case http.MethodGet, http.MethodHead, http.MethodOptions:
		return true
	}
	return false
}

// roleLabel renders a role in Indonesian for error messages.
func roleLabel(role string) string {
	switch role {
	case store.RoleAdmin:
		return "administrator"
	case store.RoleOperator:
		return "operator"
	case store.RoleViewer:
		return "pemantau"
	}
	return role
}

// clientIP extracts the best-known caller address.
func clientIP(r *http.Request) string {
	if xff := r.Header.Get("X-Forwarded-For"); xff != "" {
		if i := strings.IndexByte(xff, ','); i > 0 {
			return strings.TrimSpace(xff[:i])
		}
		return strings.TrimSpace(xff)
	}
	if xr := strings.TrimSpace(r.Header.Get("X-Real-IP")); xr != "" {
		return xr
	}
	host, _, err := net.SplitHostPort(r.RemoteAddr)
	if err != nil {
		return r.RemoteAddr
	}
	return host
}

// loginLimiter throttles failed sign-in attempts per IP and username.
type loginLimiter struct {
	mu      sync.Mutex
	max     int
	window  time.Duration
	buckets map[string]*loginBucket
}

type loginBucket struct {
	count int
	first time.Time
}

// newLoginLimiter creates a limiter allowing max failures per window.
func newLoginLimiter(max int, window time.Duration) *loginLimiter {
	return &loginLimiter{max: max, window: window, buckets: map[string]*loginBucket{}}
}

// key builds the throttling key for an attempt.
func loginKey(ip, username string) string {
	return ip + "|" + strings.ToLower(strings.TrimSpace(username))
}

// Allowed reports whether another attempt may be made, and how long the caller
// must wait when it may not.
func (l *loginLimiter) Allowed(key string) (bool, time.Duration) {
	l.mu.Lock()
	defer l.mu.Unlock()
	b, ok := l.buckets[key]
	if !ok {
		return true, 0
	}
	if time.Since(b.first) >= l.window {
		delete(l.buckets, key)
		return true, 0
	}
	if b.count >= l.max {
		return false, l.window - time.Since(b.first)
	}
	return true, 0
}

// Fail records one failed attempt.
func (l *loginLimiter) Fail(key string) {
	l.mu.Lock()
	defer l.mu.Unlock()
	l.prune()
	b, ok := l.buckets[key]
	if !ok || time.Since(b.first) >= l.window {
		l.buckets[key] = &loginBucket{count: 1, first: time.Now()}
		return
	}
	b.count++
}

// Reset clears the counter after a successful sign-in.
func (l *loginLimiter) Reset(key string) {
	l.mu.Lock()
	defer l.mu.Unlock()
	delete(l.buckets, key)
}

// prune drops expired buckets; the caller holds the lock.
func (l *loginLimiter) prune() {
	for k, b := range l.buckets {
		if time.Since(b.first) >= l.window {
			delete(l.buckets, k)
		}
	}
}
