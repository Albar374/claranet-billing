package store

import (
	"context"
	"strings"
)

// ContactNamesFor resolves mentioned numbers to the names this device has
// saved for them.
//
// Only the saved name counts. A contacts row can also carry push_name — the
// name the other person chose for themselves — and that is not "a contact we
// saved": treating it as one would print a stranger's self-chosen label as if
// the operator had filed it. A number with no saved name is simply absent from
// the result, and the page prints the number.
func (db *DB) ContactNamesFor(ctx context.Context, deviceID string, digits []string) (map[string]string, error) {
	out := map[string]string{}
	if deviceID == "" || len(digits) == 0 {
		return out, nil
	}
	ph := make([]string, 0, len(digits)*2)
	args := []any{deviceID}
	for _, d := range digits {
		d = strings.TrimSpace(d)
		if d == "" {
			continue
		}
		// Matched two ways because a contact row may be keyed by either: the
		// phone column when WhatsApp gave us one, the JID otherwise.
		ph = append(ph, "phone = ?", "jid LIKE ?")
		args = append(args, d, d+"@%")
	}
	if len(ph) == 0 {
		return out, nil
	}
	rows, err := db.QueryContext(ctx,
		`SELECT jid, phone, name FROM contacts
		 WHERE device_id = ? AND TRIM(name) <> '' AND (`+strings.Join(ph, " OR ")+`)`, args...)
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	for rows.Next() {
		var jid, phone, name string
		if err := rows.Scan(&jid, &phone, &name); err != nil {
			return nil, err
		}
		name = strings.TrimSpace(name)
		if p := strings.TrimSpace(phone); p != "" {
			out[p] = name
		}
		if i := strings.IndexByte(jid, '@'); i > 0 {
			out[jid[:i]] = name
		}
	}
	return out, rows.Err()
}
