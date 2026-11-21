package wa

import (
	"context"
	"errors"
	"fmt"
	"strings"
	"time"

	"go.mau.fi/whatsmeow/types"
	"go.mau.fi/whatsmeow/types/events"

	"github.com/ragil/myasistant/internal/realtime"
	"github.com/ragil/myasistant/internal/store"
)

// History sync is how WhatsApp hands a freshly paired (or re-paired) device the
// conversations it missed: everything that arrived while the session was
// logged out or the QR had to be scanned again. Ignoring it, as this program
// used to, meant that every re-scan left a hole in the inbox that nothing ever
// filled. Replays are stored like live messages, with two differences: they
// never run the reply pipeline (the customer asked days ago and may already
// have been answered on the phone), and they do not bump the unread badge for
// conversations the humans have long since read.

// historyMaxAge bounds how far back a replay is imported. A brand-new pairing
// of a busy account carries months of chats; the inbox needs the recent gap,
// not an archive of last year.
const historyMaxAge = 90 * 24 * time.Hour

// onHistorySync parses one history sync batch and imports it in the
// background, so a large batch never stalls the event loop.
func (m *Manager) onHistorySync(deviceID string, e *events.HistorySync) {
	if e == nil || e.Data == nil {
		return
	}
	cli := m.client(deviceID)
	if cli == nil {
		return
	}
	convs := e.Data.GetConversations()
	if len(convs) == 0 {
		return
	}
	var msgs []*events.Message
	names := map[string]string{}
	for _, conv := range convs {
		jid, err := types.ParseJID(conv.GetID())
		if err != nil || skipChat(jid) {
			continue
		}
		if n := strings.TrimSpace(conv.GetDisplayName()); n != "" {
			names[jid.String()] = n
		} else if n := strings.TrimSpace(conv.GetName()); n != "" {
			names[jid.String()] = n
		}
		for _, hm := range conv.GetMessages() {
			web := hm.GetMessage()
			if web == nil {
				continue
			}
			evt, err := cli.ParseWebMessage(jid, web)
			if err != nil || evt == nil {
				continue
			}
			msgs = append(msgs, evt)
		}
	}
	m.log.Info("wa history sync", "device", deviceID, "type", e.Data.GetSyncType().String(),
		"conversations", len(convs), "messages", len(msgs))
	if len(msgs) == 0 && len(names) == 0 {
		return
	}
	m.wg.Add(1)
	go func() {
		defer m.wg.Done()
		m.importHistory(deviceID, msgs, names)
	}()
}

// adoptOrphans runs right after a pairing: chats left behind by a deleted
// device row that was paired to this same account are moved onto this one.
func (m *Manager) adoptOrphans(ctx context.Context, deviceID, jid string) {
	n, err := m.db.AdoptOrphanChats(ctx, deviceID, jid)
	if err != nil {
		m.log.Error("adopt orphan chats", "device", deviceID, "jid", jid, "err", err)
		return
	}
	if n == 0 {
		return
	}
	m.log.Info("wa adopted chats from deleted device", "device", deviceID, "jid", jid, "chats", n)
	m.db.Log(ctx, "whatsapp", "device.adopt",
		fmt.Sprintf("%d chat dari perangkat lama dengan nomor yang sama dipindahkan ke perangkat %s", n, deviceID))
	m.broadcast(realtime.EventNotice, map[string]any{
		"level": "info", "text": fmt.Sprintf("%d chat dari perangkat lama dengan nomor yang sama dipulihkan ke inbox.", n),
	})
}

// importHistory stores replayed messages that are not in the database yet and
// refreshes the names of the conversations they belong to. It returns how many
// rows were added. Messages older than historyMaxAge and payloads without text
// or media are skipped; everything else is deduplicated on the WhatsApp id.
func (m *Manager) importHistory(deviceID string, msgs []*events.Message, names map[string]string) int {
	ctx, cancel := context.WithTimeout(context.Background(), 10*time.Minute)
	defer cancel()

	dev, err := m.db.DeviceByID(ctx, deviceID)
	if err != nil {
		m.log.Error("device for history import", "device", deviceID, "err", err)
		return 0
	}
	cutoff := time.Now().Add(-historyMaxAge)
	touched := map[int64]*store.Chat{}
	added := 0

	// Conversation names from the phone's own address book are better than
	// anything this side can guess, so they are applied even when no message
	// survives the filters below.
	for jid, name := range names {
		pj, err := types.ParseJID(jid)
		if err != nil {
			continue
		}
		isGroup := pj.Server == types.GroupServer
		if chat, err := m.db.EnsureChat(ctx, deviceID, jid, name, isGroup); err == nil {
			touched[chat.ID] = chat
		}
	}

	for _, e := range msgs {
		if e == nil || skipChat(e.Info.Chat) || e.Info.Edit == types.EditAttributeMessageEdit {
			continue
		}
		if !e.Info.Timestamp.IsZero() && e.Info.Timestamp.Before(cutoff) {
			continue
		}
		body, mediaType := extractText(e.Message)
		if body == "" && mediaType == "" {
			continue
		}
		isGroup := e.Info.IsGroup || e.Info.Chat.Server == types.GroupServer
		name := names[e.Info.Chat.String()]
		if name == "" {
			name = m.chatName(ctx, deviceID, e.Info.Chat, isGroup, false)
		}
		chat, err := m.db.EnsureChat(ctx, deviceID, e.Info.Chat.String(), name, isGroup)
		if err != nil {
			m.log.Warn("ensure chat for history", "device", deviceID, "jid", e.Info.Chat, "err", err)
			continue
		}
		meta := extractMeta(e.Message)
		media, hasMedia := inboundMediaOf(e.Message)
		if hasMedia {
			if meta == nil {
				meta = map[string]any{}
			}
			meta[metaKeyFile] = pendingFileMeta(media)
		}
		ts := e.Info.Timestamp
		if ts.IsZero() {
			ts = time.Now()
		}
		source, status := store.SourceIncoming, "received"
		if e.Info.IsFromMe {
			// Our own sends are already stored and dedup below; what is left
			// was typed on the phone while this side was not listening.
			source, status = store.SourcePhone, "sent"
		}
		msg := &store.Message{
			DeviceID: deviceID, ChatID: chat.ID, ChatJID: chat.JID, WAMessageID: e.Info.ID,
			SenderJID: e.Info.Sender.ToNonAD().String(), SenderName: m.senderName(ctx, deviceID, e.Info),
			FromMe: e.Info.IsFromMe, Body: body, MediaType: mediaType, Source: source, Status: status,
			Timestamp: ts, Meta: encodeMeta(meta),
		}
		if err := m.db.SaveHistoryMessage(ctx, msg); err != nil {
			if !errors.Is(err, store.ErrDuplicate) {
				m.log.Warn("save history message", "device", deviceID, "wa_id", e.Info.ID, "err", err)
			}
			continue
		}
		added++
		touched[chat.ID] = chat
		if hasMedia {
			// Sequential on purpose: a replay can carry hundreds of pictures
			// and they are not urgent.
			snapshot := *msg
			m.fetchMedia(deviceID, &snapshot, media)
		}
	}

	for id := range touched {
		if fresh, err := m.db.ChatByID(ctx, id); err == nil {
			m.broadcast(realtime.EventChat, fresh)
		}
	}
	if added > 0 {
		m.log.Info("wa history imported", "device", deviceID, "added", added, "chats", len(touched))
		m.broadcast(realtime.EventNotice, map[string]any{
			"level": "info",
			"text":  fmt.Sprintf("%d pesan dari riwayat WhatsApp %s dipulihkan ke inbox.", added, dev.Name),
		})
	}
	return added
}
