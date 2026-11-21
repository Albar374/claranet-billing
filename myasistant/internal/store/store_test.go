package store

import (
	"context"
	"encoding/json"
	"errors"
	"fmt"
	"strconv"
	"strings"
	"testing"
	"time"
)

func testDB(t *testing.T) *DB {
	t.Helper()
	loc, err := time.LoadLocation("Asia/Jakarta")
	if err != nil {
		loc = time.UTC
	}
	db, err := Open("file:"+t.TempDir()+"/test.db?_pragma=busy_timeout(5000)", loc)
	if err != nil {
		t.Fatalf("open: %v", err)
	}
	t.Cleanup(func() { _ = db.Close() })
	return db
}

func TestUserAndSessionLifecycle(t *testing.T) {
	ctx := context.Background()
	db := testDB(t)

	u := &User{Username: "Admin", DisplayName: "Admin", Role: RoleAdmin, IsActive: true}
	if err := db.CreateUser(ctx, u, "rahasia123"); err != nil {
		t.Fatalf("create user: %v", err)
	}
	if u.ID == 0 {
		t.Fatal("expected an id to be assigned")
	}

	got, err := db.UserByUsername(ctx, "ADMIN")
	if err != nil {
		t.Fatalf("lookup is expected to be case-insensitive: %v", err)
	}
	if !CheckPassword(got.Password, "rahasia123") {
		t.Fatal("stored password does not verify")
	}
	if CheckPassword(got.Password, "salah") {
		t.Fatal("wrong password verified")
	}

	s, err := db.CreateSession(ctx, u.ID, time.Hour, "go-test", "127.0.0.1")
	if err != nil {
		t.Fatalf("create session: %v", err)
	}
	if _, err := db.UserBySession(ctx, s.ID); err != nil {
		t.Fatalf("resolve session: %v", err)
	}
	if err := db.DeleteSession(ctx, s.ID); err != nil {
		t.Fatalf("delete session: %v", err)
	}
	if _, err := db.UserBySession(ctx, s.ID); !errors.Is(err, ErrNotFound) {
		t.Fatalf("expected ErrNotFound after delete, got %v", err)
	}

	// An expired session must not authenticate.
	expired, err := db.CreateSession(ctx, u.ID, -time.Minute, "", "")
	if err != nil {
		t.Fatalf("create expired session: %v", err)
	}
	if _, err := db.UserBySession(ctx, expired.ID); !errors.Is(err, ErrNotFound) {
		t.Fatalf("expired session still valid: %v", err)
	}

	// Deactivated users lose access even with a live session.
	live, _ := db.CreateSession(ctx, u.ID, time.Hour, "", "")
	u.IsActive = false
	if err := db.UpdateUser(ctx, u, ""); err != nil {
		t.Fatalf("update user: %v", err)
	}
	if _, err := db.UserBySession(ctx, live.ID); !errors.Is(err, ErrNotFound) {
		t.Fatalf("inactive user authenticated: %v", err)
	}
}

func TestChatAndMessageFlow(t *testing.T) {
	ctx := context.Background()
	db := testDB(t)

	dev := &Device{Name: "Sales", Status: DeviceConnected, AutoReply: true, ReplyPrivate: true}
	if err := db.CreateDevice(ctx, dev); err != nil {
		t.Fatalf("create device: %v", err)
	}

	chat, err := db.EnsureChat(ctx, dev.ID, "6281234567890@s.whatsapp.net", "", false)
	if err != nil {
		t.Fatalf("ensure chat: %v", err)
	}
	if chat.Name != "+6281234567890" {
		t.Fatalf("expected a derived display name, got %q", chat.Name)
	}
	if chat.AIMode != AIModeAuto {
		t.Fatalf("new chats should start on AI, got %q", chat.AIMode)
	}

	// EnsureChat is idempotent and upgrades the name once it is known.
	again, err := db.EnsureChat(ctx, dev.ID, chat.JID, "Budi", false)
	if err != nil {
		t.Fatalf("ensure chat again: %v", err)
	}
	if again.ID != chat.ID || again.Name != "Budi" {
		t.Fatalf("expected the same row renamed, got id=%d name=%q", again.ID, again.Name)
	}

	msg := &Message{
		DeviceID: dev.ID, ChatID: chat.ID, ChatJID: chat.JID, WAMessageID: "WA1",
		SenderJID: chat.JID, SenderName: "Budi", Body: "Halo", Source: SourceIncoming,
		Status: "received", Timestamp: time.Now(),
	}
	if err := db.SaveMessage(ctx, msg); err != nil {
		t.Fatalf("save message: %v", err)
	}
	if err := db.SaveMessage(ctx, &Message{
		DeviceID: dev.ID, ChatID: chat.ID, ChatJID: chat.JID, WAMessageID: "WA1",
		Body: "Halo", Source: SourceIncoming, Timestamp: time.Now(),
	}); !errors.Is(err, ErrDuplicate) {
		t.Fatalf("expected ErrDuplicate on a repeated WhatsApp id, got %v", err)
	}

	reloaded, err := db.ChatByID(ctx, chat.ID)
	if err != nil {
		t.Fatalf("reload chat: %v", err)
	}
	if reloaded.Unread != 1 || reloaded.LastPreview != "Halo" {
		t.Fatalf("chat summary not refreshed: unread=%d preview=%q", reloaded.Unread, reloaded.LastPreview)
	}

	if err := db.MarkChatRead(ctx, chat.ID); err != nil {
		t.Fatalf("mark read: %v", err)
	}
	if c, _ := db.ChatByID(ctx, chat.ID); c.Unread != 0 {
		t.Fatal("unread badge was not cleared")
	}

	msgs, err := db.ListMessages(ctx, chat.ID, 10, 0)
	if err != nil || len(msgs) != 1 {
		t.Fatalf("list messages: %v (%d rows)", err, len(msgs))
	}

	if err := db.UpdateMessageStatus(ctx, dev.ID, "WA1", "read"); err != nil {
		t.Fatalf("update status: %v", err)
	}
	msgs, _ = db.ListMessages(ctx, chat.ID, 10, 0)
	if msgs[0].Status != "read" {
		t.Fatalf("status not updated, got %q", msgs[0].Status)
	}
}

func TestTakeoverExpiry(t *testing.T) {
	ctx := context.Background()
	db := testDB(t)
	dev := &Device{Name: "CS", Status: DeviceConnected}
	_ = db.CreateDevice(ctx, dev)
	chat, _ := db.EnsureChat(ctx, dev.ID, "62811@s.whatsapp.net", "Tes", false)

	past := time.Now().Add(-time.Minute)
	if err := db.SetChatAIMode(ctx, chat.ID, AIModeManual, "operator", &past); err != nil {
		t.Fatalf("set manual: %v", err)
	}
	expired, err := db.ExpireTakeovers(ctx)
	if err != nil {
		t.Fatalf("expire: %v", err)
	}
	if len(expired) != 1 {
		t.Fatalf("expected one expired takeover, got %d", len(expired))
	}
	back, _ := db.ChatByID(ctx, chat.ID)
	if back.AIMode != AIModeAuto || back.TakeoverUntil != nil {
		t.Fatalf("chat not handed back to the AI: mode=%q until=%v", back.AIMode, back.TakeoverUntil)
	}

	// A takeover without a deadline must survive the sweep.
	_ = db.SetChatAIMode(ctx, chat.ID, AIModeManual, "operator", nil)
	if got, _ := db.ExpireTakeovers(ctx); len(got) != 0 {
		t.Fatal("an open-ended takeover was expired")
	}
}

func TestScheduleDueAndSettings(t *testing.T) {
	ctx := context.Background()
	db := testDB(t)
	dev := &Device{Name: "Blast", Status: DeviceConnected}
	_ = db.CreateDevice(ctx, dev)

	past := time.Now().Add(-2 * time.Minute)
	future := time.Now().Add(time.Hour)
	due := &Schedule{DeviceID: dev.ID, Name: "Pagi", TargetJID: "62811@s.whatsapp.net",
		Message: "Selamat pagi", Mode: "once", RunAt: &past, Status: "active"}
	later := &Schedule{DeviceID: dev.ID, Name: "Nanti", TargetJID: "62811@s.whatsapp.net",
		Message: "Nanti", Mode: "once", RunAt: &future, Status: "active"}
	for _, s := range []*Schedule{due, later} {
		if err := db.CreateSchedule(ctx, s); err != nil {
			t.Fatalf("create schedule: %v", err)
		}
	}
	got, err := db.DueSchedules(ctx, time.Now())
	if err != nil {
		t.Fatalf("due: %v", err)
	}
	if len(got) != 1 || got[0].ID != due.ID {
		t.Fatalf("expected only the overdue schedule, got %d rows", len(got))
	}

	if err := db.MarkScheduleRun(ctx, due.ID, time.Now(), nil, "done", ""); err != nil {
		t.Fatalf("mark run: %v", err)
	}
	after, _ := db.ScheduleByID(ctx, due.ID)
	if after.Status != "done" || after.RunCount != 1 {
		t.Fatalf("run not recorded: status=%q count=%d", after.Status, after.RunCount)
	}
	if again, _ := db.DueSchedules(ctx, time.Now()); len(again) != 0 {
		t.Fatal("a finished schedule is still due")
	}

	if v := db.GetSetting(ctx, "ai.model", "fallback"); v != "fallback" {
		t.Fatalf("missing key should return the default, got %q", v)
	}
	if err := db.SetSetting(ctx, "ai.model", "openai/gpt-4o-mini"); err != nil {
		t.Fatalf("set setting: %v", err)
	}
	if err := db.SetSetting(ctx, "ai.model", "anthropic/claude"); err != nil {
		t.Fatalf("upsert setting: %v", err)
	}
	if v := db.GetSetting(ctx, "ai.model", ""); v != "anthropic/claude" {
		t.Fatalf("upsert did not overwrite, got %q", v)
	}
}

func TestStatsAndBuckets(t *testing.T) {
	ctx := context.Background()
	db := testDB(t)
	dev := &Device{Name: "Ops", Status: DeviceConnected}
	_ = db.CreateDevice(ctx, dev)
	chat, _ := db.EnsureChat(ctx, dev.ID, "120363@g.us", "Tim Ops", true)

	now := time.Now()
	for i, src := range []string{SourceIncoming, SourceAI, SourceManual} {
		m := &Message{DeviceID: dev.ID, ChatID: chat.ID, ChatJID: chat.JID,
			WAMessageID: "M" + string(rune('a'+i)), Body: "pesan", Source: src,
			FromMe: src != SourceIncoming, Timestamp: now.Add(-time.Duration(i) * time.Minute)}
		if err := db.SaveMessage(ctx, m); err != nil {
			t.Fatalf("save: %v", err)
		}
	}

	st, err := db.Stats(ctx)
	if err != nil {
		t.Fatalf("stats: %v", err)
	}
	if st.MessagesTotal != 3 || st.Groups != 1 || st.DevicesOnline != 1 {
		t.Fatalf("unexpected stats: %+v", st)
	}
	if st.AIRepliesToday != 1 || st.ManualRepliesToday != 1 {
		t.Fatalf("reply attribution wrong: ai=%d manual=%d", st.AIRepliesToday, st.ManualRepliesToday)
	}

	hours, err := db.MessagesPerHour(ctx, 6)
	if err != nil || len(hours) != 6 {
		t.Fatalf("per hour: %v (%d buckets)", err, len(hours))
	}
	days, err := db.MessagesPerDay(ctx, 7)
	if err != nil || len(days) != 7 {
		t.Fatalf("per day: %v (%d buckets)", err, len(days))
	}
	top, err := db.TopChats(ctx, 5)
	if err != nil || len(top) != 1 {
		t.Fatalf("top chats: %v (%d rows)", err, len(top))
	}
}

// TestWindowBoundaryWithWholeSecondTimestamps guards the bug where timestamps
// were stored with trimmed fractional seconds, so a message written exactly on
// a second boundary sorted after the window that contained it.
func TestWindowBoundaryWithWholeSecondTimestamps(t *testing.T) {
	ctx := context.Background()
	db := testDB(t)
	dev := &Device{Name: "Ops"}
	_ = db.CreateDevice(ctx, dev)
	chat, _ := db.EnsureChat(ctx, dev.ID, "120363@g.us", "Tim", true)

	base := time.Date(2026, 10, 22, 15, 39, 22, 0, time.UTC) // zero nanoseconds
	for i, ts := range []time.Time{base, base.Add(500 * time.Millisecond), base.Add(510 * time.Millisecond)} {
		if err := db.SaveMessage(ctx, &Message{
			DeviceID: dev.ID, ChatID: chat.ID, ChatJID: chat.JID,
			WAMessageID: "B" + string(rune('0'+i)), Body: "halo", Source: SourceIncoming, Timestamp: ts,
		}); err != nil {
			t.Fatalf("save: %v", err)
		}
	}

	from := base.Add(-time.Hour)
	to := base.Add(600 * time.Millisecond)
	got, err := db.MessagesInWindow(ctx, dev.ID, chat.JID, from, to)
	if err != nil {
		t.Fatalf("window: %v", err)
	}
	if len(got) != 3 {
		t.Fatalf("expected all 3 messages inside the window, got %d", len(got))
	}
	// Ordering must follow real time, not string length.
	for i := 1; i < len(got); i++ {
		if got[i].Timestamp.Before(got[i-1].Timestamp) {
			t.Fatalf("messages came back out of order at index %d", i)
		}
	}
}

// TestDueSchedulesOnExactSecond covers the same padding issue for the ticker.
func TestDueSchedulesOnExactSecond(t *testing.T) {
	ctx := context.Background()
	db := testDB(t)
	dev := &Device{Name: "Blast"}
	_ = db.CreateDevice(ctx, dev)

	at := time.Now().UTC().Truncate(time.Second)
	s := &Schedule{DeviceID: dev.ID, Name: "Tepat", TargetJID: "62811@s.whatsapp.net",
		Message: "halo", Mode: "once", RunAt: &at, Status: "active"}
	if err := db.CreateSchedule(ctx, s); err != nil {
		t.Fatalf("create: %v", err)
	}
	due, err := db.DueSchedules(ctx, at.Add(10*time.Millisecond))
	if err != nil {
		t.Fatalf("due: %v", err)
	}
	if len(due) != 1 {
		t.Fatalf("a schedule due on an exact second was missed, got %d rows", len(due))
	}
}

// TestMessageMetaAndEditedAtRoundTrip covers the two columns the location,
// forward and edit features added: the JSON object must come back byte for
// byte, an absent one must stay nil rather than the JSON literal null, and the
// edit stamp must survive the fixed-width timestamp layout.
func TestMessageMetaAndEditedAtRoundTrip(t *testing.T) {
	ctx := context.Background()
	db := testDB(t)
	dev := &Device{Name: "Lokasi"}
	_ = db.CreateDevice(ctx, dev)
	chat, _ := db.EnsureChat(ctx, dev.ID, "62811@s.whatsapp.net", "Budi", false)

	meta := json.RawMessage(`{"lat":-6.2,"lon":106.8,"name":"Kantor","forwarded":true,"forward_score":2}`)
	loc := &Message{
		DeviceID: dev.ID, ChatID: chat.ID, ChatJID: chat.JID, WAMessageID: "LOC1",
		Body: "[lokasi] Kantor", MediaType: "location", Source: SourceManual, FromMe: true,
		Timestamp: time.Now(), Meta: meta,
	}
	if err := db.SaveMessage(ctx, loc); err != nil {
		t.Fatalf("save location: %v", err)
	}

	got, err := db.MessageByID(ctx, loc.ID)
	if err != nil {
		t.Fatalf("message by id: %v", err)
	}
	var back map[string]any
	if err := json.Unmarshal(got.Meta, &back); err != nil {
		t.Fatalf("stored meta is not a JSON object: %v (%q)", err, got.Meta)
	}
	if back["lat"] != -6.2 || back["name"] != "Kantor" || back["forwarded"] != true {
		t.Fatalf("meta came back wrong: %v", back)
	}
	if got.EditedAt != nil {
		t.Fatalf("a fresh message must not look edited, got %v", got.EditedAt)
	}

	byWA, err := db.MessageByWAID(ctx, dev.ID, "LOC1")
	if err != nil {
		t.Fatalf("message by wa id: %v", err)
	}
	if byWA.ID != loc.ID {
		t.Fatalf("message by wa id returned row %d, want %d", byWA.ID, loc.ID)
	}
	if _, err := db.MessageByWAID(ctx, dev.ID, "TIDAKADA"); !errors.Is(err, ErrNotFound) {
		t.Fatalf("expected ErrNotFound for an unknown wa id, got %v", err)
	}

	// A message without meta must keep the key out of the JSON entirely.
	plain := &Message{DeviceID: dev.ID, ChatID: chat.ID, ChatJID: chat.JID, WAMessageID: "TXT1",
		Body: "Halo", Source: SourceIncoming, Timestamp: time.Now()}
	if err := db.SaveMessage(ctx, plain); err != nil {
		t.Fatalf("save text: %v", err)
	}
	fresh, _ := db.MessageByID(ctx, plain.ID)
	if fresh.Meta != nil {
		t.Fatalf("an empty meta column must scan as nil, got %q", fresh.Meta)
	}
	payload, err := json.Marshal(fresh)
	if err != nil {
		t.Fatalf("marshal message: %v", err)
	}
	for _, key := range []string{`"meta"`, `"edited_at"`} {
		if strings.Contains(string(payload), key) {
			t.Fatalf("%s must be omitted when unset, got %s", key, payload)
		}
	}

	// A non-object meta is a programming error and must be refused.
	if err := db.SaveMessage(ctx, &Message{DeviceID: dev.ID, ChatID: chat.ID, ChatJID: chat.JID,
		WAMessageID: "BAD1", Body: "x", Timestamp: time.Now(), Meta: json.RawMessage(`[1,2]`)}); err == nil {
		t.Fatal("a JSON array must not be accepted as message meta")
	}

	edited := time.Date(2026, 10, 23, 9, 30, 0, 0, time.UTC)
	if err := db.UpdateMessageBody(ctx, plain.ID, "Halo (diperbaiki)", edited); err != nil {
		t.Fatalf("update body: %v", err)
	}
	after, _ := db.MessageByID(ctx, plain.ID)
	if after.Body != "Halo (diperbaiki)" {
		t.Fatalf("body not updated, got %q", after.Body)
	}
	if after.EditedAt == nil || !after.EditedAt.Equal(edited) {
		t.Fatalf("edited_at round-trip failed: got %v want %v", after.EditedAt, edited)
	}
	if after.Meta != nil {
		t.Fatalf("an edit must not invent a meta object, got %q", after.Meta)
	}
	if err := db.UpdateMessageBody(ctx, 99999, "x", edited); !errors.Is(err, ErrNotFound) {
		t.Fatalf("editing a missing message should report ErrNotFound, got %v", err)
	}
	if err := db.UpdateMessageBodyByWAID(ctx, dev.ID, "TIDAKADA", "x", edited); !errors.Is(err, ErrNotFound) {
		t.Fatalf("editing an unknown wa id should report ErrNotFound, got %v", err)
	}
}

// TestUpdateMessageBodyRefreshesPreview pins the rule that an edit only
// rewrites the chat list entry when it changed the message the list is
// actually showing.
func TestUpdateMessageBodyRefreshesPreview(t *testing.T) {
	ctx := context.Background()
	db := testDB(t)
	dev := &Device{Name: "Edit"}
	_ = db.CreateDevice(ctx, dev)
	chat, _ := db.EnsureChat(ctx, dev.ID, "62822@s.whatsapp.net", "Siti", false)

	base := time.Now().Add(-time.Hour)
	older := &Message{DeviceID: dev.ID, ChatID: chat.ID, ChatJID: chat.JID, WAMessageID: "E1",
		Body: "pesan lama", Source: SourceManual, FromMe: true, Timestamp: base}
	newer := &Message{DeviceID: dev.ID, ChatID: chat.ID, ChatJID: chat.JID, WAMessageID: "E2",
		Body: "pesan baru", Source: SourceManual, FromMe: true, Timestamp: base.Add(time.Minute)}
	for _, m := range []*Message{older, newer} {
		if err := db.SaveMessage(ctx, m); err != nil {
			t.Fatalf("save: %v", err)
		}
	}
	if c, _ := db.ChatByID(ctx, chat.ID); c.LastPreview != "pesan baru" {
		t.Fatalf("setup: preview = %q", c.LastPreview)
	}

	// Editing an older message leaves the preview alone.
	if err := db.UpdateMessageBodyByWAID(ctx, dev.ID, "E1", "pesan lama disunting", time.Now()); err != nil {
		t.Fatalf("edit older: %v", err)
	}
	c, _ := db.ChatByID(ctx, chat.ID)
	if c.LastPreview != "pesan baru" {
		t.Fatalf("editing an older message must not touch the preview, got %q", c.LastPreview)
	}
	if m, _ := db.MessageByWAID(ctx, dev.ID, "E1"); m.Body != "pesan lama disunting" {
		t.Fatalf("older message body not updated, got %q", m.Body)
	}

	// Editing the latest message refreshes it.
	if err := db.UpdateMessageBodyByWAID(ctx, dev.ID, "E2", "pesan baru disunting", time.Now()); err != nil {
		t.Fatalf("edit latest: %v", err)
	}
	c, _ = db.ChatByID(ctx, chat.ID)
	if c.LastPreview != "pesan baru disunting" {
		t.Fatalf("editing the latest message must refresh the preview, got %q", c.LastPreview)
	}

	// An edit never adds a row.
	msgs, _ := db.ListMessages(ctx, chat.ID, 20, 0)
	if len(msgs) != 2 {
		t.Fatalf("expected 2 rows after two edits, got %d", len(msgs))
	}

	// A very long edit is truncated the same way a new message would be.
	long := strings.Repeat("a", 200)
	if err := db.UpdateMessageBodyByWAID(ctx, dev.ID, "E2", long, time.Now()); err != nil {
		t.Fatalf("edit long: %v", err)
	}
	c, _ = db.ChatByID(ctx, chat.ID)
	if len([]rune(c.LastPreview)) != 121 {
		t.Fatalf("preview should be clipped to 120 runes plus the ellipsis, got %d", len([]rune(c.LastPreview)))
	}
}

func TestCustomerLinkRemembersHowAndUntilWhen(t *testing.T) {
	ctx := context.Background()
	db := testDB(t)

	past := time.Now().Add(-5 * time.Minute)
	future := time.Now().Add(30 * time.Minute)

	// A number written on the account: no window at all.
	if err := db.UpsertCustomerLink(ctx, &CustomerLink{
		Phone: "628111", CustomerID: "PLG-001", Name: "Budi", Verifikasi: VerifRegistered,
		DeviceID: "dev1", ChatJID: "628111@s.whatsapp.net"}); err != nil {
		t.Fatalf("upsert registered: %v", err)
	}
	// A proof the sender typed, still inside its window.
	if err := db.UpsertCustomerLink(ctx, &CustomerLink{
		Phone: "628222", CustomerID: "PLG-002", Name: "Ani", Verifikasi: "id_pelanggan",
		ExpiresAt: &future, DeviceID: "dev1", ChatJID: "628222@s.whatsapp.net"}); err != nil {
		t.Fatalf("upsert fresh: %v", err)
	}
	// And one whose window is over.
	if err := db.UpsertCustomerLink(ctx, &CustomerLink{
		Phone: "628333", CustomerID: "PLG-003", Name: "Cici", Verifikasi: "nomor_hp",
		ExpiresAt: &past, DeviceID: "dev1", ChatJID: "628333@s.whatsapp.net"}); err != nil {
		t.Fatalf("upsert expired: %v", err)
	}

	got, err := db.CustomerLinkByPhone(ctx, "628333")
	if err != nil {
		t.Fatalf("read back: %v", err)
	}
	if got.Verifikasi != "nomor_hp" || got.DeviceID != "dev1" || got.ChatJID != "628333@s.whatsapp.net" {
		t.Errorf("link lost its origin: %+v", got)
	}
	if got.ExpiresAt == nil || got.ExpiresAt.Sub(past).Abs() > time.Second {
		t.Errorf("expiry = %v, want %v", got.ExpiresAt, past)
	}
	if reg, err := db.CustomerLinkByPhone(ctx, "628111"); err != nil || reg.ExpiresAt != nil {
		t.Errorf("a registered number must store no expiry: %+v (%v)", reg, err)
	}

	// Only the elapsed window comes back, and never a registered number.
	due, err := db.ExpiredCustomerLinks(ctx, time.Now(), 10)
	if err != nil {
		t.Fatalf("sweep: %v", err)
	}
	if len(due) != 1 || due[0].Phone != "628333" {
		t.Fatalf("expired links = %+v, want only 628333", due)
	}

	// A refresh moves the window and keeps the chat it belongs to, even when
	// the caller does not name one.
	later := time.Now().Add(time.Hour)
	if err := db.UpsertCustomerLink(ctx, &CustomerLink{
		Phone: "628333", CustomerID: "PLG-003", Name: "Cici", Verifikasi: "nomor_hp",
		ExpiresAt: &later}); err != nil {
		t.Fatalf("refresh: %v", err)
	}
	again, err := db.CustomerLinkByPhone(ctx, "628333")
	if err != nil {
		t.Fatal(err)
	}
	if again.ChatJID != "628333@s.whatsapp.net" || again.DeviceID != "dev1" {
		t.Errorf("a refresh forgot where to reach the customer: %+v", again)
	}
	if again.ExpiresAt == nil || again.ExpiresAt.Before(time.Now()) {
		t.Errorf("the window was not moved: %v", again.ExpiresAt)
	}
	if due, _ := db.ExpiredCustomerLinks(ctx, time.Now(), 10); len(due) != 0 {
		t.Errorf("a renewed window is still reported as expired: %+v", due)
	}

	if err := db.DeleteCustomerLink(ctx, "628333"); err != nil {
		t.Fatal(err)
	}
	if _, err := db.CustomerLinkByPhone(ctx, "628333"); !errors.Is(err, ErrNotFound) {
		t.Errorf("deleted link still readable: %v", err)
	}
	if n, err := db.CountCustomerLinks(ctx); err != nil || n != 2 {
		t.Errorf("links left = %d (%v), want 2", n, err)
	}
}

// TestEscalationWindowOnWholeSecondTimestamps is the escalation table's copy
// of TestWindowBoundaryWithWholeSecondTimestamps. The dedupe window and the
// hourly ceiling are both string comparisons against created_at, so a row
// written on an exact second — RFC3339Nano trims the fractional part away —
// would sort after rows written a millisecond later and drop out of its own
// window. That is not cosmetic here: a missed row means the same chat
// escalates twice, and the supervisor's phone pays for it.
func TestEscalationWindowOnWholeSecondTimestamps(t *testing.T) {
	ctx := context.Background()
	db := testDB(t)
	dev := &Device{Name: "CS"}
	_ = db.CreateDevice(ctx, dev)
	chat, _ := db.EnsureChat(ctx, dev.ID, "628111222@s.whatsapp.net", "Budi", false)
	other, _ := db.EnsureChat(ctx, dev.ID, "628333444@s.whatsapp.net", "Siti", false)

	base := time.Date(2026, 10, 22, 15, 39, 22, 0, time.UTC) // zero nanoseconds
	for i, ts := range []time.Time{base, base.Add(500 * time.Millisecond), base.Add(510 * time.Millisecond)} {
		if err := db.CreateEscalation(ctx, &Escalation{
			ChatID: chat.ID, DeviceID: dev.ID, ChatJID: chat.JID, ChatName: chat.Name,
			Reason: "minta_manusia", Recipients: "628999000", CreatedAt: ts,
		}); err != nil {
			t.Fatalf("create %d: %v", i, err)
		}
	}
	// One row for a different chat, to prove the per-chat query is scoped.
	if err := db.CreateEscalation(ctx, &Escalation{
		ChatID: other.ID, Reason: "batas_alat", CreatedAt: base.Add(time.Second),
	}); err != nil {
		t.Fatalf("create other: %v", err)
	}

	// The newest row must win even though its timestamp is the one whose
	// fractional part used to be trimmed to nothing.
	last, err := db.LastEscalationAt(ctx, chat.ID)
	if err != nil {
		t.Fatalf("last: %v", err)
	}
	if last == nil {
		t.Fatal("LastEscalationAt found nothing for a chat with three rows")
	}
	if want := base.Add(510 * time.Millisecond); !last.Equal(want) {
		t.Fatalf("LastEscalationAt = %v, want %v", last.UTC(), want)
	}

	// A window that starts exactly on the whole second must contain the row
	// written at that whole second.
	n, err := db.CountEscalationsSince(ctx, base)
	if err != nil {
		t.Fatalf("count: %v", err)
	}
	if n != 4 {
		t.Fatalf("CountEscalationsSince(base) = %d, want all 4 rows", n)
	}
	if n, err = db.CountEscalationsSince(ctx, base.Add(505*time.Millisecond)); err != nil {
		t.Fatalf("count: %v", err)
	} else if n != 2 {
		t.Fatalf("CountEscalationsSince(+505ms) = %d, want 2", n)
	}

	// A chat that never escalated is nil, not a zero time.
	empty, err := db.LastEscalationAt(ctx, 99999)
	if err != nil {
		t.Fatalf("last on empty: %v", err)
	}
	if empty != nil {
		t.Fatalf("LastEscalationAt on an unknown chat = %v, want nil", empty)
	}

	// Ordering must follow real time, not string length.
	list, err := db.EscalationsForChat(ctx, chat.ID, 10)
	if err != nil {
		t.Fatalf("for chat: %v", err)
	}
	if len(list) != 3 {
		t.Fatalf("EscalationsForChat returned %d rows, want 3 (the other chat must not leak in)", len(list))
	}
	for i := 1; i < len(list); i++ {
		if list[i].CreatedAt.After(list[i-1].CreatedAt) {
			t.Fatalf("rows came back out of order at index %d", i)
		}
	}
}

// TestEscalationDeliveryRoundTrip covers the write-then-record ordering the
// bot relies on: the row exists before the send, and the outcome is stamped
// onto it afterwards.
func TestEscalationDeliveryRoundTrip(t *testing.T) {
	ctx := context.Background()
	db := testDB(t)

	row := &Escalation{ChatID: 7, Reason: "diminta_ai", Detail: "pelanggan marah",
		Summary: "Pelanggan komplain.", Recipients: "628999000,628999111"}
	if err := db.CreateEscalation(ctx, row); err != nil {
		t.Fatalf("create: %v", err)
	}
	if row.ID == 0 || row.CreatedAt.IsZero() {
		t.Fatalf("create did not fill the row: %+v", row)
	}

	got, err := db.ListEscalations(ctx, 10)
	if err != nil || len(got) != 1 {
		t.Fatalf("list = %v, %v", got, err)
	}
	if got[0].Delivered || got[0].LastError != "" {
		t.Errorf("a fresh row must start undelivered: %+v", got[0])
	}
	if got[0].Recipients != "628999000,628999111" || got[0].Detail != "pelanggan marah" {
		t.Errorf("row round-trip = %+v", got[0])
	}

	if err := db.MarkEscalationDelivered(ctx, row.ID, false, "gateway menolak"); err != nil {
		t.Fatalf("mark: %v", err)
	}
	got, _ = db.ListEscalations(ctx, 10)
	if got[0].Delivered || got[0].LastError != "gateway menolak" {
		t.Errorf("failure was not recorded: %+v", got[0])
	}
	// A later success clears the complaint instead of leaving it on screen.
	if err := db.MarkEscalationDelivered(ctx, row.ID, true, ""); err != nil {
		t.Fatalf("mark: %v", err)
	}
	got, _ = db.ListEscalations(ctx, 10)
	if !got[0].Delivered || got[0].LastError != "" {
		t.Errorf("success did not clear the error: %+v", got[0])
	}
}

// ExpireTakeovers returns the rows its caller broadcasts to the dashboard, so
// a row that says "released" must not still carry the person who had taken it.
func TestExpiredTakeoverIsReportedAsFullyReleased(t *testing.T) {
	db := testDB(t)
	ctx := context.Background()
	dev := &Device{Name: "CS", Status: DeviceConnected}
	if err := db.CreateDevice(ctx, dev); err != nil {
		t.Fatal(err)
	}
	chat, err := db.EnsureChat(ctx, dev.ID, "628111222@s.whatsapp.net", "Budi", false)
	if err != nil {
		t.Fatal(err)
	}
	past := time.Now().Add(-time.Minute)
	if err := db.SetChatAIMode(ctx, chat.ID, AIModeManual, "supervisor", &past); err != nil {
		t.Fatal(err)
	}

	released, err := db.ExpireTakeovers(ctx)
	if err != nil {
		t.Fatal(err)
	}
	if len(released) != 1 {
		t.Fatalf("released %d chats, want 1", len(released))
	}
	got := released[0]
	if got.AIMode != AIModeAuto {
		t.Errorf("ai_mode = %q", got.AIMode)
	}
	if got.TakeoverBy != "" || got.TakeoverUntil != nil {
		t.Errorf("released chat still reports takeover_by=%q until=%v", got.TakeoverBy, got.TakeoverUntil)
	}

	// And the stored row agrees.
	fresh, err := db.ChatByID(ctx, chat.ID)
	if err != nil {
		t.Fatal(err)
	}
	if fresh.TakeoverBy != "" || fresh.TakeoverUntil != nil || fresh.AIMode != AIModeAuto {
		t.Errorf("stored row = %+v", fresh)
	}
}

// The graph columns survive a create, a read, a list and an update.
func TestScheduleGraphPartsRoundTrip(t *testing.T) {
	ctx := context.Background()
	db := testDB(t)
	dev := &Device{Name: "Blast", Status: DeviceConnected}
	_ = db.CreateDevice(ctx, dev)

	at := time.Now().Add(time.Hour)
	s := &Schedule{DeviceID: dev.ID, Name: "Trafik", TargetJID: "12036@g.us",
		Message: "Grafik harian", Kind: ScheduleKindGraph,
		GraphID: "2570", GraphRange: 86400,
		Mode: "once", RunAt: &at, Status: "active"}
	if err := db.CreateSchedule(ctx, s); err != nil {
		t.Fatalf("create: %v", err)
	}

	got, err := db.ScheduleByID(ctx, s.ID)
	if err != nil {
		t.Fatalf("read back: %v", err)
	}
	if got.GraphID != "2570" || got.GraphRange != 86400 {
		t.Fatalf("graph_id=%q graph_range=%d", got.GraphID, got.GraphRange)
	}
	if got.SourceURL != "" {
		t.Fatalf("source_url terisi sendiri: %q", got.SourceURL)
	}

	list, err := db.ListSchedules(ctx, dev.ID, "")
	if err != nil || len(list) != 1 {
		t.Fatalf("list: %v, %d rows", err, len(list))
	}
	if list[0].GraphID != "2570" || list[0].GraphRange != 86400 {
		t.Fatalf("daftar kehilangan kolom grafik: %+v", list[0])
	}

	got.GraphID = "99"
	got.GraphRange = 604800
	if err := db.UpdateSchedule(ctx, got); err != nil {
		t.Fatalf("update: %v", err)
	}
	after, _ := db.ScheduleByID(ctx, s.ID)
	if after.GraphID != "99" || after.GraphRange != 604800 {
		t.Fatalf("setelah update: graph_id=%q graph_range=%d", after.GraphID, after.GraphRange)
	}
}

// A row written the old way — a pasted URL, no id, no range — reads back
// exactly as it was stored. Two of these are running in production.
func TestScheduleLegacySourceURLReadsBackUnchanged(t *testing.T) {
	ctx := context.Background()
	db := testDB(t)
	dev := &Device{Name: "Blast", Status: DeviceConnected}
	_ = db.CreateDevice(ctx, dev)

	const legacy = "https://mrtg.pgt.net.id/cacti/graph_image.php?local_graph_id=2570&rra_id=0&graph_start=-86400&graph_end=0"
	at := time.Now().Add(time.Hour)
	s := &Schedule{DeviceID: dev.ID, Name: "Lama", TargetJID: "12036@g.us",
		Kind: ScheduleKindGraph, SourceURL: legacy, Mode: "once", RunAt: &at, Status: "active"}
	if err := db.CreateSchedule(ctx, s); err != nil {
		t.Fatalf("create: %v", err)
	}
	got, err := db.ScheduleByID(ctx, s.ID)
	if err != nil {
		t.Fatalf("read back: %v", err)
	}
	if got.SourceURL != legacy {
		t.Fatalf("source_url = %q, mau %q", got.SourceURL, legacy)
	}
	if got.GraphID != "" || got.GraphRange != 0 {
		t.Fatalf("kolom baru tidak kosong untuk baris lama: %q / %d", got.GraphID, got.GraphRange)
	}

	// A row that physically predates the migration: written straight into the
	// table without the new columns, as the two live rows were.
	res, err := db.ExecContext(ctx,
		`INSERT INTO schedules (device_id, name, target_jid, target_name, message, kind, source_url, mode, run_at,
			cron_expr, status, run_count, last_error, created_by, created_at)
		 VALUES (?, 'Pre-migrasi', '12036@g.us', '', 'caption', 'graph', ?, 'cron', NULL, '0 8 * * *', 'active', 3, '', '', ?)`,
		dev.ID, legacy, formatTime(time.Now().UTC()))
	if err != nil {
		t.Fatalf("insert baris lama: %v", err)
	}
	id, _ := res.LastInsertId()
	old, err := db.ScheduleByID(ctx, id)
	if err != nil {
		t.Fatalf("baca baris lama: %v", err)
	}
	if old.SourceURL != legacy || old.GraphID != "" || old.GraphRange != 0 || old.RunCount != 3 {
		t.Fatalf("baris pra-migrasi berubah: %+v", old)
	}
}

// seedReports stores reports for the pagination tests and returns them.
func seedReports(t *testing.T, db *DB, specs [][2]string) {
	t.Helper()
	ctx := context.Background()
	base := time.Now().UTC().Add(-time.Hour)
	for i, spec := range specs {
		r := &Report{
			DeviceID:    spec[0],
			ChatJID:     "jid-" + spec[1] + "@g.us",
			ChatName:    spec[1],
			PeriodStart: base.Add(time.Duration(i) * time.Minute),
			PeriodEnd:   base.Add(time.Duration(i+1) * time.Minute),
			Summary:     "ringkasan " + spec[1],
		}
		if err := db.SaveReport(ctx, r); err != nil {
			t.Fatalf("SaveReport %q: %v", spec[1], err)
		}
	}
}

func TestCountReportsMatchesListing(t *testing.T) {
	ctx := context.Background()
	db := testDB(t)
	seedReports(t, db, [][2]string{
		{"dev-a", "NOC Jakarta"},
		{"dev-a", "NOC Bandung"},
		{"dev-a", "Helpdesk Surabaya"},
		{"dev-b", "noc medan"},
		{"dev-b", "Billing"},
	})

	cases := []struct {
		name   string
		filter ReportFilter
	}{
		{"semua", ReportFilter{}},
		{"per perangkat", ReportFilter{DeviceID: "dev-a"}},
		{"perangkat tanpa laporan", ReportFilter{DeviceID: "dev-zzz"}},
		{"pencarian", ReportFilter{Search: "noc"}},
		{"perangkat dan pencarian", ReportFilter{DeviceID: "dev-a", Search: "noc"}},
	}
	for _, tc := range cases {
		t.Run(tc.name, func(t *testing.T) {
			// Limit 0 means "the whole result set" in ListReports terms only up
			// to its default page, so ask for more rows than the fixture has.
			all := tc.filter
			all.Limit = 1000
			rows, err := db.ListReports(ctx, all)
			if err != nil {
				t.Fatalf("ListReports: %v", err)
			}
			n, err := db.CountReports(ctx, tc.filter)
			if err != nil {
				t.Fatalf("CountReports: %v", err)
			}
			if n != len(rows) {
				t.Fatalf("CountReports = %d, daftar berisi %d baris", n, len(rows))
			}
		})
	}
}

func TestCountReportsRespectsFilters(t *testing.T) {
	ctx := context.Background()
	db := testDB(t)
	seedReports(t, db, [][2]string{
		{"dev-a", "NOC Jakarta"},
		{"dev-a", "NOC Bandung"},
		{"dev-a", "Helpdesk Surabaya"},
		{"dev-b", "noc medan"},
		{"dev-b", "Billing"},
	})

	cases := []struct {
		name   string
		filter ReportFilter
		want   int
	}{
		{"tanpa filter", ReportFilter{}, 5},
		{"perangkat", ReportFilter{DeviceID: "dev-a"}, 3},
		{"pencarian lintas perangkat", ReportFilter{Search: "noc"}, 3},
		{"pencarian huruf besar", ReportFilter{Search: "NOC"}, 3},
		{"pencarian huruf campur", ReportFilter{Search: "nOc jAk"}, 1},
		{"pencarian dan perangkat", ReportFilter{DeviceID: "dev-b", Search: "noc"}, 1},
		{"pencarian kosong", ReportFilter{Search: "   "}, 5},
		{"pencarian via jid", ReportFilter{Search: "jid-Billing@g.us"}, 1},
		{"pencarian tanpa hasil", ReportFilter{Search: "tidak ada"}, 0},
	}
	for _, tc := range cases {
		t.Run(tc.name, func(t *testing.T) {
			n, err := db.CountReports(ctx, tc.filter)
			if err != nil {
				t.Fatalf("CountReports: %v", err)
			}
			if n != tc.want {
				t.Fatalf("CountReports = %d, mau %d", n, tc.want)
			}
		})
	}
}

func TestListReportsSearchIsBoundNotInterpolated(t *testing.T) {
	ctx := context.Background()
	db := testDB(t)
	seedReports(t, db, [][2]string{
		{"dev-a", "Diskon 50% Grup"},
		{"dev-a", "Diskon 5000 Grup"},
		{"dev-a", "NOC Jakarta"},
	})

	// A wildcard typed by the operator is text, not pattern syntax.
	n, err := db.CountReports(ctx, ReportFilter{Search: "50%"})
	if err != nil {
		t.Fatalf("CountReports: %v", err)
	}
	if n != 1 {
		t.Fatalf("pencarian \"50%%\" cocok dengan %d baris, mau 1", n)
	}
	// "_" is the single-character wildcard; escaped it matches nothing here.
	if n, err = db.CountReports(ctx, ReportFilter{Search: "_"}); err != nil || n != 0 {
		t.Fatalf("pencarian \"_\" = %d (err %v), mau 0", n, err)
	}
	// A quote must not end the statement.
	if _, err := db.ListReports(ctx, ReportFilter{Search: `' OR 1=1 --`, Limit: 10}); err != nil {
		t.Fatalf("ListReports dengan kutip: %v", err)
	}
}

func TestListReportsPagingUnchanged(t *testing.T) {
	ctx := context.Background()
	db := testDB(t)
	specs := make([][2]string, 0, 25)
	for i := 0; i < 25; i++ {
		specs = append(specs, [2]string{"dev-a", "Grup " + strings.Repeat("x", i%3) + strconv.Itoa(i)})
	}
	seedReports(t, db, specs)

	first, err := db.ListReports(ctx, ReportFilter{Limit: 10})
	if err != nil {
		t.Fatalf("ListReports: %v", err)
	}
	if len(first) != 10 {
		t.Fatalf("halaman pertama %d baris, mau 10", len(first))
	}
	last, err := db.ListReports(ctx, ReportFilter{Limit: 10, Offset: 20})
	if err != nil {
		t.Fatalf("ListReports: %v", err)
	}
	if len(last) != 5 {
		t.Fatalf("halaman terakhir %d baris, mau 5", len(last))
	}
	// A page must not repeat a row from an earlier page.
	seen := map[int64]bool{}
	for _, r := range append(append([]*Report{}, first...), last...) {
		if seen[r.ID] {
			t.Fatalf("laporan %d muncul di dua halaman", r.ID)
		}
		seen[r.ID] = true
	}
	// The count ignores limit and offset.
	n, err := db.CountReports(ctx, ReportFilter{Limit: 10, Offset: 20})
	if err != nil {
		t.Fatalf("CountReports: %v", err)
	}
	if n != 25 {
		t.Fatalf("CountReports = %d, mau 25", n)
	}
}

// A multi-target schedule round-trips through create, read, list and update,
// and target_jid/target_name keep mirroring the first entry so every reader
// that predates this column still sees the schedule's primary destination.
func TestScheduleMultiTargetRoundTrip(t *testing.T) {
	ctx := context.Background()
	db := testDB(t)
	dev := &Device{Name: "Blast", Status: DeviceConnected}
	_ = db.CreateDevice(ctx, dev)

	at := time.Now().Add(time.Hour)
	s := &Schedule{DeviceID: dev.ID, Name: "Laporan pagi", Message: "Halo {{name}}",
		Targets: []ScheduleTarget{
			{JID: "12036@g.us", Name: "NOC"},
			{JID: "12037@g.us", Name: "Ops"},
			{JID: "628123@s.whatsapp.net", Name: "Budi"},
		},
		Mode: "once", RunAt: &at, Status: "active"}
	if err := db.CreateSchedule(ctx, s); err != nil {
		t.Fatalf("create: %v", err)
	}
	// Mirrored on the struct the caller handed in, not only in the database.
	if s.TargetJID != "12036@g.us" || s.TargetName != "NOC" {
		t.Fatalf("create tidak mencerminkan tujuan pertama: %q / %q", s.TargetJID, s.TargetName)
	}

	got, err := db.ScheduleByID(ctx, s.ID)
	if err != nil {
		t.Fatalf("read back: %v", err)
	}
	if len(got.Targets) != 3 {
		t.Fatalf("targets = %+v", got.Targets)
	}
	for i, want := range []ScheduleTarget{
		{JID: "12036@g.us", Name: "NOC"},
		{JID: "12037@g.us", Name: "Ops"},
		{JID: "628123@s.whatsapp.net", Name: "Budi"},
	} {
		if got.Targets[i] != want {
			t.Errorf("targets[%d] = %+v, mau %+v", i, got.Targets[i], want)
		}
	}
	if got.TargetJID != "12036@g.us" || got.TargetName != "NOC" {
		t.Errorf("kolom lama = %q / %q", got.TargetJID, got.TargetName)
	}

	list, err := db.ListSchedules(ctx, dev.ID, "")
	if err != nil || len(list) != 1 {
		t.Fatalf("list: %v, %d rows", err, len(list))
	}
	if len(list[0].Targets) != 3 {
		t.Fatalf("daftar kehilangan targets: %+v", list[0].Targets)
	}

	// Reordering rewrites the mirror too: whoever is first is the primary.
	got.Targets = []ScheduleTarget{{JID: "12037@g.us", Name: "Ops"}, {JID: "12036@g.us", Name: "NOC"}}
	if err := db.UpdateSchedule(ctx, got); err != nil {
		t.Fatalf("update: %v", err)
	}
	after, _ := db.ScheduleByID(ctx, s.ID)
	if len(after.Targets) != 2 || after.TargetJID != "12037@g.us" || after.TargetName != "Ops" {
		t.Fatalf("setelah update: %q / %q / %+v", after.TargetJID, after.TargetName, after.Targets)
	}
}

// Rows that name only target_jid -- everything the gateway's /schedule
// endpoint writes, and every row that existed before this column -- read back
// as a one-element list without any data migration.
func TestScheduleLegacySingleTargetReadsAsOneTarget(t *testing.T) {
	ctx := context.Background()
	db := testDB(t)
	dev := &Device{Name: "Blast", Status: DeviceConnected}
	_ = db.CreateDevice(ctx, dev)

	at := time.Now().Add(time.Hour)
	s := &Schedule{DeviceID: dev.ID, Name: "Satu tujuan", TargetJID: "628123@s.whatsapp.net",
		TargetName: "Budi", Message: "Halo", Mode: "once", RunAt: &at, Status: "active"}
	if err := db.CreateSchedule(ctx, s); err != nil {
		t.Fatalf("create: %v", err)
	}
	got, err := db.ScheduleByID(ctx, s.ID)
	if err != nil {
		t.Fatal(err)
	}
	// The column stays empty: a row the gateway writes is byte-identical to
	// the ones it wrote before multi-target existed.
	if len(got.Targets) != 0 {
		t.Fatalf("targets terisi sendiri: %+v", got.Targets)
	}
	var raw string
	if err := db.QueryRowContext(ctx, `SELECT targets FROM schedules WHERE id = ?`, s.ID).Scan(&raw); err != nil {
		t.Fatal(err)
	}
	if raw != "" {
		t.Fatalf("kolom targets = %q, mau kosong", raw)
	}
	eff := got.EffectiveTargets()
	if len(eff) != 1 || eff[0].JID != "628123@s.whatsapp.net" || eff[0].Name != "Budi" {
		t.Fatalf("EffectiveTargets = %+v", eff)
	}

	// A row that physically predates the column, written without it at all.
	res, err := db.ExecContext(ctx,
		`INSERT INTO schedules (device_id, name, target_jid, target_name, message, mode, run_at,
			cron_expr, status, run_count, last_error, created_by, created_at)
		 VALUES (?, 'Pra-migrasi', '12036@g.us', 'NOC', 'pesan lama', 'cron', NULL, '0 8 * * *', 'active', 7, '', '', ?)`,
		dev.ID, formatTime(time.Now().UTC()))
	if err != nil {
		t.Fatalf("insert baris lama: %v", err)
	}
	id, _ := res.LastInsertId()
	old, err := db.ScheduleByID(ctx, id)
	if err != nil {
		t.Fatalf("baca baris lama: %v", err)
	}
	if len(old.Targets) != 0 || old.RunCount != 7 {
		t.Fatalf("baris pra-migrasi berubah: %+v", old)
	}
	oldEff := old.EffectiveTargets()
	if len(oldEff) != 1 || oldEff[0].JID != "12036@g.us" || oldEff[0].Name != "NOC" {
		t.Fatalf("EffectiveTargets baris lama = %+v", oldEff)
	}
}

// Blanks, duplicates and an over-long list are rejected or cleaned on write,
// so the scheduler never has to defend against them at send time.
func TestScheduleTargetsAreCleanedOnWrite(t *testing.T) {
	ctx := context.Background()
	db := testDB(t)
	dev := &Device{Name: "Blast", Status: DeviceConnected}
	_ = db.CreateDevice(ctx, dev)

	at := time.Now().Add(time.Hour)
	s := &Schedule{DeviceID: dev.ID, Name: "Kotor", Message: "Halo",
		Targets: []ScheduleTarget{
			{JID: "  12036@g.us ", Name: " NOC "},
			{JID: "", Name: "dipilih lalu dikosongkan"},
			{JID: "12036@g.us", Name: "NOC lagi"},
			{JID: "12037@g.us", Name: "Ops"},
		},
		Mode: "once", RunAt: &at, Status: "active"}
	if err := db.CreateSchedule(ctx, s); err != nil {
		t.Fatalf("create: %v", err)
	}
	got, _ := db.ScheduleByID(ctx, s.ID)
	if len(got.Targets) != 2 {
		t.Fatalf("targets = %+v, mau 2 setelah dibersihkan", got.Targets)
	}
	if got.Targets[0] != (ScheduleTarget{JID: "12036@g.us", Name: "NOC"}) {
		t.Errorf("targets[0] = %+v", got.Targets[0])
	}
	if got.TargetJID != "12036@g.us" {
		t.Errorf("target_jid = %q", got.TargetJID)
	}

	over := make([]ScheduleTarget, 0, MaxScheduleTargets+1)
	for i := 0; i <= MaxScheduleTargets; i++ {
		over = append(over, ScheduleTarget{JID: fmt.Sprintf("1200%02d@g.us", i)})
	}
	s2 := &Schedule{DeviceID: dev.ID, Name: "Kebanyakan", Message: "Halo",
		Targets: over, Mode: "once", RunAt: &at, Status: "active"}
	if err := db.CreateSchedule(ctx, s2); err == nil {
		t.Fatal("mau error untuk daftar melebihi batas")
	} else if !strings.Contains(err.Error(), "maksimal") {
		t.Fatalf("pesan error = %q", err)
	}
}

// A targets cell that is not valid JSON must not blank the dashboard: the row
// falls back to its primary destination and still delivers.
func TestScheduleCorruptTargetsFallsBackToTargetJID(t *testing.T) {
	ctx := context.Background()
	db := testDB(t)
	dev := &Device{Name: "Blast", Status: DeviceConnected}
	_ = db.CreateDevice(ctx, dev)

	at := time.Now().Add(time.Hour)
	s := &Schedule{DeviceID: dev.ID, Name: "Rusak", TargetJID: "12036@g.us", TargetName: "NOC",
		Message: "Halo", Mode: "once", RunAt: &at, Status: "active"}
	if err := db.CreateSchedule(ctx, s); err != nil {
		t.Fatal(err)
	}
	if _, err := db.ExecContext(ctx, `UPDATE schedules SET targets = ? WHERE id = ?`, `[{"jid":`, s.ID); err != nil {
		t.Fatal(err)
	}
	got, err := db.ScheduleByID(ctx, s.ID)
	if err != nil {
		t.Fatalf("baris dengan targets rusak menggagalkan query: %v", err)
	}
	eff := got.EffectiveTargets()
	if len(eff) != 1 || eff[0].JID != "12036@g.us" {
		t.Fatalf("EffectiveTargets = %+v", eff)
	}
}

// A report job with several source groups and several destinations round-trips
// through create, read, list and update, and the old single fields keep
// mirroring the first entry of each list so every reader that predates these
// columns still sees the job's primary group and primary destination.
func TestReportJobMultiSourceMultiTargetRoundTrip(t *testing.T) {
	ctx := context.Background()
	db := testDB(t)
	dev := &Device{Name: "Laporan", Status: DeviceConnected}
	_ = db.CreateDevice(ctx, dev)

	j := &ReportJob{DeviceID: dev.ID, Name: "Rekap harian", CronExpr: "0 17 * * *",
		WindowHours: 24, DeliverMode: "both", Enabled: true,
		Sources: []Target{
			{JID: "12036@g.us", Name: "NOC"},
			{JID: "12037@g.us", Name: "Ops"},
			{JID: "12038@g.us", Name: "Lapangan"},
		},
		Targets: []Target{
			{JID: "628123@s.whatsapp.net", Name: "Budi"},
			{JID: "12039@g.us", Name: "Manajemen"},
		}}
	if err := db.CreateReportJob(ctx, j); err != nil {
		t.Fatalf("create: %v", err)
	}
	// Mirrored on the struct the caller handed in, not only in the database.
	if j.ChatJID != "12036@g.us" || j.ChatName != "NOC" {
		t.Fatalf("create tidak mencerminkan sumber pertama: %q / %q", j.ChatJID, j.ChatName)
	}
	if j.DeliverJID != "628123@s.whatsapp.net" {
		t.Fatalf("deliver_jid = %q, mau tujuan pertama", j.DeliverJID)
	}

	got, err := db.ReportJobByID(ctx, j.ID)
	if err != nil {
		t.Fatalf("read back: %v", err)
	}
	for i, want := range []Target{
		{JID: "12036@g.us", Name: "NOC"},
		{JID: "12037@g.us", Name: "Ops"},
		{JID: "12038@g.us", Name: "Lapangan"},
	} {
		if len(got.Sources) != 3 {
			t.Fatalf("sources = %+v", got.Sources)
		}
		if got.Sources[i] != want {
			t.Errorf("sources[%d] = %+v, mau %+v", i, got.Sources[i], want)
		}
	}
	if len(got.Targets) != 2 || got.Targets[1] != (Target{JID: "12039@g.us", Name: "Manajemen"}) {
		t.Fatalf("targets = %+v", got.Targets)
	}
	if got.ChatJID != "12036@g.us" || got.ChatName != "NOC" || got.DeliverJID != "628123@s.whatsapp.net" {
		t.Errorf("kolom lama = %q / %q / %q", got.ChatJID, got.ChatName, got.DeliverJID)
	}
	if len(got.EffectiveSources()) != 3 || len(got.EffectiveTargets()) != 2 {
		t.Errorf("accessor = %+v / %+v", got.EffectiveSources(), got.EffectiveTargets())
	}

	list, err := db.ListReportJobs(ctx, dev.ID)
	if err != nil || len(list) != 1 {
		t.Fatalf("list: %v, %d rows", err, len(list))
	}
	if len(list[0].Sources) != 3 || len(list[0].Targets) != 2 {
		t.Fatalf("daftar kehilangan daftar: %+v / %+v", list[0].Sources, list[0].Targets)
	}
	due, err := db.DueReportJobs(ctx, time.Now())
	if err != nil || len(due) != 1 || len(due[0].Sources) != 3 {
		t.Fatalf("due: %v, %+v", err, due)
	}

	// Reordering rewrites the mirrors too: whoever is first is the primary.
	got.Sources = []Target{{JID: "12037@g.us", Name: "Ops"}, {JID: "12036@g.us", Name: "NOC"}}
	got.Targets = []Target{{JID: "12039@g.us", Name: "Manajemen"}}
	if err := db.UpdateReportJob(ctx, got); err != nil {
		t.Fatalf("update: %v", err)
	}
	after, _ := db.ReportJobByID(ctx, j.ID)
	if len(after.Sources) != 2 || after.ChatJID != "12037@g.us" || after.ChatName != "Ops" {
		t.Fatalf("setelah update: %q / %q / %+v", after.ChatJID, after.ChatName, after.Sources)
	}
	if len(after.Targets) != 1 || after.DeliverJID != "12039@g.us" {
		t.Fatalf("setelah update: %q / %+v", after.DeliverJID, after.Targets)
	}
}

// Jobs that name only chat_jid and deliver_jid -- every job that existed
// before these columns -- read back as one source and one target without any
// data migration, and a row written before the columns existed still loads.
func TestReportJobLegacyRowReadsAsOneSourceOneTarget(t *testing.T) {
	ctx := context.Background()
	db := testDB(t)
	dev := &Device{Name: "Laporan", Status: DeviceConnected}
	_ = db.CreateDevice(ctx, dev)

	j := &ReportJob{DeviceID: dev.ID, Name: "Rekap lama", ChatJID: "12036@g.us", ChatName: "NOC",
		DeliverJID: "628123@s.whatsapp.net", DeliverMode: "whatsapp", Enabled: true}
	if err := db.CreateReportJob(ctx, j); err != nil {
		t.Fatalf("create: %v", err)
	}
	got, err := db.ReportJobByID(ctx, j.ID)
	if err != nil {
		t.Fatal(err)
	}
	// The columns stay empty: a job written the old way is byte-identical to
	// the ones written before multi-source existed.
	if len(got.Sources) != 0 || len(got.Targets) != 0 {
		t.Fatalf("daftar terisi sendiri: %+v / %+v", got.Sources, got.Targets)
	}
	var rawSrc, rawTgt string
	if err := db.QueryRowContext(ctx, `SELECT sources, targets FROM report_jobs WHERE id = ?`, j.ID).
		Scan(&rawSrc, &rawTgt); err != nil {
		t.Fatal(err)
	}
	if rawSrc != "" || rawTgt != "" {
		t.Fatalf("kolom = %q / %q, mau kosong", rawSrc, rawTgt)
	}
	src := got.EffectiveSources()
	if len(src) != 1 || src[0].JID != "12036@g.us" || src[0].Name != "NOC" {
		t.Fatalf("EffectiveSources = %+v", src)
	}
	tgt := got.EffectiveTargets()
	if len(tgt) != 1 || tgt[0].JID != "628123@s.whatsapp.net" {
		t.Fatalf("EffectiveTargets = %+v", tgt)
	}

	// A job that physically predates the columns, written without them at all,
	// and with no deliver_jid either: one source, and one target with no JID,
	// which the scheduler reads as "back to the group being summarised".
	res, err := db.ExecContext(ctx,
		`INSERT INTO report_jobs (device_id, name, chat_jid, chat_name, cron_expr, window_hours, prompt,
			deliver_mode, deliver_jid, enabled, last_run_at, next_run_at, created_at)
		 VALUES (?, 'Pra-migrasi', '12040@g.us', 'Teknisi', '0 17 * * *', 12, '', 'dashboard', '', 1, NULL, NULL, ?)`,
		dev.ID, formatTime(time.Now().UTC()))
	if err != nil {
		t.Fatalf("insert baris lama: %v", err)
	}
	id, _ := res.LastInsertId()
	old, err := db.ReportJobByID(ctx, id)
	if err != nil {
		t.Fatalf("baca baris lama: %v", err)
	}
	if len(old.Sources) != 0 || old.WindowHours != 12 || !old.Enabled {
		t.Fatalf("baris pra-migrasi berubah: %+v", old)
	}
	oldSrc := old.EffectiveSources()
	if len(oldSrc) != 1 || oldSrc[0].JID != "12040@g.us" || oldSrc[0].Name != "Teknisi" {
		t.Fatalf("EffectiveSources baris lama = %+v", oldSrc)
	}
	oldTgt := old.EffectiveTargets()
	if len(oldTgt) != 1 || oldTgt[0].JID != "" {
		t.Fatalf("EffectiveTargets baris lama = %+v", oldTgt)
	}
}

// Blanks, duplicates and over-long lists are cleaned or refused on write, so
// the scheduler never has to defend against them at run time. The two caps are
// different numbers on purpose: a source costs a model call, a target a message.
func TestReportJobListsAreCleanedOnWrite(t *testing.T) {
	ctx := context.Background()
	db := testDB(t)
	dev := &Device{Name: "Laporan", Status: DeviceConnected}
	_ = db.CreateDevice(ctx, dev)

	j := &ReportJob{DeviceID: dev.ID, Name: "Kotor", DeliverMode: "both", Enabled: true,
		Sources: []Target{
			{JID: "  12036@g.us ", Name: " NOC "},
			{JID: "", Name: "dipilih lalu dikosongkan"},
			{JID: "12036@g.us", Name: "NOC lagi"},
			{JID: "12037@g.us", Name: "Ops"},
		},
		Targets: []Target{
			{JID: " 628123@s.whatsapp.net ", Name: " Budi "},
			{JID: "628123@s.whatsapp.net", Name: "Budi lagi"},
		}}
	if err := db.CreateReportJob(ctx, j); err != nil {
		t.Fatalf("create: %v", err)
	}
	got, _ := db.ReportJobByID(ctx, j.ID)
	if len(got.Sources) != 2 || got.Sources[0] != (Target{JID: "12036@g.us", Name: "NOC"}) {
		t.Fatalf("sources = %+v, mau 2 setelah dibersihkan", got.Sources)
	}
	if len(got.Targets) != 1 || got.Targets[0] != (Target{JID: "628123@s.whatsapp.net", Name: "Budi"}) {
		t.Fatalf("targets = %+v", got.Targets)
	}
	if got.ChatJID != "12036@g.us" || got.DeliverJID != "628123@s.whatsapp.net" {
		t.Errorf("mirror = %q / %q", got.ChatJID, got.DeliverJID)
	}

	overSrc := make([]Target, 0, MaxReportSources+1)
	for i := 0; i <= MaxReportSources; i++ {
		overSrc = append(overSrc, Target{JID: fmt.Sprintf("1300%02d@g.us", i)})
	}
	err := db.CreateReportJob(ctx, &ReportJob{DeviceID: dev.ID, Name: "Terlalu banyak grup",
		Sources: overSrc, DeliverMode: "dashboard"})
	if err == nil || !strings.Contains(err.Error(), "grup sumber per laporan") {
		t.Fatalf("mau penolakan batas grup, dapat %v", err)
	}

	overTgt := make([]Target, 0, MaxReportTargets+1)
	for i := 0; i <= MaxReportTargets; i++ {
		overTgt = append(overTgt, Target{JID: fmt.Sprintf("1400%02d@g.us", i)})
	}
	err = db.CreateReportJob(ctx, &ReportJob{DeviceID: dev.ID, Name: "Terlalu banyak tujuan",
		ChatJID: "12036@g.us", Targets: overTgt, DeliverMode: "whatsapp"})
	if err == nil || !strings.Contains(err.Error(), "tujuan per laporan") {
		t.Fatalf("mau penolakan batas tujuan, dapat %v", err)
	}
	if MaxReportSources >= MaxReportTargets {
		t.Errorf("batas grup (%d) harus di bawah batas tujuan (%d): satu grup = satu panggilan model",
			MaxReportSources, MaxReportTargets)
	}
}

// A sources or targets cell that is not valid JSON must not fail the whole
// query and blank the dashboard: the job falls back to its single fields.
func TestReportJobCorruptListsFallBackToSingleFields(t *testing.T) {
	ctx := context.Background()
	db := testDB(t)
	dev := &Device{Name: "Laporan", Status: DeviceConnected}
	_ = db.CreateDevice(ctx, dev)

	j := &ReportJob{DeviceID: dev.ID, Name: "Rusak", ChatJID: "12036@g.us", ChatName: "NOC",
		DeliverJID: "628123@s.whatsapp.net", DeliverMode: "whatsapp", Enabled: true}
	if err := db.CreateReportJob(ctx, j); err != nil {
		t.Fatal(err)
	}
	if _, err := db.ExecContext(ctx,
		`UPDATE report_jobs SET sources = ?, targets = ? WHERE id = ?`, `[{"jid":`, `bukan json`, j.ID); err != nil {
		t.Fatal(err)
	}
	got, err := db.ReportJobByID(ctx, j.ID)
	if err != nil {
		t.Fatalf("baris dengan kolom rusak menggagalkan query: %v", err)
	}
	if src := got.EffectiveSources(); len(src) != 1 || src[0].JID != "12036@g.us" {
		t.Fatalf("EffectiveSources = %+v", src)
	}
	if tgt := got.EffectiveTargets(); len(tgt) != 1 || tgt[0].JID != "628123@s.whatsapp.net" {
		t.Fatalf("EffectiveTargets = %+v", tgt)
	}
}
