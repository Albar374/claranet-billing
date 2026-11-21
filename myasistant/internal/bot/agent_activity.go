package bot

// Apa yang sedang dikerjakan tiap agen, saat itu juga.
//
// Sebelum ini yang tersimpan hanyalah hasil akhirnya, yaitu pesan balasan.
// Prosesnya — membaca, memanggil alat, bertanya ke rekan, menulis — tidak
// meninggalkan jejak apa pun, jadi tidak ada yang bisa ditampilkan selain
// "sibuk" atau "diam".
//
// Yang dicatat di sini TIDAK masuk database. Ia keadaan sesaat yang hanya
// berguna selama ia terjadi, dan menuliskannya ke tabel berarti menumbuhkan
// baris yang tidak pernah dibaca siapa pun satu jam kemudian. Jadi: satu peta
// kecil di memori, ditambah siaran langsung ke dashboard. Hilang saat layanan
// dimulai ulang, dan itu benar — tidak ada agen yang sedang mengerjakan apa
// pun tepat setelah proses dimulai ulang.

import (
	"context"
	"strings"
	"time"

	"github.com/ragil/myasistant/internal/realtime"
)

// Jenis langkah yang bisa dilihat operator.
const (
	ActIdle    = "diam"
	ActRead    = "membaca"
	ActTool    = "alat"
	ActConsult = "tanya_rekan"
	ActWrite   = "menulis"
	ActSend    = "mengirim"
	ActLearn   = "belajar"
	// ActOperator adalah percakapan di dashboard, bukan dengan pelanggan.
	// Dibedakan karena yang dilihat operator di ruang kantor harus jujur:
	// agen yang sedang menjawab operator tidak sedang melayani siapa pun di
	// WhatsApp.
	ActOperator = "operator"
	// ActResult adalah HASIL satu pemeriksaan, bukan pemeriksaannya. "sedang
	// memeriksa status koneksi" dan "koneksi pelanggan normal" adalah dua hal
	// berbeda, dan yang kedua itulah yang ingin dibaca operator.
	ActResult = "hasil"
)

// agentRecentMax adalah panjang riwayat langkah yang disimpan per agen. Cukup
// untuk melihat satu giliran utuh, tidak cukup untuk menjadi log.
const agentRecentMax = 8

// AgentStep is one thing an agent did, with the moment it happened.
type AgentStep struct {
	Kind   string    `json:"kind"`
	Label  string    `json:"label"`
	Detail string    `json:"detail"`
	Text   string    `json:"text"`
	At     time.Time `json:"at"`
}

// AgentState is what one agent is doing now, plus how it got here.
type AgentState struct {
	AgentID int64  `json:"agent_id"`
	Agent   string `json:"agent"`
	Kind    string `json:"kind"`
	Label   string `json:"label"`
	Detail  string `json:"detail"`
	// Text adalah isi pesannya, untuk langkah yang memang punya isi: pesan
	// masuk yang sedang dibaca dan balasan yang sedang dikirim. Kosong untuk
	// langkah lain.
	Text   string      `json:"text"`
	Since  time.Time   `json:"since"`
	Recent []AgentStep `json:"recent"`
}

// labelFor memberi kalimat yang dibaca operator. Dipusatkan di sini supaya
// halaman tidak perlu menerjemahkan kode jenis, dan supaya kalimatnya sama di
// siaran langsung maupun di data awal halaman.
func labelFor(kind, detail string) string {
	// Nama lawan bicara ikut disebut di tiga langkah yang memang punya lawan
	// bicara. Tanpa itu, gelembung di atas kepala hanya mengatakan "menyusun
	// jawaban" dan operator tetap tidak tahu jawaban untuk siapa.
	switch kind {
	case ActRead:
		if detail != "" {
			return "membaca pesan " + detail
		}
		return "membaca pesan"
	case ActTool:
		if detail != "" {
			return "memeriksa " + detail
		}
		return "memeriksa data"
	case ActResult:
		if detail != "" {
			return detail
		}
		return "selesai memeriksa"
	case ActConsult:
		if detail != "" {
			return "bertanya ke " + detail
		}
		return "bertanya ke rekan"
	case ActWrite:
		if detail != "" {
			return "menyusun jawaban untuk " + detail
		}
		return "menyusun jawaban"
	case ActLearn:
		return "mempelajari percakapan"
	case ActSend:
		if detail != "" {
			return "membalas " + detail
		}
		return "mengirim balasan"
	case ActOperator:
		return "mengobrol dengan operator"
	}
	return "menunggu pesan"
}

// markAgent records what an agent is doing and tells the dashboard at once.
//
// agentID nol berarti tidak ada agen yang bisa dimintai pertanggungjawaban
// atas langkah ini — misalnya perangkat tanpa agen dan tanpa agen bawaan — dan
// langkah seperti itu dibuang, bukan digantungkan ke agen pertama yang ada.
func (e *Engine) markAgent(agentID int64, name, kind, detail string) {
	e.markAgentText(agentID, name, kind, detail, "")
}

// agentTextLimit membatasi kutipan pesan yang ikut ke dashboard. Gelembung di
// atas kepala hanya muat dua baris, dan mengirim pesan utuh lewat siaran
// berarti menyalin seluruh percakapan ke setiap tab yang sedang terbuka.
const agentTextLimit = 120

// markAgentText is markAgent plus the message being read or sent.
func (e *Engine) markAgentText(agentID int64, name, kind, detail, text string) {
	if agentID <= 0 {
		return
	}
	detail = clampRunes(strings.TrimSpace(detail), 80)
	text = clampRunes(strings.Join(strings.Fields(text), " "), agentTextLimit)
	now := time.Now()
	e.actMu.Lock()
	if e.actState == nil {
		e.actState = map[int64]*AgentState{}
	}
	st := e.actState[agentID]
	if st == nil {
		st = &AgentState{AgentID: agentID}
		e.actState[agentID] = st
	}
	if name != "" {
		st.Agent = name
	}
	st.Kind, st.Detail, st.Text, st.Since = kind, detail, text, now
	st.Label = labelFor(kind, detail)
	if kind == ActIdle {
		st.Recent = nil
	} else {
		st.Recent = append(st.Recent, AgentStep{Kind: kind, Label: st.Label, Detail: detail, Text: text, At: now})
		if len(st.Recent) > agentRecentMax {
			st.Recent = st.Recent[len(st.Recent)-agentRecentMax:]
		}
	}
	salinan := *st
	salinan.Recent = append([]AgentStep(nil), st.Recent...)
	e.actMu.Unlock()

	e.broadcast(realtime.EventAgent, salinan)
}

// SupervisorAgentID adalah id sintetis untuk "Supervisor" di ruang kantor.
// Nol dan negatif biasanya berarti "tanpa agen", jadi sentinel ini sengaja
// hanya dipakai noteSupervisor, yang tidak lewat penjaga agentID<=0.
const SupervisorAgentID int64 = -1

// noteSupervisor menampilkan satu arahan supervisor di ruang kantor, dipicu oleh
// eskalasi. Ia bukan agen yang bekerja: ia mengawasi, dan yang terlihat adalah
// instruksinya. Disiarkan lewat EventAgent (bentuk yang sama yang sudah dibaca
// ruang kantor) dan ikut terbaca di AgentStates untuk halaman yang baru dibuka.
func (e *Engine) noteSupervisor(label, text string) {
	label = clampRunes(strings.TrimSpace(label), 80)
	text = clampRunes(strings.Join(strings.Fields(text), " "), agentTextLimit)
	now := time.Now()
	e.actMu.Lock()
	if e.actState == nil {
		e.actState = map[int64]*AgentState{}
	}
	st := e.actState[SupervisorAgentID]
	if st == nil {
		st = &AgentState{AgentID: SupervisorAgentID, Agent: "Supervisor"}
		e.actState[SupervisorAgentID] = st
	}
	st.Kind, st.Detail, st.Text, st.Since = "supervisor", "", text, now
	st.Label = label
	st.Recent = append(st.Recent, AgentStep{Kind: "supervisor", Label: label, Text: text, At: now})
	if len(st.Recent) > agentRecentMax {
		st.Recent = st.Recent[len(st.Recent)-agentRecentMax:]
	}
	salinan := *st
	salinan.Recent = append([]AgentStep(nil), st.Recent...)
	e.actMu.Unlock()
	e.broadcast(realtime.EventAgent, salinan)
}

// AgentStates returns a snapshot of what every agent is doing.
//
// Dipakai halaman saat pertama dimuat, supaya ruangan tidak kosong sampai
// siaran langsung berikutnya datang.
func (e *Engine) AgentStates() []AgentState {
	e.actMu.Lock()
	defer e.actMu.Unlock()
	out := make([]AgentState, 0, len(e.actState))
	for _, st := range e.actState {
		c := *st
		c.Recent = append([]AgentStep(nil), st.Recent...)
		out = append(out, c)
	}
	return out
}

// agentTurn adalah agen yang memegang giliran ini, dititipkan lewat context
// supaya jalur alat bisa melaporkan langkahnya tanpa setiap fungsi di
// antaranya harus menerima satu argumen tambahan.
type agentTurnKey struct{}

type agentTurn struct {
	id   int64
	name string
	// customer adalah nama lawan bicara yang sedang dilayani pada giliran ini,
	// kalau ia pelanggan. Diisi jalur pelanggan supaya langkah pemeriksaan alat
	// bisa menyebut "memeriksa status koneksi untuk A", bukan sekadar nama
	// alatnya. Kosong untuk jalur petugas (lawan bicaranya petugas, bukan
	// pelanggan yang diperiksa).
	customer string
}

// setTurnCustomer menamai pelanggan yang sedang dilayani pada giliran ini.
func setTurnCustomer(ctx context.Context, name string) {
	agentTurnFrom(ctx).customer = strings.TrimSpace(name)
}

func withAgentTurn(ctx context.Context, id int64, name string) context.Context {
	return context.WithValue(ctx, agentTurnKey{}, &agentTurn{id: id, name: name})
}

func agentTurnFrom(ctx context.Context) *agentTurn {
	if t, ok := ctx.Value(agentTurnKey{}).(*agentTurn); ok && t != nil {
		return t
	}
	return &agentTurn{}
}

// markTurn melaporkan satu langkah untuk agen pemegang giliran ini.
func (e *Engine) markTurn(ctx context.Context, kind, detail string) {
	t := agentTurnFrom(ctx)
	// Langkah pemeriksaan alat menyebut pelanggannya kalau diketahui, supaya
	// gelembung berbunyi "memeriksa status koneksi untuk A", bukan cuma nama
	// alat. Hanya untuk ActTool: langkah lain (membaca/menyusun/membalas) sudah
	// membawa nama lawan bicara di detail-nya sendiri.
	if kind == ActTool && t.customer != "" && detail != "" {
		detail = detail + " untuk " + t.customer
	}
	e.markAgent(t.id, t.name, kind, detail)
}

// markTurnText adalah markTurn yang ikut membawa isi pesannya.
func (e *Engine) markTurnText(ctx context.Context, kind, detail, text string) {
	t := agentTurnFrom(ctx)
	e.markAgentText(t.id, t.name, kind, detail, text)
}

// NoteAgent lets another package record one step for an agent.
//
// Dipakai lapisan HTTP saat operator mengobrol dengan satu agen dari
// dashboard: percakapan itu tidak lewat mesin bot, jadi tanpa ini ruang
// kantor tidak akan menunjukkan apa pun padahal agennya sedang menjawab.
func (e *Engine) NoteAgent(agentID int64, name, kind, detail string) {
	e.markAgent(agentID, name, kind, detail)
}
