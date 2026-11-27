// Package wa wraps the whatsmeow library: one WhatsApp client per device row,
// a shared session container, the QR pairing flow and the event plumbing that
// turns incoming WhatsApp traffic into rows in internal/store plus realtime
// events for the dashboard.
package wa

import (
	"bytes"
	"context"
	"encoding/base64"
	"errors"
	"fmt"
	"log/slog"
	"strings"
	"sync"
	"sync/atomic"
	"time"

	"github.com/skip2/go-qrcode"
	"go.mau.fi/whatsmeow"
	waStore "go.mau.fi/whatsmeow/store"
	"go.mau.fi/whatsmeow/store/sqlstore"
	"go.mau.fi/whatsmeow/types"
	waLog "go.mau.fi/whatsmeow/util/log"
	_ "modernc.org/sqlite" // database/sql driver shared with internal/store

	"github.com/ragil/myasistant/internal/realtime"
	"github.com/ragil/myasistant/internal/store"
)

// ErrNotConnected is returned by every operation that needs a live socket.
var ErrNotConnected = errors.New("perangkat belum terhubung")

// ErrAppChannel is returned when a WhatsApp-only operation (pairing, media,
// location, forwarding, editing, groups) is asked of the virtual "Aplikasi
// Pelanggan" device, which has no WhatsApp socket at all.
var ErrAppChannel = errors.New("fitur ini khusus WhatsApp dan tidak tersedia untuk kanal Aplikasi Pelanggan")

// dbTimeout bounds the short database writes done from event handlers.
const dbTimeout = 15 * time.Second

// hookTimeout bounds the reply pipeline triggered by an inbound message.
const hookTimeout = 2 * time.Minute

// Options configures a Manager.
type Options struct {
	DB        *store.DB
	Hub       *realtime.Hub
	Log       *slog.Logger
	MediaDir  string
	Container *sqlstore.Container
	OnMessage func(ctx context.Context, dev *store.Device, chat *store.Chat, msg *store.Message)
}

// session is the live state of a single device: its whatsmeow client, the QR
// code currently on screen and the cancel func of the session context.
type session struct {
	deviceID  string
	cli       *whatsmeow.Client
	qrCode    string
	qrImage   string
	status    string
	cancel    context.CancelFunc
	handlerID uint32
}

// Manager owns every WhatsApp client of the application.
type Manager struct {
	db        *store.DB
	hub       *realtime.Hub
	log       *slog.Logger
	mediaDir  string
	container *sqlstore.Container

	mu       sync.RWMutex
	sessions map[string]*session

	hookMu     sync.RWMutex
	onMessage  func(ctx context.Context, dev *store.Device, chat *store.Chat, msg *store.Message)
	onOutgoing func(ctx context.Context, dev *store.Device, chat *store.Chat, msg *store.Message)

	groupMu    sync.RWMutex
	groupNames map[string]groupCacheEntry

	// ctx is cancelled by Stop. Every background transfer hangs off it, so a
	// deploy aborts a half finished media download in milliseconds instead of
	// letting it run into its own two minute timeout while systemd counts down
	// a twenty second shutdown budget. What was in flight stays queued in
	// media_retry and is picked up by the next boot.
	ctx    context.Context
	cancel context.CancelFunc

	// downloadFn replaces the live whatsmeow download in tests. It is nil in
	// production, where download() goes to the device's own client.
	downloadFn func(ctx context.Context, deviceID string, part whatsmeow.DownloadableMessage) ([]byte, error)

	wg      sync.WaitGroup
	stopped atomic.Bool
}

// NewContainer opens (and migrates) the whatsmeow session store. It shares the
// SQLite file with the application database; whatsmeow prefixes its tables.
func NewContainer(ctx context.Context, dsn string, log *slog.Logger) (*sqlstore.Container, error) {
	if log == nil {
		log = slog.Default()
	}
	c, err := sqlstore.New(ctx, "sqlite", dsn, newWALog(log, "whatsmeow/db"))
	if err != nil {
		return nil, fmt.Errorf("open whatsmeow store: %w", err)
	}
	return c, nil
}

// New builds a Manager. The container must already be open.
func New(opts Options) *Manager {
	log := opts.Log
	if log == nil {
		log = slog.Default()
	}
	ctx, cancel := context.WithCancel(context.Background())
	return &Manager{
		db:         opts.DB,
		hub:        opts.Hub,
		log:        log,
		mediaDir:   opts.MediaDir,
		container:  opts.Container,
		sessions:   make(map[string]*session),
		onMessage:  opts.OnMessage,
		groupNames: make(map[string]groupCacheEntry),
		ctx:        ctx,
		cancel:     cancel,
	}
}

// runCtx is the lifetime of the manager: cancelled by Stop. A Manager built by
// an older caller that never went through New still gets a usable context.
func (m *Manager) runCtx() context.Context {
	if m.ctx == nil {
		return context.Background()
	}
	return m.ctx
}

// sleep waits unless the manager is shutting down, in which case it reports
// false immediately so the caller can record its state and get out of the way.
func (m *Manager) sleep(d time.Duration) bool {
	if d <= 0 {
		return true
	}
	t := time.NewTimer(d)
	defer t.Stop()
	select {
	case <-m.runCtx().Done():
		return false
	case <-t.C:
		return true
	}
}

// SetMessageHook replaces the callback invoked for every inbound message that
// was not sent by us. It is safe to call while the manager is running.
func (m *Manager) SetMessageHook(fn func(ctx context.Context, dev *store.Device, chat *store.Chat, msg *store.Message)) {
	m.hookMu.Lock()
	m.onMessage = fn
	m.hookMu.Unlock()
}

func (m *Manager) messageHook() func(ctx context.Context, dev *store.Device, chat *store.Chat, msg *store.Message) {
	m.hookMu.RLock()
	defer m.hookMu.RUnlock()
	return m.onMessage
}

// SetOutgoingHook replaces the callback invoked for a message that went out
// from the linked phone itself — someone typing in the WhatsApp app — as
// opposed to one this application sent. It is safe to call while running.
func (m *Manager) SetOutgoingHook(fn func(ctx context.Context, dev *store.Device, chat *store.Chat, msg *store.Message)) {
	m.hookMu.Lock()
	m.onOutgoing = fn
	m.hookMu.Unlock()
}

func (m *Manager) outgoingHook() func(ctx context.Context, dev *store.Device, chat *store.Chat, msg *store.Message) {
	m.hookMu.RLock()
	defer m.hookMu.RUnlock()
	return m.onOutgoing
}

// Start reconnects every device that is already paired. Connecting happens in
// the background so a slow server never blocks application boot.
func (m *Manager) Start(ctx context.Context) error {
	devices, err := m.db.ListDevices(ctx)
	if err != nil {
		return fmt.Errorf("list devices: %w", err)
	}
	for _, dev := range devices {
		if dev.JID == "" || dev.Status == store.DeviceLoggedOut {
			continue
		}
		id := dev.ID
		m.wg.Add(1)
		go func() {
			defer m.wg.Done()
			if err := m.Connect(context.WithoutCancel(ctx), id); err != nil {
				m.log.Warn("wa reconnect failed", "device", id, "err", err)
			}
		}()
	}
	// Attachments whose download did not finish before the last shutdown are
	// still queued; this is what picks them up again.
	m.wg.Add(1)
	go m.sweepMediaRetries()
	return nil
}

// Stop disconnects every client and waits for the background goroutines. It
// gives them a grace period so a slow reply pipeline cannot block shutdown.
func (m *Manager) Stop() {
	m.stopped.Store(true)
	// Cancelling first is what makes the wait below short: an in-flight media
	// download notices the dead context and leaves its job queued on disk.
	if m.cancel != nil {
		m.cancel()
	}

	m.mu.Lock()
	sessions := make([]*session, 0, len(m.sessions))
	for _, s := range m.sessions {
		sessions = append(sessions, s)
	}
	m.sessions = make(map[string]*session)
	m.mu.Unlock()

	for _, s := range sessions {
		if s.cancel != nil {
			s.cancel()
		}
		if s.cli != nil {
			if s.handlerID != 0 {
				s.cli.RemoveEventHandler(s.handlerID)
			}
			s.cli.Disconnect()
		}
	}

	done := make(chan struct{})
	go func() {
		m.wg.Wait()
		close(done)
	}()
	select {
	case <-done:
	case <-time.After(10 * time.Second):
		m.log.Warn("wa shutdown timed out waiting for workers")
	}
}

// AddDevice registers a new, still unpaired device slot.
func (m *Manager) AddDevice(ctx context.Context, name string) (*store.Device, error) {
	name = strings.TrimSpace(name)
	if name == "" {
		name = "Perangkat"
	}
	dev := &store.Device{
		Name:         name,
		Status:       store.DeviceDisconnected,
		AutoReply:    true,
		ReplyPrivate: true,
		ReplyGroups:  false,
	}
	if err := m.db.CreateDevice(ctx, dev); err != nil {
		return nil, fmt.Errorf("create device: %w", err)
	}
	m.broadcast(realtime.EventDevice, dev)
	return dev, nil
}

// Connect brings a device online. It is idempotent: an already connected device
// is left alone. An unpaired device starts the QR flow, broadcasting every code
// over the realtime hub until the phone scans one.
func (m *Manager) Connect(ctx context.Context, deviceID string) error {
	if m.stopped.Load() {
		return errors.New("manager sedang berhenti")
	}
	if store.IsAppDevice(deviceID) {
		return ErrAppChannel
	}
	dev, err := m.db.DeviceByID(ctx, deviceID)
	if err != nil {
		return fmt.Errorf("device %s: %w", deviceID, err)
	}

	m.mu.RLock()
	existing := m.sessions[deviceID]
	m.mu.RUnlock()
	if existing != nil && existing.cli != nil {
		if existing.cli.IsConnected() {
			return nil
		}
		// Stale client: tear it down before building a fresh one.
		m.closeSession(deviceID)
	}

	devStore, paired, err := m.deviceStore(ctx, dev)
	if err != nil {
		return err
	}

	cli := whatsmeow.NewClient(devStore, newWALog(m.log, "whatsmeow/"+deviceID))
	sessCtx, cancel := context.WithCancel(context.WithoutCancel(ctx))
	s := &session{deviceID: deviceID, cli: cli, status: store.DeviceConnecting, cancel: cancel}
	s.handlerID = cli.AddEventHandler(func(evt any) { m.handleEvent(deviceID, evt) })

	m.mu.Lock()
	m.sessions[deviceID] = s
	m.mu.Unlock()

	if paired {
		m.updateDevice(ctx, deviceID, store.DeviceConnecting, "", "")
		if err := cli.Connect(); err != nil {
			m.closeSession(deviceID)
			m.updateDevice(ctx, deviceID, store.DeviceDisconnected, "", "")
			return fmt.Errorf("connect device %s: %w", deviceID, err)
		}
		return nil
	}

	// Unpaired: the QR channel must exist before the socket opens.
	qrChan, err := cli.GetQRChannel(sessCtx)
	if err != nil {
		m.closeSession(deviceID)
		return fmt.Errorf("qr channel for %s: %w", deviceID, err)
	}
	m.wg.Add(1)
	go m.pumpQR(deviceID, qrChan)

	m.updateDevice(ctx, deviceID, store.DeviceConnecting, "", "")
	if err := cli.Connect(); err != nil {
		m.closeSession(deviceID)
		m.updateDevice(ctx, deviceID, store.DeviceDisconnected, "", "")
		return fmt.Errorf("connect device %s: %w", deviceID, err)
	}
	return nil
}

// deviceStore loads the whatsmeow device behind a device row, or creates a
// fresh unpaired one. The second result reports whether it is already paired.
func (m *Manager) deviceStore(ctx context.Context, dev *store.Device) (*waStore.Device, bool, error) {
	if m.container == nil {
		return nil, false, errors.New("whatsmeow container belum disiapkan")
	}
	if dev.JID != "" {
		jid, err := types.ParseJID(dev.JID)
		if err != nil {
			m.log.Warn("stored jid is invalid, re-pairing", "device", dev.ID, "jid", dev.JID, "err", err)
		} else {
			// The exact key first, for the case where a full address was stored.
			ds, err := m.container.GetDevice(ctx, jid)
			if err != nil {
				return nil, false, fmt.Errorf("load session for %s: %w", dev.ID, err)
			}
			if ds != nil {
				return ds, true, nil
			}
			// whatsmeow keys its sessions by the full address, which carries the
			// linked-device number, for example 628…:17@s.whatsapp.net, while we
			// store the plain number so the dashboard stays readable. An exact
			// lookup therefore never matches and we would silently ask the
			// operator to scan a new QR on every restart. Match on the plain
			// number instead.
			all, err := m.container.GetAllDevices(ctx)
			if err != nil {
				return nil, false, fmt.Errorf("list sessions for %s: %w", dev.ID, err)
			}
			if ds := pickDeviceForJID(all, jid); ds != nil {
				m.log.Info("resumed stored whatsapp session",
					"device", dev.ID, "jid", dev.JID, "session", ds.ID.String())
				return ds, true, nil
			}
			m.log.Warn("session store has no device for jid, re-pairing", "device", dev.ID, "jid", dev.JID)
		}
	}
	return m.container.NewDevice(), false, nil
}

// pickDeviceForJID finds the stored session belonging to a phone number,
// ignoring the linked-device number that whatsmeow keeps in the address. When a
// number was paired more than once the newest session wins, because that is the
// one WhatsApp accepted last.
func pickDeviceForJID(devices []*waStore.Device, want types.JID) *waStore.Device {
	target := want.ToNonAD()
	var found *waStore.Device
	for _, d := range devices {
		if d == nil || d.ID == nil {
			continue
		}
		if d.ID.ToNonAD() == target {
			found = d
		}
	}
	return found
}

// pumpQR forwards pairing codes to the dashboard until the channel closes.
func (m *Manager) pumpQR(deviceID string, ch <-chan whatsmeow.QRChannelItem) {
	defer m.wg.Done()
	for item := range ch {
		switch item.Event {
		case whatsmeow.QRChannelEventCode:
			img, err := qrDataURI(item.Code)
			if err != nil {
				m.log.Error("render qr", "device", deviceID, "err", err)
			}
			m.mu.Lock()
			if s := m.sessions[deviceID]; s != nil {
				s.qrCode, s.qrImage, s.status = item.Code, img, store.DeviceQR
			}
			m.mu.Unlock()
			m.broadcast(realtime.EventQR, map[string]any{
				"device_id": deviceID,
				"code":      item.Code,
				"image":     img,
				"status":    store.DeviceQR,
				"timeout":   item.Timeout.Seconds(),
			})
			ctx, cancel := context.WithTimeout(context.Background(), dbTimeout)
			m.updateDevice(ctx, deviceID, store.DeviceQR, "", "")
			cancel()

		case whatsmeow.QRChannelSuccess.Event:
			m.clearQR(deviceID)
			ctx, cancel := context.WithTimeout(context.Background(), dbTimeout)
			jid, pushName := m.identity(deviceID)
			m.updateDevice(ctx, deviceID, store.DeviceConnected, jid, pushName)
			cancel()
			m.broadcast(realtime.EventQR, map[string]any{
				"device_id": deviceID, "code": "", "image": "", "status": "success",
			})

		case whatsmeow.QRChannelTimeout.Event:
			m.clearQR(deviceID)
			ctx, cancel := context.WithTimeout(context.Background(), dbTimeout)
			m.updateDevice(ctx, deviceID, store.DeviceDisconnected, "", "")
			cancel()
			m.broadcast(realtime.EventQR, map[string]any{
				"device_id": deviceID, "code": "", "image": "", "status": "timeout",
			})

		case whatsmeow.QRChannelEventError:
			m.clearQR(deviceID)
			msg := "pairing gagal"
			if item.Error != nil {
				msg = item.Error.Error()
			}
			m.log.Error("qr pairing error", "device", deviceID, "err", msg)
			ctx, cancel := context.WithTimeout(context.Background(), dbTimeout)
			m.updateDevice(ctx, deviceID, store.DeviceDisconnected, "", "")
			cancel()
			m.broadcast(realtime.EventQR, map[string]any{
				"device_id": deviceID, "code": "", "image": "", "status": "error", "error": msg,
			})

		default:
			m.log.Info("qr channel event", "device", deviceID, "event", item.Event)
		}
	}
}

// Disconnect closes the socket of a device without forgetting the pairing.
func (m *Manager) Disconnect(deviceID string) {
	m.closeSession(deviceID)
	ctx, cancel := context.WithTimeout(context.Background(), dbTimeout)
	defer cancel()
	m.updateDevice(ctx, deviceID, store.DeviceDisconnected, "", "")
}

// closeSession removes a session from the map and shuts its client down.
func (m *Manager) closeSession(deviceID string) {
	m.mu.Lock()
	s := m.sessions[deviceID]
	delete(m.sessions, deviceID)
	m.mu.Unlock()
	if s == nil {
		return
	}
	if s.cancel != nil {
		s.cancel()
	}
	if s.cli != nil {
		if s.handlerID != 0 {
			s.cli.RemoveEventHandler(s.handlerID)
		}
		s.cli.Disconnect()
	}
}

// Logout unlinks the device from the phone and forgets the pairing.
func (m *Manager) Logout(ctx context.Context, deviceID string) error {
	cli := m.client(deviceID)
	var logoutErr error
	if cli != nil && cli.IsLoggedIn() {
		if err := cli.Logout(ctx); err != nil {
			logoutErr = fmt.Errorf("logout device %s: %w", deviceID, err)
		}
	}
	m.closeSession(deviceID)
	if err := m.db.ClearDeviceJID(ctx, deviceID); err != nil && logoutErr == nil {
		logoutErr = fmt.Errorf("clear jid %s: %w", deviceID, err)
	}
	m.dropGroupCache(deviceID)
	if dev, err := m.db.DeviceByID(ctx, deviceID); err == nil {
		m.broadcast(realtime.EventDevice, dev)
	}
	return logoutErr
}

// Remove resets a device: it logs the WhatsApp account out, forgets the
// pairing, and leaves the row logged out so it can be paired again. Nothing
// else is touched. Chats, messages, schedules and report jobs belong to the
// operator, not to the pairing, and a device "deleted" on 24 Oct 2026 took
// 24 scheduled graphs with it that had to be restored from a backup; that is
// not a mistake this code will allow again. The name is kept because the
// dashboard's DELETE route has always pointed here.
func (m *Manager) Remove(ctx context.Context, deviceID string) error {
	dev, err := m.db.DeviceByID(ctx, deviceID)
	if err != nil {
		return fmt.Errorf("device %s: %w", deviceID, err)
	}
	if cli := m.client(deviceID); cli != nil && cli.IsLoggedIn() {
		if err := cli.Logout(ctx); err != nil {
			m.log.Warn("logout before reset failed", "device", deviceID, "err", err)
		}
	}
	m.closeSession(deviceID)
	m.dropGroupCache(deviceID)

	if dev.JID != "" && m.container != nil {
		if jid, perr := types.ParseJID(dev.JID); perr == nil {
			if ds, gerr := m.container.GetDevice(ctx, jid); gerr == nil && ds != nil {
				if derr := m.container.DeleteDevice(ctx, ds); derr != nil {
					m.log.Warn("delete whatsmeow session failed", "device", deviceID, "err", derr)
				}
			}
		}
	}
	if err := m.db.ResetDevice(ctx, deviceID); err != nil {
		return fmt.Errorf("reset device %s: %w", deviceID, err)
	}
	if dev, err := m.db.DeviceByID(ctx, deviceID); err == nil {
		m.broadcast(realtime.EventDevice, dev)
	}
	return nil
}

// Delete removes the device for good: WhatsApp logout, session dropped, row
// deleted. Scheduled messages and report jobs are moved to moveTo (or kept,
// unassigned, when it is empty); chats and messages are kept unless
// purgeChats says otherwise. See store.DeleteDevice.
func (m *Manager) Delete(ctx context.Context, deviceID, moveTo string, purgeChats bool) (schedules, jobs int, err error) {
	dev, err := m.db.DeviceByID(ctx, deviceID)
	if err != nil {
		return 0, 0, fmt.Errorf("device %s: %w", deviceID, err)
	}
	if cli := m.client(deviceID); cli != nil && cli.IsLoggedIn() {
		if err := cli.Logout(ctx); err != nil {
			m.log.Warn("logout before delete failed", "device", deviceID, "err", err)
		}
	}
	m.closeSession(deviceID)
	m.dropGroupCache(deviceID)
	if dev.JID != "" && m.container != nil {
		if jid, perr := types.ParseJID(dev.JID); perr == nil {
			if ds, gerr := m.container.GetDevice(ctx, jid); gerr == nil && ds != nil {
				if derr := m.container.DeleteDevice(ctx, ds); derr != nil {
					m.log.Warn("delete whatsmeow session failed", "device", deviceID, "err", derr)
				}
			}
		}
	}
	schedules, jobs, err = m.db.DeleteDevice(ctx, deviceID, moveTo, purgeChats)
	if err != nil {
		return 0, 0, fmt.Errorf("delete device %s: %w", deviceID, err)
	}
	m.broadcast(realtime.EventDevice, map[string]any{"id": deviceID, "deleted": true})
	return schedules, jobs, nil
}

// PairPhone returns an eight character pairing code to type on the phone. It
// connects the device first when needed; the device must not be paired yet.
func (m *Manager) PairPhone(ctx context.Context, deviceID, phone string) (string, error) {
	cli := m.client(deviceID)
	if cli == nil || !cli.IsConnected() {
		if err := m.Connect(ctx, deviceID); err != nil {
			return "", err
		}
		// Give the websocket a moment to finish its handshake.
		for i := 0; i < 50; i++ {
			cli = m.client(deviceID)
			if cli != nil && cli.IsConnected() {
				break
			}
			time.Sleep(100 * time.Millisecond)
		}
	}
	if cli == nil || !cli.IsConnected() {
		return "", ErrNotConnected
	}
	if cli.IsLoggedIn() {
		return "", errors.New("perangkat sudah terhubung")
	}
	digits := digitsOnly(phone)
	if strings.HasPrefix(digits, "0") {
		digits = "62" + strings.TrimPrefix(digits, "0")
	}
	if len(digits) < 8 {
		return "", fmt.Errorf("nomor telepon tidak valid: %q", phone)
	}
	code, err := cli.PairPhone(ctx, digits, true, whatsmeow.PairClientChrome, "MyAsistant")
	if err != nil {
		return "", fmt.Errorf("pair phone %s: %w", deviceID, err)
	}
	m.broadcast(realtime.EventQR, map[string]any{
		"device_id": deviceID, "status": "pair_code", "code": code, "image": "",
	})
	return code, nil
}

// IsConnected reports whether the device currently holds a live socket.
func (m *Manager) IsConnected(deviceID string) bool {
	cli := m.client(deviceID)
	return cli != nil && cli.IsConnected() && cli.IsLoggedIn()
}

// QR returns the pairing code currently on offer for a device, if any.
func (m *Manager) QR(deviceID string) (string, string, bool) {
	m.mu.RLock()
	defer m.mu.RUnlock()
	s := m.sessions[deviceID]
	if s == nil || s.qrCode == "" {
		return "", "", false
	}
	return s.qrCode, s.qrImage, true
}

// Status returns the last known connection state of a device.
func (m *Manager) Status(deviceID string) string {
	m.mu.RLock()
	defer m.mu.RUnlock()
	if s := m.sessions[deviceID]; s != nil {
		if s.cli != nil && s.cli.IsConnected() && s.cli.IsLoggedIn() {
			return store.DeviceConnected
		}
		return s.status
	}
	return store.DeviceDisconnected
}

// client returns the whatsmeow client of a device, or nil.
func (m *Manager) client(deviceID string) *whatsmeow.Client {
	m.mu.RLock()
	defer m.mu.RUnlock()
	if s := m.sessions[deviceID]; s != nil {
		return s.cli
	}
	return nil
}

// liveClient returns a connected, logged in client or ErrNotConnected.
func (m *Manager) liveClient(deviceID string) (*whatsmeow.Client, error) {
	if store.IsAppDevice(deviceID) {
		return nil, ErrAppChannel
	}
	cli := m.client(deviceID)
	if cli == nil || !cli.IsConnected() || !cli.IsLoggedIn() {
		return nil, fmt.Errorf("%s: %w", deviceID, ErrNotConnected)
	}
	return cli, nil
}

// identity reports the paired JID and push name of a device.
func (m *Manager) identity(deviceID string) (jid string, pushName string) {
	cli := m.client(deviceID)
	if cli == nil || cli.Store == nil {
		return "", ""
	}
	if cli.Store.ID != nil {
		jid = cli.Store.ID.ToNonAD().String()
	}
	return jid, cli.Store.PushName
}

func (m *Manager) clearQR(deviceID string) {
	m.mu.Lock()
	if s := m.sessions[deviceID]; s != nil {
		s.qrCode, s.qrImage = "", ""
	}
	m.mu.Unlock()
}

// updateDevice persists a status change and pushes the fresh row to the UI.
func (m *Manager) updateDevice(ctx context.Context, deviceID, status, jid, pushName string) {
	if err := m.db.SetDeviceStatus(ctx, deviceID, status, jid, pushName); err != nil {
		m.log.Error("set device status", "device", deviceID, "status", status, "err", err)
		return
	}
	m.mu.Lock()
	if s := m.sessions[deviceID]; s != nil {
		s.status = status
	}
	m.mu.Unlock()
	dev, err := m.db.DeviceByID(ctx, deviceID)
	if err != nil {
		m.log.Warn("reload device after status change", "device", deviceID, "err", err)
		return
	}
	m.broadcast(realtime.EventDevice, dev)
}

// broadcast is a nil-safe wrapper around the realtime hub.
func (m *Manager) broadcast(evType string, payload any) {
	if m.hub == nil {
		return
	}
	m.hub.Broadcast(evType, payload)
}

// qrDataURI renders a pairing code as an inline PNG data URI.
func qrDataURI(code string) (string, error) {
	png, err := qrcode.Encode(code, qrcode.Medium, 320)
	if err != nil {
		return "", fmt.Errorf("encode qr: %w", err)
	}
	var b bytes.Buffer
	b.WriteString("data:image/png;base64,")
	b.WriteString(base64.StdEncoding.EncodeToString(png))
	return b.String(), nil
}

// waLogger adapts the whatsmeow logger interface onto *slog.Logger.
type waLogger struct {
	log *slog.Logger
	mod string
}

// newWALog wraps a slog logger for whatsmeow.
func newWALog(log *slog.Logger, module string) waLog.Logger {
	if log == nil {
		log = slog.Default()
	}
	return &waLogger{log: log, mod: module}
}

func (w *waLogger) Warnf(msg string, args ...any) {
	w.log.Warn(fmt.Sprintf(msg, args...), "mod", w.mod)
}

func (w *waLogger) Errorf(msg string, args ...any) {
	w.log.Error(fmt.Sprintf(msg, args...), "mod", w.mod)
}

func (w *waLogger) Infof(msg string, args ...any) {
	w.log.Info(fmt.Sprintf(msg, args...), "mod", w.mod)
}

func (w *waLogger) Debugf(msg string, args ...any) {
	w.log.Debug(fmt.Sprintf(msg, args...), "mod", w.mod)
}

// Sub returns a child logger for a whatsmeow submodule.
func (w *waLogger) Sub(module string) waLog.Logger {
	return &waLogger{log: w.log, mod: w.mod + "/" + module}
}
