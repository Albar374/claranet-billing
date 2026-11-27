package httpapi

import (
	"bytes"
	"encoding/json"
	"errors"
	"fmt"
	"io"
	"net/http"
	"strconv"
	"strings"

	"github.com/go-chi/chi/v5"

	"github.com/ragil/myasistant/internal/store"
	"github.com/ragil/myasistant/internal/wa"
)

// maxBodyBytes caps every decoded JSON request body.
const maxBodyBytes = 1 << 20 // 1 MiB

// PageData is the value every HTML template is executed with.
type PageData struct {
	Title   string
	Page    string
	Brand   string
	Version string
	User    *store.User
	Flash   string
	Error   string
	Data    map[string]any
}

// errorBody is the single shape of every JSON error response.
type errorBody struct {
	Error string `json:"error"`
}

// writeJSON encodes v as JSON with the given status code. Encoding failures are
// logged by the caller's recover middleware rather than producing a half body,
// because the payload is buffered first.
func writeJSON(w http.ResponseWriter, status int, v any) {
	var buf bytes.Buffer
	enc := json.NewEncoder(&buf)
	enc.SetEscapeHTML(true)
	if err := enc.Encode(v); err != nil {
		w.Header().Set("Content-Type", "application/json; charset=utf-8")
		w.WriteHeader(http.StatusInternalServerError)
		_, _ = w.Write([]byte(`{"error":"gagal menyusun respons"}`))
		return
	}
	w.Header().Set("Content-Type", "application/json; charset=utf-8")
	w.WriteHeader(status)
	_, _ = w.Write(buf.Bytes())
}

// writeErr sends a JSON error document.
func writeErr(w http.ResponseWriter, status int, msg string) {
	writeJSON(w, status, errorBody{Error: msg})
}

// decode reads a JSON request body into v. The body is capped at 1 MiB and
// unknown fields are rejected. An empty body is not an error: v simply keeps
// its zero value, which lets optional-body endpoints share this helper.
func decode(r *http.Request, v any) error {
	if r.Body == nil {
		return nil
	}
	dec := json.NewDecoder(io.LimitReader(r.Body, maxBodyBytes))
	dec.DisallowUnknownFields()
	if err := dec.Decode(v); err != nil {
		if errors.Is(err, io.EOF) {
			return nil
		}
		return err
	}
	return nil
}

// decodeBody decodes and, on failure, already wrote an Indonesian 400 for the
// caller. It reports whether decoding succeeded.
func decodeBody(w http.ResponseWriter, r *http.Request, v any) bool {
	if err := decode(r, v); err != nil {
		writeErr(w, http.StatusBadRequest, "format JSON tidak valid: "+err.Error())
		return false
	}
	return true
}

// fail maps a store or collaborator error onto a JSON status code.
func (s *Server) fail(w http.ResponseWriter, r *http.Request, err error, msg string) {
	switch {
	case errors.Is(err, store.ErrNotFound):
		writeErr(w, http.StatusNotFound, "data tidak ditemukan")
	case errors.Is(err, store.ErrDuplicate):
		writeErr(w, http.StatusConflict, "data sudah ada")
	case errors.Is(err, wa.ErrAppChannel):
		writeErr(w, http.StatusConflict, wa.ErrAppChannel.Error())
	case errors.Is(err, wa.ErrNotConnected):
		// Not a server fault: the operator just has to pair or reconnect first.
		writeErr(w, http.StatusConflict, "perangkat belum terhubung, hubungkan dulu di menu Perangkat")
	default:
		s.log.Error("httpapi: "+msg, "err", err, "path", r.URL.Path)
		writeErr(w, http.StatusInternalServerError, msg)
	}
}

// wantsJSON reports whether a request should get a JSON error rather than an
// HTML error page.
func wantsJSON(r *http.Request) bool {
	if strings.HasPrefix(r.URL.Path, "/api/") || r.URL.Path == "/api" {
		return true
	}
	if strings.Contains(r.Header.Get("Accept"), "application/json") {
		return true
	}
	return r.Header.Get("X-Requested-With") == "fetch"
}

// brand resolves the display name of the installation.
func (s *Server) brand(r *http.Request) string {
	brand := s.db.GetSetting(r.Context(), "app.brand", "")
	if strings.TrimSpace(brand) == "" {
		brand = s.cfg.AppName
	}
	if strings.TrimSpace(brand) == "" {
		brand = "MyAsistant"
	}
	return brand
}

// render executes one page template into a buffer and only then writes it, so a
// template error never leaves a half-rendered page on the wire.
func (s *Server) render(w http.ResponseWriter, r *http.Request, status int, pd PageData) {
	tpl, ok := s.tpl[pd.Page]
	if !ok {
		s.log.Error("httpapi: template halaman tidak terdaftar", "page", pd.Page)
		http.Error(w, "template halaman tidak tersedia", http.StatusInternalServerError)
		return
	}
	if pd.Brand == "" {
		pd.Brand = s.brand(r)
	}
	pd.Version = s.version
	if pd.Data == nil {
		pd.Data = map[string]any{}
	}

	var buf bytes.Buffer
	if err := tpl.ExecuteTemplate(&buf, "layout", pd); err != nil {
		s.log.Error("httpapi: gagal render halaman", "page", pd.Page, "err", err)
		if pd.Page == "error" {
			http.Error(w, "terjadi kesalahan saat menampilkan halaman", http.StatusInternalServerError)
			return
		}
		s.renderErrorPage(w, r, http.StatusInternalServerError, "Terjadi kesalahan saat menampilkan halaman.")
		return
	}
	w.Header().Set("Content-Type", "text/html; charset=utf-8")
	w.WriteHeader(status)
	_, _ = w.Write(buf.Bytes())
}

// renderPage renders an authenticated page with the signed-in user attached.
func (s *Server) renderPage(w http.ResponseWriter, r *http.Request, page, title string, data map[string]any) {
	s.render(w, r, http.StatusOK, PageData{
		Title: title,
		Page:  page,
		User:  userFrom(r.Context()),
		Flash: r.URL.Query().Get("flash"),
		Data:  data,
	})
}

// renderErrorPage renders the shared error page with an Indonesian message.
func (s *Server) renderErrorPage(w http.ResponseWriter, r *http.Request, status int, msg string) {
	s.render(w, r, status, PageData{
		Title: fmt.Sprintf("Kesalahan %d", status),
		Page:  "error",
		User:  userFrom(r.Context()),
		Error: msg,
		Data: map[string]any{
			"status":  status,
			"message": msg,
		},
	})
}

// idParam reads a numeric {id} path parameter.
func idParam(r *http.Request) (int64, error) {
	raw := chi.URLParam(r, "id")
	id, err := strconv.ParseInt(strings.TrimSpace(raw), 10, 64)
	if err != nil || id <= 0 {
		return 0, fmt.Errorf("id tidak valid")
	}
	return id, nil
}

// intQuery reads a bounded integer query parameter.
func intQuery(r *http.Request, name string, def, min, max int) int {
	raw := strings.TrimSpace(r.URL.Query().Get(name))
	if raw == "" {
		return def
	}
	v, err := strconv.Atoi(raw)
	if err != nil {
		return def
	}
	if v < min {
		return min
	}
	if v > max {
		return max
	}
	return v
}

// boolQuery reads a loose boolean query parameter ("1", "true", "yes", "on").
func boolQuery(r *http.Request, name string) bool {
	raw := strings.ToLower(strings.TrimSpace(r.URL.Query().Get(name)))
	switch raw {
	case "1", "true", "yes", "on":
		return true
	}
	return false
}

// strOr returns the trimmed pointer value, or the fallback when nil.
func strOr(p *string, fallback string) string {
	if p == nil {
		return fallback
	}
	return strings.TrimSpace(*p)
}

// boolOr returns the pointer value, or the fallback when nil.
func boolOr(p *bool, fallback bool) bool {
	if p == nil {
		return fallback
	}
	return *p
}

// intOr returns the pointer value, or the fallback when nil.
func intOr(p *int, fallback int) int {
	if p == nil {
		return fallback
	}
	return *p
}

// floatOr returns the pointer value, or the fallback when nil.
func floatOr(p *float64, fallback float64) float64 {
	if p == nil {
		return fallback
	}
	return *p
}
