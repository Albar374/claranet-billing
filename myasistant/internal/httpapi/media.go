package httpapi

import (
	"encoding/json"
	"errors"
	"fmt"
	"io"
	"mime"
	"net/http"
	"os"
	"strings"

	"github.com/ragil/myasistant/internal/store"
	"github.com/ragil/myasistant/internal/wa"
)

// maxUploadBytes caps the whole multipart request. It is the per-file ceiling
// plus a megabyte of slack for the caption, the part headers and the
// boundaries, so a file exactly at the limit still fits and nothing larger
// is ever buffered.
const maxUploadBytes = wa.MaxMediaBytes + (1 << 20)

// multipartMemory is how much of an upload is parsed in memory; the rest goes
// to a temporary file that ParseMultipartForm cleans up with the request.
const multipartMemory = 8 << 20 // 8 MiB

// mediaCacheControl is the caching rule for an attachment. The file behind a
// message id never changes, so a day of reuse saves the dashboard a round trip
// per picture, while "private" keeps it out of every shared cache: the bytes
// are only authorised for the session that asked.
const mediaCacheControl = "private, max-age=86400, no-transform"

// apiSendChatMedia answers POST /api/chats/{id}/media: a multipart upload with
// `file` and an optional `caption`. The content type is decided from the bytes
// and anything that is not a picture WhatsApp renders everywhere is sent as a
// document, so an attachment always arrives even when it cannot be shown.
func (s *Server) apiSendChatMedia(w http.ResponseWriter, r *http.Request) {
	c, ok := s.chat(w, r)
	if !ok || refuseAppChat(w, c) {
		return
	}

	r.Body = http.MaxBytesReader(w, r.Body, maxUploadBytes)
	if err := r.ParseMultipartForm(multipartMemory); err != nil {
		var tooBig *http.MaxBytesError
		if errors.As(err, &tooBig) {
			writeErr(w, http.StatusRequestEntityTooLarge,
				fmt.Sprintf("unggahan terlalu besar, maksimal %d MB per berkas", wa.MaxMediaBytes/(1<<20)))
			return
		}
		writeErr(w, http.StatusBadRequest, "format unggahan tidak valid, gunakan multipart/form-data")
		return
	}
	defer func() {
		if r.MultipartForm != nil {
			_ = r.MultipartForm.RemoveAll()
		}
	}()

	file, header, err := r.FormFile("file")
	if err != nil {
		writeErr(w, http.StatusBadRequest, "berkas wajib diunggah pada field file")
		return
	}
	defer file.Close()

	// One byte past the limit is enough to tell "at the limit" from "over it"
	// without holding an oversized file in memory.
	data, err := io.ReadAll(io.LimitReader(file, wa.MaxMediaBytes+1))
	if err != nil {
		var tooBig *http.MaxBytesError
		if errors.As(err, &tooBig) {
			writeErr(w, http.StatusRequestEntityTooLarge,
				fmt.Sprintf("unggahan terlalu besar, maksimal %d MB per berkas", wa.MaxMediaBytes/(1<<20)))
			return
		}
		writeErr(w, http.StatusBadRequest, "gagal membaca berkas yang diunggah")
		return
	}
	if len(data) == 0 {
		writeErr(w, http.StatusBadRequest, "berkas kosong, pilih berkas lain")
		return
	}
	if len(data) > wa.MaxMediaBytes {
		writeErr(w, http.StatusRequestEntityTooLarge,
			fmt.Sprintf("ukuran berkas melebihi batas %d MB", wa.MaxMediaBytes/(1<<20)))
		return
	}

	caption := strings.TrimSpace(r.FormValue("caption"))
	if len([]rune(caption)) > maxMessageRunes {
		writeErr(w, http.StatusBadRequest, "keterangan terlalu panjang, maksimal 4096 karakter")
		return
	}
	if !s.waReady(w) {
		return
	}

	att := wa.Attachment{
		Name: header.Filename,
		MIME: header.Header.Get("Content-Type"),
		Data: data,
	}
	var msg *store.Message
	if wa.IsImageMIME(wa.SniffMIME(att.Name, att.MIME, att.Data)) {
		msg, err = s.wa.SendImage(r.Context(), c.DeviceID, c.JID, att, caption, store.SourceManual)
	} else {
		msg, err = s.wa.SendDocument(r.Context(), c.DeviceID, c.JID, att, caption, store.SourceManual)
	}
	if err != nil {
		s.fail(w, r, err, "gagal mengirim lampiran")
		return
	}

	// Same rule as a manual text reply: sending by hand takes the chat over
	// from the AI unless the caller opted out.
	if !boolForm(r, "keep_ai") && s.bot != nil {
		by := ""
		if user := userFrom(r.Context()); user != nil {
			by = user.Username
		}
		if err := s.bot.Takeover(r.Context(), c, by); err != nil {
			s.log.Warn("httpapi: gagal mengambil alih percakapan", "err", err, "chat_id", c.ID)
		}
	}
	s.audit(r, "chat.media", c.Name)
	writeJSON(w, http.StatusCreated, msg)
}

// apiMessageMedia answers GET /api/messages/{id}/media by streaming the stored
// attachment. The dashboard uses this URL directly as an <img src> or a
// <video src>, so it is a plain authenticated GET: the session cookie is
// enough and the CSRF header that mutating calls need is not required.
func (s *Server) apiMessageMedia(w http.ResponseWriter, r *http.Request) {
	id, err := idParam(r)
	if err != nil {
		writeErr(w, http.StatusBadRequest, "id pesan tidak valid")
		return
	}
	msg, err := s.db.MessageByID(r.Context(), id)
	if err != nil {
		s.fail(w, r, err, "gagal memuat pesan")
		return
	}
	if strings.TrimSpace(msg.MediaPath) == "" {
		writeErr(w, http.StatusNotFound, "pesan ini tidak punya lampiran")
		return
	}
	name, mimeType := messageFileInfo(msg)
	// Pictures, video and audio are shown in place; the browser's own player
	// needs the bytes inline (and the range support ServeContent gives it)
	// to seek. Everything else is offered as a download under its own name.
	inline := wa.IsImageMIME(mimeType) || wa.IsPlayableMIME(mimeType)
	s.serveMediaFile(w, r, id, msg.MediaPath, name, mimeType, inline)
}

// apiMessageThumb answers GET /api/messages/{id}/media/thumb with the still
// frame WhatsApp shipped inside a video message. It exists even when the video
// itself was too large to download, which is exactly when a poster is worth
// the most: the operator sees what was sent before deciding to ask for it
// again. A message without a stored thumbnail answers 404 and the dashboard
// falls back to the video's own first frame.
func (s *Server) apiMessageThumb(w http.ResponseWriter, r *http.Request) {
	id, err := idParam(r)
	if err != nil {
		writeErr(w, http.StatusBadRequest, "id pesan tidak valid")
		return
	}
	msg, err := s.db.MessageByID(r.Context(), id)
	if err != nil {
		s.fail(w, r, err, "gagal memuat pesan")
		return
	}
	thumb := messageThumbPath(msg)
	if thumb == "" {
		writeErr(w, http.StatusNotFound, "pesan ini tidak punya gambar pratinjau")
		return
	}
	// The thumbnail was sniffed as a picture before it was written, and only
	// pictures are ever stored under this key, so image/jpeg is the honest
	// default when the sniff result was not recorded.
	s.serveMediaFile(w, r, id, thumb, "pratinjau-"+fmt.Sprint(msg.ID)+".jpg", "image/jpeg", true)
}

// serveMediaFile streams one file out of the media directory with the headers
// every attachment response shares. stored is a media_path taken from the
// message row; it is re-checked against the media directory, and nothing from
// the request ever reaches the filesystem.
func (s *Server) serveMediaFile(w http.ResponseWriter, r *http.Request, id int64, stored, name, mimeType string, inline bool) {
	full, err := wa.MediaFilePath(s.cfg.MediaDir(), stored)
	if err != nil {
		s.log.Warn("httpapi: lampiran ditolak", "message", id, "path", stored, "err", err)
		writeErr(w, http.StatusNotFound, "lampiran tidak ditemukan")
		return
	}
	f, err := os.Open(full)
	if err != nil {
		// A file deleted or never written is a missing attachment, not a
		// server fault: the message itself is still perfectly readable.
		if !errors.Is(err, os.ErrNotExist) {
			s.log.Error("httpapi: gagal membuka lampiran", "message", id, "err", err)
		}
		writeErr(w, http.StatusNotFound, "lampiran tidak ditemukan")
		return
	}
	defer f.Close()
	info, err := f.Stat()
	if err != nil || info.IsDir() {
		writeErr(w, http.StatusNotFound, "lampiran tidak ditemukan")
		return
	}

	h := w.Header()
	h.Set("Content-Type", mimeType)
	h.Set("Content-Disposition", contentDisposition(inline, name))
	// The API group marks every response no-store; an immutable file keyed by
	// message id may safely be kept by the browser that is allowed to see it.
	h.Set("Cache-Control", mediaCacheControl)
	h.Del("Pragma")
	h.Set("X-Content-Type-Options", "nosniff")
	http.ServeContent(w, r, name, info.ModTime(), f)
}

// messageThumbPath returns the stored path of a message's poster frame, or ""
// when the row has none.
func messageThumbPath(msg *store.Message) string {
	var meta struct {
		File struct {
			Thumb string `json:"thumb"`
		} `json:"file"`
	}
	if len(msg.Meta) > 0 {
		_ = json.Unmarshal(msg.Meta, &meta)
	}
	return strings.TrimSpace(meta.File.Thumb)
}

// messageFileInfo reads the original filename and content type out of the
// "file" object of a message's meta, falling back to values that are always
// safe to serve when the row predates it or lost it.
func messageFileInfo(msg *store.Message) (name, mimeType string) {
	var meta struct {
		File struct {
			Name string `json:"name"`
			MIME string `json:"mime"`
		} `json:"file"`
	}
	if len(msg.Meta) > 0 {
		_ = json.Unmarshal(msg.Meta, &meta)
	}
	name = strings.TrimSpace(meta.File.Name)
	if name == "" {
		name = "lampiran-" + fmt.Sprint(msg.ID)
	}
	mimeType = strings.TrimSpace(meta.File.MIME)
	if mimeType == "" {
		mimeType = "application/octet-stream"
	}
	return name, mimeType
}

// contentDisposition builds the header value. A picture, a video or an audio
// clip is shown in place, and everything else is offered as a download under
// its original name. The name
// is formatted by mime.FormatMediaType, which quotes and percent-encodes it,
// so a filename carrying a quote or a newline cannot forge a header.
func contentDisposition(inline bool, name string) string {
	kind := "attachment"
	if inline {
		kind = "inline"
	}
	if v := mime.FormatMediaType(kind, map[string]string{"filename": name}); v != "" {
		return v
	}
	return kind
}

// boolForm reads a loose boolean out of a submitted form field.
func boolForm(r *http.Request, name string) bool {
	switch strings.ToLower(strings.TrimSpace(r.FormValue(name))) {
	case "1", "true", "yes", "on":
		return true
	}
	return false
}
