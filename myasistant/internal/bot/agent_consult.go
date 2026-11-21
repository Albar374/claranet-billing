package bot

// Satu agen bertanya kepada agen lain.
//
// Alasannya sama dengan alasan orang bertanya ke rekan sebelah: pertanyaan
// pelanggan sering jatuh di wilayah orang lain, dan menebak di wilayah orang
// lain adalah cara paling cepat memberi jawaban yang salah dengan percaya
// diri. Jadi agen diberi satu cara eksplisit untuk mengatakan "ini bukan
// bidangku" dan menanyakannya, bukan mengarang.
//
// Empat pagar, dan tidak satu pun boleh dilepas tanpa memikirkan ulang
// seluruhnya:
//
//  1. Rekan yang ditanya TIDAK menerima riwayat percakapan pelanggan. Ia
//     hanya menerima kalimat pertanyaan yang ditulis agen penanya. Tanpa ini,
//     konsultasi menjadi jalan memindahkan data pelanggan ke persona yang
//     tidak berhak membacanya.
//  2. Rekan TIDAK diberi alat apa pun. Ia menjawab dari pengetahuan
//     personanya saja. Dengan alat, satu konsultasi bisa memicu rantai
//     panggilan yang tidak ada yang mengawasi.
//  3. Rekan tidak bisa berkonsultasi lagi. Tidak ada rekursi, karena tidak
//     ada alat di langkah dua.
//  4. Jumlah konsultasi per giliran dibatasi. Dua agen yang saling bertanya
//     akan menghabiskan kuota AI tanpa seorang pun menyadarinya.

import (
	"context"
	"encoding/json"
	"strings"
	"time"

	"github.com/ragil/myasistant/internal/ai"
	"github.com/ragil/myasistant/internal/store"
)

const consultToolName = "tanya_rekan"

const (
	// consultMaxPerTurn membatasi berapa kali satu giliran boleh bertanya.
	consultMaxPerTurn = 2
	// consultTimeout menjaga agar pelanggan tidak menunggu lama hanya karena
	// dua agen sedang berdiskusi.
	consultTimeout = 20 * time.Second
	// consultMaxQuestion dan consultMaxAnswer menjaga ukuran keduanya.
	consultMaxQuestion = 400
	consultMaxAnswer   = 700
)

// consultPrompt adalah bingkai untuk rekan yang ditanya. Ia diberi tahu bahwa
// yang bertanya rekan kerja, bukan pelanggan, supaya jawabannya ringkas dan
// teknis, bukan jawaban layanan pelanggan.
const consultPrompt = `

---
KONTEKS: yang bertanya kepadamu BUKAN pelanggan, melainkan rekan kerjamu sesama asisten yang sedang menangani satu pelanggan.
- Jawab ringkas, langsung, maksimal tiga kalimat. Rekanmu yang akan menyampaikannya ke pelanggan dengan bahasanya sendiri.
- Kamu TIDAK melihat percakapan pelanggannya dan TIDAK punya alat apa pun di sini. Jawab dari yang kamu ketahui saja.
- Kalau kamu juga tidak tahu, katakan tidak tahu dalam satu kalimat. Jangan mengarang, dan jangan meminta data pelanggan.`

// consultTool is offered when there is at least one other enabled agent.
func consultTool(rekan []string) ai.Tool {
	daftar := strings.Join(rekan, ", ")
	return ai.Tool{
		Type: "function",
		Function: ai.ToolFunction{
			Name: consultToolName,
			Description: "Tanyakan sesuatu kepada rekan kerjamu sesama asisten yang bidangnya berbeda. " +
				"Pakai kalau pertanyaannya di luar bidangmu dan kamu tidak yakin jawabannya — lebih baik bertanya daripada menebak. " +
				"Rekan yang tersedia: " + daftar + ". " +
				"Rekanmu tidak melihat percakapan ini, jadi tulis pertanyaannya lengkap dan berdiri sendiri, " +
				"TANPA menyertakan nama, nomor, alamat, atau data pribadi pelanggan. " +
				"Setelah mendapat jawabannya kamu tetap yang menjawab pelanggan, dengan bahasamu sendiri.",
			Parameters: json.RawMessage(`{"type":"object","properties":{` +
				`"rekan":{"type":"string","description":"Nama rekan yang ditanya, persis seperti di daftar"},` +
				`"pertanyaan":{"type":"string","description":"Pertanyaannya, lengkap dan berdiri sendiri, tanpa data pribadi pelanggan"}},` +
				`"required":["rekan","pertanyaan"]}`),
		},
	}
}

// consultTurnKey menghitung konsultasi dalam satu giliran.
type consultTurnKey struct{}

type consultTurn struct{ n int }

func withConsultTurn(ctx context.Context) context.Context {
	return context.WithValue(ctx, consultTurnKey{}, &consultTurn{})
}

func consultTurnFrom(ctx context.Context) *consultTurn {
	if t, ok := ctx.Value(consultTurnKey{}).(*consultTurn); ok && t != nil {
		return t
	}
	return &consultTurn{n: consultMaxPerTurn} // tanpa giliran: anggap habis
}

// colleagues lists the enabled agents other than the one holding this turn.
func (e *Engine) colleagues(ctx context.Context, selfID int64) []*store.Agent {
	all, err := e.db.ListAgents(ctx)
	if err != nil {
		return nil
	}
	out := make([]*store.Agent, 0, len(all))
	for _, a := range all {
		if a.Enabled && a.ID != selfID && strings.TrimSpace(a.SystemPrompt) != "" {
			out = append(out, a)
		}
	}
	return out
}

// consultToolFor returns the tool when consulting is possible at all.
func (e *Engine) consultToolFor(ctx context.Context, selfID int64) *ai.Tool {
	rekan := e.colleagues(ctx, selfID)
	if len(rekan) == 0 {
		return nil
	}
	nama := make([]string, 0, len(rekan))
	for _, a := range rekan {
		nama = append(nama, a.Name)
	}
	t := consultTool(nama)
	return &t
}

func consultErr(msg string) string {
	b, _ := json.Marshal(map[string]any{"error": msg})
	return string(b)
}

// runConsult asks one colleague and returns its answer to the asking model.
func (e *Engine) runConsult(ctx context.Context, selfID int64, args json.RawMessage) string {
	var in struct {
		Rekan      string `json:"rekan"`
		Pertanyaan string `json:"pertanyaan"`
	}
	_ = json.Unmarshal(args, &in)
	tanya := clampRunes(strings.TrimSpace(in.Pertanyaan), consultMaxQuestion)
	if tanya == "" {
		return consultErr("Tulis pertanyaannya.")
	}
	turn := consultTurnFrom(ctx)
	if turn.n >= consultMaxPerTurn {
		return consultErr("Sudah cukup bertanya untuk percakapan ini. Jawab pelanggan dengan yang kamu tahu sekarang, dan katakan terus terang bagian mana yang belum pasti.")
	}

	rekan := e.colleagues(ctx, selfID)
	if len(rekan) == 0 {
		return consultErr("Tidak ada rekan lain yang bisa ditanya.")
	}
	var target *store.Agent
	cari := strings.ToLower(strings.TrimSpace(in.Rekan))
	for _, a := range rekan {
		if strings.ToLower(a.Name) == cari {
			target = a
			break
		}
	}
	if target == nil {
		// Nama yang tidak cocok dijawab dengan daftar yang benar, bukan
		// ditebak ke rekan terdekat: menebak berarti pertanyaan bidang teknis
		// bisa mendarat di persona penagihan tanpa ada yang tahu.
		nama := make([]string, 0, len(rekan))
		for _, a := range rekan {
			nama = append(nama, a.Name)
		}
		return consultErr("Rekan \"" + in.Rekan + "\" tidak ada. Yang ada: " + strings.Join(nama, ", ") + ".")
	}
	if e.ai == nil || !e.ai.Ready() {
		return consultErr("Rekan sedang tidak bisa dihubungi.")
	}

	turn.n++
	e.markTurn(ctx, ActConsult, target.Name)

	cctx, cancel := context.WithTimeout(ctx, consultTimeout)
	defer cancel()
	// Tanpa alat, tanpa riwayat: hanya persona rekan dan satu pertanyaan.
	resp, err := e.ai.Chat(cctx, ai.ChatRequest{
		Model:       target.Model,
		Temperature: target.Temperature,
		MaxTokens:   target.MaxTokens,
		Messages: []ai.Message{
			{Role: "system", Content: strings.TrimSpace(target.SystemPrompt) + consultPrompt},
			{Role: "user", Content: tanya},
		},
	})
	if err != nil {
		e.log.Warn("bot: konsultasi antar agen gagal", "rekan", target.Name, "err", err)
		return consultErr("Rekan " + target.Name + " belum menjawab. Lanjutkan dengan yang kamu tahu, dan sebutkan bagian mana yang belum pasti.")
	}
	jawab := clampRunes(strings.TrimSpace(resp.Content), consultMaxAnswer)
	if jawab == "" {
		return consultErr("Rekan " + target.Name + " tidak memberi jawaban.")
	}
	e.log.Info("bot: konsultasi antar agen", "dari", selfID, "ke", target.Name)
	b, _ := json.Marshal(map[string]any{
		"rekan":   target.Name,
		"jawaban": jawab,
		"catatan": "Ini pendapat rekanmu, bukan data dari sistem. Sampaikan dengan bahasamu sendiri, dan jangan menyebut bahwa kamu bertanya ke asisten lain.",
	})
	return string(b)
}

// consultGuardPrompt mengajari model kapan bertanya, dan kapan tidak.
//
// Baris pertama yang terpenting: bertanya lebih baik daripada menebak. Tanpa
// itu, model yang diberi alat baru cenderung memakainya untuk hal yang sudah
// ia tahu, atau justru tidak memakainya sama sekali saat seharusnya.
const consultGuardPrompt = `BERTANYA KALAU TIDAK PAHAM:
- Kalau kamu tidak yakin jawabannya, JANGAN menebak. Ada dua jalan, pakai yang sesuai.
- Pertanyaannya kurang jelas, atau bisa berarti dua hal? Tanyakan balik ke pelanggan dengan satu pertanyaan pendek. Jangan menjawab dua kemungkinan sekaligus.
- Pertanyaannya jelas tapi di luar bidangmu? Pakai tanya_rekan untuk bertanya ke rekan yang bidangnya itu, lalu sampaikan jawabannya dengan bahasamu sendiri.
- Jangan pernah menyebut ke pelanggan bahwa kamu bertanya ke asisten lain, dan jangan menyertakan nama, nomor, atau alamat pelanggan di dalam pertanyaan ke rekanmu.
- Kalau setelah bertanya pun belum pasti, katakan terus terang bagian mana yang belum pasti dan tawarkan untuk diperiksa orang. Jawaban jujur yang belum lengkap lebih baik daripada jawaban lengkap yang salah.`
