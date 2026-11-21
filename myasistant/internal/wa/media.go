package wa

import (
	"context"
	"crypto/rand"
	"encoding/hex"
	"errors"
	"fmt"
	mrand "math/rand/v2"
	"mime"
	"net/http"
	"os"
	"path"
	"path/filepath"
	"strings"
	"time"

	"go.mau.fi/whatsmeow"
	"go.mau.fi/whatsmeow/proto/waE2E"
	"google.golang.org/protobuf/proto"

	"github.com/ragil/myasistant/internal/store"
)

// MaxMediaBytes is the largest attachment this application moves in either
// direction. WhatsApp itself accepts files up to 100 MB, but every byte here
// lands on the server disk and travels through the dashboard again, so a
// customer's 100 MB video is recorded as "too large" instead of downloaded.
const MaxMediaBytes = 32 << 20 // 32 MiB

// maxThumbBytes caps the inline video thumbnail we are willing to write. It is
// far smaller than MaxMediaBytes because this blob is not announced and not
// downloaded — it arrives inside the message payload, so the only thing
// standing between a sender and the disk is this number. A real WhatsApp
// thumbnail is tens of kilobytes.
const maxThumbBytes = 1 << 20 // 1 MiB

// mediaTimeout bounds one inbound download. It is generous because the
// transfer happens in the background, away from the reply pipeline.
const mediaTimeout = 2 * time.Minute

// maxStoredNameRunes caps the sender-supplied filename we keep in meta. It is
// never used to build a path, but it is shown in the inbox and offered as a
// download name, so 300 characters of unicode are cut down to something a
// header and a bubble can carry.
const maxStoredNameRunes = 120

// fileMeta is the "file" object of store.Message.Meta:
//
//	{"file":{"name":"tagihan.pdf","mime":"application/pdf","size":12345}}
//
// TooLarge and Failed are only set when there is no file on disk, so the
// dashboard can say "file too large" or "download failed" instead of drawing a
// broken bubble. Size is the size WhatsApp announced in that case.
//
// State is the finer grained answer the two booleans cannot give: an operator
// looking at an empty bubble needs to know whether to wait, to ask for the
// file again, or to stop hoping. The booleans are still written so a dashboard
// or an API client built against the older shape keeps working.
//
// Nothing secret belongs here: this object is serialised into every message
// the browser receives. The keys needed to download the file again live in the
// media_retry table instead.
// Thumb is the stored path of the still frame WhatsApp shipped inside a video
// message, in the same form as media_path. It is the only picture of a video
// this application can ever produce — the binary carries no decoder and no
// ffmpeg — so it is kept even when the video itself is refused or never
// arrives.
type fileMeta struct {
	Name     string `json:"name,omitempty"`
	MIME     string `json:"mime,omitempty"`
	Size     int64  `json:"size"`
	Thumb    string `json:"thumb,omitempty"`
	TooLarge bool   `json:"too_large,omitempty"`
	Failed   bool   `json:"failed,omitempty"`
	State    string `json:"state,omitempty"`
	Attempts int    `json:"attempts,omitempty"`
}

// The values of fileMeta.State. An attachment that is on disk carries none of
// them, which is also what every row written before this feature looks like.
const (
	fileStatePending  = "pending"   // the download is running right now
	fileStateRetrying = "retrying"  // an attempt failed, another one is queued
	fileStateTooLarge = "too_large" // refused on size, never downloaded
	fileStateFailed   = "failed"    // the retries ran out
	fileStateGone     = "gone"      // WhatsApp no longer has the file
	fileStateUnsaved  = "unsaved"   // sent, but the server copy could not be written
)

// imageMIMEs are the picture formats WhatsApp renders inline on every client.
// Everything else — GIF, SVG, TIFF, HEIC, a RAW photo — travels as a document,
// which always arrives, instead of as an image that may not render at all.
// Keeping SVG out matters twice: it is also the one "image" a browser would
// execute scripts from if it were ever served inline.
var imageMIMEs = map[string]bool{
	"image/jpeg": true,
	"image/png":  true,
	"image/webp": true,
}

// mediaExtByMIME pins the extension of the formats we see every day. Go's own
// mime.ExtensionsByType returns several candidates in alphabetical order, so
// a JPEG would be written as ".jfif"; this table keeps the obvious answer.
var mediaExtByMIME = map[string]string{
	"image/jpeg":      ".jpg",
	"image/png":       ".png",
	"image/webp":      ".webp",
	"image/gif":       ".gif",
	"video/mp4":       ".mp4",
	"video/3gpp":      ".3gp",
	"video/quicktime": ".mov",
	"audio/ogg":       ".ogg",
	"audio/mpeg":      ".mp3",
	"audio/mp4":       ".m4a",
	"audio/amr":       ".amr",
	"audio/wav":       ".wav",
	"application/pdf": ".pdf",
	"text/plain":      ".txt",
}

// mediaExtByType is the last resort, keyed by our own media_type marker.
var mediaExtByType = map[string]string{
	"image":    ".jpg",
	"video":    ".mp4",
	"audio":    ".ogg",
	"ptt":      ".ogg",
	"sticker":  ".webp",
	"document": ".bin",
}

// IsImageMIME reports whether WhatsApp renders this content type as a photo.
// It is deliberately narrow: anything it rejects is sent as a document, and
// served to the browser as a download rather than inline.
func IsImageMIME(mimeType string) bool {
	return imageMIMEs[normalizeMIME(mimeType)]
}

// IsPlayableMIME reports whether a browser's own <video> or <audio> element
// can be pointed at a file of this type, which decides whether the dashboard
// shows it in place instead of offering a download.
func IsPlayableMIME(mimeType string) bool {
	m := normalizeMIME(mimeType)
	return strings.HasPrefix(m, "video/") || strings.HasPrefix(m, "audio/")
}

// normalizeMIME strips the parameters and casing off a content type, so
// "IMAGE/JPEG; charset=binary" compares equal to "image/jpeg".
func normalizeMIME(mimeType string) string {
	mimeType = strings.ToLower(strings.TrimSpace(mimeType))
	if i := strings.IndexByte(mimeType, ';'); i >= 0 {
		mimeType = strings.TrimSpace(mimeType[:i])
	}
	return mimeType
}

// SniffMIME decides what an uploaded file really is. The content type a
// browser puts in a multipart part is whatever the client felt like sending —
// a renamed script can claim to be a JPEG — so the bytes decide, and the
// declared value is only consulted when sniffing gives up. The filename is the
// last word, because http.DetectContentType cannot tell a PDF from a ZIP-based
// office document by its extension alone.
func SniffMIME(name, declared string, data []byte) string {
	sniffed := normalizeMIME(http.DetectContentType(data))
	if sniffed != "" && sniffed != "application/octet-stream" && sniffed != "text/plain" {
		return sniffed
	}
	if ext := strings.ToLower(filepath.Ext(name)); ext != "" {
		if byExt := normalizeMIME(mime.TypeByExtension(ext)); byExt != "" {
			return byExt
		}
	}
	if d := normalizeMIME(declared); d != "" && d != "application/octet-stream" {
		return d
	}
	if sniffed != "" {
		return sniffed
	}
	return "application/octet-stream"
}

// safeDisplayName cleans a filename that came from someone else. It is only
// ever stored as data and shown in the UI, never used to build a path, but it
// can still carry control characters, a null byte, path separators or 300
// characters of unicode, all of which would end up in an HTTP header.
func safeDisplayName(name string) string {
	name = strings.Map(func(r rune) rune {
		switch {
		case r == 0, r < 0x20, r == 0x7f:
			return -1
		case r == '/', r == '\\':
			return '-'
		}
		return r
	}, name)
	name = strings.TrimSpace(name)
	// A name of only dots ("..", ".") carries no information and reads like a
	// path fragment in the UI.
	if strings.Trim(name, ".") == "" {
		return ""
	}
	if r := []rune(name); len(r) > maxStoredNameRunes {
		name = strings.TrimSpace(string(r[:maxStoredNameRunes]))
	}
	return name
}

// mediaExt picks the extension of the file we write: the MIME type first, then
// the sender's suffix but only when it is plain alphanumerics, then a default
// for the kind of message. The sender's suffix can never introduce a separator
// or a second extension because everything outside [A-Za-z0-9] is refused.
func mediaExt(mimeType, senderName, mediaType string) string {
	if ext, ok := mediaExtByMIME[normalizeMIME(mimeType)]; ok {
		return ext
	}
	if ext := strings.TrimPrefix(strings.ToLower(filepath.Ext(senderName)), "."); ext != "" && len(ext) <= 8 {
		clean := true
		for _, r := range ext {
			if (r < 'a' || r > 'z') && (r < '0' || r > '9') {
				clean = false
				break
			}
		}
		if clean {
			return "." + ext
		}
	}
	if ext, ok := mediaExtByType[mediaType]; ok {
		return ext
	}
	return ".bin"
}

// storeMediaFile writes attachment bytes under mediaDir and returns the value
// to record in messages.media_path: a slash separated path relative to
// mediaDir, grouped by month so one directory never collects a year of files.
//
// The name is generated here and the sender's is never reused: a WhatsApp
// filename may be "../../etc/cron.d/x", may hold a null byte, and may be 300
// characters long. It survives as data inside meta instead.
func storeMediaFile(mediaDir, mimeType, senderName, mediaType string, data []byte, when time.Time) (string, error) {
	if strings.TrimSpace(mediaDir) == "" {
		return "", errors.New("direktori media belum dikonfigurasi")
	}
	if when.IsZero() {
		when = time.Now()
	}
	sub := when.UTC().Format("2006-01")
	dir := filepath.Join(mediaDir, sub)
	if err := os.MkdirAll(dir, 0o750); err != nil {
		return "", fmt.Errorf("buat direktori media: %w", err)
	}
	var raw [16]byte
	if _, err := rand.Read(raw[:]); err != nil {
		return "", fmt.Errorf("acak nama berkas media: %w", err)
	}
	name := hex.EncodeToString(raw[:]) + mediaExt(mimeType, senderName, mediaType)
	if err := os.WriteFile(filepath.Join(dir, name), data, 0o640); err != nil {
		return "", fmt.Errorf("simpan berkas media: %w", err)
	}
	return path.Join(sub, name), nil
}

// MediaFilePath turns the media_path of a stored message into an absolute path
// inside mediaDir, or refuses. Nothing from a request ever reaches it — the
// value comes from the row — but a row written by an older build, restored
// from a backup or edited by hand must not be able to hand out /etc/shadow,
// so containment is re-checked here rather than assumed.
func MediaFilePath(mediaDir, stored string) (string, error) {
	rel := strings.TrimSpace(stored)
	if rel == "" {
		return "", errors.New("pesan tidak punya lampiran")
	}
	if strings.ContainsRune(rel, 0) {
		return "", errors.New("lokasi lampiran tidak valid")
	}
	if strings.TrimSpace(mediaDir) == "" {
		return "", errors.New("direktori media belum dikonfigurasi")
	}
	root, err := filepath.Abs(mediaDir)
	if err != nil {
		return "", fmt.Errorf("direktori media tidak valid: %w", err)
	}

	full := filepath.FromSlash(rel)
	if !filepath.IsAbs(full) {
		full = filepath.Join(root, full)
	}
	full, err = filepath.Abs(full)
	if err != nil {
		return "", fmt.Errorf("lokasi lampiran tidak valid: %w", err)
	}
	if !withinDir(root, full) {
		return "", errors.New("lampiran berada di luar direktori media")
	}
	// A symlink planted in the media directory would pass the check above and
	// still read anywhere on disk. We never create one, so resolving is free.
	if realRoot, err := filepath.EvalSymlinks(root); err == nil {
		if realFull, err := filepath.EvalSymlinks(full); err == nil && !withinDir(realRoot, realFull) {
			return "", errors.New("lampiran berada di luar direktori media")
		}
	}
	return full, nil
}

// withinDir reports whether target is root itself or sits below it.
func withinDir(root, target string) bool {
	rel, err := filepath.Rel(root, target)
	if err != nil {
		return false
	}
	if rel == "." {
		return false // the directory itself is not a file we may serve
	}
	return rel != ".." && !strings.HasPrefix(rel, ".."+string(os.PathSeparator))
}

// inboundMedia is the downloadable part of an inbound message plus the
// metadata WhatsApp announced for it. Every field but part is untrusted.
//
// thumb is the small JPEG that travels inside the message payload itself, not
// something that has to be downloaded. Only video carries it here: a video is
// the one attachment nothing in this process can turn into a picture, and that
// frame is what lets the AI say anything at all about it.
type inboundMedia struct {
	part  whatsmeow.DownloadableMessage
	mime  string
	name  string
	size  uint64
	thumb []byte
}

// inboundMediaOf finds the attachment inside an inbound payload. The kinds it
// recognises are exactly the ones extractText marks with a media type, so a
// message either carries both or neither.
func inboundMediaOf(msg *waE2E.Message) (inboundMedia, bool) {
	msg = unwrapMessage(msg)
	if msg == nil {
		return inboundMedia{}, false
	}
	switch {
	case msg.GetImageMessage() != nil:
		p := msg.GetImageMessage()
		return inboundMedia{part: p, mime: p.GetMimetype(), size: p.GetFileLength()}, true
	case msg.GetInstantImageMessage() != nil:
		p := msg.GetInstantImageMessage()
		return inboundMedia{part: p, mime: p.GetMimetype(), size: p.GetFileLength()}, true
	case msg.GetVideoMessage() != nil:
		p := msg.GetVideoMessage()
		return inboundMedia{part: p, mime: p.GetMimetype(), size: p.GetFileLength(), thumb: p.GetJPEGThumbnail()}, true
	case msg.GetPtvMessage() != nil:
		p := msg.GetPtvMessage()
		return inboundMedia{part: p, mime: p.GetMimetype(), size: p.GetFileLength(), thumb: p.GetJPEGThumbnail()}, true
	case msg.GetDocumentMessage() != nil:
		p := msg.GetDocumentMessage()
		return inboundMedia{part: p, mime: p.GetMimetype(), name: p.GetFileName(), size: p.GetFileLength()}, true
	case msg.GetAudioMessage() != nil:
		p := msg.GetAudioMessage()
		return inboundMedia{part: p, mime: p.GetMimetype(), size: p.GetFileLength()}, true
	case msg.GetStickerMessage() != nil:
		p := msg.GetStickerMessage()
		return inboundMedia{part: p, mime: p.GetMimetype(), size: p.GetFileLength()}, true
	}
	return inboundMedia{}, false
}

// --------------------------------------------------------------- retrying --

// A single inbound download used to get exactly one chance, in a goroutine
// that was killed by the next deploy. These bound the retries that replaced
// it. They are variables only so the tests can shrink the waits.
var (
	// mediaQuickAttempts is how often the goroutine that handled the message
	// retries a transport failure before handing the job to the queue. A
	// network blip is usually over within seconds, and finishing here means
	// the picture appears while the operator is still looking at the bubble.
	mediaQuickAttempts = 3

	// mediaQuickBackoff is the pause before the second quick attempt; each
	// further one waits a multiple of it.
	mediaQuickBackoff = 3 * time.Second

	// mediaRetryBackoff is the first wait of the queue after a transport
	// failure, doubling up to mediaRetryMaxBackoff.
	mediaRetryBackoff    = 20 * time.Second
	mediaRetryMaxBackoff = 15 * time.Minute

	// mediaOfflineBackoff is the wait when the device has no socket. It is
	// longer than the transport backoff on purpose: an immediate second
	// attempt would fail in exactly the same way, so the point is to give
	// whatsmeow time to finish reconnecting.
	mediaOfflineBackoff    = 30 * time.Second
	mediaOfflineMaxBackoff = 10 * time.Minute

	// mediaSweepEvery and mediaSweepBatch are what keep a backlog of failing
	// attachments from becoming a storm: one worker, a handful per tick, one
	// transfer at a time.
	mediaSweepEvery = 45 * time.Second
	mediaSweepBatch = 4
)

const (
	// mediaMaxAttempts bounds the transfers that actually reached a server and
	// failed. Counted across restarts, because the counter lives in the queue.
	// Three of them are spent by the quick retries above, and the rest spread
	// over roughly three quarters of an hour of doubling backoff: long enough
	// to ride out a WhatsApp content delivery hiccup, short enough that a file
	// nobody can fetch stops costing bandwidth the same morning.
	mediaMaxAttempts = 8

	// mediaMaxWaits bounds the deferrals caused by a device that is not
	// connected. At the backoff above that is hours of patience, which is the
	// right answer for a phone that lost its connection overnight.
	mediaMaxWaits = 60

	// mediaRetryTTL is the hard deadline. WhatsApp drops media from its
	// servers after a while, so a job older than this cannot succeed however
	// often it is tried, and keeping the decryption keys around for it is
	// pointless as well as untidy.
	mediaRetryTTL = 24 * time.Hour

	// maxStoredErrRunes caps the failure text kept in the queue for support.
	maxStoredErrRunes = 200
)

// mediaFailure is why a download did not produce bytes. The three kinds
// deserve different answers, which is the whole point of classifying them.
type mediaFailure int

const (
	failNone      mediaFailure = iota
	failTransient              // a network or server hiccup: try again soon
	failOffline                // no live client: wait for the device to return
	failPermanent              // the file is not out there any more: stop
)

// classifyMediaErr sorts a download error into one of the three kinds.
//
// The permanent list is whatsmeow's own answer for "the media is no longer on
// WhatsApp's servers": DownloadHTTPError compares by status code, so 403, 404
// and 410 match however deeply they are wrapped. The hash errors are permanent
// for a different reason — the bytes arrive but do not match what the message
// promised, and a second identical transfer cannot fix that.
func classifyMediaErr(err error) mediaFailure {
	switch {
	case err == nil:
		return failNone
	case errors.Is(err, ErrNotConnected),
		errors.Is(err, whatsmeow.ErrNotConnected),
		errors.Is(err, whatsmeow.ErrClientIsNil),
		errors.Is(err, whatsmeow.ErrIQDisconnected):
		return failOffline
	case errors.Is(err, whatsmeow.ErrMediaDownloadFailedWith403),
		errors.Is(err, whatsmeow.ErrMediaDownloadFailedWith404),
		errors.Is(err, whatsmeow.ErrMediaDownloadFailedWith410),
		errors.Is(err, whatsmeow.ErrNoURLPresent),
		errors.Is(err, whatsmeow.ErrUnknownMediaType),
		errors.Is(err, whatsmeow.ErrMediaNotAvailableOnPhone),
		errors.Is(err, whatsmeow.ErrInvalidMediaSHA256),
		errors.Is(err, whatsmeow.ErrInvalidMediaEncSHA256),
		errors.Is(err, whatsmeow.ErrInvalidMediaHMAC):
		return failPermanent
	}
	return failTransient
}

// partKindOf names the whatsmeow payload an attachment came from, so the same
// class can be rebuilt later. The class matters: whatsmeow derives the
// decryption keys from the protobuf type name, so an image rebuilt as a
// document would download and then fail to decrypt.
func partKindOf(part whatsmeow.DownloadableMessage) string {
	switch part.(type) {
	case *waE2E.ImageMessage:
		return "image"
	case *waE2E.VideoMessage:
		return "video"
	case *waE2E.AudioMessage:
		return "audio"
	case *waE2E.DocumentMessage:
		return "document"
	case *waE2E.StickerMessage:
		return "sticker"
	}
	return ""
}

// downloadablePart rebuilds the payload whatsmeow downloads from, out of the
// fields the queue stored. Only four of them are read on the way down — the
// direct path, the media key and the two hashes — so the rebuilt message is a
// faithful stand-in for the original even though it carries nothing else.
func downloadablePart(rec *store.MediaRetry) (whatsmeow.DownloadableMessage, error) {
	if rec == nil || strings.TrimSpace(rec.DirectPath) == "" {
		return nil, errors.New("lampiran tidak punya alamat unduhan")
	}
	path, key := proto.String(rec.DirectPath), rec.MediaKey
	sha, encSHA := rec.FileSHA256, rec.FileEncSHA256
	length := proto.Uint64(uint64(max(rec.FileLength, 0)))
	switch rec.PartKind {
	case "image":
		return &waE2E.ImageMessage{DirectPath: path, MediaKey: key, FileSHA256: sha, FileEncSHA256: encSHA, FileLength: length}, nil
	case "video":
		return &waE2E.VideoMessage{DirectPath: path, MediaKey: key, FileSHA256: sha, FileEncSHA256: encSHA, FileLength: length}, nil
	case "audio":
		return &waE2E.AudioMessage{DirectPath: path, MediaKey: key, FileSHA256: sha, FileEncSHA256: encSHA, FileLength: length}, nil
	case "document":
		return &waE2E.DocumentMessage{DirectPath: path, MediaKey: key, FileSHA256: sha, FileEncSHA256: encSHA, FileLength: length}, nil
	case "sticker":
		return &waE2E.StickerMessage{DirectPath: path, MediaKey: key, FileSHA256: sha, FileEncSHA256: encSHA, FileLength: length}, nil
	}
	return nil, fmt.Errorf("jenis lampiran %q tidak dikenali", rec.PartKind)
}

// mediaRetryRecord captures everything needed to fetch this attachment again
// after a restart. It returns nil when the payload carries no direct path, in
// which case there is nothing to come back to.
func mediaRetryRecord(msg *store.Message, src inboundMedia, info fileMeta) *store.MediaRetry {
	kind := partKindOf(src.part)
	if kind == "" || strings.TrimSpace(src.part.GetDirectPath()) == "" {
		return nil
	}
	return &store.MediaRetry{
		MessageID:     msg.ID,
		DeviceID:      msg.DeviceID,
		WAMessageID:   msg.WAMessageID,
		MediaType:     msg.MediaType,
		PartKind:      kind,
		DirectPath:    src.part.GetDirectPath(),
		MediaKey:      src.part.GetMediaKey(),
		FileSHA256:    src.part.GetFileSHA256(),
		FileEncSHA256: src.part.GetFileEncSHA256(),
		MIME:          info.MIME,
		FileName:      info.Name,
		FileLength:    info.Size,
		CreatedAt:     time.Now(),
		NextAttemptAt: time.Now(),
	}
}

// pendingFileMeta is the "file" object written with the message row itself, so
// the bubble says "being downloaded" from the first moment it is on screen
// rather than looking like an attachment that was never saved.
func pendingFileMeta(src inboundMedia) fileMeta {
	return fileMeta{
		Name:  safeDisplayName(src.name),
		MIME:  normalizeMIME(src.mime),
		Size:  int64(src.size),
		State: fileStatePending,
	}
}

// fetchMedia downloads the attachment of a message that is already stored,
// writes it under the media directory and updates the row.
//
// It runs in its own goroutine on purpose. whatsmeow dispatches every event
// through one handler chain while holding a lock, so pulling a 20 MB video
// inline would stall the next inbound message — and the reply pipeline behind
// it — for the whole transfer. The row is saved before this starts, so a
// refused, failed or oversized download only costs the attachment: media_type
// stays set, media_path stays empty and meta.file says what happened.
//
// What it does not do any more is give up after one attempt. The job is put on
// the queue before the first transfer, so a deploy in the middle of a download
// leaves an honest "retrying" on disk instead of a picture that is gone for
// good, and only comes off the queue once the file is stored or is known to be
// unreachable.
func (m *Manager) fetchMedia(deviceID string, msg *store.Message, src inboundMedia) {
	if msg == nil {
		return
	}
	// Deliberately NOT returning here when the manager is already stopping.
	// This goroutine may be scheduled a moment after Stop() flips the flag,
	// and bailing out at this point would skip queueMedia below — leaving the
	// attachment with no queue row, so the sweep on the next boot would never
	// retry it and the picture would be lost for good. Every deploy is exactly
	// such a moment. The shutdown check belongs after the job is recorded.
	info := pendingFileMeta(src)
	// The thumbnail is written before the size check and before the first
	// transfer, which is the whole point of it: the 30 MB clip below is refused
	// without ever being fetched, and a download can still fail for a day, but
	// either way this one frame is on disk and the AI has something to look at.
	if stored := m.keepThumb(deviceID, msg, src); stored != "" {
		info.Thumb = stored
		// Recorded on the row now rather than with the outcome of the download.
		// The reply pipeline is already waiting on this very row, so a frame
		// that only appears once a 30 MB transfer has finished is a frame that
		// arrives after the answer has been sent.
		m.commitMedia(deviceID, msg, "", info)
	}

	if src.size > MaxMediaBytes {
		// WhatsApp announces the size up front, so an oversized file costs no
		// bandwidth at all: it is refused before the transfer starts.
		info.TooLarge, info.State = true, fileStateTooLarge
		m.log.Info("skipping oversized inbound media",
			"device", deviceID, "message", msg.ID, "bytes", src.size, "limit", MaxMediaBytes)
		m.commitMedia(deviceID, msg, "", info)
		return
	}

	rec := mediaRetryRecord(msg, src, info)
	if rec == nil {
		// No direct path means WhatsApp never told us where the file is; there
		// is nothing to retry and nothing to wait for.
		info.Failed, info.State = true, fileStateGone
		m.log.Warn("inbound media has no direct path", "device", deviceID, "message", msg.ID)
		m.commitMedia(deviceID, msg, "", info)
		return
	}
	if err := m.queueMedia(rec); err != nil {
		// The queue is the only thing that survives a restart. Losing it is
		// worth an error line, but the attempt below is still worth making.
		m.log.Error("queue inbound media", "device", deviceID, "message", msg.ID, "err", err)
	}

	for attempt := 1; ; attempt++ {
		if m.stopped.Load() {
			// The job is on the queue, so the next boot continues it. Say that
			// on the row: "sedang diunduh" would be a claim nobody is backing
			// any more, and the bubble would keep making it until the sweeper
			// gets round to the job.
			info.State = fileStateRetrying
			m.commitMedia(deviceID, msg, "", info)
			return
		}
		if kind := m.attemptMedia(rec); kind != failTransient {
			return
		}
		if attempt >= mediaQuickAttempts || !m.sleep(time.Duration(attempt)*mediaQuickBackoff) {
			return
		}
	}
}

// keepThumb writes the still frame that came with a video message and returns
// its media_path, or "" when there is nothing usable to write.
//
// It is best effort on purpose: an attachment must not be lost because its
// preview could not be stored. The bytes are sniffed rather than trusted — the
// field is named JPEGThumbnail but it is still sender-supplied — so a blob that
// is not a picture is dropped here instead of becoming a .jpg nobody can
// decode.
func (m *Manager) keepThumb(deviceID string, msg *store.Message, src inboundMedia) string {
	if len(src.thumb) == 0 {
		return ""
	}
	if len(src.thumb) > maxThumbBytes {
		m.log.Info("skipping oversized inbound thumbnail",
			"device", deviceID, "message", msg.ID, "bytes", len(src.thumb), "limit", maxThumbBytes)
		return ""
	}
	mimeType := SniffMIME("", "", src.thumb)
	if !IsImageMIME(mimeType) {
		m.log.Info("inbound thumbnail is not a picture",
			"device", deviceID, "message", msg.ID, "mime", mimeType)
		return ""
	}
	stored, err := storeMediaFile(m.mediaDir, mimeType, "", "image", src.thumb, msg.Timestamp)
	if err != nil {
		m.log.Warn("store inbound thumbnail", "device", deviceID, "message", msg.ID, "err", err)
		return ""
	}
	return stored
}

// sweepMediaRetries is the worker behind the queue. It runs one transfer at a
// time and only a handful per tick, which is what keeps a hundred attachments
// that all failed during an outage from becoming a hundred parallel retries
// the moment the device comes back.
func (m *Manager) sweepMediaRetries() {
	defer m.wg.Done()
	t := time.NewTicker(mediaSweepEvery)
	defer t.Stop()
	for {
		m.sweepMediaOnce()
		select {
		case <-m.runCtx().Done():
			return
		case <-t.C:
		}
	}
}

// sweepMediaOnce retries the attachments whose next attempt has come.
func (m *Manager) sweepMediaOnce() {
	if m.db == nil || m.stopped.Load() {
		return
	}
	ctx, cancel := context.WithTimeout(context.Background(), dbTimeout)
	due, err := m.db.DueMediaRetries(ctx, time.Now(), mediaSweepBatch)
	cancel()
	if err != nil {
		m.log.Error("read media retry queue", "err", err)
		return
	}
	for _, rec := range due {
		if m.stopped.Load() {
			return
		}
		m.attemptMedia(rec)
	}
}

// attemptMedia runs one download for a queued attachment and records what came
// of it: the file and a cleared state on success, a new deadline on a failure
// worth repeating, or a final verdict when there is no point trying again. The
// returned kind is what the caller uses to decide whether to try again now.
func (m *Manager) attemptMedia(rec *store.MediaRetry) mediaFailure {
	if rec == nil || m.db == nil {
		return failPermanent
	}
	ctx, cancel := context.WithTimeout(context.Background(), dbTimeout)
	msg, err := m.db.MessageByID(ctx, rec.MessageID)
	cancel()
	if err != nil {
		// The message is gone, so the reason to keep its decryption keys is too.
		m.dequeueMedia(rec.MessageID)
		if !errors.Is(err, store.ErrNotFound) {
			m.log.Warn("load message for media retry", "message", rec.MessageID, "err", err)
		}
		return failPermanent
	}

	info := fileMeta{Name: rec.FileName, MIME: rec.MIME, Size: rec.FileLength, Attempts: rec.Attempts}

	if !rec.CreatedAt.IsZero() && time.Since(rec.CreatedAt) > mediaRetryTTL {
		info.Failed, info.State = true, fileStateFailed
		m.log.Warn("inbound media expired in the retry queue",
			"device", rec.DeviceID, "message", rec.MessageID, "age", time.Since(rec.CreatedAt).Round(time.Minute))
		m.commitMedia(rec.DeviceID, msg, "", info)
		m.dequeueMedia(rec.MessageID)
		return failPermanent
	}

	part, err := downloadablePart(rec)
	if err != nil {
		return m.recordMediaFailure(rec, msg, info, failPermanent, err)
	}

	dctx, dcancel := context.WithTimeout(m.runCtx(), mediaTimeout)
	data, err := m.download(dctx, rec.DeviceID, part)
	dcancel()

	switch {
	case err != nil:
		kind := classifyMediaErr(err)
		// A shutdown aborts the transfer through the manager context. That is
		// our own doing, not the attachment's, so it must not spend one of the
		// attempts and must not be allowed to read as a permanent failure.
		if m.stopped.Load() && kind != failPermanent {
			kind = failOffline
		}
		return m.recordMediaFailure(rec, msg, info, kind, err)

	case len(data) > MaxMediaBytes:
		// The announced length is just a number in the payload; the real
		// transfer is the one that counts.
		info.TooLarge, info.State, info.Size = true, fileStateTooLarge, int64(len(data))
		m.log.Info("discarding oversized inbound media",
			"device", rec.DeviceID, "message", rec.MessageID, "bytes", len(data), "limit", MaxMediaBytes)
		m.commitMedia(rec.DeviceID, msg, "", info)
		m.dequeueMedia(rec.MessageID)
		return failNone
	}

	info.Size = int64(len(data))
	if info.MIME == "" {
		info.MIME = SniffMIME(info.Name, "", data)
	}
	stored, err := storeMediaFile(m.mediaDir, info.MIME, info.Name, msg.MediaType, data, msg.Timestamp)
	if err != nil {
		// A full or read-only disk is not the sender's fault and may well be
		// fixed by the time the queue comes back around.
		m.log.Error("store inbound media", "device", rec.DeviceID, "message", rec.MessageID, "err", err)
		return m.recordMediaFailure(rec, msg, info, failTransient, err)
	}
	info.State, info.Attempts, info.Failed = "", 0, false
	m.commitMedia(rec.DeviceID, msg, stored, info)
	m.dequeueMedia(rec.MessageID)
	return failNone
}

// recordMediaFailure writes the verdict of one failed attempt: either a new
// deadline on the queue and a "retrying" bubble, or a final state and the keys
// dropped. It returns the kind the caller should act on, which is
// failPermanent whenever the job is finished either way.
func (m *Manager) recordMediaFailure(rec *store.MediaRetry, msg *store.Message, info fileMeta, kind mediaFailure, cause error) mediaFailure {
	switch kind {
	case failPermanent:
		info.Failed, info.State = true, fileStateGone
	case failOffline:
		rec.Waits++
		if rec.Waits > mediaMaxWaits {
			info.Failed, info.State, kind = true, fileStateFailed, failPermanent
		} else {
			info.State = fileStateRetrying
		}
	default:
		rec.Attempts++
		if rec.Attempts >= mediaMaxAttempts {
			info.Failed, info.State, kind = true, fileStateFailed, failPermanent
		} else {
			info.State = fileStateRetrying
		}
	}
	info.Attempts = rec.Attempts

	if info.State == fileStateRetrying {
		wait := mediaBackoff(kind, rec)
		rec.NextAttemptAt = time.Now().Add(wait)
		rec.LastError = truncateErr(cause)
		m.log.Warn("inbound media download failed, queued for retry",
			"device", rec.DeviceID, "message", rec.MessageID, "attempts", rec.Attempts,
			"waits", rec.Waits, "retry_in", wait.Round(time.Second), "err", cause)
		if err := m.queueMedia(rec); err != nil {
			m.log.Error("reschedule media retry", "message", rec.MessageID, "err", err)
		}
	} else {
		m.log.Warn("inbound media download given up",
			"device", rec.DeviceID, "message", rec.MessageID, "state", info.State,
			"attempts", rec.Attempts, "waits", rec.Waits, "err", cause)
		m.dequeueMedia(rec.MessageID)
	}
	m.commitMedia(rec.DeviceID, msg, "", info)
	return kind
}

// mediaBackoff doubles the wait on every failure of the same kind, up to a
// ceiling, and adds a little jitter so a batch of attachments that failed in
// the same second does not come back in the same second either.
func mediaBackoff(kind mediaFailure, rec *store.MediaRetry) time.Duration {
	base, ceiling, n := mediaRetryBackoff, mediaRetryMaxBackoff, rec.Attempts
	if kind == failOffline {
		base, ceiling, n = mediaOfflineBackoff, mediaOfflineMaxBackoff, rec.Waits
	}
	wait := base
	for i := 1; i < n && wait < ceiling; i++ {
		wait *= 2
	}
	if wait > ceiling {
		wait = ceiling
	}
	return wait + time.Duration(mrand.Int64N(int64(wait/4)+1))
}

// truncateErr shortens a failure before it is stored next to the queue entry.
func truncateErr(err error) string {
	if err == nil {
		return ""
	}
	text := strings.TrimSpace(err.Error())
	if r := []rune(text); len(r) > maxStoredErrRunes {
		return strings.TrimSpace(string(r[:maxStoredErrRunes])) + "…"
	}
	return text
}

// commitMedia writes the outcome of a download onto the message row and pushes
// the fresh bubble to the dashboard. It deliberately uses a background context:
// the one state worth recording during a shutdown is the one that says the job
// is still queued.
func (m *Manager) commitMedia(deviceID string, msg *store.Message, stored string, info fileMeta) {
	if msg == nil || m.db == nil {
		return
	}
	ctx, cancel := context.WithTimeout(context.Background(), dbTimeout)
	defer cancel()

	meta := decodeMeta(msg.Meta)
	// The whole "file" object is replaced, so anything the caller does not know
	// about would be dropped. A retry rebuilds its fileMeta from the queue row,
	// which never held the thumbnail: without this the frame written before the
	// first attempt would be orphaned on disk the moment that attempt failed.
	if info.Thumb == "" {
		if prev, ok := meta[metaKeyFile].(map[string]any); ok {
			if thumb, ok := prev["thumb"].(string); ok {
				info.Thumb = thumb
			}
		}
	}
	meta[metaKeyFile] = info
	if err := m.db.UpdateMessageMedia(ctx, msg.ID, stored, encodeMeta(meta)); err != nil {
		m.log.Error("record inbound media", "device", deviceID, "message", msg.ID, "err", err)
		return
	}
	// The local copy has to follow, or the next attempt would merge its own
	// result into a meta object that no longer matches the row.
	msg.MediaPath = stored
	msg.Meta = encodeMeta(meta)
	// The bubble is already on screen with a placeholder; this is what turns
	// it into the picture.
	m.broadcastMessage(ctx, deviceID, msg.WAMessageID)
}

// queueMedia stores or reschedules a queue entry.
func (m *Manager) queueMedia(rec *store.MediaRetry) error {
	if m.db == nil {
		return nil
	}
	ctx, cancel := context.WithTimeout(context.Background(), dbTimeout)
	defer cancel()
	return m.db.SaveMediaRetry(ctx, rec)
}

// dequeueMedia drops a queue entry, and with it the decryption keys it held.
func (m *Manager) dequeueMedia(messageID int64) {
	if m.db == nil {
		return
	}
	ctx, cancel := context.WithTimeout(context.Background(), dbTimeout)
	defer cancel()
	if err := m.db.DeleteMediaRetry(ctx, messageID); err != nil {
		m.log.Warn("clear media retry", "message", messageID, "err", err)
	}
}

// download pulls the bytes of one attachment. The seam exists so the tests can
// drive every failure mode without a WhatsApp connection; in production it
// goes straight to the device's own client.
func (m *Manager) download(ctx context.Context, deviceID string, part whatsmeow.DownloadableMessage) ([]byte, error) {
	if fn := m.downloadFn; fn != nil {
		return fn(ctx, deviceID, part)
	}
	cli, err := m.liveClient(deviceID)
	if err != nil {
		return nil, err
	}
	return cli.Download(ctx, part)
}

// keepOutgoingFile writes a file we have just sent into the media directory so
// the dashboard can show and re-download it.
//
// It stays best effort — the message is already on its way, and losing the
// local copy must not turn a delivered attachment into an error — but it is no
// longer silent about it. A retry would not help: the realistic causes are a
// full or read-only disk, which an immediate second write hits just as hard.
// What was actually broken was the dashboard showing an empty bubble with no
// explanation, so the state is recorded on the message instead.
func (m *Manager) keepOutgoingFile(file Attachment, info *fileMeta, mediaType string) string {
	stored, err := storeMediaFile(m.mediaDir, info.MIME, info.Name, mediaType, file.Data, time.Now())
	if err != nil {
		m.log.Error("store outgoing media", "err", err, "name", info.Name)
		info.State = fileStateUnsaved
		return ""
	}
	return stored
}
