package store

import (
	"context"
	"database/sql"
	"errors"
	"strings"
	"time"
)

// Peran petugas internal yang dikenali bot dari nomor pengirim.
//
// Peran bukan sekadar label: ia memilih daftar alat yang boleh dipanggil dan
// persona yang dipakai. Jadi menambah peran baru di sini saja tidak membuka
// apa pun; harus ada daftar alatnya juga di paket billing.
const (
	StaffTeknisi  = "teknisi"
	StaffSales    = "sales"
	StaffAdmin    = "admin"
	StaffHelpdesk = "helpdesk"
)

// StaffRoles adalah seluruh peran yang sah, dalam urutan tampil.
func StaffRoles() []string {
	return []string{StaffTeknisi, StaffHelpdesk, StaffSales, StaffAdmin}
}

// NormalizeStaffRole membersihkan masukan peran. Nilai yang tidak dikenal
// jatuh ke teknisi, bukan ke peran yang lebih luas: salah ketik tidak boleh
// berubah menjadi kenaikan hak akses.
func NormalizeStaffRole(role string) string {
	r := strings.ToLower(strings.TrimSpace(role))
	for _, v := range StaffRoles() {
		if r == v {
			return v
		}
	}
	return StaffTeknisi
}

// Technician is one internal staff member the bot recognises by number.
//
// Namanya tetap Technician karena tabelnya begitu, tapi isinya seluruh petugas
// internal: lihat kolom Role.
type Technician struct {
	ID        int64     `json:"id"`
	Name      string    `json:"name"`
	Phone     string    `json:"phone"`
	Role      string    `json:"role"`
	Area      string    `json:"area"`
	Notes     string    `json:"notes"`
	Enabled   bool      `json:"enabled"`
	CreatedBy string    `json:"created_by"`
	CreatedAt time.Time `json:"created_at"`
	UpdatedAt time.Time `json:"updated_at"`
}

const technicianCols = `id, name, phone, role, area, notes, enabled, created_by, created_at, updated_at`

func scanTechnician(s interface{ Scan(...any) error }) (*Technician, error) {
	var t Technician
	var enabled int
	var created, updated sql.NullString
	var role sql.NullString
	if err := s.Scan(&t.ID, &t.Name, &t.Phone, &role, &t.Area, &t.Notes, &enabled, &t.CreatedBy, &created, &updated); err != nil {
		return nil, err
	}
	t.Enabled = enabled == 1
	// Baris lama dari sebelum kolom ini ada tetap terbaca sebagai teknisi.
	t.Role = NormalizeStaffRole(role.String)
	t.CreatedAt, t.UpdatedAt = scanTimeValue(created), scanTimeValue(updated)
	return &t, nil
}

// CreateTechnician inserts a row. Phone must already be normalised.
func (db *DB) CreateTechnician(ctx context.Context, t *Technician) error {
	if strings.TrimSpace(t.Name) == "" || strings.TrimSpace(t.Phone) == "" {
		return errors.New("nama dan nomor teknisi wajib diisi")
	}
	ts := time.Now()
	t.CreatedAt, t.UpdatedAt = ts, ts
	t.Role = NormalizeStaffRole(t.Role)
	res, err := db.ExecContext(ctx,
		`INSERT INTO technicians (name, phone, role, area, notes, enabled, created_by, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)`,
		t.Name, t.Phone, t.Role, t.Area, t.Notes, boolInt(t.Enabled), t.CreatedBy, formatTime(ts), formatTime(ts))
	if err != nil {
		if strings.Contains(strings.ToLower(err.Error()), "unique") {
			return errors.New("nomor ini sudah terdaftar sebagai petugas")
		}
		return err
	}
	t.ID, _ = res.LastInsertId()
	return nil
}

// UpdateTechnician rewrites the editable columns.
func (db *DB) UpdateTechnician(ctx context.Context, t *Technician) error {
	if strings.TrimSpace(t.Name) == "" || strings.TrimSpace(t.Phone) == "" {
		return errors.New("nama dan nomor teknisi wajib diisi")
	}
	t.UpdatedAt = time.Now()
	t.Role = NormalizeStaffRole(t.Role)
	_, err := db.ExecContext(ctx,
		`UPDATE technicians SET name = ?, phone = ?, role = ?, area = ?, notes = ?, enabled = ?, updated_at = ? WHERE id = ?`,
		t.Name, t.Phone, t.Role, t.Area, t.Notes, boolInt(t.Enabled), formatTime(t.UpdatedAt), t.ID)
	if err != nil && strings.Contains(strings.ToLower(err.Error()), "unique") {
		return errors.New("nomor ini sudah terdaftar sebagai petugas lain")
	}
	return err
}

// TechnicianByID returns one row.
func (db *DB) TechnicianByID(ctx context.Context, id int64) (*Technician, error) {
	return scanTechnician(db.QueryRowContext(ctx, `SELECT `+technicianCols+` FROM technicians WHERE id = ?`, id))
}

// TechnicianByPhone returns the enabled technician behind a normalised number,
// or nil. This is the hot-path gate, so it is one indexed lookup.
func (db *DB) TechnicianByPhone(ctx context.Context, phone string) (*Technician, error) {
	t, err := scanTechnician(db.QueryRowContext(ctx,
		`SELECT `+technicianCols+` FROM technicians WHERE phone = ? AND enabled = 1`, strings.TrimSpace(phone)))
	if errors.Is(err, sql.ErrNoRows) {
		return nil, nil
	}
	return t, err
}

// ListTechnicians returns every row, enabled first, by name.
func (db *DB) ListTechnicians(ctx context.Context) ([]*Technician, error) {
	rows, err := db.QueryContext(ctx, `SELECT `+technicianCols+` FROM technicians ORDER BY enabled DESC, name COLLATE NOCASE`)
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	out := []*Technician{}
	for rows.Next() {
		t, err := scanTechnician(rows)
		if err != nil {
			return nil, err
		}
		out = append(out, t)
	}
	return out, rows.Err()
}

// CountTechnicians is the cheap gate for the reply pipeline: zero means
// technician mode never runs.
func (db *DB) CountTechnicians(ctx context.Context) (int, error) {
	return db.count(ctx, `SELECT COUNT(*) FROM technicians WHERE enabled = 1`)
}

// DeleteTechnician removes one row.
func (db *DB) DeleteTechnician(ctx context.Context, id int64) error {
	res, err := db.ExecContext(ctx, `DELETE FROM technicians WHERE id = ?`, id)
	if err != nil {
		return err
	}
	if n, _ := res.RowsAffected(); n == 0 {
		return sql.ErrNoRows
	}
	return nil
}
