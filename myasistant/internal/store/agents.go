package store

import (
	"context"
	"database/sql"
	"encoding/json"
	"errors"
	"strings"
	"time"
)

const agentCols = `id, name, model, system_prompt, temperature, max_tokens, history_limit, reply_delay_ms, typing_preview, is_default, enabled, tasks, created_at, updated_at`

func scanAgent(s interface{ Scan(...any) error }) (*Agent, error) {
	var a Agent
	var created, updated, tasks sql.NullString
	var typing, isDefault, enabled int
	if err := s.Scan(&a.ID, &a.Name, &a.Model, &a.SystemPrompt, &a.Temperature, &a.MaxTokens, &a.HistoryLimit,
		&a.ReplyDelayMS, &typing, &isDefault, &enabled, &tasks, &created, &updated); err != nil {
		return nil, err
	}
	// Baris lama dari sebelum kolom ini ada terbaca sebagai tanpa tugas,
	// bukan sebagai galat.
	a.Tasks = []string{}
	if t := strings.TrimSpace(tasks.String); t != "" && t != "[]" {
		var list []string
		if err := json.Unmarshal([]byte(t), &list); err == nil {
			a.Tasks = list
		}
	}
	a.TypingPreview = typing == 1
	a.IsDefault = isDefault == 1
	a.Enabled = enabled == 1
	a.CreatedAt = scanTimeValue(created)
	a.UpdatedAt = scanTimeValue(updated)
	return &a, nil
}

// CreateAgent stores a new AI persona.
func (db *DB) CreateAgent(ctx context.Context, a *Agent) error {
	res, err := db.ExecContext(ctx,
		`INSERT INTO agents (name, model, system_prompt, temperature, max_tokens, history_limit, reply_delay_ms, typing_preview, is_default, enabled, tasks, created_at, updated_at)
		 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`,
		a.Name, a.Model, a.SystemPrompt, a.Temperature, a.MaxTokens, a.HistoryLimit, a.ReplyDelayMS,
		boolInt(a.TypingPreview), boolInt(a.IsDefault), boolInt(a.Enabled), encodeTasks(a.Tasks), now(), now())
	if err != nil {
		return err
	}
	a.ID, _ = res.LastInsertId()
	a.CreatedAt = time.Now().UTC()
	a.UpdatedAt = a.CreatedAt
	if a.IsDefault {
		return db.setDefaultAgent(ctx, a.ID)
	}
	return nil
}

// UpdateAgent saves changes to an AI persona.
func (db *DB) UpdateAgent(ctx context.Context, a *Agent) error {
	_, err := db.ExecContext(ctx,
		`UPDATE agents SET name = ?, model = ?, system_prompt = ?, temperature = ?, max_tokens = ?, history_limit = ?,
		 reply_delay_ms = ?, typing_preview = ?, is_default = ?, enabled = ?, tasks = ?, updated_at = ? WHERE id = ?`,
		a.Name, a.Model, a.SystemPrompt, a.Temperature, a.MaxTokens, a.HistoryLimit, a.ReplyDelayMS,
		boolInt(a.TypingPreview), boolInt(a.IsDefault), boolInt(a.Enabled), encodeTasks(a.Tasks), now(), a.ID)
	if err != nil {
		return err
	}
	if a.IsDefault {
		return db.setDefaultAgent(ctx, a.ID)
	}
	return nil
}

func (db *DB) setDefaultAgent(ctx context.Context, id int64) error {
	_, err := db.ExecContext(ctx, `UPDATE agents SET is_default = CASE WHEN id = ? THEN 1 ELSE 0 END`, id)
	return err
}

// DeleteAgent removes a persona.
func (db *DB) DeleteAgent(ctx context.Context, id int64) error {
	_, err := db.ExecContext(ctx, `DELETE FROM agents WHERE id = ?`, id)
	return err
}

// AgentByID loads one persona.
func (db *DB) AgentByID(ctx context.Context, id int64) (*Agent, error) {
	row := db.QueryRowContext(ctx, `SELECT `+agentCols+` FROM agents WHERE id = ?`, id)
	a, err := scanAgent(row)
	if errors.Is(err, sql.ErrNoRows) {
		return nil, ErrNotFound
	}
	return a, err
}

// DefaultAgent returns the persona used when a device has none assigned.
func (db *DB) DefaultAgent(ctx context.Context) (*Agent, error) {
	row := db.QueryRowContext(ctx, `SELECT `+agentCols+` FROM agents WHERE is_default = 1 AND enabled = 1 LIMIT 1`)
	a, err := scanAgent(row)
	if errors.Is(err, sql.ErrNoRows) {
		row = db.QueryRowContext(ctx, `SELECT `+agentCols+` FROM agents WHERE enabled = 1 ORDER BY id LIMIT 1`)
		a, err = scanAgent(row)
		if errors.Is(err, sql.ErrNoRows) {
			return nil, ErrNotFound
		}
	}
	return a, err
}

// ListAgents returns every persona.
func (db *DB) ListAgents(ctx context.Context) ([]*Agent, error) {
	rows, err := db.QueryContext(ctx, `SELECT `+agentCols+` FROM agents ORDER BY is_default DESC, id`)
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	out := []*Agent{}
	for rows.Next() {
		a, err := scanAgent(rows)
		if err != nil {
			return nil, err
		}
		out = append(out, a)
	}
	return out, rows.Err()
}

// encodeTasks menyimpan daftar tugas sebagai JSON. Nil dan daftar kosong
// sama-sama ditulis "[]", supaya kolomnya tidak pernah berisi null dan
// pembacanya tidak perlu membedakan keduanya.
func encodeTasks(tasks []string) string {
	if len(tasks) == 0 {
		return "[]"
	}
	b, err := json.Marshal(tasks)
	if err != nil {
		return "[]"
	}
	return string(b)
}

// AgentsWithTask returns the enabled agents holding one task key.
func (db *DB) AgentsWithTask(ctx context.Context, key string) ([]*Agent, error) {
	all, err := db.ListAgents(ctx)
	if err != nil {
		return nil, err
	}
	out := make([]*Agent, 0, 2)
	for _, a := range all {
		if !a.Enabled {
			continue
		}
		for _, t := range a.Tasks {
			if t == key {
				out = append(out, a)
				break
			}
		}
	}
	return out, nil
}
