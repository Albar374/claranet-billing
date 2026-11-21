package scheduler

import (
	"context"
	"errors"
	"fmt"
	"strings"
	"time"

	"github.com/ragil/myasistant/internal/reportpdf"
	"github.com/ragil/myasistant/internal/store"
	"github.com/ragil/myasistant/internal/wa"
)

// The chat report as a scheduled WhatsApp document.
//
// The dashboard has had this report as a download for a while; what was
// missing is that somebody had to remember to open it. A schedule of kind
// "report" builds the same PDF on a cron and sends it to the groups the
// schedule already addresses, so the morning recap arrives where the team
// already talks.

// ReportWindow turns a schedule's ReportDays into the period the report
// covers, in the dashboard's timezone.
//
// Days are counted back from the last local midnight rather than from the
// moment the cron fires. A daily report that runs at 07:00 must cover
// yesterday in full; counting back 24 hours from 07:00 would cover half of
// two days and read as nonsense next to the dashboard's own numbers for the
// same dates.
//
// Zero is the deliberate exception: "today so far", for a schedule that runs
// late in the evening and is meant to close the day.
func ReportWindow(days int, now time.Time, loc *time.Location) (from, to time.Time) {
	if loc == nil {
		loc = time.Local
	}
	n := now.In(loc)
	midnight := time.Date(n.Year(), n.Month(), n.Day(), 0, 0, 0, 0, loc)
	if days <= 0 {
		// Today, up to the minute the schedule ran.
		return midnight, n
	}
	if days > store.MaxReportDays {
		days = store.MaxReportDays
	}
	to = midnight.Add(-time.Second)      // yesterday 23:59:59
	from = midnight.AddDate(0, 0, -days) // N days back, at 00:00
	return from, to
}

// reportFileName is what the group sees under the document bubble. The period
// is in the name because a chat full of PDFs called "laporan.pdf" is a chat
// nobody can search.
func reportFileName(from, to time.Time, loc *time.Location) string {
	if loc == nil {
		loc = time.Local
	}
	a, b := from.In(loc).Format("20060102"), to.In(loc).Format("20060102")
	if a == b {
		return "laporan-chat-" + a + ".pdf"
	}
	return "laporan-chat-" + a + "-" + b + ".pdf"
}

// prepareReport builds the PDF this run will send, once.
//
// Every failure returns before any WhatsApp call, so a report that cannot be
// built costs the groups nothing: the error travels back to RunSchedule, which
// writes it to last_error and leaves a cron schedule active for the next tick.
func (s *Scheduler) prepareReport(ctx context.Context, sc *store.Schedule, now time.Time) (wa.Attachment, mediaSender, error) {
	from, to := ReportWindow(sc.ReportDays, now, s.loc)
	rep, err := s.db.ChatReportFor(ctx, from, to, strings.TrimSpace(sc.ReportStatus))
	if err != nil {
		return wa.Attachment{}, nil, fmt.Errorf("susun laporan chat: %w", err)
	}
	brand := strings.TrimSpace(s.db.GetSetting(ctx, "app.brand", ""))
	data, err := reportpdf.ChatReport(brand, rep, s.loc)
	if err != nil {
		return wa.Attachment{}, nil, fmt.Errorf("susun PDF laporan: %w", err)
	}
	if len(data) == 0 {
		return wa.Attachment{}, nil, errors.New("PDF laporan kosong")
	}
	s.log.Info("schedule report built", "id", sc.ID, "from", from.Format("2006-01-02"),
		"to", to.Format("2006-01-02"), "status", sc.ReportStatus, "bytes", len(data))
	// A PDF is always a document: WhatsApp renders no preview for it, and
	// SendImage would be refused for a type it cannot display inline.
	return wa.Attachment{
		Name: reportFileName(from, to, s.loc),
		MIME: "application/pdf",
		Data: data,
	}, s.mgr.SendDocument, nil
}
