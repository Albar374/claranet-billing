package ai

import (
	"context"
	"encoding/json"
	"io"
	"net/http"
	"net/http/httptest"
	"strings"
	"sync/atomic"
	"testing"
	"time"
)

func TestChat(t *testing.T) {
	retryBackoff = []time.Duration{time.Millisecond, time.Millisecond}
	cases := []struct {
		name      string
		handler   func(n int32, w http.ResponseWriter, r *http.Request)
		wantErr   string
		want      string
		wantCalls int32
	}{
		{
			name: "success string",
			handler: func(n int32, w http.ResponseWriter, r *http.Request) {
				b, _ := io.ReadAll(r.Body)
				var body map[string]any
				_ = json.Unmarshal(b, &body)
				if _, ok := body["temperature"]; ok {
					t.Error("temperature should be omitted")
				}
				if r.Header.Get("Authorization") != "Bearer k" || r.Header.Get("X-Title") != "MyAsistant" {
					t.Error("missing headers")
				}
				_, _ = w.Write([]byte(`{"model":"m","choices":[{"message":{"content":"halo \n"}}],"usage":{"prompt_tokens":1,"completion_tokens":2,"total_tokens":3}}`))
			},
			want: "halo", wantCalls: 1,
		},
		{
			name: "success parts",
			handler: func(n int32, w http.ResponseWriter, r *http.Request) {
				_, _ = w.Write([]byte(`{"choices":[{"message":{"content":[{"type":"text","text":"a"},{"type":"text","text":"b"}]}}]}`))
			},
			want: "ab", wantCalls: 1,
		},
		{
			name: "api error no retry",
			handler: func(n int32, w http.ResponseWriter, r *http.Request) {
				w.WriteHeader(http.StatusUnauthorized)
				_, _ = w.Write([]byte(`{"error":"bad key"}`))
			},
			wantErr: "HTTP 401", wantCalls: 1,
		},
		{
			name: "retry on 429",
			handler: func(n int32, w http.ResponseWriter, r *http.Request) {
				if n < 3 {
					w.WriteHeader(http.StatusTooManyRequests)
					return
				}
				_, _ = w.Write([]byte(`{"choices":[{"message":{"content":"ok"}}]}`))
			},
			want: "ok", wantCalls: 3,
		},
		{
			name: "429 exhausted",
			handler: func(n int32, w http.ResponseWriter, r *http.Request) {
				w.WriteHeader(http.StatusTooManyRequests)
				_, _ = w.Write([]byte(strings.Repeat("x", 2000)))
			},
			wantErr: "HTTP 429", wantCalls: 3,
		},
	}
	for _, tc := range cases {
		t.Run(tc.name, func(t *testing.T) {
			var calls int32
			srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
				tc.handler(atomic.AddInt32(&calls, 1), w, r)
			}))
			defer srv.Close()
			c := New(srv.URL+"/", "k", "m", nil)
			resp, err := c.Chat(context.Background(), ChatRequest{Messages: []Message{{Role: "user", Content: "hi"}}})
			if tc.wantErr != "" {
				if err == nil || !strings.Contains(err.Error(), tc.wantErr) {
					t.Fatalf("err = %v, want %q", err, tc.wantErr)
				}
				if len(err.Error()) > 700 {
					t.Errorf("error body not truncated: %d", len(err.Error()))
				}
			} else {
				if err != nil {
					t.Fatal(err)
				}
				if resp.Content != tc.want {
					t.Errorf("content = %q, want %q", resp.Content, tc.want)
				}
			}
			if calls != tc.wantCalls {
				t.Errorf("calls = %d, want %d", calls, tc.wantCalls)
			}
		})
	}
}

func TestNotReadyAndModels(t *testing.T) {
	c := New("http://x", "", "m", nil)
	if c.Ready() {
		t.Fatal("should not be ready")
	}
	if _, err := c.Chat(context.Background(), ChatRequest{}); err == nil {
		t.Fatal("expected error")
	}
	for _, body := range []string{`{"data":[{"id":"a"}]}`, `[{"id":"a"}]`} {
		srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
			_, _ = w.Write([]byte(body))
		}))
		c.Configure(srv.URL, "k", "m")
		ms, err := c.Models(context.Background())
		srv.Close()
		if err != nil || len(ms) != 1 || ms[0].ID != "a" {
			t.Fatalf("models %s: %v %v", body, ms, err)
		}
	}
}

// TestChatToolCallRoundTrip covers the half of the protocol the billing
// integration leans on: we hand the gateway a tool catalogue and it answers
// with tool_calls instead of prose.
func TestChatToolCallRoundTrip(t *testing.T) {
	retryBackoff = []time.Duration{time.Millisecond, time.Millisecond}

	var got map[string]any
	srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		b, _ := io.ReadAll(r.Body)
		if err := json.Unmarshal(b, &got); err != nil {
			t.Errorf("request body is not JSON: %v", err)
		}
		_, _ = w.Write([]byte(`{"model":"m","choices":[{"finish_reason":"tool_calls","message":{"content":null,
			"tool_calls":[{"id":"call_1","type":"function","function":{"name":"get_customer","arguments":"{\"customer_id\":\"PLG-1\"}"}}]}}]}`))
	}))
	defer srv.Close()

	c := New(srv.URL, "k", "m", nil)
	resp, err := c.Chat(context.Background(), ChatRequest{
		Messages: []Message{{Role: "user", Content: "tagihan saya berapa?"}},
		Tools: []Tool{{Type: "function", Function: ToolFunction{
			Name:        "get_customer",
			Description: "Ambil detail pelanggan",
			Parameters:  json.RawMessage(`{"type":"object","properties":{"customer_id":{"type":"string"}}}`),
		}}},
	})
	if err != nil {
		t.Fatal(err)
	}
	if len(resp.ToolCalls) != 1 {
		t.Fatalf("tool_calls = %#v, want one call", resp.ToolCalls)
	}
	call := resp.ToolCalls[0]
	if call.ID != "call_1" || call.Function.Name != "get_customer" {
		t.Errorf("parsed call = %#v", call)
	}
	if call.Function.Arguments != `{"customer_id":"PLG-1"}` {
		t.Errorf("arguments = %q", call.Function.Arguments)
	}
	if resp.FinishReason != "tool_calls" {
		t.Errorf("finish_reason = %q", resp.FinishReason)
	}
	if resp.Content != "" {
		t.Errorf("content = %q, want empty for a pure tool turn", resp.Content)
	}

	// The outgoing body must carry the catalogue and nothing we left unset.
	tools, ok := got["tools"].([]any)
	if !ok || len(tools) != 1 {
		t.Fatalf("tools not serialised: %#v", got["tools"])
	}
	fn := tools[0].(map[string]any)["function"].(map[string]any)
	if fn["name"] != "get_customer" {
		t.Errorf("tool name = %v", fn["name"])
	}
	if _, ok := fn["parameters"].(map[string]any)["properties"]; !ok {
		t.Errorf("tool parameters schema was flattened: %#v", fn["parameters"])
	}
	for _, empty := range []string{"temperature", "max_tokens", "tool_choice"} {
		if _, ok := got[empty]; ok {
			t.Errorf("%s must be omitted when unset", empty)
		}
	}
	msg := got["messages"].([]any)[0].(map[string]any)
	for _, empty := range []string{"name", "tool_call_id", "tool_calls"} {
		if _, ok := msg[empty]; ok {
			t.Errorf("message field %s must be omitted when unset", empty)
		}
	}
}

// TestChatSerialisesToolResults checks the shape of a follow-up turn: the
// assistant echo with its tool_calls, then the role:"tool" result.
func TestChatSerialisesToolResults(t *testing.T) {
	retryBackoff = []time.Duration{time.Millisecond, time.Millisecond}

	var got map[string]any
	srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		b, _ := io.ReadAll(r.Body)
		_ = json.Unmarshal(b, &got)
		_, _ = w.Write([]byte(`{"choices":[{"finish_reason":"stop","message":{"content":"Tagihan Anda Rp150.000."}}]}`))
	}))
	defer srv.Close()

	var call ToolCall
	call.ID, call.Type = "call_1", "function"
	call.Function.Name, call.Function.Arguments = "get_customer", `{"customer_id":"PLG-1"}`

	c := New(srv.URL, "k", "m", nil)
	resp, err := c.Chat(context.Background(), ChatRequest{
		Temperature: 0.4,
		ToolChoice:  "auto",
		Messages: []Message{
			{Role: "user", Content: "tagihan saya?"},
			{Role: "assistant", ToolCalls: []ToolCall{call}},
			{Role: "tool", ToolCallID: "call_1", Name: "get_customer", Content: `{"total":150000}`},
		},
	})
	if err != nil {
		t.Fatal(err)
	}
	if resp.Content != "Tagihan Anda Rp150.000." || resp.FinishReason != "stop" {
		t.Fatalf("resp = %#v", resp)
	}
	if got["temperature"] != 0.4 || got["tool_choice"] != "auto" {
		t.Errorf("temperature/tool_choice not sent: %#v %#v", got["temperature"], got["tool_choice"])
	}
	msgs := got["messages"].([]any)
	assistant := msgs[1].(map[string]any)
	if _, ok := assistant["tool_calls"]; !ok {
		t.Error("assistant turn lost its tool_calls")
	}
	tool := msgs[2].(map[string]any)
	if tool["role"] != "tool" || tool["tool_call_id"] != "call_1" || tool["name"] != "get_customer" {
		t.Errorf("tool turn = %#v", tool)
	}
}
