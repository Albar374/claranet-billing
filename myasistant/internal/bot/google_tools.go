package bot

import (
	"context"
	"encoding/json"
	"fmt"
	"strconv"
	"strings"
	"sync"
	"time"

	"github.com/ragil/myasistant/internal/ai"
	gapi "github.com/ragil/myasistant/internal/google"
	"github.com/ragil/myasistant/internal/realtime"
)

// Kalender dan spreadsheet Google sebagai alat petugas.
//
// Dua hal yang memang tidak dipunyai sistem yang sudah ada, dan keduanya
// sudah terasa sebelum file ini ditulis:
//
//   - Jadwal kunjungan. Saat buat_tiket dibuat, rencana kunjungan terpaksa
//     ditulis ke dalam DESKRIPSI tiket, karena billing tidak punya kolom
//     jadwal kunjungan. Kalender mengisi lubang itu.
//   - Buku catatan. Apa pun yang ingin dicatat pemilik di luar skema billing
//     — rekap keluhan harian, catatan survei, daftar pekerjaan — selama ini
//     tidak punya tempat.
//
// Keduanya HANYA BISA MEMBACA DAN MENAMBAH. Tidak ada mengubah dan tidak ada
// menghapus, di kedua layanan. Satu kalimat yang salah paham di WhatsApp
// tidak boleh bisa menghapus jadwal yang sudah disepakati dengan pelanggan
// atau menimpa sel yang sudah diisi orang; sedangkan baris atau acara yang
// terlanjur ditambahkan cukup dihapus sekali di Google.

const (
	jadwalBacaToolName = "jadwal_kunjungan"
	jadwalBuatToolName = "buat_jadwal"
	sheetTulisToolName = "catat_sheet"
	sheetBacaToolName  = "baca_sheet"

	// googleWriteMaxPerTurn membatasi penulisan dalam satu giliran, dengan
	// alasan yang sama dengan jatah kirim_pesan: satu kalimat yang salah
	// paham tidak boleh berubah menjadi dua puluh acara kalender.
	googleWriteMaxPerTurn = 3

	// jadwalHariMax membatasi rentang pembacaan jadwal. "Jadwal setahun ke
	// depan" bukan pertanyaan yang bisa dijawab di WhatsApp.
	jadwalHariMax = 31

	// googleTimeout memberi batas tersendiri untuk panggilan ke Google, lebih
	// pendek daripada giliran percakapan: lebih baik menjawab "Google sedang
	// tidak bisa dihubungi" daripada membuat petugas menunggu tanpa kabar.
	googleTimeout = 15 * time.Second
)

// googleCache menyimpan klien yang sudah jadi, dikunci isi kredensialnya.
// Membaca ulang berkas JSON dan mengurai kunci RSA pada setiap pesan masuk
// adalah pekerjaan yang tidak perlu diulang; mengganti kredensial di halaman
// pengaturan tetap langsung berlaku karena kuncinya ikut berubah.
type googleCache struct {
	mu    sync.Mutex
	kunci string
	klien *gapi.Client
	gagal string
}

// googleKlien mengembalikan klien Google yang siap pakai, atau nil beserta
// alasannya dalam bahasa yang bisa dibaca pemilik di log.
func (e *Engine) googleKlien(ctx context.Context) (*gapi.Client, string) {
	if e.db == nil {
		return nil, "basis data belum siap"
	}
	raw := strings.TrimSpace(e.db.GetSetting(ctx, "google.credentials", ""))
	if raw == "" {
		return nil, "kredensial Google belum diisi"
	}
	e.gcache.mu.Lock()
	defer e.gcache.mu.Unlock()
	if e.gcache.kunci == raw {
		if e.gcache.klien != nil {
			return e.gcache.klien, ""
		}
		return nil, e.gcache.gagal
	}
	creds, err := gapi.ParseCredentials([]byte(raw))
	e.gcache.kunci = raw
	if err != nil {
		e.gcache.klien, e.gcache.gagal = nil, err.Error()
		e.log.Warn("bot: kredensial Google tidak bisa dipakai", "err", err)
		return nil, e.gcache.gagal
	}
	klien := gapi.New(creds)
	// Alamat API bisa diarahkan ke tempat lain. Hanya dipakai uji di paket
	// ini — tidak ada jalan menyetelnya dari luar paket, tidak ada setelan
	// dan tidak ada variabel lingkungan — supaya uji bisa membuktikan
	// perilakunya tanpa satu pun panggilan ke jaringan sungguhan.
	if e.gbaseCalendar != "" {
		klien.CalendarBase = e.gbaseCalendar
	}
	if e.gbaseSheets != "" {
		klien.SheetsBase = e.gbaseSheets
	}
	e.gcache.klien, e.gcache.gagal = klien, ""
	return e.gcache.klien, ""
}

// googleAktif melaporkan saklar dan kelengkapan masing-masing layanan.
//
// Saklar DAN id harus ada. Saklar yang hidup dengan id kosong akan
// menawarkan alat yang pasti gagal pada panggilan pertama, dan kegagalan itu
// muncul di depan petugas, bukan di depan pemilik yang bisa memperbaikinya.
func (e *Engine) kalenderAktif(ctx context.Context) (string, bool) {
	if e.db == nil || e.db.GetSetting(ctx, "google.calendar_enabled", "false") != "true" {
		return "", false
	}
	id := strings.TrimSpace(e.db.GetSetting(ctx, "google.calendar_id", ""))
	return id, id != ""
}

func (e *Engine) sheetAktif(ctx context.Context) (id, tab string, ok bool) {
	if e.db == nil || e.db.GetSetting(ctx, "google.sheets_enabled", "false") != "true" {
		return "", "", false
	}
	id = strings.TrimSpace(e.db.GetSetting(ctx, "google.sheet_id", ""))
	tab = strings.TrimSpace(e.db.GetSetting(ctx, "google.sheet_tab", "Log"))
	if tab == "" {
		tab = "Log"
	}
	return id, tab, id != ""
}

// googleTools adalah katalog untuk percakapan internal: petugas mana pun dan
// supervisor. Kosong bila kredensial atau saklarnya belum siap.
func (e *Engine) googleTools(ctx context.Context) []ai.Tool {
	if klien, _ := e.googleKlien(ctx); klien == nil {
		return nil
	}
	var out []ai.Tool
	if _, ok := e.kalenderAktif(ctx); ok {
		out = append(out,
			ai.Tool{Type: "function", Function: ai.ToolFunction{
				Name: jadwalBacaToolName,
				Description: "Baca jadwal kunjungan di kalender tim: siapa dijadwalkan ke mana dan kapan. " +
					"Pakai untuk \"jadwal hari ini apa\", \"besok ada kunjungan ke mana\", " +
					"atau mencari jadwal satu pelanggan dengan menyebut ID pelanggannya di cari.",
				Parameters: json.RawMessage(`{"type":"object","properties":{` +
					`"dari":{"type":"string","description":"Tanggal awal YYYY-MM-DD. Kosong berarti hari ini"},` +
					`"sampai":{"type":"string","description":"Tanggal akhir YYYY-MM-DD, maksimal 31 hari dari dari. Kosong berarti satu hari saja"},` +
					`"cari":{"type":"string","description":"Opsional: kata kunci, mis. ID pelanggan atau nama teknisi"}},"required":[]}`),
			}},
			ai.Tool{Type: "function", Function: ai.ToolFunction{
				Name: jadwalBuatToolName,
				Description: "Tambahkan jadwal kunjungan baru ke kalender tim. " +
					"Pakai kalau memang diminta, mis. \"jadwalkan visit PLG-007 besok jam 9\". " +
					"Sebutkan ID pelanggan di judul supaya jadwalnya bisa dicari lagi. " +
					"Jadwal hanya bisa DITAMBAH dari sini; membatalkan atau menggeser dilakukan di Google Calendar.",
				Parameters: json.RawMessage(`{"type":"object","properties":{` +
					`"judul":{"type":"string","description":"Mis. \"Visit PLG-007 - internet putus\". Wajib"},` +
					`"mulai":{"type":"string","description":"Waktu mulai: \"YYYY-MM-DD HH:MM\". Tanggal saja boleh, jamnya dianggap 09:00. Wajib"},` +
					`"selesai":{"type":"string","description":"Opsional, format sama. Kosong berarti satu jam setelah mulai"},` +
					`"lokasi":{"type":"string","description":"Opsional: alamat atau titik lokasi"},` +
					`"keterangan":{"type":"string","description":"Opsional: keluhan, nama teknisi yang ditugaskan, catatan lain"}},` +
					`"required":["judul","mulai"]}`),
			}})
	}
	if _, tab, ok := e.sheetAktif(ctx); ok {
		out = append(out,
			ai.Tool{Type: "function", Function: ai.ToolFunction{
				Name: sheetBacaToolName,
				Description: "Baca baris TERAKHIR dari buku catatan tim di Google Sheets (tab " + tab + "). " +
					"Pakai untuk \"catatan terakhir apa saja\" atau memeriksa apa yang sudah dicatat.",
				Parameters: json.RawMessage(`{"type":"object","properties":{` +
					`"jumlah":{"type":"integer","description":"Berapa baris terakhir, maksimal 30, default 10"}},"required":[]}`),
			}},
			ai.Tool{Type: "function", Function: ai.ToolFunction{
				Name: sheetTulisToolName,
				Description: "Tambahkan satu baris ke buku catatan tim di Google Sheets (tab " + tab + "). " +
					"Pakai kalau diminta mencatat sesuatu, mis. \"catat: PLG-007 redaman -27, perlu ganti patchcord\". " +
					"Susun kolomnya mengikuti baris yang sudah ada — baca dulu dengan " + sheetBacaToolName + " kalau belum tahu urutannya. " +
					"Baris hanya bisa DITAMBAH; mengubah atau menghapus dilakukan di Google Sheets.",
				Parameters: json.RawMessage(`{"type":"object","properties":{` +
					`"baris":{"type":"array","items":{"type":"string"},"description":"Isi tiap kolom, urut dari kolom pertama. Maksimal 20 kolom"}},` +
					`"required":["baris"]}`),
			}})
	}
	return out
}

// googleToolNames adalah nama yang diarahkan ke penangan di file ini.
var googleToolNames = map[string]bool{
	jadwalBacaToolName: true, jadwalBuatToolName: true,
	sheetBacaToolName: true, sheetTulisToolName: true,
}

// runGoogleTool menjalankan satu alat Google.
//
// Hanya dipanggil dari percakapan internal; pemeriksaannya ada di pengarah,
// bukan di sini, supaya satu tempat saja yang memutuskan siapa boleh apa.
func (e *Engine) runGoogleTool(ctx context.Context, name string, sender string, args json.RawMessage) string {
	klien, kenapa := e.googleKlien(ctx)
	if klien == nil {
		e.log.Warn("bot: alat Google diminta tanpa kredensial", "alat", name, "sebab", kenapa)
		return `{"error":"Sambungan ke Google belum disiapkan. Minta admin mengisinya di Pengaturan."}`
	}
	ctx, batal := context.WithTimeout(ctx, googleTimeout)
	defer batal()

	switch name {
	case jadwalBacaToolName:
		return e.toolJadwalKunjungan(ctx, klien, args)
	case jadwalBuatToolName:
		return e.toolBuatJadwal(ctx, klien, sender, args)
	case sheetBacaToolName:
		return e.toolBacaSheet(ctx, klien, args)
	case sheetTulisToolName:
		return e.toolCatatSheet(ctx, klien, sender, args)
	}
	return `{"error":"Alat tidak dikenal."}`
}

// zona adalah zona waktu aplikasi; semua waktu yang diucapkan orang di sini
// berarti waktu setempat, bukan UTC.
func (e *Engine) zona() *time.Location {
	if e.db != nil && e.db.Location() != nil {
		return e.db.Location()
	}
	return time.Local
}

// bacaWaktu menerima bentuk-bentuk yang wajar diucapkan dan ditulis model.
//
// Tanggal tanpa jam TIDAK ditolak: "jadwalkan besok" adalah kalimat yang
// normal, dan menolaknya memaksa supervisor mengulang. Jamnya dianggap 09:00
// dan pemanggil mengatakannya terus terang di jawaban, supaya tidak ada yang
// terkejut melihat jadwal jam 9 yang tidak pernah ia sebutkan.
func bacaWaktu(s string, loc *time.Location) (t time.Time, jamDitebak bool, err error) {
	s = strings.TrimSpace(s)
	if s == "" {
		return time.Time{}, false, fmt.Errorf("waktunya kosong")
	}
	for _, f := range []string{time.RFC3339, "2006-01-02T15:04:05", "2006-01-02 15:04:05", "2006-01-02T15:04", "2006-01-02 15:04", "2006-01-02 15.04"} {
		if v, e := time.ParseInLocation(f, s, loc); e == nil {
			return v, false, nil
		}
	}
	if v, e := time.ParseInLocation("2006-01-02", s, loc); e == nil {
		return time.Date(v.Year(), v.Month(), v.Day(), 9, 0, 0, 0, loc), true, nil
	}
	return time.Time{}, false, fmt.Errorf("format waktu %q tidak dikenali; pakai YYYY-MM-DD HH:MM", s)
}

func (e *Engine) toolJadwalKunjungan(ctx context.Context, klien *gapi.Client, args json.RawMessage) string {
	id, ok := e.kalenderAktif(ctx)
	if !ok {
		return `{"error":"Kalender tim belum diaktifkan."}`
	}
	var in struct {
		Dari   string `json:"dari"`
		Sampai string `json:"sampai"`
		Cari   string `json:"cari"`
	}
	_ = json.Unmarshal(args, &in)
	loc := e.zona()
	sekarang := time.Now().In(loc)

	mulai := time.Date(sekarang.Year(), sekarang.Month(), sekarang.Day(), 0, 0, 0, 0, loc)
	if strings.TrimSpace(in.Dari) != "" {
		v, _, err := bacaWaktu(in.Dari, loc)
		if err != nil {
			return toolJSON(map[string]any{"error": err.Error()})
		}
		mulai = time.Date(v.Year(), v.Month(), v.Day(), 0, 0, 0, 0, loc)
	}
	akhir := mulai.AddDate(0, 0, 1)
	if strings.TrimSpace(in.Sampai) != "" {
		v, _, err := bacaWaktu(in.Sampai, loc)
		if err != nil {
			return toolJSON(map[string]any{"error": err.Error()})
		}
		akhir = time.Date(v.Year(), v.Month(), v.Day(), 0, 0, 0, 0, loc).AddDate(0, 0, 1)
	}
	if !akhir.After(mulai) {
		akhir = mulai.AddDate(0, 0, 1)
	}
	if akhir.Sub(mulai) > jadwalHariMax*24*time.Hour {
		akhir = mulai.AddDate(0, 0, jadwalHariMax)
	}

	ev, err := klien.ListEvents(ctx, id, mulai, akhir, in.Cari, gapi.EventMax)
	if err != nil {
		return toolJSON(map[string]any{"error": galatGoogle(err, "membaca jadwal")})
	}
	rows := make([]map[string]any, 0, len(ev))
	for _, v := range ev {
		row := map[string]any{"judul": v.Judul}
		if v.SeharianPenuh {
			row["tanggal"] = v.Mulai.In(loc).Format("2006-01-02")
			row["seharian_penuh"] = true
		} else {
			row["mulai"] = v.Mulai.In(loc).Format("2006-01-02 15:04")
			if !v.Selesai.IsZero() {
				row["selesai"] = v.Selesai.In(loc).Format("15:04")
			}
		}
		if v.Lokasi != "" {
			row["lokasi"] = v.Lokasi
		}
		if v.Keterangan != "" {
			row["keterangan"] = clampRunes(v.Keterangan, 200)
		}
		rows = append(rows, row)
	}
	out := map[string]any{
		"rentang": mulai.Format("2006-01-02") + " sampai " + akhir.AddDate(0, 0, -1).Format("2006-01-02"),
		"jumlah":  len(rows), "jadwal": rows,
	}
	if len(rows) == 0 {
		out["catatan"] = "Tidak ada jadwal pada rentang itu."
	}
	return toolJSON(out)
}

func (e *Engine) toolBuatJadwal(ctx context.Context, klien *gapi.Client, sender string, args json.RawMessage) string {
	id, ok := e.kalenderAktif(ctx)
	if !ok {
		return `{"error":"Kalender tim belum diaktifkan."}`
	}
	if !ambilJatahTulisGoogle(ctx) {
		return toolJSON(map[string]any{"error": fmt.Sprintf(
			"Sudah %d penulisan di giliran ini, itu batasnya. Sisanya di pesan berikutnya.", googleWriteMaxPerTurn)})
	}
	var in struct {
		Judul      string `json:"judul"`
		Mulai      string `json:"mulai"`
		Selesai    string `json:"selesai"`
		Lokasi     string `json:"lokasi"`
		Keterangan string `json:"keterangan"`
	}
	_ = json.Unmarshal(args, &in)
	if strings.TrimSpace(in.Judul) == "" {
		return `{"error":"Judul jadwalnya belum disebutkan."}`
	}
	loc := e.zona()
	mulai, ditebak, err := bacaWaktu(in.Mulai, loc)
	if err != nil {
		return toolJSON(map[string]any{"error": err.Error()})
	}
	ev := gapi.Event{
		Judul:      clampRunes(strings.TrimSpace(in.Judul), 200),
		Mulai:      mulai,
		Lokasi:     clampRunes(strings.TrimSpace(in.Lokasi), 300),
		Keterangan: clampRunes(strings.TrimSpace(in.Keterangan), 1000),
	}
	if strings.TrimSpace(in.Selesai) != "" {
		if v, _, err := bacaWaktu(in.Selesai, loc); err == nil {
			ev.Selesai = v
		}
	}
	// Siapa yang meminta ikut tercatat di acaranya, bukan hanya di log kita:
	// yang membuka kalender bulan depan harus bisa tahu dari mana jadwal itu
	// datang tanpa membuka aplikasi ini.
	jejak := "Dijadwalkan lewat WhatsApp oleh " + displayName(sender) + "."
	if ev.Keterangan == "" {
		ev.Keterangan = jejak
	} else {
		ev.Keterangan += "\n\n" + jejak
	}

	jadi, err := klien.BuatEvent(ctx, id, ev, loc)
	if err != nil {
		return toolJSON(map[string]any{"error": galatGoogle(err, "membuat jadwal")})
	}
	e.db.Log(ctx, "google", "calendar.create",
		fmt.Sprintf("%s membuat jadwal \"%s\" pada %s", displayName(sender), jadi.Judul,
			jadi.Mulai.In(loc).Format("02 Jan 2006 15:04")))
	e.broadcast(realtime.EventNotice, map[string]any{
		"level": "info", "message": "Jadwal baru di kalender: " + jadi.Judul,
	})
	out := map[string]any{
		"ok": true, "judul": jadi.Judul,
		"mulai":   jadi.Mulai.In(loc).Format("2006-01-02 15:04"),
		"selesai": jadi.Selesai.In(loc).Format("15:04"),
	}
	if ditebak {
		out["catatan"] = "Jamnya tidak disebutkan, jadi dipakai 09:00. Sampaikan ini supaya bisa dikoreksi."
	}
	return toolJSON(out)
}

func (e *Engine) toolBacaSheet(ctx context.Context, klien *gapi.Client, args json.RawMessage) string {
	id, tab, ok := e.sheetAktif(ctx)
	if !ok {
		return `{"error":"Buku catatan Google Sheets belum diaktifkan."}`
	}
	var in struct {
		Jumlah int `json:"jumlah"`
	}
	_ = json.Unmarshal(args, &in)
	rows, err := klien.BacaBaris(ctx, id, tab, clampInt(in.Jumlah, 10, gapi.RowMax))
	if err != nil {
		return toolJSON(map[string]any{"error": galatGoogle(err, "membaca catatan")})
	}
	out := map[string]any{"tab": tab, "jumlah": len(rows), "baris": rows}
	if len(rows) == 0 {
		out["catatan"] = "Belum ada catatan di tab itu."
	}
	return toolJSON(out)
}

func (e *Engine) toolCatatSheet(ctx context.Context, klien *gapi.Client, sender string, args json.RawMessage) string {
	id, tab, ok := e.sheetAktif(ctx)
	if !ok {
		return `{"error":"Buku catatan Google Sheets belum diaktifkan."}`
	}
	if !ambilJatahTulisGoogle(ctx) {
		return toolJSON(map[string]any{"error": fmt.Sprintf(
			"Sudah %d penulisan di giliran ini, itu batasnya. Sisanya di pesan berikutnya.", googleWriteMaxPerTurn)})
	}
	var in struct {
		Baris []string `json:"baris"`
	}
	_ = json.Unmarshal(args, &in)
	baris := make(gapi.Baris, 0, len(in.Baris))
	for _, sel := range in.Baris {
		baris = append(baris, strings.TrimSpace(sel))
	}
	// Baris yang seluruhnya kosong tidak dicatat: ia hanya menambah baris
	// hampa yang harus dihapus orang nanti.
	kosong := true
	for _, sel := range baris {
		if sel != "" {
			kosong = false
			break
		}
	}
	if kosong {
		return `{"error":"Isi barisnya masih kosong."}`
	}
	if len(baris) > gapi.ColMax {
		return toolJSON(map[string]any{"error": fmt.Sprintf("Satu baris paling banyak %d kolom.", gapi.ColMax)})
	}
	rentang, err := klien.TambahBaris(ctx, id, tab, baris)
	if err != nil {
		return toolJSON(map[string]any{"error": galatGoogle(err, "mencatat baris")})
	}
	e.db.Log(ctx, "google", "sheets.append",
		fmt.Sprintf("%s mencatat satu baris di tab %s: %s", displayName(sender), tab,
			clampRunes(strings.Join(baris, " | "), 200)))
	return toolJSON(map[string]any{"ok": true, "tab": tab, "baris_ke": rentang, "tercatat": baris})
}

// galatGoogle mengubah galat teknis menjadi kalimat yang berarti bagi petugas
// yang sedang di lapangan, sambil tetap menyebut apa yang gagal.
//
// Izin dibedakan dari kerusakan dengan sengaja: "belum dibagikan" bisa
// diperbaiki pemilik dalam satu menit, "sedang tidak bisa dihubungi" hanya
// bisa ditunggu, dan menyamakan keduanya membuat yang pertama tidak pernah
// diperbaiki.
func galatGoogle(err error, apa string) string {
	if gapi.Ditolak(err) {
		return "Gagal " + apa + ": kalender atau spreadsheet-nya belum dibagikan ke akun robot. Minta admin memeriksanya di Pengaturan."
	}
	return "Gagal " + apa + ": Google sedang tidak bisa dihubungi."
}

// jatahTulisGoogle membatasi penulisan dalam satu giliran percakapan.
type jatahTulisGoogle struct {
	mu   sync.Mutex
	sisa int
}

type jatahTulisGoogleKey struct{}

func withJatahTulisGoogle(ctx context.Context) context.Context {
	return context.WithValue(ctx, jatahTulisGoogleKey{}, &jatahTulisGoogle{sisa: googleWriteMaxPerTurn})
}

// ambilJatahTulisGoogle mengambil satu jatah. Tanpa jatah terpasang jawabannya
// false: alat ini hanya dipanggil dari jalur yang memasangnya, jadi
// ketiadaannya berarti ada yang salah — dan yang salah tidak boleh berarti
// penulisan tanpa batas.
func ambilJatahTulisGoogle(ctx context.Context) bool {
	j, _ := ctx.Value(jatahTulisGoogleKey{}).(*jatahTulisGoogle)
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

// googlePromptBlock adalah arahan yang ditempelkan ke persona mana pun yang
// mendapat alat ini. Ditulis sekali supaya kelima peran tidak pelan-pelan
// berbeda aturannya.
func (e *Engine) googlePromptBlock(ctx context.Context) string {
	var b strings.Builder
	if _, ok := e.kalenderAktif(ctx); ok {
		b.WriteString("\nKalender tim tersedia. Pakai " + jadwalBacaToolName + " untuk pertanyaan jadwal, " +
			"dan " + jadwalBuatToolName + " hanya kalau memang diminta menjadwalkan. " +
			"Sebutkan ID pelanggan di judul jadwal supaya bisa dicari lagi. " +
			"Jadwal hanya bisa ditambah dari chat; membatalkan atau menggeser dikerjakan di Google Calendar — katakan itu kalau diminta. " +
			"Sesudah membuat jadwal, ulangi tanggal dan jamnya supaya bisa dikoreksi kalau salah tangkap.\n")
	}
	if _, tab, ok := e.sheetAktif(ctx); ok {
		b.WriteString("\nBuku catatan tim di Google Sheets tersedia (tab " + tab + "). " +
			"Pakai " + sheetBacaToolName + " untuk melihat catatan terakhir dan " + sheetTulisToolName + " untuk menambah satu baris. " +
			"Sebelum mencatat pertama kali, baca dulu supaya urutan kolommu mengikuti baris yang sudah ada. " +
			"Baris hanya bisa ditambah; mengubah atau menghapus dikerjakan di Google Sheets.\n")
	}
	if b.Len() > 0 {
		b.WriteString("Maksimal " + strconv.Itoa(googleWriteMaxPerTurn) + " penulisan (jadwal atau catatan) per giliran.\n")
	}
	return b.String()
}
