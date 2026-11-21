package store

import (
	"context"
	"database/sql"
	"errors"
	"time"
)

const ruleCols = `id, device_id, name, match_type, pattern, reply, scope, priority, stop_ai, enabled, hit_count, created_at`

func scanRule(s interface{ Scan(...any) error }) (*Rule, error) {
	var r Rule
	var created sql.NullString
	var stop, enabled int
	if err := s.Scan(&r.ID, &r.DeviceID, &r.Name, &r.MatchType, &r.Pattern, &r.Reply, &r.Scope,
		&r.Priority, &stop, &enabled, &r.HitCount, &created); err != nil {
		return nil, err
	}
	r.StopAI = stop == 1
	r.Enabled = enabled == 1
	r.CreatedAt = scanTimeValue(created)
	return &r, nil
}

// CreateRule stores a keyword auto-reply.
func (db *DB) CreateRule(ctx context.Context, r *Rule) error {
	res, err := db.ExecContext(ctx,
		`INSERT INTO rules (device_id, name, match_type, pattern, reply, scope, priority, stop_ai, enabled, created_at)
		 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`,
		r.DeviceID, r.Name, r.MatchType, r.Pattern, r.Reply, r.Scope, r.Priority, boolInt(r.StopAI), boolInt(r.Enabled), now())
	if err != nil {
		return err
	}
	r.ID, _ = res.LastInsertId()
	r.CreatedAt = time.Now().UTC()
	return nil
}

// UpdateRule saves an existing keyword auto-reply.
func (db *DB) UpdateRule(ctx context.Context, r *Rule) error {
	_, err := db.ExecContext(ctx,
		`UPDATE rules SET device_id = ?, name = ?, match_type = ?, pattern = ?, reply = ?, scope = ?, priority = ?, stop_ai = ?, enabled = ? WHERE id = ?`,
		r.DeviceID, r.Name, r.MatchType, r.Pattern, r.Reply, r.Scope, r.Priority, boolInt(r.StopAI), boolInt(r.Enabled), r.ID)
	return err
}

// DeleteRule removes a keyword auto-reply.
func (db *DB) DeleteRule(ctx context.Context, id int64) error {
	_, err := db.ExecContext(ctx, `DELETE FROM rules WHERE id = ?`, id)
	return err
}

// RuleByID loads one rule.
func (db *DB) RuleByID(ctx context.Context, id int64) (*Rule, error) {
	row := db.QueryRowContext(ctx, `SELECT `+ruleCols+` FROM rules WHERE id = ?`, id)
	r, err := scanRule(row)
	if errors.Is(err, sql.ErrNoRows) {
		return nil, ErrNotFound
	}
	return r, err
}

// ListRules returns rules for a device plus the global ones, by priority.
func (db *DB) ListRules(ctx context.Context, deviceID string) ([]*Rule, error) {
	q := `SELECT ` + ruleCols + ` FROM rules`
	args := []any{}
	if deviceID != "" {
		q += ` WHERE device_id = '' OR device_id = ?`
		args = append(args, deviceID)
	}
	q += ` ORDER BY priority, id`
	rows, err := db.QueryContext(ctx, q, args...)
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	out := []*Rule{}
	for rows.Next() {
		r, err := scanRule(rows)
		if err != nil {
			return nil, err
		}
		out = append(out, r)
	}
	return out, rows.Err()
}

// BumpRuleHit counts a rule match.
func (db *DB) BumpRuleHit(ctx context.Context, id int64) error {
	_, err := db.ExecContext(ctx, `UPDATE rules SET hit_count = hit_count + 1 WHERE id = ?`, id)
	return err
}
