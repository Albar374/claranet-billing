// Package ai is an OpenAI-compatible chat client for the 9Router gateway.
package ai

import (
	"bytes"
	"context"
	"encoding/json"
	"errors"
	"fmt"
	"io"
	"log/slog"
	"net/http"
	"strings"
	"sync"
	"time"
)

// retryBackoff is the wait before each retry (2 retries in total).
var retryBackoff = []time.Duration{500 * time.Millisecond, 1500 * time.Millisecond}

const maxErrBody = 512

// Tool is one callable function offered to the model. Only "function" tools
// exist in the OpenAI dialect the 9Router gateway speaks, so Type is always
// "function"; it is kept explicit because the wire format demands it.
type Tool struct {
	Type     string       `json:"type"` // always "function"
	Function ToolFunction `json:"function"`
}

// ToolFunction is the callable half of a Tool. Parameters stays a raw JSON
// message because the schema is authored elsewhere (the billing catalogue) and
// must survive the round trip byte for byte — re-modelling it here would only
// lose fields the upstream validator cares about.
type ToolFunction struct {
	Name        string          `json:"name"`
	Description string          `json:"description"`
	Parameters  json.RawMessage `json:"parameters"`
}

// ToolCall is the model asking for one function to be run. Arguments arrives as
// a JSON *string* (the provider's own encoding), not as an object, so it is
// decoded by whoever executes the call.
type ToolCall struct {
	ID       string `json:"id"`
	Type     string `json:"type"`
	Function struct {
		Name      string `json:"name"`
		Arguments string `json:"arguments"`
	} `json:"function"`
}

// Message is one chat turn. The tool fields are omitempty on purpose: some
// providers reject a request that carries a null tool_call_id or an empty
// tool_calls array on an ordinary user turn.
//
// Images is the multi-modal half of a turn. It is json:"-" because the wire
// format does not carry a separate field for it: a turn with pictures is sent
// as OpenAI's array of content parts instead of a plain string, which
// MarshalJSON below takes care of.
type Message struct {
	Role       string     `json:"role"` // system | user | assistant | tool
	Content    string     `json:"content"`
	Name       string     `json:"name,omitempty"`
	ToolCallID string     `json:"tool_call_id,omitempty"`
	ToolCalls  []ToolCall `json:"tool_calls,omitempty"`
	Images     []Image    `json:"-"`
}

// TextMessage builds an ordinary text turn.
func TextMessage(role, text string) Message {
	return Message{Role: role, Content: text}
}

// WithImages returns a copy of the turn carrying the given pictures. Empty
// images are dropped, so a caller may hand over whatever it managed to load
// without filtering first.
func (m Message) WithImages(imgs ...Image) Message {
	out := m
	out.Images = nil
	for _, img := range imgs {
		if len(img.Data) == 0 {
			continue
		}
		out.Images = append(out.Images, img)
	}
	return out
}

// HasImages reports whether this turn carries at least one picture.
func (m Message) HasImages() bool { return len(m.Images) > 0 }

// StripImages returns a copy of msgs with every picture removed, plus the
// number dropped. The text survives untouched, so the very same turn can be
// put to a model that cannot see.
func StripImages(msgs []Message) ([]Message, int) {
	dropped := 0
	out := make([]Message, len(msgs))
	copy(out, msgs)
	for i := range out {
		if n := len(out[i].Images); n > 0 {
			dropped += n
			out[i].Images = nil
		}
	}
	return out, dropped
}

// wireMessage is what actually goes over the wire. Content is typed as any so
// one struct can serialise both shapes the API accepts: a bare string for an
// ordinary turn, an array of parts for a turn with pictures.
type wireMessage struct {
	Role       string     `json:"role"`
	Content    any        `json:"content"`
	Name       string     `json:"name,omitempty"`
	ToolCallID string     `json:"tool_call_id,omitempty"`
	ToolCalls  []ToolCall `json:"tool_calls,omitempty"`
}

// contentPart is one element of the multi-part form: either {"type":"text"}
// or {"type":"image_url"}.
type contentPart struct {
	Type     string        `json:"type"`
	Text     string        `json:"text,omitempty"`
	ImageURL *imageURLPart `json:"image_url,omitempty"`
}

type imageURLPart struct {
	URL string `json:"url"`
}

// MarshalJSON keeps a text-only turn byte-for-byte as it has always been — a
// bare string — because every existing call site and the tool loop depend on
// that shape, and several providers reject a one-element array where they
// expect a string (role:"tool" turns especially).
func (m Message) MarshalJSON() ([]byte, error) {
	w := wireMessage{
		Role: m.Role, Content: m.Content, Name: m.Name,
		ToolCallID: m.ToolCallID, ToolCalls: m.ToolCalls,
	}
	if len(m.Images) > 0 {
		parts := make([]contentPart, 0, len(m.Images)+1)
		if m.Content != "" {
			parts = append(parts, contentPart{Type: "text", Text: m.Content})
		}
		for _, img := range m.Images {
			parts = append(parts, contentPart{Type: "image_url", ImageURL: &imageURLPart{URL: img.DataURL()}})
		}
		w.Content = parts
	}
	return json.Marshal(w)
}

// ChatRequest describes a completion request. Zero Temperature/MaxTokens are
// omitted on the wire: several models served by the gateway answer HTTP 400 to
// an explicit temperature, a lesson taken from the billing app's own client.
type ChatRequest struct {
	Model       string
	Messages    []Message
	Temperature float64
	MaxTokens   int
	Tools       []Tool
	ToolChoice  string
}

// ChatResponse is the parsed completion. ToolCalls is non-empty when the model
// wants data before it can answer; the caller is expected to run them and ask
// again. FinishReason carries the provider's own verdict ("stop", "tool_calls",
// "length") for callers that need to tell a truncated answer from a finished one.
type ChatResponse struct {
	Content          string
	Model            string
	PromptTokens     int
	CompletionTokens int
	TotalTokens      int
	Latency          time.Duration
	ToolCalls        []ToolCall
	FinishReason     string
}

// ModelInfo describes a model offered by the gateway.
type ModelInfo struct {
	ID      string `json:"id"`
	Name    string `json:"name"`
	Context int    `json:"context_length"`
}

// Client talks to an OpenAI-compatible endpoint; it is safe for concurrent use.
type Client struct {
	mu      sync.RWMutex
	baseURL string
	apiKey  string
	model   string
	http    *http.Client
	log     *slog.Logger
}

// New creates a client. The log may be nil.
func New(baseURL, apiKey, model string, log *slog.Logger) *Client {
	if log == nil {
		log = slog.Default()
	}
	return &Client{
		baseURL: normalizeBase(baseURL),
		apiKey:  strings.TrimSpace(apiKey),
		model:   strings.TrimSpace(model),
		http:    &http.Client{Timeout: 60 * time.Second},
		log:     log,
	}
}

func normalizeBase(u string) string {
	return strings.TrimRight(strings.TrimSpace(u), "/")
}

// Configure swaps base URL, API key and default model at runtime.
func (c *Client) Configure(baseURL, apiKey, model string) {
	c.mu.Lock()
	defer c.mu.Unlock()
	c.baseURL = normalizeBase(baseURL)
	c.apiKey = strings.TrimSpace(apiKey)
	c.model = strings.TrimSpace(model)
}

// Config returns the current base URL, API key and default model.
func (c *Client) Config() (baseURL, apiKey, model string) {
	c.mu.RLock()
	defer c.mu.RUnlock()
	return c.baseURL, c.apiKey, c.model
}

// Ready reports whether an API key is configured.
func (c *Client) Ready() bool {
	_, key, _ := c.Config()
	return key != ""
}

// contentField accepts a plain string or an array of {type,text} parts.
type contentField string

// UnmarshalJSON implements json.Unmarshaler.
func (f *contentField) UnmarshalJSON(b []byte) error {
	b = bytes.TrimSpace(b)
	if len(b) == 0 || bytes.Equal(b, []byte("null")) {
		*f = ""
		return nil
	}
	if b[0] == '"' {
		var s string
		if err := json.Unmarshal(b, &s); err != nil {
			return err
		}
		*f = contentField(s)
		return nil
	}
	var parts []struct {
		Type string `json:"type"`
		Text string `json:"text"`
	}
	if err := json.Unmarshal(b, &parts); err != nil {
		return fmt.Errorf("unsupported content shape: %w", err)
	}
	var sb strings.Builder
	for _, p := range parts {
		sb.WriteString(p.Text)
	}
	*f = contentField(sb.String())
	return nil
}

type chatBody struct {
	Model       string    `json:"model"`
	Messages    []Message `json:"messages"`
	Temperature float64   `json:"temperature,omitempty"`
	MaxTokens   int       `json:"max_tokens,omitempty"`
	Tools       []Tool    `json:"tools,omitempty"`
	ToolChoice  string    `json:"tool_choice,omitempty"`
	Stream      bool      `json:"stream"`
}

type chatReply struct {
	Model   string `json:"model"`
	Choices []struct {
		FinishReason string `json:"finish_reason"`
		Message      struct {
			Content   contentField `json:"content"`
			ToolCalls []ToolCall   `json:"tool_calls"`
		} `json:"message"`
	} `json:"choices"`
	Usage struct {
		PromptTokens     int `json:"prompt_tokens"`
		CompletionTokens int `json:"completion_tokens"`
		TotalTokens      int `json:"total_tokens"`
	} `json:"usage"`
}

// do performs a request with retries on network errors, 429 and 5xx.
func (c *Client) do(ctx context.Context, method, path string, payload []byte) ([]byte, error) {
	base, key, _ := c.Config()
	if base == "" {
		return nil, errors.New("ai: base URL belum diatur")
	}
	var lastErr error
	for attempt := 0; attempt <= len(retryBackoff); attempt++ {
		if attempt > 0 {
			select {
			case <-ctx.Done():
				return nil, ctx.Err()
			case <-time.After(retryBackoff[attempt-1]):
			}
		}
		var body io.Reader
		if payload != nil {
			body = bytes.NewReader(payload)
		}
		req, err := http.NewRequestWithContext(ctx, method, base+path, body)
		if err != nil {
			return nil, err
		}
		req.Header.Set("Authorization", "Bearer "+key)
		req.Header.Set("Content-Type", "application/json")
		req.Header.Set("Accept", "application/json")
		req.Header.Set("HTTP-Referer", "https://github.com/ragil/myasistant")
		req.Header.Set("X-Title", "MyAsistant")

		resp, err := c.http.Do(req)
		if err != nil {
			if ctx.Err() != nil {
				return nil, ctx.Err()
			}
			lastErr = fmt.Errorf("ai: request failed: %w", err)
			c.log.Warn("ai request failed", "attempt", attempt+1, "err", err)
			continue
		}
		data, rerr := io.ReadAll(io.LimitReader(resp.Body, 8<<20))
		resp.Body.Close()
		if rerr != nil {
			lastErr = fmt.Errorf("ai: read body: %w", rerr)
			continue
		}
		if resp.StatusCode >= 200 && resp.StatusCode < 300 {
			return data, nil
		}
		snippet := data
		if len(snippet) > maxErrBody {
			snippet = snippet[:maxErrBody]
		}
		lastErr = fmt.Errorf("ai: HTTP %d: %s", resp.StatusCode, strings.TrimSpace(string(snippet)))
		if resp.StatusCode == http.StatusTooManyRequests || resp.StatusCode >= 500 {
			c.log.Warn("ai retryable status", "status", resp.StatusCode, "attempt", attempt+1)
			continue
		}
		return nil, lastErr
	}
	return nil, lastErr
}

// Chat sends a non-streaming chat completion.
func (c *Client) Chat(ctx context.Context, req ChatRequest) (*ChatResponse, error) {
	_, key, def := c.Config()
	if key == "" {
		return nil, errors.New("ai: API key belum diatur (Pengaturan > AI)")
	}
	model := strings.TrimSpace(req.Model)
	if model == "" {
		model = def
	}
	if model == "" {
		return nil, errors.New("ai: model belum diatur")
	}
	payload, err := json.Marshal(chatBody{
		Model: model, Messages: req.Messages,
		Temperature: req.Temperature, MaxTokens: req.MaxTokens,
		Tools: req.Tools, ToolChoice: req.ToolChoice,
	})
	if err != nil {
		return nil, err
	}
	start := time.Now()
	data, err := c.do(ctx, http.MethodPost, "/chat/completions", payload)
	if err != nil {
		return nil, err
	}
	var r chatReply
	if err := json.Unmarshal(data, &r); err != nil {
		return nil, fmt.Errorf("ai: invalid response: %w", err)
	}
	if len(r.Choices) == 0 {
		return nil, errors.New("ai: response has no choices")
	}
	// A tool-calling turn legitimately carries empty content, so an empty reply
	// is never an error here; the caller decides what to do with it.
	out := &ChatResponse{
		Content:          strings.TrimRight(string(r.Choices[0].Message.Content), " \t\r\n"),
		ToolCalls:        r.Choices[0].Message.ToolCalls,
		FinishReason:     r.Choices[0].FinishReason,
		Model:            r.Model,
		PromptTokens:     r.Usage.PromptTokens,
		CompletionTokens: r.Usage.CompletionTokens,
		TotalTokens:      r.Usage.TotalTokens,
		Latency:          time.Since(start),
	}
	if out.Model == "" {
		out.Model = model
	}
	return out, nil
}

// Complete is a convenience wrapper for a single system + user prompt.
func (c *Client) Complete(ctx context.Context, system, user string) (string, error) {
	msgs := make([]Message, 0, 2)
	if strings.TrimSpace(system) != "" {
		msgs = append(msgs, Message{Role: "system", Content: system})
	}
	msgs = append(msgs, Message{Role: "user", Content: user})
	resp, err := c.Chat(ctx, ChatRequest{Messages: msgs})
	if err != nil {
		return "", err
	}
	return resp.Content, nil
}

// Models lists the models offered by the gateway (GET {base}/models).
func (c *Client) Models(ctx context.Context) ([]ModelInfo, error) {
	if !c.Ready() {
		return nil, errors.New("ai: API key belum diatur (Pengaturan > AI)")
	}
	data, err := c.do(ctx, http.MethodGet, "/models", nil)
	if err != nil {
		return nil, err
	}
	var wrapped struct {
		Data []ModelInfo `json:"data"`
	}
	if err := json.Unmarshal(data, &wrapped); err == nil && wrapped.Data != nil {
		return wrapped.Data, nil
	}
	var bare []ModelInfo
	if err := json.Unmarshal(data, &bare); err != nil {
		return nil, fmt.Errorf("ai: invalid models response: %w", err)
	}
	return bare, nil
}

// Ping checks that the gateway is reachable with the current credentials.
func (c *Client) Ping(ctx context.Context) error {
	_, err := c.Models(ctx)
	return err
}
