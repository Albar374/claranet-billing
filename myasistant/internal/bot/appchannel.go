package bot

import (
	"context"
	"strconv"
	"strings"
	"time"

	"github.com/ragil/myasistant/internal/billing"
	"github.com/ragil/myasistant/internal/store"
)

// The "Aplikasi Pelanggan" channel (see internal/appchat): chats from the
// customer app, relayed by billing. They run through this pipeline exactly like
// a WhatsApp chat; the few differences live here.

const (
	// appDebounceSetting is the debounce window for app chats. The app sends
	// one bubble at a time and the customer watches a spinner, so the default
	// is much shorter than WhatsApp's bot.debounce_ms.
	appDebounceSetting   = "appchat.debounce_ms"
	appDebounceDefaultMS = 1500
	// appHandoffBy is who an app chat is "taken over by" after the bot hands
	// it to billing's CS.
	appHandoffBy = "cs-aplikasi"
)

// appChannelPrompt tells the model where it is talking. The customer is
// signed in to the app, so asking them to prove who they are would be both
// pointless and irritating.
const appChannelPrompt = `KANAL: percakapan ini lewat chat di aplikasi pelanggan, bukan WhatsApp. ` +
	`Pelanggan sudah login di aplikasi, jadi identitasnya sudah terverifikasi — jangan meminta ID pelanggan, nomor HP, atau kode verifikasi. ` +
	`Tulis teks biasa yang ringkas, tanpa markdown.`

// handoffNotifier is the optional ability of the sender to tell the app
// channel that a human should take the conversation (appchat.Channel).
type handoffNotifier interface {
	NotifyHandoff(ctx context.Context, deviceID, jid string) error
}

// isAppDevice reports whether a device is the app channel.
func isAppDevice(dev *store.Device) bool { return dev != nil && store.IsAppDevice(dev.ID) }

// debounceWindowFor is debounceWindow with the app channel's own setting.
func (e *Engine) debounceWindowFor(ctx context.Context, dev *store.Device) time.Duration {
	if !isAppDevice(dev) {
		return e.debounceWindow(ctx)
	}
	ms := settingInt(ctx, e.db, appDebounceSetting, appDebounceDefaultMS)
	if ms < 0 {
		ms = appDebounceDefaultMS
	}
	return time.Duration(ms) * time.Millisecond
}

// resolveAppCustomer answers "who is this?" for an app chat. The answer is the
// identity billing sent with the message — the customer is signed in — so it
// is always verified and never asks for proof. Billing's lookup by phone is
// still consulted, for the richer record (package, area, status) it returns,
// but only the service the customer signed in with is kept: one login must
// not show the other services that happen to share a phone number.
func (e *Engine) resolveAppCustomer(ctx context.Context, bc *billing.Client, chat *store.Chat) (*billing.Lookup, bool) {
	ac, err := e.db.AppChatByChatID(ctx, chat.ID)
	if err != nil || ac == nil {
		e.log.Warn("bot: identitas chat aplikasi tidak ditemukan", "chat_id", chat.ID, "err", err)
		return nil, false
	}
	phone := billing.NormalizePhone(ac.Phone)
	var res *billing.Lookup
	if phone != "" && bc != nil {
		if cached, ok := e.cachedLookup(phone); ok {
			res = cached
		} else {
			lookupCtx, cancel := context.WithTimeout(ctx, customerLookupTimeout)
			got, err := bc.Lookup(lookupCtx, phone)
			cancel()
			if err != nil {
				e.log.Warn("bot: pencarian pelanggan aplikasi di billing gagal, memakai identitas aplikasi", "chat_id", chat.ID, "err", err)
			} else {
				res = got
				e.rememberLookup(phone, got)
			}
		}
	}
	return appLookup(ac, phone, res), true
}

// appLookup builds the verified one-customer answer for an app chat.
func appLookup(ac *store.AppChat, phone string, res *billing.Lookup) *billing.Lookup {
	var picked *billing.Customer
	if res != nil {
		for i := range res.Customers {
			c := res.Customers[i]
			if ac.Company != "" && c.Company != "" && !strings.EqualFold(strings.TrimSpace(c.Company), ac.Company) {
				continue
			}
			if (ac.CustomerID > 0 && c.ID == ac.CustomerID) ||
				(ac.CustomerCode != "" && strings.EqualFold(strings.TrimSpace(c.CustomerID), ac.CustomerCode)) {
				picked = &c
				break
			}
		}
	}
	if picked == nil {
		code := ac.CustomerCode
		if code == "" && ac.CustomerID > 0 {
			code = strconv.FormatInt(ac.CustomerID, 10)
		}
		picked = &billing.Customer{
			ID:         ac.CustomerID,
			Company:    ac.Company,
			CustomerID: code,
			Name:       ac.Name,
			WhatsApp:   phone,
		}
	}
	// Signed in to the app is as strong as a number written on the account:
	// no window, never re-asked.
	picked.Verifikasi = billing.VerifRegistered
	if picked.WhatsApp == "" {
		picked.WhatsApp = phone
	}
	return &billing.Lookup{
		Phone:     phone,
		Count:     1,
		Verified:  true,
		Customers: []billing.Customer{*picked},
	}
}

// appHandoff hands an app chat to billing's human CS: the bot stops answering
// (a takeover with the supervisor floor, so it can never mute the chat for
// good) and billing is told, so it switches its AI off and calls a CS.
// Billing gives the chat back with /api/v1/inbound/mode "auto".
func (e *Engine) appHandoff(ctx context.Context, dev *store.Device, chat *store.Chat) {
	if !isAppDevice(dev) || chat == nil {
		return
	}
	if fresh, err := e.db.ChatByID(ctx, chat.ID); err == nil && fresh.AIMode == store.AIModeAuto {
		if err := e.takeoverFor(ctx, fresh, appHandoffBy, e.supervisorTakeoverMinutes(ctx)); err != nil {
			e.log.Error("bot: gagal menghentikan AI chat aplikasi", "chat", chat.Name, "err", err)
		}
	}
	hn, ok := e.sender.(handoffNotifier)
	if !ok {
		return
	}
	if err := hn.NotifyHandoff(ctx, dev.ID, chat.JID); err != nil {
		e.log.Error("bot: gagal memberi tahu billing soal handoff chat aplikasi", "chat", chat.Name, "err", err)
		return
	}
	e.log.Info("bot: chat aplikasi diteruskan ke CS billing", "chat", chat.Name)
}
