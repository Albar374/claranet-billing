package store

import (
	"context"
	"database/sql"
	"errors"
	"strings"
	"time"
)

const reportJobCols = `id, device_id, name, chat_jid, chat_name, cron_expr, window_hours, prompt, deliver_mode, deliver_jid, enabled, last_run_at, next_run_at, created_at, sources, targets`

func scanReportJob(s interface{ Scan(...any) error }) (*ReportJob, error) {
	var j ReportJob
	var enabled int
	var lastRun, nextRun, created, sources, targets sql.NullString
	if err := s.Scan(&j.ID, &j.DeviceID, &j.Name, &j.ChatJID, &j.ChatName, &j.CronExpr, &j.WindowHours, &j.Prompt,
		&j.DeliverMode, &j.DeliverJID, &enabled, &lastRun, &nextRun, &created, &sources, &targets); err != nil {
		return nil, err
	}
	j.Enabled = enabled == 1
	// NULL as well as '': the columns are NOT NULL DEFAULT '', but a row could
	// be hand-written, and a scan of NULL into a string would fail the query.
	j.Sources = decodeTargets(sources.String)
	j.Targets = decodeTargets(targets.String)
	j.LastRunAt = scanTime(lastRun)
	j.NextRunAt = scanTime(nextRun)
	j.CreatedAt = scanTimeValue(created)
	return &j, nil
}

// CreateReportJob inserts a recurring report job and sets its new id.
func (db *DB) CreateReportJob(ctx context.Context, j *ReportJob) error {
	if j.DeliverMode == "" {
		j.DeliverMode = "dashboard"
	}
	if j.WindowHours <= 0 {
		j.WindowHours = 24
	}
	if j.CronExpr == "" {
		j.CronExpr = "0 17 * * *"
	}
	if err := j.normalizeLists(); err != nil {
		return err
	}
	ts := time.Now().UTC()
	res, err := db.ExecContext(ctx,
		`INSERT INTO report_jobs (device_id, name, chat_jid, chat_name, cron_expr, window_hours, prompt, deliver_mode,
			deliver_jid, enabled, last_run_at, next_run_at, created_at, sources, targets)
		 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`,
		j.DeviceID, j.Name, j.ChatJID, j.ChatName, j.CronExpr, j.WindowHours, j.Prompt, j.DeliverMode,
		j.DeliverJID, boolInt(j.Enabled), nullTime(j.LastRunAt), nullTime(j.NextRunAt), formatTime(ts),
		encodeTargets(j.Sources), encodeTargets(j.Targets))
	if err != nil {
		return err
	}
	id, err := res.LastInsertId()
	if err != nil {
		return err
	}
	j.ID = id
	j.CreatedAt = ts
	return nil
}

// UpdateReportJob rewrites the editable fields of a report job.
func (db *DB) UpdateReportJob(ctx context.Context, j *ReportJob) error {
	if err := j.normalizeLists(); err != nil {
		return err
	}
	_, err := db.ExecContext(ctx,
		`UPDATE report_jobs SET device_id = ?, name = ?, chat_jid = ?, chat_name = ?, cron_expr = ?, window_hours = ?,
			prompt = ?, deliver_mode = ?, deliver_jid = ?, enabled = ?, next_run_at = ?, sources = ?, targets = ?
		 WHERE id = ?`,
		j.DeviceID, j.Name, j.ChatJID, j.ChatName, j.CronExpr, j.WindowHours,
		j.Prompt, j.DeliverMode, j.DeliverJID, boolInt(j.Enabled), nullTime(j.NextRunAt),
		encodeTargets(j.Sources), encodeTargets(j.Targets), j.ID)
	return err
}

// DeleteReportJob removes a report job.
func (db *DB) DeleteReportJob(ctx context.Context, id int64) error {
	_, err := db.ExecContext(ctx, `DELETE FROM report_jobs WHERE id = ?`, id)
	return err
}

// ReportJobByID loads one report job.
func (db *DB) ReportJobByID(ctx context.Context, id int64) (*ReportJob, error) {
	row := db.QueryRowContext(ctx, `SELECT `+reportJobCols+` FROM report_jobs WHERE id = ?`, id)
	j, err := scanReportJob(row)
	if errors.Is(err, sql.ErrNoRows) {
		return nil, ErrNotFound
	}
	return j, err
}

func (db *DB) queryReportJobs(ctx context.Context, q string, args ...any) ([]*ReportJob, error) {
	rows, err := db.QueryContext(ctx, q, args...)
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	out := []*ReportJob{}
	for rows.Next() {
		j, err := scanReportJob(rows)
		if err != nil {
			return nil, err
		}
		out = append(out, j)
	}
	return out, rows.Err()
}

// ListReportJobs returns report jobs, optionally filtered by device.
func (db *DB) ListReportJobs(ctx context.Context, deviceID string) ([]*ReportJob, error) {
	q := `SELECT ` + reportJobCols + ` FROM report_jobs`
	args := []any{}
	if deviceID != "" {
		q += ` WHERE device_id = ?`
		args = append(args, deviceID)
	}
	q += ` ORDER BY id DESC`
	return db.queryReportJobs(ctx, q, args...)
}

// DueReportJobs returns enabled jobs whose next run is unset or has passed.
func (db *DB) DueReportJobs(ctx context.Context, at time.Time) ([]*ReportJob, error) {
	return db.queryReportJobs(ctx,
		`SELECT `+reportJobCols+` FROM report_jobs WHERE enabled = 1 AND (next_run_at IS NULL OR next_run_at <= ?) ORDER BY id`,
		formatTime(at))
}

// MarkReportJobRun records an execution and the next scheduled run.
func (db *DB) MarkReportJobRun(ctx context.Context, id int64, ranAt time.Time, next *time.Time) error {
	_, err := db.ExecContext(ctx, `UPDATE report_jobs SET last_run_at = ?, next_run_at = ? WHERE id = ?`,
		formatTime(ranAt), nullTime(next), id)
	return err
}

const reportCols = `id, job_id, device_id, chat_jid, chat_name, period_start, period_end, message_count, participants, summary, top_senders, delivered, created_at`

func scanReport(s interface{ Scan(...any) error }) (*Report, error) {
	var r Report
	var jobID sql.NullInt64
	var start, end, created sql.NullString
	var delivered int
	if err := s.Scan(&r.ID, &jobID, &r.DeviceID, &r.ChatJID, &r.ChatName, &start, &end, &r.MessageCount,
		&r.Participants, &r.Summary, &r.TopSenders, &delivered, &created); err != nil {
		return nil, err
	}
	if jobID.Valid {
		v := jobID.Int64
		r.JobID = &v
	}
	r.PeriodStart = scanTimeValue(start)
	r.PeriodEnd = scanTimeValue(end)
	r.Delivered = delivered == 1
	r.CreatedAt = scanTimeValue(created)
	return &r, nil
}

// SaveReport stores a generated report and sets its new id.
func (db *DB) SaveReport(ctx context.Context, r *Report) error {
	var jobID any
	if r.JobID != nil {
		jobID = *r.JobID
	}
	if r.TopSenders == "" {
		r.TopSenders = "[]"
	}
	ts := time.Now().UTC()
	res, err := db.ExecContext(ctx,
		`INSERT INTO reports (job_id, device_id, chat_jid, chat_name, period_start, period_end, message_count,
			participants, summary, top_senders, delivered, created_at)
		 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`,
		jobID, r.DeviceID, r.ChatJID, r.ChatName, formatTime(r.PeriodStart),
		formatTime(r.PeriodEnd), r.MessageCount, r.Participants, r.Summary, r.TopSenders,
		boolInt(r.Delivered), formatTime(ts))
	if err != nil {
		return err
	}
	id, err := res.LastInsertId()
	if err != nil {
		return err
	}
	r.ID = id
	r.CreatedAt = ts
	return nil
}

// ReportByID loads one report.
func (db *DB) ReportByID(ctx context.Context, id int64) (*Report, error) {
	row := db.QueryRowContext(ctx, `SELECT `+reportCols+` FROM reports WHERE id = ?`, id)
	r, err := scanReport(row)
	if errors.Is(err, sql.ErrNoRows) {
		return nil, ErrNotFound
	}
	return r, err
}

// ReportFilter narrows the generated-report listing. The zero value selects
// every report; Limit <= 0 keeps the historical default page of 50.
type ReportFilter struct {
	DeviceID string
	Search   string // group name or JID, case-insensitive substring
	Limit    int
	Offset   int
}

// escapeLike neutralises the LIKE wildcards in operator input so a search for
// "100%" looks for that text instead of matching every row. The result is
// still bound as a parameter; this only stops the pattern language leaking.
func escapeLike(s string) string {
	r := strings.NewReplacer(`\`, `\\`, `%`, `\%`, `_`, `\_`)
	return r.Replace(s)
}

// where builds the predicate shared by the listing and its count, so the two
// can never disagree about which rows belong to a page.
func (f ReportFilter) where() (string, []any) {
	q := ``
	args := []any{}
	if f.DeviceID != "" {
		q += ` AND device_id = ?`
		args = append(args, f.DeviceID)
	}
	if s := strings.TrimSpace(f.Search); s != "" {
		// The search has to reach rows no page has fetched yet, so it runs in
		// SQL rather than in the browser. chat_name is what the operator types;
		// chat_jid is what the list falls back to when a group has no name, so
		// searching matches what is actually on screen. SQLite's LIKE is
		// case-insensitive for ASCII, which is what the filter box needs.
		like := "%" + escapeLike(s) + "%"
		q += ` AND (chat_name LIKE ? ESCAPE '\' OR chat_jid LIKE ? ESCAPE '\')`
		args = append(args, like, like)
	}
	return q, args
}

// ListReports returns reports newest first, narrowed by the filter.
func (db *DB) ListReports(ctx context.Context, f ReportFilter) ([]*Report, error) {
	where, args := f.where()
	q := `SELECT ` + reportCols + ` FROM reports WHERE 1 = 1` + where
	limit, offset := f.Limit, f.Offset
	if limit <= 0 {
		limit = 50
	}
	if offset < 0 {
		offset = 0
	}
	q += ` ORDER BY created_at DESC, id DESC LIMIT ? OFFSET ?`
	args = append(args, limit, offset)
	rows, err := db.QueryContext(ctx, q, args...)
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	out := []*Report{}
	for rows.Next() {
		r, err := scanReport(rows)
		if err != nil {
			return nil, err
		}
		out = append(out, r)
	}
	return out, rows.Err()
}

// CountReports returns how many reports match the filter, ignoring Limit and
// Offset. Numbered pagination needs the size of the whole result set, and
// reports accumulate daily, so the client cannot derive it from one page.
func (db *DB) CountReports(ctx context.Context, f ReportFilter) (int, error) {
	where, args := f.where()
	var n int
	err := db.QueryRowContext(ctx, `SELECT COUNT(*) FROM reports WHERE 1 = 1`+where, args...).Scan(&n)
	if err != nil {
		return 0, err
	}
	return n, nil
}

// DeleteReport removes a report.
func (db *DB) DeleteReport(ctx context.Context, id int64) error {
	_, err := db.ExecContext(ctx, `DELETE FROM reports WHERE id = ?`, id)
	return err
}
