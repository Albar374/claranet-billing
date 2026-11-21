package bot

import (
	"context"
	"strconv"
	"testing"
)

// A burst of rapid bubbles from one chat must produce exactly ONE reply, not
// one per bubble. This is the anti-spam behaviour: wait out the window, then
// answer the whole burst once (history carries the earlier bubbles).
func TestDebounceCoalescesBurst(t *testing.T) {
	eng, sender, dev, chat := toolFixture(t, answers("Satu balasan untuk semua."), nil)
	ctx := context.Background()
	// Short but comfortably longer than the synchronous enqueue loop below.
	if err := eng.db.SetSetting(ctx, "bot.debounce_ms", "120"); err != nil {
		t.Fatal(err)
	}

	for i := 0; i < 5; i++ {
		eng.HandleIncoming(ctx, dev, chat, incoming(chat, dev, "B"+strconv.Itoa(i), "pesan ke-"+strconv.Itoa(i)))
	}
	eng.WaitBackground()

	if n := sender.count(); n != 1 {
		t.Fatalf("burst 5 bubble harus menghasilkan 1 balasan, dapat %d", n)
	}
}

// With the window at zero the bot keeps the old behaviour: every message is
// answered immediately. This guards the back-compat / disable path.
func TestDebounceZeroRepliesEachMessage(t *testing.T) {
	// toolFixture already sets bot.debounce_ms=0, but be explicit for the reader.
	eng, sender, dev, chat := toolFixture(t, answers("Oke."), nil)
	ctx := context.Background()
	if err := eng.db.SetSetting(ctx, "bot.debounce_ms", "0"); err != nil {
		t.Fatal(err)
	}

	for i := 0; i < 3; i++ {
		eng.HandleIncoming(ctx, dev, chat, incoming(chat, dev, "Z"+strconv.Itoa(i), "pesan ke-"+strconv.Itoa(i)))
		eng.WaitBackground()
	}

	if n := sender.count(); n != 3 {
		t.Fatalf("debounce=0 harus membalas tiap pesan (3), dapat %d", n)
	}
}
