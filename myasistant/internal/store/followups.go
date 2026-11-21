package store

import (
	"context"
	"database/sql"
	"errors"
	"strings"
	"time"
)

// Followup is one customer problem on the "Tindak Lanjut" list.
//
// It is written by the bot after a conversation that looked like a complaint
// (and always after an escalation), and by an operator by hand. The customer
// columns are denormalised on purpose: the row has to stay readable after the
// chat is cleaned up or the billing link expires, and the page is a table
// that is searched by exactly these fields.
type Followup struct {
	ID           int64  `json:"id"`
	ChatID       int64  `json:"chat_id"`
	DeviceID     string `json:"device_id"`
	ChatJID      string `json:"chat_jid"`
	EscalationID *int64 `json:"escalation_id"`

	Phone        string `json:"phone"`
	CustomerID   string `json:"customer_id"`
	CustomerName string `json:"customer_name"`
	Address      string `json:"address"`
	Area         string `json:"area"`

	// What the systems said the last time they were asked. ConnStatus is
	// "online", "offline" or "" (not checked / unknown); Signal is the ONU
	// optical level as billing reports it ("-24.1 dBm"); LastSeen is free
	// text because billing's own wording ("2 jam lalu", a timestamp) is what
	// the technician will compare against.
	IP         string     `json:"ip"`
	ConnStatus string     `json:"conn_status"`
	LastSeen   string     `json:"last_seen"`
	Signal     string     `json:"signal"`
	CheckedAt  *time.Time `json:"checked_at"`

	Category string `json:"category"` // gangguan | tagihan | permintaan | lainnya
	// Kind is the problem type within the category (putus_total, redaman,
	// pppoe, lambat, perangkat, kabel, listrik, isolir, lainnya); Cause is
	// the root cause in one line. Both feed the chat report.
	Kind        string `json:"kind"`
	Cause       string `json:"cause"`
	Priority    string `json:"priority"` // tinggi | sedang | rendah
	Issue       string `json:"issue"`
	SystemCheck string `json:"system_check"`
	Suggestion  string `json:"suggestion"`
	// NeedsVisit is true when the problem realistically needs a technician on
	// site (cabling, device swap, physical attenuation) rather than a remote
	// fix. It feeds the chat report's "perlu kunjungan" breakdown.
	NeedsVisit bool `json:"needs_visit"`

	Status     string     `json:"status"` // open | progress | done
	Note       string     `json:"note"`
	Source     string     `json:"source"` // ai | escalation | manual
	CreatedAt  time.Time  `json:"created_at"`
	UpdatedAt  time.Time  `json:"updated_at"`
	ResolvedAt *time.Time `json:"resolved_at"`
	ResolvedBy string     `json:"resolved_by"`
	// StatusSince is when the row entered its current status. The automatic
	// close (open after 2x24 h, progress after 1x24 h) counts from here.
	StatusSince time.Time `json:"status_since"`
}

// Followup statuses.
const (
	FollowupOpen     = "open"
	FollowupProgress = "progress"
	FollowupDone     = "done"
)

// ValidFollowupStatus reports whether s is one of the three states.
func ValidFollowupStatus(s string) bool {
	switch s {
	case FollowupOpen, FollowupProgress, FollowupDone:
		return true
	}
	return false
}

const followupCols = `id, chat_id, device_id, chat_jid, escalation_id, phone, customer_id, customer_name, address, area,
	ip, conn_status, last_seen, signal, checked_at, category, priority, issue, system_check, suggestion,
	status, note, source, created_at, updated_at, resolved_at, resolved_by, kind, cause, status_since, needs_visit,
	(SELECT cl.name FROM customer_links cl WHERE (followups.phone <> '' AND cl.phone = followups.phone) OR (followups.chat_jid <> '' AND cl.chat_jid = followups.chat_jid) LIMIT 1),
	(SELECT cl.customer_id FROM customer_links cl WHERE (followups.phone <> '' AND cl.phone = followups.phone) OR (followups.chat_jid <> '' AND cl.chat_jid = followups.chat_jid) LIMIT 1),
	(SELECT cl.expires_at FROM customer_links cl WHERE (followups.phone <> '' AND cl.phone = followups.phone) OR (followups.chat_jid <> '' AND cl.chat_jid = followups.chat_jid) LIMIT 1)`

func scanFollowup(s interface{ Scan(...any) error }) (*Followup, error) {
	var f Followup
	var esc sql.NullInt64
	var needsVisit sql.NullInt64
	var checked, created, updated, resolved, since, linkName, linkID, linkExp sql.NullString
	if err := s.Scan(&f.ID, &f.ChatID, &f.DeviceID, &f.ChatJID, &esc, &f.Phone, &f.CustomerID, &f.CustomerName,
		&f.Address, &f.Area, &f.IP, &f.ConnStatus, &f.LastSeen, &f.Signal, &checked, &f.Category, &f.Priority,
		&f.Issue, &f.SystemCheck, &f.Suggestion, &f.Status, &f.Note, &f.Source, &created, &updated, &resolved,
		&f.ResolvedBy, &f.Kind, &f.Cause, &since, &needsVisit, &linkName, &linkID, &linkExp); err != nil {
		return nil, err
	}
	f.NeedsVisit = needsVisit.Int64 == 1
	// Once billing has recognised the number, its account name and ID win
	// over whatever was stored when the row was written (often the WhatsApp
	// push name), so the work list and the reports read the same as billing.
	// A lapsed verification no longer vouches for the name.
	if exp := scanTime(linkExp); exp == nil || exp.After(time.Now()) {
		if n := strings.TrimSpace(linkName.String); n != "" {
			f.CustomerName = n
		}
		if id := strings.TrimSpace(linkID.String); id != "" {
			f.CustomerID = id
		}
	}
	if esc.Valid {
		v := esc.Int64
		f.EscalationID = &v
	}
	f.CheckedAt = scanTime(checked)
	f.CreatedAt = scanTimeValue(created)
	f.UpdatedAt = scanTimeValue(updated)
	f.ResolvedAt = scanTime(resolved)
	f.StatusSince = scanTimeValue(since)
	if f.StatusSince.IsZero() {
		f.StatusSince = f.UpdatedAt
	}
	return &f, nil
}

func nullInt(p *int64) any {
	if p == nil {
		return nil
	}
	return *p
}

// CreateFollowup inserts the row and fills in id and timestamps.
func (db *DB) CreateFollowup(ctx context.Context, f *Followup) error {
	if f.Status == "" {
		f.Status = FollowupOpen
	}
	if f.Source == "" {
		f.Source = "ai"
	}
	ts := time.Now()
	f.CreatedAt, f.UpdatedAt = ts, ts
	res, err := db.ExecContext(ctx,
		`INSERT INTO followups (chat_id, device_id, chat_jid, escalation_id, phone, customer_id, customer_name, address, area,
			ip, conn_status, last_seen, signal, checked_at, category, priority, issue, system_check, suggestion,
			status, note, source, created_at, updated_at, resolved_at, resolved_by, kind, cause, status_since, needs_visit)
		 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`,
		f.ChatID, f.DeviceID, f.ChatJID, nullInt(f.EscalationID), f.Phone, f.CustomerID, f.CustomerName, f.Address, f.Area,
		f.IP, f.ConnStatus, f.LastSeen, f.Signal, nullTime(f.CheckedAt), f.Category, f.Priority, f.Issue, f.SystemCheck, f.Suggestion,
		f.Status, f.Note, f.Source, formatTime(ts), formatTime(ts), nullTime(f.ResolvedAt), f.ResolvedBy, f.Kind, f.Cause, formatTime(ts), boolInt(f.NeedsVisit))
	if err != nil {
		return err
	}
	f.StatusSince = ts
	f.ID, _ = res.LastInsertId()
	return nil
}

// UpdateFollowup rewrites every editable column of the row.
func (db *DB) UpdateFollowup(ctx context.Context, f *Followup) error {
	if !ValidFollowupStatus(f.Status) {
		return errors.New("status tindak lanjut tidak valid")
	}
	f.UpdatedAt = time.Now()
	_, err := db.ExecContext(ctx,
		`UPDATE followups SET chat_id = ?, device_id = ?, chat_jid = ?, escalation_id = ?, phone = ?, customer_id = ?,
			customer_name = ?, address = ?, area = ?, ip = ?, conn_status = ?, last_seen = ?, signal = ?, checked_at = ?,
			category = ?, priority = ?, issue = ?, system_check = ?, suggestion = ?, status = ?, note = ?, source = ?,
			updated_at = ?, resolved_at = ?, resolved_by = ?, kind = ?, cause = ?, needs_visit = ?,
			status_since = CASE WHEN status = ? THEN status_since ELSE ? END
		 WHERE id = ?`,
		f.ChatID, f.DeviceID, f.ChatJID, nullInt(f.EscalationID), f.Phone, f.CustomerID,
		f.CustomerName, f.Address, f.Area, f.IP, f.ConnStatus, f.LastSeen, f.Signal, nullTime(f.CheckedAt),
		f.Category, f.Priority, f.Issue, f.SystemCheck, f.Suggestion, f.Status, f.Note, f.Source,
		formatTime(f.UpdatedAt), nullTime(f.ResolvedAt), f.ResolvedBy, f.Kind, f.Cause, boolInt(f.NeedsVisit),
		f.Status, formatTime(f.UpdatedAt), f.ID)
	return err
}

// SetFollowupStatus moves one row between open, progress and done. Closing
// records who and when; reopening clears both.
func (db *DB) SetFollowupStatus(ctx context.Context, id int64, status, by, note string) error {
	if !ValidFollowupStatus(status) {
		return errors.New("status tindak lanjut tidak valid")
	}
	ts := time.Now()
	var resolved any
	if status == FollowupDone {
		resolved = formatTime(ts)
	} else {
		by = ""
	}
	// status_since only moves when the status really changes; SQLite evaluates
	// the right-hand `status` against the row as it was.
	q := `UPDATE followups SET status = ?, updated_at = ?, resolved_at = ?, resolved_by = ?,
		status_since = CASE WHEN status = ? THEN status_since ELSE ? END`
	args := []any{status, formatTime(ts), resolved, by, status, formatTime(ts)}
	if strings.TrimSpace(note) != "" {
		q += `, note = ?`
		args = append(args, strings.TrimSpace(note))
	}
	q += ` WHERE id = ?`
	args = append(args, id)
	res, err := db.ExecContext(ctx, q, args...)
	if err != nil {
		return err
	}
	if n, _ := res.RowsAffected(); n == 0 {
		return sql.ErrNoRows
	}
	return nil
}

// FollowupByID returns one row.
func (db *DB) FollowupByID(ctx context.Context, id int64) (*Followup, error) {
	return scanFollowup(db.QueryRowContext(ctx, `SELECT `+followupCols+` FROM followups WHERE id = ?`, id))
}

// OpenFollowupForChat returns the newest row of a chat that is not done, or
// nil. The bot updates that row instead of opening a second one for the same
// problem on every message.
func (db *DB) OpenFollowupForChat(ctx context.Context, chatID int64) (*Followup, error) {
	f, err := scanFollowup(db.QueryRowContext(ctx,
		`SELECT `+followupCols+` FROM followups WHERE chat_id = ? AND status != ? ORDER BY id DESC LIMIT 1`,
		chatID, FollowupDone))
	if errors.Is(err, sql.ErrNoRows) {
		return nil, nil
	}
	return f, err
}

// FollowupFilter narrows ListFollowups and CountFollowups. An empty Status
// means every status; "active" means open and progress together, which is
// what the page shows by default. From/To bound updated_at; zero means open
// ended. Offset and Limit page the result.
type FollowupFilter struct {
	Status   string
	Category string
	Priority string
	Conn     string // online | offline | none (never checked)
	Search   string
	From     time.Time
	To       time.Time
	Limit    int
	Offset   int
}

func (f FollowupFilter) where() (string, []any) {
	where := []string{"1 = 1"}
	args := []any{}
	switch f.Status {
	case "":
	case "active":
		where = append(where, "status != ?")
		args = append(args, FollowupDone)
	default:
		where = append(where, "status = ?")
		args = append(args, f.Status)
	}
	if f.Category != "" {
		where = append(where, "category = ?")
		args = append(args, f.Category)
	}
	if f.Priority != "" {
		where = append(where, "priority = ?")
		args = append(args, f.Priority)
	}
	switch f.Conn {
	case "":
	case "none":
		where = append(where, "conn_status = ''")
	default:
		where = append(where, "conn_status = ?")
		args = append(args, f.Conn)
	}
	if !f.From.IsZero() {
		where = append(where, "updated_at >= ?")
		args = append(args, formatTime(f.From))
	}
	if !f.To.IsZero() {
		where = append(where, "updated_at <= ?")
		args = append(args, formatTime(f.To))
	}
	if q := strings.TrimSpace(f.Search); q != "" {
		like := "%" + strings.ToLower(q) + "%"
		where = append(where, `(lower(customer_id) LIKE ? OR lower(customer_name) LIKE ? OR phone LIKE ? OR lower(address) LIKE ?
			OR lower(area) LIKE ? OR lower(issue) LIKE ? OR ip LIKE ? OR lower(system_check) LIKE ? OR lower(suggestion) LIKE ? OR lower(note) LIKE ? OR lower(cause) LIKE ?)`)
		for i := 0; i < 11; i++ {
			args = append(args, like)
		}
	}
	return strings.Join(where, " AND "), args
}

// ListFollowups returns one page of rows: open first, then in progress, then
// done, newest-updated first within each. Search is a case-folded substring
// match over the customer and problem columns.
func (db *DB) ListFollowups(ctx context.Context, f FollowupFilter) ([]*Followup, error) {
	where, args := f.where()
	limit := f.Limit
	if limit <= 0 || limit > 2000 {
		limit = 500
	}
	offset := f.Offset
	if offset < 0 {
		offset = 0
	}
	args = append(args, limit, offset)
	rows, err := db.QueryContext(ctx,
		`SELECT `+followupCols+` FROM followups WHERE `+where+
			` ORDER BY CASE status WHEN 'open' THEN 0 WHEN 'progress' THEN 1 ELSE 2 END, updated_at DESC, id DESC LIMIT ? OFFSET ?`,
		args...)
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	out := []*Followup{}
	for rows.Next() {
		x, err := scanFollowup(rows)
		if err != nil {
			return nil, err
		}
		out = append(out, x)
	}
	return out, rows.Err()
}

// CountFollowups is the total behind a filtered page.
func (db *DB) CountFollowups(ctx context.Context, f FollowupFilter) (int, error) {
	where, args := f.where()
	return db.count(ctx, `SELECT COUNT(*) FROM followups WHERE `+where, args...)
}

// CountOpenFollowups is the sidebar badge.
func (db *DB) CountOpenFollowups(ctx context.Context) (int, error) {
	return db.count(ctx, `SELECT COUNT(*) FROM followups WHERE status != ?`, FollowupDone)
}

// Automatic close, so the work list does not pile up: an open row nobody
// touched for FollowupOpenMaxAge, or a progress row (the operator already gave
// the customer a plan: a visit tomorrow, a repair under way, a mass outage)
// for FollowupProgressMaxAge, is marked done by the system.
const (
	FollowupOpenMaxAge     = 48 * time.Hour
	FollowupProgressMaxAge = 24 * time.Hour
	FollowupAutoCloseBy    = "sistem"
)

// AutoCloseFollowups closes rows whose status outlived its limit as of now and
// returns the rows it closed, already reloaded, so the caller can announce them.
func (db *DB) AutoCloseFollowups(ctx context.Context, now time.Time) ([]*Followup, error) {
	type rule struct {
		status string
		maxAge time.Duration
		label  string
	}
	rules := []rule{
		{FollowupOpen, FollowupOpenMaxAge, "2x24 jam"},
		{FollowupProgress, FollowupProgressMaxAge, "1x24 jam"},
	}
	var closed []*Followup
	for _, r := range rules {
		cutoff := formatTime(now.Add(-r.maxAge))
		rows, err := db.QueryContext(ctx,
			`SELECT id, note FROM followups WHERE status = ? AND COALESCE(NULLIF(status_since, ''), updated_at) <= ?`, r.status, cutoff)
		if err != nil {
			return closed, err
		}
		type hit struct {
			id   int64
			note string
		}
		var hits []hit
		for rows.Next() {
			var h hit
			if err := rows.Scan(&h.id, &h.note); err != nil {
				rows.Close()
				return closed, err
			}
			hits = append(hits, h)
		}
		rows.Close()
		for _, h := range hits {
			note := "Ditutup otomatis: status " + followupStatusWord(r.status) + " sudah lewat " + r.label
			if strings.TrimSpace(h.note) != "" {
				note = strings.TrimSpace(h.note) + " | " + note
			}
			if err := db.SetFollowupStatus(ctx, h.id, FollowupDone, FollowupAutoCloseBy, note); err != nil {
				return closed, err
			}
			f, err := db.FollowupByID(ctx, h.id)
			if err != nil {
				return closed, err
			}
			closed = append(closed, f)
		}
	}
	return closed, nil
}

// MarkFollowupInProgress moves the chat's open row to progress because a human
// just gave the customer a plan. The reply itself is kept as the note when the
// row has none yet, so the table shows what was promised. Rows already in
// progress or done are left alone. Returns the updated row, or nil when
// nothing changed.
func (db *DB) MarkFollowupInProgress(ctx context.Context, chatID int64, solution, by string) (*Followup, error) {
	row, err := db.OpenFollowupForChat(ctx, chatID)
	if err != nil || row == nil || row.Status != FollowupOpen {
		return nil, err
	}
	note := ""
	if strings.TrimSpace(row.Note) == "" {
		note = strings.TrimSpace(solution)
		if by != "" {
			note = "Solusi " + by + ": " + note
		}
		if r := []rune(note); len(r) > 300 {
			note = string(r[:300]) + "…"
		}
	}
	if err := db.SetFollowupStatus(ctx, row.ID, FollowupProgress, "", note); err != nil {
		return nil, err
	}
	return db.FollowupByID(ctx, row.ID)
}

func followupStatusWord(s string) string {
	switch s {
	case FollowupOpen:
		return "terbuka"
	case FollowupProgress:
		return "diproses"
	case FollowupDone:
		return "selesai"
	}
	return s
}

// DeleteFollowup removes one row.
func (db *DB) DeleteFollowup(ctx context.Context, id int64) error {
	res, err := db.ExecContext(ctx, `DELETE FROM followups WHERE id = ?`, id)
	if err != nil {
		return err
	}
	if n, _ := res.RowsAffected(); n == 0 {
		return sql.ErrNoRows
	}
	return nil
}
