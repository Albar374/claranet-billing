package httpapi

import (
	"context"
	"encoding/json"
	"net/http"
	"net/http/httptest"
	"strings"
	"testing"
	"time"

	"github.com/ragil/myasistant/internal/reportpdf"
	"github.com/ragil/myasistant/internal/store"
)

// An hour cannot be said with two dates, which is the whole reason these
// presets are resolved on the server.
func TestQuickRange(t *testing.T) {
	loc := time.FixedZone("WIB", 7*3600)
	now := time.Date(2026, 10, 26, 13, 40, 0, 0, loc)

	cases := []struct {
		word     string
		from, to string
	}{
		{"1h", "2026-10-26 12:40:00", "2026-10-26 13:40:00"},
		{"1jam", "2026-10-26 12:40:00", "2026-10-26 13:40:00"},
		{"12h", "2026-10-26 01:40:00", "2026-10-26 13:40:00"},
		// "Hari ini" is a calendar day, not the last 24 hours: a report that
		// quietly included last night is not what anybody means by it.
		{"today", "2026-10-26 00:00:00", "2026-10-26 13:40:00"},
		{"hari_ini", "2026-10-26 00:00:00", "2026-10-26 13:40:00"},
	}
	for _, tc := range cases {
		from, to, ok := quickRange(tc.word, now, loc)
		if !ok {
			t.Errorf("%q tidak dikenali", tc.word)
			continue
		}
		if got := from.In(loc).Format("2006-01-02 15:04:05"); got != tc.from {
			t.Errorf("%q dari = %s, mau %s", tc.word, got, tc.from)
		}
		if got := to.In(loc).Format("2006-01-02 15:04:05"); got != tc.to {
			t.Errorf("%q sampai = %s, mau %s", tc.word, got, tc.to)
		}
	}
	if _, _, ok := quickRange("3 minggu", now, loc); ok {
		t.Error("rentang yang tidak dikenal harus ditolak, bukan ditebak")
	}
	if _, _, ok := quickRange("", now, loc); ok {
		t.Error("rentang kosong bukan preset")
	}
}

// A period of an hour printed as "26 Okt – 26 Okt" tells the reader nothing,
// and the page and the PDF must not describe it differently.
func TestPeriodLabelShowsTheClockForShortPeriods(t *testing.T) {
	loc := time.FixedZone("WIB", 7*3600)
	day := time.Date(2026, 10, 26, 0, 0, 0, 0, loc)

	hour := reportpdf.PeriodLabel(day.Add(12*time.Hour), day.Add(13*time.Hour), loc)
	if !strings.Contains(hour, "12:00") || !strings.Contains(hour, "13:00") {
		t.Errorf("label satu jam = %q", hour)
	}
	month := reportpdf.PeriodLabel(day.AddDate(0, 0, -30), day, loc)
	if strings.Contains(month, ":") {
		t.Errorf("label sebulan tidak perlu jam: %q", month)
	}
	// A window that crosses midnight has to name both days. The month is Go's
	// own abbreviation ("Oct"), the same one the PDF and the escalation
	// message already print — one convention, not a second one here.
	night := reportpdf.PeriodLabel(day.Add(-2*time.Hour), day.Add(2*time.Hour), loc)
	if !strings.Contains(night, "25 Oct") || !strings.Contains(night, "26 Oct") {
		t.Errorf("label lintas tengah malam = %q", night)
	}
}

// The filter on screen and the report that comes back have to be the same
// period, and the PDF has to be able to export exactly it.
func TestChatReportHonoursTheQuickRange(t *testing.T) {
	srv, db := newTestServer(t)
	ts := httptest.NewServer(srv.Handler())
	defer ts.Close()

	ctx := context.Background()
	dev := &store.Device{Name: "Uji", Status: store.DeviceConnected}
	if err := db.CreateDevice(ctx, dev); err != nil {
		t.Fatal(err)
	}
	chat, err := db.EnsureChat(ctx, dev.ID, "628111@s.whatsapp.net", "Budi", false)
	if err != nil {
		t.Fatal(err)
	}
	now := time.Now()
	// One message inside the last hour, one from this morning, one last week.
	for _, ago := range []time.Duration{10 * time.Minute, 9 * time.Hour, 7 * 24 * time.Hour} {
		if err := db.SaveMessage(ctx, &store.Message{DeviceID: dev.ID, ChatID: chat.ID, ChatJID: chat.JID,
			Body: "halo", Source: store.SourceIncoming, Timestamp: now.Add(-ago)}); err != nil {
			t.Fatal(err)
		}
	}
	sess, err := db.CreateSession(ctx, 1, time.Hour, "test", "127.0.0.1")
	if err != nil {
		t.Fatal(err)
	}
	cookie := &http.Cookie{Name: sessionCookie, Value: sess.ID}

	read := func(q string) (int, map[string]any) {
		code, body := apiCall(t, ts, cookie, http.MethodGet, "/api/reports/chat"+q, "")
		var out map[string]any
		if code == http.StatusOK {
			if err := json.Unmarshal([]byte(body), &out); err != nil {
				t.Fatalf("decode %s: %v (%s)", q, err, body)
			}
		}
		return code, out
	}

	// One hour: only the newest message counts.
	code, out := read("?range=1h")
	if code != http.StatusOK {
		t.Fatalf("range=1h status = %d", code)
	}
	rep, _ := out["report"].(map[string]any)
	if n, _ := rep["incoming"].(float64); n != 1 {
		t.Errorf("range=1h pesan masuk = %v, mau 1", rep["incoming"])
	}
	if lbl, _ := out["label"].(string); !strings.Contains(lbl, ":") {
		t.Errorf("label periode satu jam tanpa jam: %q", lbl)
	}
	if out["from_at"] == nil || out["to_at"] == nil {
		t.Error("jawaban tidak memuat waktu lengkap (from_at/to_at)")
	}

	// Twelve hours: the morning message joins it.
	if _, out = read("?range=12h"); true {
		rep, _ = out["report"].(map[string]any)
		if n, _ := rep["incoming"].(float64); n != 2 {
			t.Errorf("range=12h pesan masuk = %v, mau 2", rep["incoming"])
		}
	}

	// Today: midnight to now, so the nine-hour-old message is in only if
	// today started before it. Either way the week-old one is out.
	if _, out = read("?range=today"); true {
		rep, _ = out["report"].(map[string]any)
		if n, _ := rep["incoming"].(float64); n > 2 {
			t.Errorf("range=today pesan masuk = %v, pesan minggu lalu ikut terhitung", rep["incoming"])
		}
	}

	// An unknown word is refused rather than quietly treated as a month.
	if code, _ = read("?range=3minggu"); code != http.StatusBadRequest {
		t.Errorf("rentang tak dikenal status = %d, mau 400", code)
	}

	// And the PDF exports the same period.
	code, body := apiCall(t, ts, cookie, http.MethodGet, "/api/reports/chat/export.pdf?range=1h", "")
	if code != http.StatusOK {
		t.Fatalf("export PDF status = %d", code)
	}
	if !strings.HasPrefix(body, "%PDF") {
		t.Fatalf("bukan PDF: %.8q", body)
	}
}
