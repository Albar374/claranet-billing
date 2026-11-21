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

// memoryAPI wires a server, a session and one chat with memory already in it.
func memoryAPI(t *testing.T) (*httptest.Server, *http.Cookie, *store.DB, *store.Chat) {
	t.Helper()
	srv, db := newTestServer(t)
	ts := httptest.NewServer(srv.Handler())
	t.Cleanup(ts.Close)

	ctx := context.Background()
	c := seedChat(t, db)
	sess, err := db.CreateSession(ctx, 1, time.Hour, "test", "127.0.0.1")
	if err != nil {
		t.Fatalf("CreateSession: %v", err)
	}
	return ts, &http.Cookie{Name: sessionCookie, Value: sess.ID}, db, c
}

func memPath(c *store.Chat, suffix string) string {
	return "/api/chats/" + strconv.FormatInt(c.ID, 10) + "/memory" + suffix
}

// Memory only the model can see is memory nobody can correct, so the panel has
// to show what is remembered and the form has to offer the same closed set of
// keys the summariser is given.
func TestChatMemoryIsReadableAndCorrectable(t *testing.T) {
	ts, cookie, db, c := memoryAPI(t)
	ctx := context.Background()

	if err := db.SaveChatMemory(ctx, &store.ChatMemory{ChatID: c.ID,
		Summary: "Koneksi lambat sejak Selasa.", UptoID: 12, Turns: 20}); err != nil {
		t.Fatalf("SaveChatMemory: %v", err)
	}
	if err := db.PutChatFact(ctx, c.ID, "paket", "20 Mbps", store.FactSourceAI); err != nil {
		t.Fatalf("PutChatFact: %v", err)
	}

	code, body := apiCall(t, ts, cookie, http.MethodGet, memPath(c, ""), "")
	if code != http.StatusOK {
		t.Fatalf("GET memory status = %d (%s)", code, body)
	}
	var got struct {
		Summary string `json:"summary"`
		Turns   int    `json:"turns"`
		Enabled bool   `json:"enabled"`
		Updated string `json:"updated_at"`
		Facts   []struct {
			Key, Value, Source string
		} `json:"facts"`
		Keys []struct {
			Key, What string
		} `json:"keys"`
	}
	if err := json.Unmarshal([]byte(body), &got); err != nil {
		t.Fatalf("decode: %v (%s)", err, body)
	}
	if got.Summary != "Koneksi lambat sejak Selasa." || got.Turns != 20 || !got.Enabled {
		t.Errorf("payload = %+v", got)
	}
	if got.Updated == "" {
		t.Error("the panel has no way to show how old a summary is")
	}
	if len(got.Facts) != 1 || got.Facts[0].Key != "paket" {
		t.Fatalf("facts = %+v", got.Facts)
	}
	if len(got.Keys) == 0 {
		t.Fatal("the form was given no keys to offer")
	}
	// The dashboard must not invent keys of its own: the list has to be the
	// one the summariser writes against.
	for _, k := range got.Keys {
		if k.Key == "" || k.What == "" {
			t.Errorf("key option is incomplete: %+v", k)
		}
	}

	// An operator correction is stored, and stored as theirs.
	code, body = apiCall(t, ts, cookie, http.MethodPost, memPath(c, "/facts"),
		`{"key":"paket","value":"50 Mbps bisnis"}`)
	if code != http.StatusOK {
		t.Fatalf("POST fact status = %d (%s)", code, body)
	}
	facts, _ := db.ChatFacts(ctx, c.ID)
	if len(facts) != 1 || facts[0].Value != "50 Mbps bisnis" || facts[0].Source != store.FactSourceOperator {
		t.Fatalf("the correction was not stored as the operator's: %+v", facts)
	}

	// A key outside the closed set is refused rather than quietly stored,
	// because a note the summariser never writes is a note nothing maintains.
	code, body = apiCall(t, ts, cookie, http.MethodPost, memPath(c, "/facts"),
		`{"key":"warna_favorit","value":"biru"}`)
	if code != http.StatusBadRequest {
		t.Errorf("an unknown key was accepted: %d (%s)", code, body)
	}

	// And one note can be removed on its own.
	code, body = apiCall(t, ts, cookie, http.MethodDelete, memPath(c, "/facts/paket"), "")
	if code != http.StatusOK {
		t.Fatalf("DELETE fact status = %d (%s)", code, body)
	}
	if facts, _ = db.ChatFacts(ctx, c.ID); len(facts) != 0 {
		t.Errorf("the note survived its delete: %+v", facts)
	}
}

// "Forget" is about the derived memory. The transcript is the record of what
// was actually said, and deleting it is a different act with a different
// button.
func TestForgetChatKeepsTheTranscript(t *testing.T) {
	ts, cookie, db, c := memoryAPI(t)
	ctx := context.Background()

	if err := db.SaveMessage(ctx, &store.Message{DeviceID: c.DeviceID, ChatID: c.ID,
		ChatJID: c.JID, Body: "halo", Source: store.SourceIncoming}); err != nil {
		t.Fatalf("SaveMessage: %v", err)
	}
	_ = db.SaveChatMemory(ctx, &store.ChatMemory{ChatID: c.ID, Summary: "ringkasan", UptoID: 3, Turns: 5})
	_ = db.PutChatFact(ctx, c.ID, "lokasi", "ODP depan masjid", store.FactSourceOperator)

	code, body := apiCall(t, ts, cookie, http.MethodDelete, memPath(c, ""), "")
	if code != http.StatusOK {
		t.Fatalf("DELETE memory status = %d (%s)", code, body)
	}
	if !strings.Contains(body, `"summary":""`) {
		t.Errorf("the response still carries a summary: %s", body)
	}
	if m, _ := db.ChatMemoryFor(ctx, c.ID); m.Summary != "" || m.UptoID != 0 {
		t.Errorf("memory survived: %+v", m)
	}
	if f, _ := db.ChatFacts(ctx, c.ID); len(f) != 0 {
		t.Errorf("notes survived: %+v", f)
	}
	msgs, err := db.ListMessages(ctx, c.ID, 10, 0)
	if err != nil || len(msgs) != 1 {
		t.Fatalf("messages = %d (err=%v); forgetting must not delete the transcript", len(msgs), err)
	}
}

// Refreshing needs the AI engine. Without one the dashboard has to say so
// rather than appear to work.
func TestRefreshMemoryWithoutEngine(t *testing.T) {
	ts, cookie, _, c := memoryAPI(t)

	code, body := apiCall(t, ts, cookie, http.MethodPost, memPath(c, "/refresh"), "")
	if code != http.StatusServiceUnavailable {
		t.Fatalf("status = %d (%s), want 503", code, body)
	}
	if !strings.Contains(body, "AI") {
		t.Errorf("the message does not say what is missing: %s", body)
	}
}

func TestChatMemoryRequiresASession(t *testing.T) {
	ts, _, _, c := memoryAPI(t)

	req, _ := http.NewRequest(http.MethodGet, ts.URL+memPath(c, ""), nil)
	req.Header.Set("X-Requested-With", "fetch")
	res, err := http.DefaultClient.Do(req)
	if err != nil {
		t.Fatalf("GET: %v", err)
	}
	defer res.Body.Close()
	if res.StatusCode != http.StatusUnauthorized {
		t.Fatalf("status = %d, want 401: what a customer said is not public", res.StatusCode)
	}
}
