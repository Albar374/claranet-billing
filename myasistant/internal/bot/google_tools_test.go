package bot

import (
	"context"
	"crypto/rand"
	"crypto/rsa"
	"crypto/x509"
	"encoding/json"
	"encoding/pem"
	"net/http"
	"net/http/httptest"
	"strconv"
	"strings"
	"sync"
	"testing"
	"time"

	"github.com/ragil/myasistant/internal/store"
)

// googleUji adalah Google secukupnya untuk paket ini: endpoint token, dan
// jawaban yang dipasang per jalur. Tidak ada uji di berkas ini yang menyentuh
// jaringan sungguhan.
type googleUji struct {
	*httptest.Server
	mu    sync.Mutex
	minta []string
	badan map[string]string
	jawab map[string]string
}

func googleServer(t *testing.T) *googleUji {
	t.Helper()
	g := &googleUji{badan: map[string]string{}, jawab: map[string]string{}}
	mux := http.NewServeMux()
	mux.HandleFunc("/token", func(w http.ResponseWriter, r *http.Request) {
		_, _ = w.Write([]byte(`{"access_token":"tok","expires_in":3600}`))
	})
	mux.HandleFunc("/", func(w http.ResponseWriter, r *http.Request) {
		buf := make([]byte, 32<<10)
		n := 0
		if r.Body != nil {
			n, _ = r.Body.Read(buf)
		}
		kunci := r.Method + " " + r.URL.Path
		g.mu.Lock()
		g.minta = append(g.minta, kunci)
		g.badan[kunci] = string(buf[:n])
		jawab, ada := g.jawab[kunci]
		g.mu.Unlock()
		if !ada {
			http.Error(w, `{"error":{"message":"tidak dipasang: `+kunci+`"}}`, http.StatusNotFound)
			return
		}
		w.Header().Set("Content-Type", "application/json")
		_, _ = w.Write([]byte(jawab))
	})
	g.Server = httptest.NewServer(mux)
	t.Cleanup(g.Close)
	return g
}

func (g *googleUji) pasang(kunci, jawab string) {
	g.mu.Lock()
	defer g.mu.Unlock()
	g.jawab[kunci] = jawab
}

func (g *googleUji) hit(kunci string) int {
	g.mu.Lock()
	defer g.mu.Unlock()
	n := 0
	for _, k := range g.minta {
		if k == kunci {
			n++
		}
	}
	return n
}

func (g *googleUji) badanDari(kunci string) string {
	g.mu.Lock()
	defer g.mu.Unlock()
	return g.badan[kunci]
}

// nyalakanGoogle memasang kredensial palsu dan menyalakan kedua layanan.
func nyalakanGoogle(t *testing.T, eng *Engine, g *googleUji) {
	t.Helper()
	key, err := rsa.GenerateKey(rand.Reader, 1024)
	if err != nil {
		t.Fatal(err)
	}
	der, err := x509.MarshalPKCS8PrivateKey(key)
	if err != nil {
		t.Fatal(err)
	}
	creds, err := json.Marshal(map[string]string{
		"type":         "service_account",
		"client_email": "asisten@uji.iam.gserviceaccount.com",
		"private_key":  string(pem.EncodeToMemory(&pem.Block{Type: "PRIVATE KEY", Bytes: der})),
		"token_uri":    g.URL + "/token",
	})
	if err != nil {
		t.Fatal(err)
	}
	ctx := context.Background()
	for k, v := range map[string]string{
		"google.credentials":      string(creds),
		"google.calendar_id":      "kal-1",
		"google.calendar_enabled": "true",
		"google.sheet_id":         "sheet-1",
		"google.sheet_tab":        "Log",
		"google.sheets_enabled":   "true",
	} {
		if err := eng.db.SetSetting(ctx, k, v); err != nil {
			t.Fatal(err)
		}
	}
	eng.gbaseCalendar = g.URL + "/calendar/v3"
	eng.gbaseSheets = g.URL + "/v4"
}

func seedTeknisi(t *testing.T, eng *Engine, phone string) {
	t.Helper()
	if err := eng.db.CreateTechnician(context.Background(), &store.Technician{
		Name: "Toni Lapangan", Phone: phone, Role: store.StaffTeknisi, Enabled: true,
	}); err != nil {
		t.Fatal(err)
	}
}

// Teknisi bertanya jadwal, bot membacanya dari kalender.
func TestTeknisiMembacaJadwalKunjungan(t *testing.T) {
	g := googleServer(t)
	g.pasang("GET /calendar/v3/calendars/kal-1/events", `{"items":[
      {"id":"e1","summary":"Visit PLG-007","status":"confirmed","location":"Jl. Melati 3",
       "start":{"dateTime":"2026-11-05T09:00:00+07:00"},"end":{"dateTime":"2026-11-05T10:00:00+07:00"}}]}`)

	model := &stubModel{}
	model.script = func(round int, body map[string]any) string {
		if round == 1 {
			return toolCallReply("c1", jadwalBacaToolName, `{"dari":"2026-11-05"}`)
		}
		return textReply("Hari ini ada satu kunjungan: PLG-007 jam 09:00 di Jl. Melati 3.")
	}
	eng, _, dev, chat := toolFixture(t, model, &billingStub{customer: knownCustomer})
	seedTeknisi(t, eng, "628111222")
	nyalakanGoogle(t, eng, g)

	eng.HandleIncoming(context.Background(), dev, chat, incoming(chat, dev, "G1", "jadwal tanggal 5 apa aja?"))

	if !namaAlatDitawarkan(t, model)[jadwalBacaToolName] {
		t.Fatalf("alat jadwal tidak ditawarkan ke teknisi: %v", namaAlatDitawarkan(t, model))
	}
	hasil := lastToolResult(t, model.body(1))
	// Waktu acara ditulis dalam ZONA APLIKASI, bukan zona yang kebetulan
	// dipakai Google di jawabannya. Ekspektasinya dihitung dari zona engine
	// supaya uji ini membuktikan konversinya, bukan hanya kebetulan cocok
	// karena harness-nya UTC.
	jam := time.Date(2026, 11, 5, 9, 0, 0, 0, time.FixedZone("WIB", 7*3600)).
		In(eng.zona()).Format("2006-01-02 15:04")
	for _, mau := range []string{"Visit PLG-007", "Jl. Melati 3", jam} {
		if !strings.Contains(hasil, mau) {
			t.Errorf("hasil jadwal tidak memuat %q:\n%s", mau, hasil)
		}
	}
}

// Menjadwalkan kunjungan: acara benar-benar dibuat, dan jejak siapa yang
// meminta ikut masuk ke acaranya.
func TestMenjadwalkanKunjunganMenulisKeKalender(t *testing.T) {
	g := googleServer(t)
	g.pasang("POST /calendar/v3/calendars/kal-1/events",
		`{"id":"baru","summary":"Visit PLG-007","htmlLink":"https://calendar.google.com/x",
		  "start":{"dateTime":"2026-11-06T09:00:00+07:00"},"end":{"dateTime":"2026-11-06T10:00:00+07:00"}}`)

	model := &stubModel{}
	model.script = func(round int, body map[string]any) string {
		if round == 1 {
			return toolCallReply("c1", jadwalBuatToolName,
				`{"judul":"Visit PLG-007","mulai":"2026-11-06","keterangan":"Internet putus sejak pagi"}`)
		}
		return textReply("Sudah dijadwalkan 6 November jam 09:00.")
	}
	eng, _, dev, chat := toolFixture(t, model, &billingStub{customer: knownCustomer})
	seedTeknisi(t, eng, "628111222")
	nyalakanGoogle(t, eng, g)

	eng.HandleIncoming(context.Background(), dev, chat, incoming(chat, dev, "G2", "jadwalkan visit PLG-007 besok"))

	if n := g.hit("POST /calendar/v3/calendars/kal-1/events"); n != 1 {
		t.Fatalf("acara dibuat %d kali, mau 1", n)
	}
	badan := g.badanDari("POST /calendar/v3/calendars/kal-1/events")
	if !strings.Contains(badan, "Visit PLG-007") || !strings.Contains(badan, "Internet putus sejak pagi") {
		t.Errorf("isi acara tidak lengkap: %s", badan)
	}
	// Siapa yang meminta harus terbaca dari kalendernya sendiri, bukan hanya
	// dari log aplikasi ini.
	if !strings.Contains(badan, "Dijadwalkan lewat WhatsApp oleh") {
		t.Errorf("jejak pemohon tidak ikut ke acara: %s", badan)
	}
	// Tanggal tanpa jam tidak ditolak, tapi harus dikatakan terus terang.
	hasil := lastToolResult(t, model.body(1))
	if !strings.Contains(hasil, "09:00") || !strings.Contains(strings.ToLower(hasil), "tidak disebutkan") {
		t.Errorf("jam yang ditebak tidak dilaporkan supaya bisa dikoreksi:\n%s", hasil)
	}
}

// Buku catatan: baris ditambahkan, dan isinya tidak berubah jadi rumus.
func TestMencatatBarisKeSpreadsheet(t *testing.T) {
	g := googleServer(t)
	g.pasang("POST /v4/spreadsheets/sheet-1/values/Log:append",
		`{"updates":{"updatedRange":"Log!A9:C9","updatedRows":1}}`)

	model := &stubModel{}
	model.script = func(round int, body map[string]any) string {
		if round == 1 {
			return toolCallReply("c1", sheetTulisToolName,
				`{"baris":["2026-11-05","PLG-007","redaman -27, perlu ganti patchcord"]}`)
		}
		return textReply("Sudah saya catat.")
	}
	eng, _, dev, chat := toolFixture(t, model, &billingStub{customer: knownCustomer})
	seedTeknisi(t, eng, "628111222")
	nyalakanGoogle(t, eng, g)

	eng.HandleIncoming(context.Background(), dev, chat,
		incoming(chat, dev, "G3", "catat: PLG-007 redaman -27, perlu ganti patchcord"))

	if n := g.hit("POST /v4/spreadsheets/sheet-1/values/Log:append"); n != 1 {
		t.Fatalf("baris ditulis %d kali, mau 1", n)
	}
	if r := lastToolResult(t, model.body(1)); !strings.Contains(r, "Log!A9:C9") {
		t.Errorf("hasil pencatatan tidak menyebut barisnya:\n%s", r)
	}
}

// Pelanggan tidak pernah bisa menyentuh jadwal kerja tim atau buku catatan
// internal, apa pun yang diminta model.
func TestPelangganTidakBisaMenyentuhAlatGoogle(t *testing.T) {
	g := googleServer(t)
	for _, alat := range []string{jadwalBacaToolName, jadwalBuatToolName, sheetBacaToolName, sheetTulisToolName} {
		nama := alat
		model := &stubModel{}
		model.script = func(round int, body map[string]any) string {
			if round == 1 {
				return toolCallReply("c1", nama, `{"judul":"x","mulai":"2026-11-06 09:00","baris":["x"]}`)
			}
			return textReply("Maaf, ada yang bisa dibantu?")
		}
		eng, _, dev, chat := toolFixture(t, model, &billingStub{customer: knownCustomer})
		nyalakanGoogle(t, eng, g) // nyala, tapi yang bicara bukan petugas
		sebelum := len(g.minta)

		eng.HandleIncoming(context.Background(), dev, chat, incoming(chat, dev, "G4", "lihat jadwal tim dong"))

		if names := namaAlatDitawarkan(t, model); names[nama] {
			t.Errorf("%s ditawarkan ke percakapan pelanggan", nama)
		}
		if r := lastToolResult(t, model.body(1)); !strings.Contains(r, "hanya untuk petugas terdaftar") {
			t.Errorf("%s tidak ditolak di percakapan pelanggan:\n%s", nama, r)
		}
		if n := len(g.minta); n != sebelum {
			t.Errorf("%s: Google dipanggil dari percakapan pelanggan", nama)
		}
	}
}

// Satu kalimat tidak boleh berubah menjadi dua puluh acara kalender.
func TestPenulisanGoogleDibatasiPerGiliran(t *testing.T) {
	g := googleServer(t)
	g.pasang("POST /calendar/v3/calendars/kal-1/events",
		`{"id":"x","summary":"Visit","start":{"dateTime":"2026-11-06T09:00:00+07:00"},"end":{"dateTime":"2026-11-06T10:00:00+07:00"}}`)

	model := &stubModel{}
	model.script = func(round int, body map[string]any) string {
		if round <= googleWriteMaxPerTurn+1 {
			return toolCallReply("c"+strconv.Itoa(round), jadwalBuatToolName,
				`{"judul":"Visit","mulai":"2026-11-06 09:00"}`)
		}
		return textReply("Sebagian sudah dijadwalkan.")
	}
	eng, _, dev, chat := toolFixture(t, model, &billingStub{customer: knownCustomer})
	seedTeknisi(t, eng, "628111222")
	nyalakanGoogle(t, eng, g)

	eng.HandleIncoming(context.Background(), dev, chat, incoming(chat, dev, "G5", "jadwalkan semua pelanggan besok"))

	if n := g.hit("POST /calendar/v3/calendars/kal-1/events"); n != googleWriteMaxPerTurn {
		t.Errorf("acara dibuat %d kali, batas per giliran %d", n, googleWriteMaxPerTurn)
	}
	if r := lastToolResult(t, model.body(googleWriteMaxPerTurn+1)); !strings.Contains(r, "batasnya") {
		t.Errorf("batas tidak dijelaskan ke model:\n%s", r)
	}
}

// Saklar mati berarti alatnya tidak ada, dan saklar hidup dengan id kosong
// juga: menawarkan alat yang pasti gagal memindahkan kegagalan ke depan
// petugas, bukan ke depan pemilik yang bisa memperbaikinya.
func TestAlatGoogleMenungguSaklarDanId(t *testing.T) {
	g := googleServer(t)
	model := &stubModel{script: func(int, map[string]any) string { return textReply("Siap.") }}
	eng, _, dev, chat := toolFixture(t, model, &billingStub{customer: knownCustomer})
	seedTeknisi(t, eng, "628111222")
	ctx := context.Background()

	// Tanpa kredensial: tidak ada satu pun alat Google.
	eng.HandleIncoming(ctx, dev, chat, incoming(chat, dev, "G6", "jadwal hari ini apa"))
	for alat := range googleToolNames {
		if namaAlatDitawarkan(t, model)[alat] {
			t.Errorf("%s ditawarkan tanpa kredensial", alat)
		}
	}

	// Kredensial ada, saklar hidup, tapi id kalender dikosongkan.
	nyalakanGoogle(t, eng, g)
	if err := eng.db.SetSetting(ctx, "google.calendar_id", ""); err != nil {
		t.Fatal(err)
	}
	model2 := &stubModel{script: func(int, map[string]any) string { return textReply("Siap.") }}
	eng.ai = newStubClient(t, model2)
	eng.HandleIncoming(ctx, dev, chat, incoming(chat, dev, "G7", "jadwal hari ini apa"))
	names := namaAlatDitawarkan(t, model2)
	if names[jadwalBacaToolName] || names[jadwalBuatToolName] {
		t.Error("alat kalender ditawarkan padahal id kalender kosong")
	}
	// Sheets tetap jalan: keduanya dipasang satu per satu.
	if !names[sheetTulisToolName] {
		t.Errorf("alat sheet ikut hilang padahal id-nya terisi: %v", names)
	}
}
