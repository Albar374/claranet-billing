package bot

import (
	"context"
	"fmt"
	"time"

	"github.com/ragil/myasistant/internal/store"
)

// takeoverByPhone is what the dashboard prints in "Diambil alih oleh …".
//
// It is a phrase and not a name on purpose: no operator account can be called
// this, so the badge never looks like it is blaming a colleague for something
// that actually came from the handset.
const takeoverByPhone = "admin lewat HP"

// phoneTakeoverMaxAge is how old a phone-typed reply may be and still count as
// a live hand-over.
//
// The floor is the whole reason this feature is safe to ship. whatsmeow does
// not only deliver what is happening now: a re-link, an offline queue drained
// after a long disconnect, or an unavailable-message re-request all hand us
// own-messages the owner typed long ago. Without a floor the first reconnect
// would flip every conversation the owner has ever answered by hand into
// manual at once and the bot would go silent across the board. A reply that
// means "I am handling this one myself" is seconds old, so a few minutes is
// already generous. The history-sync replays that carry a WebMessageInfo are
// dropped earlier, in internal/wa; this catches the rest.
const phoneTakeoverMaxAge = 5 * time.Minute

// NoteOutgoingFromPhone flips a conversation to manual because a human just
// answered the customer by typing in the WhatsApp app on the linked phone.
//
// internal/wa calls this only for an outgoing message that this application
// did not send itself (ours are stored at send time, so their echo is
// discarded as a duplicate long before the hook runs) and that did not come
// out of a history sync. Status broadcasts, newsletters and empty payloads are
// filtered there too, so none of that is re-checked here.
func (e *Engine) NoteOutgoingFromPhone(ctx context.Context, dev *store.Device, chat *store.Chat, msg *store.Message) {
	defer func() {
		if r := recover(); r != nil {
			e.notifyError("engine panic", fmt.Errorf("%v", r))
		}
	}()
	if dev == nil || chat == nil || msg == nil || !msg.FromMe {
		return
	}
	// A zero timestamp never reaches us from the live path — wa stamps the row
	// with now() when WhatsApp omits one — so it is treated as fresh instead of
	// being read as "very old" and thrown away.
	if ts := msg.Timestamp; !ts.IsZero() && time.Since(ts) > phoneTakeoverMaxAge {
		return
	}
	// Groups stay with the bot. There it only speaks when the configured
	// trigger word appears, so it is not talking over the humans in the thread
	// anyway; flipping on every line the owner types in a group would mute the
	// trigger for every other member for the whole takeover window.
	if chat.IsGroup {
		return
	}
	// A reply typed on the phone is staff giving the customer an answer, which
	// moves an open follow-up to progress whatever the AI mode is.
	e.NoteHumanReply(ctx, chat, msg.Body, "CS (ponsel)")
	// Nothing to take over from when the bot was never going to answer this
	// conversation: a takeover badge on such a chat only tells the operator
	// something untrue about why it is quiet.
	if !dev.AutoReply || !dev.ReplyPrivate {
		return
	}

	// The same lock the reply pipeline holds, so the two cannot interleave: a
	// customer message that arrives together with this one either waits and
	// then finds the chat already manual, or has gone out before we flip.
	mu := e.lockFor(chat.ID)
	mu.Lock()
	defer mu.Unlock()

	fresh, err := e.db.ChatByID(ctx, chat.ID)
	if err != nil {
		e.log.Error("bot: reload chat for phone takeover", "chat", chat.ID, "err", err)
		return
	}
	chat = fresh

	switch chat.AIMode {
	case store.AIModeOff:
		// Off is a standing decision that this conversation gets no AI at all.
		// Manual outranks nothing here: it carries an expiry, so writing it
		// would eventually hand an opted-out chat back to the bot.
		return
	case store.AIModeManual:
		// Already manual, so only the window is pushed out, otherwise the bot
		// would resume halfway through the exchange. Whoever owns the takeover
		// keeps owning it — an escalation stores "supervisor" and the
		// dashboard badges that case separately.
		by := chat.TakeoverBy
		if by == "" {
			by = takeoverByPhone
		}
		if err := e.Takeover(ctx, chat, by); err != nil {
			e.log.Error("bot: refresh manual window from phone", "chat", chat.ID, "err", err)
		}
		return
	}

	if err := e.Takeover(ctx, chat, takeoverByPhone); err != nil {
		e.log.Error("bot: phone takeover", "chat", chat.ID, "err", err)
		return
	}
	// Only the conversation is named. The audit log sits on a page an operator
	// leaves open, and a takeover entry that quoted the reply would turn it
	// into a second, unprotected copy of the transcript.
	e.db.Log(ctx, "whatsapp", "takeover.phone",
		fmt.Sprintf("Chat %s dibalas langsung dari aplikasi WhatsApp, AI dihentikan", chat.Name))
	e.log.Info("bot: chat diambil alih dari aplikasi whatsapp", "chat", chat.Name)
}
