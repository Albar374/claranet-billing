package store

import (
	"context"
	"database/sql"
	"errors"
	"strings"
	"time"
)

// Prospect is someone who wrote in wanting a new installation. The bot opens
// the row from the conversation; sales moves it through the stages.
type Prospect struct {
	ID            int64      `json:"id"`
	ChatID        int64      `json:"chat_id"`
	DeviceID      string     `json:"device_id"`
	ChatJID       string     `json:"chat_jid"`
	Name          string     `json:"name"`
	Phone         string     `json:"phone"`
	Address       string     `json:"address"`
	Area          string     `json:"area"`
	Package       string     `json:"package"`
	Notes         string     `json:"notes"`
	Summary       string     `json:"summary"`
	Status        string     `json:"status"` // baru | dihubungi | survey | terpasang | batal
	Source        string     `json:"source"` // ai | manual
	Hits          int        `json:"hits"`
	LastMessageAt *time.Time `json:"last_message_at"`
	CreatedAt     time.Time  `json:"created_at"`
	UpdatedAt     time.Time  `json:"updated_at"`
}

// Prospect statuses, in pipeline order.
const (
	ProspectNew       = "baru"
	ProspectContacted = "dihubungi"
	ProspectSurvey    = "survey"
	ProspectInstalled = "terpasang"
	ProspectLost      = "batal"
)

func ValidProspectStatus(s string) bool {
	switch s {
	case ProspectNew, ProspectContacted, ProspectSurvey, ProspectInstalled, ProspectLost:
		return true
	}
	return false
}

const prospectCols = `id, chat_id, device_id, chat_jid, name, phone, address, area, package, notes, summary, status, source, hits,
	last_message_at, created_at, updated_at`

func scanProspect(s interface{ Scan(...any) error }) (*Prospect, error) {
	var p Prospect
	var last, created, updated sql.NullString
	if err := s.Scan(&p.ID, &p.ChatID, &p.DeviceID, &p.ChatJID, &p.Name, &p.Phone, &p.Address, &p.Area, &p.Package, &p.Notes,
		&p.Summary, &p.Status, &p.Source, &p.Hits, &last, &created, &updated); err != nil {
		return nil, err
	}
	p.LastMessageAt = scanTime(last)
	p.CreatedAt, p.UpdatedAt = scanTimeValue(created), scanTimeValue(updated)
	return &p, nil
}

// CreateProspect inserts a row.
func (db *DB) CreateProspect(ctx context.Context, p *Prospect) error {
	if p.Status == "" {
		p.Status = ProspectNew
	}
	if p.Source == "" {
		p.Source = "manual"
	}
	if p.Hits <= 0 {
		p.Hits = 1
	}
	ts := time.Now()
	p.CreatedAt, p.UpdatedAt = ts, ts
	res, err := db.ExecContext(ctx,
		`INSERT INTO prospects (chat_id, device_id, chat_jid, name, phone, address, area, package, notes, summary, status, source, hits,
			last_message_at, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`,
		p.ChatID, p.DeviceID, p.ChatJID, p.Name, p.Phone, p.Address, p.Area, p.Package, p.Notes, p.Summary, p.Status, p.Source, p.Hits,
		nullTime(p.LastMessageAt), formatTime(ts), formatTime(ts))
	if err != nil {
		return err
	}
	p.ID, _ = res.LastInsertId()
	return nil
}

// UpdateProspect rewrites the editable columns.
func (db *DB) UpdateProspect(ctx context.Context, p *Prospect) error {
	if !ValidProspectStatus(p.Status) {
		return errors.New("status prospek tidak valid")
	}
	p.UpdatedAt = time.Now()
	_, err := db.ExecContext(ctx,
		`UPDATE prospects SET chat_id = ?, device_id = ?, chat_jid = ?, name = ?, phone = ?, address = ?, area = ?, package = ?,
			notes = ?, summary = ?, status = ?, source = ?, hits = ?, last_message_at = ?, updated_at = ? WHERE id = ?`,
		p.ChatID, p.DeviceID, p.ChatJID, p.Name, p.Phone, p.Address, p.Area, p.Package, p.Notes, p.Summary, p.Status, p.Source, p.Hits,
		nullTime(p.LastMessageAt), formatTime(p.UpdatedAt), p.ID)
	return err
}

// ProspectByID returns one row.
func (db *DB) ProspectByID(ctx context.Context, id int64) (*Prospect, error) {
	return scanProspect(db.QueryRowContext(ctx, `SELECT `+prospectCols+` FROM prospects WHERE id = ?`, id))
}

// ActiveProspectForChat returns the chat's row that is not closed (installed
// or lost), or nil.
func (db *DB) ActiveProspectForChat(ctx context.Context, chatID int64) (*Prospect, error) {
	p, err := scanProspect(db.QueryRowContext(ctx,
		`SELECT `+prospectCols+` FROM prospects WHERE chat_id = ? AND status NOT IN (?, ?) ORDER BY id DESC LIMIT 1`,
		chatID, ProspectInstalled, ProspectLost))
	if errors.Is(err, sql.ErrNoRows) {
		return nil, nil
	}
	return p, err
}

// ProspectFilter narrows ListProspects.
type ProspectFilter struct {
	Status string // "", "active" (not installed/lost), or one status
	Search string
	From   time.Time
	To     time.Time
	Limit  int
	Offset int
}

func (f ProspectFilter) where() (string, []any) {
	where := []string{"1 = 1"}
	args := []any{}
	switch f.Status {
	case "":
	case "active":
		where = append(where, "status NOT IN (?, ?)")
		args = append(args, ProspectInstalled, ProspectLost)
	default:
		where = append(where, "status = ?")
		args = append(args, f.Status)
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
		where = append(where, `(lower(name) LIKE ? OR phone LIKE ? OR lower(address) LIKE ? OR lower(area) LIKE ? OR lower(package) LIKE ? OR lower(notes) LIKE ? OR lower(summary) LIKE ?)`)
		for i := 0; i < 7; i++ {
			args = append(args, like)
		}
	}
	return strings.Join(where, " AND "), args
}

// ListProspects returns one page, new first, then by latest update.
func (db *DB) ListProspects(ctx context.Context, f ProspectFilter) ([]*Prospect, error) {
	where, args := f.where()
	limit := f.Limit
	if limit <= 0 || limit > 1000 {
		limit = 100
	}
	offset := f.Offset
	if offset < 0 {
		offset = 0
	}
	args = append(args, limit, offset)
	rows, err := db.QueryContext(ctx,
		`SELECT `+prospectCols+` FROM prospects WHERE `+where+
			` ORDER BY CASE status WHEN 'baru' THEN 0 WHEN 'dihubungi' THEN 1 WHEN 'survey' THEN 2 WHEN 'terpasang' THEN 3 ELSE 4 END, updated_at DESC, id DESC LIMIT ? OFFSET ?`,
		args...)
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	out := []*Prospect{}
	for rows.Next() {
		p, err := scanProspect(rows)
		if err != nil {
			return nil, err
		}
		out = append(out, p)
	}
	return out, rows.Err()
}

// CountProspects is the total behind a filtered page.
func (db *DB) CountProspects(ctx context.Context, f ProspectFilter) (int, error) {
	where, args := f.where()
	return db.count(ctx, `SELECT COUNT(*) FROM prospects WHERE `+where, args...)
}

// CountNewProspects is the sidebar badge.
func (db *DB) CountNewProspects(ctx context.Context) (int, error) {
	return db.count(ctx, `SELECT COUNT(*) FROM prospects WHERE status = ?`, ProspectNew)
}

// SetProspectStatus moves one row along the pipeline.
func (db *DB) SetProspectStatus(ctx context.Context, id int64, status, note string) error {
	if !ValidProspectStatus(status) {
		return errors.New("status prospek tidak valid")
	}
	q := `UPDATE prospects SET status = ?, updated_at = ?`
	args := []any{status, formatTime(time.Now())}
	if strings.TrimSpace(note) != "" {
		q += `, notes = ?`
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

// DeleteProspect removes one row.
func (db *DB) DeleteProspect(ctx context.Context, id int64) error {
	res, err := db.ExecContext(ctx, `DELETE FROM prospects WHERE id = ?`, id)
	if err != nil {
		return err
	}
	if n, _ := res.RowsAffected(); n == 0 {
		return sql.ErrNoRows
	}
	return nil
}
