package bot

import (
	"bytes"
	"context"
	"encoding/json"
	"image"
	"image/color"
	"image/jpeg"
	"math/rand"
	"os"
	"path/filepath"
	"strings"
	"testing"
	"time"

	"github.com/ragil/myasistant/internal/store"
)

// visionFixture is toolFixture plus a media directory the engine may read.
func visionFixture(t *testing.T, model *stubModel) (*Engine, *fakeSender, *store.Device, *store.Chat, string) {
	t.Helper()
	eng, sender, dev, chat := toolFixture(t, model, nil)
	dir := t.TempDir()
	eng.SetMediaDir(dir)
	return eng, sender, dev, chat, dir
}

// writePhoto drops a real JPEG in the media directory and returns the stored
// path, the way wa records it on the row.
func writePhoto(t *testing.T, dir, name string, w, h int) string {
	t.Helper()
	img := image.NewRGBA(image.Rect(0, 0, w, h))
	rnd := rand.New(rand.NewSource(7))
	for y := 0; y < h; y++ {
		for x := 0; x < w; x++ {
			n := uint8(rnd.Intn(40))
			img.SetRGBA(x, y, color.RGBA{R: uint8(x) ^ n, G: uint8(y) ^ n, B: 0x80, A: 0xff})
		}
	}
	var buf bytes.Buffer
	if err := jpeg.Encode(&buf, img, &jpeg.Options{Quality: 90}); err != nil {
		t.Fatalf("encode fixture: %v", err)
	}
	rel := filepath.Join("2026", "10", name)
	full := filepath.Join(dir, rel)
	if err := os.MkdirAll(filepath.Dir(full), 0o755); err != nil {
		t.Fatalf("mkdir: %v", err)
	}
	if err := os.WriteFile(full, buf.Bytes(), 0o644); err != nil {
		t.Fatalf("write fixture: %v", err)
	}
	return filepath.ToSlash(rel)
}

// photoMessage is an inbound message that carries a stored picture.
func photoMessage(chat *store.Chat, dev *store.Device, id, body, stored string) *store.Message {
	m := incoming(chat, dev, id, body)
	m.MediaType = "image"
	m.MediaPath = stored
	m.Meta = json.RawMessage(`{"file":{"name":"foto.jpg","mime":"image/jpeg","size":2048}}`)
	return m
}

// contentParts returns the content of the last message of a recorded request,
// as either a string or the multi-part array.
func lastContent(t *testing.T, body map[string]any) any {
	t.Helper()
	msgs, _ := body["messages"].([]any)
	if len(msgs) == 0 {
		t.Fatal("request carried no messages")
	}
	last, _ := msgs[len(msgs)-1].(map[string]any)
	return last["content"]
}

func systemContent(t *testing.T, body map[string]any) string {
	t.Helper()
	msgs, _ := body["messages"].([]any)
	if len(msgs) == 0 {
		t.Fatal("request carried no messages")
	}
	first, _ := msgs[0].(map[string]any)
	s, _ := first["content"].(string)
	return s
}

// imageURLs pulls every data: URL out of a content value.
func imageURLs(content any) []string {
	parts, ok := content.([]any)
	if !ok {
		return nil
	}
	var out []string
	for _, p := range parts {
		m, _ := p.(map[string]any)
		if m["type"] != "image_url" {
			continue
		}
		u, _ := m["image_url"].(map[string]any)
		s, _ := u["url"].(string)
		out = append(out, s)
	}
	return out
}

// requestHasImage reports whether anything in the whole request looks like a
// picture, wherever it was put.
func requestHasImage(t *testing.T, body map[string]any) bool {
	t.Helper()
	raw, err := json.Marshal(body)
	if err != nil {
		t.Fatalf("marshal recorded body: %v", err)
	}
	return bytes.Contains(raw, []byte("data:image"))
}

func TestVisionAnswersPhotoWithoutCaption(t *testing.T) {
	model := &stubModel{script: func(int, map[string]any) string { return textReply("Itu modem Anda, lampunya merah.") }}
	eng, sender, dev, chat, dir := visionFixture(t, model)
	stored := writePhoto(t, dir, "tanpa-caption.jpg", 1600, 1200)

	eng.HandleIncoming(context.Background(), dev, chat, photoMessage(chat, dev, "V1", "", stored))

	if sender.count() != 1 {
		t.Fatalf("a photo without a caption got %d replies, want 1", sender.count())
	}
	text, source := sender.last()
	if source != store.SourceAI || !strings.Contains(text, "modem") {
		t.Fatalf("reply = %q (%s)", text, source)
	}

	body := model.body(0)
	urls := imageURLs(lastContent(t, body))
	if len(urls) != 1 {
		t.Fatalf("request carried %d pictures, want 1", len(urls))
	}
	if !strings.HasPrefix(urls[0], "data:image/jpeg;base64,") {
		t.Errorf("picture was not sent as a data URL: %.40q", urls[0])
	}
	// The caption-less turn still carries words, so the model is told a human
	// turn happened — and so the same turn still makes sense if the pictures
	// have to be stripped off for a retry.
	parts, _ := lastContent(t, body).([]any)
	if len(parts) != 2 {
		t.Fatalf("content parts = %d, want the stand-in text plus the picture", len(parts))
	}
	if first, _ := parts[0].(map[string]any); first["text"] != visionNoCaption {
		t.Errorf("first part = %#v, want %q", first, visionNoCaption)
	}
	if sys := systemContent(t, body); !strings.Contains(sys, "JANGAN menebak nomor seri") {
		t.Errorf("the vision rules never reached the system prompt:\n%s", sys)
	}
}

func TestVisionSendsCaptionAndPicture(t *testing.T) {
	model := &stubModel{script: func(int, map[string]any) string { return textReply("Baik, saya lihat modemnya.") }}
	eng, sender, dev, chat, dir := visionFixture(t, model)
	stored := writePhoto(t, dir, "modem.jpg", 1200, 900)

	eng.HandleIncoming(context.Background(), dev, chat, photoMessage(chat, dev, "V2", "ini modem saya", stored))

	if sender.count() != 1 {
		t.Fatalf("replies = %d, want 1", sender.count())
	}
	parts, ok := lastContent(t, model.body(0)).([]any)
	if !ok || len(parts) != 2 {
		t.Fatalf("content = %#v, want a two-part array", lastContent(t, model.body(0)))
	}
	first, _ := parts[0].(map[string]any)
	if first["type"] != "text" || !strings.Contains(first["text"].(string), "ini modem saya") {
		t.Errorf("first part = %#v, want the caption", first)
	}
	if len(imageURLs(parts)) != 1 {
		t.Errorf("the picture is missing from the turn")
	}
}

func TestVisionSkipsFileItCannotDecode(t *testing.T) {
	model := &stubModel{script: func(int, map[string]any) string { return textReply("Boleh dijelaskan kendalanya?") }}
	eng, sender, dev, chat, dir := visionFixture(t, model)
	rel := filepath.Join("2026", "10", "rusak.jpg")
	if err := os.MkdirAll(filepath.Dir(filepath.Join(dir, rel)), 0o755); err != nil {
		t.Fatalf("mkdir: %v", err)
	}
	if err := os.WriteFile(filepath.Join(dir, rel), []byte("ini bukan gambar sama sekali"), 0o644); err != nil {
		t.Fatalf("write: %v", err)
	}

	eng.HandleIncoming(context.Background(), dev, chat,
		photoMessage(chat, dev, "V3", "tolong cek ini", filepath.ToSlash(rel)))

	if sender.count() != 1 {
		t.Fatalf("an undecodable picture killed the reply: %d sent", sender.count())
	}
	body := model.body(0)
	if requestHasImage(t, body) {
		t.Error("a file that could not be decoded must never be sent raw")
	}
	if _, ok := lastContent(t, body).(string); !ok {
		t.Errorf("content = %#v, want the plain string form", lastContent(t, body))
	}
	if sys := systemContent(t, body); strings.Contains(sys, "JANGAN menebak nomor seri") {
		t.Error("the model was told it can see a picture that was never sent")
	}
}

func TestVisionUnstoredPhotoGetsAnExplanation(t *testing.T) {
	// Every shape of "there is no file, and none is coming in time".
	cases := map[string]string{
		"too large": `{"file":{"name":"foto.jpg","mime":"image/jpeg","size":40000000,"too_large":true}}`,
		"failed":    `{"file":{"name":"foto.jpg","mime":"image/jpeg","size":2048,"failed":true}}`,
		"gone":      `{"file":{"name":"foto.jpg","mime":"image/jpeg","size":2048,"state":"gone"}}`,
		"unsaved":   `{"file":{"name":"foto.jpg","mime":"image/jpeg","size":2048,"state":"unsaved"}}`,
	}
	for name, meta := range cases {
		t.Run(name, func(t *testing.T) {
			model := &stubModel{script: func(int, map[string]any) string { return textReply("tidak boleh dipanggil") }}
			eng, sender, dev, chat, _ := visionFixture(t, model)
			msg := photoMessage(chat, dev, "V4", "", "")
			msg.Meta = json.RawMessage(meta)

			start := time.Now()
			eng.HandleIncoming(context.Background(), dev, chat, msg)

			if sender.count() != 1 {
				t.Fatalf("replies = %d, want the fixed explanation", sender.count())
			}
			if text, _ := sender.last(); text != visionUnavailableReply {
				t.Errorf("reply = %q, want the fixed explanation", text)
			}
			if model.rounds() != 0 {
				t.Errorf("the model was asked about a picture nobody has: %d rounds", model.rounds())
			}
			if elapsed := time.Since(start); elapsed > visionWait/2 {
				t.Errorf("waited %s for an attachment that is never coming", elapsed)
			}
		})
	}
}

func TestVisionOffNeverSendsAPicture(t *testing.T) {
	model := &stubModel{script: func(int, map[string]any) string { return textReply("Baik kak.") }}
	eng, sender, dev, chat, dir := visionFixture(t, model)
	if err := eng.db.SetSetting(context.Background(), "ai.vision", "false"); err != nil {
		t.Fatalf("setting: %v", err)
	}
	stored := writePhoto(t, dir, "mati.jpg", 800, 600)

	// With a caption the text is still answered, without the picture.
	eng.HandleIncoming(context.Background(), dev, chat, photoMessage(chat, dev, "V5", "ini kenapa ya", stored))
	if sender.count() != 1 {
		t.Fatalf("replies = %d, want 1", sender.count())
	}
	if requestHasImage(t, model.body(0)) {
		t.Fatal("a picture left the building with vision switched off")
	}

	// Without one the pipeline is as silent as it was before vision existed.
	eng.HandleIncoming(context.Background(), dev, chat, photoMessage(chat, dev, "V6", "", stored))
	if sender.count() != 1 {
		t.Fatalf("a caption-less photo answered with vision off: %d replies", sender.count())
	}
	if model.rounds() != 1 {
		t.Fatalf("model rounds = %d, want 1", model.rounds())
	}
}

func TestVisionRetriesWithoutImagesWhenProviderRefuses(t *testing.T) {
	model := &stubModel{
		status: func(round int, _ map[string]any) int {
			if round == 1 {
				return 400
			}
			return 200
		},
		script: func(round int, _ map[string]any) string {
			if round == 1 {
				return `{"error":{"message":"this model does not support image input"}}`
			}
			return textReply("Maaf, boleh dijelaskan kendalanya lewat teks?")
		},
	}
	eng, sender, dev, chat, dir := visionFixture(t, model)
	stored := writePhoto(t, dir, "buta.jpg", 1000, 800)

	eng.HandleIncoming(context.Background(), dev, chat, photoMessage(chat, dev, "V7", "ini kenapa?", stored))

	if model.rounds() != 2 {
		t.Fatalf("model rounds = %d, want the picture-free retry", model.rounds())
	}
	if !requestHasImage(t, model.body(0)) {
		t.Error("the first attempt should have carried the picture")
	}
	if requestHasImage(t, model.body(1)) {
		t.Error("the retry still carried the picture")
	}
	if sys := systemContent(t, model.body(1)); strings.Contains(sys, "JANGAN menebak nomor seri") {
		t.Error("the retry still promises the model it can see")
	}
	if sender.count() != 1 {
		t.Fatalf("replies = %d; the customer got nothing out of the retry", sender.count())
	}
	if text, _ := sender.last(); !strings.Contains(text, "teks") {
		t.Errorf("reply = %q", text)
	}
}

func TestVisionDoesNotRetryOnAuthFailure(t *testing.T) {
	model := &stubModel{
		status: func(int, map[string]any) int { return 401 },
		script: func(int, map[string]any) string { return `{"error":"bad key"}` },
	}
	eng, sender, dev, chat, dir := visionFixture(t, model)
	stored := writePhoto(t, dir, "auth.jpg", 600, 400)

	eng.HandleIncoming(context.Background(), dev, chat, photoMessage(chat, dev, "V8", "ini kenapa?", stored))

	if model.rounds() != 1 {
		t.Fatalf("model rounds = %d; a rejected key is not an image problem", model.rounds())
	}
	if sender.count() != 0 {
		t.Fatalf("replies = %d, want none", sender.count())
	}
}

// saveMsg puts a row in the chat history the way wa would.
func saveMsg(t *testing.T, eng *Engine, chat *store.Chat, dev *store.Device, m *store.Message, ts time.Time) *store.Message {
	t.Helper()
	m.Timestamp = ts
	if err := eng.db.SaveMessage(context.Background(), m); err != nil {
		t.Fatalf("save message: %v", err)
	}
	return m
}

func TestVisionRecallsThePhotoAShortFollowUpIsAbout(t *testing.T) {
	model := &stubModel{script: func(int, map[string]any) string { return textReply("Lampu LOS-nya merah.") }}
	eng, sender, dev, chat, dir := visionFixture(t, model)
	stored := writePhoto(t, dir, "sebelumnya.jpg", 900, 700)

	now := time.Now()
	saveMsg(t, eng, chat, dev, photoMessage(chat, dev, "H1", "", stored), now.Add(-2*time.Minute))
	bot := incoming(chat, dev, "H2", "Fotonya sudah saya terima, ada keluhan apa?")
	bot.FromMe = true
	saveMsg(t, eng, chat, dev, bot, now.Add(-90*time.Second))

	follow := incoming(chat, dev, "H3", "ini kenapa?")
	follow.Timestamp = now
	saveMsg(t, eng, chat, dev, follow, now)
	eng.HandleIncoming(context.Background(), dev, chat, follow)

	if sender.count() != 1 {
		t.Fatalf("replies = %d, want 1", sender.count())
	}
	if !requestHasImage(t, model.body(0)) {
		t.Fatal("the photo the follow-up is about was not attached")
	}
	if n := len(imageURLs(lastContent(t, model.body(0)))); n != 1 {
		t.Fatalf("attached %d pictures, want exactly 1", n)
	}
}

func TestVisionDoesNotRecallForAnUnrelatedQuestion(t *testing.T) {
	model := &stubModel{script: func(int, map[string]any) string { return textReply("Tagihan Anda Rp150.000.") }}
	eng, sender, dev, chat, dir := visionFixture(t, model)
	stored := writePhoto(t, dir, "lama.jpg", 900, 700)

	now := time.Now()
	saveMsg(t, eng, chat, dev, photoMessage(chat, dev, "U1", "", stored), now.Add(-2*time.Minute))

	ask := incoming(chat, dev, "U2", "berapa tagihan bulan ini kak?")
	ask.Timestamp = now
	saveMsg(t, eng, chat, dev, ask, now)
	eng.HandleIncoming(context.Background(), dev, chat, ask)

	if sender.count() != 1 {
		t.Fatalf("replies = %d, want 1", sender.count())
	}
	if requestHasImage(t, model.body(0)) {
		t.Fatal("an old photo rode along with a question that is not about it")
	}
}

func TestVisionDoesNotRecallAnOldPhoto(t *testing.T) {
	model := &stubModel{script: func(int, map[string]any) string { return textReply("Boleh kirim ulang fotonya?") }}
	eng, sender, dev, chat, dir := visionFixture(t, model)
	stored := writePhoto(t, dir, "kemarin.jpg", 900, 700)

	now := time.Now()
	saveMsg(t, eng, chat, dev, photoMessage(chat, dev, "O1", "", stored), now.Add(-2*time.Hour))

	ask := incoming(chat, dev, "O2", "fotonya gimana?")
	ask.Timestamp = now
	saveMsg(t, eng, chat, dev, ask, now)
	eng.HandleIncoming(context.Background(), dev, chat, ask)

	if sender.count() != 1 {
		t.Fatalf("replies = %d, want 1", sender.count())
	}
	if requestHasImage(t, model.body(0)) {
		t.Fatal("a two-hour-old photo is no longer what a follow-up is about")
	}
}

// wa saves the row and starts the download in a goroutine at the same moment
// the reply pipeline starts, so a photo nearly always reaches HandleIncoming
// with media_path still empty. The engine has to wait for it.
func TestVisionWaitsForTheDownloadToLand(t *testing.T) {
	model := &stubModel{script: func(int, map[string]any) string { return textReply("Lampu merah ya kak.") }}
	eng, sender, dev, chat, dir := visionFixture(t, model)
	stored := writePhoto(t, dir, "menyusul.jpg", 800, 600)

	msg := photoMessage(chat, dev, "W1", "", "")
	// What wa writes with the row itself while its download goroutine runs.
	msg.Meta = json.RawMessage(`{"file":{"name":"foto.jpg","mime":"image/jpeg","size":2048,"state":"pending"}}`)
	saveMsg(t, eng, chat, dev, msg, time.Now())

	done := make(chan struct{})
	go func() {
		defer close(done)
		time.Sleep(300 * time.Millisecond)
		meta := json.RawMessage(`{"file":{"name":"foto.jpg","mime":"image/jpeg","size":2048}}`)
		if err := eng.db.UpdateMessageMedia(context.Background(), msg.ID, stored, meta); err != nil {
			t.Errorf("update media: %v", err)
		}
	}()

	eng.HandleIncoming(context.Background(), dev, chat, msg)
	<-done

	if sender.count() != 1 {
		t.Fatalf("replies = %d, want 1", sender.count())
	}
	if !requestHasImage(t, model.body(0)) {
		t.Fatal("the pipeline gave up before the download finished")
	}
}

// wa answers a transport blip with quick retries seconds apart, so "retrying"
// means the picture is probably still on its way. Treating it as a verdict made
// the bot apologise for a photo that landed two seconds later.
func TestVisionWaitsThroughARetryingDownload(t *testing.T) {
	model := &stubModel{script: func(int, map[string]any) string { return textReply("Lampu merah ya kak.") }}
	eng, sender, dev, chat, dir := visionFixture(t, model)
	stored := writePhoto(t, dir, "percobaan-kedua.jpg", 800, 600)

	msg := photoMessage(chat, dev, "R1", "", "")
	// The first attempt has already failed; wa has another one queued.
	msg.Meta = json.RawMessage(`{"file":{"name":"foto.jpg","mime":"image/jpeg","size":2048,"state":"retrying","attempts":1}}`)
	saveMsg(t, eng, chat, dev, msg, time.Now())

	done := make(chan struct{})
	go func() {
		defer close(done)
		time.Sleep(300 * time.Millisecond)
		meta := json.RawMessage(`{"file":{"name":"foto.jpg","mime":"image/jpeg","size":2048}}`)
		if err := eng.db.UpdateMessageMedia(context.Background(), msg.ID, stored, meta); err != nil {
			t.Errorf("update media: %v", err)
		}
	}()

	eng.HandleIncoming(context.Background(), dev, chat, msg)
	<-done

	if sender.count() != 1 {
		t.Fatalf("replies = %d, want 1", sender.count())
	}
	if text, _ := sender.last(); text == visionUnavailableReply {
		t.Fatal("the bot gave up on a retrying download instead of waiting for it")
	}
	if !requestHasImage(t, model.body(0)) {
		t.Fatal("the retried picture never reached the model")
	}
}

func TestVisionIgnoresAPathOutsideTheMediaDirectory(t *testing.T) {
	model := &stubModel{script: func(int, map[string]any) string { return textReply("Baik kak.") }}
	eng, sender, dev, chat, dir := visionFixture(t, model)
	outside := filepath.Join(filepath.Dir(dir), "rahasia.jpg")
	if err := os.WriteFile(outside, []byte("x"), 0o644); err != nil {
		t.Fatalf("write: %v", err)
	}

	eng.HandleIncoming(context.Background(), dev, chat,
		photoMessage(chat, dev, "P1", "lihat ini", "../rahasia.jpg"))

	if sender.count() != 1 {
		t.Fatalf("replies = %d, want 1", sender.count())
	}
	if requestHasImage(t, model.body(0)) {
		t.Fatal("a path outside the media directory was read and sent")
	}
}

// ------------------------------------------------------- bingkai video -----

// videoMessage is an inbound video. media_path is the clip, which the model can
// never be shown; meta.file.thumb is the one still frame wa saved beside it.
// They are separate on purpose: the frame is written before the download, so
// every combination below really happens.
func videoMessage(chat *store.Chat, dev *store.Device, id, body, thumb, state string) *store.Message {
	m := incoming(chat, dev, id, body)
	m.MediaType = "video"
	file := map[string]any{"mime": "video/mp4", "size": 2048}
	if thumb != "" {
		file["thumb"] = thumb
	}
	switch state {
	case "too_large":
		file["too_large"], file["state"] = true, "too_large"
	case "":
	default:
		file["state"] = state
	}
	raw, err := json.Marshal(map[string]any{"file": file})
	if err != nil {
		panic(err)
	}
	m.Meta = json.RawMessage(raw)
	return m
}

// TestVisionLooksAtTheFrameOfAVideo: a clip sent without a word used to be
// silence, because an empty body with no picture is not a turn.
func TestVisionLooksAtTheFrameOfAVideo(t *testing.T) {
	model := &stubModel{script: func(int, map[string]any) string { return textReply("Di frame itu lampu LOS merah.") }}
	eng, sender, dev, chat, dir := visionFixture(t, model)
	thumb := writePhoto(t, dir, "frame-video.jpg", 640, 360)

	start := time.Now()
	eng.HandleIncoming(context.Background(), dev, chat,
		videoMessage(chat, dev, "VV1", "", thumb, "pending"))

	if sender.count() != 1 {
		t.Fatalf("a video without a caption got %d replies, want 1", sender.count())
	}
	// The clip is still downloading, but the frame has been readable since
	// before the transfer started: waiting for the rest of a 30 MB video would
	// buy nothing and cost the customer the whole wait.
	if elapsed := time.Since(start); elapsed > visionWait/2 {
		t.Errorf("waited %s for a clip whose frame was already on disk", elapsed)
	}
	body := model.body(0)
	urls := imageURLs(lastContent(t, body))
	if len(urls) != 1 {
		t.Fatalf("request carried %d pictures, want the one stored frame", len(urls))
	}
	if !strings.HasPrefix(urls[0], "data:image/jpeg;base64,") {
		t.Errorf("the frame was not sent as a picture: %.40q", urls[0])
	}
	// The model must be told it is holding one still frame, or it will happily
	// describe a clip it has never seen.
	sys := systemContent(t, body)
	if !strings.Contains(sys, "satu gambar diam") {
		t.Errorf("the model was not told it is seeing a single frame:\n%s", sys)
	}
	parts, _ := lastContent(t, body).([]any)
	if len(parts) != 2 {
		t.Fatalf("content parts = %d, want the stand-in text plus the frame", len(parts))
	}
	if first, _ := parts[0].(map[string]any); first["text"] != visionNoCaption {
		t.Errorf("first part = %#v, want %q", first, visionNoCaption)
	}
}

// TestVisionSeesTheFrameOfAVideoItNeverDownloaded is the case that pays for
// the whole feature: a 40 MB clip is refused on size, and the frame beside it
// is still a complete answer.
func TestVisionSeesTheFrameOfAVideoItNeverDownloaded(t *testing.T) {
	model := &stubModel{script: func(int, map[string]any) string { return textReply("Kelihatannya kabel LAN-nya lepas.") }}
	eng, sender, dev, chat, dir := visionFixture(t, model)
	thumb := writePhoto(t, dir, "frame-besar.jpg", 480, 270)

	msg := videoMessage(chat, dev, "VV2", "ini kenapa ya", thumb, "too_large")
	start := time.Now()
	eng.HandleIncoming(context.Background(), dev, chat, msg)

	if sender.count() != 1 {
		t.Fatalf("replies = %d, want 1", sender.count())
	}
	if text, _ := sender.last(); text == visionUnavailableReply {
		t.Fatal("the bot apologised for a video whose frame it had all along")
	}
	if !requestHasImage(t, model.body(0)) {
		t.Fatal("the stored frame of a refused video never reached the model")
	}
	// Nothing is coming for this row, so nothing may be waited for either.
	if elapsed := time.Since(start); elapsed > visionWait/2 {
		t.Errorf("waited %s for a video that was never going to be downloaded", elapsed)
	}
}

// TestVisionVideoWithoutAFrameHasNothingToLookAt: WhatsApp nearly always ships
// a thumbnail, but a clip that arrives without one must degrade to "no
// picture" — never to an invented description and never to an error.
func TestVisionVideoWithoutAFrameHasNothingToLookAt(t *testing.T) {
	t.Run("dengan teks", func(t *testing.T) {
		model := &stubModel{script: func(int, map[string]any) string { return textReply("Boleh dijelaskan kendalanya?") }}
		eng, sender, dev, chat, _ := visionFixture(t, model)

		eng.HandleIncoming(context.Background(), dev, chat,
			videoMessage(chat, dev, "VV3", "tolong cek videonya", "", "too_large"))

		if sender.count() != 1 {
			t.Fatalf("a frameless video killed the reply: %d sent", sender.count())
		}
		body := model.body(0)
		if requestHasImage(t, body) {
			t.Error("a picture appeared out of nowhere for a video with no frame")
		}
		if sys := systemContent(t, body); strings.Contains(sys, "satu gambar diam") {
			t.Error("the model was promised a frame that does not exist")
		}
	})

	t.Run("tanpa teks", func(t *testing.T) {
		model := &stubModel{script: func(int, map[string]any) string { return textReply("tidak boleh dipanggil") }}
		eng, sender, dev, chat, _ := visionFixture(t, model)

		eng.HandleIncoming(context.Background(), dev, chat,
			videoMessage(chat, dev, "VV4", "", "", "failed"))

		// No words and no picture: there is nothing to reason about, so the
		// fixed sentence answers instead of the model.
		if sender.count() != 1 {
			t.Fatalf("replies = %d, want the fixed explanation", sender.count())
		}
		if text, _ := sender.last(); text != visionUnavailableReply {
			t.Errorf("reply = %q, want the fixed explanation", text)
		}
		if model.rounds() != 0 {
			t.Errorf("the model was asked about a video nobody can see: %d rounds", model.rounds())
		}
	})
}

// TestVisionOffNeverSendsAVideoFrame: ai.vision governs the frame exactly as
// it governs a photo, down to the silence a caption-less attachment gets.
func TestVisionOffNeverSendsAVideoFrame(t *testing.T) {
	model := &stubModel{script: func(int, map[string]any) string { return textReply("Baik kak.") }}
	eng, sender, dev, chat, dir := visionFixture(t, model)
	if err := eng.db.SetSetting(context.Background(), "ai.vision", "false"); err != nil {
		t.Fatalf("setting: %v", err)
	}
	thumb := writePhoto(t, dir, "frame-mati.jpg", 480, 270)

	eng.HandleIncoming(context.Background(), dev, chat, videoMessage(chat, dev, "VV5", "ini kenapa ya", thumb, ""))
	if sender.count() != 1 {
		t.Fatalf("replies = %d, want 1", sender.count())
	}
	if requestHasImage(t, model.body(0)) {
		t.Fatal("a video frame left the building with vision switched off")
	}

	eng.HandleIncoming(context.Background(), dev, chat, videoMessage(chat, dev, "VV6", "", thumb, ""))
	if sender.count() != 1 {
		t.Fatalf("a caption-less video answered with vision off: %d replies", sender.count())
	}
}

// TestVisionRecallsTheFrameOfAVideo: "vidionya kenapa?" points at the clip
// above it exactly the way "fotonya kenapa?" points at a photo.
func TestVisionRecallsTheFrameOfAVideo(t *testing.T) {
	model := &stubModel{script: func(int, map[string]any) string { return textReply("Di frame itu ONU-nya mati.") }}
	eng, sender, dev, chat, dir := visionFixture(t, model)
	thumb := writePhoto(t, dir, "frame-sebelumnya.jpg", 640, 360)

	now := time.Now()
	saveMsg(t, eng, chat, dev, videoMessage(chat, dev, "VR1", "", thumb, ""), now.Add(-2*time.Minute))

	follow := incoming(chat, dev, "VR2", "vidionya kenapa?")
	follow.Timestamp = now
	saveMsg(t, eng, chat, dev, follow, now)
	eng.HandleIncoming(context.Background(), dev, chat, follow)

	if sender.count() != 1 {
		t.Fatalf("replies = %d, want 1", sender.count())
	}
	if n := len(imageURLs(lastContent(t, model.body(0)))); n != 1 {
		t.Fatalf("attached %d pictures, want the frame the follow-up is about", n)
	}
}

// The video rule is conditional for a reason: stated on every turn it would
// make the bot hedge about clips it was never sent, and a photograph is the
// common case.
func TestVideoRuleOnlyAppearsForAVideo(t *testing.T) {
	model := &stubModel{script: func(int, map[string]any) string { return textReply("Lampu LOS-nya merah.") }}
	eng, _, dev, chat, dir := visionFixture(t, model)
	photo := writePhoto(t, dir, "foto-modem.jpg", 320, 240)

	eng.HandleIncoming(context.Background(), dev, chat, photoMessage(chat, dev, "PV1", "ini kenapa", photo))
	sys := systemContent(t, model.body(0))
	if !strings.Contains(sys, "melampirkan gambar") {
		t.Fatalf("the picture prompt is missing for a photo:\n%s", sys)
	}
	if strings.Contains(sys, "sebenarnya VIDEO") || strings.Contains(sys, "satu gambar diam") {
		t.Errorf("a plain photo was described to the model as a video frame:\n%s", sys)
	}

	// The same fixture, a video: now the rule has to be there.
	thumb := writePhoto(t, dir, "frame.jpg", 320, 240)
	eng.HandleIncoming(context.Background(), dev, chat, videoMessage(chat, dev, "PV2", "ini kenapa", thumb, ""))
	sysVideo := systemContent(t, model.body(1))
	if !strings.Contains(sysVideo, "satu gambar diam") {
		t.Errorf("the frame rule is missing for a video:\n%s", sysVideo)
	}
}
