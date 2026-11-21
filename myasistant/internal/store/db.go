package store

import (
	"context"
	"database/sql"
	"fmt"
	"os"
	"path/filepath"
	"time"

	_ "modernc.org/sqlite"
)

// DB wraps the application database handle.
type DB struct {
	*sql.DB
	loc *time.Location
}

// Open connects to SQLite and applies the application schema. The same file is
// shared with the whatsmeow session store, whose tables are prefixed.
func Open(dsn string, loc *time.Location) (*DB, error) {
	sqlDB, err := sql.Open("sqlite", dsn)
	if err != nil {
		return nil, fmt.Errorf("open sqlite: %w", err)
	}
	// SQLite tolerates exactly one writer; keep the pool small and predictable.
	sqlDB.SetMaxOpenConns(1)
	sqlDB.SetMaxIdleConns(1)
	sqlDB.SetConnMaxLifetime(0)

	ctx, cancel := context.WithTimeout(context.Background(), 10*time.Second)
	defer cancel()
	if err := sqlDB.PingContext(ctx); err != nil {
		return nil, fmt.Errorf("ping sqlite: %w", err)
	}
	if loc == nil {
		loc = time.Local
	}
	db := &DB{DB: sqlDB, loc: loc}
	if err := db.migrate(ctx); err != nil {
		return nil, err
	}
	return db, nil
}

// Location returns the timezone used for scheduling and reports.
func (db *DB) Location() *time.Location { return db.loc }

// tsLayout is the only layout this package writes. It is UTC and fixed width,
// so SQLite can compare timestamps as plain strings. RFC3339Nano cannot be used
// for that: it trims trailing zeros, which makes "12:00:00.5Z" sort after
// "12:00:00.51Z" and silently drops rows from a BETWEEN window.
const tsLayout = "2006-01-02T15:04:05.000000000Z"

// formatTime renders a timestamp in the comparable storage layout.
func formatTime(t time.Time) string { return t.UTC().Format(tsLayout) }

func nullTime(t *time.Time) any {
	if t == nil {
		return nil
	}
	return formatTime(*t)
}

func scanTime(v sql.NullString) *time.Time {
	if !v.Valid || v.String == "" {
		return nil
	}
	for _, layout := range []string{tsLayout, time.RFC3339Nano, time.RFC3339, "2006-01-02 15:04:05.999999999-07:00", "2006-01-02 15:04:05"} {
		if t, err := time.Parse(layout, v.String); err == nil {
			return &t
		}
	}
	return nil
}

func scanTimeValue(v sql.NullString) time.Time {
	if t := scanTime(v); t != nil {
		return *t
	}
	return time.Time{}
}

func now() string { return formatTime(time.Now()) }

// BackupTo writes a consistent copy of the database to path, using SQLite's
// VACUUM INTO: it runs inside the engine, so the copy is complete even while
// other connections keep writing. An existing file is replaced.
func (db *DB) BackupTo(ctx context.Context, path string) error {
	if err := os.MkdirAll(filepath.Dir(path), 0o750); err != nil {
		return err
	}
	tmp := path + ".tmp"
	_ = os.Remove(tmp)
	if _, err := db.ExecContext(ctx, `VACUUM INTO ?`, tmp); err != nil {
		_ = os.Remove(tmp)
		return fmt.Errorf("vacuum into: %w", err)
	}
	return os.Rename(tmp, path)
}
