package store

import (
	"context"
	"database/sql"
	"encoding/json"
	"errors"
	"strings"
	"time"
)

// ModemProfile is how to log in to one modem model's web UI: the default
// credentials and, when the heuristics are not enough, the CSS selectors of
// the login form and the pages worth reading after login.
type ModemProfile struct {
	ID             int64    `json:"id"`
	Name           string   `json:"name"`
	Vendor         string   `json:"vendor"`
	Username       string   `json:"username"`
	Password       string   `json:"password"`
	Scheme         string   `json:"scheme"` // http | https
	Port           int      `json:"port"`
	LoginPath      string   `json:"login_path"`
	UserSelector   string   `json:"user_selector"`
	PassSelector   string   `json:"pass_selector"`
	SubmitSelector string   `json:"submit_selector"`
	StatusPaths    []string `json:"status_paths"`
	Hint           string   `json:"hint"`
	Notes          string   `json:"notes"`
	IsDefault      bool     `json:"is_default"`
	// WiFi page mapping, for the write action. Empty selectors fall back to
	// heuristics (inputs named like ssid / key / psk, a Save/Apply button).
	WiFiPath string `json:"wifi_path"`
	// NetworkPath is the vendor's network menu (WAN/LAN/routing/DHCP). It is
	// opened first during a configuration read, like WiFiPath, so a menu the
	// crawl cannot discover on its own still makes it into the report.
	NetworkPath      string    `json:"network_path"`
	WiFiSSIDSelector string    `json:"wifi_ssid_selector"`
	WiFiPassSelector string    `json:"wifi_pass_selector"`
	WiFiSaveSelector string    `json:"wifi_save_selector"`
	CreatedBy        string    `json:"created_by"`
	CreatedAt        time.Time `json:"created_at"`
	UpdatedAt        time.Time `json:"updated_at"`
}

// ModemCheck is one remote check the bot ran.
type ModemCheck struct {
	ID          int64           `json:"id"`
	ProfileID   *int64          `json:"profile_id"`
	ProfileName string          `json:"profile_name"`
	Kind        string          `json:"kind"`    // check | wifi
	Request     string          `json:"request"` // what was asked, e.g. the new SSID
	Target      string          `json:"target"`
	CustomerRef string          `json:"customer_ref"`
	Mode        string          `json:"mode"` // browser | http
	OK          bool            `json:"ok"`
	LoggedIn    bool            `json:"logged_in"`
	Title       string          `json:"title"`
	Summary     string          `json:"summary"`
	Metrics     json.RawMessage `json:"metrics"`
	PageText    string          `json:"page_text,omitempty"`
	Screenshot  string          `json:"screenshot"` // media-relative path, "" when none
	Error       string          `json:"error"`
	DurationMS  int64           `json:"duration_ms"`
	CreatedBy   string          `json:"created_by"`
	CreatedAt   time.Time       `json:"created_at"`
}

const modemProfileCols = `id, name, vendor, username, password, scheme, port, login_path, user_selector, pass_selector,
	submit_selector, status_paths, hint, notes, is_default, created_by, created_at, updated_at,
	wifi_path, wifi_ssid_selector, wifi_pass_selector, wifi_save_selector, network_path`

func scanModemProfile(s interface{ Scan(...any) error }) (*ModemProfile, error) {
	var p ModemProfile
	var paths string
	var def int
	var created, updated sql.NullString
	if err := s.Scan(&p.ID, &p.Name, &p.Vendor, &p.Username, &p.Password, &p.Scheme, &p.Port, &p.LoginPath, &p.UserSelector,
		&p.PassSelector, &p.SubmitSelector, &paths, &p.Hint, &p.Notes, &def, &p.CreatedBy, &created, &updated,
		&p.WiFiPath, &p.WiFiSSIDSelector, &p.WiFiPassSelector, &p.WiFiSaveSelector, &p.NetworkPath); err != nil {
		return nil, err
	}
	p.StatusPaths = []string{}
	_ = json.Unmarshal([]byte(paths), &p.StatusPaths)
	p.IsDefault = def == 1
	p.CreatedAt, p.UpdatedAt = scanTimeValue(created), scanTimeValue(updated)
	return &p, nil
}

func (p *ModemProfile) normalize() error {
	p.Name = strings.TrimSpace(p.Name)
	if p.Name == "" {
		return errors.New("nama profil modem wajib diisi")
	}
	p.Scheme = strings.ToLower(strings.TrimSpace(p.Scheme))
	if p.Scheme != "https" {
		p.Scheme = "http"
	}
	if p.Port <= 0 || p.Port > 65535 {
		if p.Scheme == "https" {
			p.Port = 443
		} else {
			p.Port = 80
		}
	}
	p.LoginPath = strings.TrimSpace(p.LoginPath)
	if p.LoginPath == "" {
		p.LoginPath = "/"
	}
	if !strings.HasPrefix(p.LoginPath, "/") {
		p.LoginPath = "/" + p.LoginPath
	}
	clean := make([]string, 0, len(p.StatusPaths))
	for _, sp := range p.StatusPaths {
		sp = strings.TrimSpace(sp)
		if sp == "" {
			continue
		}
		if !strings.HasPrefix(sp, "/") {
			sp = "/" + sp
		}
		clean = append(clean, sp)
	}
	p.StatusPaths = clean
	p.WiFiPath = strings.TrimSpace(p.WiFiPath)
	if p.WiFiPath != "" && !strings.HasPrefix(p.WiFiPath, "/") {
		p.WiFiPath = "/" + p.WiFiPath
	}
	p.NetworkPath = strings.TrimSpace(p.NetworkPath)
	if p.NetworkPath != "" && !strings.HasPrefix(p.NetworkPath, "/") {
		p.NetworkPath = "/" + p.NetworkPath
	}
	return nil
}

func pathsJSON(p []string) string {
	if p == nil {
		p = []string{}
	}
	b, _ := json.Marshal(p)
	return string(b)
}

// CreateModemProfile inserts a profile. A default profile demotes the
// previous default.
func (db *DB) CreateModemProfile(ctx context.Context, p *ModemProfile) error {
	if err := p.normalize(); err != nil {
		return err
	}
	ts := time.Now()
	p.CreatedAt, p.UpdatedAt = ts, ts
	tx, err := db.BeginTx(ctx, nil)
	if err != nil {
		return err
	}
	defer func() { _ = tx.Rollback() }()
	if p.IsDefault {
		if _, err := tx.ExecContext(ctx, `UPDATE modem_profiles SET is_default = 0`); err != nil {
			return err
		}
	}
	res, err := tx.ExecContext(ctx,
		`INSERT INTO modem_profiles (name, vendor, username, password, scheme, port, login_path, user_selector, pass_selector,
			submit_selector, status_paths, hint, notes, is_default, created_by, created_at, updated_at,
			wifi_path, wifi_ssid_selector, wifi_pass_selector, wifi_save_selector, network_path)
		 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`,
		p.Name, p.Vendor, p.Username, p.Password, p.Scheme, p.Port, p.LoginPath, p.UserSelector, p.PassSelector,
		p.SubmitSelector, pathsJSON(p.StatusPaths), p.Hint, p.Notes, boolInt(p.IsDefault), p.CreatedBy, formatTime(ts), formatTime(ts),
		p.WiFiPath, p.WiFiSSIDSelector, p.WiFiPassSelector, p.WiFiSaveSelector, p.NetworkPath)
	if err != nil {
		return err
	}
	p.ID, _ = res.LastInsertId()
	return tx.Commit()
}

// UpdateModemProfile rewrites a profile.
func (db *DB) UpdateModemProfile(ctx context.Context, p *ModemProfile) error {
	if err := p.normalize(); err != nil {
		return err
	}
	p.UpdatedAt = time.Now()
	tx, err := db.BeginTx(ctx, nil)
	if err != nil {
		return err
	}
	defer func() { _ = tx.Rollback() }()
	if p.IsDefault {
		if _, err := tx.ExecContext(ctx, `UPDATE modem_profiles SET is_default = 0 WHERE id != ?`, p.ID); err != nil {
			return err
		}
	}
	if _, err := tx.ExecContext(ctx,
		`UPDATE modem_profiles SET name = ?, vendor = ?, username = ?, password = ?, scheme = ?, port = ?, login_path = ?,
			user_selector = ?, pass_selector = ?, submit_selector = ?, status_paths = ?, hint = ?, notes = ?, is_default = ?, updated_at = ?,
			wifi_path = ?, wifi_ssid_selector = ?, wifi_pass_selector = ?, wifi_save_selector = ?, network_path = ?
		 WHERE id = ?`,
		p.Name, p.Vendor, p.Username, p.Password, p.Scheme, p.Port, p.LoginPath, p.UserSelector, p.PassSelector, p.SubmitSelector,
		pathsJSON(p.StatusPaths), p.Hint, p.Notes, boolInt(p.IsDefault), formatTime(p.UpdatedAt),
		p.WiFiPath, p.WiFiSSIDSelector, p.WiFiPassSelector, p.WiFiSaveSelector, p.NetworkPath, p.ID); err != nil {
		return err
	}
	return tx.Commit()
}

// ModemProfileByID returns one profile.
func (db *DB) ModemProfileByID(ctx context.Context, id int64) (*ModemProfile, error) {
	return scanModemProfile(db.QueryRowContext(ctx, `SELECT `+modemProfileCols+` FROM modem_profiles WHERE id = ?`, id))
}

// ListModemProfiles returns every profile, default first, then by name.
func (db *DB) ListModemProfiles(ctx context.Context) ([]*ModemProfile, error) {
	rows, err := db.QueryContext(ctx, `SELECT `+modemProfileCols+` FROM modem_profiles ORDER BY is_default DESC, name COLLATE NOCASE`)
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	out := []*ModemProfile{}
	for rows.Next() {
		p, err := scanModemProfile(rows)
		if err != nil {
			return nil, err
		}
		out = append(out, p)
	}
	return out, rows.Err()
}

// DeleteModemProfile removes a profile; its past checks keep the name.
func (db *DB) DeleteModemProfile(ctx context.Context, id int64) error {
	res, err := db.ExecContext(ctx, `DELETE FROM modem_profiles WHERE id = ?`, id)
	if err != nil {
		return err
	}
	if n, _ := res.RowsAffected(); n == 0 {
		return sql.ErrNoRows
	}
	return nil
}

const modemCheckCols = `id, profile_id, profile_name, target, customer_ref, mode, ok, logged_in, title, summary, metrics,
	page_text, screenshot, error, duration_ms, created_by, created_at, kind, request`

func scanModemCheck(s interface{ Scan(...any) error }, withText bool) (*ModemCheck, error) {
	var c ModemCheck
	var pid sql.NullInt64
	var ok, logged int
	var metrics, created string
	if err := s.Scan(&c.ID, &pid, &c.ProfileName, &c.Target, &c.CustomerRef, &c.Mode, &ok, &logged, &c.Title, &c.Summary, &metrics,
		&c.PageText, &c.Screenshot, &c.Error, &c.DurationMS, &c.CreatedBy, &created, &c.Kind, &c.Request); err != nil {
		return nil, err
	}
	if pid.Valid {
		v := pid.Int64
		c.ProfileID = &v
	}
	c.OK, c.LoggedIn = ok == 1, logged == 1
	if strings.TrimSpace(metrics) == "" || !json.Valid([]byte(metrics)) {
		metrics = "{}"
	}
	c.Metrics = json.RawMessage(metrics)
	if !withText {
		c.PageText = ""
	}
	c.CreatedAt = scanTimeValue(sql.NullString{String: created, Valid: created != ""})
	return &c, nil
}

// CreateModemCheck records one run.
func (db *DB) CreateModemCheck(ctx context.Context, c *ModemCheck) error {
	if len(c.Metrics) == 0 || !json.Valid(c.Metrics) {
		c.Metrics = json.RawMessage(`{}`)
	}
	if c.Kind == "" {
		c.Kind = "check"
	}
	c.CreatedAt = time.Now()
	res, err := db.ExecContext(ctx,
		`INSERT INTO modem_checks (profile_id, profile_name, target, customer_ref, mode, ok, logged_in, title, summary, metrics,
			page_text, screenshot, error, duration_ms, created_by, created_at, kind, request)
		 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`,
		nullInt(c.ProfileID), c.ProfileName, c.Target, c.CustomerRef, c.Mode, boolInt(c.OK), boolInt(c.LoggedIn), c.Title, c.Summary,
		string(c.Metrics), c.PageText, c.Screenshot, c.Error, c.DurationMS, c.CreatedBy, formatTime(c.CreatedAt), c.Kind, c.Request)
	if err != nil {
		return err
	}
	c.ID, _ = res.LastInsertId()
	return nil
}

// ModemCheckByID returns one run with its page text.
func (db *DB) ModemCheckByID(ctx context.Context, id int64) (*ModemCheck, error) {
	return scanModemCheck(db.QueryRowContext(ctx, `SELECT `+modemCheckCols+` FROM modem_checks WHERE id = ?`, id), true)
}

// ListModemChecks returns recent runs without their page text.
func (db *DB) ListModemChecks(ctx context.Context, search string, limit int) ([]*ModemCheck, error) {
	if limit <= 0 || limit > 500 {
		limit = 100
	}
	where, args := "1 = 1", []any{}
	if q := strings.TrimSpace(search); q != "" {
		like := "%" + strings.ToLower(q) + "%"
		where = `(target LIKE ? OR lower(customer_ref) LIKE ? OR lower(profile_name) LIKE ? OR lower(summary) LIKE ?)`
		args = append(args, like, like, like, like)
	}
	args = append(args, limit)
	rows, err := db.QueryContext(ctx, `SELECT `+modemCheckCols+` FROM modem_checks WHERE `+where+` ORDER BY id DESC LIMIT ?`, args...)
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	out := []*ModemCheck{}
	for rows.Next() {
		c, err := scanModemCheck(rows, false)
		if err != nil {
			return nil, err
		}
		out = append(out, c)
	}
	return out, rows.Err()
}

// LastModemChangeAt returns when the newest WiFi change for a customer ref
// or target was run, for the once-per-hour limit. nil when there was none.
func (db *DB) LastModemChangeAt(ctx context.Context, customerRef, target string) (*time.Time, error) {
	var created sql.NullString
	// The ref is stored as "ID nama"; match the id as a whole first word so
	// PLG-7 never matches PLG-70.
	err := db.QueryRowContext(ctx,
		`SELECT created_at FROM modem_checks WHERE kind = 'wifi' AND ok = 1
		   AND (customer_ref = ? OR customer_ref LIKE ? || ' %' OR (? != '' AND target = ?)) ORDER BY id DESC LIMIT 1`,
		customerRef, customerRef, target, target).Scan(&created)
	if errors.Is(err, sql.ErrNoRows) {
		return nil, nil
	}
	if err != nil {
		return nil, err
	}
	return scanTime(created), nil
}

// ModemProfileForSerial picks the profile whose vendor or name matches the
// ONT serial prefix (ZTEG → ZTE, HWTC/HWHW → Huawei, FHTT → Fiberhome, ALCL
// → Nokia/Alcatel, TPLG → TP-Link); otherwise the default, otherwise the
// first. ok is false when there are no profiles at all.
func (db *DB) ModemProfileForSerial(ctx context.Context, serial string) (*ModemProfile, string, error) {
	list, err := db.ListModemProfiles(ctx)
	if err != nil || len(list) == 0 {
		return nil, "", err
	}
	prefix := strings.ToUpper(strings.TrimSpace(serial))
	if len(prefix) >= 4 {
		prefix = prefix[:4]
	}
	words := map[string][]string{
		"ZTEG": {"zte"}, "HWTC": {"huawei", "hw"}, "HWHW": {"huawei", "hw"}, "FHTT": {"fiberhome", "fh"},
		"ALCL": {"nokia", "alcatel"}, "TPLG": {"tp-link", "tplink"}, "GPON": {"gpon"}, "SCOM": {"sercomm"}, "DSNW": {"dasan"},
	}
	for _, w := range words[prefix] {
		for _, p := range list {
			if strings.Contains(strings.ToLower(p.Vendor+" "+p.Name), w) {
				return p, "nomor seri " + prefix, nil
			}
		}
	}
	for _, p := range list {
		if p.IsDefault {
			return p, "profil default", nil
		}
	}
	return list[0], "profil pertama", nil
}

// LastModemProfileFor returns the profile that last logged in successfully at
// this address, or nil when none has.
//
// It is how a second visit to the same modem skips the guessing: the brand of
// the box behind one IP does not change between two technician visits, and a
// profile that worked is better evidence than any prefix rule. Profiles that
// have since been deleted simply do not resolve, so the caller falls back to
// the ordinary ordering.
func (db *DB) LastModemProfileFor(ctx context.Context, target string) (*ModemProfile, error) {
	target = strings.TrimSpace(target)
	if target == "" {
		return nil, nil
	}
	var id sql.NullInt64
	err := db.QueryRowContext(ctx,
		`SELECT profile_id FROM modem_checks
		 WHERE target = ? AND logged_in = 1 AND profile_id IS NOT NULL
		 ORDER BY id DESC LIMIT 1`, target).Scan(&id)
	if errors.Is(err, sql.ErrNoRows) || !id.Valid {
		return nil, nil
	}
	if err != nil {
		return nil, err
	}
	p, err := db.ModemProfileByID(ctx, id.Int64)
	if errors.Is(err, ErrNotFound) {
		return nil, nil
	}
	return p, err
}
