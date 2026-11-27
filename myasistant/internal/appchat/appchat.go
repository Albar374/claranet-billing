// Package appchat is the "Aplikasi Pelanggan" channel: chats that customers
// type in the customer app, relayed by billing, answered by the very same reply
// pipeline that answers WhatsApp.
//
// Inbound, billing posts each message to /api/v1/inbound; Accept stores it as
// an ordinary incoming message of a chat under the virtual device "app" and
// hands it to the bot's message hook, exactly like wa.Manager does for a
// WhatsApp message. Outbound, Channel is the bot's Sender: it routes by device
// id, sending app chats back to billing (POST /api/integrasi/chat/balas) and
// everything else to WhatsApp untouched.
package appchat

import (
	"context"
	"errors"
	"fmt"
	"log/slog"
	"regexp"
	"strings"
	"sync"
	"time"

	"github.com/ragil/myasistant/internal/billing"
	"github.com/ragil/myasistant/internal/realtime"
	"github.com/ragil/myasistant/internal/store"
	"github.com/ragil/myasistant/internal/wa"
)

// Settings of the channel. All optional.
const (
	// SettingEnabled switches the inbound endpoint off ("false"); billing then
	// gets 503 and falls back to its own answer.
	SettingEnabled = "appchat.enabled"
	// SettingAssistantName is the sender_name billing shows for bot answers.
	SettingAssistantName = "appchat.assistant_name"
	// SettingWADevice picks the WhatsApp device that carries messages an app
	// chat causes to be sent to a phone number (supervisor escalations).
	// Empty: the first connected WhatsApp device.
	SettingWADevice = "appchat.wa_device_id"

	defaultAssistantName = "MyAssistant"
	// MaxTextRunes caps one inbound message, like the dashboard composer.
	MaxTextRunes = 4096
	maxNameRunes = 120

	// hookTimeout bounds the reply pipeline started by one inbound message,
	// the same budget wa gives a WhatsApp message.
	hookTimeout = 2 * time.Minute
	// takeoverByCS is who a chat is "taken over by" when billing's CS takes it.
	takeoverByCS = "cs-aplikasi"
)

// Errors the HTTP layer maps onto status codes.
var (
	ErrDisabled     = errors.New("kanal aplikasi pelanggan dimatikan")
	ErrInvalid      = errors.New("permintaan tidak valid")
	ErrNoBilling    = errors.New("integrasi billing belum diatur (billing.base_url / billing.service_key)")
	ErrUnsupported  = errors.New("fitur ini belum didukung untuk kanal Aplikasi Pelanggan")
	ErrChatNotFound = errors.New("percakapan aplikasi tidak ditemukan")
)

// WA is the slice of wa.Manager the channel delegates WhatsApp traffic to.
type WA interface {
	SendText(ctx context.Context, deviceID, toJID, text, source string) (*store.Message, error)
	SendTyping(ctx context.Context, deviceID, toJID string, typing bool) error
	SendImage(ctx context.Context, deviceID, toJID string, file wa.Attachment, caption, source string) (*store.Message, error)
	PhoneForJID(ctx context.Context, deviceID, jid string) string
	IsConnected(deviceID string) bool
}

// Hook is the bot's inbound entry point (bot.Engine.HandleIncoming).
type Hook func(ctx context.Context, dev *store.Device, chat *store.Chat, msg *store.Message)

// Channel is the multiplexing sender plus the inbound side of the app channel.
type Channel struct {
	db  *store.DB
	wa  WA
	hub *realtime.Hub
	log *slog.Logger

	mu      sync.RWMutex
	billing func() *billing.Client
	hook    Hook

	wg sync.WaitGroup
}

// New builds a channel. wa may be nil in tests that never touch WhatsApp.
func New(db *store.DB, waSender WA, hub *realtime.Hub, log *slog.Logger) *Channel {
	if log == nil {
		log = slog.Default()
	}
	return &Channel{db: db, wa: waSender, hub: hub, log: log}
}

// SetBilling sets where the billing client is read from on every send, so a
// gateway reconfigured on the settings page is picked up at once.
func (c *Channel) SetBilling(fn func() *billing.Client) {
	c.mu.Lock()
	c.billing = fn
	c.mu.Unlock()
}

// SetMessageHook sets the bot entry point called for every inbound message.
func (c *Channel) SetMessageHook(h Hook) {
	c.mu.Lock()
	c.hook = h
	c.mu.Unlock()
}

func (c *Channel) messageHook() Hook {
	c.mu.RLock()
	defer c.mu.RUnlock()
	return c.hook
}

func (c *Channel) billingClient() *billing.Client {
	c.mu.RLock()
	fn := c.billing
	c.mu.RUnlock()
	if fn == nil {
		return nil
	}
	bc := fn()
	if bc == nil || !bc.Ready() {
		return nil
	}
	return bc
}

// Wait blocks until every inbound message handed to the hook has returned.
func (c *Channel) Wait() { c.wg.Wait() }

// Enabled reports whether the inbound endpoint accepts messages.
func (c *Channel) Enabled(ctx context.Context) bool {
	return strings.TrimSpace(strings.ToLower(c.db.GetSetting(ctx, SettingEnabled, "true"))) != "false"
}

func (c *Channel) assistantName(ctx context.Context) string {
	if n := strings.TrimSpace(c.db.GetSetting(ctx, SettingAssistantName, "")); n != "" {
		return n
	}
	return defaultAssistantName
}

// ---------------------------------------------------------------------------
// Inbound
// ---------------------------------------------------------------------------

// InboundRequest is the body of POST /api/v1/inbound.
type InboundRequest struct {
	Channel        string     `json:"channel"`
	Company        string     `json:"company"`
	ConversationID FlexInt    `json:"conversation_id"`
	CustomerID     FlexInt    `json:"customer_id"`
	CustomerCode   FlexString `json:"customer_code"`
	Phone          FlexString `json:"phone"`
	Name           string     `json:"name"`
	Text           string     `json:"text"`
	MessageID      FlexInt    `json:"message_id"`
}

var companyRe = regexp.MustCompile(`^[a-z0-9_-]{1,20}$`)

func normCompany(s string) string { return strings.ToLower(strings.TrimSpace(s)) }

func validChannel(ch string) error {
	if ch = strings.ToLower(strings.TrimSpace(ch)); ch != "app" {
		return fmt.Errorf("%w: channel harus \"app\"", ErrInvalid)
	}
	return nil
}

// Validate normalises the request in place and reports the first problem.
func (r *InboundRequest) Validate() error {
	if err := validChannel(r.Channel); err != nil {
		return err
	}
	r.Channel = "app"
	r.Company = normCompany(r.Company)
	if !companyRe.MatchString(r.Company) {
		return fmt.Errorf("%w: company wajib diisi (mis. \"a\" atau \"b\")", ErrInvalid)
	}
	if r.CustomerID <= 0 {
		return fmt.Errorf("%w: customer_id wajib diisi", ErrInvalid)
	}
	if r.ConversationID < 0 || r.MessageID < 0 {
		return fmt.Errorf("%w: conversation_id / message_id tidak valid", ErrInvalid)
	}
	r.Text = strings.TrimSpace(r.Text)
	if r.Text == "" {
		return fmt.Errorf("%w: text wajib diisi", ErrInvalid)
	}
	if len([]rune(r.Text)) > MaxTextRunes {
		return fmt.Errorf("%w: text terlalu panjang, maksimal %d karakter", ErrInvalid, MaxTextRunes)
	}
	r.Name = strings.TrimSpace(r.Name)
	if rs := []rune(r.Name); len(rs) > maxNameRunes {
		r.Name = string(rs[:maxNameRunes])
	}
	r.CustomerCode = FlexString(strings.TrimSpace(string(r.CustomerCode)))
	r.Phone = FlexString(billing.NormalizePhone(string(r.Phone)))
	return nil
}

// InboundResult is what Accept reports back to billing.
type InboundResult struct {
	ChatID    int64
	MessageID int64
	Duplicate bool
}

// Accept stores one inbound app message and starts the reply pipeline in the
// background. The request must already be validated. A message billing sends
// twice (same company and message_id) is stored once and answered once.
func (c *Channel) Accept(ctx context.Context, req *InboundRequest) (*InboundResult, error) {
	if !c.Enabled(ctx) {
		return nil, ErrDisabled
	}
	dev, err := c.db.EnsureAppDevice(ctx)
	if err != nil {
		return nil, fmt.Errorf("siapkan perangkat aplikasi: %w", err)
	}
	customerID := int64(req.CustomerID)
	jid := store.AppJID(req.Company, customerID)
	name := req.Name
	if name == "" {
		code := string(req.CustomerCode)
		if code == "" {
			code = fmt.Sprintf("%d", customerID)
		}
		name = "Pelanggan " + code
	}
	chat, err := c.db.EnsureChat(ctx, store.AppDeviceID, jid, name, false)
	if err != nil {
		return nil, fmt.Errorf("siapkan percakapan aplikasi: %w", err)
	}
	if err := c.db.UpsertAppChat(ctx, &store.AppChat{
		ChatID:         chat.ID,
		Company:        req.Company,
		CustomerID:     customerID,
		CustomerCode:   string(req.CustomerCode),
		ConversationID: int64(req.ConversationID),
		Phone:          string(req.Phone),
		Name:           req.Name,
		LastMessageID:  int64(req.MessageID),
	}); err != nil {
		return nil, fmt.Errorf("simpan identitas percakapan aplikasi: %w", err)
	}

	waID := ""
	if req.MessageID > 0 {
		waID = fmt.Sprintf("app-%s-%d", req.Company, int64(req.MessageID))
	}
	msg := &store.Message{
		DeviceID:    store.AppDeviceID,
		ChatID:      chat.ID,
		ChatJID:     jid,
		WAMessageID: waID,
		SenderJID:   jid,
		SenderName:  name,
		Body:        req.Text,
		Source:      store.SourceIncoming,
		Status:      "received",
		Timestamp:   time.Now(),
	}
	if err := c.db.SaveMessage(ctx, msg); err != nil {
		if errors.Is(err, store.ErrDuplicate) {
			return &InboundResult{ChatID: chat.ID, Duplicate: true}, nil
		}
		return nil, fmt.Errorf("simpan pesan aplikasi: %w", err)
	}
	if fresh, err := c.db.ChatByID(ctx, chat.ID); err == nil {
		chat = fresh
	}
	c.broadcast(realtime.EventMessage, messagePayload{Message: msg, ChatName: chat.Name})
	c.broadcast(realtime.EventChat, chat)

	c.dispatch(dev, chat, msg)
	return &InboundResult{ChatID: chat.ID, MessageID: msg.ID}, nil
}

// dispatch runs the bot hook off the request goroutine, so billing gets its
// 202 straight away and the answer comes back later through the callback.
func (c *Channel) dispatch(dev *store.Device, chat *store.Chat, msg *store.Message) {
	h := c.messageHook()
	if h == nil {
		return
	}
	c.wg.Add(1)
	go func() {
		defer c.wg.Done()
		defer func() {
			if r := recover(); r != nil {
				c.log.Error("appchat: hook panic", "err", fmt.Sprint(r))
			}
		}()
		ctx, cancel := context.WithTimeout(context.Background(), hookTimeout)
		defer cancel()
		h(ctx, dev, chat, msg)
	}()
}

// ModeRequest is the body of POST /api/v1/inbound/mode.
type ModeRequest struct {
	Channel        string  `json:"channel"`
	Company        string  `json:"company"`
	ConversationID FlexInt `json:"conversation_id"`
	CustomerID     FlexInt `json:"customer_id"`
	Mode           string  `json:"mode"`
}

// Validate normalises the request in place. "manual" (also "agent",
// "takeover", "waiting") hands the chat to a human; "auto" (also "ai") gives
// it back to the bot.
func (r *ModeRequest) Validate() error {
	if err := validChannel(r.Channel); err != nil {
		return err
	}
	r.Channel = "app"
	r.Company = normCompany(r.Company)
	if !companyRe.MatchString(r.Company) {
		return fmt.Errorf("%w: company wajib diisi", ErrInvalid)
	}
	if r.CustomerID <= 0 {
		return fmt.Errorf("%w: customer_id wajib diisi", ErrInvalid)
	}
	switch strings.ToLower(strings.TrimSpace(r.Mode)) {
	case "manual", "agent", "takeover", "waiting":
		r.Mode = store.AIModeManual
	case "auto", "ai":
		r.Mode = store.AIModeAuto
	default:
		return fmt.Errorf("%w: mode harus \"manual\" atau \"auto\"", ErrInvalid)
	}
	return nil
}

// SetMode applies billing's CS takeover (or release) to the chat. A chat the
// channel has never seen is not an error — the call is best-effort — and is
// reported with found = false.
func (c *Channel) SetMode(ctx context.Context, req *ModeRequest) (chatID int64, found bool, err error) {
	chat, err := c.db.ChatByJID(ctx, store.AppDeviceID, store.AppJID(req.Company, int64(req.CustomerID)))
	if errors.Is(err, store.ErrNotFound) {
		return 0, false, nil
	}
	if err != nil {
		return 0, false, err
	}
	if req.ConversationID > 0 {
		if err := c.db.UpsertAppChat(ctx, &store.AppChat{ChatID: chat.ID, ConversationID: int64(req.ConversationID)}); err != nil {
			c.log.Warn("appchat: gagal menyimpan conversation_id", "chat_id", chat.ID, "err", err)
		}
	}
	if req.Mode == store.AIModeManual {
		// No expiry: billing's CS decides when the bot may speak again and
		// says so with mode "auto".
		err = c.db.SetChatAIMode(ctx, chat.ID, store.AIModeManual, takeoverByCS, nil)
	} else {
		err = c.db.SetChatAIMode(ctx, chat.ID, store.AIModeAuto, "", nil)
	}
	if err != nil {
		return chat.ID, true, err
	}
	if fresh, err := c.db.ChatByID(ctx, chat.ID); err == nil {
		c.broadcast(realtime.EventChat, fresh)
	}
	return chat.ID, true, nil
}

// ---------------------------------------------------------------------------
// Outbound: the multiplexing Sender
// ---------------------------------------------------------------------------

// SendText implements bot.Sender. App chats go to billing; every other device
// goes to WhatsApp exactly as before. A WhatsApp number addressed from the app
// device (a supervisor being paged about an app chat) is carried by a real
// WhatsApp device instead.
func (c *Channel) SendText(ctx context.Context, deviceID, toJID, text, source string) (*store.Message, error) {
	if !store.IsAppDevice(deviceID) {
		if c.wa == nil {
			return nil, wa.ErrNotConnected
		}
		return c.wa.SendText(ctx, deviceID, toJID, text, source)
	}
	if !store.IsAppJID(toJID) {
		dev, err := c.waDevice(ctx)
		if err != nil {
			return nil, err
		}
		return c.wa.SendText(ctx, dev, toJID, text, source)
	}
	return c.deliver(ctx, toJID, text, source, "")
}

// SendTyping implements bot.Sender. The app has no typing indicator.
func (c *Channel) SendTyping(ctx context.Context, deviceID, toJID string, typing bool) error {
	if store.IsAppDevice(deviceID) || store.IsAppJID(toJID) {
		return nil
	}
	if c.wa == nil {
		return wa.ErrNotConnected
	}
	return c.wa.SendTyping(ctx, deviceID, toJID, typing)
}

// SendImage keeps the bot's optional photo ability working for WhatsApp. The
// app channel does not carry pictures yet.
func (c *Channel) SendImage(ctx context.Context, deviceID, toJID string, file wa.Attachment, caption, source string) (*store.Message, error) {
	if store.IsAppJID(toJID) {
		return nil, ErrUnsupported
	}
	if c.wa == nil {
		return nil, wa.ErrNotConnected
	}
	if store.IsAppDevice(deviceID) {
		dev, err := c.waDevice(ctx)
		if err != nil {
			return nil, err
		}
		deviceID = dev
	}
	return c.wa.SendImage(ctx, deviceID, toJID, file, caption, source)
}

// PhoneForJID implements the bot's phone resolver. For an app chat it is the
// number billing sent with the customer's messages; WhatsApp chats ask wa.
func (c *Channel) PhoneForJID(ctx context.Context, deviceID, jid string) string {
	if store.IsAppJID(jid) {
		chat, err := c.db.ChatByJID(ctx, store.AppDeviceID, jid)
		if err != nil {
			return ""
		}
		ac, err := c.db.AppChatByChatID(ctx, chat.ID)
		if err != nil {
			return ""
		}
		return billing.NormalizePhone(ac.Phone)
	}
	if c.wa == nil || store.IsAppDevice(deviceID) {
		return ""
	}
	return c.wa.PhoneForJID(ctx, deviceID, jid)
}

// NotifyHandoff tells billing the bot handed the conversation to a human:
// billing switches its AI off for it and calls a CS.
func (c *Channel) NotifyHandoff(ctx context.Context, deviceID, jid string) error {
	if !store.IsAppDevice(deviceID) || !store.IsAppJID(jid) {
		return nil
	}
	chat, ac, bc, err := c.target(ctx, jid)
	if err != nil {
		return err
	}
	_, err = bc.SendChatReply(ctx, ac.Company, billing.ChatReply{
		ConversationID: ac.ConversationID,
		CustomerID:     ac.CustomerID,
		Text:           "",
		Source:         "ai",
		SenderName:     c.assistantName(ctx),
		Handoff:        true,
		ReplyTo:        ac.LastMessageID,
		ExternalID:     fmt.Sprintf("ma-handoff-%d-%d", chat.ID, time.Now().Unix()),
	})
	if err != nil {
		return fmt.Errorf("kirim handoff ke billing: %w", err)
	}
	c.db.Log(ctx, "bot", "appchat.handoff", "Chat aplikasi "+chat.Name+" diteruskan ke CS billing")
	return nil
}

// SendManual sends an operator's reply typed in the dashboard inbox to an app
// chat, under the operator's name.
func (c *Channel) SendManual(ctx context.Context, chat *store.Chat, text, senderName string) (*store.Message, error) {
	if chat == nil || !store.IsAppJID(chat.JID) {
		return nil, ErrChatNotFound
	}
	if strings.TrimSpace(senderName) == "" {
		senderName = "Admin"
	}
	return c.deliver(ctx, chat.JID, text, store.SourceManual, senderName)
}

// target loads everything one callback needs.
func (c *Channel) target(ctx context.Context, jid string) (*store.Chat, *store.AppChat, *billing.Client, error) {
	chat, err := c.db.ChatByJID(ctx, store.AppDeviceID, jid)
	if err != nil {
		if errors.Is(err, store.ErrNotFound) {
			return nil, nil, nil, ErrChatNotFound
		}
		return nil, nil, nil, err
	}
	ac, err := c.db.AppChatByChatID(ctx, chat.ID)
	if err != nil {
		if errors.Is(err, store.ErrNotFound) {
			return nil, nil, nil, ErrChatNotFound
		}
		return nil, nil, nil, err
	}
	bc := c.billingClient()
	if bc == nil {
		return nil, nil, nil, ErrNoBilling
	}
	return chat, ac, bc, nil
}

// deliver stores an outgoing app message and posts it to billing. The row is
// written first so it gets its id (the external_id billing deduplicates on)
// and so a failed delivery stays visible in the inbox with status "failed".
func (c *Channel) deliver(ctx context.Context, jid, text, source, senderName string) (*store.Message, error) {
	text = strings.TrimSpace(text)
	if text == "" {
		return nil, errors.New("pesan kosong")
	}
	chat, ac, bc, err := c.target(ctx, jid)
	if err != nil {
		return nil, err
	}
	if source == "" {
		source = store.SourceManual
	}
	if strings.TrimSpace(senderName) == "" {
		senderName = c.assistantName(ctx)
	}
	msg := &store.Message{
		DeviceID:   store.AppDeviceID,
		ChatID:     chat.ID,
		ChatJID:    chat.JID,
		SenderName: senderName,
		FromMe:     true,
		Body:       text,
		Source:     source,
		Status:     "pending",
		Timestamp:  time.Now(),
	}
	if err := c.db.SaveMessage(ctx, msg); err != nil {
		return nil, fmt.Errorf("simpan pesan keluar: %w", err)
	}
	extID := fmt.Sprintf("ma-%d", msg.ID)
	if err := c.db.SetMessageWAID(ctx, msg.ID, extID); err != nil {
		c.log.Warn("appchat: gagal menyimpan external_id", "id", msg.ID, "err", err)
	}
	msg.WAMessageID = extID

	_, sendErr := bc.SendChatReply(ctx, ac.Company, billing.ChatReply{
		ConversationID: ac.ConversationID,
		CustomerID:     ac.CustomerID,
		Text:           text,
		Source:         callbackSource(source),
		SenderName:     senderName,
		Handoff:        false,
		ReplyTo:        ac.LastMessageID,
		ExternalID:     extID,
	})
	msg.Status = "sent"
	if sendErr != nil {
		msg.Status = "failed"
	}
	if err := c.db.UpdateMessageStatus(ctx, store.AppDeviceID, extID, msg.Status); err != nil {
		c.log.Warn("appchat: gagal memperbarui status pesan", "id", msg.ID, "err", err)
	}
	c.broadcast(realtime.EventMessage, messagePayload{Message: msg, ChatName: chat.Name})
	if fresh, err := c.db.ChatByID(ctx, chat.ID); err == nil {
		c.broadcast(realtime.EventChat, fresh)
	}
	if sendErr != nil {
		return msg, fmt.Errorf("kirim balasan ke aplikasi pelanggan: %w", sendErr)
	}
	return msg, nil
}

// callbackSource maps a store source onto the three billing understands.
func callbackSource(source string) string {
	switch source {
	case store.SourceAI:
		return "ai"
	case store.SourceRule:
		return "rule"
	case store.SourceManual, store.SourcePhone, store.SourceAPI:
		return "manual"
	default:
		// System notices (maintenance, a supervisor's answer relayed by the
		// bot) are written by the assistant.
		return "ai"
	}
}

// waDevice picks the WhatsApp device that carries a message the app channel
// has to send to a phone number.
func (c *Channel) waDevice(ctx context.Context) (string, error) {
	if c.wa == nil {
		return "", wa.ErrNotConnected
	}
	if id := strings.TrimSpace(c.db.GetSetting(ctx, SettingWADevice, "")); id != "" && !store.IsAppDevice(id) && c.wa.IsConnected(id) {
		return id, nil
	}
	devs, err := c.db.ListDevices(ctx)
	if err != nil {
		return "", err
	}
	for _, d := range devs {
		if !store.IsAppDevice(d.ID) && c.wa.IsConnected(d.ID) {
			return d.ID, nil
		}
	}
	return "", fmt.Errorf("tidak ada perangkat WhatsApp terhubung untuk pesan dari kanal aplikasi: %w", wa.ErrNotConnected)
}

// messagePayload mirrors what wa broadcasts for a message, so the inbox
// renders app messages with the same code.
type messagePayload struct {
	*store.Message
	ChatName string `json:"chat_name"`
}

func (c *Channel) broadcast(typ string, payload any) {
	if c.hub != nil {
		c.hub.Broadcast(typ, payload)
	}
}
