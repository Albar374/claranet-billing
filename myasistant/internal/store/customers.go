package store

import (
	"context"
	"database/sql"
	"encoding/json"
	"errors"
	"strings"
	"time"
)

// CustomerLink remembers that a WhatsApp number was matched against a billing
// customer. It exists so that a registered customer is never asked to identify
// themselves twice: once billing has recognised the number, the binding
// survives a restart and a billing outage, and the bot keeps treating the chat
// as verified instead of falling back to "sebutkan ID pelanggan Anda".
//
// The key is the normalised phone number rather than a chat id, because the
// same person may write from a second device or after the chat row is cleaned
// up, and the number is what billing itself matches on.
type CustomerLink struct {
	Phone      string `json:"phone"`
	CustomerID string `json:"customer_id"`
	Name       string `json:"name"`
	Payload    string `json:"payload"`
	// Verifikasi is how billing recognised the number: "nomor_terdaftar" for a
	// number written on the account, "id_pelanggan" or "nomor_hp" for a proof
	// the sender typed once. Only the first kind lasts forever.
	Verifikasi string `json:"verifikasi"`
	// ExpiresAt is the end of the verification window, nil when there is none.
	// A row that has run out may not be served any more, and its owner is owed
	// one closing message.
	ExpiresAt *time.Time `json:"expires_at"`
	// DeviceID and ChatJID say where this person can be reached. They are here
	// because the closing message is sent outside any conversation — by the
	// scheduler, long after the last reply — and nothing else in the row says
	// which device to send it through.
	DeviceID   string    `json:"device_id"`
	ChatJID    string    `json:"chat_jid"`
	VerifiedAt time.Time `json:"verified_at"`
	CheckedAt  time.Time `json:"checked_at"`
}

// VerifRegistered mirrors billing.VerifRegistered. The store cannot import the
// billing package — the dependency runs the other way — and the value is part
// of the stored row, so it is spelled out once here and asserted equal in the
// bot's tests.
const VerifRegistered = "nomor_terdaftar"

const customerLinkCols = `phone, customer_id, name, payload, verifikasi, expires_at, device_id, chat_jid, verified_at, checked_at`

func scanCustomerLink(s interface{ Scan(...any) error }) (*CustomerLink, error) {
	var l CustomerLink
	var expires, verified, checked sql.NullString
	if err := s.Scan(&l.Phone, &l.CustomerID, &l.Name, &l.Payload, &l.Verifikasi,
		&expires, &l.DeviceID, &l.ChatJID, &verified, &checked); err != nil {
		return nil, err
	}
	l.ExpiresAt = scanTime(expires)
	l.VerifiedAt = scanTimeValue(verified)
	l.CheckedAt = scanTimeValue(checked)
	return &l, nil
}

// UpsertCustomerLink records (or refreshes) a verified number. VerifiedAt is
// kept from the first match on purpose: it answers "since when do we know this
// person", which a refresh must not reset. The window, on the other hand, is
// always overwritten — billing reports what is really left of it, so the last
// answer is the only correct one.
func (db *DB) UpsertCustomerLink(ctx context.Context, link *CustomerLink) error {
	phone := strings.TrimSpace(link.Phone)
	if phone == "" {
		return errors.New("customer link: nomor kosong")
	}
	ts := now()
	_, err := db.ExecContext(ctx,
		`INSERT INTO customer_links (`+customerLinkCols+`)
		 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
		 ON CONFLICT(phone) DO UPDATE SET
			customer_id = excluded.customer_id,
			name        = excluded.name,
			payload     = excluded.payload,
			verifikasi  = excluded.verifikasi,
			expires_at  = excluded.expires_at,
			device_id   = COALESCE(NULLIF(excluded.device_id, ''), device_id),
			chat_jid    = COALESCE(NULLIF(excluded.chat_jid, ''), chat_jid),
			checked_at  = excluded.checked_at`,
		phone, link.CustomerID, link.Name, link.Payload, link.Verifikasi,
		nullTime(link.ExpiresAt), link.DeviceID, link.ChatJID, ts, ts)
	return err
}

// CustomerLinkByPhone returns the stored binding, or ErrNotFound.
func (db *DB) CustomerLinkByPhone(ctx context.Context, phone string) (*CustomerLink, error) {
	phone = strings.TrimSpace(phone)
	if phone == "" {
		return nil, ErrNotFound
	}
	row := db.QueryRowContext(ctx, `SELECT `+customerLinkCols+` FROM customer_links WHERE phone = ?`, phone)
	l, err := scanCustomerLink(row)
	if errors.Is(err, sql.ErrNoRows) {
		return nil, ErrNotFound
	}
	if err != nil {
		return nil, err
	}
	return l, nil
}

// ExpiredCustomerLinks returns the bindings whose verification window has run
// out by at, oldest first. It is the scheduler's tick query, so it reads only
// the partial index on expires_at: a registered number stores no expiry and is
// not in that index at all, and no other table is touched.
func (db *DB) ExpiredCustomerLinks(ctx context.Context, at time.Time, limit int) ([]*CustomerLink, error) {
	if limit <= 0 {
		limit = 50
	}
	rows, err := db.QueryContext(ctx,
		`SELECT `+customerLinkCols+` FROM customer_links
		 WHERE expires_at IS NOT NULL AND expires_at <= ? AND verifikasi <> ?
		 ORDER BY expires_at LIMIT ?`, formatTime(at), VerifRegistered, limit)
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	var out []*CustomerLink
	for rows.Next() {
		l, err := scanCustomerLink(rows)
		if err != nil {
			return nil, err
		}
		out = append(out, l)
	}
	return out, rows.Err()
}

// DeleteCustomerLink drops a binding. It is called when billing itself answers
// that the number belongs to nobody, and when a verification window has been
// closed — the row's disappearance is what stops the closing notice from being
// sent a second time.
func (db *DB) DeleteCustomerLink(ctx context.Context, phone string) error {
	_, err := db.ExecContext(ctx, `DELETE FROM customer_links WHERE phone = ?`, strings.TrimSpace(phone))
	return err
}

// CountCustomerLinks reports how many numbers are known to be customers.
func (db *DB) CountCustomerLinks(ctx context.Context) (int, error) {
	var n int
	err := db.QueryRowContext(ctx, `SELECT COUNT(*) FROM customer_links`).Scan(&n)
	return n, err
}

// CustomerAreaByPhone reads the zone (else ODP, else OLT) billing linked to
// the customer behind a normalised number, from the stored lookup payload.
// Empty when the number is unknown or billing sent no place.
func (db *DB) CustomerAreaByPhone(ctx context.Context, phone string) string {
	link, err := db.CustomerLinkByPhone(ctx, strings.TrimSpace(phone))
	if err != nil || link == nil || link.Payload == "" {
		return ""
	}
	var l struct {
		Customers []struct {
			Zone string `json:"zone"`
			ODP  string `json:"odp"`
			OLT  string `json:"olt"`
		} `json:"pelanggan"`
	}
	if json.Unmarshal([]byte(link.Payload), &l) != nil {
		return ""
	}
	for _, c := range l.Customers {
		for _, v := range []string{c.Zone, c.ODP, c.OLT} {
			if v = strings.TrimSpace(v); v != "" {
				return v
			}
		}
	}
	return ""
}

// AllCustomerLinks returns up to limit bindings, newest first.
//
// Dipakai tugas berkala yang perlu menyapu pelanggan yang dikenal aplikasi
// ini. Dibatasi jumlahnya karena satu putaran tugas memanggil billing sekali
// per baris, dan tabel ini tumbuh seiring percakapan.
func (db *DB) AllCustomerLinks(ctx context.Context, limit int) ([]*CustomerLink, error) {
	if limit <= 0 || limit > 500 {
		limit = 100
	}
	rows, err := db.QueryContext(ctx,
		`SELECT `+customerLinkCols+` FROM customer_links ORDER BY rowid DESC LIMIT ?`, limit)
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	out := []*CustomerLink{}
	for rows.Next() {
		l, err := scanCustomerLink(rows)
		if err != nil {
			return nil, err
		}
		out = append(out, l)
	}
	return out, rows.Err()
}
