package httpapi

import (
	"context"
	"encoding/json"
	"net/http"
	"net/http/httptest"
	"strconv"
	"strings"
	"testing"
	"time"

	"github.com/ragil/myasistant/internal/store"
)

// TestFinishChat closes one conversation that has everything open at once:
// a follow-up, an escalation, a manual takeover and an unread badge.
func TestFinishChat(t *testing.T) {
	srv, db := newTestServer(t)
	ts := httptest.NewServer(srv.Handler())
	defer ts.Close()
	cookie := loginCookie(t, db)
	ctx := context.Background()
	c := seedChat(t, db)

	// The check already came back, so this chat really is finishable; the
	// unchecked case is TestFinishChatStillChecking below.
	checked := time.Now()
	f := &store.Followup{
		ChatID: c.ID, DeviceID: c.DeviceID, ChatJID: c.JID,
		CustomerName: "Budi", Issue: "Internet mati", Source: "manual",
		CheckedAt: &checked, SystemCheck: "PPPoE online, redaman -24 dBm",
	}
	if err := db.CreateFollowup(ctx, f); err != nil {
		t.Fatalf("CreateFollowup: %v", err)
	}
	e := &store.Escalation{
		ChatID: c.ID, DeviceID: c.DeviceID, ChatJID: c.JID, ChatName: c.Name,
		Reason: "marah", Summary: "Pelanggan minta teknisi", Recipients: "628999",
	}
	if err := db.CreateEscalation(ctx, e); err != nil {
		t.Fatalf("CreateEscalation: %v", err)
	}
	if err := db.SetChatAIMode(ctx, c.ID, store.AIModeManual, "admin", nil); err != nil {
		t.Fatalf("SetChatAIMode: %v", err)
	}
	if err := db.SaveMessage(ctx, &store.Message{
		DeviceID: c.DeviceID, ChatID: c.ID, ChatJID: c.JID, Body: "halo", Source: "wa",
	}); err != nil {
		t.Fatalf("SaveMessage: %v", err)
	}

	path := "/api/chats/" + strconv.FormatInt(c.ID, 10) + "/finish"
	code, resp := apiCall(t, ts, cookie, http.MethodPost, path, `{"note":"Sudah ditangani teknisi"}`)
	if code != http.StatusOK {
		t.Fatalf("finish: %d %s", code, resp)
	}
	var out struct {
		Followup   bool        `json:"followup"`
		Escalation bool        `json:"escalation"`
		Released   bool        `json:"released"`
		Chat       *store.Chat `json:"chat"`
	}
	if err := json.Unmarshal([]byte(resp), &out); err != nil {
		t.Fatalf("decode: %v (%s)", err, resp)
	}
	if !out.Followup || !out.Escalation || !out.Released {
		t.Fatalf("hasil = %+v, mau semuanya true (%s)", out, resp)
	}
	if out.Chat == nil || out.Chat.AIMode != store.AIModeAuto || out.Chat.Unread != 0 {
		t.Fatalf("chat setelah selesai = %+v", out.Chat)
	}

	// The three rows really moved, and the operator's own words were kept.
	if open, err := db.OpenFollowupForChat(ctx, c.ID); err != nil || open != nil {
		t.Fatalf("tindak lanjut masih terbuka: %+v %v", open, err)
	}
	if open, err := db.OpenEscalationForChat(ctx, c.ID); err != nil || open != nil {
		t.Fatalf("eskalasi masih terbuka: %+v %v", open, err)
	}
	got, err := db.FollowupByID(ctx, f.ID)
	if err != nil {
		t.Fatalf("FollowupByID: %v", err)
	}
	if got.Status != store.FollowupDone || !strings.Contains(got.Note, "Sudah ditangani teknisi") {
		t.Fatalf("tindak lanjut = %q / %q", got.Status, got.Note)
	}

	// Nothing is archived or deleted: the chat and its message stay put.
	msgs, err := db.ListMessages(ctx, c.ID, 10, 0)
	if err != nil || len(msgs) != 1 {
		t.Fatalf("pesan = %d (%v), chat tidak boleh dihapus", len(msgs), err)
	}

	// Finishing an already-finished chat is a no-op, not an error: an operator
	// clicking twice must not see a failure.
	code, resp = apiCall(t, ts, cookie, http.MethodPost, path, "")
	if code != http.StatusOK || !strings.Contains(resp, `"followup":false`) ||
		!strings.Contains(resp, `"escalation":false`) || !strings.Contains(resp, `"released":false`) {
		t.Fatalf("finish kedua: %d %s", code, resp)
	}
	if code, resp = apiCall(t, ts, cookie, http.MethodPost, "/api/chats/99999/finish", ""); code != http.StatusNotFound {
		t.Fatalf("chat asing: %d %s", code, resp)
	}
}

// TestChatMentions resolves tagged numbers only when the device saved a name
// for them, and never invents one from the sender's own push name.
func TestChatMentions(t *testing.T) {
	srv, db := newTestServer(t)
	ts := httptest.NewServer(srv.Handler())
	defer ts.Close()
	cookie := loginCookie(t, db)
	ctx := context.Background()
	c := seedChat(t, db)

	if err := db.UpsertContact(ctx, c.DeviceID, "628111222333@s.whatsapp.net", "Budi Santoso", "budi hp", "628111222333"); err != nil {
		t.Fatalf("UpsertContact tersimpan: %v", err)
	}
	// Saved with a push name but no name of our own: must stay unresolved.
	if err := db.UpsertContact(ctx, c.DeviceID, "628444555666@s.whatsapp.net", "", "Orang Lain", "628444555666"); err != nil {
		t.Fatalf("UpsertContact push: %v", err)
	}
	if err := db.SaveMessage(ctx, &store.Message{
		DeviceID: c.DeviceID, ChatID: c.ID, ChatJID: c.JID, Source: "wa",
		Body: "@628111222333 tolong cek, @628444555666 juga, cc @628777888999 dan @12",
	}); err != nil {
		t.Fatalf("SaveMessage: %v", err)
	}

	code, resp := apiCall(t, ts, cookie, http.MethodGet,
		"/api/chats/"+strconv.FormatInt(c.ID, 10)+"/mentions", "")
	if code != http.StatusOK {
		t.Fatalf("mentions: %d %s", code, resp)
	}
	var out struct {
		Mentions map[string]string `json:"mentions"`
	}
	if err := json.Unmarshal([]byte(resp), &out); err != nil {
		t.Fatalf("decode: %v (%s)", err, resp)
	}
	if out.Mentions["628111222333"] != "Budi Santoso" {
		t.Fatalf("kontak tersimpan tidak terbaca: %v", out.Mentions)
	}
	for _, d := range []string{"628444555666", "628777888999", "12"} {
		if _, ok := out.Mentions[d]; ok {
			t.Fatalf("%s tidak boleh punya nama: %v", d, out.Mentions)
		}
	}

	// A contact belonging to another device never leaks into this chat.
	other := &store.Device{Name: "Lain", Status: store.DeviceConnected}
	if err := db.CreateDevice(ctx, other); err != nil {
		t.Fatalf("CreateDevice: %v", err)
	}
	if err := db.UpsertContact(ctx, other.ID, "628777888999@s.whatsapp.net", "Bukan Kontak Kita", "", "628777888999"); err != nil {
		t.Fatalf("UpsertContact lain: %v", err)
	}
	code, resp = apiCall(t, ts, cookie, http.MethodGet,
		"/api/chats/"+strconv.FormatInt(c.ID, 10)+"/mentions", "")
	if code != http.StatusOK || strings.Contains(resp, "Bukan Kontak Kita") {
		t.Fatalf("kontak perangkat lain ikut terbawa: %d %s", code, resp)
	}
}

// TestFinishChatStillChecking is the rule the operator asked for: a chat whose
// check has not come back is not closed, it is marked as being worked on.
func TestFinishChatStillChecking(t *testing.T) {
	srv, db := newTestServer(t)
	ts := httptest.NewServer(srv.Handler())
	defer ts.Close()
	cookie := loginCookie(t, db)
	ctx := context.Background()
	c := seedChat(t, db)

	f := &store.Followup{
		ChatID: c.ID, DeviceID: c.DeviceID, ChatJID: c.JID,
		CustomerName: "Budi", Issue: "Internet mati", Source: "ai",
		SystemCheck: "Belum ada pengecekan sistem",
	}
	if err := db.CreateFollowup(ctx, f); err != nil {
		t.Fatalf("CreateFollowup: %v", err)
	}
	e := &store.Escalation{
		ChatID: c.ID, DeviceID: c.DeviceID, ChatJID: c.JID, ChatName: c.Name,
		Reason: "marah", Summary: "Minta teknisi", Recipients: "628999",
	}
	if err := db.CreateEscalation(ctx, e); err != nil {
		t.Fatalf("CreateEscalation: %v", err)
	}
	if err := db.SetChatAIMode(ctx, c.ID, store.AIModeManual, "admin", nil); err != nil {
		t.Fatalf("SetChatAIMode: %v", err)
	}

	path := "/api/chats/" + strconv.FormatInt(c.ID, 10) + "/finish"
	code, resp := apiCall(t, ts, cookie, http.MethodPost, path, "")
	if code != http.StatusOK || !strings.Contains(resp, `"mode":"progress"`) {
		t.Fatalf("pengecekan belum selesai: %d %s", code, resp)
	}
	got, err := db.FollowupByID(ctx, f.ID)
	if err != nil {
		t.Fatalf("FollowupByID: %v", err)
	}
	if got.Status != store.FollowupProgress {
		t.Fatalf("status tindak lanjut = %q, mau progress", got.Status)
	}
	// Nothing was closed and nobody was released: the chat is still live.
	if open, err := db.OpenEscalationForChat(ctx, c.ID); err != nil || open == nil {
		t.Fatalf("eskalasi ikut ditutup: %+v %v", open, err)
	}
	fresh, err := db.ChatByID(ctx, c.ID)
	if err != nil {
		t.Fatalf("ChatByID: %v", err)
	}
	if fresh.AIMode != store.AIModeManual {
		t.Fatalf("chat dilepas padahal masih diproses: %q", fresh.AIMode)
	}

	// Clicking again with force closes it, so a check that never returns
	// cannot trap the conversation.
	code, resp = apiCall(t, ts, cookie, http.MethodPost, path, `{"force":true,"note":"Pelanggan tidak bisa dihubungi"}`)
	if code != http.StatusOK || !strings.Contains(resp, `"mode":"done"`) ||
		!strings.Contains(resp, `"followup":true`) || !strings.Contains(resp, `"escalation":true`) {
		t.Fatalf("tutup paksa: %d %s", code, resp)
	}
	if open, err := db.OpenFollowupForChat(ctx, c.ID); err != nil || open != nil {
		t.Fatalf("tindak lanjut masih terbuka setelah tutup paksa: %+v %v", open, err)
	}

	// And a check result arriving makes the ordinary button close it.
	c2 := seedChat2(t, db)
	f2 := &store.Followup{ChatID: c2.ID, DeviceID: c2.DeviceID, ChatJID: c2.JID, Issue: "Lambat", Source: "ai"}
	if err := db.CreateFollowup(ctx, f2); err != nil {
		t.Fatalf("CreateFollowup 2: %v", err)
	}
	path2 := "/api/chats/" + strconv.FormatInt(c2.ID, 10) + "/finish"
	if code, resp = apiCall(t, ts, cookie, http.MethodPost, path2, ""); !strings.Contains(resp, `"mode":"progress"`) {
		t.Fatalf("tanpa hasil pengecekan: %d %s", code, resp)
	}
	now := time.Now()
	f2.CheckedAt = &now
	f2.SystemCheck = "Redaman -27 dBm, online"
	f2.Status = store.FollowupProgress
	if err := db.UpdateFollowup(ctx, f2); err != nil {
		t.Fatalf("UpdateFollowup: %v", err)
	}
	if code, resp = apiCall(t, ts, cookie, http.MethodPost, path2, ""); code != http.StatusOK ||
		!strings.Contains(resp, `"mode":"done"`) || !strings.Contains(resp, `"followup":true`) {
		t.Fatalf("setelah hasil pengecekan ada: %d %s", code, resp)
	}
}

// seedChat2 is a second chat on its own device, so two finish flows in one
// test do not share a follow-up.
func seedChat2(t *testing.T, db *store.DB) *store.Chat {
	t.Helper()
	ctx := context.Background()
	dev := &store.Device{Name: "Uji 2", Status: store.DeviceConnected}
	if err := db.CreateDevice(ctx, dev); err != nil {
		t.Fatalf("CreateDevice: %v", err)
	}
	c, err := db.EnsureChat(ctx, dev.ID, "628222@s.whatsapp.net", "Sari", false)
	if err != nil {
		t.Fatalf("EnsureChat: %v", err)
	}
	return c
}
