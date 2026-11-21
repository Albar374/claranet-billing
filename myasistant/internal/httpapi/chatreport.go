package httpapi

import (
	"errors"
	"net/http"
	"strings"
	"time"

	"github.com/ragil/myasistant/internal/reportpdf"
	"github.com/ragil/myasistant/internal/store"
)

// The chat report page and its data.

func (s *Server) pageChatReport(w http.ResponseWriter, r *http.Request) {
	s.renderPage(w, r, "chat_report", "Laporan Chat", map[string]any{})
}

// quickRange turns a preset word into a period ending now.
//
// The day presets the page has always had are computed in the browser and
// arrive as from/to dates, which is why they are not here. These three cannot
// be: a date has no clock, so "1 jam terakhir" is not expressible as a pair of
// dates at all. They are resolved on the server, against the dashboard's
// timezone, so the answer does not depend on the clock of the laptop asking.
func quickRange(word string, now time.Time, loc *time.Location) (from, to time.Time, ok bool) {
	n := now.In(loc)
	switch strings.ToLower(strings.TrimSpace(word)) {
	case "1h", "1jam":
		return n.Add(-time.Hour), n, true
	case "12h", "12jam":
		return n.Add(-12 * time.Hour), n, true
	case "today", "hari_ini", "hariini":
		// Midnight to now, not the last 24 hours: "hari ini" is a calendar
		// day, and a report that silently included last night would not match
		// what anybody means by it.
		return time.Date(n.Year(), n.Month(), n.Day(), 0, 0, 0, 0, loc), n, true
	}
	return time.Time{}, time.Time{}, false
}

// subDay reports whether a period is short enough that the dates alone would
// not describe it, so the label has to carry the clock.
func subDay(from, to time.Time) bool { return to.Sub(from) < 24*time.Hour }

// reportRange reads the period: either a quick range (range=1h|12h|today) or
// from/to as YYYY-MM-DD, inclusive, in the dashboard zone. The default is the
// last 30 days.
func (s *Server) reportRange(r *http.Request) (time.Time, time.Time, error) {
	loc := s.db.Location()
	if loc == nil {
		loc = time.Local
	}
	now := time.Now().In(loc)
	// A quick range wins over from/to: the page sends one or the other, and
	// an empty date box must not narrow a "1 jam terakhir" back to a day.
	if raw := strings.TrimSpace(r.URL.Query().Get("range")); raw != "" {
		from, to, ok := quickRange(raw, now, loc)
		if !ok {
			return from, to, errors.New("rentang cepat harus 1h, 12h, atau today")
		}
		return from, to, nil
	}
	to := time.Date(now.Year(), now.Month(), now.Day(), 23, 59, 59, 0, loc)
	from := to.AddDate(0, 0, -30).Truncate(24 * time.Hour)
	from = time.Date(from.Year(), from.Month(), from.Day(), 0, 0, 0, 0, loc)
	if v := strings.TrimSpace(r.URL.Query().Get("from")); v != "" {
		t, err := time.ParseInLocation("2006-01-02", v, loc)
		if err != nil {
			return from, to, errors.New("tanggal awal harus YYYY-MM-DD")
		}
		from = t
	}
	if v := strings.TrimSpace(r.URL.Query().Get("to")); v != "" {
		t, err := time.ParseInLocation("2006-01-02", v, loc)
		if err != nil {
			return from, to, errors.New("tanggal akhir harus YYYY-MM-DD")
		}
		to = t.AddDate(0, 0, 1).Add(-time.Second)
	}
	if to.Before(from) {
		return from, to, errors.New("tanggal akhir mendahului tanggal awal")
	}
	if to.Sub(from) > 366*24*time.Hour {
		return from, to, errors.New("rentang maksimal satu tahun")
	}
	return from, to, nil
}

// reportStatus reads the problem-status filter: all (default), active,
// open, progress, done.
func reportStatus(r *http.Request) (string, error) {
	switch st := strings.ToLower(strings.TrimSpace(r.URL.Query().Get("status"))); st {
	case "", "all", "semua":
		return "", nil
	case "active", "aktif":
		return "active", nil
	case store.FollowupOpen, store.FollowupProgress, store.FollowupDone:
		return st, nil
	}
	return "", errors.New("status harus all, active, open, progress, atau done")
}

// apiChatAnalytics answers GET /api/reports/chat?from=&to=&status=
func (s *Server) apiChatAnalytics(w http.ResponseWriter, r *http.Request) {
	from, to, err := s.reportRange(r)
	if err != nil {
		writeErr(w, http.StatusBadRequest, err.Error())
		return
	}
	status, err := reportStatus(r)
	if err != nil {
		writeErr(w, http.StatusBadRequest, err.Error())
		return
	}
	rep, err := s.db.ChatReportFor(r.Context(), from, to, status)
	if err != nil {
		s.fail(w, r, err, "gagal menyusun laporan chat")
		return
	}
	loc := s.db.Location()
	if loc == nil {
		loc = time.Local
	}
	writeJSON(w, http.StatusOK, map[string]any{
		// from/to stay as dates for anything already reading them; the _at
		// pair is what a sub-day period needs, and label is the one string
		// the page and the PDF agree on.
		"from": from.Format("2006-01-02"), "to": to.Format("2006-01-02"),
		"from_at": from.In(loc).Format(time.RFC3339), "to_at": to.In(loc).Format(time.RFC3339),
		"label":  reportpdf.PeriodLabel(from, to, loc),
		"range":  strings.TrimSpace(r.URL.Query().Get("range")),
		"status": status, "report": rep,
	})
}

// apiChatAnalyticsPDF answers GET /api/reports/chat/export.pdf with the same
// period and status filter, as a landscape PDF: the summary, the shares, and
// the problem list.
func (s *Server) apiChatAnalyticsPDF(w http.ResponseWriter, r *http.Request) {
	from, to, err := s.reportRange(r)
	if err != nil {
		writeErr(w, http.StatusBadRequest, err.Error())
		return
	}
	status, err := reportStatus(r)
	if err != nil {
		writeErr(w, http.StatusBadRequest, err.Error())
		return
	}
	rep, err := s.db.ChatReportFor(r.Context(), from, to, status)
	if err != nil {
		s.fail(w, r, err, "gagal menyusun laporan chat")
		return
	}
	loc := s.db.Location()
	if loc == nil {
		loc = time.Local
	}
	brand := strings.TrimSpace(s.db.GetSetting(r.Context(), "app.brand", ""))
	data, err := reportpdf.ChatReport(brand, rep, loc)
	if err != nil {
		s.fail(w, r, err, "gagal menyusun PDF")
		return
	}
	name := "laporan-chat-" + from.In(loc).Format("20060102") + "-" + to.In(loc).Format("20060102")
	if subDay(from, to) {
		// Two PDFs of the same day are two different reports when the period
		// is an hour; the file name has to tell them apart.
		name = "laporan-chat-" + from.In(loc).Format("20060102-1504") + "-" + to.In(loc).Format("1504")
	}
	if status != "" {
		name += "-" + status
	}
	w.Header().Set("Content-Type", "application/pdf")
	w.Header().Set("Content-Disposition", contentDisposition(false, name+".pdf"))
	w.Header().Set("X-Content-Type-Options", "nosniff")
	w.WriteHeader(http.StatusOK)
	_, _ = w.Write(data)
}
