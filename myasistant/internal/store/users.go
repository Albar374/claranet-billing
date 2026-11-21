package store

import (
	"context"
	"crypto/rand"
	"database/sql"
	"encoding/base64"
	"errors"
	"fmt"
	"strings"
	"time"

	"golang.org/x/crypto/bcrypt"
)

// ErrNotFound is returned when a lookup matches no row.
var ErrNotFound = errors.New("not found")

// HashPassword produces a bcrypt hash for storage.
func HashPassword(plain string) (string, error) {
	b, err := bcrypt.GenerateFromPassword([]byte(plain), bcrypt.DefaultCost)
	return string(b), err
}

// CheckPassword compares a plaintext password against a stored hash.
func CheckPassword(hash, plain string) bool {
	return bcrypt.CompareHashAndPassword([]byte(hash), []byte(plain)) == nil
}

func scanUser(s interface{ Scan(...any) error }) (*User, error) {
	var u User
	var last, created sql.NullString
	var active int
	if err := s.Scan(&u.ID, &u.Username, &u.Email, &u.DisplayName, &u.Password, &u.Role, &active, &last, &created); err != nil {
		return nil, err
	}
	u.IsActive = active == 1
	u.LastLoginAt = scanTime(last)
	u.CreatedAt = scanTimeValue(created)
	return &u, nil
}

const userCols = `id, username, email, display_name, password_hash, role, is_active, last_login_at, created_at`

// CreateUser inserts a dashboard user with a hashed password.
func (db *DB) CreateUser(ctx context.Context, u *User, plainPassword string) error {
	hash, err := HashPassword(plainPassword)
	if err != nil {
		return err
	}
	res, err := db.ExecContext(ctx,
		`INSERT INTO users (username, email, display_name, password_hash, role, is_active, created_at)
		 VALUES (?, ?, ?, ?, ?, ?, ?)`,
		strings.ToLower(strings.TrimSpace(u.Username)), u.Email, u.DisplayName, hash, u.Role, boolInt(u.IsActive), now())
	if err != nil {
		return err
	}
	u.ID, _ = res.LastInsertId()
	u.Password = hash
	u.CreatedAt = time.Now().UTC()
	return nil
}

// UpdateUser stores profile fields; an empty password leaves it unchanged.
func (db *DB) UpdateUser(ctx context.Context, u *User, newPassword string) error {
	if newPassword != "" {
		hash, err := HashPassword(newPassword)
		if err != nil {
			return err
		}
		if _, err := db.ExecContext(ctx, `UPDATE users SET password_hash = ? WHERE id = ?`, hash, u.ID); err != nil {
			return err
		}
	}
	_, err := db.ExecContext(ctx,
		`UPDATE users SET email = ?, display_name = ?, role = ?, is_active = ? WHERE id = ?`,
		u.Email, u.DisplayName, u.Role, boolInt(u.IsActive), u.ID)
	return err
}

// DeleteUser removes a user and cascades their sessions.
func (db *DB) DeleteUser(ctx context.Context, id int64) error {
	_, err := db.ExecContext(ctx, `DELETE FROM users WHERE id = ?`, id)
	return err
}

// UserByUsername looks a user up by their login name.
func (db *DB) UserByUsername(ctx context.Context, username string) (*User, error) {
	row := db.QueryRowContext(ctx, `SELECT `+userCols+` FROM users WHERE username = ?`, strings.ToLower(strings.TrimSpace(username)))
	u, err := scanUser(row)
	if errors.Is(err, sql.ErrNoRows) {
		return nil, ErrNotFound
	}
	return u, err
}

// UserByID looks a user up by primary key.
func (db *DB) UserByID(ctx context.Context, id int64) (*User, error) {
	row := db.QueryRowContext(ctx, `SELECT `+userCols+` FROM users WHERE id = ?`, id)
	u, err := scanUser(row)
	if errors.Is(err, sql.ErrNoRows) {
		return nil, ErrNotFound
	}
	return u, err
}

// ListUsers returns every dashboard user, newest first.
func (db *DB) ListUsers(ctx context.Context) ([]*User, error) {
	rows, err := db.QueryContext(ctx, `SELECT `+userCols+` FROM users ORDER BY id`)
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	var out []*User
	for rows.Next() {
		u, err := scanUser(rows)
		if err != nil {
			return nil, err
		}
		out = append(out, u)
	}
	return out, rows.Err()
}

// CountUsers reports how many accounts exist.
func (db *DB) CountUsers(ctx context.Context) (int, error) {
	var n int
	err := db.QueryRowContext(ctx, `SELECT COUNT(*) FROM users`).Scan(&n)
	return n, err
}

// TouchLogin records the last successful sign-in.
func (db *DB) TouchLogin(ctx context.Context, id int64) error {
	_, err := db.ExecContext(ctx, `UPDATE users SET last_login_at = ? WHERE id = ?`, now(), id)
	return err
}

// NewToken returns a URL-safe random identifier.
func NewToken(n int) string {
	b := make([]byte, n)
	if _, err := rand.Read(b); err != nil {
		return fmt.Sprintf("%d", time.Now().UnixNano())
	}
	return base64.RawURLEncoding.EncodeToString(b)
}

// CreateSession issues a login session valid for ttl.
func (db *DB) CreateSession(ctx context.Context, userID int64, ttl time.Duration, ua, ip string) (*Session, error) {
	s := &Session{
		ID:        NewToken(32),
		UserID:    userID,
		UserAgent: ua,
		IP:        ip,
		ExpiresAt: time.Now().Add(ttl),
		CreatedAt: time.Now(),
	}
	_, err := db.ExecContext(ctx,
		`INSERT INTO sessions (id, user_id, user_agent, ip, expires_at, created_at) VALUES (?, ?, ?, ?, ?, ?)`,
		s.ID, s.UserID, s.UserAgent, s.IP, formatTime(s.ExpiresAt), now())
	if err != nil {
		return nil, err
	}
	return s, nil
}

// UserBySession resolves an active session cookie to its owner.
func (db *DB) UserBySession(ctx context.Context, sessionID string) (*User, error) {
	if sessionID == "" {
		return nil, ErrNotFound
	}
	row := db.QueryRowContext(ctx,
		`SELECT u.id, u.username, u.email, u.display_name, u.password_hash, u.role, u.is_active, u.last_login_at, u.created_at
		 FROM sessions s JOIN users u ON u.id = s.user_id
		 WHERE s.id = ? AND s.expires_at > ?`, sessionID, now())
	u, err := scanUser(row)
	if errors.Is(err, sql.ErrNoRows) {
		return nil, ErrNotFound
	}
	if err != nil {
		return nil, err
	}
	if !u.IsActive {
		return nil, ErrNotFound
	}
	return u, nil
}

// DeleteSession signs a single session out.
func (db *DB) DeleteSession(ctx context.Context, id string) error {
	_, err := db.ExecContext(ctx, `DELETE FROM sessions WHERE id = ?`, id)
	return err
}

// PurgeExpiredSessions drops stale sessions.
func (db *DB) PurgeExpiredSessions(ctx context.Context) error {
	_, err := db.ExecContext(ctx, `DELETE FROM sessions WHERE expires_at <= ?`, now())
	return err
}

func boolInt(b bool) int {
	if b {
		return 1
	}
	return 0
}
