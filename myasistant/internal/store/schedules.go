package store

import (
	"context"
	"database/sql"
	"errors"
	"time"
)

const scheduleCols = `id, device_id, name, target_jid, target_name, targets, message, kind, source_url, graph_id, graph_range, report_days, report_status, mode, run_at, cron_expr, status, last_run_at, next_run_at, run_count, last_error, created_by, created_at`

func scanSchedule(s interface{ Scan(...any) error }) (*Schedule, error) {
	var x Schedule
	var runAt, lastRun, nextRun, created, targets sql.NullString
	if err := s.Scan(&x.ID, &x.DeviceID, &x.Name, &x.TargetJID, &x.TargetName, &targets, &x.Message, &x.Kind, &x.SourceURL,
		&x.GraphID, &x.GraphRange, &x.ReportDays, &x.ReportStatus, &x.Mode, &runAt,
		&x.CronExpr, &x.Status, &lastRun, &nextRun, &x.RunCount, &x.LastError, &x.CreatedBy, &created); err != nil {
		return nil, err
	}
	// NULL as well as '': the column is NOT NULL DEFAULT '', but a row could
	// be hand-written, and a scan of NULL into a string would fail the query.
	x.Targets = decodeTargets(targets.String)
	x.RunAt = scanTime(runAt)
	x.LastRunAt = scanTime(lastRun)
	x.NextRunAt = scanTime(nextRun)
	x.CreatedAt = scanTimeValue(created)
	return &x, nil
}

// CreateSchedule inserts a scheduled message and sets its new id.
func (db *DB) CreateSchedule(ctx context.Context, s *Schedule) error {
	if s.Mode == "" {
		s.Mode = "once"
	}
	if s.Status == "" {
		s.Status = "active"
	}
	// An unset kind is a plain text schedule, the only thing that existed
	// before graphs; the column default says the same for rows written by hand.
	if s.Kind == "" {
		s.Kind = ScheduleKindText
	}
	if err := s.normalizeTargets(); err != nil {
		return err
	}
	ts := time.Now().UTC()
	res, err := db.ExecContext(ctx,
		`INSERT INTO schedules (device_id, name, target_jid, target_name, targets, message, kind, source_url, graph_id, graph_range,
			report_days, report_status, mode, run_at, cron_expr, status,
			last_run_at, next_run_at, run_count, last_error, created_by, created_at)
		 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`,
		s.DeviceID, s.Name, s.TargetJID, s.TargetName, encodeTargets(s.Targets), s.Message, s.Kind, s.SourceURL, s.GraphID, s.GraphRange,
		s.ReportDays, s.ReportStatus, s.Mode, nullTime(s.RunAt), s.CronExpr, s.Status,
		nullTime(s.LastRunAt), nullTime(s.NextRunAt), s.RunCount, s.LastError, s.CreatedBy, formatTime(ts))
	if err != nil {
		return err
	}
	id, err := res.LastInsertId()
	if err != nil {
		return err
	}
	s.ID = id
	s.CreatedAt = ts
	return nil
}

// UpdateSchedule rewrites the editable fields of a schedule.
func (db *DB) UpdateSchedule(ctx context.Context, s *Schedule) error {
	if err := s.normalizeTargets(); err != nil {
		return err
	}
	_, err := db.ExecContext(ctx,
		`UPDATE schedules SET device_id = ?, name = ?, target_jid = ?, target_name = ?, targets = ?, message = ?, kind = ?,
			source_url = ?, graph_id = ?, graph_range = ?, report_days = ?, report_status = ?,
			mode = ?, run_at = ?, cron_expr = ?, status = ?,
			next_run_at = ? WHERE id = ?`,
		s.DeviceID, s.Name, s.TargetJID, s.TargetName, encodeTargets(s.Targets), s.Message, s.Kind, s.SourceURL, s.GraphID, s.GraphRange,
		s.ReportDays, s.ReportStatus, s.Mode,
		nullTime(s.RunAt), s.CronExpr, s.Status, nullTime(s.NextRunAt), s.ID)
	return err
}

// DeleteSchedule removes a schedule.
func (db *DB) DeleteSchedule(ctx context.Context, id int64) error {
	_, err := db.ExecContext(ctx, `DELETE FROM schedules WHERE id = ?`, id)
	return err
}

// ScheduleByID loads one schedule.
func (db *DB) ScheduleByID(ctx context.Context, id int64) (*Schedule, error) {
	row := db.QueryRowContext(ctx, `SELECT `+scheduleCols+` FROM schedules WHERE id = ?`, id)
	s, err := scanSchedule(row)
	if errors.Is(err, sql.ErrNoRows) {
		return nil, ErrNotFound
	}
	return s, err
}

// ListSchedules returns schedules, optionally filtered by device and status.
func (db *DB) ListSchedules(ctx context.Context, deviceID, status string) ([]*Schedule, error) {
	q := `SELECT ` + scheduleCols + ` FROM schedules WHERE 1 = 1`
	args := []any{}
	if deviceID != "" {
		q += ` AND device_id = ?`
		args = append(args, deviceID)
	}
	if status != "" {
		q += ` AND status = ?`
		args = append(args, status)
	}
	q += ` ORDER BY COALESCE(next_run_at, run_at, created_at) ASC, id DESC`
	rows, err := db.QueryContext(ctx, q, args...)
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	out := []*Schedule{}
	for rows.Next() {
		s, err := scanSchedule(rows)
		if err != nil {
			return nil, err
		}
		out = append(out, s)
	}
	return out, rows.Err()
}

// DueSchedules returns active schedules that should fire at or before the given time.
func (db *DB) DueSchedules(ctx context.Context, at time.Time) ([]*Schedule, error) {
	ts := formatTime(at)
	rows, err := db.QueryContext(ctx,
		`SELECT `+scheduleCols+` FROM schedules WHERE status = 'active' AND (
			(next_run_at IS NOT NULL AND next_run_at <= ?)
			OR (next_run_at IS NULL AND mode = 'once' AND run_at IS NOT NULL AND run_at <= ?))
		 ORDER BY COALESCE(next_run_at, run_at) ASC`, ts, ts)
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	out := []*Schedule{}
	for rows.Next() {
		s, err := scanSchedule(rows)
		if err != nil {
			return nil, err
		}
		out = append(out, s)
	}
	return out, rows.Err()
}

// MarkScheduleRun records an execution and the follow-up state.
func (db *DB) MarkScheduleRun(ctx context.Context, id int64, ranAt time.Time, next *time.Time, status, errMsg string) error {
	_, err := db.ExecContext(ctx,
		`UPDATE schedules SET run_count = run_count + 1, last_run_at = ?, next_run_at = ?, status = ?, last_error = ? WHERE id = ?`,
		formatTime(ranAt), nullTime(next), status, errMsg, id)
	return err
}
