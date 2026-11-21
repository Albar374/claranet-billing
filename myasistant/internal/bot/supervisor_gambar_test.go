package bot

import (
	"context"
	"encoding/json"
	"os"
	"path/filepath"
	"strings"
	"sync"
	"testing"
	"time"

	"github.com/ragil/myasistant/internal/store"
	"github.com/ragil/myasistant/internal/wa"
)

// gambarSender adalah fakeSender yang juga bisa mengirim gambar, yaitu
// kemampuan opsional yang dicari teruskanGambarSupervisor lewat type
// assertion. Tanpa stub ini jalur gambar tidak pernah diuji sama sekali:
// fakeSender biasa gagal assertion-nya dan kodenya jatuh ke pesan teks.
type gambarSender struct {
	fakeSender
	mu     sync.Mutex
	foto   []wa.Attachment
	capt   []string
	tujuan []string
	gagal  error
}

func (g *gambarSender) SendImage(_ context.Context, _, toJID string, file wa.Attachment, caption, _ string) (*store.Message, error) {
	g.mu.Lock()
	defer g.mu.Unlock()
	if g.gagal != nil {
		return nil, g.gagal
	}
	g.foto = append(g.foto, file)
	g.capt = append(g.capt, caption)
	g.tujuan = append(g.tujuan, toJID)
	return &store.Message{ChatJID: toJID, Body: caption, FromMe: true}, nil
}

func (g *gambarSender) kiriman() ([]wa.Attachment, []string, []string) {
	g.mu.Lock()
	defer g.mu.Unlock()
	return g.foto, g.capt, g.tujuan
}

// lampiranUji menulis satu berkas gambar di folder media dan mengembalikan
// nama relatifnya, sebagaimana wa menyimpannya di kolom media_path.
func lampiranUji(t *testing.T, eng *Engine, nama string, isi []byte) string {
	t.Helper()
	root := t.TempDir()
	eng.SetMediaDir(root)
	if err := os.WriteFile(filepath.Join(root, nama), isi, 0o600); err != nil {
		t.Fatalf("tulis lampiran: %v", err)
	}
	return nama
}

// pesanGambar adalah pesan masuk dari supervisor yang membawa satu gambar.
func pesanGambar(chat *store.Chat, dev *store.Device, id, body, path string) *store.Message {
	m := incoming(chat, dev, id, body)
	m.MediaType = "image"
	m.MediaPath = path
	m.Meta = json.RawMessage(`{"file":{"name":"` + path + `","mime":"image/jpeg"}}`)
	return m
}

// Supervisor melampirkan gambar dan minta diteruskan. Gambarnya harus sampai
// ke PELANGGAN, dengan kalimat supervisor sebagai keterangan fotonya, dan
// masalahnya ditutup seperti balasan teks biasa.
func TestGambarSupervisorDiteruskanKePelanggan(t *testing.T) {
	model := &stubModel{}
	model.script = func(round int, body map[string]any) string {
		if round == 1 {
			return toolCallReply("c1", relayToolName,
				`{"pesan":"Password WiFi sudah kami ganti, silakan dicoba.","sertakan_gambar":true}`)
		}
		return textReply("Gambar dan pesannya sudah saya teruskan ke Budi.")
	}
	eng, _, dev, cust, sup := supFixture(t, model, &billingStub{customer: knownCustomer})
	g := &gambarSender{}
	eng.sender = g
	ctx := context.Background()
	seedEscalation(t, eng, dev, cust, "minta_manusia")
	path := lampiranUji(t, eng, "bukti.jpg", []byte("\xff\xd8\xff bukan jpeg asli, cukup untuk diuji"))

	eng.HandleIncoming(ctx, dev, sup,
		pesanGambar(sup, dev, "G1", "kirimkan gambar ini bahwa passwordnya sudah diganti", path))

	foto, capt, tujuan := g.kiriman()
	if len(foto) != 1 {
		t.Fatalf("gambar terkirim = %d, mau 1", len(foto))
	}
	if string(foto[0].Data) == "" {
		t.Error("gambar terkirim tanpa isi berkas")
	}
	if foto[0].Name != "bukti.jpg" {
		t.Errorf("nama berkas = %q", foto[0].Name)
	}
	if foto[0].MIME != "image/jpeg" {
		t.Errorf("MIME = %q", foto[0].MIME)
	}
	if tujuan[0] != cust.JID {
		t.Errorf("gambar dikirim ke %q, bukan ke pelanggan %q", tujuan[0], cust.JID)
	}
	if !strings.Contains(capt[0], "Password WiFi sudah kami ganti") {
		t.Errorf("keterangan foto = %q", capt[0])
	}
	// Model diberi tahu ada lampiran; tanpa itu ia tidak punya alasan mengisi
	// sertakan_gambar dan gambar supervisor berhenti di sini.
	if sys := systemPrompt(t, model); !strings.Contains(sys, "melampirkan satu gambar") {
		t.Errorf("konteks tidak memberi tahu model soal lampiran:\n%s", sys)
	}
	// Nama berkasnya TIDAK boleh ada di prompt: nama yang bisa disebut model
	// adalah nama yang bisa dibujuk keluar lagi.
	if sys := systemPrompt(t, model); strings.Contains(sys, "bukti.jpg") {
		t.Error("nama berkas lampiran bocor ke dalam prompt")
	}
}

// Pola nyata di WhatsApp: fotonya dikirim dulu, perintahnya di pesan
// berikutnya. Kalau hanya pesan giliran ini yang dilihat, pola itu selalu
// gagal — dan gagalnya sunyi.
func TestGambarDariPesanSebelumnyaMasihTerpakai(t *testing.T) {
	model := &stubModel{}
	model.script = func(round int, body map[string]any) string {
		if round == 1 {
			return toolCallReply("c1", relayToolName,
				`{"pesan":"Ini bukti perbaikannya ya pak.","sertakan_gambar":true}`)
		}
		return textReply("Sudah saya teruskan.")
	}
	eng, _, dev, cust, sup := supFixture(t, model, &billingStub{customer: knownCustomer})
	g := &gambarSender{}
	eng.sender = g
	ctx := context.Background()
	seedEscalation(t, eng, dev, cust, "minta_manusia")
	path := lampiranUji(t, eng, "perbaikan.jpg", []byte("isi gambar"))

	// Gambar tanpa keterangan: tersimpan, tidak dibalas (vision mati).
	foto := pesanGambar(sup, dev, "G2", "", path)
	if err := eng.db.SaveMessage(ctx, foto); err != nil {
		t.Fatalf("simpan pesan gambar: %v", err)
	}
	// Lalu perintahnya, sebagai pesan teks biasa tanpa lampiran.
	eng.HandleIncoming(ctx, dev, sup, incoming(sup, dev, "G3", "kirimkan gambar itu ke pelanggannya"))

	kirim, capt, _ := g.kiriman()
	if len(kirim) != 1 {
		t.Fatalf("gambar terkirim = %d, mau 1 (gambar dari pesan sebelumnya)", len(kirim))
	}
	if !strings.Contains(capt[0], "bukti perbaikannya") {
		t.Errorf("keterangan foto = %q", capt[0])
	}
}

// Yang TIDAK boleh ikut terpakai: gambar yang sudah lama, gambar yang dikirim
// bot sendiri, dan lampiran yang bukan gambar.
func TestPemilihanGambarSupervisorMenolakYangBukanHaknya(t *testing.T) {
	model := &stubModel{script: func(int, map[string]any) string { return textReply("ok") }}
	eng, _, dev, _, sup := supFixture(t, model, &billingStub{customer: knownCustomer})
	ctx := context.Background()
	teks := incoming(sup, dev, "X0", "kirimkan gambar itu")

	simpan := func(m *store.Message) {
		t.Helper()
		if err := eng.db.SaveMessage(ctx, m); err != nil {
			t.Fatalf("simpan: %v", err)
		}
	}

	// Terlalu lama.
	lama := pesanGambar(sup, dev, "X1", "", "lama.jpg")
	lama.Timestamp = time.Now().Add(-supervisorMediaWindow - time.Minute)
	simpan(lama)
	if got := eng.gambarSupervisorTerbaru(ctx, sup, teks); got != nil {
		t.Errorf("gambar di luar jendela %v masih dipakai: %q", supervisorMediaWindow, got.MediaPath)
	}

	// Dikirim bot, bukan supervisor.
	milikBot := pesanGambar(sup, dev, "X2", "", "dari-bot.jpg")
	milikBot.FromMe = true
	simpan(milikBot)
	if got := eng.gambarSupervisorTerbaru(ctx, sup, teks); got != nil {
		t.Errorf("gambar kiriman bot sendiri dipakai: %q", got.MediaPath)
	}

	// Lampiran, tapi bukan gambar.
	dokumen := pesanGambar(sup, dev, "X3", "", "tagihan.pdf")
	dokumen.MediaType = "document"
	simpan(dokumen)
	if got := eng.gambarSupervisorTerbaru(ctx, sup, teks); got != nil {
		t.Errorf("lampiran bukan gambar dipakai: %q", got.MediaPath)
	}

	// Dan yang benar tetap ketemu.
	benar := pesanGambar(sup, dev, "X4", "", "benar.jpg")
	simpan(benar)
	got := eng.gambarSupervisorTerbaru(ctx, sup, teks)
	if got == nil || got.MediaPath != "benar.jpg" {
		t.Fatalf("gambar yang sah tidak ketemu: %+v", got)
	}
}

// Gagal mengirim gambar tidak boleh diam-diam berubah menjadi pesan teks
// saja: supervisor akan mengira fotonya sampai.
func TestGagalKirimGambarTidakJatuhKeTeksSaja(t *testing.T) {
	model := &stubModel{}
	model.script = func(round int, body map[string]any) string {
		if round == 1 {
			return toolCallReply("c1", relayToolName,
				`{"pesan":"Ini buktinya ya pak.","sertakan_gambar":true}`)
		}
		return textReply("Gambarnya gagal terkirim, pak.")
	}
	eng, _, dev, cust, sup := supFixture(t, model, &billingStub{customer: knownCustomer})
	g := &gambarSender{gagal: os.ErrPermission}
	eng.sender = g
	ctx := context.Background()
	seedEscalation(t, eng, dev, cust, "minta_manusia")
	path := lampiranUji(t, eng, "gagal.jpg", []byte("isi"))

	eng.HandleIncoming(ctx, dev, sup, pesanGambar(sup, dev, "G4", "kirimkan gambar ini", path))

	if teks := sentTo(&g.fakeSender, cust.JID); len(teks) != 0 {
		t.Errorf("pesan teks dikirim ke pelanggan padahal gambarnya gagal: %q", teks)
	}
	if r := lastToolResult(t, model.body(1)); !strings.Contains(r, "error") {
		t.Errorf("kegagalan tidak dilaporkan ke model:\n%s", r)
	}
}
