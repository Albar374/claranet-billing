package httpapi

import (
	"context"
	"net/http"
	"net/http/httptest"
	"strconv"
	"strings"
	"testing"
	"time"

	"github.com/ragil/myasistant/internal/store"
)

// A report schedule is validated rather than clamped: a window the operator
// typed must either run as typed or be refused, never silently become a
// different window.
func TestScheduleReportValidation(t *testing.T) {
	srv, db := newTestServer(t)
	ts := httptest.NewServer(srv.Handler())
	defer ts.Close()

	ctx := context.Background()
	dev := &store.Device{Name: "Uji", Status: store.DeviceConnected}
	if err := db.CreateDevice(ctx, dev); err != nil {
		t.Fatalf("CreateDevice: %v", err)
	}
	sess, err := db.CreateSession(ctx, 1, time.Hour, "test", "127.0.0.1")
	if err != nil {
		t.Fatalf("CreateSession: %v", err)
	}
	cookie := &http.Cookie{Name: sessionCookie, Value: sess.ID}

	base := `{"device_id":"` + dev.ID + `","name":"Laporan harian","kind":"report",` +
		`"targets":[{"jid":"120363@g.us","name":"Tim Ops"}],"target_jid":"120363@g.us","target_name":"Tim Ops",` +
		`"mode":"cron","cron_expr":"0 7 * * *","status":"active"`

	// A caption is optional: the PDF carries its own content.
	code, body := apiCall(t, ts, cookie, http.MethodPost, "/api/schedules",
		base+`,"report_days":1,"report_status":"open","message":""}`)
	if code != http.StatusCreated && code != http.StatusOK {
		t.Fatalf("status = %d (%s)", code, body)
	}
	id := int64(0)
	for _, sc := range mustSchedules(t, db) {
		if sc.Kind == store.ScheduleKindReport {
			id = sc.ID
		}
	}
	if id == 0 {
		t.Fatal("jadwal laporan tidak tersimpan")
	}
	stored, err := db.ScheduleByID(ctx, id)
	if err != nil {
		t.Fatal(err)
	}
	if stored.ReportDays != 1 || stored.ReportStatus != store.FollowupOpen {
		t.Fatalf("tersimpan = %+v", stored)
	}

	// Out of range, and an unknown status: both refused, with a message that
	// names the rule.
	for _, tc := range []struct{ body, want string }{
		{base + `,"report_days":400}`, "rentang laporan"},
		{base + `,"report_days":-1}`, "rentang laporan"},
		{base + `,"report_days":1,"report_status":"kadaluarsa"}`, "status laporan"},
		{base + `,"kind":"laporan","report_days":1}`, "kind harus"},
	} {
		code, body := apiCall(t, ts, cookie, http.MethodPost, "/api/schedules", tc.body)
		if code != http.StatusBadRequest {
			t.Errorf("body %s → status %d (%s), mau 400", tc.body, code, body)
			continue
		}
		if !strings.Contains(strings.ToLower(body), tc.want) {
			t.Errorf("pesan error tidak menyebut %q: %s", tc.want, body)
		}
	}

	// Switching an existing report schedule to text clears the report fields,
	// so a row never carries a window nothing reads.
	code, body = apiCall(t, ts, cookie, http.MethodPatch, "/api/schedules/"+strconv.FormatInt(id, 10),
		`{"kind":"text","message":"halo"}`)
	if code != http.StatusOK {
		t.Fatalf("patch ke text = %d (%s)", code, body)
	}
	after, _ := db.ScheduleByID(ctx, id)
	if after.ReportDays != 0 || after.ReportStatus != "" {
		t.Errorf("field laporan masih tertinggal: %+v", after)
	}

	// And a PATCH that only moves the cron must not reset the window.
	code, _ = apiCall(t, ts, cookie, http.MethodPatch, "/api/schedules/"+strconv.FormatInt(id, 10),
		`{"kind":"report","report_days":7,"report_status":"active"}`)
	if code != http.StatusOK {
		t.Fatalf("patch kembali ke report = %d", code)
	}
	code, _ = apiCall(t, ts, cookie, http.MethodPatch, "/api/schedules/"+strconv.FormatInt(id, 10),
		`{"cron_expr":"0 8 * * *"}`)
	if code != http.StatusOK {
		t.Fatalf("patch cron = %d", code)
	}
	kept, _ := db.ScheduleByID(ctx, id)
	if kept.ReportDays != 7 || kept.ReportStatus != "active" || kept.Kind != store.ScheduleKindReport {
		t.Errorf("edit cron mengubah konfigurasi laporan: %+v", kept)
	}
}

func mustSchedules(t *testing.T, db *store.DB) []*store.Schedule {
	t.Helper()
	list, err := db.ListSchedules(context.Background(), "", "")
	if err != nil {
		t.Fatalf("ListSchedules: %v", err)
	}
	return list
}
