package bot

import (
	"context"
	"encoding/json"
	"strings"
	"testing"

	"github.com/ragil/myasistant/internal/store"
)

func mkAgen(t *testing.T, e *Engine, nama, persona string) *store.Agent {
	t.Helper()
	a := &store.Agent{Name: nama, Model: "m", SystemPrompt: persona,
		Temperature: 0.2, MaxTokens: 200, HistoryLimit: 6, Enabled: true}
	if err := e.db.CreateAgent(context.Background(), a); err != nil {
		t.Fatalf("CreateAgent %q: %v", nama, err)
	}
	return a
}

// Rekan yang ditanya TIDAK boleh menerima riwayat percakapan pelanggan. Ini
// pagar terpenting: tanpa itu konsultasi jadi jalan memindahkan data pelanggan
// ke persona yang tidak berhak membacanya.
func TestKonsultasiTidakMembawaRiwayatPelanggan(t *testing.T) {
	model := &stubModel{script: func(round int, body map[string]any) string {
		if round == 1 {
			return toolCallReply("c1", "tanya_rekan", `{"rekan":"Teknis","pertanyaan":"Kalau redaman -28 dBm itu wajar tidak?"}`)
		}
		return textReply("Redamannya di luar batas wajar, perlu dicek teknisi.")
	}}
	bill := &billingStub{}
	eng, sender, dev, chat := toolFixture(t, model, bill)
	ctx := context.Background()
	mkAgen(t, eng, "CS", "Kamu CS ramah.")
	mkAgen(t, eng, "Teknis", "Kamu ahli jaringan.")

	eng.HandleIncoming(ctx, dev, chat, incoming(chat, dev, "K1", "internet saya lemot sekali, nomor saya 628111222"))
	eng.WaitBackground()
	if sender.count() == 0 {
		t.Fatal("tidak ada balasan")
	}

	// Panggilan konsultasi dikenali dari penanda di prompt rekannya, bukan
	// dari jumlah pesannya: analisis latar belakang juga mengirim dua pesan,
	// dan mencocokkan jumlah akan menangkap panggilan yang salah.
	var konsul map[string]any
	for i := 0; i < model.rounds(); i++ {
		b := model.body(i)
		msgs, _ := b["messages"].([]any)
		if len(msgs) == 0 {
			continue
		}
		if sys, ok := msgs[0].(map[string]any)["content"].(string); ok &&
			strings.Contains(sys, "BUKAN pelanggan, melainkan rekan kerjamu") {
			konsul = b
		}
	}
	if konsul == nil {
		t.Fatal("tidak ada panggilan konsultasi ke rekan")
	}
	msgs := konsul["messages"].([]any)
	sistem := msgs[0].(map[string]any)["content"].(string)
	tanya := msgs[1].(map[string]any)["content"].(string)
	if !strings.Contains(sistem, "Kamu ahli jaringan.") {
		t.Errorf("rekan tidak memakai personanya: %q", sistem[:60])
	}
	if !strings.Contains(sistem, "BUKAN pelanggan") {
		t.Error("rekan tidak diberi tahu bahwa yang bertanya rekan kerja")
	}
	if strings.Contains(tanya, "628111222") {
		t.Error("nomor pelanggan ikut terbawa ke rekan")
	}
	if len(msgs) != 2 {
		t.Errorf("rekan menerima %d pesan, mau 2 (persona + pertanyaan saja)", len(msgs))
	}
	if _, ada := konsul["tools"]; ada {
		t.Error("rekan diberi alat; seharusnya tidak punya alat sama sekali")
	}
}

// Nama rekan yang tidak ada dijawab dengan daftar yang benar, bukan ditebak ke
// rekan terdekat: menebak berarti pertanyaan bisa mendarat di persona yang
// salah tanpa ada yang tahu.
func TestKonsultasiNamaSalahTidakDitebak(t *testing.T) {
	model := &stubModel{}
	bill := &billingStub{}
	eng, _, _, _ := toolFixture(t, model, bill)
	ctx := context.Background()
	cs := mkAgen(t, eng, "CS", "Kamu CS.")
	mkAgen(t, eng, "Teknis", "Kamu teknis.")

	ctx = withAgentTurn(ctx, cs.ID, cs.Name)
	ctx = withConsultTurn(ctx)
	out := eng.runConsult(ctx, cs.ID, json.RawMessage(`{"rekan":"Entah Siapa","pertanyaan":"apa"}`))
	if !strings.Contains(out, "tidak ada") || !strings.Contains(out, "Teknis") {
		t.Errorf("jawaban untuk nama salah = %s", out)
	}
}

// Satu giliran tidak boleh bertanya tanpa henti.
func TestKonsultasiDibatasiPerGiliran(t *testing.T) {
	model := &stubModel{script: func(round int, body map[string]any) string { return textReply("ya") }}
	bill := &billingStub{}
	eng, _, _, _ := toolFixture(t, model, bill)
	ctx := context.Background()
	cs := mkAgen(t, eng, "CS", "Kamu CS.")
	mkAgen(t, eng, "Teknis", "Kamu teknis.")

	ctx = withAgentTurn(ctx, cs.ID, cs.Name)
	ctx = withConsultTurn(ctx)
	args := json.RawMessage(`{"rekan":"Teknis","pertanyaan":"apa kabar"}`)
	for i := 0; i < consultMaxPerTurn; i++ {
		if out := eng.runConsult(ctx, cs.ID, args); strings.Contains(out, "Sudah cukup bertanya") {
			t.Fatalf("dibatasi terlalu cepat pada percobaan ke-%d", i+1)
		}
	}
	if out := eng.runConsult(ctx, cs.ID, args); !strings.Contains(out, "Sudah cukup bertanya") {
		t.Errorf("batas tidak berlaku, jawaban = %s", out)
	}
}

// Agen sendirian tidak diberi alat bertanya: tombol yang pasti menjawab
// "tidak ada rekan" hanya mengundang model memanggilnya.
func TestTanpaRekanAlatTidakDitawarkan(t *testing.T) {
	model := &stubModel{}
	bill := &billingStub{}
	eng, _, _, _ := toolFixture(t, model, bill)
	ctx := context.Background()
	// Fixture sudah membuat agen bawaan, jadi ia dimatikan dulu: yang diuji
	// adalah keadaan "hanya satu agen aktif", bukan "hanya satu agen ada".
	if lama, err := eng.db.ListAgents(ctx); err == nil {
		for _, a := range lama {
			a.Enabled = false
			if err := eng.db.UpdateAgent(ctx, a); err != nil {
				t.Fatalf("matikan agen %q: %v", a.Name, err)
			}
		}
	}
	satu := mkAgen(t, eng, "Sendiri", "Kamu sendirian.")
	if tool := eng.consultToolFor(ctx, satu.ID); tool != nil {
		t.Errorf("alat bertanya ditawarkan padahal tidak ada rekan aktif: %s", tool.Function.Description)
	}
	mkAgen(t, eng, "Teman", "Kamu teman.")
	if tool := eng.consultToolFor(ctx, satu.ID); tool == nil {
		t.Error("alat bertanya tidak ditawarkan padahal ada rekan")
	} else if !strings.Contains(tool.Function.Description, "Teman") {
		t.Error("daftar rekan tidak disebut di deskripsi alat")
	}
}

// Langkah kerja agen tercatat dan bisa dibaca dashboard.
func TestLangkahAgenTercatat(t *testing.T) {
	model := &stubModel{}
	bill := &billingStub{}
	eng, _, _, _ := toolFixture(t, model, bill)
	a := mkAgen(t, eng, "CS", "Kamu CS.")

	eng.markAgent(a.ID, a.Name, ActRead, "Budi")
	eng.markAgent(a.ID, a.Name, ActTool, "status koneksi")
	eng.markAgent(a.ID, a.Name, ActConsult, "Teknis")

	st := eng.AgentStates()
	if len(st) != 1 {
		t.Fatalf("keadaan agen = %d, mau 1", len(st))
	}
	if st[0].Kind != ActConsult || st[0].Label != "bertanya ke Teknis" {
		t.Errorf("keadaan terakhir = %q / %q", st[0].Kind, st[0].Label)
	}
	if len(st[0].Recent) != 3 {
		t.Errorf("riwayat langkah = %d, mau 3", len(st[0].Recent))
	}
	if st[0].Recent[1].Label != "memeriksa status koneksi" {
		t.Errorf("label langkah alat = %q", st[0].Recent[1].Label)
	}
	// Kembali diam menghapus riwayat, supaya giliran berikutnya mulai bersih.
	eng.markAgent(a.ID, a.Name, ActIdle, "")
	st = eng.AgentStates()
	if st[0].Kind != ActIdle || len(st[0].Recent) != 0 {
		t.Errorf("setelah diam: kind=%q riwayat=%d", st[0].Kind, len(st[0].Recent))
	}
}

// Langkah tanpa agen yang bisa dimintai pertanggungjawaban dibuang, bukan
// digantungkan ke agen pertama yang kebetulan ada.
func TestLangkahTanpaAgenDibuang(t *testing.T) {
	model := &stubModel{}
	bill := &billingStub{}
	eng, _, _, _ := toolFixture(t, model, bill)
	eng.markAgent(0, "", ActRead, "siapa pun")
	if st := eng.AgentStates(); len(st) != 0 {
		t.Errorf("langkah tanpa agen tercatat: %+v", st)
	}
}

// Kalimat di gelembung harus menyebut siapa yang dilayani. Tanpa nama,
// "menyusun jawaban" tidak memberi tahu operator jawaban untuk siapa.
func TestLabelLangkahMenyebutLawanBicara(t *testing.T) {
	for _, c := range []struct{ kind, detail, mau string }{
		{ActRead, "Budi", "membaca pesan Budi"},
		{ActRead, "", "membaca pesan"},
		{ActWrite, "Budi", "menyusun jawaban untuk Budi"},
		{ActWrite, "", "menyusun jawaban"},
		{ActSend, "Budi", "membalas Budi"},
		{ActSend, "", "mengirim balasan"},
		{ActTool, "status koneksi", "memeriksa status koneksi"},
		{ActConsult, "Teknis", "bertanya ke Teknis"},
		{ActLearn, "", "mempelajari percakapan"},
		{ActOperator, "", "mengobrol dengan operator"},
		{ActIdle, "", "menunggu pesan"},
	} {
		if got := labelFor(c.kind, c.detail); got != c.mau {
			t.Errorf("labelFor(%q, %q) = %q, mau %q", c.kind, c.detail, got, c.mau)
		}
	}
}

// Pintu masuk dari lapisan HTTP mencatat langkah yang sama dengan mesin bot.
func TestNoteAgentDariLuar(t *testing.T) {
	model := &stubModel{}
	bill := &billingStub{}
	eng, _, _, _ := toolFixture(t, model, bill)
	a := mkAgen(t, eng, "CS", "Kamu CS.")

	eng.NoteAgent(a.ID, a.Name, ActOperator, "")
	st := eng.AgentStates()
	if len(st) != 1 || st[0].Kind != ActOperator || st[0].Label != "mengobrol dengan operator" {
		t.Fatalf("keadaan = %+v", st)
	}
	eng.NoteAgent(a.ID, a.Name, ActIdle, "")
	if st = eng.AgentStates(); st[0].Kind != ActIdle {
		t.Errorf("tidak kembali diam: %q", st[0].Kind)
	}
}
