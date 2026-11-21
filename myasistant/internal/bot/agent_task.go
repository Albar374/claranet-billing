package bot

// Tugas berkala yang dipegang satu agen.
//
// Kunci tugas ditentukan kode, bukan diketik operator. Alasannya: tugas di
// sini adalah pekerjaan yang benar-benar dijalankan terhadap data nyata, dan
// teks bebas hanya akan menjadi hiasan di prompt yang tidak mengerjakan apa
// pun. Yang bisa diatur operator adalah tugas mana yang dipegang agen mana.

import (
	"context"
	"encoding/json"
	"strings"
	"time"

	"github.com/ragil/myasistant/internal/billing"
	"github.com/ragil/myasistant/internal/store"
)

// TaskIsolir memastikan pelanggan berstatus isolir memang sudah terputus.
const TaskIsolir = "cek_isolir"

// AgentTask is one task an agent can be given.
type AgentTask struct {
	Key   string `json:"key"`
	Label string `json:"label"`
	Desc  string `json:"desc"`
}

// AgentTaskCatalog is every task an operator may assign.
func AgentTaskCatalog() []AgentTask {
	return []AgentTask{{
		Key:   TaskIsolir,
		Label: "Cek status isolir",
		Desc: "Memastikan pelanggan yang statusnya isolir memang sudah terputus atau memakai profil isolir. " +
			"Yang masih online padahal berstatus isolir dilaporkan ke supervisor.",
	}}
}

// ValidAgentTask reports whether a key is one this build knows how to run.
func ValidAgentTask(key string) bool {
	for _, t := range AgentTaskCatalog() {
		if t.Key == strings.TrimSpace(key) {
			return true
		}
	}
	return false
}

const (
	// isolirInterval adalah jeda antar pemeriksaan. Tiap putaran memanggil
	// billing sekali per pelanggan yang dikenal, jadi ia tidak boleh sering.
	isolirInterval = 30 * time.Minute
	// isolirMaxPerRun membatasi berapa pelanggan diperiksa dalam satu putaran,
	// supaya satu tugas latar tidak menghabiskan kuota gerbang billing.
	isolirMaxPerRun = 40
	isolirStateKey  = "task.cek_isolir.terakhir"
)

// IsolirDue reports whether the isolir sweep should run now.
func (e *Engine) IsolirDue(ctx context.Context, now time.Time) bool {
	if e.db == nil {
		return false
	}
	agents, err := e.db.AgentsWithTask(ctx, TaskIsolir)
	if err != nil || len(agents) == 0 {
		return false
	}
	last := strings.TrimSpace(e.db.GetSetting(ctx, isolirStateKey, ""))
	if last == "" {
		return true
	}
	t, err := time.Parse(time.RFC3339, last)
	if err != nil {
		return true
	}
	return now.Sub(t) >= isolirInterval
}

// IsolirResult is what one sweep found.
type IsolirResult struct {
	Diperiksa int      `json:"diperiksa"`
	Isolir    int      `json:"isolir"`
	MasihOn   int      `json:"masih_online"`
	Temuan    []string `json:"temuan"`
}

// RunIsolir checks every customer this application knows about whose billing
// status is isolir, and reports the ones whose connection is still up.
//
// Lingkupnya terbatas dan itu disengaja: yang bisa didaftar aplikasi ini
// hanyalah pelanggan yang pernah dikenali lewat percakapan, karena gerbang
// billing tidak punya alat yang mengembalikan daftar pelanggan isolir. Jadi
// ini pemeriksaan atas pelanggan yang kita kenal, bukan sapuan menyeluruh,
// dan laporannya mengatakan begitu.
func (e *Engine) RunIsolir(ctx context.Context) (*IsolirResult, error) {
	res := &IsolirResult{Temuan: []string{}}
	bc := e.activeBilling(ctx)
	if bc == nil || !bc.Ready() {
		return res, nil
	}
	agents, err := e.db.AgentsWithTask(ctx, TaskIsolir)
	if err != nil || len(agents) == 0 {
		return res, err
	}
	pemegang := agents[0]
	e.markAgent(pemegang.ID, pemegang.Name, ActTool, "status isolir")
	defer e.markAgent(pemegang.ID, pemegang.Name, ActIdle, "")

	links, err := e.db.AllCustomerLinks(ctx, isolirMaxPerRun)
	if err != nil {
		return res, err
	}
	for _, l := range links {
		if ctx.Err() != nil {
			break
		}
		if l.ExpiresAt != nil && !l.ExpiresAt.After(time.Now()) {
			continue
		}
		res.Diperiksa++
		status, online, ok := e.statusPelanggan(ctx, bc, l.Phone, l.CustomerID)
		if !ok || status != "isolir" {
			continue
		}
		res.Isolir++
		if !online {
			continue
		}
		res.MasihOn++
		nama := strings.TrimSpace(l.Name)
		if nama == "" {
			nama = l.Phone
		}
		res.Temuan = append(res.Temuan, nama+" ("+l.CustomerID+") berstatus isolir tetapi sesinya masih online")
	}
	if res.MasihOn > 0 {
		e.markAgent(pemegang.ID, pemegang.Name, ActResult,
			itoaID(res.MasihOn)+" pelanggan isolir masih online")
	} else if res.Isolir > 0 {
		e.markAgent(pemegang.ID, pemegang.Name, ActResult, "semua pelanggan isolir sudah terputus")
	}
	_ = e.db.SetSetting(ctx, isolirStateKey, time.Now().Format(time.RFC3339))
	return res, nil
}

// statusPelanggan membaca status layanan dan keadaan sesi satu pelanggan.
//
// Satu panggilan, bukan dua. Jawaban status_koneksi_pelanggan sudah memuat
// layanan.service_status bersama radius.status, jadi memanggil cek_pelanggan
// lebih dulu hanya menggandakan beban gerbang billing tanpa menambah apa pun.
//
// ok=false berarti pertanyaannya tidak terjawab, bukan berarti jawabannya
// tidak. Itu beda yang penting: sesi yang tidak bisa dibaca tidak boleh
// dihitung sebagai "sudah terputus" maupun sebagai temuan.
func (e *Engine) statusPelanggan(ctx context.Context, bc *billing.Client, phone, customerID string) (status string, online, ok bool) {
	ref := strings.TrimSpace(customerID)
	if ref == "" {
		ref = strings.TrimSpace(phone)
	}
	if ref == "" {
		return "", false, false
	}
	raw, err := bc.ExecuteStaff(ctx, phone, billing.RoleTechnician,
		"status_koneksi_pelanggan", json.RawMessage(`{"pelanggan":`+jsonString(ref)+`}`))
	if err != nil {
		return "", false, false
	}
	var out map[string]any
	if err := json.Unmarshal(raw, &out); err != nil {
		return "", false, false
	}
	if pesan, _ := out["error"].(string); strings.TrimSpace(pesan) != "" {
		return "", false, false
	}
	// service_status ada di dua tempat pada jawaban yang sama; yang mana pun
	// terisi dipakai, karena bentuk jawaban gerbang pernah berubah sekali.
	status = strings.ToLower(strings.TrimSpace(nestedString(out, "layanan", "service_status")))
	if status == "" {
		status = strings.ToLower(strings.TrimSpace(nestedString(out, "pelanggan", "service_status")))
	}
	if status == "" {
		return "", false, false
	}
	radius, _ := out["radius"].(map[string]any)
	if radius == nil {
		return status, false, false
	}
	// bisa_dicek false berarti RADIUS tidak terjangkau saat itu. Statusnya
	// tidak boleh dipercaya, jadi pelanggan ini dilewati sepenuhnya.
	if bisa, ada := radius["bisa_dicek"].(bool); ada && !bisa {
		return status, false, false
	}
	st, _ := radius["status"].(string)
	online = strings.EqualFold(strings.TrimSpace(st), "online")
	return status, online, true
}

func nestedString(m map[string]any, induk, anak string) string {
	sub, _ := m[induk].(map[string]any)
	if sub == nil {
		return ""
	}
	v, _ := sub[anak].(string)
	return v
}

func itoaID(n int) string {
	b, _ := json.Marshal(n)
	return string(b)
}

// TaskAgentNames lists the enabled agents holding one task, for the log.
func (e *Engine) TaskAgentNames(ctx context.Context, key string) []string {
	agents, err := e.db.AgentsWithTask(ctx, key)
	if err != nil {
		return nil
	}
	out := make([]string, 0, len(agents))
	for _, a := range agents {
		out = append(out, a.Name)
	}
	return out
}

var _ = store.Agent{}
