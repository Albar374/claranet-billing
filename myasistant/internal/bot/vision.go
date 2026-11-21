package bot

import (
	"context"
	"encoding/json"
	"os"
	"regexp"
	"strings"
	"time"

	"github.com/ragil/myasistant/internal/ai"
	"github.com/ragil/myasistant/internal/store"
	"github.com/ragil/myasistant/internal/wa"
)

const (
	// maxVisionImages is the hard ceiling on the pictures one request may
	// carry. Images are the most expensive thing in a prompt by an order of
	// magnitude, and a reply that needs three of them needs a human.
	maxVisionImages = 2

	// maxVisionSourceBytes is the largest file read off disk for a picture.
	// wa stores attachments up to 32 MiB; a photo that big is a scan or a
	// panorama, and decoding it to send a 1024 px thumbnail is not worth the
	// memory spike inside the reply path.
	maxVisionSourceBytes = 16 << 20

	// visionRecallWindow is how old the previous photo may be before "ini
	// kenapa?" stops being about it.
	visionRecallWindow = 10 * time.Minute

	// visionRecallScan is how far back the recall looks. Far enough to step
	// over the bot's own answer, short enough that it cannot wander into a
	// different topic.
	visionRecallScan = 4

	// visionWait is how long the pipeline waits for the attachment to land on
	// disk. wa downloads it in a goroutine started at the same instant as this
	// one, so a photo nearly always reaches us with media_path still empty.
	visionWait = 8 * time.Second

	// visionPollEvery is the gap between two re-reads of the row while waiting.
	visionPollEvery = 200 * time.Millisecond
)

// visionPrompt is appended to the system prompt whenever pictures travel with
// the request. It is the same shape as toolGuardPrompt: tell the model what it
// is holding, then fence off the ways it could invent an answer.
const visionPrompt = `Pelanggan melampirkan gambar pada pesan ini dan kamu bisa melihatnya. Aturan wajib:
- Jelaskan atau tanggapi apa yang benar-benar terlihat di gambar, pakai kalimat biasa bahasa Indonesia yang ringkas.
- JANGAN menebak nomor seri, kode, angka, atau tulisan yang tidak terbaca jelas. Kalau tidak terbaca, katakan apa adanya dan minta foto ulang yang lebih dekat atau lebih terang.
- JANGAN mengaku melihat sesuatu yang tidak ada di gambar. Kalau gambarnya buram atau tidak nyambung dengan pertanyaan, bilang terus terang.
- Kalau gambar saja belum cukup untuk menyimpulkan masalah, tanyakan satu hal yang paling perlu.
- Tanggapi HANYA gambar yang berhubungan dengan layanan: perangkat, kabel, lampu modem, ONU, struk, tagihan, atau tangkapan layar gangguan. Gambar di luar itu jangan dibahas, dijelaskan, atau dinilai — tolak dengan satu kalimat sopan lalu tawarkan bantuan seputar layanan.`

// visionVideoPrompt is added only when the picture in front of the model was
// lifted out of a video. Stated unconditionally it would make the bot hedge
// about video on every ordinary photo; left out entirely, a model handed one
// frame of a clip answers as though it had watched the clip.
const visionVideoPrompt = `Yang dikirim pelanggan sebenarnya VIDEO, dan yang sampai ke kamu hanya satu gambar diam (satu frame) dari video itu. Aturan wajib:
- Jangan mengaku sudah menonton videonya. Jangan menjelaskan gerakan, urutan kejadian, durasi, atau suara — kamu tidak punya itu.
- Boleh menanggapi apa yang terlihat pada frame itu seperti foto biasa.
- Kalau satu frame belum cukup untuk menyimpulkan, tanyakan apa yang terjadi di videonya, atau minta foto bagian yang dimaksud.`

// visionNoCaption stands in for the text of a picture sent without one. The
// model still needs to be told a turn happened, and this sentence survives the
// text-only retry as a sensible prompt in its own right.
//
// It says "gambar" rather than "foto" because the picture may be the still
// frame of a video, and attachVision cannot tell the two apart.
const visionNoCaption = "Pelanggan mengirim gambar tanpa teks apa pun."

// visionUnavailableReply answers a photo that never reached the disk. The
// alternative is silence, which reads as a broken bot to someone who just sent
// a picture and is watching for the reply; this at least tells them what to do
// next. It is a fixed sentence, not an AI turn: there is nothing to reason
// about, and a model asked about a picture it cannot see will invent one.
// It says "lampirannya" because the same sentence now answers a video whose
// frame never made it to disk, and promising to look at a "foto" nobody sent
// reads as a bot that did not notice what arrived.
const visionUnavailableReply = "Maaf, lampirannya tidak sampai ke sistem kami jadi belum bisa saya lihat. " +
	"Boleh dikirim ulang dalam ukuran lebih kecil atau difoto bagian yang bermasalah, " +
	"atau ceritakan singkat kendalanya lewat teks?"

// visionRecallRe matches a message that points at something already on screen
// rather than carrying its own subject: one that opens with "ini"/"itu", or
// one that names the picture.
//
// "ini" and "itu" are only accepted at the very start, because in the middle
// of a sentence they are ordinary Indonesian glue — "berapa tagihan bulan ini"
// is about a bill, not about the photo above it.
// The video spellings are there because a clip now has a frame worth
// recalling, and "vidio" is how most customers actually type it.
var visionRecallRe = regexp.MustCompile(`(?i)(^\s*(ini|itu)\W)|((^|\W)(gambar|gambarnya|foto|fotonya|fotoku|video|videonya|vidio|vidionya|screenshot|tangkapan layar|lampiran)(\W|$))|((^|\s)ss(\W|$))`)

// visionRecallMaxRunes keeps the recall to short follow-ups. A long message
// carries its own subject, so an old photo is no longer "plainly" what it is
// about.
const visionRecallMaxRunes = 120

// SetMediaDir tells the engine where wa stores attachments, so the reply
// pipeline can read the pictures a customer sent. Without it vision is simply
// off: there is nothing to read.
func (e *Engine) SetMediaDir(dir string) {
	e.mediaMu.Lock()
	defer e.mediaMu.Unlock()
	e.mediaDir = strings.TrimSpace(dir)
}

func (e *Engine) mediaRoot() string {
	e.mediaMu.RLock()
	defer e.mediaMu.RUnlock()
	return e.mediaDir
}

// visionEnabled reports whether pictures may be sent to the model. It follows
// ai.enabled: the setting defaults to on and only the exact string "false"
// turns it off.
func (e *Engine) visionEnabled(ctx context.Context) bool {
	if e.mediaRoot() == "" {
		return false
	}
	return e.db.GetSetting(ctx, "ai.vision", "true") != "false"
}

// mediaViewTypes are the attachment kinds that can put a picture in front of
// the model. Video is one of them even though no video is ever sent to the
// provider: WhatsApp ships a still frame inside the message and wa stores it,
// and that frame is the only view of a clip this binary can produce — there is
// no decoder here and deliberately no ffmpeg.
var mediaViewTypes = map[string]bool{
	"image": true,
	"video": true,
}

// isImageAttachment reports whether the row claims something the model could
// look at, whether or not the bytes ever arrived.
//
// It answers the one question its callers ask — "is this attachment worth a
// turn even with no caption?" — so widening it to video is what lets a clip
// sent without a word be answered at all. The check stays as cheap as it was:
// a column lookup, no file touched.
func isImageAttachment(m *store.Message) bool {
	return m != nil && mediaViewTypes[m.MediaType]
}

// metaFile is the half of store.Message.Meta that describes an attachment. Only
// the fields the reply pipeline reasons about are modelled; the rest of the
// column is none of this package's business.
type metaFile struct {
	File struct {
		Name     string `json:"name"`
		MIME     string `json:"mime"`
		Size     int64  `json:"size"`
		Thumb    string `json:"thumb"`
		TooLarge bool   `json:"too_large"`
		Failed   bool   `json:"failed"`
		State    string `json:"state"`
	} `json:"file"`
}

// visionFile reads the attachment description off a row. A column that is
// missing, empty or unparsable is simply an empty answer: a reply is never
// failed over meta, and every caller here treats "nothing" as "no picture".
func visionFile(m *store.Message) metaFile {
	var meta metaFile
	if m == nil || len(m.Meta) == 0 {
		return meta
	}
	if err := json.Unmarshal(m.Meta, &meta); err != nil {
		return metaFile{}
	}
	return meta
}

// visionSource picks the stored file the model may be shown for this message:
// the attachment itself for a photo, the stored still frame for a video. The
// video file is never a candidate — the chat API takes pictures, and handing it
// 20 MB of MP4 would fail the whole request.
func visionSource(m *store.Message) (string, bool) {
	if m == nil {
		return "", false
	}
	switch m.MediaType {
	case "image":
		return m.MediaPath, m.MediaPath != ""
	case "video":
		thumb := strings.TrimSpace(visionFile(m).File.Thumb)
		return thumb, thumb != ""
	}
	return "", false
}

// These are the two values of meta.file.state that mean the bytes may still
// arrive. wa owns the vocabulary; this package only needs to tell "still
// coming" from "no file, and none coming soon".
//
// "retrying" belongs here even though it reads like a failure: wa answers a
// transport blip with quick attempts seconds apart, so a download that just
// failed its first try usually lands well inside the wait below. Treating it
// as settled made the bot give up on a picture that arrived two seconds later.
const (
	metaStatePending  = "pending"
	metaStateRetrying = "retrying"
)

// mediaSettled reports whether wa has finished with this attachment, either by
// storing it or by giving up.
func mediaSettled(m *store.Message) bool {
	if m == nil {
		return true
	}
	if m.MediaPath != "" {
		return true
	}
	f := visionFile(m).File
	if f.Failed || f.TooLarge {
		return true
	}
	switch f.State {
	case metaStatePending, metaStateRetrying:
		return false
	case "":
		// No state at all: a row written before states existed, where the
		// "file" object appears only once the download goroutine has had its
		// say. Anything in it means that already happened.
		return f.Size > 0 || f.MIME != "" || f.Name != ""
	default:
		// gone, unsaved, failed …: there is no file and none is coming.
		return true
	}
}

// visionReady reports whether there is nothing left to wait for: either the
// picture is on disk or wa has finished with the attachment.
//
// It is not the same question as mediaSettled, and the difference is a video:
// wa writes the still frame before it starts the transfer, so waiting for the
// clip to land would add the download of a 30 MB file to a reply whose picture
// has been readable for a second already.
func visionReady(m *store.Message) bool {
	if _, ok := visionSource(m); ok {
		return true
	}
	return mediaSettled(m)
}

// awaitMedia re-reads the row until there is a picture to look at or the
// attachment has settled, or the wait runs out. It returns the freshest copy it
// managed to load, never nil.
func (e *Engine) awaitMedia(ctx context.Context, msg *store.Message) *store.Message {
	if msg == nil || msg.ID == 0 || visionReady(msg) {
		return msg
	}
	deadline := time.Now().Add(visionWait)
	for {
		select {
		case <-ctx.Done():
			return msg
		case <-time.After(visionPollEvery):
		}
		if fresh, err := e.db.MessageByID(ctx, msg.ID); err == nil && fresh != nil {
			msg = fresh
			if visionReady(fresh) {
				return fresh
			}
		}
		if time.Now().After(deadline) {
			e.log.Warn("bot: lampiran gambar belum selesai diunduh, dibalas tanpa gambar",
				"message", msg.ID, "wait", visionWait)
			return msg
		}
	}
}

// visionSet is the picture material for one reply.
type visionSet struct {
	images []ai.Image
	// unavailable is set when the message announced a picture that cannot be
	// looked at — the download failed, the file was refused as too large, or
	// the format is one we cannot decode.
	unavailable bool
	// fromVideo records that what the model is being shown is a still frame
	// lifted out of a clip rather than a photograph.
	//
	// It is tracked because the model cannot tell: it receives an ordinary
	// JPEG either way, and a frame that happens to catch a modem mid-blink
	// invites a confident answer about something the customer filmed moving.
	// The prompt only warns about that when it is actually true, so a plain
	// photo is not answered with hedging about video.
	fromVideo bool
}

func (v visionSet) any() bool { return len(v.images) > 0 }

// collectVision gathers the pictures for this turn: the ones on the message
// being answered, and nothing else — except for one short follow-up case,
// where the customer sent a photo and then asked about it in words.
func (e *Engine) collectVision(ctx context.Context, chat *store.Chat, msg *store.Message) visionSet {
	var out visionSet
	if !e.visionEnabled(ctx) || msg == nil {
		return out
	}

	if isImageAttachment(msg) {
		fresh := e.awaitMedia(ctx, msg)
		img, ok := e.loadVision(fresh)
		if !ok {
			out.unavailable = true
			return out
		}
		out.images = append(out.images, img)
		out.fromVideo = msg.MediaType == "video"
		return out
	}

	if img, ok := e.recalledImage(ctx, chat, msg); ok {
		e.log.Debug("bot: foto sebelumnya dilampirkan untuk pertanyaan lanjutan",
			"chat", chat.ID, "payload_bytes", img.PayloadBytes())
		out.images = append(out.images, img)
	}
	return out
}

// recalledImage finds the photo a short follow-up is plainly about.
//
// Every condition has to hold: this message carries no picture of its own, its
// text is short and points at something ("ini kenapa?", "fotonya gimana?"),
// and the previous message from the same customer — skipping the bot's own
// replies — is a stored picture from the last few minutes. Anything looser and
// an old photo would ride along with messages that have nothing to do with it,
// at full price.
func (e *Engine) recalledImage(ctx context.Context, chat *store.Chat, msg *store.Message) (ai.Image, bool) {
	body := strings.TrimSpace(msg.Body)
	if body == "" || len([]rune(body)) > visionRecallMaxRunes || !visionRecallRe.MatchString(body) {
		return ai.Image{}, false
	}
	rows, err := e.db.RecentContext(ctx, chat.ID, visionRecallScan)
	if err != nil {
		e.log.Warn("bot: recall context", "err", err)
		return ai.Image{}, false
	}
	for i := len(rows) - 1; i >= 0; i-- {
		prev := rows[i]
		if prev == nil || sameMessage(prev, msg) || prev.FromMe {
			continue
		}
		// The newest message the customer sent before this one decides. If it
		// has no picture on disk, there is nothing being pointed at.
		if _, ok := visionSource(prev); !ok {
			return ai.Image{}, false
		}
		if msg.Timestamp.Sub(prev.Timestamp) > visionRecallWindow {
			return ai.Image{}, false
		}
		img, ok := e.loadVision(prev)
		return img, ok
	}
	return ai.Image{}, false
}

// sameMessage reports whether a history row is the message being answered.
func sameMessage(a, b *store.Message) bool {
	if a.ID != 0 && a.ID == b.ID {
		return true
	}
	return a.WAMessageID != "" && a.WAMessageID == b.WAMessageID
}

// loadVision reads the one picture this message can offer: the photo itself,
// or the stored still frame of a video.
func (e *Engine) loadVision(msg *store.Message) (ai.Image, bool) {
	stored, ok := visionSource(msg)
	if !ok {
		return ai.Image{}, false
	}
	return e.loadImage(msg, stored)
}

// loadImage reads one stored file and shrinks it for the wire. Every failure is
// a skip: a reply without the picture beats no reply at all.
//
// The path is passed in rather than read off the row, because for a video the
// file to read is not the attachment: it is the frame beside it.
func (e *Engine) loadImage(msg *store.Message, stored string) (ai.Image, bool) {
	if msg == nil || stored == "" {
		return ai.Image{}, false
	}
	root := e.mediaRoot()
	if root == "" {
		return ai.Image{}, false
	}
	path, err := wa.MediaFilePath(root, stored)
	if err != nil {
		e.log.Warn("bot: lampiran gambar ditolak", "message", msg.ID, "err", err)
		return ai.Image{}, false
	}
	info, err := os.Stat(path)
	if err != nil || info.IsDir() {
		e.log.Warn("bot: lampiran gambar tidak terbaca", "message", msg.ID, "err", err)
		return ai.Image{}, false
	}
	if info.Size() > maxVisionSourceBytes {
		e.log.Info("bot: lampiran gambar terlalu besar untuk dikirim ke AI",
			"message", msg.ID, "bytes", info.Size(), "limit", maxVisionSourceBytes)
		return ai.Image{}, false
	}
	raw, err := os.ReadFile(path)
	if err != nil {
		e.log.Warn("bot: lampiran gambar gagal dibaca", "message", msg.ID, "err", err)
		return ai.Image{}, false
	}
	img, err := ai.EncodeImage(raw)
	if err != nil {
		// Never the bytes, only the sizes: the picture is a customer's.
		e.log.Warn("bot: gambar dilewati", "message", msg.ID, "bytes", len(raw), "err", err)
		return ai.Image{}, false
	}
	e.log.Debug("bot: gambar disiapkan untuk AI",
		"message", msg.ID, "source_bytes", len(raw), "payload_bytes", img.PayloadBytes())
	return img, true
}

// attachVision hangs the pictures on the turn the model is answering.
//
// With a caption that is the last user turn, which history() has just built
// from this very message. Without one there is no such turn — appendMsg drops
// an empty body — so the photo gets a turn of its own.
func attachVision(msgs []ai.Message, imgs []ai.Image, caption string) []ai.Message {
	if len(imgs) == 0 {
		return msgs
	}
	if len(imgs) > maxVisionImages {
		imgs = imgs[:maxVisionImages]
	}
	text := strings.TrimSpace(caption)
	if text != "" {
		for i := len(msgs) - 1; i >= 0; i-- {
			if msgs[i].Role == "user" {
				msgs[i] = msgs[i].WithImages(imgs...)
				return msgs
			}
		}
	} else {
		text = visionNoCaption
	}
	return append(msgs, ai.TextMessage("user", text).WithImages(imgs...))
}

// visionErrHints are the words a provider uses when it is the pictures it
// objects to.
var visionErrHints = []string{
	"image", "vision", "multimodal", "modality", "image_url",
	"content must be a string", "invalid content type", "gambar",
}

// visionRejected reports whether an AI error is worth retrying without the
// pictures.
//
// The hints catch a provider that says so. The bare status codes catch the
// gateways that do not: a 400, 415 or 422 means the request itself was
// unacceptable, and when the only unusual thing in it is a picture, a model
// that cannot see is by far the likeliest reason. 401, 403 and 429 are
// deliberately absent — those fail the same way without images, and retrying
// them only makes the customer wait twice.
func visionRejected(err error) bool {
	if err == nil {
		return false
	}
	s := strings.ToLower(err.Error())
	for _, hint := range visionErrHints {
		if strings.Contains(s, hint) {
			return true
		}
	}
	return strings.Contains(s, "http 400") ||
		strings.Contains(s, "http 415") ||
		strings.Contains(s, "http 422")
}
