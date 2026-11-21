package bot

import (
	"context"
	"fmt"
	"strings"
	"time"

	"github.com/ragil/myasistant/internal/realtime"
	"github.com/ragil/myasistant/internal/store"
)

// A human answer this short is an acknowledgement ("ok", "siap", "ya"), not a
// plan for the customer; it must not move the follow-up to progress.
const minSolutionRunes = 10

// NoteHumanReply records that a member of staff answered the customer in a
// conversation that has an open follow-up: the row moves to "progress" and the
// reply becomes its note. Called from the dashboard send, from a reply typed
// on the linked phone, and from a supervisor relaying instructions over
// WhatsApp. Any failure is logged and swallowed: the message already went out.
func (e *Engine) NoteHumanReply(ctx context.Context, chat *store.Chat, text, by string) {
	if e == nil || e.db == nil || chat == nil || chat.IsGroup {
		return
	}
	text = strings.TrimSpace(text)
	if len([]rune(text)) < minSolutionRunes {
		return
	}
	row, err := e.db.MarkFollowupInProgress(ctx, chat.ID, text, by)
	if err != nil {
		e.log.Warn("bot: gagal menandai tindak lanjut diproses", "chat", chat.ID, "err", err)
		return
	}
	if row == nil {
		return
	}
	e.db.Log(ctx, "bot", "followup.progress",
		fmt.Sprintf("Tindak lanjut #%d untuk %s diproses: %s memberi solusi", row.ID, displayName(chat.Name), by))
	e.broadcast(EventFollowup, row)
}

// AutoCloseStaleFollowups is the housekeeping pass: open rows older than
// store.FollowupOpenMaxAge and progress rows older than
// store.FollowupProgressMaxAge are closed by the system and announced.
func (e *Engine) AutoCloseStaleFollowups(ctx context.Context) {
	if e == nil || e.db == nil {
		return
	}
	closed, err := e.db.AutoCloseFollowups(ctx, time.Now())
	if err != nil {
		e.log.Error("bot: tutup otomatis tindak lanjut", "err", err)
	}
	for _, f := range closed {
		e.db.Log(ctx, "bot", "followup.autoclose",
			fmt.Sprintf("Tindak lanjut #%d untuk %s ditutup otomatis (lewat batas waktu)", f.ID, displayName(f.CustomerName)))
		e.broadcast(EventFollowup, f)
	}
	if len(closed) > 0 {
		e.broadcast(realtime.EventNotice, map[string]any{
			"level": "info", "text": fmt.Sprintf("%d tindak lanjut ditutup otomatis karena lewat batas waktu.", len(closed)),
		})
	}
}
