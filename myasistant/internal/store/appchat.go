package store

import (
	"context"
	"database/sql"
	"errors"
	"fmt"
	"strings"
	"time"
)

// The "Aplikasi Pelanggan" channel: chats that arrive from the customer app
// through billing instead of from WhatsApp.
//
// They live in the same tables as WhatsApp chats, under one virtual device, so
// the whole reply pipeline — rules, agent, memory, takeover, escalation — runs
// on them unchanged. What WhatsApp would have given for free (a phone number
// in the JID, a socket to reply on) is kept in app_chats instead.
const (
	// AppDeviceID is the id of the virtual device every app chat hangs off.
	AppDeviceID = "app"
	// AppDeviceName is what the dashboard calls it.
	AppDeviceName = "Aplikasi Pelanggan"
	// DeviceApp is the status the virtual device always carries. It is not
	// DeviceConnected on purpose: every "pick a connected WhatsApp device"
	// loop in the application compares against that value, and none of them
	// may ever pick a device that has no WhatsApp socket.
	DeviceApp = "app"

	// ChannelWA and ChannelApp label a chat for the dashboard.
	ChannelWA  = "wa"
	ChannelApp = "app"

	appJIDPrefix = "app-"
	appJIDServer = "@app"
)

// IsAppDevice reports whether a device id is the app channel.
func IsAppDevice(id string) bool { return strings.TrimSpace(id) == AppDeviceID }

// IsAppJID reports whether a chat address is a synthetic app-channel JID.
func IsAppJID(jid string) bool {
	jid = strings.TrimSpace(jid)
	return strings.HasPrefix(jid, appJIDPrefix) && strings.HasSuffix(jid, appJIDServer)
}

// AppJID is the stable chat address of one customer of one company in the app
// channel: one chat per customer, whatever conversation id billing uses.
func AppJID(company string, customerID int64) string {
	return fmt.Sprintf("%s%s-%d%s", appJIDPrefix, strings.ToLower(strings.TrimSpace(company)), customerID, appJIDServer)
}

// IsApp reports whether the chat belongs to the app channel.
func (c *Chat) IsApp() bool { return c != nil && IsAppDevice(c.DeviceID) }

// AppChat is the billing identity behind one app-channel chat. The customer is
// already signed in to the app, so this row — not a WhatsApp number — is what
// tells the bot who it is talking to.
type AppChat struct {
	ChatID         int64     `json:"chat_id"`
	Company        string    `json:"company"`
	CustomerID     int64     `json:"customer_id"`
	CustomerCode   string    `json:"customer_code"`
	ConversationID int64     `json:"conversation_id"`
	Phone          string    `json:"phone"`
	Name           string    `json:"name"`
	LastMessageID  int64     `json:"last_message_id"`
	UpdatedAt      time.Time `json:"updated_at"`
}

const appChatCols = `chat_id, company, customer_id, customer_code, conversation_id, phone, name, last_message_id, updated_at`

func scanAppChat(s interface{ Scan(...any) error }) (*AppChat, error) {
	var a AppChat
	var updated sql.NullString
	if err := s.Scan(&a.ChatID, &a.Company, &a.CustomerID, &a.CustomerCode, &a.ConversationID,
		&a.Phone, &a.Name, &a.LastMessageID, &updated); err != nil {
		return nil, err
	}
	a.UpdatedAt = scanTimeValue(updated)
	return &a, nil
}

// UpsertAppChat records (or refreshes) the identity of an app chat. Empty
// values never wipe what is already known: billing may leave the phone out of
// one request and send it in the next. The last message id only moves forward.
func (db *DB) UpsertAppChat(ctx context.Context, a *AppChat) error {
	if a == nil || a.ChatID == 0 {
		return errors.New("app chat: chat_id kosong")
	}
	_, err := db.ExecContext(ctx,
		`INSERT INTO app_chats (`+appChatCols+`) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
		 ON CONFLICT(chat_id) DO UPDATE SET
			company         = COALESCE(NULLIF(excluded.company, ''), company),
			customer_id     = CASE WHEN excluded.customer_id > 0 THEN excluded.customer_id ELSE customer_id END,
			customer_code   = COALESCE(NULLIF(excluded.customer_code, ''), customer_code),
			conversation_id = CASE WHEN excluded.conversation_id > 0 THEN excluded.conversation_id ELSE conversation_id END,
			phone           = COALESCE(NULLIF(excluded.phone, ''), phone),
			name            = COALESCE(NULLIF(excluded.name, ''), name),
			last_message_id = MAX(last_message_id, excluded.last_message_id),
			updated_at      = excluded.updated_at`,
		a.ChatID, strings.ToLower(strings.TrimSpace(a.Company)), a.CustomerID, strings.TrimSpace(a.CustomerCode),
		a.ConversationID, strings.TrimSpace(a.Phone), strings.TrimSpace(a.Name), a.LastMessageID, now())
	return err
}

// AppChatByChatID returns the identity of an app chat, or ErrNotFound.
func (db *DB) AppChatByChatID(ctx context.Context, chatID int64) (*AppChat, error) {
	row := db.QueryRowContext(ctx, `SELECT `+appChatCols+` FROM app_chats WHERE chat_id = ?`, chatID)
	a, err := scanAppChat(row)
	if errors.Is(err, sql.ErrNoRows) {
		return nil, ErrNotFound
	}
	return a, err
}

// EnsureAppDevice returns the virtual app-channel device, creating it on the
// first app chat. It is created on demand rather than at boot so that an
// installation that never uses the channel never sees it on the devices page.
func (db *DB) EnsureAppDevice(ctx context.Context) (*Device, error) {
	d, err := db.DeviceByID(ctx, AppDeviceID)
	if err == nil {
		if d.Status != DeviceApp {
			if _, err := db.ExecContext(ctx, `UPDATE devices SET status = ? WHERE id = ?`, DeviceApp, AppDeviceID); err != nil {
				return nil, err
			}
			d.Status = DeviceApp
		}
		return d, nil
	}
	if !errors.Is(err, ErrNotFound) {
		return nil, err
	}
	d = &Device{
		ID:           AppDeviceID,
		Name:         AppDeviceName,
		Status:       DeviceApp,
		AutoReply:    true,
		ReplyPrivate: true,
	}
	if err := db.CreateDevice(ctx, d); err != nil {
		// Two first messages racing each other: the other one won.
		if again, err2 := db.DeviceByID(ctx, AppDeviceID); err2 == nil {
			return again, nil
		}
		return nil, err
	}
	return d, nil
}

// SetMessageWAID gives a stored message its external id. The app channel uses
// it for outgoing rows, whose id ("ma-<id>") is only known after the insert.
func (db *DB) SetMessageWAID(ctx context.Context, id int64, waID string) error {
	_, err := db.ExecContext(ctx, `UPDATE messages SET wa_message_id = ? WHERE id = ?`, waID, id)
	return err
}
