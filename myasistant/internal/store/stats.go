package store

import (
	"context"
	"database/sql"
	"time"
)

// Stats is the dashboard overview, serialised as-is.
type Stats struct {
	Devices            int `json:"devices"`
	DevicesOnline      int `json:"devices_online"`
	Chats              int `json:"chats"`
	Groups             int `json:"groups"`
	PrivateChats       int `json:"private_chats"`
	MessagesToday      int `json:"messages_today"`
	MessagesTotal      int `json:"messages_total"`
	IncomingToday      int `json:"incoming_today"`
	OutgoingToday      int `json:"outgoing_today"`
	AIRepliesToday     int `json:"ai_replies_today"`
	ManualRepliesToday int `json:"manual_replies_today"`
	UnreadChats        int `json:"unread_chats"`
	ActiveSchedules    int `json:"active_schedules"`
	Reports            int `json:"reports"`
	OpenFollowups      int `json:"open_followups"`
	ActiveMaintenances int `json:"active_maintenances"`
	NewProspects       int `json:"new_prospects"`
}

func (db *DB) localMidnight(t time.Time) time.Time {
	l := t.In(db.loc)
	return time.Date(l.Year(), l.Month(), l.Day(), 0, 0, 0, 0, db.loc)
}

func (db *DB) count(ctx context.Context, q string, args ...any) (int, error) {
	var n int
	if err := db.QueryRowContext(ctx, q, args...).Scan(&n); err != nil {
		return 0, err
	}
	return n, nil
}

// Stats gathers the headline counters.
func (db *DB) Stats(ctx context.Context) (*Stats, error) {
	s := &Stats{}
	today := formatTime(db.localMidnight(time.Now()))
	queries := []struct {
		dst  *int
		q    string
		args []any
	}{
		{&s.Devices, `SELECT COUNT(*) FROM devices`, nil},
		{&s.DevicesOnline, `SELECT COUNT(*) FROM devices WHERE status = ?`, []any{DeviceConnected}},
		{&s.Chats, `SELECT COUNT(*) FROM chats`, nil},
		{&s.Groups, `SELECT COUNT(*) FROM chats WHERE is_group = 1`, nil},
		{&s.PrivateChats, `SELECT COUNT(*) FROM chats WHERE is_group = 0`, nil},
		{&s.MessagesTotal, `SELECT COUNT(*) FROM messages`, nil},
		{&s.MessagesToday, `SELECT COUNT(*) FROM messages WHERE timestamp >= ?`, []any{today}},
		{&s.IncomingToday, `SELECT COUNT(*) FROM messages WHERE timestamp >= ? AND from_me = 0`, []any{today}},
		{&s.OutgoingToday, `SELECT COUNT(*) FROM messages WHERE timestamp >= ? AND from_me = 1`, []any{today}},
		{&s.AIRepliesToday, `SELECT COUNT(*) FROM messages WHERE timestamp >= ? AND source = ?`, []any{today, SourceAI}},
		{&s.ManualRepliesToday, `SELECT COUNT(*) FROM messages WHERE timestamp >= ? AND source = ?`, []any{today, SourceManual}},
		{&s.UnreadChats, `SELECT COUNT(*) FROM chats WHERE unread > 0`, nil},
		{&s.OpenFollowups, `SELECT COUNT(*) FROM followups WHERE status != 'done'`, nil},
		{&s.ActiveMaintenances, `SELECT COUNT(*) FROM maintenances WHERE status = 'active'`, nil},
		{&s.NewProspects, `SELECT COUNT(*) FROM prospects WHERE status = 'baru'`, nil},
		{&s.ActiveSchedules, `SELECT COUNT(*) FROM schedules WHERE status = 'active'`, nil},
		{&s.Reports, `SELECT COUNT(*) FROM reports`, nil},
	}
	for _, x := range queries {
		n, err := db.count(ctx, x.q, x.args...)
		if err != nil {
			return nil, err
		}
		*x.dst = n
	}
	return s, nil
}

// CountTakenOverChats reports how many conversations the bot is currently not
// answering because a human holds them. It is a one-line query rather than a
// field on Stats because the dashboard overview does not show it and the
// supervisor's status tool is the only caller.
func (db *DB) CountTakenOverChats(ctx context.Context) (int, error) {
	return db.count(ctx, `SELECT COUNT(*) FROM chats WHERE ai_mode = ?`, AIModeManual)
}

// bucketMessages counts in/out messages since start into n buckets chosen by idx.
func (db *DB) bucketMessages(ctx context.Context, start time.Time, n int, idx func(time.Time) int) ([][2]int, error) {
	rows, err := db.QueryContext(ctx, `SELECT timestamp, from_me FROM messages WHERE timestamp >= ?`,
		formatTime(start))
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	counts := make([][2]int, n)
	for rows.Next() {
		var ts sql.NullString
		var fromMe int
		if err := rows.Scan(&ts, &fromMe); err != nil {
			return nil, err
		}
		t := scanTime(ts)
		if t == nil {
			continue
		}
		i := idx(*t)
		if i < 0 || i >= n {
			continue
		}
		if fromMe == 1 {
			counts[i][1]++
		} else {
			counts[i][0]++
		}
	}
	return counts, rows.Err()
}

// MessagesPerHour returns hourly in/out counts for the last hours, oldest first.
func (db *DB) MessagesPerHour(ctx context.Context, hours int) ([]map[string]any, error) {
	if hours <= 0 {
		hours = 24
	}
	n := time.Now().In(db.loc)
	cur := time.Date(n.Year(), n.Month(), n.Day(), n.Hour(), 0, 0, 0, db.loc)
	start := cur.Add(-time.Duration(hours-1) * time.Hour)
	counts, err := db.bucketMessages(ctx, start, hours, func(t time.Time) int {
		return int(t.Sub(start) / time.Hour)
	})
	if err != nil {
		return nil, err
	}
	out := make([]map[string]any, 0, hours)
	for i := 0; i < hours; i++ {
		out = append(out, map[string]any{
			"label": start.Add(time.Duration(i) * time.Hour).In(db.loc).Format("15:04"),
			"in":    counts[i][0],
			"out":   counts[i][1],
		})
	}
	return out, nil
}

// MessagesPerDay returns daily in/out counts for the last days, oldest first.
func (db *DB) MessagesPerDay(ctx context.Context, days int) ([]map[string]any, error) {
	if days <= 0 {
		days = 7
	}
	today := db.localMidnight(time.Now())
	start := today.AddDate(0, 0, -(days - 1))
	index := make(map[string]int, days)
	labels := make([]string, days)
	for i := 0; i < days; i++ {
		l := start.AddDate(0, 0, i).Format("2006-01-02")
		labels[i] = l
		index[l] = i
	}
	counts, err := db.bucketMessages(ctx, start, days, func(t time.Time) int {
		i, ok := index[t.In(db.loc).Format("2006-01-02")]
		if !ok {
			return -1
		}
		return i
	})
	if err != nil {
		return nil, err
	}
	out := make([]map[string]any, 0, days)
	for i := 0; i < days; i++ {
		out = append(out, map[string]any{"label": labels[i], "in": counts[i][0], "out": counts[i][1]})
	}
	return out, nil
}

// TopChats returns the busiest conversations of the last 7 days.
func (db *DB) TopChats(ctx context.Context, limit int) ([]map[string]any, error) {
	if limit <= 0 {
		limit = 5
	}
	since := formatTime(time.Now().AddDate(0, 0, -7))
	rows, err := db.QueryContext(ctx,
		`SELECT c.name, c.jid, c.is_group, COUNT(m.id) AS n
		 FROM messages m JOIN chats c ON c.id = m.chat_id
		 WHERE m.timestamp >= ?
		 GROUP BY c.id
		 ORDER BY n DESC, c.id ASC
		 LIMIT ?`, since, limit)
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	out := []map[string]any{}
	for rows.Next() {
		var name, jid string
		var isGroup, n int
		if err := rows.Scan(&name, &jid, &isGroup, &n); err != nil {
			return nil, err
		}
		out = append(out, map[string]any{"name": name, "jid": jid, "is_group": isGroup == 1, "count": n})
	}
	return out, rows.Err()
}
