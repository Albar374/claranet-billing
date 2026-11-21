package bot

import (
	"context"
	"encoding/json"
	"strconv"
	"strings"
	"testing"

	"github.com/ragil/myasistant/internal/store"
)

// memoryReply is what a well-behaved summariser answers.
func memoryReply(summary string, facts map[string]string) string {
	payload, _ := json.Marshal(map[string]any{"ringkasan": summary, "fakta": facts})
	return textReply(string(payload))
}

// isMemoryCall reports whether a recorded request is the summariser's rather
// than a reply to the customer.
func isMemoryCall(body map[string]any) bool {
	msgs, _ := body["messages"].([]any)
	if len(msgs) == 0 {
		return false
	}
	s, _ := msgs[0].(map[string]any)["content"].(string)
	return strings.Contains(s, "mengelola INGATAN")
}

// fill writes n plain messages to a chat, alternating sides, and returns the
// id of the last one.
func fill(t *testing.T, db *store.DB, chat *store.Chat, n int) int64 {
	t.Helper()
	var last int64
	for i := 0; i < n; i++ {
		m := &store.Message{
			DeviceID: chat.DeviceID, ChatID: chat.ID, ChatJID: chat.JID,
			SenderName: "Budi", FromMe: i%2 == 1,
			Body: "pesan " + strconv.Itoa(i), Source: store.SourceIncoming,
		}
		if err := db.SaveMessage(context.Background(), m); err != nil {
			t.Fatalf("save message: %v", err)
		}
		last = m.ID
	}
	return last
}

// What memory is for: the assistant that answered yesterday should not start
// from zero today. And what it must never become: a way around the identity
// check, or a note read out of someone else's conversation.
func TestMemoryRidesInThePromptAndStaysInItsChat(t *testing.T) {
	model := &stubModel{script: func(int, map[string]any) string { return textReply("Baik kak.") }}
	eng, _, dev, chat := toolFixture(t, model, nil)
	ctx := context.Background()

	other, err := eng.db.EnsureChat(ctx, dev.ID, "628999888@s.whatsapp.net", "Sari", false)
	if err != nil {
		t.Fatalf("second chat: %v", err)
	}
	if err := eng.db.SaveChatMemory(ctx, &store.ChatMemory{ChatID: chat.ID,
		Summary: "Mengeluh koneksi lambat sejak Selasa, sudah dicek teknisi."}); err != nil {
		t.Fatalf("save memory: %v", err)
	}
	if err := eng.db.PutChatFact(ctx, chat.ID, "paket", "20 Mbps rumah", store.FactSourceAI); err != nil {
		t.Fatalf("put fact: %v", err)
	}
	_ = eng.db.SaveChatMemory(ctx, &store.ChatMemory{ChatID: other.ID, Summary: "Minta pindah alamat ke ruko."})
	_ = eng.db.PutChatFact(ctx, other.ID, "lokasi", "ruko pasar baru", store.FactSourceAI)

	eng.HandleIncoming(ctx, dev, chat, incoming(chat, dev, "M1", "halo kak, lanjut yang tadi"))

	system := systemOf(t, model, 0)
	for _, want := range []string{
		"INGATAN PERCAKAPAN",
		"paket: 20 Mbps rumah",
		"koneksi lambat sejak Selasa",
		"BUKAN pengganti verifikasi", // memory must not stand in for the identity check
		"bisa sudah usang",           // nor be quoted as current
	} {
		if !strings.Contains(system, want) {
			t.Errorf("the prompt is missing %q:\n%s", want, system)
		}
	}
	// The other conversation's memory is the thing that must never appear.
	for _, leak := range []string{"ruko pasar baru", "pindah alamat ke ruko"} {
		if strings.Contains(system, leak) {
			t.Errorf("another chat's memory leaked into this prompt: %q", leak)
		}
	}
}

// A group is read by everyone in it, so nothing is remembered about one.
func TestMemorySkipsGroupsAndCanBeSwitchedOff(t *testing.T) {
	model := &stubModel{script: func(int, map[string]any) string { return textReply("Siap.") }}
	eng, _, dev, _ := toolFixture(t, model, nil)
	ctx := context.Background()

	group, err := eng.db.EnsureChat(ctx, dev.ID, "120363111@g.us", "Tim Ops", true)
	if err != nil {
		t.Fatalf("group: %v", err)
	}
	_ = eng.db.SaveChatMemory(ctx, &store.ChatMemory{ChatID: group.ID, Summary: "catatan grup"})
	if got := eng.memoryFor(ctx, group); got != "" {
		t.Errorf("a group must carry no memory block, got:\n%s", got)
	}
	fill(t, eng.db, group, defaultMemoryEvery+2)
	if err := eng.fold(ctx, group, false); err != nil {
		t.Fatalf("fold: %v", err)
	}
	eng.rememberLater(ctx, group)
	eng.WaitBackground()
	for i := 0; i < model.rounds(); i++ {
		if isMemoryCall(model.body(i)) {
			t.Fatal("a group conversation was summarised into memory")
		}
	}

	// And the whole feature is one setting away from off, for an operator who
	// wants to stop new notes being written while reviewing the old ones.
	private, _ := eng.db.EnsureChat(ctx, dev.ID, "628777666@s.whatsapp.net", "Dewi", false)
	_ = eng.db.SaveChatMemory(ctx, &store.ChatMemory{ChatID: private.ID, Summary: "pernah minta upgrade"})
	if got := eng.memoryFor(ctx, private); got == "" {
		t.Fatal("a private chat with a stored summary should carry a memory block")
	}
	if err := eng.db.SetSetting(ctx, "ai.memory", "false"); err != nil {
		t.Fatal(err)
	}
	if got := eng.memoryFor(ctx, private); got != "" {
		t.Errorf("memory is switched off but the block was still built:\n%s", got)
	}
	fill(t, eng.db, private, defaultMemoryEvery+2)
	before := model.rounds()
	eng.rememberLater(ctx, private)
	eng.WaitBackground()
	if model.rounds() != before {
		t.Error("memory is switched off but a summarisation call was made anyway")
	}
}

func TestFoldWritesTheSummaryAndOnlyKnownFacts(t *testing.T) {
	model := &stubModel{}
	model.script = func(_ int, body map[string]any) string {
		if !isMemoryCall(body) {
			return textReply("Baik kak.")
		}
		return memoryReply("Pelanggan melapor WiFi sering putus malam; teknisi dijadwalkan Sabtu.",
			map[string]string{
				"paket":          "20 Mbps rumah",
				"keluhan":        "WiFi putus tiap malam, menunggu teknisi",
				"warna_favorit":  "biru", // not in the closed set
				"nama_panggilan": "Pak Budi",
			})
	}
	eng, _, _, chat := toolFixture(t, model, nil)
	ctx := context.Background()

	last := fill(t, eng.db, chat, defaultMemoryEvery)
	if err := eng.fold(ctx, chat, false); err != nil {
		t.Fatalf("fold: %v", err)
	}

	mem, err := eng.db.ChatMemoryFor(ctx, chat.ID)
	if err != nil {
		t.Fatalf("read memory: %v", err)
	}
	if !strings.Contains(mem.Summary, "WiFi sering putus") {
		t.Errorf("summary not stored: %q", mem.Summary)
	}
	// The mark has to advance, or every later reply re-reads the same window
	// and pays for the same model call again.
	if mem.UptoID != last {
		t.Errorf("upto_id = %d, want the last message %d", mem.UptoID, last)
	}
	if mem.Turns != defaultMemoryEvery {
		t.Errorf("turns = %d, want %d", mem.Turns, defaultMemoryEvery)
	}

	facts, _ := eng.db.ChatFacts(ctx, chat.ID)
	got := map[string]string{}
	for _, f := range facts {
		got[f.Key] = f.Value
	}
	if got["paket"] != "20 Mbps rumah" || got["nama_panggilan"] != "Pak Budi" {
		t.Errorf("expected notes were not stored: %v", got)
	}
	if _, bad := got["warna_favorit"]; bad {
		t.Errorf("a key outside the closed set was stored: %v", got)
	}

	// The summariser must be given what it needs to fold rather than restate:
	// the previous notes and the new messages.
	var sum map[string]any
	for i := 0; i < model.rounds(); i++ {
		if isMemoryCall(model.body(i)) {
			sum = model.body(i)
		}
	}
	if sum == nil {
		t.Fatal("no summarisation call was made")
	}
	user := sum["messages"].([]any)[1].(map[string]any)["content"].(string)
	if !strings.Contains(user, "Percakapan baru:") || !strings.Contains(user, "pesan 0") {
		t.Errorf("the new window was not handed to the summariser:\n%s", user)
	}

	// A model that answers with nothing -- or with prose instead of JSON --
	// must not erase what was already remembered.
	fill(t, eng.db, chat, defaultMemoryEvery)
	model.script = func(_ int, body map[string]any) string {
		if isMemoryCall(body) {
			return textReply("maaf, saya tidak bisa")
		}
		return textReply("Baik kak.")
	}
	if err := eng.fold(ctx, chat, false); err != nil {
		t.Fatalf("fold after a bad answer: %v", err)
	}
	kept, _ := eng.db.ChatMemoryFor(ctx, chat.ID)
	if !strings.Contains(kept.Summary, "WiFi sering putus") {
		t.Errorf("an unparseable answer erased the summary: %q", kept.Summary)
	}
	if kept.UptoID <= last {
		t.Errorf("the mark did not advance (%d), so the same window will be paid for again", kept.UptoID)
	}

	// A second fold with nothing new must not spend another call.
	before := model.rounds()
	if err := eng.fold(ctx, chat, false); err != nil {
		t.Fatalf("second fold: %v", err)
	}
	if model.rounds() != before {
		t.Error("the summariser ran again although nothing new was said")
	}
}

// The interval is what memory costs: one model call per that many messages.
func TestFoldWaitsForTheIntervalUnlessForced(t *testing.T) {
	model := &stubModel{}
	model.script = func(_ int, body map[string]any) string {
		if isMemoryCall(body) {
			return memoryReply("Baru ngobrol sedikit.", nil)
		}
		return textReply("Baik.")
	}
	eng, _, _, chat := toolFixture(t, model, nil)
	ctx := context.Background()

	fill(t, eng.db, chat, 5)
	if err := eng.fold(ctx, chat, false); err != nil {
		t.Fatalf("fold: %v", err)
	}
	if model.rounds() != 0 {
		t.Fatalf("summarised after 5 messages; the interval is %d", defaultMemoryEvery)
	}
	if m, _ := eng.db.ChatMemoryFor(ctx, chat.ID); m.Summary != "" {
		t.Errorf("a summary was written before the interval: %q", m.Summary)
	}

	// An operator who has just handled the chat by hand can ask for it now.
	if err := eng.RefreshMemory(ctx, chat); err != nil {
		t.Fatalf("refresh: %v", err)
	}
	if m, _ := eng.db.ChatMemoryFor(ctx, chat.ID); !strings.Contains(m.Summary, "Baru ngobrol") {
		t.Errorf("a forced refresh did not write the summary: %q", m.Summary)
	}

	// The interval is configurable, because what one call is worth depends on
	// the provider being paid for it.
	if err := eng.db.SetSetting(ctx, "ai.memory_every", "6"); err != nil {
		t.Fatal(err)
	}
	if got := eng.memoryEvery(ctx); got != 6 {
		t.Errorf("memory_every = %d, want 6", got)
	}
	for _, bad := range []string{"0", "-3", "abc", ""} {
		_ = eng.db.SetSetting(ctx, "ai.memory_every", bad)
		if got := eng.memoryEvery(ctx); got != defaultMemoryEvery {
			t.Errorf("memory_every %q = %d, want the default %d", bad, got, defaultMemoryEvery)
		}
	}
	_ = eng.db.SetSetting(ctx, "ai.memory_every", "1")
	if got := eng.memoryEvery(ctx); got < 4 {
		t.Errorf("memory_every 1 = %d; one call per message is not a setting worth honouring", got)
	}
}

// The reason scrubMemory exists: a figure that survives into memory is read
// back after the verification window has closed, to whoever holds the phone.
func TestFoldNeverRemembersFiguresOrIdentifiers(t *testing.T) {
	model := &stubModel{}
	model.script = func(_ int, body map[string]any) string {
		if !isMemoryCall(body) {
			return textReply("Baik kak.")
		}
		return memoryReply("Tagihan Oktober Rp 350.000 belum lunas, ID pelanggan PLG00123456, jatuh tempo 25.",
			map[string]string{"keluhan": "minta keringanan, nomor rekening 1234567890"})
	}
	eng, _, _, chat := toolFixture(t, model, nil)
	ctx := context.Background()

	fill(t, eng.db, chat, defaultMemoryEvery)
	if err := eng.fold(ctx, chat, false); err != nil {
		t.Fatalf("fold: %v", err)
	}

	mem, _ := eng.db.ChatMemoryFor(ctx, chat.ID)
	if strings.Contains(mem.Summary, "350.000") || strings.Contains(mem.Summary, "00123456") {
		t.Errorf("an amount or an id was remembered: %q", mem.Summary)
	}
	if !strings.Contains(mem.Summary, "[nominal]") || !strings.Contains(mem.Summary, "[nomor]") {
		t.Errorf("the scrub left no marker, so the sentence lost its meaning silently: %q", mem.Summary)
	}
	facts, _ := eng.db.ChatFacts(ctx, chat.ID)
	for _, f := range facts {
		if strings.Contains(f.Value, "1234567890") {
			t.Errorf("an account number was remembered in note %q: %q", f.Key, f.Value)
		}
	}
}

func TestScrubMemory(t *testing.T) {
	cases := []struct{ in, want string }{
		{"Tagihan Rp 350.000 belum lunas", "Tagihan [nominal] belum lunas"},
		{"bayar rp350rb besok", "bayar [nominal] besok"},
		{"IDR 1.200.000 per bulan", "[nominal] per bulan"},
		{"ID pelanggan PLG00123456", "ID pelanggan PLG[nomor]"},
		{"hubungi 081234567890", "hubungi [nomor]"},
		// What must survive: the facts worth remembering are small numbers.
		{"paket 20 Mbps, 3 titik WiFi", "paket 20 Mbps, 3 titik WiFi"},
		{"teknisi datang Sabtu jam 10", "teknisi datang Sabtu jam 10"},
		{"tiket TKT-2026-0041 masih terbuka", "tiket TKT-2026-0041 masih terbuka"},
		{"   ", ""},
	}
	for _, tc := range cases {
		if got := scrubMemory(tc.in); got != tc.want {
			t.Errorf("scrubMemory(%q) = %q, want %q", tc.in, got, tc.want)
		}
	}
}

// A background goroutine cannot be allowed to panic or write nonsense because
// a model wrapped its JSON in prose, which models do.
func TestParseMemoryReply(t *testing.T) {
	cases := []struct {
		name, in, summary string
		facts             map[string]string
	}{
		{"plain", `{"ringkasan":"halo","fakta":{"paket":"20 Mbps"}}`, "halo", map[string]string{"paket": "20 Mbps"}},
		{"fenced", "```json\n{\"ringkasan\":\"halo\",\"fakta\":{}}\n```", "halo", map[string]string{}},
		{"prose around it", "Berikut hasilnya:\n{\"ringkasan\":\"halo\",\"fakta\":null}\nSemoga membantu.", "halo", nil},
		{"english keys", `{"summary":"hello","facts":{"paket":"x"}}`, "hello", map[string]string{"paket": "x"}},
		{"markdown inside", `{"ringkasan":"**penting** sekali","fakta":{}}`, "penting sekali", map[string]string{}},
		{"not json", "maaf saya tidak bisa", "", nil},
		{"empty", "   ", "", nil},
	}
	for _, tc := range cases {
		t.Run(tc.name, func(t *testing.T) {
			summary, facts := parseMemoryReply(tc.in)
			if summary != tc.summary {
				t.Errorf("summary = %q, want %q", summary, tc.summary)
			}
			if len(facts) != len(tc.facts) {
				t.Fatalf("facts = %v, want %v", facts, tc.facts)
			}
			for k, v := range tc.facts {
				if facts[k] != v {
					t.Errorf("fact %q = %q, want %q", k, facts[k], v)
				}
			}
		})
	}
}

// The history tool is reachable from a customer's message, so the test that
// matters is the one proving it cannot reach another conversation.
func TestHistoryToolReadsOnlyItsOwnChat(t *testing.T) {
	model := &stubModel{script: func(int, map[string]any) string { return textReply("ok") }}
	eng, _, dev, chat := toolFixture(t, model, nil)
	ctx := context.Background()

	other, _ := eng.db.EnsureChat(ctx, dev.ID, "628555444@s.whatsapp.net", "Sari", false)
	_ = eng.db.SaveMessage(ctx, &store.Message{DeviceID: dev.ID, ChatID: chat.ID, ChatJID: chat.JID,
		SenderName: "Budi", Body: "nama wifi saya Pandawa-Budi"})
	_ = eng.db.SaveMessage(ctx, &store.Message{DeviceID: dev.ID, ChatID: chat.ID, ChatJID: chat.JID,
		FromMe: true, Body: "tagihan Anda Rp 350.000 jatuh tempo 25 Oktober"})
	_ = eng.db.SaveMessage(ctx, &store.Message{DeviceID: dev.ID, ChatID: other.ID, ChatJID: other.JID,
		SenderName: "Sari", Body: "nama wifi saya Pandawa-Sari"})

	out := eng.runHistory(ctx, waChat{deviceID: dev.ID, jid: chat.JID, chatID: chat.ID},
		json.RawMessage(`{"kata_kunci":"wifi"}`))
	if !strings.Contains(out, "Pandawa-Budi") {
		t.Errorf("the chat's own message was not found: %s", out)
	}
	if strings.Contains(out, "Pandawa-Sari") {
		t.Errorf("another conversation's message was returned: %s", out)
	}

	// An old quote is still a quote: the figures in it get the same treatment
	// as the ones in memory, so the model cannot read a stale bill aloud.
	bill := eng.runHistory(ctx, waChat{deviceID: dev.ID, jid: chat.JID, chatID: chat.ID},
		json.RawMessage(`{"kata_kunci":"tagihan"}`))
	if strings.Contains(bill, "350.000") {
		t.Errorf("an old amount came back verbatim: %s", bill)
	}

	// Nothing to search, nothing to answer -- and no chat, no search at all.
	if got := eng.runHistory(ctx, waChat{chatID: chat.ID}, json.RawMessage(`{"kata_kunci":"  "}`)); !strings.Contains(got, `"ditemukan":0`) {
		t.Errorf("a blank keyword should find nothing: %s", got)
	}
	if got := eng.runHistory(ctx, waChat{}, json.RawMessage(`{"kata_kunci":"wifi"}`)); !strings.Contains(got, `"ditemukan":0`) {
		t.Errorf("a search without a chat should find nothing: %s", got)
	}
}

// The summarisation must not make the customer wait, and must not be started
// twice for the same conversation.
func TestRememberLaterWorksInTheBackground(t *testing.T) {
	model := &stubModel{}
	model.script = func(_ int, body map[string]any) string {
		if isMemoryCall(body) {
			return memoryReply("Sudah dibantu, koneksi normal.", map[string]string{"paket": "50 Mbps"})
		}
		return textReply("Baik kak.")
	}
	eng, sender, dev, chat := toolFixture(t, model, nil)
	ctx := context.Background()

	fill(t, eng.db, chat, defaultMemoryEvery)
	eng.HandleIncoming(ctx, dev, chat, incoming(chat, dev, "M9", "makasih ya"))

	// The reply is out before the memory work is finished.
	if sender.count() != 1 {
		t.Fatalf("replies = %d, want 1", sender.count())
	}
	eng.WaitBackground()

	mem, _ := eng.db.ChatMemoryFor(ctx, chat.ID)
	if !strings.Contains(mem.Summary, "koneksi normal") {
		t.Errorf("the background run did not write the summary: %q", mem.Summary)
	}
	facts, _ := eng.db.ChatFacts(ctx, chat.ID)
	if len(facts) != 1 || facts[0].Key != "paket" {
		t.Errorf("notes = %v", facts)
	}

	// Nothing new has been said since, so a second message must not pay for a
	// second summarisation.
	calls := 0
	for i := 0; i < model.rounds(); i++ {
		if isMemoryCall(model.body(i)) {
			calls++
		}
	}
	if calls != 1 {
		t.Errorf("summarisation calls = %d, want exactly 1", calls)
	}
}
