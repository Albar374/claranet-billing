package httpapi

import (
	"net/http"
	"regexp"
	"strings"

	"github.com/ragil/myasistant/internal/store"
)

// Closing a conversation out, and resolving the people tagged inside it.

// finishRequest is the body of POST /api/chats/{id}/finish.
type finishRequest struct {
	Note string `json:"note"`
	// Force closes a chat whose check has not come back yet. It exists so a
	// check that will never return — a customer who stopped answering, a
	// result nobody will ever fill in — cannot leave a conversation that can
	// never be closed. The operator is told what is unfinished first.
	Force bool `json:"force"`
}

// chatStillChecking reports whether a chat is waiting on a check, and why.
//
// "Masih dalam pengecekan" has one honest marker in this system: a follow-up
// is open and nothing has written a check result to it yet. The bot fills
// CheckedAt the moment a customer/line/modem lookup returns, so a row without
// it means the question "apa yang sebenarnya terjadi" has not been answered —
// and a conversation closed at that point is closed on a guess.
//
// An unresolved escalation deliberately does NOT count: that is a human queue,
// and the operator clicking Selesaikan is usually the human it was queued to.
func chatStillChecking(f *store.Followup) (bool, string) {
	if f == nil {
		return false, ""
	}
	if f.CheckedAt == nil {
		return true, "hasil pengecekan sistem belum ada"
	}
	if strings.EqualFold(strings.TrimSpace(f.SystemCheck), "Belum ada pengecekan sistem") {
		return true, "pengecekan sistem belum menghasilkan apa pun"
	}
	return false, ""
}

// apiFinishChat is the "Selesaikan chat" button.
//
// Finishing a conversation is four small acts that operators were doing one at
// a time, in four different places: close the follow-up, close the hand-over,
// give the chat back to the bot, and clear the unread badge. Each is harmless
// on its own and each was easy to forget, which is how a chat ends up handled
// but still sitting in the follow-up list a week later.
//
// It refuses to close a conversation that is still being checked. A chat where
// the bot said "kami cek dulu" and the check has not returned is not finished,
// whatever the operator's intention was, so the button marks the follow-up as
// sedang diproses and closes nothing. Force is how an operator overrides that
// once they know the check will never come back.
//
// Everything it does is reversible — a follow-up can be reopened, a chat can
// be taken over again — so it needs a confirmation and no more than that. What
// it does NOT do is archive or delete: those hide a conversation, they have
// their own buttons, and bundling them into "selesai" would make this button
// something an operator hesitates over.
func (s *Server) apiFinishChat(w http.ResponseWriter, r *http.Request) {
	c, ok := s.chat(w, r)
	if !ok {
		return
	}
	var req finishRequest
	if r.ContentLength > 0 && !decodeBody(w, r, &req) {
		return
	}
	by := actor(r)
	note := strings.TrimSpace(req.Note)
	if note == "" {
		note = "Diselesaikan dari room chat"
	}
	out := map[string]any{"mode": "done", "followup": false, "escalation": false, "released": false}

	open, err := s.db.OpenFollowupForChat(r.Context(), c.ID)
	if err != nil {
		s.fail(w, r, err, "gagal memuat tindak lanjut")
		return
	}
	// Still being checked: mark it in progress and stop here. Nothing is
	// closed, the hand-over stays where it is, and the chat keeps whoever is
	// handling it — the point of the button is to finish a conversation, and
	// this one is not finished yet.
	if checking, why := chatStillChecking(open); checking && !req.Force {
		if note == "Diselesaikan dari room chat" {
			note = "Masih dalam pengecekan — diproses dari room chat"
		}
		if open.Status != store.FollowupProgress {
			if err := s.db.SetFollowupStatus(r.Context(), open.ID, store.FollowupProgress, by, note); err != nil {
				s.fail(w, r, err, "gagal menandai tindak lanjut sedang diproses")
				return
			}
		}
		if c.Unread > 0 {
			if err := s.db.MarkChatRead(r.Context(), c.ID); err != nil {
				s.log.Warn("httpapi: gagal menandai chat terbaca", "chat", c.ID, "err", err)
			}
		}
		s.audit(r, "chat.progress", c.Name)
		out["mode"] = "progress"
		out["reason"] = why
		out["followup_id"] = open.ID
		if fresh, err := s.db.ChatByID(r.Context(), c.ID); err == nil {
			out["chat"] = fresh
		} else {
			out["chat"] = c
		}
		writeJSON(w, http.StatusOK, out)
		return
	}

	if open != nil {
		if err := s.db.SetFollowupStatus(r.Context(), open.ID, store.FollowupDone, by, note); err != nil {
			s.log.Warn("httpapi: gagal menutup tindak lanjut", "id", open.ID, "err", err)
		} else {
			out["followup"] = true
		}
	}
	if e, err := s.db.OpenEscalationForChat(r.Context(), c.ID); err == nil && e != nil {
		if done, err := s.db.ResolveEscalation(r.Context(), e.ID, by, note); err != nil {
			s.log.Warn("httpapi: gagal menutup eskalasi", "id", e.ID, "err", err)
		} else {
			out["escalation"] = done
		}
	}
	// Back to the bot: a finished conversation must not stay muted, or the
	// customer's next message is answered by nobody. The engine's Release also
	// pushes the chat to open dashboards; without an engine attached the mode
	// still has to come off manual, because leaving it there is the one outcome
	// that silently costs the customer an answer.
	if c.AIMode == store.AIModeManual {
		var err error
		if s.bot != nil {
			err = s.bot.Release(r.Context(), c)
		} else {
			err = s.db.SetChatAIMode(r.Context(), c.ID, store.AIModeAuto, "", nil)
		}
		if err != nil {
			s.log.Warn("httpapi: gagal melepas chat", "chat", c.ID, "err", err)
		} else {
			out["released"] = true
		}
	}
	if c.Unread > 0 {
		if err := s.db.MarkChatRead(r.Context(), c.ID); err != nil {
			s.log.Warn("httpapi: gagal menandai chat terbaca", "chat", c.ID, "err", err)
		}
	}
	s.audit(r, "chat.finish", c.Name)
	if fresh, err := s.db.ChatByID(r.Context(), c.ID); err == nil {
		out["chat"] = fresh
	} else {
		out["chat"] = c
	}
	writeJSON(w, http.StatusOK, out)
}

// reMentionDigits matches the way WhatsApp writes a mention into the message
// text: an at-sign and the user part of the mentioned address.
var reMentionDigits = regexp.MustCompile(`@(\d{6,20})`)

// apiChatMentions answers GET /api/chats/{id}/mentions.
//
// A mention arrives in the body as "@628111222333" — the address, not a name —
// so a group chat full of tags reads as a wall of digits. This resolves the
// ones this device has a saved contact name for; the rest the page prints as
// the number itself, which is at least something an operator can dial.
//
// It scans the chat rather than one page of it, so scrolling back does not
// need a second round trip, and it is a separate endpoint so the documented
// shape of the messages list stays what it was.
func (s *Server) apiChatMentions(w http.ResponseWriter, r *http.Request) {
	c, ok := s.chat(w, r)
	if !ok {
		return
	}
	msgs, err := s.db.ListMessages(r.Context(), c.ID, mentionScanMessages, 0)
	if err != nil {
		s.fail(w, r, err, "gagal memuat pesan")
		return
	}
	seen := map[string]bool{}
	var digits []string
	for _, m := range msgs {
		for _, hit := range reMentionDigits.FindAllStringSubmatch(m.Body, -1) {
			if d := hit[1]; !seen[d] {
				seen[d] = true
				digits = append(digits, d)
				if len(digits) >= mentionCap {
					break
				}
			}
		}
		if len(digits) >= mentionCap {
			break
		}
	}
	names, err := s.db.ContactNamesFor(r.Context(), c.DeviceID, digits)
	if err != nil {
		s.fail(w, r, err, "gagal memuat kontak")
		return
	}
	writeJSON(w, http.StatusOK, map[string]any{"mentions": names})
}

const (
	// mentionScanMessages bounds the scan: a chat with ten thousand messages
	// does not need all of them to resolve the handful of names in it.
	mentionScanMessages = 500
	// mentionCap bounds the lookup, so one strange message full of numbers
	// cannot turn into a thousand-row IN clause.
	mentionCap = 60
)
