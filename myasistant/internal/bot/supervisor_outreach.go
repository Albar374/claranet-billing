package bot

import (
	"context"
	"encoding/json"
	"fmt"
	"strconv"
	"strings"
	"sync"

	"github.com/ragil/myasistant/internal/ai"
	"github.com/ragil/myasistant/internal/billing"
	"github.com/ragil/myasistant/internal/realtime"
	"github.com/ragil/myasistant/internal/store"
)

// Supervisor menyuruh bot menghubungi orang lain.
//
// Sampai file ini ada, percakapan supervisor hanya bisa menulis SATU hal ke
// luar: pesan ke pelanggan yang masalahnya sedang dieskalasi. Batas itu
// disengaja, dan alasannya tetap berlaku: model yang bisa dibujuk mengirim
// pesan ke nomor sembarang adalah model yang bisa dibujuk mengirim pesan ke
// siapa pun. Yang berubah bukan alasannya, tapi cara menahannya.
//
// Yang menggantikan batas lama:
//
//   - TIDAK ADA parameter nomor telepon. Tujuan disebut dengan id buram
//     ("petugas:7", "chat:42") yang hanya bisa didapat dari daftar_tujuan,
//     dan daftar itu hanya berisi orang yang memang sudah ada di catatan
//     aplikasi ini: petugas terdaftar yang aktif, grup yang botnya memang
//     ikut, dan pelanggan yang sudah pernah berkirim pesan. Nomor yang
//     diketik model sendiri tidak akan pernah cocok dengan apa pun.
//   - Satu saklar pemilik, mati secara bawaan.
//   - Batas jumlah kiriman per giliran, supaya satu kalimat tidak pernah
//     berubah menjadi pesan massal.
const (
	daftarTujuanToolName = "daftar_tujuan"
	kirimPesanToolName   = "kirim_pesan"

	// outreachMaxPerTurn membatasi berapa orang yang boleh dihubungi dalam
	// satu giliran. Bukan soal biaya: "kabari semua teknisi" yang salah paham
	// menjadi 40 pesan tidak bisa ditarik kembali, dan supervisor baru tahu
	// setelah ponselnya berdering 40 kali.
	outreachMaxPerTurn = 3

	// outreachListCap membatasi panjang daftar tujuan. Supervisor yang membaca
	// WhatsApp tidak bisa memilih dari lima puluh baris.
	outreachListCap = 20
)

// outreachKind adalah tiga jenis tujuan yang dikenal, dan sengaja hanya tiga.
const (
	tujuanPetugas   = "petugas"
	tujuanGrup      = "grup"
	tujuanPelanggan = "pelanggan"
)

// outreachTools menawarkan kedua alat sekaligus, atau tidak sama sekali.
//
// Dipisah dari fleetTools dan ticketTools karena akibatnya berbeda lagi:
// yang satu membaca jaringan, yang satu menulis satu baris ke billing, dan
// yang ini mengirim pesan WhatsApp atas nama perusahaan ke orang yang tidak
// sedang bicara dengan bot. Pemilik yang menyalakan dua yang pertama belum
// tentu mau yang ketiga.
//
// daftar_tujuan ikut dimatikan saat saklarnya mati, walaupun ia hanya
// membaca: daftar nomor yang bisa dihubungi tidak ada gunanya kalau
// menghubunginya tidak diizinkan, dan menawarkannya hanya mengundang model
// menjanjikan sesuatu yang kemudian ditolak.
func (e *Engine) outreachTools(ctx context.Context) []ai.Tool {
	if e.db == nil || e.db.GetSetting(ctx, "supervisor.kirim_pesan", "false") != "true" {
		return nil
	}
	return []ai.Tool{
		{Type: "function", Function: ai.ToolFunction{
			Name: daftarTujuanToolName,
			Description: "Cari siapa yang bisa dihubungi: petugas internal terdaftar, grup yang bot ikut di dalamnya, " +
				"atau pelanggan yang pernah berkirim pesan. Panggil ini DULU sebelum mengirim, " +
				"karena pengiriman memakai tujuan_id dari daftar ini.",
			Parameters: json.RawMessage(`{"type":"object","properties":{` +
				`"jenis":{"type":"string","enum":["petugas","grup","pelanggan"],"description":"Jenis tujuan yang dicari"},` +
				`"cari":{"type":"string","description":"Sebagian nama, peran, atau nomor. Kosongkan untuk melihat semuanya"},` +
				`"jumlah":{"type":"integer","description":"Maksimal 20, default 10"}},"required":["jenis"]}`),
		}},
		{Type: "function", Function: ai.ToolFunction{
			Name: kirimPesanToolName,
			Description: "Kirim pesan WhatsApp ke satu tujuan dari daftar_tujuan. " +
				"Pakai kalau supervisor memintanya, mis. \"hubungi teknisi Andi, suruh ke lokasi\", " +
				"\"kabari pelanggan PLG-007 bahwa perbaikan selesai\", atau \"buatkan notifikasi ke grup Teknisi\". " +
				"Tulis pesannya utuh dan sopan, siap dibaca penerimanya — penerima tidak melihat percakapan ini.",
			Parameters: json.RawMessage(`{"type":"object","properties":{` +
				`"tujuan_id":{"type":"string","description":"Id dari daftar_tujuan, mis. \"petugas:7\" atau \"chat:42\". Tidak boleh dikarang"},` +
				`"pesan":{"type":"string","description":"Isi pesan untuk penerima, bahasa Indonesia, tanpa menyebut sistem atau nama alat"}},` +
				`"required":["tujuan_id","pesan"]}`),
		}},
	}
}

// outreachOn melaporkan apakah pengiriman keluar sedang diizinkan.
func (e *Engine) outreachOn(ctx context.Context) bool { return len(e.outreachTools(ctx)) > 0 }

// jatahKirim adalah sisa kiriman untuk satu giliran, dititipkan lewat context.
//
// Berdiri sendiri, bukan menumpang supervisorTurn: struct itu dipasang di
// jalur PELANGGAN untuk mendeteksi percakapan yang mentok, dan di percakapan
// supervisor ia tidak ada. Jatah yang menumpang sesuatu yang tidak ada adalah
// jatah yang selalu kosong — yaitu tidak membatasi apa pun.
type jatahKirim struct {
	mu   sync.Mutex
	sisa int
}

type jatahKirimKey struct{}

// withJatahKirim memasang jatah baru untuk satu giliran supervisor.
func withJatahKirim(ctx context.Context) context.Context {
	return context.WithValue(ctx, jatahKirimKey{}, &jatahKirim{sisa: outreachMaxPerTurn})
}

// ambilJatahKirim mengambil satu jatah, dan melaporkan apakah masih ada.
//
// Tanpa jatah terpasang jawabannya false, bukan true: alat ini hanya pernah
// dipanggil dari jalur yang memasangnya, jadi ketiadaannya berarti ada yang
// salah — dan yang salah tidak boleh berarti pengiriman tanpa batas.
func ambilJatahKirim(ctx context.Context) bool {
	j, _ := ctx.Value(jatahKirimKey{}).(*jatahKirim)
	if j == nil {
		return false
	}
	j.mu.Lock()
	defer j.mu.Unlock()
	if j.sisa <= 0 {
		return false
	}
	j.sisa--
	return true
}

// toolDaftarTujuan menjawab "siapa saja yang bisa dihubungi".
func (e *Engine) toolDaftarTujuan(ctx context.Context, ch waChat, args json.RawMessage) string {
	var in struct {
		Jenis  string `json:"jenis"`
		Cari   string `json:"cari"`
		Jumlah int    `json:"jumlah"`
	}
	_ = json.Unmarshal(args, &in)
	cari := strings.ToLower(strings.TrimSpace(in.Cari))
	limit := clampInt(in.Jumlah, 10, outreachListCap)

	switch strings.ToLower(strings.TrimSpace(in.Jenis)) {
	case tujuanPetugas:
		rows, err := e.db.ListTechnicians(ctx)
		if err != nil {
			return `{"error":"Daftar petugas tidak bisa dibaca."}`
		}
		out := []map[string]any{}
		for _, t := range rows {
			// Petugas nonaktif tidak muncul: menonaktifkan nomor di halaman
			// Petugas harus benar-benar berarti nomor itu tidak dipakai lagi.
			if !t.Enabled || len(out) >= limit {
				continue
			}
			if cari != "" && !strings.Contains(strings.ToLower(t.Name+" "+t.Role+" "+t.Area+" "+t.Phone), cari) {
				continue
			}
			out = append(out, map[string]any{
				"tujuan_id": "petugas:" + strconv.FormatInt(t.ID, 10),
				"nama":      t.Name, "peran": t.Role, "area": t.Area,
			})
		}
		return toolJSON(map[string]any{"jenis": tujuanPetugas, "jumlah": len(out), "tujuan": out})

	case tujuanGrup, tujuanPelanggan:
		jenis := tujuanGrup
		kind := "group"
		if strings.HasPrefix(strings.ToLower(strings.TrimSpace(in.Jenis)), "pelanggan") {
			jenis, kind = tujuanPelanggan, "private"
		}
		rows, err := e.db.ListChats(ctx, store.ChatFilter{
			DeviceID: ch.deviceID, Kind: kind, Search: strings.TrimSpace(in.Cari), Limit: limit,
		})
		if err != nil {
			return `{"error":"Daftar chat tidak bisa dibaca."}`
		}
		out := []map[string]any{}
		for _, c := range rows {
			// Nomor supervisor sendiri bukan tujuan: menghubungi orang yang
			// sedang bicara denganmu lewat pesan terpisah tidak masuk akal.
			if c.ID == ch.chatID {
				continue
			}
			row := map[string]any{
				"tujuan_id": "chat:" + strconv.FormatInt(c.ID, 10),
				"nama":      displayName(c.Name),
			}
			if jenis == tujuanPelanggan {
				// Nama dan ID dari billing kalau nomornya dikenali, aturan
				// yang sama dengan Tindak Lanjut dan pesan eskalasi.
				if nama, id := e.pelangganTerdaftar(ctx, billing.NormalizePhone(c.JID)); nama != "" {
					row["nama"] = nama
					if id != "" {
						row["id_pelanggan"] = id
					}
				}
			}
			out = append(out, row)
		}
		return toolJSON(map[string]any{"jenis": jenis, "jumlah": len(out), "tujuan": out})
	}
	return `{"error":"Jenis tujuan harus petugas, grup, atau pelanggan."}`
}

// tujuanTerkirim adalah satu tujuan yang sudah selesai dipecahkan.
type tujuanTerkirim struct {
	jid    string
	label  string
	jenis  string
	chat   *store.Chat // nil untuk petugas yang belum punya chat
	device string
}

// pecahTujuan mengubah id buram menjadi alamat yang bisa dikirimi.
//
// Id yang tidak dikenal ditolak tanpa mencoba menebak: "petugas:Andi" dan
// "628123456789" sama-sama bukan id, dan menerima salah satunya berarti
// membuka kembali pintu yang justru ditutup file ini.
func (e *Engine) pecahTujuan(ctx context.Context, ch waChat, id string) (*tujuanTerkirim, string) {
	id = strings.TrimSpace(id)
	jenis, nomor, ada := strings.Cut(id, ":")
	n, err := strconv.ParseInt(strings.TrimSpace(nomor), 10, 64)
	if !ada || err != nil || n <= 0 {
		return nil, "Tujuan tidak dikenal. Panggil daftar_tujuan dulu dan pakai tujuan_id dari sana apa adanya."
	}
	switch strings.ToLower(strings.TrimSpace(jenis)) {
	case "petugas":
		t, err := e.db.TechnicianByID(ctx, n)
		if err != nil || t == nil {
			return nil, "Petugas itu tidak ada lagi di daftar."
		}
		if !t.Enabled {
			return nil, "Petugas " + t.Name + " sedang dinonaktifkan, jadi tidak dihubungi."
		}
		return &tujuanTerkirim{jid: t.Phone, label: t.Name + " (" + t.Role + ")", jenis: tujuanPetugas, device: ch.deviceID}, ""
	case "chat":
		c, err := e.db.ChatByID(ctx, n)
		if err != nil || c == nil {
			return nil, "Chat tujuan tidak ditemukan."
		}
		if c.ID == ch.chatID {
			return nil, "Itu chat ini sendiri."
		}
		jenisChat := tujuanPelanggan
		if c.IsGroup {
			jenisChat = tujuanGrup
		}
		return &tujuanTerkirim{jid: c.JID, label: displayName(c.Name), jenis: jenisChat, chat: c, device: c.DeviceID}, ""
	}
	return nil, "Tujuan tidak dikenal. Panggil daftar_tujuan dulu dan pakai tujuan_id dari sana apa adanya."
}

// toolKirimPesan mengirim satu pesan ke satu tujuan.
func (e *Engine) toolKirimPesan(ctx context.Context, ch waChat, sender string, args json.RawMessage) string {
	var in struct {
		Tujuan string `json:"tujuan_id"`
		Pesan  string `json:"pesan"`
	}
	_ = json.Unmarshal(args, &in)
	// Penyaring yang sama dengan balas_pelanggan: pesan yang pergi ke orang
	// lain tidak boleh membawa JSON mentah atau nama alat internal.
	text, tolak := bersihkanKeluar(plainWhatsApp(strings.TrimSpace(in.Pesan)))
	if tolak != "" {
		return toolJSON(map[string]any{"error": tolak})
	}
	if len([]rune(text)) > supervisorReplyCap {
		text = clampRunes(text, supervisorReplyCap)
	}
	// Jatah giliran diperiksa SEBELUM tujuan dipecahkan, supaya kiriman
	// keempat tidak pernah sampai ke tahap yang menyentuh WhatsApp.
	if !ambilJatahKirim(ctx) {
		return toolJSON(map[string]any{"error": fmt.Sprintf(
			"Sudah %d pesan dikirim di giliran ini, itu batasnya. Minta supervisor menyebutkan sisanya di pesan berikutnya.",
			outreachMaxPerTurn)})
	}
	tujuan, kenapa := e.pecahTujuan(ctx, ch, in.Tujuan)
	if tujuan == nil {
		return toolJSON(map[string]any{"error": kenapa})
	}
	if _, err := e.sender.SendText(ctx, tujuan.device, tujuan.jid, text, store.SourceSystem); err != nil {
		e.log.Error("bot: gagal mengirim pesan suruhan supervisor",
			"tujuan", tujuan.label, "jenis", tujuan.jenis, "err", err)
		return toolJSON(map[string]any{"error": "Pesan gagal dikirim ke " + tujuan.label + ": " + err.Error()})
	}
	// Pesan ke pelanggan dicatat sebagai jawaban manusia, sama dengan arahan
	// yang diteruskan lewat balas_pelanggan: kalau tidak, tindak lanjut yang
	// sedang terbuka untuk pelanggan itu tetap terlihat belum disentuh.
	if tujuan.jenis == tujuanPelanggan && tujuan.chat != nil {
		e.NoteHumanReply(ctx, tujuan.chat, text, "supervisor")
	}
	e.db.Log(ctx, "supervisor", "outreach",
		fmt.Sprintf("Supervisor %s menyuruh bot menghubungi %s (%s)",
			displayName(sender), tujuan.label, tujuan.jenis))
	e.broadcast(realtime.EventNotice, map[string]any{
		"level":   "info",
		"message": "Pesan dari supervisor dikirim ke " + tujuan.label + ".",
	})
	return toolJSON(map[string]any{
		"ok": true, "tujuan": tujuan.label, "jenis": tujuan.jenis, "terkirim": text,
	})
}
