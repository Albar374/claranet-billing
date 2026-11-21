package store

// Data untuk panggung agen: siapa mengerjakan apa, diambil dari jejak nyata.
//
// Yang tidak dilakukan di sini: menebak. "Agen sedang bekerja" dihitung dari
// pesan yang benar-benar dikirim bot pada perangkat yang memakai agen itu,
// bukan dari perasaan bahwa agennya aktif karena saklarnya nyala. Agen yang
// nyala tapi tidak punya perangkat memang tidak mengerjakan apa pun, dan
// visualisasinya harus mengatakan begitu.

import (
	"context"
	"database/sql"
	"time"
)

// AgentStageDevice adalah satu perangkat yang dilayani agen.
type AgentStageDevice struct {
	ID        string `json:"id"`
	Name      string `json:"name"`
	Status    string `json:"status"`
	Inherited bool   `json:"inherited"` // perangkat tanpa agen sendiri, ikut agen bawaan
}

// AgentStageItem adalah satu agen beserta beban kerjanya.
type AgentStageItem struct {
	*Agent
	Devices     []AgentStageDevice `json:"devices"`
	Connected   int                `json:"connected"`
	Replies24h  int                `json:"replies_24h"`
	Replies15m  int                `json:"replies_15m"`
	LastReplyAt *time.Time         `json:"last_reply_at"`
	// Busy berarti ada balasan bot dalam 15 menit terakhir pada salah satu
	// perangkatnya. Dihitung di sini supaya halaman dan uji memakai ambang
	// yang sama, bukan masing-masing menetapkan sendiri.
	Busy bool `json:"busy"`
}

// AgentStage returns every agent with the devices it serves and how much the
// bot has actually replied through it.
//
// Perangkat dengan agent_id kosong ikut agen bawaan, persis seperti yang
// dilakukan bot saat memilih persona. Kalau tidak ada agen bawaan, perangkat
// itu tidak diikutkan ke siapa pun: menggantungkannya ke agen pertama yang
// kebetulan ada akan menampilkan beban kerja yang bukan miliknya.
func (db *DB) AgentStage(ctx context.Context) ([]*AgentStageItem, error) {
	agents, err := db.ListAgents(ctx)
	if err != nil {
		return nil, err
	}
	items := make([]*AgentStageItem, 0, len(agents))
	byID := make(map[int64]*AgentStageItem, len(agents))
	var def *AgentStageItem
	for _, a := range agents {
		it := &AgentStageItem{Agent: a, Devices: []AgentStageDevice{}}
		items = append(items, it)
		byID[a.ID] = it
		if a.IsDefault {
			def = it
		}
	}

	// 1. Perangkat per agen.
	rows, err := db.QueryContext(ctx,
		`SELECT id, name, status, agent_id FROM devices ORDER BY name COLLATE NOCASE`)
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	// Peta perangkat ke agen dipakai lagi saat menghitung balasan, supaya
	// aturan "tanpa agen sendiri ikut agen bawaan" hanya ditulis satu kali.
	owner := map[string]*AgentStageItem{}
	for rows.Next() {
		var d AgentStageDevice
		var agentID sql.NullInt64
		if err := rows.Scan(&d.ID, &d.Name, &d.Status, &agentID); err != nil {
			return nil, err
		}
		var it *AgentStageItem
		if agentID.Valid {
			it = byID[agentID.Int64]
		}
		if it == nil {
			it, d.Inherited = def, true
		}
		if it == nil {
			continue
		}
		owner[d.ID] = it
		it.Devices = append(it.Devices, d)
		if d.Status == DeviceConnected {
			it.Connected++
		}
	}
	if err := rows.Err(); err != nil {
		return nil, err
	}

	// 2. Balasan bot per perangkat, dalam dua jendela waktu.
	now := time.Now()
	since24 := formatTime(now.Add(-24 * time.Hour))
	since15 := formatTime(now.Add(-15 * time.Minute))
	mrows, err := db.QueryContext(ctx,
		`SELECT device_id,
		        COUNT(*),
		        SUM(CASE WHEN timestamp >= ? THEN 1 ELSE 0 END),
		        MAX(timestamp)
		   FROM messages
		  WHERE source = ? AND timestamp >= ?
		  GROUP BY device_id`, since15, SourceAI, since24)
	if err != nil {
		return nil, err
	}
	defer mrows.Close()
	for mrows.Next() {
		var devID string
		var c24, c15 int
		var last sql.NullString
		if err := mrows.Scan(&devID, &c24, &c15, &last); err != nil {
			return nil, err
		}
		it := owner[devID]
		if it == nil {
			// Pesan dari perangkat yang sudah dihapus. Tidak ada yang bisa
			// mengklaimnya, jadi ia tidak dihitung ke agen mana pun.
			continue
		}
		it.Replies24h += c24
		it.Replies15m += c15
		if t := scanTimeValue(last); !t.IsZero() {
			if it.LastReplyAt == nil || t.After(*it.LastReplyAt) {
				tt := t
				it.LastReplyAt = &tt
			}
		}
	}
	if err := mrows.Err(); err != nil {
		return nil, err
	}
	for _, it := range items {
		it.Busy = it.Replies15m > 0
	}
	return items, nil
}
