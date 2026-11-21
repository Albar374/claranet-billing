package store

import (
	"context"
	"database/sql"
	"errors"
	"time"
)

// GetSetting returns a setting value, or def when it is missing or empty.
func (db *DB) GetSetting(ctx context.Context, key, def string) string {
	var v string
	if err := db.QueryRowContext(ctx, `SELECT value FROM settings WHERE key = ?`, key).Scan(&v); err != nil || v == "" {
		return def
	}
	return v
}

// SetSetting upserts a setting value.
func (db *DB) SetSetting(ctx context.Context, key, value string) error {
	_, err := db.ExecContext(ctx,
		`INSERT INTO settings (key, value) VALUES (?, ?) ON CONFLICT(key) DO UPDATE SET value = excluded.value`, key, value)
	return err
}

// AllSettings returns every stored setting.
func (db *DB) AllSettings(ctx context.Context) (map[string]string, error) {
	rows, err := db.QueryContext(ctx, `SELECT key, value FROM settings`)
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	out := map[string]string{}
	for rows.Next() {
		var k, v string
		if err := rows.Scan(&k, &v); err != nil {
			return nil, err
		}
		out[k] = v
	}
	return out, rows.Err()
}

const apiKeyCols = `id, name, "key", device_id, enabled, last_used_at, created_at`

func scanAPIKey(s interface{ Scan(...any) error }) (*APIKey, error) {
	var k APIKey
	var enabled int
	var lastUsed, created sql.NullString
	if err := s.Scan(&k.ID, &k.Name, &k.Key, &k.DeviceID, &enabled, &lastUsed, &created); err != nil {
		return nil, err
	}
	k.Enabled = enabled == 1
	k.LastUsedAt = scanTime(lastUsed)
	k.CreatedAt = scanTimeValue(created)
	return &k, nil
}

// CreateAPIKey inserts an API key and sets its new id. A key is generated when empty.
func (db *DB) CreateAPIKey(ctx context.Context, k *APIKey) error {
	if k.Key == "" {
		k.Key = NewToken(24)
	}
	ts := time.Now().UTC()
	res, err := db.ExecContext(ctx,
		`INSERT INTO api_keys (name, "key", device_id, enabled, last_used_at, created_at) VALUES (?, ?, ?, ?, ?, ?)`,
		k.Name, k.Key, k.DeviceID, boolInt(k.Enabled), nullTime(k.LastUsedAt), formatTime(ts))
	if err != nil {
		return err
	}
	id, err := res.LastInsertId()
	if err != nil {
		return err
	}
	k.ID = id
	k.CreatedAt = ts
	return nil
}

// ListAPIKeys returns all API keys.
func (db *DB) ListAPIKeys(ctx context.Context) ([]*APIKey, error) {
	rows, err := db.QueryContext(ctx, `SELECT `+apiKeyCols+` FROM api_keys ORDER BY id DESC`)
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	out := []*APIKey{}
	for rows.Next() {
		k, err := scanAPIKey(rows)
		if err != nil {
			return nil, err
		}
		out = append(out, k)
	}
	return out, rows.Err()
}

// APIKeyByValue looks an API key up by its secret value.
func (db *DB) APIKeyByValue(ctx context.Context, key string) (*APIKey, error) {
	row := db.QueryRowContext(ctx, `SELECT `+apiKeyCols+` FROM api_keys WHERE "key" = ?`, key)
	k, err := scanAPIKey(row)
	if errors.Is(err, sql.ErrNoRows) {
		return nil, ErrNotFound
	}
	return k, err
}

// DeleteAPIKey removes an API key.
func (db *DB) DeleteAPIKey(ctx context.Context, id int64) error {
	_, err := db.ExecContext(ctx, `DELETE FROM api_keys WHERE id = ?`, id)
	return err
}

// TouchAPIKey records that a key was just used.
func (db *DB) TouchAPIKey(ctx context.Context, id int64) error {
	_, err := db.ExecContext(ctx, `UPDATE api_keys SET last_used_at = ? WHERE id = ?`, now(), id)
	return err
}

// Log appends an audit entry; failures are ignored on purpose.
func (db *DB) Log(ctx context.Context, actor, action, detail string) {
	_, _ = db.ExecContext(ctx, `INSERT INTO activity (actor, action, detail, created_at) VALUES (?, ?, ?, ?)`,
		actor, action, detail, now())
}

// ListActivity returns the newest audit entries.
func (db *DB) ListActivity(ctx context.Context, limit int) ([]*Activity, error) {
	if limit <= 0 {
		limit = 50
	}
	rows, err := db.QueryContext(ctx,
		`SELECT id, actor, action, detail, created_at FROM activity ORDER BY created_at DESC, id DESC LIMIT ?`, limit)
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	out := []*Activity{}
	for rows.Next() {
		var a Activity
		var created sql.NullString
		if err := rows.Scan(&a.ID, &a.Actor, &a.Action, &a.Detail, &created); err != nil {
			return nil, err
		}
		a.CreatedAt = scanTimeValue(created)
		out = append(out, &a)
	}
	return out, rows.Err()
}

// UpsertContact stores or refreshes a contact; empty fields never overwrite known values.
func (db *DB) UpsertContact(ctx context.Context, deviceID, jid, name, pushName, phone string) error {
	_, err := db.ExecContext(ctx,
		`INSERT INTO contacts (device_id, jid, name, push_name, phone, updated_at) VALUES (?, ?, ?, ?, ?, ?)
		 ON CONFLICT(device_id, jid) DO UPDATE SET
			name = CASE WHEN excluded.name <> '' THEN excluded.name ELSE contacts.name END,
			push_name = CASE WHEN excluded.push_name <> '' THEN excluded.push_name ELSE contacts.push_name END,
			phone = CASE WHEN excluded.phone <> '' THEN excluded.phone ELSE contacts.phone END,
			updated_at = excluded.updated_at`,
		deviceID, jid, name, pushName, phone, now())
	return err
}

// ListContacts returns contacts as generic maps for the dashboard.
func (db *DB) ListContacts(ctx context.Context, deviceID, search string, limit int) ([]map[string]any, error) {
	q := `SELECT jid, name, push_name, phone, notes FROM contacts WHERE 1 = 1`
	args := []any{}
	if deviceID != "" {
		q += ` AND device_id = ?`
		args = append(args, deviceID)
	}
	if search != "" {
		q += ` AND (name LIKE ? OR push_name LIKE ? OR phone LIKE ? OR jid LIKE ?)`
		like := "%" + search + "%"
		args = append(args, like, like, like, like)
	}
	if limit <= 0 {
		limit = 200
	}
	q += ` ORDER BY COALESCE(NULLIF(name, ''), NULLIF(push_name, ''), phone) COLLATE NOCASE LIMIT ?`
	args = append(args, limit)
	rows, err := db.QueryContext(ctx, q, args...)
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	out := []map[string]any{}
	for rows.Next() {
		var jid, name, pushName, phone, notes string
		if err := rows.Scan(&jid, &name, &pushName, &phone, &notes); err != nil {
			return nil, err
		}
		out = append(out, map[string]any{
			"jid": jid, "name": name, "push_name": pushName, "phone": phone, "notes": notes,
		})
	}
	return out, rows.Err()
}
