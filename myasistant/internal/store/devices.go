package store

import (
	"context"
	"database/sql"
	"errors"
	"time"
)

const deviceCols = `id, name, jid, push_name, status, auto_reply, reply_groups, reply_private, agent_id, supervisor_numbers, last_seen_at, created_at`

func scanDevice(s interface{ Scan(...any) error }) (*Device, error) {
	var d Device
	var jid, push sql.NullString
	var last, created sql.NullString
	var agent sql.NullInt64
	var sup sql.NullString
	var auto, grp, priv int
	if err := s.Scan(&d.ID, &d.Name, &jid, &push, &d.Status, &auto, &grp, &priv, &agent, &sup, &last, &created); err != nil {
		return nil, err
	}
	d.SupervisorNumbers = sup.String
	d.JID = jid.String
	d.PushName = push.String
	d.AutoReply = auto == 1
	d.ReplyGroups = grp == 1
	d.ReplyPrivate = priv == 1
	if agent.Valid {
		v := agent.Int64
		d.AgentID = &v
	}
	d.LastSeenAt = scanTime(last)
	d.CreatedAt = scanTimeValue(created)
	return &d, nil
}

// CreateDevice registers a new WhatsApp connection slot.
func (db *DB) CreateDevice(ctx context.Context, d *Device) error {
	if d.ID == "" {
		d.ID = NewToken(9)
	}
	d.CreatedAt = time.Now().UTC()
	_, err := db.ExecContext(ctx,
		`INSERT INTO devices (id, name, jid, push_name, status, auto_reply, reply_groups, reply_private, agent_id, supervisor_numbers, created_at)
		 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`,
		d.ID, d.Name, d.JID, d.PushName, d.Status, boolInt(d.AutoReply), boolInt(d.ReplyGroups), boolInt(d.ReplyPrivate), d.AgentID, d.SupervisorNumbers, now())
	return err
}

// UpdateDevice saves editable device settings.
func (db *DB) UpdateDevice(ctx context.Context, d *Device) error {
	_, err := db.ExecContext(ctx,
		`UPDATE devices SET name = ?, auto_reply = ?, reply_groups = ?, reply_private = ?, agent_id = ?, supervisor_numbers = ? WHERE id = ?`,
		d.Name, boolInt(d.AutoReply), boolInt(d.ReplyGroups), boolInt(d.ReplyPrivate), d.AgentID, d.SupervisorNumbers, d.ID)
	return err
}

// SetDeviceStatus records the live connection state and identity.
func (db *DB) SetDeviceStatus(ctx context.Context, id, status, jid, pushName string) error {
	if jid != "" || pushName != "" {
		_, err := db.ExecContext(ctx,
			`UPDATE devices SET status = ?, jid = COALESCE(NULLIF(?, ''), jid), push_name = COALESCE(NULLIF(?, ''), push_name), last_seen_at = ? WHERE id = ?`,
			status, jid, pushName, now(), id)
		return err
	}
	_, err := db.ExecContext(ctx, `UPDATE devices SET status = ?, last_seen_at = ? WHERE id = ?`, status, now(), id)
	return err
}

// ClearDeviceJID forgets the paired account after a logout.
func (db *DB) ClearDeviceJID(ctx context.Context, id string) error {
	_, err := db.ExecContext(ctx, `UPDATE devices SET jid = '', push_name = '', status = ? WHERE id = ?`, DeviceLoggedOut, id)
	return err
}

// DeviceByID fetches a single device.
func (db *DB) DeviceByID(ctx context.Context, id string) (*Device, error) {
	row := db.QueryRowContext(ctx, `SELECT `+deviceCols+` FROM devices WHERE id = ?`, id)
	d, err := scanDevice(row)
	if errors.Is(err, sql.ErrNoRows) {
		return nil, ErrNotFound
	}
	return d, err
}

// DeviceByJID finds the device bound to a WhatsApp account.
func (db *DB) DeviceByJID(ctx context.Context, jid string) (*Device, error) {
	row := db.QueryRowContext(ctx, `SELECT `+deviceCols+` FROM devices WHERE jid = ?`, jid)
	d, err := scanDevice(row)
	if errors.Is(err, sql.ErrNoRows) {
		return nil, ErrNotFound
	}
	return d, err
}

// ListDevices returns all registered devices.
func (db *DB) ListDevices(ctx context.Context) ([]*Device, error) {
	rows, err := db.QueryContext(ctx, `SELECT `+deviceCols+` FROM devices ORDER BY created_at`)
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	var out []*Device
	for rows.Next() {
		d, err := scanDevice(rows)
		if err != nil {
			return nil, err
		}
		out = append(out, d)
	}
	return out, rows.Err()
}

// DeleteDevice removes the device row and its conversations.
// ResetDevice forgets the pairing and marks the device logged out, keeping
// every row that refers to it. There is deliberately no DeleteDevice any more:
// the cascade it used to run (messages, chats, schedules, report jobs) is how
// a dashboard click once erased a day of scheduled graphs.
func (db *DB) ResetDevice(ctx context.Context, id string) error {
	res, err := db.ExecContext(ctx,
		`UPDATE devices SET jid = '', push_name = '', status = ?, last_seen_at = ? WHERE id = ?`,
		DeviceLoggedOut, now(), id)
	if err != nil {
		return err
	}
	if n, _ := res.RowsAffected(); n == 0 {
		return sql.ErrNoRows
	}
	return nil
}

// CountDeviceWork says how many schedules and report jobs send through a
// device, which is what the dashboard must ask about before deleting it.
func (db *DB) CountDeviceWork(ctx context.Context, id string) (schedules, jobs int, err error) {
	if schedules, err = db.count(ctx, `SELECT COUNT(*) FROM schedules WHERE device_id = ?`, id); err != nil {
		return 0, 0, err
	}
	if jobs, err = db.count(ctx, `SELECT COUNT(*) FROM report_jobs WHERE device_id = ?`, id); err != nil {
		return 0, 0, err
	}
	return schedules, jobs, nil
}

// DeleteDevice removes the device row for good. Its scheduled messages and
// report jobs are never deleted: they are moved to moveTo when given, and
// otherwise left pointing at the old id so the Pesan Terjadwal page can
// reassign them. Chats and messages are kept too unless purgeChats is set.
// It returns how many schedules and report jobs were moved or kept.
func (db *DB) DeleteDevice(ctx context.Context, id, moveTo string, purgeChats bool) (schedules, jobs int, err error) {
	if moveTo != "" {
		if moveTo == id {
			return 0, 0, errors.New("perangkat tujuan tidak boleh perangkat yang dihapus")
		}
		if _, err := db.DeviceByID(ctx, moveTo); err != nil {
			return 0, 0, errors.New("perangkat tujuan tidak ditemukan")
		}
	}
	tx, err := db.BeginTx(ctx, nil)
	if err != nil {
		return 0, 0, err
	}
	defer func() { _ = tx.Rollback() }()
	if err := tx.QueryRowContext(ctx, `SELECT COUNT(*) FROM schedules WHERE device_id = ?`, id).Scan(&schedules); err != nil {
		return 0, 0, err
	}
	if err := tx.QueryRowContext(ctx, `SELECT COUNT(*) FROM report_jobs WHERE device_id = ?`, id).Scan(&jobs); err != nil {
		return 0, 0, err
	}
	if moveTo != "" {
		for _, q := range []string{
			`UPDATE schedules SET device_id = ? WHERE device_id = ?`,
			`UPDATE report_jobs SET device_id = ? WHERE device_id = ?`,
		} {
			if _, err := tx.ExecContext(ctx, q, moveTo, id); err != nil {
				return 0, 0, err
			}
		}
	}
	if purgeChats {
		for _, q := range []string{
			`DELETE FROM media_retry WHERE device_id = ?`,
			`DELETE FROM messages WHERE device_id = ?`,
			`DELETE FROM chat_facts WHERE chat_id IN (SELECT id FROM chats WHERE device_id = ?)`,
			`DELETE FROM chat_memory WHERE chat_id IN (SELECT id FROM chats WHERE device_id = ?)`,
			`DELETE FROM chats WHERE device_id = ?`,
			`DELETE FROM contacts WHERE device_id = ?`,
		} {
			if _, err := tx.ExecContext(ctx, q, id); err != nil {
				return 0, 0, err
			}
		}
	}
	if !purgeChats {
		// The chats stay behind under this id; remember which account they
		// belong to so a later pairing of the same number can adopt them.
		var jid, name string
		if err := tx.QueryRowContext(ctx, `SELECT jid, name FROM devices WHERE id = ?`, id).Scan(&jid, &name); err == nil && jid != "" {
			if _, err := tx.ExecContext(ctx,
				`INSERT OR REPLACE INTO device_tombstones (old_id, jid, name, deleted_at) VALUES (?, ?, ?, ?)`,
				id, jid, name, now()); err != nil {
				return 0, 0, err
			}
		}
	}
	res, err := tx.ExecContext(ctx, `DELETE FROM devices WHERE id = ?`, id)
	if err != nil {
		return 0, 0, err
	}
	if n, _ := res.RowsAffected(); n == 0 {
		return 0, 0, sql.ErrNoRows
	}
	return schedules, jobs, tx.Commit()
}

// AdoptOrphanChats moves everything a deleted device left behind onto the
// device that has just paired with the same WhatsApp account. Chats that the
// new device already created for the same JID are merged (messages and
// per-chat records move to the existing row, the orphan row goes); the rest
// are simply re-pointed. Scheduled messages and report jobs follow too, so a
// number that is deleted and re-added keeps working. Returns the number of
// chats adopted or merged.
func (db *DB) AdoptOrphanChats(ctx context.Context, newID, jid string) (int, error) {
	if newID == "" || jid == "" {
		return 0, nil
	}
	rows, err := db.QueryContext(ctx, `SELECT old_id FROM device_tombstones WHERE jid = ? AND old_id <> ?`, jid, newID)
	if err != nil {
		return 0, err
	}
	var olds []string
	for rows.Next() {
		var id string
		if err := rows.Scan(&id); err != nil {
			rows.Close()
			return 0, err
		}
		olds = append(olds, id)
	}
	rows.Close()
	if len(olds) == 0 {
		return 0, nil
	}

	tx, err := db.BeginTx(ctx, nil)
	if err != nil {
		return 0, err
	}
	defer func() { _ = tx.Rollback() }()
	adopted := 0
	for _, old := range olds {
		crows, err := tx.QueryContext(ctx, `SELECT id, jid FROM chats WHERE device_id = ?`, old)
		if err != nil {
			return 0, err
		}
		type orphan struct {
			id  int64
			jid string
		}
		var orphans []orphan
		for crows.Next() {
			var o orphan
			if err := crows.Scan(&o.id, &o.jid); err != nil {
				crows.Close()
				return 0, err
			}
			orphans = append(orphans, o)
		}
		crows.Close()

		for _, o := range orphans {
			var existing int64
			err := tx.QueryRowContext(ctx, `SELECT id FROM chats WHERE device_id = ? AND jid = ?`, newID, o.jid).Scan(&existing)
			switch {
			case errors.Is(err, sql.ErrNoRows):
				if _, err := tx.ExecContext(ctx, `UPDATE chats SET device_id = ? WHERE id = ?`, newID, o.id); err != nil {
					return 0, err
				}
			case err != nil:
				return 0, err
			default:
				// Merge into the row the new device already has.
				for _, q := range []string{
					`UPDATE OR IGNORE messages SET chat_id = ?1 WHERE chat_id = ?2`,
					`UPDATE OR IGNORE followups SET chat_id = ?1 WHERE chat_id = ?2`,
					`UPDATE OR IGNORE escalations SET chat_id = ?1 WHERE chat_id = ?2`,
					`UPDATE OR IGNORE prospects SET chat_id = ?1 WHERE chat_id = ?2`,
					`UPDATE OR IGNORE maintenance_hits SET chat_id = ?1 WHERE chat_id = ?2`,
					`UPDATE OR IGNORE chat_facts SET chat_id = ?1 WHERE chat_id = ?2`,
					`UPDATE OR IGNORE chat_memory SET chat_id = ?1 WHERE chat_id = ?2`,
					`DELETE FROM maintenance_hits WHERE chat_id = ?2`,
					`DELETE FROM chat_facts WHERE chat_id = ?2`,
					`DELETE FROM chat_memory WHERE chat_id = ?2`,
					`UPDATE chats SET unread = unread + (SELECT unread FROM chats WHERE id = ?2),
						last_message_at = MAX(COALESCE(last_message_at, ''), COALESCE((SELECT last_message_at FROM chats WHERE id = ?2), ''))
					 WHERE id = ?1`,
					`DELETE FROM chats WHERE id = ?2`,
				} {
					if _, err := tx.ExecContext(ctx, q, existing, o.id); err != nil {
						return 0, err
					}
				}
			}
			adopted++
		}

		// Everything keyed by the old device id follows the chats. Messages
		// and contacts carry a unique index with the device id, so a row the
		// new device already has is dropped rather than duplicated.
		for _, q := range []string{
			`UPDATE OR IGNORE messages SET device_id = ?1 WHERE device_id = ?2`,
			`DELETE FROM messages WHERE device_id = ?2`,
			`UPDATE OR IGNORE contacts SET device_id = ?1 WHERE device_id = ?2`,
			`DELETE FROM contacts WHERE device_id = ?2`,
			`UPDATE media_retry SET device_id = ?1 WHERE device_id = ?2`,
			`UPDATE schedules SET device_id = ?1 WHERE device_id = ?2`,
			`UPDATE report_jobs SET device_id = ?1 WHERE device_id = ?2`,
			`UPDATE reports SET device_id = ?1 WHERE device_id = ?2`,
			`UPDATE followups SET device_id = ?1 WHERE device_id = ?2`,
			`UPDATE escalations SET device_id = ?1 WHERE device_id = ?2`,
			`UPDATE prospects SET device_id = ?1 WHERE device_id = ?2`,
			`UPDATE maintenance_hits SET device_id = ?1 WHERE device_id = ?2`,
			`UPDATE customer_links SET device_id = ?1 WHERE device_id = ?2`,
			`DELETE FROM device_tombstones WHERE old_id = ?2`,
		} {
			if _, err := tx.ExecContext(ctx, q, newID, old); err != nil {
				return 0, err
			}
		}
	}
	return adopted, tx.Commit()
}

// MarkAllDevicesOffline resets state at boot before reconnecting.
func (db *DB) MarkAllDevicesOffline(ctx context.Context) error {
	// The app-channel device has no socket to lose; it keeps its own status.
	_, err := db.ExecContext(ctx, `UPDATE devices SET status = ? WHERE status <> ? AND id <> ?`, DeviceDisconnected, DeviceLoggedOut, AppDeviceID)
	return err
}
