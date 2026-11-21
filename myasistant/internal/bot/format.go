package bot

import (
	"regexp"
	"strings"
)

// WhatsApp is not markdown. A model trained on chat interfaces writes
// "**Restart modem:**" and "### Langkah" by reflex, and WhatsApp shows those
// characters to the customer exactly as typed — the asterisks and hashes end up
// in the message. Everything here exists to undo that formatting before the
// text is sent.
//
// Emphasis is removed rather than translated into WhatsApp's own `*tebal*`
// syntax: one stray unmatched asterisk is enough to put the character back on
// the customer's screen, and a plain sentence never has that failure mode.
var (
	// reFencedKeep unwraps a code fence, keeping what was inside it. The tool
	// path deletes fences outright (they are usually leaked JSON); this catches
	// the ones that survive, on the plain reply path.
	reFencedKeep = regexp.MustCompile("(?s)```[a-zA-Z0-9]*\n?(.*?)```")
	reInlineCode = regexp.MustCompile("`([^`\n]*)`")
	// reLink keeps both halves: the URL matters most — it may be the payment
	// link — and the label often carries the invoice it belongs to.
	reLink    = regexp.MustCompile(`\[([^\]\n]*)\]\(\s*([^)\s]+)\s*\)`)
	reHeading = regexp.MustCompile(`(?m)^[ \t]*#{1,6}[ \t]*`)
	reQuote   = regexp.MustCompile(`(?m)^[ \t]*>[ \t]?`)
	reBullet  = regexp.MustCompile(`(?m)^([ \t]*)[*+][ \t]+`)
	// RE2 has no backreferences, so each rule character is spelled out.
	reRule   = regexp.MustCompile(`(?m)^[ \t]*(?:-{3,}|\*{3,}|_{3,})[ \t]*$`)
	reEmph   = regexp.MustCompile(`\*{1,3}([^*\n]+)\*{1,3}`)
	reUnder  = regexp.MustCompile(`__([^_\n]+)__`)
	reStrike = regexp.MustCompile(`~~([^~\n]+)~~`)
	// reStrayStar sweeps up whatever is left: an unclosed "**", a lone bullet
	// asterisk, the half of a pair the model forgot to finish.
	reStrayStar  = regexp.MustCompile(`\*+`)
	reDoubleCol  = regexp.MustCompile(`:\s*:\s*`)
	reTrailSpace = regexp.MustCompile(`(?m)[ \t]+$`)
	reBlankRun2  = regexp.MustCompile(`\n{3,}`)
)

// plainWhatsApp turns a model's markdown into text that reads correctly in a
// WhatsApp bubble. It never drops a URL and never drops a sentence; only the
// formatting characters go.
func plainWhatsApp(s string) string {
	if s == "" {
		return ""
	}
	s = reFencedKeep.ReplaceAllString(s, "$1")
	s = reInlineCode.ReplaceAllString(s, "$1")
	s = reLink.ReplaceAllStringFunc(s, func(m string) string {
		parts := reLink.FindStringSubmatch(m)
		label, url := strings.TrimSpace(parts[1]), strings.TrimSpace(parts[2])
		if label == "" || label == url {
			return url
		}
		return label + ": " + url
	})
	s = reHeading.ReplaceAllString(s, "")
	s = reQuote.ReplaceAllString(s, "")
	s = reRule.ReplaceAllString(s, "")
	s = reBullet.ReplaceAllString(s, "$1- ")
	s = reEmph.ReplaceAllString(s, "$1")
	s = reUnder.ReplaceAllString(s, "$1")
	s = reStrike.ReplaceAllString(s, "$1")
	s = reStrayStar.ReplaceAllString(s, "")
	s = reDoubleCol.ReplaceAllString(s, ": ")
	s = reTrailSpace.ReplaceAllString(s, "")
	s = reBlankRun2.ReplaceAllString(s, "\n\n")
	return strings.TrimSpace(s)
}
