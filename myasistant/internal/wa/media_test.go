package wa

import (
	"bytes"
	"context"
	"encoding/base64"
	"encoding/hex"
	"encoding/json"
	"errors"
	"fmt"
	"io"
	"log/slog"
	"os"
	"path/filepath"
	"strings"
	"sync/atomic"
	"testing"
	"time"

	"go.mau.fi/whatsmeow"
	"go.mau.fi/whatsmeow/proto/waE2E"
	"go.mau.fi/whatsmeow/types"
	"go.mau.fi/whatsmeow/types/events"
	"google.golang.org/protobuf/proto"

	"github.com/ragil/myasistant/internal/store"
)

// hostileNames are the filenames a sender can actually put on the wire. None
// of them may ever reach the filesystem.
var hostileNames = []string{
	"../../../etc/cron.d/pwn",
	"..\\..\\windows\\system32\\evil.dll",
	"/etc/shadow",
	"tagihan\x00.pdf",
	"....//....//escape.sh",
	strings.Repeat("ß", 300) + ".pdf",
	".",
	"..",
	"",
}

func TestStoreMediaFileNeverEscapesMediaDir(t *testing.T) {
	root := t.TempDir()
	media := filepath.Join(root, "media")
	when := time.Date(2026, 10, 23, 8, 0, 0, 0, time.UTC)

	for _, name := range hostileNames {
		rel, err := storeMediaFile(media, "application/pdf", name, "document", []byte("isi berkas"), when)
		if err != nil {
			t.Fatalf("nama %q seharusnya tetap tersimpan, dapat error: %v", name, err)
		}
		if strings.Contains(rel, "..") || filepath.IsAbs(rel) {
			t.Fatalf("media_path %q mengandung jejak nama pengirim", rel)
		}

		full, err := MediaFilePath(media, rel)
		if err != nil {
			t.Fatalf("MediaFilePath(%q): %v", rel, err)
		}
		absMedia, _ := filepath.Abs(media)
		if !strings.HasPrefix(full, absMedia+string(os.PathSeparator)) {
			t.Fatalf("berkas mendarat di luar direktori media: %q", full)
		}
		if _, err := os.Stat(full); err != nil {
			t.Fatalf("berkas tidak tertulis: %v", err)
		}
		if base := filepath.Base(full); !strings.HasSuffix(base, ".pdf") || len(base) != len("0123456789abcdef0123456789abcdef.pdf") {
			t.Fatalf("nama berkas tidak dibangkitkan sendiri: %q", base)
		}
	}

	// Nothing may have been created next to the media directory either.
	entries, err := os.ReadDir(root)
	if err != nil {
		t.Fatalf("ReadDir: %v", err)
	}
	if len(entries) != 1 || entries[0].Name() != "media" {
		t.Fatalf("ada berkas di luar direktori media: %v", entries)
	}
}

func TestMediaFilePathRefusesOutsideMediaDir(t *testing.T) {
	media := t.TempDir()
	outside := filepath.Join(t.TempDir(), "rahasia.txt")
	if err := os.WriteFile(outside, []byte("rahasia"), 0o600); err != nil {
		t.Fatalf("WriteFile: %v", err)
	}

	for _, stored := range []string{
		"",
		"   ",
		"../rahasia.txt",
		"2026-10/../../rahasia.txt",
		outside,
		"/etc/passwd",
		"2026-10/ok\x00.jpg",
		".",
	} {
		if got, err := MediaFilePath(media, stored); err == nil {
			t.Fatalf("media_path %q seharusnya ditolak, malah menunjuk %q", stored, got)
		}
	}

	// A symlink planted inside the directory must not become a read primitive.
	link := filepath.Join(media, "bocor.txt")
	if err := os.Symlink(outside, link); err != nil {
		t.Skipf("symlink tidak didukung: %v", err)
	}
	if got, err := MediaFilePath(media, "bocor.txt"); err == nil {
		t.Fatalf("symlink keluar direktori diterima: %q", got)
	}

	// The honest case still works.
	rel, err := storeMediaFile(media, "image/jpeg", "foto.jpg", "image", []byte("abc"), time.Now())
	if err != nil {
		t.Fatalf("storeMediaFile: %v", err)
	}
	if _, err := MediaFilePath(media, rel); err != nil {
		t.Fatalf("berkas sah ditolak: %v", err)
	}
}

// jpegBytes is a minimal JFIF header: enough for http.DetectContentType.
var jpegBytes = append([]byte{0xFF, 0xD8, 0xFF, 0xE0, 0x00, 0x10, 'J', 'F', 'I', 'F', 0x00}, make([]byte, 64)...)

func TestSniffMIMERoutesImagesAndDocuments(t *testing.T) {
	cases := []struct {
		name      string
		file      string
		declared  string
		data      []byte
		wantMIME  string
		wantImage bool
	}{
		{
			name: "pdf jadi dokumen", file: "tagihan.pdf", declared: "application/pdf",
			data: []byte("%PDF-1.7\n1 0 obj\n"), wantMIME: "application/pdf", wantImage: false,
		},
		{
			name: "jpeg jadi gambar", file: "foto.jpg", declared: "image/jpeg",
			data: jpegBytes, wantMIME: "image/jpeg", wantImage: true,
		},
		{
			name: "png jadi gambar", file: "logo.png", declared: "",
			data: []byte("\x89PNG\r\n\x1a\n" + strings.Repeat("\x00", 32)), wantMIME: "image/png", wantImage: true,
		},
		{
			name: "pdf yang mengaku jpeg tetap dokumen", file: "foto.jpg", declared: "image/jpeg",
			data: []byte("%PDF-1.7\n1 0 obj\n"), wantMIME: "application/pdf", wantImage: false,
		},
		{
			name: "svg bukan gambar yang dirender whatsapp", file: "peta.svg", declared: "image/svg+xml",
			data:     []byte(`<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>`),
			wantMIME: "image/svg+xml", wantImage: false,
		},
		{
			name: "gif dikirim sebagai dokumen", file: "lucu.gif", declared: "image/gif",
			data: []byte("GIF89a" + strings.Repeat("\x00", 32)), wantMIME: "image/gif", wantImage: false,
		},
		{
			name: "berkas tanpa petunjuk apa pun", file: "data", declared: "",
			data: []byte{0x01, 0x02, 0x03, 0x04}, wantMIME: "application/octet-stream", wantImage: false,
		},
	}
	for _, tc := range cases {
		t.Run(tc.name, func(t *testing.T) {
			got := SniffMIME(tc.file, tc.declared, tc.data)
			if got != tc.wantMIME {
				t.Fatalf("SniffMIME = %q, mau %q", got, tc.wantMIME)
			}
			if IsImageMIME(got) != tc.wantImage {
				t.Fatalf("IsImageMIME(%q) = %v, mau %v", got, !tc.wantImage, tc.wantImage)
			}
		})
	}
}

func TestAttachmentPrepareRejectsEmptyAndOversized(t *testing.T) {
	if _, err := (Attachment{Name: "kosong.pdf", MIME: "application/pdf"}).prepare(); err == nil {
		t.Fatal("berkas kosong seharusnya ditolak sebelum menyentuh koneksi")
	}
	big := Attachment{Name: "video.mp4", MIME: "video/mp4", Data: make([]byte, MaxMediaBytes+1)}
	if _, err := big.prepare(); err == nil {
		t.Fatal("berkas melebihi batas seharusnya ditolak")
	} else if !strings.Contains(err.Error(), "batas") {
		t.Fatalf("pesan error tidak menyebut batas: %q", err.Error())
	}

	info, err := (Attachment{Name: "../../etc/passwd", MIME: "image/jpeg", Data: jpegBytes}).prepare()
	if err != nil {
		t.Fatalf("berkas sah ditolak: %v", err)
	}
	if strings.ContainsAny(info.Name, `/\`) {
		t.Fatalf("nama pengirim masih mengandung pemisah path: %q", info.Name)
	}
	if info.MIME != "image/jpeg" || info.Size != int64(len(jpegBytes)) {
		t.Fatalf("meta berkas salah: %+v", info)
	}
}

// newMediaManager builds a Manager backed by a throwaway database, with no
// WhatsApp session at all: every network path fails closed.
func newMediaManager(t *testing.T) (*Manager, *store.DB, string, *store.Device) {
	t.Helper()
	dir := t.TempDir()
	dsn := "file:" + filepath.Join(dir, "test.db") + "?_pragma=busy_timeout(5000)&_pragma=foreign_keys(1)"
	db, err := store.Open(dsn, time.UTC)
	if err != nil {
		t.Fatalf("store.Open: %v", err)
	}
	t.Cleanup(func() { _ = db.Close() })

	dev := &store.Device{Name: "Uji", Status: store.DeviceConnected}
	if err := db.CreateDevice(context.Background(), dev); err != nil {
		t.Fatalf("CreateDevice: %v", err)
	}
	media := filepath.Join(dir, "media")
	m := New(Options{
		DB:       db,
		Log:      slog.New(slog.NewTextHandler(io.Discard, nil)),
		MediaDir: media,
	})
	return m, db, media, dev
}

// imageEvent fakes an inbound picture of the announced size.
func imageEvent(waID string, length uint64) *events.Message {
	chat, _ := types.ParseJID("628111222333@s.whatsapp.net")
	return &events.Message{
		Info: types.MessageInfo{
			ID:        waID,
			Timestamp: time.Now(),
			MessageSource: types.MessageSource{
				Chat:   chat,
				Sender: chat,
			},
			PushName: "Budi",
		},
		Message: &waE2E.Message{ImageMessage: &waE2E.ImageMessage{
			Caption:       proto.String("ini fotonya"),
			Mimetype:      proto.String("image/jpeg"),
			DirectPath:    proto.String(testDirectPath),
			FileLength:    proto.Uint64(length),
			MediaKey:      testMediaKey,
			FileSHA256:    bytes.Repeat([]byte{0x5a}, 32),
			FileEncSHA256: bytes.Repeat([]byte{0x3c}, 32),
		}},
	}
}

// metaFile reads the "file" object back off a stored row.
func metaFile(t *testing.T, raw json.RawMessage) map[string]any {
	t.Helper()
	if len(raw) == 0 {
		t.Fatal("meta pesan kosong, lampiran tidak tercatat")
	}
	var probe map[string]any
	if err := json.Unmarshal(raw, &probe); err != nil {
		t.Fatalf("meta bukan objek JSON: %v", err)
	}
	file, ok := probe["file"].(map[string]any)
	if !ok {
		t.Fatalf("meta tidak punya objek file: %v", probe)
	}
	return file
}

// TestOversizedInboundMediaStillSavesMessage is the promise the inbox depends
// on: a file we refuse to download never costs the message itself.
func TestOversizedInboundMediaStillSavesMessage(t *testing.T) {
	m, db, media, dev := newMediaManager(t)
	ctx := context.Background()

	m.onMessageEvent(dev.ID, imageEvent("BIG1", MaxMediaBytes+1))
	m.wg.Wait() // the attachment is fetched in the background

	chats, err := db.ListChats(ctx, store.ChatFilter{Limit: 10})
	if err != nil || len(chats) != 1 {
		t.Fatalf("percakapan tidak dibuat: %v (%d)", err, len(chats))
	}
	msgs, err := db.ListMessages(ctx, chats[0].ID, 10, 0)
	if err != nil || len(msgs) != 1 {
		t.Fatalf("pesan tidak tersimpan: %v (%d)", err, len(msgs))
	}
	msg := msgs[0]
	if msg.Body != "ini fotonya" || msg.MediaType != "image" {
		t.Fatalf("baris pesan hilang isinya: %+v", msg)
	}
	if msg.MediaPath != "" {
		t.Fatalf("media_path harus kosong untuk berkas yang dilewati, dapat %q", msg.MediaPath)
	}
	file := metaFile(t, msg.Meta)
	if file["too_large"] != true {
		t.Fatalf("meta.file tidak menandai berkas terlalu besar: %v", file)
	}
	if size, _ := file["size"].(float64); int64(size) != MaxMediaBytes+1 {
		t.Fatalf("meta.file.size = %v, mau %d", file["size"], MaxMediaBytes+1)
	}
	if entries, err := os.ReadDir(media); err == nil && len(entries) > 0 {
		t.Fatalf("berkas yang dilewati tetap ditulis ke disk: %v", entries)
	}
}

// TestFailedInboundDownloadStillSavesMessage covers the other half: a device
// that cannot download (here: no session at all) keeps the message and queues
// the attachment instead of writing it off.
func TestFailedInboundDownloadStillSavesMessage(t *testing.T) {
	m, db, _, dev := newMediaManager(t)
	ctx := context.Background()

	m.onMessageEvent(dev.ID, imageEvent("SMALL1", 1024))
	m.wg.Wait()

	chats, _ := db.ListChats(ctx, store.ChatFilter{Limit: 10})
	if len(chats) != 1 {
		t.Fatalf("percakapan tidak dibuat: %d", len(chats))
	}
	msgs, _ := db.ListMessages(ctx, chats[0].ID, 10, 0)
	if len(msgs) != 1 {
		t.Fatalf("pesan tidak tersimpan: %d", len(msgs))
	}
	if msgs[0].MediaType != "image" || msgs[0].MediaPath != "" {
		t.Fatalf("baris pesan salah: %+v", msgs[0])
	}
	// No session at all is the "device is offline" case, which is retried.
	if file := metaFile(t, msgs[0].Meta); file["state"] != fileStateRetrying {
		t.Fatalf("meta.file tidak menandai antrean ulang: %v", file)
	}
	if _, err := db.MediaRetryByMessage(ctx, msgs[0].ID); err != nil {
		t.Fatalf("lampiran tidak masuk antrean: %v", err)
	}
}

// TestInboundMediaOfRecognisesEveryMarkedType keeps extractText and the
// downloader in step: a payload that gets a media_type must be downloadable.
func TestInboundMediaOfRecognisesEveryMarkedType(t *testing.T) {
	cases := map[string]*waE2E.Message{
		"image":    {ImageMessage: &waE2E.ImageMessage{Mimetype: proto.String("image/jpeg")}},
		"video":    {VideoMessage: &waE2E.VideoMessage{Mimetype: proto.String("video/mp4")}},
		"ptv":      {PtvMessage: &waE2E.VideoMessage{Mimetype: proto.String("video/mp4")}},
		"document": {DocumentMessage: &waE2E.DocumentMessage{FileName: proto.String("a.pdf")}},
		"audio":    {AudioMessage: &waE2E.AudioMessage{Mimetype: proto.String("audio/ogg")}},
		"sticker":  {StickerMessage: &waE2E.StickerMessage{Mimetype: proto.String("image/webp")}},
	}
	for name, msg := range cases {
		if _, ok := inboundMediaOf(msg); !ok {
			t.Errorf("%s: lampiran tidak dikenali", name)
		}
		if _, mediaType := extractText(msg); mediaType == "" {
			t.Errorf("%s: extractText tidak menandai media", name)
		}
	}
	for name, msg := range map[string]*waE2E.Message{
		"teks":   {Conversation: proto.String("halo")},
		"lokasi": {LocationMessage: &waE2E.LocationMessage{DegreesLatitude: proto.Float64(-6.2)}},
	} {
		if _, ok := inboundMediaOf(msg); ok {
			t.Errorf("%s: seharusnya tidak punya lampiran", name)
		}
	}
}

// -------------------------------------------------------- unduh ulang -----

// testDirectPath and testMediaKey are the two secrets an inbound attachment
// carries. They are recognisable on purpose: one test greps the JSON the
// dashboard receives for both of them.
const testDirectPath = "/v/t62.7118-24/contoh-rahasia"

var testMediaKey = bytes.Repeat([]byte{0xa5}, 32)

// fastMediaRetries shrinks the in-goroutine backoff so a test that exercises
// the quick retries finishes in milliseconds instead of seconds.
func fastMediaRetries(t *testing.T) {
	t.Helper()
	quick := mediaQuickBackoff
	mediaQuickBackoff = time.Millisecond
	t.Cleanup(func() { mediaQuickBackoff = quick })
}

// onlyMessage returns the single stored message, failing if the row vanished.
// Every retry test calls it: whatever happens to the attachment, the message
// itself must survive.
func onlyMessage(t *testing.T, db *store.DB) *store.Message {
	t.Helper()
	ctx := context.Background()
	chats, err := db.ListChats(ctx, store.ChatFilter{Limit: 10})
	if err != nil || len(chats) != 1 {
		t.Fatalf("percakapan tidak dibuat: %v (%d)", err, len(chats))
	}
	msgs, err := db.ListMessages(ctx, chats[0].ID, 10, 0)
	if err != nil || len(msgs) != 1 {
		t.Fatalf("pesan tidak tersimpan: %v (%d)", err, len(msgs))
	}
	if msgs[0].Body != "ini fotonya" || msgs[0].MediaType != "image" {
		t.Fatalf("baris pesan kehilangan isinya: %+v", msgs[0])
	}
	return msgs[0]
}

// dueNow pulls the queue entry forward so a sweep picks it up immediately.
func dueNow(t *testing.T, db *store.DB, messageID int64) *store.MediaRetry {
	t.Helper()
	rec, err := db.MediaRetryByMessage(context.Background(), messageID)
	if err != nil {
		t.Fatalf("antrean lampiran tidak ada: %v", err)
	}
	rec.NextAttemptAt = time.Now().Add(-time.Minute)
	if err := db.SaveMediaRetry(context.Background(), rec); err != nil {
		t.Fatalf("SaveMediaRetry: %v", err)
	}
	return rec
}

// TestInboundMediaSucceedsOnRetry is the bug this feature exists for: one
// failed transfer used to lose the picture for good.
func TestInboundMediaSucceedsOnRetry(t *testing.T) {
	m, db, media, dev := newMediaManager(t)
	fastMediaRetries(t)

	var calls atomic.Int32
	m.downloadFn = func(ctx context.Context, deviceID string, part whatsmeow.DownloadableMessage) ([]byte, error) {
		if calls.Add(1) == 1 {
			return nil, errors.New("read tcp: connection reset by peer")
		}
		return jpegBytes, nil
	}

	m.onMessageEvent(dev.ID, imageEvent("RETRY1", uint64(len(jpegBytes))))
	m.wg.Wait()

	if got := calls.Load(); got != 2 {
		t.Fatalf("unduhan dicoba %d kali, mau 2", got)
	}
	msg := onlyMessage(t, db)
	if msg.MediaPath == "" {
		t.Fatal("media_path kosong padahal percobaan kedua berhasil")
	}
	full, err := MediaFilePath(media, msg.MediaPath)
	if err != nil {
		t.Fatalf("MediaFilePath: %v", err)
	}
	onDisk, err := os.ReadFile(full)
	if err != nil {
		t.Fatalf("berkas tidak tertulis: %v", err)
	}
	if !bytes.Equal(onDisk, jpegBytes) {
		t.Fatalf("isi berkas tidak sama dengan yang diunduh (%d byte)", len(onDisk))
	}
	file := metaFile(t, msg.Meta)
	if file["state"] != nil || file["failed"] != nil {
		t.Fatalf("meta.file masih menandai kegagalan setelah berhasil: %v", file)
	}
	if _, err := db.MediaRetryByMessage(context.Background(), msg.ID); !errors.Is(err, store.ErrNotFound) {
		t.Fatalf("kunci unduhan tidak dihapus setelah berkas tersimpan: %v", err)
	}
}

// TestDisconnectedDeviceIsRetriedAfterItReturns covers the reconnect case and
// the restart at once: the first manager only queues the job, and a second one
// built over the same database — a fresh process — finishes it from the stored
// direct path and keys alone.
func TestDisconnectedDeviceIsRetriedAfterItReturns(t *testing.T) {
	m, db, media, dev := newMediaManager(t)
	fastMediaRetries(t)

	var calls atomic.Int32
	m.downloadFn = func(ctx context.Context, deviceID string, part whatsmeow.DownloadableMessage) ([]byte, error) {
		calls.Add(1)
		return nil, fmt.Errorf("%s: %w", deviceID, ErrNotConnected)
	}
	m.onMessageEvent(dev.ID, imageEvent("OFFLINE1", uint64(len(jpegBytes))))
	m.wg.Wait()

	// A device that is merely reconnecting deserves a wait, not an immediate
	// second attempt that would fail in exactly the same way.
	if got := calls.Load(); got != 1 {
		t.Fatalf("perangkat mati dicoba %d kali tanpa jeda, mau 1", got)
	}
	msg := onlyMessage(t, db)
	if file := metaFile(t, msg.Meta); file["state"] != fileStateRetrying || file["failed"] != nil {
		t.Fatalf("lampiran ditandai gagal padahal cuma menunggu perangkat: %v", file)
	}
	rec := dueNow(t, db, msg.ID)
	if rec.Waits != 1 || rec.Attempts != 0 {
		t.Fatalf("perangkat mati seharusnya tidak memakai jatah percobaan: waits=%d attempts=%d", rec.Waits, rec.Attempts)
	}

	// Restart: a brand new manager, nothing in memory, same database.
	restarted := New(Options{DB: db, Log: m.log, MediaDir: media})
	var got whatsmeow.DownloadableMessage
	restarted.downloadFn = func(ctx context.Context, deviceID string, part whatsmeow.DownloadableMessage) ([]byte, error) {
		got = part
		return jpegBytes, nil
	}
	restarted.sweepMediaOnce()

	if _, ok := got.(*waE2E.ImageMessage); !ok {
		t.Fatalf("lampiran dibangun ulang sebagai %T, bukan ImageMessage", got)
	}
	if got.GetDirectPath() != testDirectPath || !bytes.Equal(got.GetMediaKey(), testMediaKey) {
		t.Fatalf("bahan unduhan tidak utuh setelah restart: path=%q key=%d byte", got.GetDirectPath(), len(got.GetMediaKey()))
	}
	after := onlyMessage(t, db)
	if after.MediaPath == "" {
		t.Fatal("media_path masih kosong setelah perangkat kembali")
	}
	if file := metaFile(t, after.Meta); file["state"] != nil {
		t.Fatalf("meta.file masih menandai antrean: %v", file)
	}
}

// TestPermanentlyGoneMediaIsNotRetried: whatsmeow answers 404 when WhatsApp no
// longer has the file. Trying again cannot help, so it must not happen.
func TestPermanentlyGoneMediaIsNotRetried(t *testing.T) {
	m, db, _, dev := newMediaManager(t)
	fastMediaRetries(t)

	var calls atomic.Int32
	m.downloadFn = func(ctx context.Context, deviceID string, part whatsmeow.DownloadableMessage) ([]byte, error) {
		calls.Add(1)
		return nil, fmt.Errorf("unduh lampiran: %w", whatsmeow.ErrMediaDownloadFailedWith404)
	}
	m.onMessageEvent(dev.ID, imageEvent("GONE1", uint64(len(jpegBytes))))
	m.wg.Wait()

	if got := calls.Load(); got != 1 {
		t.Fatalf("lampiran yang sudah hilang dicoba %d kali, mau 1", got)
	}
	msg := onlyMessage(t, db)
	file := metaFile(t, msg.Meta)
	if file["state"] != fileStateGone {
		t.Fatalf("meta.file tidak menandai lampiran hilang permanen: %v", file)
	}
	// The old flag keeps its meaning for anything reading the previous shape.
	if file["failed"] != true {
		t.Fatalf("penanda lama failed hilang: %v", file)
	}
	if _, err := db.MediaRetryByMessage(context.Background(), msg.ID); !errors.Is(err, store.ErrNotFound) {
		t.Fatalf("lampiran yang hilang permanen tetap mengantre: %v", err)
	}
	m.sweepMediaOnce()
	if got := calls.Load(); got != 1 {
		t.Fatalf("sapuan antrean mencoba lagi lampiran yang hilang: %d", got)
	}
}

// TestMediaRetriesAreBounded: a file that fails forever must stop costing
// network, and must end up honestly marked instead of stuck on "retrying".
func TestMediaRetriesAreBounded(t *testing.T) {
	m, db, _, dev := newMediaManager(t)
	fastMediaRetries(t)

	var calls atomic.Int32
	m.downloadFn = func(ctx context.Context, deviceID string, part whatsmeow.DownloadableMessage) ([]byte, error) {
		calls.Add(1)
		return nil, errors.New("unexpected EOF")
	}
	m.onMessageEvent(dev.ID, imageEvent("BOUND1", uint64(len(jpegBytes))))
	m.wg.Wait()

	if got := calls.Load(); int(got) != mediaQuickAttempts {
		t.Fatalf("percobaan cepat berjalan %d kali, mau %d", got, mediaQuickAttempts)
	}
	msg := onlyMessage(t, db)

	// Keep sweeping far longer than the budget allows; the queue has to run
	// out on its own.
	for i := 0; i < 3*mediaMaxAttempts; i++ {
		rec, err := db.MediaRetryByMessage(context.Background(), msg.ID)
		if errors.Is(err, store.ErrNotFound) {
			break
		}
		if err != nil {
			t.Fatalf("MediaRetryByMessage: %v", err)
		}
		rec.NextAttemptAt = time.Now().Add(-time.Minute)
		if err := db.SaveMediaRetry(context.Background(), rec); err != nil {
			t.Fatalf("SaveMediaRetry: %v", err)
		}
		m.sweepMediaOnce()
	}
	if got := int(calls.Load()); got != mediaMaxAttempts {
		t.Fatalf("unduhan dicoba %d kali, batasnya %d", got, mediaMaxAttempts)
	}
	if _, err := db.MediaRetryByMessage(context.Background(), msg.ID); !errors.Is(err, store.ErrNotFound) {
		t.Fatalf("antrean tidak dibersihkan setelah menyerah: %v", err)
	}
	final := onlyMessage(t, db)
	file := metaFile(t, final.Meta)
	if file["state"] != fileStateFailed || file["failed"] != true {
		t.Fatalf("meta.file tidak menandai kegagalan akhir: %v", file)
	}
}

// TestMediaKeysNeverReachTheBrowser guards the one rule the retry queue had to
// respect: meta travels to the dashboard with every message, so the direct
// path and the media key may not be in it.
func TestMediaKeysNeverReachTheBrowser(t *testing.T) {
	m, db, _, dev := newMediaManager(t)
	fastMediaRetries(t)

	m.downloadFn = func(ctx context.Context, deviceID string, part whatsmeow.DownloadableMessage) ([]byte, error) {
		return nil, fmt.Errorf("%s: %w", deviceID, ErrNotConnected)
	}
	m.onMessageEvent(dev.ID, imageEvent("SECRET1", uint64(len(jpegBytes))))
	m.wg.Wait()

	msg := onlyMessage(t, db)
	payload, err := json.Marshal(msg)
	if err != nil {
		t.Fatalf("Marshal pesan: %v", err)
	}
	for _, secret := range []string{
		testDirectPath,
		base64.StdEncoding.EncodeToString(testMediaKey),
		base64.RawURLEncoding.EncodeToString(testMediaKey),
		hex.EncodeToString(testMediaKey),
		"direct_path", "media_key", "file_enc_sha256",
	} {
		if strings.Contains(string(payload), secret) {
			t.Fatalf("JSON pesan membocorkan %q: %s", secret, payload)
		}
	}
	// It is in the queue, which is exactly where it belongs.
	rec, err := db.MediaRetryByMessage(context.Background(), msg.ID)
	if err != nil {
		t.Fatalf("MediaRetryByMessage: %v", err)
	}
	if rec.DirectPath != testDirectPath || !bytes.Equal(rec.MediaKey, testMediaKey) {
		t.Fatalf("antrean tidak menyimpan bahan unduhan: %+v", rec)
	}
}

// TestPendingAttachmentIsVisibleImmediately: the row is saved before the
// download starts, so the first render has to say the file is on its way
// rather than look like one that was never stored.
func TestPendingAttachmentIsVisibleImmediately(t *testing.T) {
	m, db, _, dev := newMediaManager(t)
	m.downloadFn = func(ctx context.Context, deviceID string, part whatsmeow.DownloadableMessage) ([]byte, error) {
		// Hold the transfer so the row can be inspected mid-flight.
		<-ctx.Done()
		return nil, ctx.Err()
	}
	m.onMessageEvent(dev.ID, imageEvent("PENDING1", uint64(len(jpegBytes))))

	msg := onlyMessage(t, db)
	if file := metaFile(t, msg.Meta); file["state"] != fileStatePending {
		t.Fatalf("baris pesan tidak menandai unduhan berjalan: %v", file)
	}
	// Shutting down must leave the job queued, not marked as failed.
	m.Stop()
	after := onlyMessage(t, db)
	file := metaFile(t, after.Meta)
	if file["state"] != fileStateRetrying || file["failed"] != nil {
		t.Fatalf("penghentian layanan menandai lampiran gagal: %v", file)
	}
	if _, err := db.MediaRetryByMessage(context.Background(), after.ID); err != nil {
		t.Fatalf("lampiran hilang dari antrean saat shutdown: %v", err)
	}
}

// TestOutgoingFileSaysSoWhenItCannotBeStored: the message is delivered either
// way, but the dashboard must not show an empty bubble with no explanation.
func TestOutgoingFileSaysSoWhenItCannotBeStored(t *testing.T) {
	m, _, media, _ := newMediaManager(t)
	// A regular file where the media directory should be: every write fails.
	if err := os.WriteFile(media, []byte("bukan direktori"), 0o600); err != nil {
		t.Fatalf("WriteFile: %v", err)
	}
	info := fileMeta{Name: "tagihan.pdf", MIME: "application/pdf", Size: 3}
	if stored := m.keepOutgoingFile(Attachment{Data: []byte("abc")}, &info, "document"); stored != "" {
		t.Fatalf("media_path terisi padahal penulisan gagal: %q", stored)
	}
	if info.State != fileStateUnsaved {
		t.Fatalf("meta.file tidak menandai salinan yang gagal disimpan: %+v", info)
	}
}

// An attachment that arrives in the instant between Stop() raising its flag
// and the download goroutine being scheduled used to be dropped on the floor:
// fetchMedia returned before queueMedia ran, so nothing recorded the job and
// the sweep on the next boot had no idea it existed. Every deploy is such an
// instant.
func TestAttachmentArrivingDuringShutdownIsStillQueued(t *testing.T) {
	m, db, _, dev := newMediaManager(t)
	m.downloadFn = func(ctx context.Context, deviceID string, part whatsmeow.DownloadableMessage) ([]byte, error) {
		t.Error("no transfer should be attempted while shutting down")
		return nil, context.Canceled
	}
	// The race, made deterministic: the manager is already stopping when the
	// event is handled.
	m.stopped.Store(true)

	m.onMessageEvent(dev.ID, imageEvent("SHUTDOWN1", uint64(len(jpegBytes))))
	m.wg.Wait()

	msg := onlyMessage(t, db)
	if _, err := db.MediaRetryByMessage(context.Background(), msg.ID); err != nil {
		t.Fatalf("the attachment was never queued, so no restart can recover it: %v", err)
	}
	file := metaFile(t, msg.Meta)
	if file["failed"] != nil {
		t.Errorf("an interrupted download was recorded as a failure: %v", file)
	}
	if file["state"] != fileStateRetrying && file["state"] != fileStatePending {
		t.Errorf("row state = %v, want it to say the file is still coming", file["state"])
	}
}

// ------------------------------------------------------ bingkai video -----

// videoEvent fakes an inbound video of the announced size, carrying the still
// frame WhatsApp puts inside the message payload itself.
func videoEvent(waID string, length uint64, thumb []byte) *events.Message {
	ev := imageEvent(waID, length)
	ev.Message = &waE2E.Message{VideoMessage: &waE2E.VideoMessage{
		Caption:       proto.String("ini videonya"),
		Mimetype:      proto.String("video/mp4"),
		DirectPath:    proto.String(testDirectPath),
		FileLength:    proto.Uint64(length),
		MediaKey:      testMediaKey,
		FileSHA256:    bytes.Repeat([]byte{0x5a}, 32),
		FileEncSHA256: bytes.Repeat([]byte{0x3c}, 32),
		JPEGThumbnail: thumb,
	}}
	return ev
}

// onlyVideoMessage is onlyMessage for a videoEvent row.
func onlyVideoMessage(t *testing.T, db *store.DB) *store.Message {
	t.Helper()
	ctx := context.Background()
	chats, err := db.ListChats(ctx, store.ChatFilter{Limit: 10})
	if err != nil || len(chats) != 1 {
		t.Fatalf("percakapan tidak dibuat: %v (%d)", err, len(chats))
	}
	msgs, err := db.ListMessages(ctx, chats[0].ID, 10, 0)
	if err != nil || len(msgs) != 1 {
		t.Fatalf("pesan tidak tersimpan: %v (%d)", err, len(msgs))
	}
	if msgs[0].Body != "ini videonya" || msgs[0].MediaType != "video" {
		t.Fatalf("baris pesan kehilangan isinya: %+v", msgs[0])
	}
	return msgs[0]
}

// storedThumb reads meta.file.thumb and the bytes it points at.
func storedThumb(t *testing.T, media string, msg *store.Message) []byte {
	t.Helper()
	rel, _ := metaFile(t, msg.Meta)["thumb"].(string)
	if rel == "" {
		t.Fatalf("meta.file tidak mencatat bingkai video: %v", metaFile(t, msg.Meta))
	}
	full, err := MediaFilePath(media, rel)
	if err != nil {
		t.Fatalf("thumb %q ditolak: %v", rel, err)
	}
	raw, err := os.ReadFile(full)
	if err != nil {
		t.Fatalf("bingkai video tidak tertulis: %v", err)
	}
	return raw
}

// TestVideoThumbnailSurvivesARefusedVideo is the whole point of writing the
// frame first: a video too large to download is exactly the video somebody
// still wants described, and that one frame is the only picture of it that
// will ever exist here.
func TestVideoThumbnailSurvivesARefusedVideo(t *testing.T) {
	m, db, media, dev := newMediaManager(t)

	m.onMessageEvent(dev.ID, videoEvent("VID1", MaxMediaBytes+1, jpegBytes))
	m.wg.Wait()

	msg := onlyVideoMessage(t, db)
	if msg.MediaPath != "" {
		t.Fatalf("media_path terisi untuk video yang ditolak: %q", msg.MediaPath)
	}
	file := metaFile(t, msg.Meta)
	if file["too_large"] != true {
		t.Fatalf("meta.file tidak menandai video terlalu besar: %v", file)
	}
	if got := storedThumb(t, media, msg); !bytes.Equal(got, jpegBytes) {
		t.Fatalf("bingkai video berubah di disk: %d bita", len(got))
	}
}

// TestVideoThumbnailSurvivesAFailedDownload guards the other way the frame
// could be lost: every attempt rebuilds meta.file from the queue row, which
// never held the thumbnail, so a failure must not erase it.
func TestVideoThumbnailSurvivesAFailedDownload(t *testing.T) {
	m, db, media, dev := newMediaManager(t)

	// No session at all: the transfer fails and the job goes back on the queue.
	m.onMessageEvent(dev.ID, videoEvent("VID2", uint64(len(jpegBytes)), jpegBytes))
	m.wg.Wait()

	msg := onlyVideoMessage(t, db)
	if file := metaFile(t, msg.Meta); file["state"] != fileStateRetrying {
		t.Fatalf("meta.file tidak menandai antrean ulang: %v", file)
	}
	if got := storedThumb(t, media, msg); !bytes.Equal(got, jpegBytes) {
		t.Fatalf("bingkai video hilang setelah unduhan gagal: %d bita", len(got))
	}
}

// TestThumbnailIsOnlyKeptWhenItIsAPicture: the field is called JPEGThumbnail
// but it is still sender-supplied, and it is the one blob that reaches the disk
// without ever being announced or downloaded.
func TestThumbnailIsOnlyKeptWhenItIsAPicture(t *testing.T) {
	cases := map[string][]byte{
		"bukan gambar":    []byte("<?php system($_GET['c']); ?>"),
		"terlalu besar":   append(append([]byte{}, jpegBytes...), make([]byte, maxThumbBytes)...),
		"tanpa thumbnail": nil,
	}
	for name, thumb := range cases {
		t.Run(name, func(t *testing.T) {
			m, db, media, dev := newMediaManager(t)

			m.onMessageEvent(dev.ID, videoEvent("VID3", MaxMediaBytes+1, thumb))
			m.wg.Wait()

			// The message itself is never the casualty of a bad thumbnail.
			msg := onlyVideoMessage(t, db)
			if file := metaFile(t, msg.Meta); file["thumb"] != nil {
				t.Fatalf("meta.file mencatat bingkai yang tidak disimpan: %v", file)
			}
			if entries, err := os.ReadDir(media); err == nil && len(entries) > 0 {
				t.Fatalf("ada berkas yang tetap ditulis ke disk: %v", entries)
			}
		})
	}
}

// TestImageMessageHasNoThumbnail: pictures already work, and a second copy of
// every photo on disk would be pure cost.
func TestImageMessageHasNoThumbnail(t *testing.T) {
	m, db, _, dev := newMediaManager(t)

	m.onMessageEvent(dev.ID, imageEvent("IMG1", MaxMediaBytes+1))
	m.wg.Wait()

	if file := metaFile(t, onlyMessage(t, db).Meta); file["thumb"] != nil {
		t.Fatalf("lampiran gambar ikut menulis bingkai: %v", file)
	}
}
