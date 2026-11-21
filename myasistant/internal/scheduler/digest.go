package scheduler

import (
	"context"
	"sort"
	"strconv"
	"strings"
	"time"
)

// The supervisor digest fires at operator-chosen times of day, read from the
// settings on every tick so a changed time takes effect without a restart. It
// deliberately does not use a report_jobs row: the digest has one audience
// (the supervisor numbers), one source (every customer the bot answered) and
// one knob (when), and a row with sources, targets and a cron expression
// would make the operator fill in things the feature already knows.
const (
	settingDigestEnabled = "supervisor.digest_enabled"      // "true" | "false"
	settingDigestTimes   = "supervisor.digest_times"        // "08:00, 17:00"
	settingDigestWindow  = "supervisor.digest_window_hours" // 1..168
	settingDigestLastRun = "supervisor.digest_last_run"     // RFC3339, written by the scheduler

	defaultDigestWindow = 24
	// digestGrace is how long after a chosen time a missed firing is still
	// sent. A gateway restarted at 17:20 should still send the 17:00 digest;
	// one restarted the next morning should not send yesterday evening's.
	digestGrace = 3 * time.Hour
)

// ParseDigestTimes turns "08:00, 17:30" into minutes past midnight, sorted
// and de-duplicated. The dashboard uses it to validate the field, so what it
// accepts is exactly what the scheduler fires on.
func ParseDigestTimes(raw string) ([]int, error) {
	seen := map[int]bool{}
	var out []int
	for _, part := range strings.FieldsFunc(raw, func(r rune) bool { return r == ',' || r == ';' || r == '\n' || r == ' ' }) {
		hh, mm, ok := strings.Cut(strings.TrimSpace(part), ":")
		if !ok {
			return nil, errInvalidTime(part)
		}
		h, err1 := strconv.Atoi(hh)
		m, err2 := strconv.Atoi(mm)
		if err1 != nil || err2 != nil || h < 0 || h > 23 || m < 0 || m > 59 {
			return nil, errInvalidTime(part)
		}
		if v := h*60 + m; !seen[v] {
			seen[v] = true
			out = append(out, v)
		}
	}
	sort.Ints(out)
	return out, nil
}

type errInvalidTime string

func (e errInvalidTime) Error() string {
	return "jam laporan \"" + string(e) + "\" tidak valid, pakai format JJ:MM seperti 17:00"
}

// FormatDigestTimes is the inverse of ParseDigestTimes, in the form the
// settings store keeps.
func FormatDigestTimes(mins []int) string {
	parts := make([]string, 0, len(mins))
	for _, v := range mins {
		parts = append(parts, pad2(v/60)+":"+pad2(v%60))
	}
	return strings.Join(parts, ", ")
}

func pad2(n int) string {
	if n < 10 {
		return "0" + strconv.Itoa(n)
	}
	return strconv.Itoa(n)
}

// digestDue returns the most recent configured moment that has passed, is
// newer than the last firing and still inside the grace period. The second
// result is false when nothing is due.
func digestDue(times []int, now, last time.Time, loc *time.Location) (time.Time, bool) {
	n := now.In(loc)
	var due time.Time
	found := false
	// Today's and yesterday's slots: a 23:30 digest checked at 00:10 is
	// yesterday's slot and must still count.
	for _, day := range []time.Time{n.AddDate(0, 0, -1), n} {
		for _, v := range times {
			at := time.Date(day.Year(), day.Month(), day.Day(), v/60, v%60, 0, 0, loc)
			if at.After(n) || !at.After(last) || n.Sub(at) > digestGrace {
				continue
			}
			if !found || at.After(due) {
				due, found = at, true
			}
		}
	}
	return due, found
}

// runDueDigest is the per-tick check.
func (s *Scheduler) runDueDigest(ctx context.Context) {
	if s.engine == nil || s.db.GetSetting(ctx, settingDigestEnabled, "false") != "true" {
		return
	}
	times, err := ParseDigestTimes(s.db.GetSetting(ctx, settingDigestTimes, "17:00"))
	if err != nil || len(times) == 0 {
		return
	}
	var last time.Time
	if raw := strings.TrimSpace(s.db.GetSetting(ctx, settingDigestLastRun, "")); raw != "" {
		if t, err := time.Parse(time.RFC3339, raw); err == nil {
			last = t
		}
	}
	at, ok := digestDue(times, time.Now(), last, s.loc)
	if !ok {
		return
	}
	// Written before the send: a gateway that cannot reach WhatsApp must not
	// retry the same digest every minute for three hours.
	if err := s.db.SetSetting(ctx, settingDigestLastRun, at.Format(time.RFC3339)); err != nil {
		s.log.Error("digest: gagal mencatat waktu kirim", "err", err)
		return
	}
	window := s.DigestWindow(ctx)
	res, err := s.engine.SendSupervisorDigest(ctx, at.Add(-window), at)
	if err != nil {
		s.log.Error("digest: laporan supervisor gagal", "at", at, "err", err)
		return
	}
	s.log.Info("digest: laporan supervisor terkirim", "at", at, "to", len(res.Sent), "chats", res.Chats)
}

// DigestWindow is the configured look-back, clamped to something sensible.
func (s *Scheduler) DigestWindow(ctx context.Context) time.Duration {
	h, err := strconv.Atoi(strings.TrimSpace(s.db.GetSetting(ctx, settingDigestWindow, "")))
	if err != nil || h < 1 || h > 168 {
		h = defaultDigestWindow
	}
	return time.Duration(h) * time.Hour
}
