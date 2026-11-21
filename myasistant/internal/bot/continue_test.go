package bot

import (
	"context"
	"encoding/json"
	"strings"
	"testing"

	"github.com/ragil/myasistant/internal/store"
)

// cutReply is a model turn the provider stopped at the token budget.
func cutReply(text string) string {
	payload, _ := json.Marshal(map[string]any{
		"choices": []map[string]any{{
			"finish_reason": "length",
			"message":       map[string]string{"role": "assistant", "content": text},
		}},
	})
	return string(payload)
}

func TestJoinContinuation(t *testing.T) {
	cases := []struct{ head, tail, want string }{
		// The model repeats the cut word, whole or half, and the echo is dropped.
		{"cek kab", "kabel LAN.", "cek kabel LAN."},
		{"restart modem", "modem, lalu tunggu.", "restart modem, lalu tunggu."},
		{"jatuh", "Jatuh tempo 25 Oktober.", "jatuh tempo 25 Oktober."},
		{"Langkah kedua: cek", "cek kabel.", "Langkah kedua: cek kabel."},
		// An echo that starts mid-word in the head is coincidence, not a repeat.
		{"pasang an", "antena baru", "pasang an antena baru"},
		// No repeat at all: two bare words get a space, punctuation does not.
		{"restart modem", "lalu tunggu.", "restart modem lalu tunggu."},
		{"restart modem", ", lalu tunggu.", "restart modem, lalu tunggu."},
		{"restart modem.", "Kemudian tunggu.\n", "restart modem.Kemudian tunggu."},
		{"Langkah kedua:", " cek kabel.", "Langkah kedua:cek kabel."},
		{"baris satu\n", "baris dua", "baris satu\nbaris dua"},
		{"", "  lanjut", "lanjut"},
		{"utuh", "", "utuh"},
	}
	for _, c := range cases {
		if got := joinContinuation(c.head, c.tail); got != c.want {
			t.Errorf("join(%q, %q) = %q, want %q", c.head, c.tail, got, c.want)
		}
	}
}

// A reply cut by max_tokens is continued and sent as one message, not as
// half a sentence.
func TestCutReplyIsContinuedBeforeSending(t *testing.T) {
	model := &stubModel{script: func(round int, body map[string]any) string {
		switch round {
		case 1:
			return cutReply("Langkah pertama: restart modem. Langkah kedua: cek kab")
		case 2:
			return textReply("kabel LAN ke modem. Kalau masih belum, kabari kami ya.")
		}
		return textReply("TIDAK BOLEH SAMPAI SINI")
	}}
	eng, sender, dev, chat := toolFixture(t, model, nil)
	eng.HandleIncoming(context.Background(), dev, chat, incoming(chat, dev, "C1", "internet mati, gimana?"))

	if sender.count() != 1 {
		t.Fatalf("expected one message, got %d", sender.count())
	}
	text, _ := sender.last()
	want := "Langkah pertama: restart modem. Langkah kedua: cek kabel LAN ke modem. Kalau masih belum, kabari kami ya."
	if text != want {
		t.Fatalf("reply = %q\nwant    %q", text, want)
	}
	if model.rounds() != 2 {
		t.Fatalf("model rounds = %d, want 2", model.rounds())
	}
	// The continuation turn carries the partial answer and the instruction to
	// carry on, and never offers tools.
	second := model.body(1)
	msgs := second["messages"].([]any)
	prev := msgs[len(msgs)-2].(map[string]any)
	last := msgs[len(msgs)-1].(map[string]any)
	if prev["role"] != "assistant" || !strings.HasSuffix(prev["content"].(string), "cek kab") {
		t.Errorf("the partial answer was not echoed back: %v", prev)
	}
	if last["role"] != "user" || !strings.Contains(last["content"].(string), "Lanjutkan") {
		t.Errorf("the continuation instruction is missing: %v", last)
	}
	if _, has := second["tools"]; has {
		t.Errorf("the continuation turn offered tools: %v", second["tools"])
	}
}

// The continuation budget is bounded: a model that keeps hitting the limit
// is cut off after maxContinuations extra turns and what exists is sent.
func TestContinuationIsBounded(t *testing.T) {
	model := &stubModel{script: func(round int, body map[string]any) string {
		return cutReply("bagian" + string(rune('0'+round)))
	}}
	eng, sender, dev, chat := toolFixture(t, model, nil)
	eng.HandleIncoming(context.Background(), dev, chat, incoming(chat, dev, "C2", "jelaskan paket"))

	if model.rounds() != 1+maxContinuations {
		t.Fatalf("model rounds = %d, want %d", model.rounds(), 1+maxContinuations)
	}
	text, _ := sender.last()
	if text != "bagian1 bagian2 bagian3" {
		t.Fatalf("reply = %q", text)
	}
}

// When the continuation call itself fails, the customer still gets the first
// half rather than nothing.
func TestContinuationFailureStillSendsPartial(t *testing.T) {
	model := &stubModel{
		script: func(round int, body map[string]any) string {
			if round == 1 {
				return cutReply("Tagihan Anda Rp150.000, jatuh tempo")
			}
			return `{"error":{"message":"upstream busy"}}`
		},
		status: func(round int, body map[string]any) int {
			if round == 1 {
				return 200
			}
			return 503
		},
	}
	eng, sender, dev, chat := toolFixture(t, model, nil)
	eng.HandleIncoming(context.Background(), dev, chat, incoming(chat, dev, "C3", "tagihan?"))

	if sender.count() != 1 {
		t.Fatalf("expected the partial reply to be sent, got %d messages", sender.count())
	}
	text, src := sender.last()
	if src != store.SourceAI || text != "Tagihan Anda Rp150.000, jatuh tempo" {
		t.Fatalf("reply = %q (%s)", text, src)
	}
}

// On the tool path the continuation must see the tool results, or the second
// half is written without the data the first half quoted.
func TestCutReplyOnToolPathKeepsToolResults(t *testing.T) {
	model := &stubModel{script: func(round int, body map[string]any) string {
		switch round {
		case 1:
			return toolCallReply("call_1", "get_customer", `{"customer_id":"PLG-007"}`)
		case 2:
			return cutReply("Halo Budi, tagihan Anda Rp150.000 dan jatuh")
		}
		return textReply("jatuh tempo 25 Oktober 2026.")
	}}
	bill := &billingStub{customer: `{"ok":true,"count":1,"terverifikasi":true,"pelanggan":[
		{"company":"a","id":7,"customer_id":"PLG-007","name":"Budi","whatsapp":"628111222",
		 "status":"active","service_status":"aktif","package":"Home 20Mbps","verifikasi":"nomor_terdaftar"}]}`}
	eng, sender, dev, chat := toolFixture(t, model, bill)
	eng.HandleIncoming(context.Background(), dev, chat, incoming(chat, dev, "C4", "tagihan saya berapa?"))

	text, _ := sender.last()
	if text != "Halo Budi, tagihan Anda Rp150.000 dan jatuh tempo 25 Oktober 2026." {
		t.Fatalf("reply = %q", text)
	}
	if model.rounds() != 3 {
		t.Fatalf("model rounds = %d, want 3", model.rounds())
	}
	third := model.body(2)
	roles := []string{}
	for _, m := range third["messages"].([]any) {
		roles = append(roles, m.(map[string]any)["role"].(string))
	}
	joined := strings.Join(roles, ",")
	if !strings.Contains(joined, "tool") {
		t.Errorf("the continuation turn lost the tool results: %s", joined)
	}
	if !strings.HasSuffix(joined, "assistant,user") {
		t.Errorf("the continuation turn is not partial+instruction: %s", joined)
	}
}
