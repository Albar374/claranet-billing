package billing

import (
	"bytes"
	"context"
	"encoding/json"
	"errors"
	"fmt"
	"net/http"
	"strings"
)

// ChatReplyPath is where billing receives the bot's answers for the customer
// app chat ("Aplikasi Pelanggan" channel).
const ChatReplyPath = "/api/integrasi/chat/balas"

// chatReplyAttempts is the short retry budget of one answer: the first try plus
// two more on a dropped connection or a 5xx. A 4xx is billing deciding and is
// never retried. external_id makes a replay harmless on the billing side.
const chatReplyAttempts = 3

// ChatReply is one answer for a conversation in the customer app. The JSON
// names are the contract with billing (POST /api/integrasi/chat/balas).
type ChatReply struct {
	ConversationID int64  `json:"conversation_id"`
	CustomerID     int64  `json:"customer_id"`
	Text           string `json:"text"`
	// Source is "ai", "rule" or "manual".
	Source     string `json:"source"`
	SenderName string `json:"sender_name"`
	// Handoff asks billing to switch the AI off for this conversation and
	// call a human CS. Text may be empty then.
	Handoff bool `json:"handoff"`
	// ReplyTo is billing's id of the customer message being answered, when
	// known.
	ReplyTo    int64  `json:"reply_to,omitempty"`
	ExternalID string `json:"external_id"`
}

// SendChatReply delivers one answer to billing, scoped to a company with the
// X-Company header. It returns billing's id for the stored message.
func (c *Client) SendChatReply(ctx context.Context, company string, r ChatReply) (int64, error) {
	if c == nil {
		return 0, errors.New("billing: integrasi billing belum diatur")
	}
	if strings.TrimSpace(r.Text) == "" && !r.Handoff {
		return 0, errors.New("billing: balasan chat kosong")
	}
	payload, err := json.Marshal(r)
	if err != nil {
		return 0, err
	}
	headers := map[string]string{"X-Company": strings.ToLower(strings.TrimSpace(company))}
	data, _, err := c.doAttempts(ctx, http.MethodPost, ChatReplyPath, payload, headers, chatReplyAttempts)
	if err != nil {
		return 0, err
	}
	var out struct {
		Success   *bool  `json:"success"`
		MessageID int64  `json:"message_id"`
		Message   string `json:"message"`
	}
	if trimmed := bytes.TrimSpace(data); len(trimmed) > 0 {
		if err := json.Unmarshal(trimmed, &out); err != nil {
			return 0, fmt.Errorf("billing: jawaban %s tidak bisa dibaca: %w", ChatReplyPath, err)
		}
	}
	if out.Success != nil && !*out.Success {
		msg := strings.TrimSpace(out.Message)
		if msg == "" {
			msg = "ditolak tanpa keterangan"
		}
		return 0, fmt.Errorf("billing: balasan chat ditolak: %s", msg)
	}
	return out.MessageID, nil
}
