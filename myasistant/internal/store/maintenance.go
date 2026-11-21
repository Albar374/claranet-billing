package store

import (
	"context"
	"database/sql"
	"encoding/json"
	"errors"
	"strings"
	"time"
)

// Maintenance is one declared repair or outage covering a list of areas.
//
// Areas are free-text keywords ("Cibinong", "ODP-07", "POP Cileungsi"): a
// customer belongs to the maintenance when one of them appears in the area or
// address billing holds for that customer. Keywords, not ids, because the
// billing side has no area table this application could join against, and an
// operator declaring an outage knows the place by name.
//
// StartsAt/EndsAt are what the customer is told; TimeKnown=false means the
// schedule cannot be shared yet and the customer is told exactly that.
type Maintenance struct {
	ID          int64      `json:"id"`
	Title       string     `json:"title"`
	Areas       []string   `json:"areas"`
	Description string     `json:"description"`
	StartsAt    *time.Time `json:"starts_at"`
	EndsAt      *time.Time `json:"ends_at"`
	TimeKnown   bool       `json:"time_known"`
	// Notice is extra wording the bot passes on, e.g. "Teknisi sudah di
	// lokasi". Optional.
	Notice       string     `json:"notice"`
	Status       string     `json:"status"` // active | closed
	CreatedBy    string     `json:"created_by"`
	CreatedAt    time.Time  `json:"created_at"`
	UpdatedAt    time.Time  `json:"updated_at"`
	ClosedAt     *time.Time `json:"closed_at"`
	ClosedBy     string     `json:"closed_by"`
	CloseMessage string     `json:"close_message"`
	// Notified counts the customers the closing message reached.
	Notified int `json:"notified"`
	// Hits is the number of affected chats so far; filled by List/ByID.
	Hits int `json:"hits"`
}

// MaintenanceHit is one customer who wrote in with a problem while the
// maintenance was active and whose area matched.
type MaintenanceHit struct {
	ID            int64      `json:"id"`
	MaintenanceID int64      `json:"maintenance_id"`
	ChatID        int64      `json:"chat_id"`
	DeviceID      string     `json:"device_id"`
	ChatJID       string     `json:"chat_jid"`
	CustomerName  string     `json:"customer_name"`
	CustomerID    string     `json:"customer_id"`
	Phone         string     `json:"phone"`
	Area          string     `json:"area"` // the keyword that matched
	Hits          int        `json:"hits"`
	FirstAt       time.Time  `json:"first_at"`
	LastAt        time.Time  `json:"last_at"`
	NotifiedAt    *time.Time `json:"notified_at"`
	NotifyError   string     `json:"notify_error"`
}

const (
	MaintenanceActive = "active"
	MaintenanceClosed = "closed"
)

const maintenanceCols = `m.id, m.title, m.areas, m.description, m.starts_at, m.ends_at, m.time_known, m.notice, m.status,
	m.created_by, m.created_at, m.updated_at, m.closed_at, m.closed_by, m.close_message, m.notified,
	(SELECT COUNT(*) FROM maintenance_hits h WHERE h.maintenance_id = m.id)`

func scanMaintenance(s interface{ Scan(...any) error }) (*Maintenance, error) {
	var m Maintenance
	var areas string
	var timeKnown int
	var starts, ends, created, updated, closed sql.NullString
	if err := s.Scan(&m.ID, &m.Title, &areas, &m.Description, &starts, &ends, &timeKnown, &m.Notice, &m.Status,
		&m.CreatedBy, &created, &updated, &closed, &m.ClosedBy, &m.CloseMessage, &m.Notified, &m.Hits); err != nil {
		return nil, err
	}
	m.Areas = []string{}
	_ = json.Unmarshal([]byte(areas), &m.Areas)
	m.TimeKnown = timeKnown == 1
	m.StartsAt, m.EndsAt = scanTime(starts), scanTime(ends)
	m.CreatedAt, m.UpdatedAt = scanTimeValue(created), scanTimeValue(updated)
	m.ClosedAt = scanTime(closed)
	return &m, nil
}

// Area references. An entry is either "zona:Cibinong", "odp:ODP-CBN-07" or
// "olt:OLT-1" -- a name billing itself uses, matched exactly against the
// customer's zone/ODP/OLT -- or a bare keyword, matched as a substring of
// the customer's address and place names. The prefix is what tells the two
// apart, so an operator can mix "every customer on this ODP" with "every
// address that mentions Jalan Melati".
const (
	AreaKindZone    = "zona"
	AreaKindODP     = "odp"
	AreaKindOLT     = "olt"
	AreaKindKeyword = ""
)

// ParseAreaRef splits an area entry into its kind and name.
func ParseAreaRef(ref string) (kind, name string) {
	ref = strings.TrimSpace(ref)
	for _, k := range []string{AreaKindZone, AreaKindODP, AreaKindOLT} {
		if len(ref) > len(k)+1 && strings.EqualFold(ref[:len(k)], k) && ref[len(k)] == ':' {
			return k, strings.TrimSpace(ref[len(k)+1:])
		}
	}
	return AreaKindKeyword, ref
}

// AreaRef builds an entry; an empty kind yields a bare keyword.
func AreaRef(kind, name string) string {
	name = strings.Join(strings.Fields(name), " ")
	if kind == "" || name == "" {
		return name
	}
	return kind + ":" + name
}

// NormalizeAreas trims, de-duplicates (case-insensitively) and drops blanks.
func NormalizeAreas(in []string) []string {
	seen := map[string]bool{}
	out := make([]string, 0, len(in))
	for _, a := range in {
		kind, name := ParseAreaRef(a)
		a = AreaRef(kind, name)
		if a == "" {
			continue
		}
		k := strings.ToLower(a)
		if seen[k] {
			continue
		}
		seen[k] = true
		out = append(out, a)
	}
	return out
}

func areasJSON(a []string) string {
	b, _ := json.Marshal(NormalizeAreas(a))
	return string(b)
}

// CreateMaintenance inserts the row.
func (db *DB) CreateMaintenance(ctx context.Context, m *Maintenance) error {
	if strings.TrimSpace(m.Title) == "" {
		return errors.New("judul maintenance wajib diisi")
	}
	m.Areas = NormalizeAreas(m.Areas)
	if len(m.Areas) == 0 {
		return errors.New("isi minimal satu area")
	}
	if m.Status == "" {
		m.Status = MaintenanceActive
	}
	ts := time.Now()
	m.CreatedAt, m.UpdatedAt = ts, ts
	res, err := db.ExecContext(ctx,
		`INSERT INTO maintenances (title, areas, description, starts_at, ends_at, time_known, notice, status, created_by,
			created_at, updated_at, closed_at, closed_by, close_message, notified)
		 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`,
		m.Title, areasJSON(m.Areas), m.Description, nullTime(m.StartsAt), nullTime(m.EndsAt), boolInt(m.TimeKnown), m.Notice,
		m.Status, m.CreatedBy, formatTime(ts), formatTime(ts), nullTime(m.ClosedAt), m.ClosedBy, m.CloseMessage, m.Notified)
	if err != nil {
		return err
	}
	m.ID, _ = res.LastInsertId()
	return nil
}

// UpdateMaintenance rewrites the editable columns.
func (db *DB) UpdateMaintenance(ctx context.Context, m *Maintenance) error {
	if strings.TrimSpace(m.Title) == "" {
		return errors.New("judul maintenance wajib diisi")
	}
	m.Areas = NormalizeAreas(m.Areas)
	if len(m.Areas) == 0 {
		return errors.New("isi minimal satu area")
	}
	m.UpdatedAt = time.Now()
	_, err := db.ExecContext(ctx,
		`UPDATE maintenances SET title = ?, areas = ?, description = ?, starts_at = ?, ends_at = ?, time_known = ?, notice = ?,
			status = ?, updated_at = ?, closed_at = ?, closed_by = ?, close_message = ?, notified = ? WHERE id = ?`,
		m.Title, areasJSON(m.Areas), m.Description, nullTime(m.StartsAt), nullTime(m.EndsAt), boolInt(m.TimeKnown), m.Notice,
		m.Status, formatTime(m.UpdatedAt), nullTime(m.ClosedAt), m.ClosedBy, m.CloseMessage, m.Notified, m.ID)
	return err
}

// MaintenanceByID returns one row with its hit count.
func (db *DB) MaintenanceByID(ctx context.Context, id int64) (*Maintenance, error) {
	return scanMaintenance(db.QueryRowContext(ctx, `SELECT `+maintenanceCols+` FROM maintenances m WHERE m.id = ?`, id))
}

// ListMaintenances returns rows, active first, newest first within.
// status "" means all.
func (db *DB) ListMaintenances(ctx context.Context, status string, limit int) ([]*Maintenance, error) {
	if limit <= 0 || limit > 1000 {
		limit = 200
	}
	where, args := "1 = 1", []any{}
	if status != "" {
		where, args = "m.status = ?", []any{status}
	}
	args = append(args, limit)
	rows, err := db.QueryContext(ctx,
		`SELECT `+maintenanceCols+` FROM maintenances m WHERE `+where+
			` ORDER BY CASE m.status WHEN 'active' THEN 0 ELSE 1 END, m.updated_at DESC, m.id DESC LIMIT ?`, args...)
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	out := []*Maintenance{}
	for rows.Next() {
		m, err := scanMaintenance(rows)
		if err != nil {
			return nil, err
		}
		out = append(out, m)
	}
	return out, rows.Err()
}

// ActiveMaintenances is the hot-path read: every open maintenance, for the
// bot to match a complaining customer against.
func (db *DB) ActiveMaintenances(ctx context.Context) ([]*Maintenance, error) {
	return db.ListMaintenances(ctx, MaintenanceActive, 200)
}

// CountActiveMaintenances is the sidebar badge.
func (db *DB) CountActiveMaintenances(ctx context.Context) (int, error) {
	return db.count(ctx, `SELECT COUNT(*) FROM maintenances WHERE status = ?`, MaintenanceActive)
}

// DeleteMaintenance removes the row and its audience.
func (db *DB) DeleteMaintenance(ctx context.Context, id int64) error {
	res, err := db.ExecContext(ctx, `DELETE FROM maintenances WHERE id = ?`, id)
	if err != nil {
		return err
	}
	if n, _ := res.RowsAffected(); n == 0 {
		return sql.ErrNoRows
	}
	_, err = db.ExecContext(ctx, `DELETE FROM maintenance_hits WHERE maintenance_id = ?`, id)
	return err
}

// RecordMaintenanceHit remembers that this chat complained during the
// maintenance. A repeat only bumps the counter and the time; the audience
// stays one row per chat.
func (db *DB) RecordMaintenanceHit(ctx context.Context, h *MaintenanceHit) error {
	ts := time.Now()
	_, err := db.ExecContext(ctx,
		`INSERT INTO maintenance_hits (maintenance_id, chat_id, device_id, chat_jid, customer_name, customer_id, phone, area, hits, first_at, last_at)
		 VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?)
		 ON CONFLICT(maintenance_id, chat_id) DO UPDATE SET
			hits = hits + 1, last_at = excluded.last_at,
			customer_name = CASE WHEN excluded.customer_name != '' THEN excluded.customer_name ELSE customer_name END,
			customer_id   = CASE WHEN excluded.customer_id != '' THEN excluded.customer_id ELSE customer_id END,
			phone         = CASE WHEN excluded.phone != '' THEN excluded.phone ELSE phone END,
			area          = CASE WHEN excluded.area != '' THEN excluded.area ELSE area END`,
		h.MaintenanceID, h.ChatID, h.DeviceID, h.ChatJID, h.CustomerName, h.CustomerID, h.Phone, h.Area, formatTime(ts), formatTime(ts))
	return err
}

const hitCols = `id, maintenance_id, chat_id, device_id, chat_jid, customer_name, customer_id, phone, area, hits, first_at, last_at, notified_at, notify_error`

func scanHit(s interface{ Scan(...any) error }) (*MaintenanceHit, error) {
	var h MaintenanceHit
	var first, last, notified sql.NullString
	if err := s.Scan(&h.ID, &h.MaintenanceID, &h.ChatID, &h.DeviceID, &h.ChatJID, &h.CustomerName, &h.CustomerID, &h.Phone,
		&h.Area, &h.Hits, &first, &last, &notified, &h.NotifyError); err != nil {
		return nil, err
	}
	h.FirstAt, h.LastAt = scanTimeValue(first), scanTimeValue(last)
	h.NotifiedAt = scanTime(notified)
	return &h, nil
}

// ListMaintenanceHits returns the audience of one maintenance, newest first.
func (db *DB) ListMaintenanceHits(ctx context.Context, maintenanceID int64) ([]*MaintenanceHit, error) {
	rows, err := db.QueryContext(ctx,
		`SELECT `+hitCols+` FROM maintenance_hits WHERE maintenance_id = ? ORDER BY last_at DESC, id DESC`, maintenanceID)
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	out := []*MaintenanceHit{}
	for rows.Next() {
		h, err := scanHit(rows)
		if err != nil {
			return nil, err
		}
		out = append(out, h)
	}
	return out, rows.Err()
}

// PendingMaintenanceHits are the chats that have not yet been told the repair
// is over.
func (db *DB) PendingMaintenanceHits(ctx context.Context, maintenanceID int64) ([]*MaintenanceHit, error) {
	rows, err := db.QueryContext(ctx,
		`SELECT `+hitCols+` FROM maintenance_hits WHERE maintenance_id = ? AND notified_at IS NULL ORDER BY id`, maintenanceID)
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	out := []*MaintenanceHit{}
	for rows.Next() {
		h, err := scanHit(rows)
		if err != nil {
			return nil, err
		}
		out = append(out, h)
	}
	return out, rows.Err()
}

// RecentClosedWithPending returns maintenances that were closed within the
// given window and still have at least one affected chat not yet told the
// repair is over. The periodic recheck reads this so a customer who was still
// offline at close time is reached once they come back online, bounded so a
// long-closed repair eventually stops being retried.
func (db *DB) RecentClosedWithPending(ctx context.Context, within time.Duration) ([]*Maintenance, error) {
	cutoff := formatTime(time.Now().Add(-within))
	rows, err := db.QueryContext(ctx,
		`SELECT `+maintenanceCols+` FROM maintenances m
		 WHERE m.status = ? AND m.closed_at IS NOT NULL AND m.closed_at >= ?
		   AND EXISTS (SELECT 1 FROM maintenance_hits h WHERE h.maintenance_id = m.id AND h.notified_at IS NULL)
		 ORDER BY m.closed_at DESC`, MaintenanceClosed, cutoff)
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	out := []*Maintenance{}
	for rows.Next() {
		m, err := scanMaintenance(rows)
		if err != nil {
			return nil, err
		}
		out = append(out, m)
	}
	return out, rows.Err()
}

// MarkMaintenanceHitNotified records the outcome of the closing message.
func (db *DB) MarkMaintenanceHitNotified(ctx context.Context, id int64, ok bool, errText string) error {
	if ok {
		_, err := db.ExecContext(ctx, `UPDATE maintenance_hits SET notified_at = ?, notify_error = '' WHERE id = ?`, formatTime(time.Now()), id)
		return err
	}
	_, err := db.ExecContext(ctx, `UPDATE maintenance_hits SET notify_error = ? WHERE id = ?`, errText, id)
	return err
}

// AddMaintenanceNotified bumps the delivered counter on the maintenance.
func (db *DB) AddMaintenanceNotified(ctx context.Context, id int64, n int) error {
	_, err := db.ExecContext(ctx, `UPDATE maintenances SET notified = notified + ? WHERE id = ?`, n, id)
	return err
}

// SeenArea is one place name this gateway has met, for the picker when
// billing cannot be asked.
type SeenArea struct {
	Kind      string
	Name      string
	Customers int
}

// SeenAreas gathers the zone/ODP/OLT names stored on verified customers and
// the area names the follow-up analysis read off the tools. It is a
// fallback, so it reads what is there and never fails the caller.
func (db *DB) SeenAreas(ctx context.Context) []SeenArea {
	type key struct{ kind, folded string }
	idx := map[key]int{}
	out := []SeenArea{}
	bump := func(kind, name string) {
		name = strings.Join(strings.Fields(name), " ")
		if name == "" {
			return
		}
		k := key{kind, strings.ToLower(name)}
		if i, ok := idx[k]; ok {
			out[i].Customers++
			return
		}
		idx[k] = len(out)
		out = append(out, SeenArea{Kind: kind, Name: name, Customers: 1})
	}
	if rows, err := db.QueryContext(ctx, `SELECT payload FROM customer_links WHERE payload != ''`); err == nil {
		defer rows.Close()
		for rows.Next() {
			var payload string
			if rows.Scan(&payload) != nil {
				continue
			}
			var l struct {
				Customers []struct {
					Zone string `json:"zone"`
					ODP  string `json:"odp"`
					OLT  string `json:"olt"`
				} `json:"pelanggan"`
			}
			if json.Unmarshal([]byte(payload), &l) != nil {
				continue
			}
			for _, c := range l.Customers {
				bump(AreaKindZone, c.Zone)
				bump(AreaKindODP, c.ODP)
				bump(AreaKindOLT, c.OLT)
			}
		}
	}
	if frows, err := db.QueryContext(ctx, `SELECT DISTINCT area FROM followups WHERE area != ''`); err == nil {
		defer frows.Close()
		for frows.Next() {
			var a string
			if frows.Scan(&a) == nil {
				bump(AreaKindKeyword, a)
			}
		}
	}
	return out
}
