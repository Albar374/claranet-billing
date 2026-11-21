package bot

import (
	"context"
	"time"

	"github.com/ragil/myasistant/internal/store"
)

// Closing a verification window.
//
// A number that proved itself once with a customer id or a registered phone
// number is trusted for a while, not forever. When that while is up the bot
// owes the customer one message: being silently refused — "nomor ini belum
// dikenali" halfway through a conversation that was working a minute ago — is
// the failure this whole file exists to prevent.
//
// The notice is sent from the scheduler rather than from the reply path,
// because the moment a session ends is usually a moment when nobody is
// typing. Exactly one message goes out per session: the row is deleted as soon
// as the notice is on its way, and a row that is gone cannot be noticed again.

const (
	// expiryBatch bounds one sweep. Windows end one per customer, not in
	// floods, so this is a safety rail rather than a working limit — and it
	// keeps a tick short even after the app was down for a day.
	expiryBatch = 50

	// expirySendTimeout bounds one notice. The sweep must not sit on a dead
	// gateway while the next tick comes round.
	expirySendTimeout = 15 * time.Second
)

// sessionClosedMessage is the whole notice. It says what ended, and — more
// importantly — how little it takes to start again, so the customer is not
// left thinking they have to call the office.
const sessionClosedMessage = "Masa verifikasi nomor ini sudah berakhir, jadi sesi tanya jawab data pelanggan saya tutup dulu ya. " +
	"Kalau masih ada yang perlu dibantu, cukup sebutkan ID pelanggan atau nomor HP yang terdaftar di akun Anda, nanti saya lanjutkan lagi."

// ExpireCustomerVerifications closes every verification window that has run
// out and tells its owner, once. It is the scheduler's job; see the file
// comment for why the notice is sent from there.
func (e *Engine) ExpireCustomerVerifications(ctx context.Context) {
	if e.db == nil {
		return
	}
	links, err := e.db.ExpiredCustomerLinks(ctx, time.Now(), expiryBatch)
	if err != nil {
		e.log.Error("bot: gagal membaca verifikasi yang kedaluwarsa", "err", err)
		return
	}
	for _, link := range links {
		if ctx.Err() != nil {
			return
		}
		e.closeVerification(ctx, link)
	}
}

// closeVerification sends one closing notice and retires the binding.
//
// The row goes whatever happens to the send. "At most one notice" is the
// promise being kept here: a notice that was lost costs the customer one extra
// identity question, while a notice sent twice is a bug they read in their
// chat. A device that is gone or offline is therefore not an error at all —
// there is simply nobody to tell, so the binding is just cleaned up.
func (e *Engine) closeVerification(ctx context.Context, link *store.CustomerLink) {
	// The in-memory copy would otherwise keep answering "verified" for up to
	// another cache TTL, which is exactly the session this message is ending.
	e.forgetCustomer(link.Phone)

	if reachable, dev := e.deliverable(ctx, link); !reachable {
		e.log.Info("bot: verifikasi berakhir tanpa pemberitahuan, perangkat tidak tersedia",
			"phone", link.Phone, "device", link.DeviceID)
	} else {
		sendCtx, cancel := context.WithTimeout(ctx, expirySendTimeout)
		_, err := e.sender.SendText(sendCtx, dev, link.ChatJID, plainWhatsApp(sessionClosedMessage), store.SourceSystem)
		cancel()
		if err != nil {
			e.log.Warn("bot: gagal mengirim pemberitahuan akhir verifikasi",
				"phone", link.Phone, "device", dev, "err", err)
		} else {
			e.log.Info("bot: verifikasi pelanggan berakhir, pelanggan diberi tahu",
				"phone", link.Phone, "customer_id", link.CustomerID)
		}
	}

	if err := e.db.DeleteCustomerLink(ctx, link.Phone); err != nil {
		// The row surviving means the notice can repeat on the next sweep, so
		// this is worth an error line even though nothing can be done here.
		e.log.Error("bot: gagal menghapus tautan pelanggan yang kedaluwarsa", "phone", link.Phone, "err", err)
	}
}

// deliverable reports whether the notice can actually be delivered, and
// through which device. A link saved before the device column existed, a
// device that was deleted, and a device that is not connected all answer no.
func (e *Engine) deliverable(ctx context.Context, link *store.CustomerLink) (bool, string) {
	if e.sender == nil || link.DeviceID == "" || link.ChatJID == "" {
		return false, ""
	}
	dev, err := e.db.DeviceByID(ctx, link.DeviceID)
	if err != nil || dev == nil || dev.Status != store.DeviceConnected {
		return false, ""
	}
	return true, dev.ID
}
