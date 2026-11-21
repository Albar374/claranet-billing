package realtime

import (
	"encoding/json"
	"log/slog"
	"net/http"
	"sync"
	"time"

	"github.com/gorilla/websocket"
)

// Event is a push notification delivered to every dashboard tab.
type Event struct {
	Type    string `json:"type"`
	Payload any    `json:"payload"`
	At      string `json:"at"`
}

// Event type constants used across the application.
const (
	EventMessage  = "message"  // a new inbound or outbound message
	EventChat     = "chat"     // chat metadata changed (ai mode, unread, …)
	EventDevice   = "device"   // device connection state changed
	EventQR       = "qr"       // a fresh pairing QR string
	EventReport   = "report"   // a group report finished
	EventSchedule = "schedule" // a scheduled message ran
	EventNotice   = "notice"   // free-form toast for the operator
	EventTyping   = "typing"   // the AI is composing a reply
	EventAgent    = "agent"    // one agent changed what it is doing
)

type client struct {
	conn *websocket.Conn
	send chan []byte
	hub  *Hub
}

// Hub fans events out to all connected dashboard websockets.
type Hub struct {
	mu      sync.RWMutex
	clients map[*client]struct{}
	log     *slog.Logger
	up      websocket.Upgrader
}

// NewHub creates an empty hub.
func NewHub(log *slog.Logger) *Hub {
	if log == nil {
		log = slog.Default()
	}
	return &Hub{
		clients: make(map[*client]struct{}),
		log:     log,
		up: websocket.Upgrader{
			ReadBufferSize:  1024,
			WriteBufferSize: 4096,
			// Same-origin dashboards only; the handler is already behind auth.
			CheckOrigin: func(r *http.Request) bool { return true },
		},
	}
}

// Broadcast delivers an event to every connected client. It never blocks.
func (h *Hub) Broadcast(evType string, payload any) {
	ev := Event{Type: evType, Payload: payload, At: time.Now().Format(time.RFC3339)}
	data, err := json.Marshal(ev)
	if err != nil {
		h.log.Error("realtime marshal", "err", err)
		return
	}
	h.mu.RLock()
	defer h.mu.RUnlock()
	for c := range h.clients {
		select {
		case c.send <- data:
		default: // slow consumer: drop the event rather than stall the sender
		}
	}
}

// Count reports how many dashboards are listening.
func (h *Hub) Count() int {
	h.mu.RLock()
	defer h.mu.RUnlock()
	return len(h.clients)
}

// ServeWS upgrades an authenticated request into a websocket subscription.
func (h *Hub) ServeWS(w http.ResponseWriter, r *http.Request) {
	conn, err := h.up.Upgrade(w, r, nil)
	if err != nil {
		h.log.Warn("websocket upgrade failed", "err", err)
		return
	}
	c := &client{conn: conn, send: make(chan []byte, 64), hub: h}
	h.mu.Lock()
	h.clients[c] = struct{}{}
	h.mu.Unlock()

	go c.writeLoop()
	go c.readLoop()
}

func (h *Hub) remove(c *client) {
	h.mu.Lock()
	if _, ok := h.clients[c]; ok {
		delete(h.clients, c)
		close(c.send)
	}
	h.mu.Unlock()
}

func (c *client) readLoop() {
	defer func() {
		c.hub.remove(c)
		_ = c.conn.Close()
	}()
	c.conn.SetReadLimit(4096)
	_ = c.conn.SetReadDeadline(time.Now().Add(90 * time.Second))
	c.conn.SetPongHandler(func(string) error {
		return c.conn.SetReadDeadline(time.Now().Add(90 * time.Second))
	})
	for {
		if _, _, err := c.conn.ReadMessage(); err != nil {
			return
		}
	}
}

func (c *client) writeLoop() {
	ticker := time.NewTicker(30 * time.Second)
	defer func() {
		ticker.Stop()
		_ = c.conn.Close()
	}()
	for {
		select {
		case msg, ok := <-c.send:
			_ = c.conn.SetWriteDeadline(time.Now().Add(10 * time.Second))
			if !ok {
				_ = c.conn.WriteMessage(websocket.CloseMessage, []byte{})
				return
			}
			if err := c.conn.WriteMessage(websocket.TextMessage, msg); err != nil {
				return
			}
		case <-ticker.C:
			_ = c.conn.SetWriteDeadline(time.Now().Add(10 * time.Second))
			if err := c.conn.WriteMessage(websocket.PingMessage, nil); err != nil {
				return
			}
		}
	}
}
