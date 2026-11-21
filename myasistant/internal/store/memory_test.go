package store

import (
	"context"
	"errors"
	"strconv"
	"strings"
	"testing"
)

// memFixture is one device with two chats, so every test here can check that
// memory written for one conversation stays out of the other.
func memFixture(t *testing.T) (*DB, *Chat, *Chat) {
	t.Helper()
	ctx := context.Background()
	db := testDB(t)
	dev := &Device{Name: "CS", Status: DeviceConnected, AutoReply: true, ReplyPrivate: true}
	if err := db.CreateDevice(ctx, dev); err != nil {
		t.Fatalf("create device: %v", err)
	}
	a, err := db.EnsureChat(ctx, dev.ID, "6281111@s.whatsapp.net", "Budi", false)
	if err != nil {
		t.Fatalf("ensure chat a: %v", err)
	}
	b, err := db.EnsureChat(ctx, dev.ID, "120363@g.us", "Tim Ops", true)
	if err != nil {
		t.Fatalf("ensure chat b: %v", err)
	}
	return db, a, b
}

func TestChatMemoryRoundTrip(t *testing.T) {
	ctx := context.Background()
	db, chat, other := memFixture(t)

	// A chat that was never summarised reads as empty, not as an error: every
	// caller wants to read memory the same way on the first message.
	got, err := db.ChatMemoryFor(ctx, chat.ID)
	if err != nil {
		t.Fatalf("empty memory should not be an error: %v", err)
	}
	if got.Summary != "" || got.UptoID != 0 || got.Turns != 0 {
		t.Fatalf("expected a zero memory, got %+v", got)
	}

	m := &ChatMemory{ChatID: chat.ID, Summary: "  Pelanggan mengeluh koneksi lambat sejak Selasa.  ", UptoID: 42, Turns: 20}
	if err := db.SaveChatMemory(ctx, m); err != nil {
		t.Fatalf("save: %v", err)
	}
	got, err = db.ChatMemoryFor(ctx, chat.ID)
	if err != nil {
		t.Fatalf("read back: %v", err)
	}
	if got.Summary != "Pelanggan mengeluh koneksi lambat sejak Selasa." {
		t.Fatalf("summary not trimmed: %q", got.Summary)
	}
	if got.UptoID != 42 || got.Turns != 20 {
		t.Fatalf("got upto=%d turns=%d", got.UptoID, got.Turns)
	}
	if got.Updated.IsZero() {
		t.Error("updated_at was not stamped")
	}

	// The second run replaces the first rather than accumulating rows.
	m.Summary, m.UptoID, m.Turns = "Sudah dibantu, normal kembali.", 64, 40
	if err := db.SaveChatMemory(ctx, m); err != nil {
		t.Fatalf("second save: %v", err)
	}
	got, _ = db.ChatMemoryFor(ctx, chat.ID)
	if got.Summary != "Sudah dibantu, normal kembali." || got.UptoID != 64 {
		t.Fatalf("second save did not replace the first: %+v", got)
	}

	// And it belongs to one conversation only.
	if o, _ := db.ChatMemoryFor(ctx, other.ID); o.Summary != "" {
		t.Fatalf("memory leaked into another chat: %q", o.Summary)
	}
}

// The summary is read into every prompt, so its length is a recurring cost and
// has to be bounded by the store rather than trusted to the writer.
func TestSaveChatMemoryClampsSummary(t *testing.T) {
	ctx := context.Background()
	db, chat, _ := memFixture(t)

	long := strings.Repeat("é", MaxChatSummaryLen+500)
	if err := db.SaveChatMemory(ctx, &ChatMemory{ChatID: chat.ID, Summary: long}); err != nil {
		t.Fatalf("save: %v", err)
	}
	got, _ := db.ChatMemoryFor(ctx, chat.ID)
	if n := len([]rune(got.Summary)); n > MaxChatSummaryLen {
		t.Fatalf("summary kept %d runes, cap is %d", n, MaxChatSummaryLen)
	}
	// Cut by runes, not bytes: a byte cut would leave half a character.
	if !strings.HasPrefix(got.Summary, "é") || strings.Contains(got.Summary, "�") {
		t.Fatalf("multi-byte text was cut mid-character: %q", got.Summary[:8])
	}

	if err := db.SaveChatMemory(ctx, &ChatMemory{Summary: "tanpa chat"}); err == nil {
		t.Error("memory without a chat id should be refused")
	}
}

func TestChatFactsLifecycle(t *testing.T) {
	ctx := context.Background()
	db, chat, other := memFixture(t)

	if err := db.PutChatFact(ctx, chat.ID, "Paket", "  20   Mbps\nrumah ", FactSourceAI); err != nil {
		t.Fatalf("put: %v", err)
	}
	facts, err := db.ChatFacts(ctx, chat.ID)
	if err != nil {
		t.Fatalf("list: %v", err)
	}
	if len(facts) != 1 {
		t.Fatalf("facts = %d, want 1", len(facts))
	}
	// The key is folded to lower case and the value to one line, because both
	// are displayed in a table and read back into a prompt.
	if facts[0].Key != "paket" || facts[0].Value != "20 Mbps rumah" {
		t.Fatalf("not normalised: %+v", facts[0])
	}
	if facts[0].Source != FactSourceAI {
		t.Fatalf("source = %q", facts[0].Source)
	}

	// Writing the same key again updates it instead of adding a second note.
	if err := db.PutChatFact(ctx, chat.ID, "paket", "50 Mbps", FactSourceOperator); err != nil {
		t.Fatalf("update: %v", err)
	}
	facts, _ = db.ChatFacts(ctx, chat.ID)
	if len(facts) != 1 || facts[0].Value != "50 Mbps" || facts[0].Source != FactSourceOperator {
		t.Fatalf("update did not replace the note: %+v", facts)
	}

	// The summariser may not rewrite what a human corrected: a note that
	// turns itself back after an operator fixed it makes the whole panel
	// untrustworthy.
	if err := db.PutChatFact(ctx, chat.ID, "paket", "10 Mbps", FactSourceAI); err != nil {
		t.Fatalf("ai write over an operator note: %v", err)
	}
	facts, _ = db.ChatFacts(ctx, chat.ID)
	if len(facts) != 1 || facts[0].Value != "50 Mbps" || facts[0].Source != FactSourceOperator {
		t.Fatalf("the model overwrote an operator note: %+v", facts)
	}
	// But a human may always correct it again, and may hand the key back to
	// the assistant by deleting the note.
	if err := db.PutChatFact(ctx, chat.ID, "paket", "100 Mbps", FactSourceOperator); err != nil {
		t.Fatalf("operator rewrite: %v", err)
	}
	facts, _ = db.ChatFacts(ctx, chat.ID)
	if facts[0].Value != "100 Mbps" {
		t.Fatalf("an operator could not correct their own note: %+v", facts)
	}

	// An empty value is how the summariser says "no longer true".
	if err := db.PutChatFact(ctx, chat.ID, "paket", "   ", FactSourceAI); err != nil {
		t.Fatalf("clear: %v", err)
	}
	// Deleting is not overwriting: a note the model knows is no longer true
	// goes away whoever wrote it, or a stale operator note could never be
	// retired at all.
	if facts, _ = db.ChatFacts(ctx, chat.ID); len(facts) != 0 {
		t.Fatalf("empty value should delete the note, got %+v", facts)
	}

	// Keys are identifiers, not free text: they end up as column labels.
	for _, bad := range []string{"", "a", "Paket Saya", "paket-saya", "1paket", strings.Repeat("x", 40)} {
		if err := db.PutChatFact(ctx, chat.ID, bad, "x", FactSourceAI); !errors.Is(err, ErrFactKey) {
			t.Errorf("key %q was accepted (err=%v)", bad, err)
		}
	}
	if err := db.PutChatFact(ctx, 0, "paket", "x", FactSourceAI); err == nil {
		t.Error("a note without a chat id should be refused")
	}

	// Notes are per conversation.
	if f, _ := db.ChatFacts(ctx, other.ID); len(f) != 0 {
		t.Fatalf("notes leaked into another chat: %+v", f)
	}
}

// The note list rides in every prompt, so the budget is enforced where the
// write happens -- no caller can grow the prompt by forgetting to trim.
func TestPutChatFactEvictsOldestPastTheCap(t *testing.T) {
	ctx := context.Background()
	db, chat, _ := memFixture(t)

	for i := 0; i < MaxChatFacts+5; i++ {
		key := "k" + strconv.Itoa(i)
		if err := db.PutChatFact(ctx, chat.ID, key, "nilai "+strconv.Itoa(i), FactSourceAI); err != nil {
			t.Fatalf("put %s: %v", key, err)
		}
	}
	facts, _ := db.ChatFacts(ctx, chat.ID)
	if len(facts) != MaxChatFacts {
		t.Fatalf("facts = %d, want the cap %d", len(facts), MaxChatFacts)
	}
	// The newest survive.
	last := "k" + strconv.Itoa(MaxChatFacts+4)
	found := false
	for _, f := range facts {
		if f.Key == "k0" {
			t.Error("the oldest note should have been evicted")
		}
		if f.Key == last {
			found = true
		}
		if n := len([]rune(f.Value)); n > MaxFactValueLen {
			t.Errorf("note %s kept %d runes", f.Key, n)
		}
	}
	if !found {
		t.Errorf("the newest note %s is missing", last)
	}
}

func TestForgetChatKeepsTheMessages(t *testing.T) {
	ctx := context.Background()
	db, chat, _ := memFixture(t)

	if err := db.SaveMessage(ctx, &Message{DeviceID: chat.DeviceID, ChatID: chat.ID, ChatJID: chat.JID, Body: "halo"}); err != nil {
		t.Fatalf("save message: %v", err)
	}
	_ = db.SaveChatMemory(ctx, &ChatMemory{ChatID: chat.ID, Summary: "ringkasan", UptoID: 1, Turns: 1})
	_ = db.PutChatFact(ctx, chat.ID, "lokasi", "ODP depan masjid", FactSourceOperator)

	if err := db.ForgetChat(ctx, chat.ID); err != nil {
		t.Fatalf("forget: %v", err)
	}
	if m, _ := db.ChatMemoryFor(ctx, chat.ID); m.Summary != "" || m.UptoID != 0 {
		t.Fatalf("summary survived: %+v", m)
	}
	if f, _ := db.ChatFacts(ctx, chat.ID); len(f) != 0 {
		t.Fatalf("notes survived: %+v", f)
	}
	// Forgetting is not deleting: the transcript is the record of what was
	// actually said and is not the assistant's to drop.
	msgs, err := db.ListMessages(ctx, chat.ID, 10, 0)
	if err != nil || len(msgs) != 1 {
		t.Fatalf("messages = %d (err=%v), want the transcript kept", len(msgs), err)
	}
}

func TestMessagesAfterAndCount(t *testing.T) {
	ctx := context.Background()
	db, chat, other := memFixture(t)

	ids := []int64{}
	for i := 0; i < 5; i++ {
		m := &Message{DeviceID: chat.DeviceID, ChatID: chat.ID, ChatJID: chat.JID, Body: "pesan " + strconv.Itoa(i)}
		if err := db.SaveMessage(ctx, m); err != nil {
			t.Fatalf("save: %v", err)
		}
		ids = append(ids, m.ID)
	}
	_ = db.SaveMessage(ctx, &Message{DeviceID: other.DeviceID, ChatID: other.ID, ChatJID: other.JID, Body: "grup"})

	n, err := db.CountMessagesAfter(ctx, chat.ID, 0)
	if err != nil || n != 5 {
		t.Fatalf("count from 0 = %d (err=%v), want 5", n, err)
	}
	if n, _ = db.CountMessagesAfter(ctx, chat.ID, ids[2]); n != 2 {
		t.Fatalf("count after the third = %d, want 2", n)
	}

	got, err := db.MessagesAfter(ctx, chat.ID, ids[2], 0)
	if err != nil {
		t.Fatalf("messages after: %v", err)
	}
	if len(got) != 2 || got[0].ID != ids[3] || got[1].ID != ids[4] {
		t.Fatalf("expected the two newest in ascending order, got %d rows", len(got))
	}
	if lim, _ := db.MessagesAfter(ctx, chat.ID, 0, 3); len(lim) != 3 || lim[0].ID != ids[0] {
		t.Fatalf("limit ignored or order reversed: %d rows", len(lim))
	}
}

// This query is reachable from the assistant, so the test that matters is the
// one proving it cannot see another conversation.
func TestSearchChatMessagesStaysInsideOneChat(t *testing.T) {
	ctx := context.Background()
	db, chat, other := memFixture(t)

	_ = db.SaveMessage(ctx, &Message{DeviceID: chat.DeviceID, ChatID: chat.ID, ChatJID: chat.JID, Body: "modem saya mati total"})
	_ = db.SaveMessage(ctx, &Message{DeviceID: chat.DeviceID, ChatID: chat.ID, ChatJID: chat.JID, Body: "sudah normal, terima kasih"})
	_ = db.SaveMessage(ctx, &Message{DeviceID: other.DeviceID, ChatID: other.ID, ChatJID: other.JID, Body: "modem pelanggan lain"})

	got, err := db.SearchChatMessages(ctx, chat.ID, "MODEM", 10)
	if err != nil {
		t.Fatalf("search: %v", err)
	}
	if len(got) != 1 {
		t.Fatalf("hits = %d, want only this chat's message", len(got))
	}
	if !strings.Contains(got[0].Body, "mati total") {
		t.Fatalf("wrong hit: %q", got[0].Body)
	}

	// A wildcard typed by a customer is text, not a pattern.
	if hits, _ := db.SearchChatMessages(ctx, chat.ID, "%", 10); len(hits) != 0 {
		t.Fatalf("%% matched %d rows; LIKE wildcards must be escaped", len(hits))
	}
	if hits, _ := db.SearchChatMessages(ctx, chat.ID, "_", 10); len(hits) != 0 {
		t.Fatalf("_ matched %d rows; LIKE wildcards must be escaped", len(hits))
	}
	// No chat, no search: the chat id is not a filter a caller may omit.
	if hits, _ := db.SearchChatMessages(ctx, 0, "modem", 10); len(hits) != 0 {
		t.Fatalf("a search without a chat returned %d rows", len(hits))
	}
	if hits, _ := db.SearchChatMessages(ctx, chat.ID, "   ", 10); len(hits) != 0 {
		t.Fatalf("a blank query returned %d rows", len(hits))
	}
}
