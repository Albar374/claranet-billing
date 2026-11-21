package httpapi

import (
	"bytes"
	"context"
	"encoding/json"
	"io"
	"log/slog"
	"mime/multipart"
	"net/http"
	"net/http/httptest"
	"os"
	"path/filepath"
	"strconv"
	"strings"
	"testing"
	"time"

	"github.com/ragil/myasistant/internal/store"
	"github.com/ragil/myasistant/internal/wa"
)

// loginCookie creates a session for the seeded admin account.
func loginCookie(t *testing.T, db *store.DB) *http.Cookie {
	t.Helper()
	sess, err := db.CreateSession(context.Background(), 1, time.Hour, "test", "127.0.0.1")
	if err != nil {
		t.Fatalf("CreateSession: %v", err)
	}
	return &http.Cookie{Name: sessionCookie, Value: sess.ID}
}

// uploadCall posts one multipart attachment the way the dashboard does.
func uploadCall(t *testing.T, ts *httptest.Server, cookie *http.Cookie, path, filename, caption string, data []byte) (int, string) {
	t.Helper()
	var body bytes.Buffer
	mw := multipart.NewWriter(&body)
	part, err := mw.CreateFormFile("file", filename)
	if err != nil {
		t.Fatalf("CreateFormFile: %v", err)
	}
	if _, err := part.Write(data); err != nil {
		t.Fatalf("write part: %v", err)
	}
	if caption != "" {
		_ = mw.WriteField("caption", caption)
	}
	if err := mw.Close(); err != nil {
		t.Fatalf("close multipart: %v", err)
	}

	req, _ := http.NewRequest(http.MethodPost, ts.URL+path, &body)
	req.Header.Set("Content-Type", mw.FormDataContentType())
	req.Header.Set("X-Requested-With", "fetch")
	req.AddCookie(cookie)
	res, err := http.DefaultClient.Do(req)
	if err != nil {
		t.Fatalf("POST %s: %v", path, err)
	}
	defer res.Body.Close()
	raw, _ := io.ReadAll(res.Body)
	return res.StatusCode, strings.TrimSpace(string(raw))
}

// storeMedia writes a file into the server's media directory and returns the
// media_path to record on a message row.
func storeMedia(t *testing.T, srv *Server, name string, data []byte) string {
	t.Helper()
	dir := filepath.Join(srv.cfg.MediaDir(), "2026-10")
	if err := os.MkdirAll(dir, 0o750); err != nil {
		t.Fatalf("MkdirAll: %v", err)
	}
	if err := os.WriteFile(filepath.Join(dir, name), data, 0o640); err != nil {
		t.Fatalf("WriteFile: %v", err)
	}
	return "2026-10/" + name
}

// saveMediaMessage stores one message row with an attachment.
func saveMediaMessage(t *testing.T, db *store.DB, c *store.Chat, waID, mediaType, mediaPath, meta string) *store.Message {
	t.Helper()
	m := &store.Message{
		DeviceID: c.DeviceID, ChatID: c.ID, ChatJID: c.JID, WAMessageID: waID,
		Body: "", MediaType: mediaType, MediaPath: mediaPath,
		Source: store.SourceIncoming, Status: "received", Timestamp: time.Now(),
	}
	if meta != "" {
		m.Meta = json.RawMessage(meta)
	}
	if err := db.SaveMessage(context.Background(), m); err != nil {
		t.Fatalf("SaveMessage: %v", err)
	}
	return m
}

func TestServeMessageMedia(t *testing.T) {
	srv, db := newTestServer(t)
	ts := httptest.NewServer(srv.Handler())
	defer ts.Close()

	c := seedChat(t, db)
	cookie := loginCookie(t, db)

	jpeg := append([]byte{0xFF, 0xD8, 0xFF, 0xE0}, make([]byte, 32)...)
	imgPath := storeMedia(t, srv, "foto.jpg", jpeg)
	img := saveMediaMessage(t, db, c, "IMG1", "image", imgPath,
		`{"file":{"name":"liburan.jpg","mime":"image/jpeg","size":36}}`)
	docPath := storeMedia(t, srv, "berkas.pdf", []byte("%PDF-1.7\n"))
	doc := saveMediaMessage(t, db, c, "DOC1", "document", docPath,
		`{"file":{"name":"tagihan \"oktober\".pdf","mime":"application/pdf","size":9}}`)

	get := func(id int64) *http.Response {
		t.Helper()
		// Deliberately without X-Requested-With: the dashboard points an
		// <img src> at this URL and a browser cannot add headers there.
		req, _ := http.NewRequest(http.MethodGet, ts.URL+"/api/messages/"+strconv.FormatInt(id, 10)+"/media", nil)
		req.AddCookie(cookie)
		res, err := http.DefaultClient.Do(req)
		if err != nil {
			t.Fatalf("GET media: %v", err)
		}
		return res
	}

	res := get(img.ID)
	body, _ := io.ReadAll(res.Body)
	_ = res.Body.Close()
	if res.StatusCode != http.StatusOK {
		t.Fatalf("gambar: status = %d (%s)", res.StatusCode, body)
	}
	if !bytes.Equal(body, jpeg) {
		t.Fatalf("isi berkas berubah: %d byte", len(body))
	}
	if got := res.Header.Get("Content-Type"); got != "image/jpeg" {
		t.Errorf("Content-Type = %q, mau image/jpeg", got)
	}
	if got := res.Header.Get("Content-Disposition"); !strings.HasPrefix(got, "inline") {
		t.Errorf("gambar harus tampil langsung, Content-Disposition = %q", got)
	}
	if got := res.Header.Get("Cache-Control"); !strings.Contains(got, "private") || strings.Contains(got, "no-store") {
		t.Errorf("Cache-Control = %q, mau cache privat", got)
	}
	if got := res.Header.Get("X-Content-Type-Options"); got != "nosniff" {
		t.Errorf("X-Content-Type-Options = %q", got)
	}

	res = get(doc.ID)
	_, _ = io.Copy(io.Discard, res.Body)
	_ = res.Body.Close()
	if res.StatusCode != http.StatusOK {
		t.Fatalf("dokumen: status = %d", res.StatusCode)
	}
	if got := res.Header.Get("Content-Type"); got != "application/pdf" {
		t.Errorf("Content-Type = %q, mau application/pdf", got)
	}
	disp := res.Header.Get("Content-Disposition")
	if !strings.HasPrefix(disp, "attachment") || !strings.Contains(disp, "oktober") {
		t.Errorf("dokumen harus diunduh dengan nama aslinya, Content-Disposition = %q", disp)
	}
	if strings.ContainsAny(disp, "\r\n") {
		t.Errorf("nama berkas menyelundupkan baris baru ke header: %q", disp)
	}
}

func TestServeMessageMediaRefusals(t *testing.T) {
	srv, db := newTestServer(t)
	ts := httptest.NewServer(srv.Handler())
	defer ts.Close()

	c := seedChat(t, db)
	cookie := loginCookie(t, db)

	// A secret that lives outside the media directory.
	secret := filepath.Join(t.TempDir(), "rahasia.txt")
	if err := os.WriteFile(secret, []byte("token rahasia"), 0o600); err != nil {
		t.Fatalf("WriteFile: %v", err)
	}

	plain := saveMediaMessage(t, db, c, "TXT1", "", "", "")
	escape := saveMediaMessage(t, db, c, "ESC1", "document", "../../../../etc/passwd", "")
	absolute := saveMediaMessage(t, db, c, "ABS1", "document", secret, "")
	missing := saveMediaMessage(t, db, c, "GONE1", "image", "2026-10/tidak-ada.jpg", "")

	cases := map[string]int64{
		"pesan tanpa lampiran":    plain.ID,
		"path keluar direktori":   escape.ID,
		"path absolut di luar":    absolute.ID,
		"berkas hilang dari disk": missing.ID,
	}
	for name, id := range cases {
		req, _ := http.NewRequest(http.MethodGet, ts.URL+"/api/messages/"+strconv.FormatInt(id, 10)+"/media", nil)
		req.AddCookie(cookie)
		res, err := http.DefaultClient.Do(req)
		if err != nil {
			t.Fatalf("%s: %v", name, err)
		}
		body, _ := io.ReadAll(res.Body)
		_ = res.Body.Close()
		if res.StatusCode != http.StatusNotFound {
			t.Errorf("%s: status = %d (%s), mau 404", name, res.StatusCode, body)
		}
		if bytes.Contains(body, []byte("rahasia")) || bytes.Contains(body, []byte("root:")) {
			t.Errorf("%s: isi berkas di luar direktori media bocor", name)
		}
	}

	// Anonymous callers never reach the file either.
	withMedia := saveMediaMessage(t, db, c, "OK1", "image", storeMedia(t, srv, "a.jpg", []byte("x")), "")
	res, err := http.Get(ts.URL + "/api/messages/" + strconv.FormatInt(withMedia.ID, 10) + "/media")
	if err != nil {
		t.Fatalf("GET anonim: %v", err)
	}
	_ = res.Body.Close()
	if res.StatusCode != http.StatusUnauthorized {
		t.Fatalf("tanpa sesi status = %d, mau 401", res.StatusCode)
	}
}

func TestSendChatMediaRejectsEmptyFile(t *testing.T) {
	srv, db := newTestServer(t)
	ts := httptest.NewServer(srv.Handler())
	defer ts.Close()

	c := seedChat(t, db)
	cookie := loginCookie(t, db)
	path := "/api/chats/" + strconv.FormatInt(c.ID, 10) + "/media"

	// An empty file is refused before the WhatsApp manager is ever consulted.
	code, body := uploadCall(t, ts, cookie, path, "kosong.pdf", "", nil)
	if code != http.StatusBadRequest {
		t.Fatalf("berkas kosong: status = %d (%s), mau 400", code, body)
	}
	if !strings.Contains(body, "kosong") {
		t.Errorf("pesan error tidak menjelaskan masalahnya: %s", body)
	}

	// A request without the file field at all is just as wrong.
	var buf bytes.Buffer
	mw := multipart.NewWriter(&buf)
	_ = mw.WriteField("caption", "tanpa berkas")
	_ = mw.Close()
	req, _ := http.NewRequest(http.MethodPost, ts.URL+path, &buf)
	req.Header.Set("Content-Type", mw.FormDataContentType())
	req.Header.Set("X-Requested-With", "fetch")
	req.AddCookie(cookie)
	res, err := http.DefaultClient.Do(req)
	if err != nil {
		t.Fatalf("POST: %v", err)
	}
	_ = res.Body.Close()
	if res.StatusCode != http.StatusBadRequest {
		t.Fatalf("tanpa field file: status = %d, mau 400", res.StatusCode)
	}
}

func TestSendChatMediaWithDisconnectedDevice(t *testing.T) {
	srv, db := newTestServer(t)
	// A real manager with no paired session: every send fails closed with
	// wa.ErrNotConnected, which the API has to turn into a 409.
	srv.wa = wa.New(wa.Options{
		DB:       db,
		Log:      slog.New(slog.NewTextHandler(io.Discard, nil)),
		MediaDir: srv.cfg.MediaDir(),
	})
	ts := httptest.NewServer(srv.Handler())
	defer ts.Close()

	c := seedChat(t, db)
	cookie := loginCookie(t, db)
	path := "/api/chats/" + strconv.FormatInt(c.ID, 10) + "/media"

	jpeg := append([]byte{0xFF, 0xD8, 0xFF, 0xE0, 0x00, 0x10, 'J', 'F', 'I', 'F'}, make([]byte, 32)...)
	code, body := uploadCall(t, ts, cookie, path, "foto.jpg", "halo", jpeg)
	if code != http.StatusConflict {
		t.Fatalf("gambar: status = %d (%s), mau 409", code, body)
	}
	if !strings.Contains(body, "belum terhubung") {
		t.Errorf("pesan error tidak menyebut perangkat yang belum terhubung: %s", body)
	}

	code, body = uploadCall(t, ts, cookie, path, "tagihan.pdf", "", []byte("%PDF-1.7\n1 0 obj\n"))
	if code != http.StatusConflict {
		t.Fatalf("dokumen: status = %d (%s), mau 409", code, body)
	}

	// Nothing was sent, so nothing may have been stored or written.
	msgs, err := db.ListMessages(context.Background(), c.ID, 10, 0)
	if err != nil {
		t.Fatalf("ListMessages: %v", err)
	}
	if len(msgs) != 0 {
		t.Fatalf("pengiriman gagal tetap menyimpan %d pesan", len(msgs))
	}
}

func TestSendChatMediaNeedsFetchHeader(t *testing.T) {
	srv, db := newTestServer(t)
	ts := httptest.NewServer(srv.Handler())
	defer ts.Close()

	c := seedChat(t, db)
	cookie := loginCookie(t, db)

	var buf bytes.Buffer
	mw := multipart.NewWriter(&buf)
	part, _ := mw.CreateFormFile("file", "foto.jpg")
	_, _ = part.Write([]byte("isi"))
	_ = mw.Close()

	req, _ := http.NewRequest(http.MethodPost, ts.URL+"/api/chats/"+strconv.FormatInt(c.ID, 10)+"/media", &buf)
	req.Header.Set("Content-Type", mw.FormDataContentType())
	req.AddCookie(cookie) // no X-Requested-With
	res, err := http.DefaultClient.Do(req)
	if err != nil {
		t.Fatalf("POST: %v", err)
	}
	_ = res.Body.Close()
	if res.StatusCode != http.StatusForbidden {
		t.Fatalf("status = %d, mau 403", res.StatusCode)
	}
}

// A video is played by the browser's own <video> element, which needs the
// bytes inline and seekable; its poster frame has an endpoint of its own that
// still answers when the video itself was never downloaded.
func TestServeVideoInlineAndThumb(t *testing.T) {
	srv, db := newTestServer(t)
	ts := httptest.NewServer(srv.Handler())
	defer ts.Close()

	c := seedChat(t, db)
	cookie := loginCookie(t, db)

	mp4 := append([]byte{0, 0, 0, 0x18, 'f', 't', 'y', 'p', 'm', 'p', '4', '2'}, make([]byte, 64)...)
	vidPath := storeMedia(t, srv, "klip.mp4", mp4)
	jpeg := append([]byte{0xFF, 0xD8, 0xFF, 0xE0}, make([]byte, 16)...)
	thumbPath := storeMedia(t, srv, "klip-thumb.jpg", jpeg)
	vid := saveMediaMessage(t, db, c, "VID1", "video", vidPath,
		`{"file":{"name":"klip.mp4","mime":"video/mp4","size":76,"thumb":"`+thumbPath+`"}}`)
	// Too large to download: no media_path, but the poster was kept.
	big := saveMediaMessage(t, db, c, "VID2", "video", "",
		`{"file":{"name":"besar.mp4","mime":"video/mp4","size":99000000,"state":"too_large","too_large":true,"thumb":"`+thumbPath+`"}}`)
	// A plain document has no poster at all.
	docPath := storeMedia(t, srv, "berkas2.pdf", []byte("%PDF-1.7\n"))
	doc := saveMediaMessage(t, db, c, "DOC2", "document", docPath,
		`{"file":{"name":"a.pdf","mime":"application/pdf","size":9}}`)

	get := func(path string, hdr map[string]string) *http.Response {
		t.Helper()
		req, _ := http.NewRequest(http.MethodGet, ts.URL+path, nil)
		for k, v := range hdr {
			req.Header.Set(k, v)
		}
		req.AddCookie(cookie)
		res, err := http.DefaultClient.Do(req)
		if err != nil {
			t.Fatalf("GET %s: %v", path, err)
		}
		return res
	}
	mediaPath := func(id int64) string { return "/api/messages/" + strconv.FormatInt(id, 10) + "/media" }

	res := get(mediaPath(vid.ID), nil)
	body, _ := io.ReadAll(res.Body)
	_ = res.Body.Close()
	if res.StatusCode != http.StatusOK || !bytes.Equal(body, mp4) {
		t.Fatalf("video: status = %d, %d byte", res.StatusCode, len(body))
	}
	if got := res.Header.Get("Content-Type"); got != "video/mp4" {
		t.Errorf("Content-Type = %q, mau video/mp4", got)
	}
	if got := res.Header.Get("Content-Disposition"); !strings.HasPrefix(got, "inline") {
		t.Errorf("video harus diputar di tempat, Content-Disposition = %q", got)
	}
	if got := res.Header.Get("Accept-Ranges"); got != "bytes" {
		t.Errorf("pemutar perlu seek, Accept-Ranges = %q", got)
	}

	// Seeking: a range request is honoured.
	res = get(mediaPath(vid.ID), map[string]string{"Range": "bytes=8-11"})
	body, _ = io.ReadAll(res.Body)
	_ = res.Body.Close()
	if res.StatusCode != http.StatusPartialContent || string(body) != "mp42" {
		t.Errorf("range: status = %d, body = %q", res.StatusCode, body)
	}

	// The poster, for a stored video and for one that was refused.
	for _, id := range []int64{vid.ID, big.ID} {
		res = get(mediaPath(id)+"/thumb", nil)
		body, _ = io.ReadAll(res.Body)
		_ = res.Body.Close()
		if res.StatusCode != http.StatusOK || !bytes.Equal(body, jpeg) {
			t.Fatalf("thumb %d: status = %d, %d byte", id, res.StatusCode, len(body))
		}
		if got := res.Header.Get("Content-Type"); got != "image/jpeg" {
			t.Errorf("thumb Content-Type = %q", got)
		}
		if got := res.Header.Get("Content-Disposition"); !strings.HasPrefix(got, "inline") {
			t.Errorf("thumb Content-Disposition = %q", got)
		}
	}
	// The refused video itself is still absent.
	res = get(mediaPath(big.ID), nil)
	_, _ = io.Copy(io.Discard, res.Body)
	_ = res.Body.Close()
	if res.StatusCode != http.StatusNotFound {
		t.Errorf("video terlalu besar: status = %d, mau 404", res.StatusCode)
	}
	// No poster for a document.
	res = get(mediaPath(doc.ID)+"/thumb", nil)
	_, _ = io.Copy(io.Discard, res.Body)
	_ = res.Body.Close()
	if res.StatusCode != http.StatusNotFound {
		t.Errorf("thumb dokumen: status = %d, mau 404", res.StatusCode)
	}
	// And never without a session.
	res, err := http.Get(ts.URL + mediaPath(vid.ID) + "/thumb")
	if err != nil {
		t.Fatal(err)
	}
	_, _ = io.Copy(io.Discard, res.Body)
	_ = res.Body.Close()
	if res.StatusCode == http.StatusOK {
		t.Errorf("thumb tanpa sesi: status = %d", res.StatusCode)
	}
}
