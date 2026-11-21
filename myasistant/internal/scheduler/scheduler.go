// Package scheduler runs timed WhatsApp messages and periodic group reports
// from a single polling ticker.
package scheduler

import (
	"context"
	"encoding/json"
	"errors"
	"fmt"
	"log/slog"
	"os"
	"path/filepath"
	"sort"
	"strings"
	"sync"
	"time"

	"github.com/robfig/cron/v3"

	"github.com/ragil/myasistant/internal/bot"
	"github.com/ragil/myasistant/internal/cacti"
	"github.com/ragil/myasistant/internal/realtime"
	"github.com/ragil/myasistant/internal/store"
	"github.com/ragil/myasistant/internal/wa"
)

const (
	tickInterval   = 15 * time.Second
	maxReportChars = 3500
	topSenderLimit = 10
	emptySummary   = "Tidak ada percakapan pada periode ini."

	// targetSendDelay paces one schedule's destinations. It is the same shape
	// as the gateway's bulk send (Server.runBulk), but fixed instead of chosen
	// per request: a schedule fires unattended, with nobody around to pick a
	// sensible number, and twenty groups served back to back in one second
	// look to WhatsApp exactly like the spam they rate-limit for. Two seconds
	// keeps a full run of store.MaxScheduleTargets under two minutes, so a
	// long run still finishes well inside the gap between a cron schedule's
	// firings and only ever defers the next tick, never a whole schedule.
	targetSendDelay = 2 * time.Second

	// maxLastErrorChars bounds what one run writes into last_error. The column
	// is plain TEXT, but the dashboard renders it in a single small cell under
	// the status badge, so a run where fifty targets failed the same way must
	// not paste fifty copies of the same sentence into the list.
	maxLastErrorChars = 500
)

// Sender is the slice of *wa.Manager the scheduler actually uses. It exists so
// a test can watch what would have gone out to WhatsApp without a device, and
// so adding image delivery did not mean reaching deeper into the manager.
type Sender interface {
	SendText(ctx context.Context, deviceID, toJID, text, source string) (*store.Message, error)
	SendImage(ctx context.Context, deviceID, toJID string, file wa.Attachment, caption, source string) (*store.Message, error)
	SendDocument(ctx context.Context, deviceID, toJID string, file wa.Attachment, caption, source string) (*store.Message, error)
}

// GraphFetcher turns a graph URL into image bytes. *cacti.Client implements it;
// the indirection keeps real Cacti servers out of the tests.
type GraphFetcher interface {
	Configure(authMode, username, password string)
	Fetch(ctx context.Context, rawURL string) (data []byte, mime string, err error)
}

// Settings keys for the single Cacti server. They are read on every run so an
// operator who fixes a password does not have to restart the gateway, and they
// are never copied onto a schedule row, which the JSON API exposes.
const (
	settingCactiAuth     = "cacti.auth"     // none | basic | session, default "none"
	settingCactiUsername = "cacti.username" // default ""
	settingCactiPassword = "cacti.password" // default ""
	// settingCactiBaseURL is the Cacti installation root, e.g.
	// "https://mrtg.pgt.net.id/cacti". It is configured once and every graph
	// schedule names only its graph id and window, so moving the server — or
	// putting it behind a new hostname — is one field instead of one edit per
	// schedule.
	settingCactiBaseURL = "cacti.base_url" // default ""
)

var cronParser = cron.NewParser(cron.Minute | cron.Hour | cron.Dom | cron.Month | cron.Dow | cron.Descriptor)

// Scheduler fires due schedules and report jobs and performs periodic upkeep.
type Scheduler struct {
	db     *store.DB
	mgr    Sender
	graphs GraphFetcher
	engine *bot.Engine
	hub    *realtime.Hub
	loc    *time.Location
	log    *slog.Logger

	// sendDelay is the pause between one schedule's destinations. It is a
	// field only so a test can set it to zero: three paced sends would
	// otherwise cost four seconds of wall clock per test case for nothing.
	// Production never touches it; New sets it to targetSendDelay.
	sendDelay time.Duration

	startOnce sync.Once
	stopOnce  sync.Once
	cancel    context.CancelFunc
	wg        sync.WaitGroup
	done      chan struct{}
	mu        sync.Mutex
	lastMin   time.Time
	// lastMaintRecheck gates the maintenance-audience recheck to its own slow
	// cadence instead of every 15s tick; guarded by mu.
	lastMaintRecheck time.Time

	// backupDir is where the daily database copy goes; empty disables it.
	// lastBackupDay is the local date of the copy written in this process,
	// so the file-exists check runs once a day rather than once a minute.
	backupDir     string
	lastBackupDay string
}

// New creates a Scheduler. A nil loc defaults to UTC and a nil log to slog.Default.
func New(db *store.DB, mgr Sender, engine *bot.Engine, hub *realtime.Hub, loc *time.Location, log *slog.Logger) *Scheduler {
	if loc == nil {
		loc = time.UTC
	}
	if log == nil {
		log = slog.Default()
	}
	return &Scheduler{db: db, mgr: mgr, graphs: cacti.New(log.With("comp", "cacti")),
		engine: engine, hub: hub, loc: loc, log: log,
		sendDelay: targetSendDelay, done: make(chan struct{})}
}

// Start launches the background ticker and returns immediately. Only the first call has an effect.
func (s *Scheduler) Start(ctx context.Context) {
	s.startOnce.Do(func() {
		ctx, cancel := context.WithCancel(ctx)
		s.mu.Lock()
		s.cancel = cancel
		s.mu.Unlock()
		s.wg.Add(1)
		go func() {
			defer s.wg.Done()
			defer close(s.done)
			s.loop(ctx)
		}()
		s.log.Info("scheduler started", "interval", tickInterval.String())
	})
}

// Stop cancels the ticker and waits for the loop to exit.
func (s *Scheduler) Stop() {
	s.stopOnce.Do(func() {
		s.mu.Lock()
		cancel := s.cancel
		s.mu.Unlock()
		if cancel != nil {
			cancel()
		}
		s.wg.Wait()
		s.log.Info("scheduler stopped")
	})
}

func (s *Scheduler) loop(ctx context.Context) {
	t := time.NewTicker(tickInterval)
	defer t.Stop()
	for {
		select {
		case <-ctx.Done():
			return
		case <-t.C:
			s.tick(ctx)
		}
	}
}

func (s *Scheduler) tick(ctx context.Context) {
	s.safely("due-schedules", func() { s.runDueSchedules(ctx) })
	s.safely("due-reports", func() { s.runDueReports(ctx) })
	s.safely("supervisor-digest", func() { s.runDueDigest(ctx) })
	s.safely("owner-digest", func() { s.runDueOwnerDigest(ctx) })
	s.safely("knowledge", func() { s.runDueLearning(ctx) })
	s.safely("cek-isolir", func() { s.runDueIsolir(ctx) })
	s.safely("maintenance-recheck", func() { s.runMaintenanceRecheck(ctx) })
	s.safely("housekeeping", func() { s.housekeeping(ctx) })
}

// safely runs fn and converts any panic into a log line.
func (s *Scheduler) safely(name string, fn func()) {
	defer func() {
		if r := recover(); r != nil {
			s.log.Error("scheduler panic recovered", "step", name, "panic", fmt.Sprint(r))
		}
	}()
	fn()
}

func (s *Scheduler) runDueSchedules(ctx context.Context) {
	list, err := s.db.DueSchedules(ctx, time.Now().In(s.loc))
	if err != nil {
		s.log.Error("load due schedules", "err", err)
		return
	}
	for _, sc := range list {
		if ctx.Err() != nil {
			return
		}
		id := sc.ID
		s.safely("schedule", func() {
			if err := s.RunSchedule(ctx, id); err != nil {
				s.log.Error("run schedule", "id", id, "err", err)
			}
		})
	}
}

func (s *Scheduler) runDueReports(ctx context.Context) {
	list, err := s.db.DueReportJobs(ctx, time.Now().In(s.loc))
	if err != nil {
		s.log.Error("load due report jobs", "err", err)
		return
	}
	for _, j := range list {
		if ctx.Err() != nil {
			return
		}
		id := j.ID
		s.safely("report-job", func() {
			if _, err := s.RunReportJob(ctx, id); err != nil {
				s.log.Error("run report job", "id", id, "err", err)
			}
		})
	}
}

func (s *Scheduler) housekeeping(ctx context.Context) {
	now := time.Now().Truncate(time.Minute)
	s.mu.Lock()
	if now.Equal(s.lastMin) {
		s.mu.Unlock()
		return
	}
	s.lastMin = now
	s.mu.Unlock()

	s.safely("expire-takeovers", func() { s.engine.ExpireTakeovers(ctx) })
	// Verification windows end on their own clock, so the customer has to be
	// told outside any conversation. One indexed query per minute, and only
	// numbers whose window actually ran out come back.
	s.safely("expire-verifications", func() { s.engine.ExpireCustomerVerifications(ctx) })
	// Follow-ups nobody closed: open 2x24 h, in progress 1x24 h, then done.
	s.safely("autoclose-followups", func() { s.engine.AutoCloseStaleFollowups(ctx) })
	s.safely("purge-sessions", func() {
		if err := s.db.PurgeExpiredSessions(ctx); err != nil {
			s.log.Error("purge sessions", "err", err)
		}
	})
	s.safely("daily-backup", func() { s.dailyBackup(ctx, now) })
}

// Daily database copy. A device reset used to cascade through the data, and
// the only reason that was survivable was a copy somebody had made by hand
// hours earlier; from here on the copy is made every day without anybody.
const (
	backupHour    = 3 // local time; the quietest hour for a WhatsApp CS line
	backupKeep    = 7 // days
	backupPattern = "myasistant-20060102.db"
)

// SetBackupDir enables the daily copy into dir.
func (s *Scheduler) SetBackupDir(dir string) {
	s.mu.Lock()
	defer s.mu.Unlock()
	s.backupDir = strings.TrimSpace(dir)
}

// dailyBackup writes today's copy once the backup hour has passed, and prunes
// copies older than backupKeep days. Files that do not match the daily name
// (manual copies, pre-restore snapshots) are never touched.
func (s *Scheduler) dailyBackup(ctx context.Context, now time.Time) {
	s.mu.Lock()
	dir, done := s.backupDir, s.lastBackupDay
	s.mu.Unlock()
	if dir == "" {
		return
	}
	local := now.In(s.loc)
	if local.Hour() < backupHour {
		return
	}
	day := local.Format("20060102")
	if done == day {
		return
	}
	path := filepath.Join(dir, local.Format(backupPattern))
	if _, err := os.Stat(path); err == nil {
		s.markBackup(day)
		return
	}
	if err := s.RunBackup(ctx, path); err != nil {
		s.log.Error("cadangan harian gagal", "path", path, "err", err)
		return
	}
	s.markBackup(day)
	s.pruneBackups(dir, local)
}

func (s *Scheduler) markBackup(day string) {
	s.mu.Lock()
	s.lastBackupDay = day
	s.mu.Unlock()
}

// RunBackup writes one copy now; the housekeeping and tests call it.
func (s *Scheduler) RunBackup(ctx context.Context, path string) error {
	if err := s.db.BackupTo(ctx, path); err != nil {
		return err
	}
	s.log.Info("cadangan database ditulis", "path", path)
	s.db.Log(ctx, "scheduler", "backup.daily", filepath.Base(path))
	return nil
}

func (s *Scheduler) pruneBackups(dir string, now time.Time) {
	entries, err := os.ReadDir(dir)
	if err != nil {
		return
	}
	cutoff := now.AddDate(0, 0, -backupKeep)
	for _, e := range entries {
		if e.IsDir() {
			continue
		}
		t, err := time.ParseInLocation(backupPattern, e.Name(), s.loc)
		if err != nil {
			continue // not a daily copy: leave it alone
		}
		if t.Before(cutoff) {
			if err := os.Remove(filepath.Join(dir, e.Name())); err == nil {
				s.log.Info("cadangan lama dihapus", "file", e.Name())
			}
		}
	}
}

// NextRun returns the next firing time of cronExpr strictly after from, computed in loc.
func NextRun(cronExpr string, from time.Time, loc *time.Location) (*time.Time, error) {
	if loc == nil {
		loc = time.UTC
	}
	sched, err := cronParser.Parse(strings.TrimSpace(cronExpr))
	if err != nil {
		return nil, fmt.Errorf("cron tidak valid %q: %w", cronExpr, err)
	}
	next := sched.Next(from.In(loc))
	if next.IsZero() {
		return nil, errors.New("cron tidak memiliki jadwal berikutnya")
	}
	return &next, nil
}

// expandTemplate replaces {{date}}, {{time}} and {{name}} in msg.
func expandTemplate(msg, name string, now time.Time) string {
	return expandTargetName(expandRunTemplate(msg, now), name)
}

// expandRunTemplate fills the placeholders that belong to the run rather than
// to any one destination. They are evaluated once, before the first send: a
// schedule with twenty groups takes minutes to deliver, and one that starts at
// 23:59 must not stamp the first half of its messages with today's date and
// the second half with tomorrow's.
func expandRunTemplate(msg string, now time.Time) string {
	return strings.NewReplacer(
		"{{date}}", now.Format("02-01-2006"),
		"{{time}}", now.Format("15:04"),
	).Replace(msg)
}

// expandTargetName fills the one placeholder that differs per destination, so
// every group is addressed by its own name from the same stored message.
func expandTargetName(msg, name string) string {
	return strings.ReplaceAll(msg, "{{name}}", name)
}

// sendOutcome is what happened to one destination of one run. Outcomes are
// collected rather than returned at the first error: a group that rejects the
// message must not cost the others theirs.
type sendOutcome struct {
	target store.ScheduleTarget
	err    error
}

// sourceOutcome is what happened to one group of a report run: the report was
// built and delivered, or it was not, and why. Reports are collected the same
// way sends are, so one dead group costs the others nothing.
type sourceOutcome struct {
	source store.Target
	err    error
}

// entityLabel names a chat the way the operator picked it, falling back to the
// bare JID when the row carries no name.
func entityLabel(t store.Target, whenEmpty string) string {
	if name := strings.TrimSpace(t.Name); name != "" {
		return name + " (" + t.JID + ")"
	}
	if t.JID == "" {
		return whenEmpty
	}
	return t.JID
}

func targetLabel(t store.Target) string { return entityLabel(t, "(tanpa tujuan)") }
func sourceLabel(t store.Target) string { return entityLabel(t, "(tanpa grup)") }

// summarizeRun builds the one line a finished run leaves behind, whether that
// is a schedule's last_error or the error a report job reports back.
//
// A run with a single item records the bare error, exactly as it did before
// any of this was a list, so nothing that already reads those messages has to
// change. With several items the line says how many of how many failed and
// names each one, because "kirim gagal" on a five-group job tells an operator
// nothing about which group to go and look at. noun is what the items are
// called in Indonesian -- "tujuan" for destinations, "grup" for the groups a
// report job summarises -- so both features read alike.
func summarizeRun(failed []sourceOutcome, total int, noun string,
	label func(store.Target) string) string {
	if len(failed) == 0 {
		return ""
	}
	if total == 1 {
		return truncateRunes(failed[0].err.Error(), maxLastErrorChars)
	}
	parts := make([]string, 0, len(failed))
	for _, o := range failed {
		parts = append(parts, label(o.source)+": "+o.err.Error())
	}
	return truncateRunes(fmt.Sprintf("%d dari %d %s gagal: %s",
		len(failed), total, noun, strings.Join(parts, "; ")), maxLastErrorChars)
}

// summarizeFailures builds the line last_error carries after a schedule run.
func summarizeFailures(outcomes []sendOutcome) string {
	failed := make([]sourceOutcome, 0, len(outcomes))
	for _, o := range outcomes {
		if o.err != nil {
			failed = append(failed, sourceOutcome{source: o.target, err: o.err})
		}
	}
	return summarizeRun(failed, len(outcomes), "tujuan", targetLabel)
}

// summarizeSourceFailures builds the line a report run reports back: which of
// the job's groups did not produce or did not deliver their report, and why.
// A per-group entry may itself be a summary of that group's destinations, so
// "2 dari 3 grup gagal: NOC (…): 1 dari 2 tujuan gagal: …" is a run where one
// group's report reached only half its readers.
func summarizeSourceFailures(outcomes []sourceOutcome) string {
	failed := make([]sourceOutcome, 0, len(outcomes))
	for _, o := range outcomes {
		if o.err != nil {
			failed = append(failed, o)
		}
	}
	return summarizeRun(failed, len(outcomes), "grup", sourceLabel)
}

// pause waits d, or reports false if the scheduler is shutting down first.
func pause(ctx context.Context, d time.Duration) bool {
	if d <= 0 {
		return ctx.Err() == nil
	}
	t := time.NewTimer(d)
	defer t.Stop()
	select {
	case <-ctx.Done():
		return false
	case <-t.C:
		return true
	}
}

// RunSchedule delivers one schedule to every destination it carries and
// updates its state.
//
// Destinations are sent to in order with targetSendDelay between them, and one
// refusal never cancels the rest: the outcomes are collected and summarised
// into last_error afterwards. A once-schedule is done when it reached at least
// one destination -- re-running it would double-send to the ones that already
// got it -- and failed only when nothing arrived anywhere; a cron schedule
// stays active either way and keeps its place in the queue.
func (s *Scheduler) RunSchedule(ctx context.Context, id int64) error {
	sc, err := s.db.ScheduleByID(ctx, id)
	if err != nil {
		return fmt.Errorf("muat jadwal %d: %w", id, err)
	}
	if sc.Status != "active" {
		s.log.Debug("schedule not active, skipping", "id", id, "status", sc.Status)
		return nil
	}

	now := time.Now().In(s.loc)
	// {{date}} and {{time}} are the run's, not each message's: see
	// expandRunTemplate. Only {{name}} is filled per destination, below.
	body := expandRunTemplate(sc.Message, now)
	targets := s.targetsFor(sc)

	// A graph is fetched once for the whole run, never once per destination.
	// Per-target fetching would multiply the load on Cacti by the number of
	// groups, and -- worse -- the graph moves between requests, so two groups
	// comparing notes about the same scheduled run would be looking at subtly
	// different pictures.
	var att wa.Attachment
	sendMedia := s.mgr.SendImage
	var prepErr error
	switch sc.Kind {
	case store.ScheduleKindGraph:
		att, sendMedia, prepErr = s.prepareGraph(ctx, sc, now)
	case store.ScheduleKindReport:
		// Built once for the whole run, for the same reason the graph is: the
		// report is a snapshot, and two groups comparing a "07:00 report"
		// must be looking at the same numbers.
		att, sendMedia, prepErr = s.prepareReport(ctx, sc, now)
	}

	outcomes := make([]sendOutcome, 0, len(targets))
	if prepErr == nil {
		for i, t := range targets {
			if i > 0 && !pause(ctx, s.sendDelay) {
				// Shutting down mid-run. Everything still unsent is recorded
				// as unsent rather than silently forgotten, so the operator
				// sees which groups to check.
				for _, rest := range targets[i:] {
					outcomes = append(outcomes, sendOutcome{target: rest,
						err: errors.New("penjadwal berhenti sebelum pesan terkirim")})
				}
				break
			}
			outcomes = append(outcomes, sendOutcome{target: t,
				err: s.sendOne(ctx, sc, t, expandTargetName(body, t.Name), att, sendMedia)})
		}
	}

	sent := 0
	for _, o := range outcomes {
		if o.err == nil {
			sent++
		}
	}
	errMsg := summarizeFailures(outcomes)
	if prepErr != nil {
		// prepareGraph fails before any WhatsApp call, so nothing was sent to
		// anyone; the fetch error is the whole story and is recorded verbatim.
		errMsg = truncateRunes(prepErr.Error(), maxLastErrorChars)
	}
	runFailed := prepErr != nil || sent == 0

	status := "active"
	var next *time.Time
	if sc.Mode == "once" {
		if runFailed {
			status = "failed"
		} else {
			status = "done"
		}
	} else {
		n, nerr := NextRun(sc.CronExpr, now, s.loc)
		if nerr != nil {
			status = "failed"
			if errMsg == "" {
				errMsg = nerr.Error()
			}
		} else {
			next = n
		}
	}

	if mErr := s.db.MarkScheduleRun(ctx, id, now, next, status, errMsg); mErr != nil {
		s.log.Error("mark schedule run", "id", id, "err", mErr)
	}
	if errMsg != "" {
		s.log.Warn("schedule send failed", "id", id, "device", sc.DeviceID,
			"targets", len(targets), "sent", sent, "err", errMsg)
	} else {
		s.log.Info("schedule sent", "id", id, "device", sc.DeviceID,
			"targets", len(targets), "sent", sent, "status", status)
	}
	s.hub.Broadcast(realtime.EventSchedule, map[string]any{
		"id":      id,
		"name":    sc.Name,
		"status":  status,
		"error":   errMsg,
		"targets": len(targets),
		"sent":    sent,
		"sent_at": now.Format(time.RFC3339),
	})
	detail := fmt.Sprintf("id=%d name=%q status=%s terkirim=%d/%d", id, sc.Name, status, sent, len(targets))
	if errMsg != "" {
		detail += " error=" + errMsg
	}
	s.db.Log(ctx, "scheduler", "schedule.run", detail)
	if errMsg != "" {
		// Any failure still comes back to the caller, so the dashboard's
		// "jalankan sekarang" button reports a partial delivery instead of a
		// silent success -- the row's status says whether the run as a whole
		// counts as done.
		return errors.New(errMsg)
	}
	return nil
}

// targetsFor returns the destinations of one run, clamped to the cap.
//
// store.MaxScheduleTargets is enforced when a schedule is saved, so a longer
// list means a row edited straight in the database. Delivering to the first
// MaxScheduleTargets beats refusing the whole run, and the dropped ones come
// back as failures so last_error says plainly what did not go out.
func (s *Scheduler) targetsFor(sc *store.Schedule) []store.ScheduleTarget {
	targets := sc.EffectiveTargets()
	if len(targets) <= store.MaxScheduleTargets {
		return targets
	}
	s.log.Warn("schedule exceeds target cap, extra targets skipped",
		"id", sc.ID, "targets", len(targets), "cap", store.MaxScheduleTargets)
	return targets[:store.MaxScheduleTargets]
}

// mediaSender is the signature SendImage and SendDocument share, so
// prepareGraph can hand back whichever one this picture needs.
type mediaSender func(ctx context.Context, deviceID, toJID string, file wa.Attachment, caption, source string) (*store.Message, error)

// sendOne delivers the already-prepared message to a single destination.
func (s *Scheduler) sendOne(ctx context.Context, sc *store.Schedule, t store.ScheduleTarget,
	text string, att wa.Attachment, sendMedia mediaSender) error {
	switch sc.Kind {
	case store.ScheduleKindGraph:
		if _, err := sendMedia(ctx, sc.DeviceID, t.JID, att, text, store.SourceScheduled); err != nil {
			return fmt.Errorf("kirim grafik: %w", err)
		}
		return nil
	case store.ScheduleKindReport:
		if _, err := sendMedia(ctx, sc.DeviceID, t.JID, att, text, store.SourceScheduled); err != nil {
			return fmt.Errorf("kirim laporan: %w", err)
		}
		return nil
	}
	_, err := s.mgr.SendText(ctx, sc.DeviceID, t.JID, text, store.SourceScheduled)
	return err
}

// prepareGraph fetches the schedule's graph once and returns the attachment
// every destination of this run will receive, together with the send method it
// needs. Every failure path returns before any WhatsApp call, so a failed fetch
// costs the groups nothing; the error travels back to RunSchedule, which
// records it in last_error and leaves a cron schedule active for the next tick.
func (s *Scheduler) prepareGraph(ctx context.Context, sc *store.Schedule, now time.Time) (wa.Attachment, mediaSender, error) {
	if s.graphs == nil {
		return wa.Attachment{}, nil, errors.New("pengambil grafik tidak tersedia")
	}
	src, err := s.graphURLFor(ctx, sc)
	if err != nil {
		return wa.Attachment{}, nil, err
	}
	data, mime, err := s.FetchGraph(ctx, src)
	if err != nil {
		return wa.Attachment{}, nil, fmt.Errorf("ambil grafik: %w", err)
	}
	att := wa.Attachment{Name: graphFileName(sc.Name, mime, now), MIME: mime, Data: data}

	// The fetcher accepts any picture; WhatsApp only renders JPEG, PNG and
	// WebP inline. A Cacti graph is a PNG, but an export directory can hold a
	// GIF — and sending that as an image fails on every single run, after a
	// fetch that looked perfectly healthy. Arriving as a file beats not
	// arriving at all.
	send := mediaSender(s.mgr.SendImage)
	if !wa.IsImageMIME(mime) {
		s.log.Info("grafik bukan format yang bisa ditampilkan langsung, dikirim sebagai berkas",
			"schedule", sc.ID, "mime", mime)
		send = s.mgr.SendDocument
	}
	return att, send, nil
}

// graphURLFor decides which URL a graph schedule fetches.
//
// A schedule that names a graph id is built from the parts, against the one
// configured server: that is how every schedule written through the form
// looks. A schedule that carries only a pasted source_url is fetched exactly
// as it always was — there are such rows running in production and they are
// never rewritten, not here and not on save.
//
// A row with neither is a configuration error, not a crash and not a fetch of
// "": it comes back as an error, which RunSchedule records in last_error with
// nothing sent, the same way a bad URL already behaves.
func (s *Scheduler) graphURLFor(ctx context.Context, sc *store.Schedule) (string, error) {
	if strings.TrimSpace(sc.GraphID) != "" {
		url, err := cacti.GraphURL(s.db.GetSetting(ctx, settingCactiBaseURL, ""), sc.GraphID, sc.GraphRange)
		if err != nil {
			return "", fmt.Errorf("susun URL grafik: %w", err)
		}
		return url, nil
	}
	if src := strings.TrimSpace(sc.SourceURL); src != "" {
		return src, nil
	}
	return "", errors.New("jadwal grafik ini belum punya ID grafik maupun URL. " +
		"Isi ID grafik (local_graph_id) dan rentang waktunya pada jadwal, " +
		"dan alamat server Cacti di Pengaturan › Cacti")
}

// FetchGraph downloads one Cacti graph using the credentials currently stored
// in settings. It is also what the dashboard's "test" button should call, so
// the button exercises exactly the path a schedule takes — same client, same
// cookie jar, same verification that the answer really is an image.
func (s *Scheduler) FetchGraph(ctx context.Context, rawURL string) ([]byte, string, error) {
	if s.graphs == nil {
		return nil, "", errors.New("pengambil grafik tidak tersedia")
	}
	src := strings.TrimSpace(rawURL)
	if src == "" {
		return nil, "", errors.New("URL grafik masih kosong")
	}
	// Read the credentials on every run: one Cacti server, settings are the
	// single place they live, and an operator fixing them takes effect at once.
	s.graphs.Configure(
		s.db.GetSetting(ctx, settingCactiAuth, cacti.AuthNone),
		s.db.GetSetting(ctx, settingCactiUsername, ""),
		s.db.GetSetting(ctx, settingCactiPassword, ""),
	)
	return s.graphs.Fetch(ctx, src)
}

// graphFileName builds the filename stored with the outgoing message. It is
// cosmetic — wa.Attachment sanitises it and the bytes decide the real type —
// but a dated name makes the media folder readable months later.
func graphFileName(name, mime string, now time.Time) string {
	ext := ".png"
	switch mime {
	case "image/jpeg":
		ext = ".jpg"
	case "image/gif":
		ext = ".gif"
	case "image/webp":
		ext = ".webp"
	}
	slug := strings.Map(func(r rune) rune {
		switch {
		case r >= 'a' && r <= 'z', r >= '0' && r <= '9':
			return r
		case r >= 'A' && r <= 'Z':
			return r + 32
		case r == ' ' || r == '-' || r == '_':
			return '-'
		default:
			return -1
		}
	}, name)
	slug = strings.Trim(slug, "-")
	if slug == "" {
		slug = "grafik"
	}
	return slug + "-" + now.Format("20060102-1504") + ext
}

type senderCount struct {
	Name  string `json:"name"`
	Count int    `json:"count"`
}

// topSenders counts distinct senders and returns the busiest ones, highest first.
func topSenders(msgs []*store.Message, limit int) (int, []senderCount) {
	counts := map[string]*senderCount{}
	for _, m := range msgs {
		key := m.SenderJID
		name := strings.TrimSpace(m.SenderName)
		if m.FromMe {
			key = "me"
			if name == "" {
				name = "Saya"
			}
		}
		if key == "" {
			key = name
		}
		if name == "" {
			name = m.SenderJID
		}
		if name == "" {
			name = "Tidak dikenal"
		}
		if c, ok := counts[key]; ok {
			c.Count++
			if c.Name == m.SenderJID && name != m.SenderJID {
				c.Name = name
			}
		} else {
			counts[key] = &senderCount{Name: name, Count: 1}
		}
	}
	out := make([]senderCount, 0, len(counts))
	for _, c := range counts {
		out = append(out, *c)
	}
	sort.Slice(out, func(i, j int) bool {
		if out[i].Count != out[j].Count {
			return out[i].Count > out[j].Count
		}
		return out[i].Name < out[j].Name
	})
	n := len(out)
	if limit > 0 && len(out) > limit {
		out = out[:limit]
	}
	return n, out
}

func truncateRunes(str string, max int) string {
	r := []rune(str)
	if len(r) <= max {
		return str
	}
	return string(r[:max-1]) + "…"
}

// BuildReport summarises a chat window, stores the report, optionally delivers
// it to WhatsApp and broadcasts it.
//
// It is the single-group entry point the dashboard's "buat laporan" button
// uses, and its behaviour is unchanged: one report, one destination (deliverJID,
// or the chat itself when that is empty), and a delivery that fails is logged
// and leaves delivered = 0 rather than failing the whole call. A scheduled job
// goes through RunReportJob instead, which runs this core once per source.
func (s *Scheduler) BuildReport(ctx context.Context, deviceID, chatJID string, from, to time.Time, prompt string, jobID *int64, deliverMode, deliverJID string) (*store.Report, error) {
	sends := 0
	rep, _, err := s.buildReportFor(ctx, deviceID, store.Target{JID: chatJID}, from, to, prompt, jobID,
		deliverMode, []store.Target{{JID: deliverJID}}, &sends)
	return rep, err
}

// buildReportFor summarises one source group and delivers that one report to
// every target. The per-target outcomes come back alongside the saved report
// so the caller can decide what a partial delivery means: RunReportJob folds
// them into the job's error, BuildReport ignores them as it always has.
//
// sends counts the WhatsApp messages this run has already sent, so the pacing
// spans the whole run rather than restarting at every source.
func (s *Scheduler) buildReportFor(ctx context.Context, deviceID string, src store.Target,
	from, to time.Time, prompt string, jobID *int64, deliverMode string,
	targets []store.Target, sends *int) (*store.Report, []sendOutcome, error) {
	chatJID := src.JID
	// The live chat name wins over the one stored on the job: a group renamed
	// since the job was saved should be reported under the name the operator
	// sees today. The stored name is the fallback for a group whose metadata
	// has never been synced, and the JID the fallback for neither.
	chatName := strings.TrimSpace(src.Name)
	if chatName == "" {
		chatName = chatJID
	}
	if c, err := s.db.ChatByJID(ctx, deviceID, chatJID); err == nil && c != nil && c.Name != "" {
		chatName = c.Name
	}
	msgs, err := s.db.MessagesInWindow(ctx, deviceID, chatJID, from, to)
	if err != nil {
		return nil, nil, fmt.Errorf("ambil pesan: %w", err)
	}

	participants, top := topSenders(msgs, topSenderLimit)
	topJSON, err := json.Marshal(top)
	if err != nil {
		topJSON = []byte("[]")
	}

	summary := emptySummary
	if len(msgs) > 0 {
		summary, err = s.engine.Summarize(ctx, chatName, msgs, prompt)
		if err != nil {
			return nil, nil, fmt.Errorf("ringkas percakapan: %w", err)
		}
	}

	rep := &store.Report{
		JobID:        jobID,
		DeviceID:     deviceID,
		ChatJID:      chatJID,
		ChatName:     chatName,
		PeriodStart:  from,
		PeriodEnd:    to,
		MessageCount: len(msgs),
		Participants: participants,
		Summary:      summary,
		TopSenders:   string(topJSON),
	}

	var outcomes []sendOutcome
	if deliverMode == "whatsapp" || deliverMode == "both" {
		text := fmt.Sprintf("*Laporan %s*\nPeriode: %s - %s\nPesan: %d\nPeserta: %d\n\n%s",
			chatName,
			from.In(s.loc).Format("02-01-2006 15:04"),
			to.In(s.loc).Format("02-01-2006 15:04"),
			rep.MessageCount, rep.Participants, summary)
		text = truncateRunes(text, maxReportChars)
		outcomes = s.deliverReport(ctx, deviceID, text,
			reportTargetsForSource(targets, store.Target{JID: chatJID, Name: chatName}), sends)
		// delivered records that this report reached a reader, not that it
		// reached all of them: the column is one bit and the per-target detail
		// lives in the job's error. Which readers missed out is there, named.
		for _, o := range outcomes {
			if o.err == nil {
				rep.Delivered = true
				break
			}
		}
	}

	if err := s.db.SaveReport(ctx, rep); err != nil {
		return nil, outcomes, fmt.Errorf("simpan laporan: %w", err)
	}
	s.log.Info("report built", "report", rep.ID, "device", deviceID, "chat", chatJID,
		"messages", rep.MessageCount, "participants", rep.Participants, "delivered", rep.Delivered)
	s.hub.Broadcast(realtime.EventReport, rep)
	s.db.Log(ctx, "scheduler", "report.build", fmt.Sprintf("report=%d chat=%s messages=%d", rep.ID, chatJID, rep.MessageCount))
	return rep, outcomes, nil
}

// reportTargetsForSource resolves the one destination a report job may leave
// unnamed. An empty deliver_jid has always meant "send the report back to the
// group it summarises"; with several sources that is per source, so the
// substitution happens here rather than once for the whole run.
func reportTargetsForSource(targets []store.Target, src store.Target) []store.Target {
	if len(targets) == 1 && strings.TrimSpace(targets[0].JID) == "" {
		return []store.Target{src}
	}
	return targets
}

// deliverReport sends one finished report to every destination, paced exactly
// as a multi-target schedule is, and collects what happened to each. One
// destination refusing the report must not cost the others theirs.
func (s *Scheduler) deliverReport(ctx context.Context, deviceID, text string,
	targets []store.Target, sends *int) []sendOutcome {
	out := make([]sendOutcome, 0, len(targets))
	for i, t := range targets {
		if *sends > 0 && !pause(ctx, s.sendDelay) {
			// Shutting down mid-run. Everything still unsent is recorded as
			// unsent rather than silently forgotten.
			for _, rest := range targets[i:] {
				out = append(out, sendOutcome{target: rest,
					err: errors.New("penjadwal berhenti sebelum laporan terkirim")})
			}
			return out
		}
		*sends++
		if _, err := s.mgr.SendText(ctx, deviceID, t.JID, text, store.SourceScheduled); err != nil {
			s.log.Warn("report delivery failed", "device", deviceID, "target", t.JID, "err", err)
			out = append(out, sendOutcome{target: t, err: err})
			continue
		}
		out = append(out, sendOutcome{target: t})
	}
	return out
}

// reportSourcesFor returns the groups one run summarises, clamped to the cap.
//
// store.MaxReportSources is enforced when a job is saved, so a longer list
// means a row edited straight in the database. Reporting on the first
// MaxReportSources beats refusing the whole run -- and the cap is about model
// calls, which is why it is far below the destination cap.
func (s *Scheduler) reportSourcesFor(job *store.ReportJob) []store.Target {
	sources := job.EffectiveSources()
	if len(sources) <= store.MaxReportSources {
		return sources
	}
	s.log.Warn("report job exceeds source cap, extra groups skipped",
		"id", job.ID, "sources", len(sources), "cap", store.MaxReportSources)
	return sources[:store.MaxReportSources]
}

// reportTargetsFor returns the destinations of one run, clamped to the cap.
func (s *Scheduler) reportTargetsFor(job *store.ReportJob) []store.Target {
	targets := job.EffectiveTargets()
	if len(targets) <= store.MaxReportTargets {
		return targets
	}
	s.log.Warn("report job exceeds target cap, extra targets skipped",
		"id", job.ID, "targets", len(targets), "cap", store.MaxReportTargets)
	return targets[:store.MaxReportTargets]
}

// RunReportJob builds one report per source group, delivers each of them to
// every destination, and schedules the job's next run.
//
// Sources are deliberately not blended into a single digest: three groups
// produce three reports and three rows in Laporan Grup, so a reader looking at
// the group with the problem can see which one it was. A source that cannot be
// summarised -- a group that was deleted, a model call that failed -- is
// recorded and skipped; the others still go out. The run's clock advances once
// whatever happened, and an enabled job stays enabled, so a bad morning never
// silently stops tomorrow's report.
//
// The report returned is the first one built, which is what the dashboard's
// "jalankan sekarang" button shows; any failure also comes back as an error,
// naming the group (and, inside it, the destination) that did not make it.
func (s *Scheduler) RunReportJob(ctx context.Context, id int64) (*store.Report, error) {
	job, err := s.db.ReportJobByID(ctx, id)
	if err != nil {
		return nil, fmt.Errorf("muat report job %d: %w", id, err)
	}
	now := time.Now().In(s.loc)
	hours := job.WindowHours
	if hours <= 0 {
		hours = 24
	}
	from := now.Add(-time.Duration(hours) * time.Hour)

	sources := s.reportSourcesFor(job)
	targets := s.reportTargetsFor(job)

	var first *store.Report
	outcomes := make([]sourceOutcome, 0, len(sources))
	sends := 0
	for i, src := range sources {
		if ctx.Err() != nil {
			for _, rest := range sources[i:] {
				outcomes = append(outcomes, sourceOutcome{source: rest,
					err: errors.New("penjadwal berhenti sebelum laporan dibuat")})
			}
			break
		}
		rep, sent, buildErr := s.buildReportFor(ctx, job.DeviceID, src, from, now, job.Prompt,
			&job.ID, job.DeliverMode, targets, &sends)
		srcErr := buildErr
		if srcErr == nil {
			if first == nil {
				first = rep
			}
			// The report exists; only some of its readers missed it. That is
			// still this group's failure as far as the job is concerned, and
			// the summary names the destinations inside the group's entry.
			if msg := summarizeFailures(sent); msg != "" {
				srcErr = errors.New(msg)
			}
		}
		outcomes = append(outcomes, sourceOutcome{source: src, err: srcErr})
	}

	// Once per run, not once per source: last_run_at is when the job ran, and
	// next_run_at is the next firing of its cron, neither of which has
	// anything to do with how many groups it covers. A failed source never
	// disables the job either -- tomorrow's run gets another chance.
	next, nerr := NextRun(job.CronExpr, now, s.loc)
	if nerr != nil {
		s.log.Warn("report job next run", "id", id, "err", nerr)
		next = nil
	}
	if mErr := s.db.MarkReportJobRun(ctx, id, now, next); mErr != nil {
		s.log.Error("mark report job run", "id", id, "err", mErr)
	}

	built := 0
	for _, o := range outcomes {
		if o.err == nil {
			built++
		}
	}
	errMsg := summarizeSourceFailures(outcomes)
	if errMsg != "" {
		s.log.Error("report job failed", "id", id, "sources", len(outcomes),
			"ok", built, "err", errMsg)
		s.db.Log(ctx, "scheduler", "report.failed",
			fmt.Sprintf("job=%d grup=%d/%d error=%s", id, built, len(outcomes), errMsg))
		return first, errors.New(errMsg)
	}
	s.log.Info("report job finished", "id", id, "sources", len(outcomes),
		"targets", len(targets), "messages", sends)
	return first, nil
}
