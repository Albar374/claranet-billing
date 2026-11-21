package bot

import (
	"context"
	"strings"
	"unicode"

	"github.com/ragil/myasistant/internal/ai"
)

// A reply that stops mid-sentence is the most visible way the bot fails: the
// customer reads "Langkah kedua: cek kabel" and nothing after it. The provider
// says when this happens — finish_reason is "length" (OpenAI wording) or
// "max_tokens" (Anthropic wording) instead of "stop" — and until now that
// verdict was parsed and then ignored. Everything here acts on it: the model is
// asked to carry on from where it stopped, and the two halves are sent as one
// message.
const (
	// maxContinuations bounds how many extra turns a cut reply may cost. Two
	// triples the budget of the configured max_tokens, which is plenty for a
	// support answer; a model that is still going after that is rambling, and
	// the rest is dropped rather than paid for.
	maxContinuations = 2

	continuePrompt = "Jawabanmu terpotong karena batas panjang. Lanjutkan jawaban itu: mulai dengan mengulang persis " +
		"kata terakhir yang sudah kamu tulis (termasuk kalau kata itu baru setengah), lalu teruskan sampai selesai. " +
		"Jangan mengulang kalimat sebelumnya, jangan ada pembukaan, dan jangan menyebut bahwa jawabanmu terpotong."

	// minOverlap is the shortest echo of the head that counts as the model
	// repeating itself. Below it, a shared letter or two is coincidence.
	minOverlap = 3
)

// cutByLimit reports whether the provider stopped the reply at the token
// budget rather than because the model was done.
func cutByLimit(reason string) bool {
	switch strings.ToLower(strings.TrimSpace(reason)) {
	case "length", "max_tokens":
		return true
	}
	return false
}

// continueIfCut asks the model to finish a reply the token budget cut short.
// msgs is the full conversation that produced resp — on the tool path that
// includes the tool results, which the continuation needs as much as the first
// half did. The returned response carries the joined text; on any failure the
// partial answer is returned as it was, because half an answer still beats
// none at all.
func (e *Engine) continueIfCut(ctx context.Context, req ai.ChatRequest, msgs []ai.Message, resp *ai.ChatResponse) *ai.ChatResponse {
	if resp == nil || e.ai == nil {
		return resp
	}
	for part := 1; part <= maxContinuations && cutByLimit(resp.FinishReason) && strings.TrimSpace(resp.Content) != ""; part++ {
		e.log.Warn("bot: balasan AI terpotong batas max_tokens, meminta lanjutan",
			"max_tokens", req.MaxTokens, "bagian", part+1, "panjang", len([]rune(resp.Content)))
		turn := req
		turn.Tools, turn.ToolChoice = nil, ""
		turn.Messages = append(append([]ai.Message(nil), msgs...),
			ai.Message{Role: "assistant", Content: resp.Content},
			ai.Message{Role: "user", Content: continuePrompt},
		)
		more, err := e.ai.Chat(ctx, turn)
		if err != nil {
			e.log.Warn("bot: lanjutan balasan gagal, mengirim bagian yang ada", "err", err)
			break
		}
		if strings.TrimSpace(more.Content) == "" {
			break
		}
		resp.Content = joinContinuation(resp.Content, more.Content)
		resp.FinishReason = more.FinishReason
		resp.PromptTokens += more.PromptTokens
		resp.CompletionTokens += more.CompletionTokens
		resp.TotalTokens += more.TotalTokens
		resp.Latency += more.Latency
	}
	return resp
}

// joinContinuation glues the second half of a reply onto the first. The cut
// can land anywhere: inside a word ("cek kab"), between two words, or after a
// full stop, and the AI client trims trailing whitespace, so the head never
// says which. The continuation prompt therefore asks the model to open by
// repeating the last word it wrote, and the longest such echo is dropped
// before joining. When the model did not repeat anything, two bare words are
// separated by a space and anything else is joined as is.
func joinContinuation(head, tail string) string {
	tail = strings.TrimSpace(tail)
	if head == "" {
		return tail
	}
	if tail == "" {
		return head
	}
	hr, tr := []rune(head), []rune(tail)
	if k := overlap(hr, tr); k > 0 {
		return head + string(tr[k:])
	}
	last, first := hr[len(hr)-1], tr[0]
	if unicode.IsSpace(last) {
		return head + tail
	}
	if wordRune(last) && wordRune(first) {
		return head + " " + tail
	}
	return head + tail
}

// overlap returns the length of the longest suffix of head that the tail
// begins with, compared case-insensitively, or 0 when it is shorter than
// minOverlap. The match must start at a word boundary in the head: the model
// was told to repeat a word, and "an" + "antena" is not it doing so.
func overlap(head, tail []rune) int {
	max := len(head)
	if len(tail) < max {
		max = len(tail)
	}
	for k := max; k >= minOverlap; k-- {
		start := len(head) - k
		if start > 0 && wordRune(head[start-1]) && wordRune(head[start]) {
			continue
		}
		if strings.EqualFold(string(head[start:]), string(tail[:k])) {
			return k
		}
	}
	return 0
}

func wordRune(r rune) bool { return unicode.IsLetter(r) || unicode.IsDigit(r) }
