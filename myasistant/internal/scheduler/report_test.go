package scheduler

import (
	"bytes"
	"context"
	"strings"
	"testing"
	"time"

	"github.com/ragil/myasistant/internal/store"
)

// The window is the part an operator gets wrong silently: a daily report that
// runs at 07:00 must cover yesterday in full, not the seven hours since
// midnight, or its numbers will never match the dashboard's for the same date.
func TestReportWindow(t *testing.T) {
	loc := jakarta(t)
	// A Friday morning run.
	now := time.Date(2026, 10, 23, 7, 0, 0, 0, loc)

	cases := []struct {
		name     string
		days     int
		from, to string
	}{
		{"harian menutup kemarin penuh", 1, "2026-10-22 00:00:00", "2026-10-22 23:59:59"},
		{"mingguan berhenti di kemarin", 7, "2026-10-16 00:00:00", "2026-10-22 23:59:59"},
		{"nol berarti hari ini sampai jam kirim", 0, "2026-10-23 00:00:00", "2026-10-23 07:00:00"},
		{"di atas batas dipangkas", store.MaxReportDays + 90, "", ""},
	}
	for _, tc := range cases {
		t.Run(tc.name, func(t *testing.T) {
			from, to := ReportWindow(tc.days, now, loc)
			if tc.from == "" {
				// Clamped: the window may not reach further back than the cap.
				if d := to.Sub(from); d > time.Duration(store.MaxReportDays)*24*time.Hour {
					t.Fatalf("rentang %s melebihi batas %d hari", d, store.MaxReportDays)
				}
				return
			}
			gotFrom := from.In(loc).Format("2006-01-02 15:04:05")
			gotTo := to.In(loc).Format("2006-01-02 15:04:05")
			if gotFrom != tc.from || gotTo != tc.to {
				t.Fatalf("window = %s .. %s, want %s .. %s", gotFrom, gotTo, tc.from, tc.to)
			}
			if !from.Before(to) {
				t.Error("awal periode tidak mendahului akhir")
			}
		})
	}
}

// The file name is what the group sees under the bubble, and a chat full of
// "laporan.pdf" is a chat nobody can search.
func TestReportFileNameCarriesThePeriod(t *testing.T) {
	loc := jakarta(t)
	oneDay := reportFileName(
		time.Date(2026, 10, 22, 0, 0, 0, 0, loc),
		time.Date(2026, 10, 22, 23, 59, 59, 0, loc), loc)
	if oneDay != "laporan-chat-20261022.pdf" {
		t.Errorf("satu hari = %q", oneDay)
	}
	week := reportFileName(
		time.Date(2026, 10, 16, 0, 0, 0, 0, loc),
		time.Date(2026, 10, 22, 23, 59, 59, 0, loc), loc)
	if week != "laporan-chat-20261016-20261022.pdf" {
		t.Errorf("seminggu = %q", week)
	}
	if !strings.HasSuffix(oneDay, ".pdf") || !strings.HasSuffix(week, ".pdf") {
		t.Error("nama berkas harus berakhiran .pdf")
	}
}

// What the feature is for: the PDF the dashboard can download now arrives in
// the group on a cron, as a document, with the caption the operator wrote.
func TestReportScheduleSendsThePDFToEveryTarget(t *testing.T) {
	ctx := context.Background()
	s, send, _ := testScheduler(t)
	if err := s.db.SetSetting(ctx, "app.brand", "Pandawa"); err != nil {
		t.Fatal(err)
	}

	dev := &store.Device{Name: "CS", Status: store.DeviceConnected}
	if err := s.db.CreateDevice(ctx, dev); err != nil {
		t.Fatal(err)
	}
	// A chat with one incoming message, so the report has something real in it.
	chat, err := s.db.EnsureChat(ctx, dev.ID, "628111@s.whatsapp.net", "Budi", false)
	if err != nil {
		t.Fatal(err)
	}
	if err := s.db.SaveMessage(ctx, &store.Message{DeviceID: dev.ID, ChatID: chat.ID, ChatJID: chat.JID,
		Body: "internet mati", Source: store.SourceIncoming, Timestamp: time.Now().In(s.loc)}); err != nil {
		t.Fatal(err)
	}

	due := time.Now().In(s.loc).Add(-time.Minute)
	sc := &store.Schedule{
		DeviceID: dev.ID, Name: "Laporan harian", Kind: store.ScheduleKindReport,
		Message: "Laporan chat {{date}}", ReportDays: 0, // today so far: the message above is inside it
		Targets: []store.ScheduleTarget{
			{JID: "120363111@g.us", Name: "Tim Ops"},
			{JID: "120363222@g.us", Name: "Manajemen"},
		},
		Mode: "once", Status: "active", RunAt: &due,
	}
	if err := s.db.CreateSchedule(ctx, sc); err != nil {
		t.Fatal(err)
	}
	if err := s.RunSchedule(ctx, sc.ID); err != nil {
		t.Fatalf("RunSchedule: %v", err)
	}

	docs := send.sentDocs()
	if len(docs) != 2 {
		t.Fatalf("dokumen terkirim = %d, mau 2", len(docs))
	}
	for i, d := range docs {
		if !bytes.HasPrefix(d.Data, []byte("%PDF")) {
			t.Errorf("tujuan %d tidak menerima PDF: %q", i, d.Data[:min(8, len(d.Data))])
		}
		if d.MIME != "application/pdf" {
			t.Errorf("tujuan %d MIME = %q", i, d.MIME)
		}
		if !strings.HasPrefix(d.Name, "laporan-chat-") {
			t.Errorf("tujuan %d nama berkas = %q", i, d.Name)
		}
	}
	// Built once for the whole run: two groups comparing the same scheduled
	// report must be looking at the same numbers.
	if !bytes.Equal(docs[0].Data, docs[1].Data) {
		t.Error("kedua tujuan menerima PDF yang berbeda; laporan harus disusun sekali per run")
	}
	// A picture path would have been wrong: WhatsApp renders no preview for a
	// PDF and SendImage is refused for a type it cannot display inline.
	if texts, images := send.sent(); texts != 0 || images != 0 {
		t.Errorf("jadwal laporan mengirim %d teks dan %d gambar, mau nol", texts, images)
	}

	stored, err := s.db.ScheduleByID(ctx, sc.ID)
	if err != nil {
		t.Fatal(err)
	}
	if stored.Status != "done" || stored.LastError != "" {
		t.Fatalf("status = %q err = %q", stored.Status, stored.LastError)
	}
}

// An empty period is not a failure. A day with no chats is a fact about the
// day, and a group that gets nothing cannot tell that apart from a broken
// schedule.
func TestReportScheduleStillSendsWhenNothingHappened(t *testing.T) {
	ctx := context.Background()
	s, send, _ := testScheduler(t)

	dev := &store.Device{Name: "CS", Status: store.DeviceConnected}
	if err := s.db.CreateDevice(ctx, dev); err != nil {
		t.Fatal(err)
	}
	due := time.Now().In(s.loc).Add(-time.Minute)
	sc := &store.Schedule{
		DeviceID: dev.ID, Name: "Laporan mingguan", Kind: store.ScheduleKindReport,
		ReportDays: 7, ReportStatus: store.FollowupOpen,
		TargetJID: "120363111@g.us", TargetName: "Tim Ops",
		Mode: "once", Status: "active", RunAt: &due,
	}
	if err := s.db.CreateSchedule(ctx, sc); err != nil {
		t.Fatal(err)
	}
	if err := s.RunSchedule(ctx, sc.ID); err != nil {
		t.Fatalf("RunSchedule: %v", err)
	}
	docs := send.sentDocs()
	if len(docs) != 1 || !bytes.HasPrefix(docs[0].Data, []byte("%PDF")) {
		t.Fatalf("periode kosong harus tetap mengirim satu PDF, dapat %d", len(docs))
	}
	// And a report needs no caption: it carries its own content, so an
	// operator is not forced to invent filler text.
	if stored, _ := s.db.ScheduleByID(ctx, sc.ID); stored.LastError != "" {
		t.Errorf("last_error = %q", stored.LastError)
	}
}
