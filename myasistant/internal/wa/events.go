package wa

import (
	"context"
	"errors"
	"fmt"
	"strings"
	"time"

	"go.mau.fi/whatsmeow/proto/waE2E"
	"go.mau.fi/whatsmeow/types"
	"go.mau.fi/whatsmeow/types/events"

	"github.com/ragil/myasistant/internal/realtime"
	"github.com/ragil/myasistant/internal/store"
)

// messagePayload is the realtime shape of a message: the stored row plus the
// human readable name of its conversation.
type messagePayload struct {
	*store.Message
	ChatName string `json:"chat_name"`
}

// handleEvent dispatches one whatsmeow event for a device.
func (m *Manager) handleEvent(deviceID string, evt any) {
	if m.stopped.Load() {
		return
	}
	switch e := evt.(type) {
	case *events.Message:
		m.onMessageEvent(deviceID, e)
	case *events.Receipt:
		m.onReceipt(deviceID, e)
	case *events.Connected:
		ctx, cancel := context.WithTimeout(context.Background(), dbTimeout)
		defer cancel()
		m.clearQR(deviceID)
		jid, pushName := m.identity(deviceID)
		m.updateDevice(ctx, deviceID, store.DeviceConnected, jid, pushName)
	case *events.Disconnected:
		ctx, cancel := context.WithTimeout(context.Background(), dbTimeout)
		defer cancel()
		m.updateDevice(ctx, deviceID, store.DeviceDisconnected, "", "")
	case *events.LoggedOut:
		m.onLoggedOut(deviceID, e)
	case *events.HistorySync:
		m.onHistorySync(deviceID, e)
	case *events.PairSuccess:
		ctx, cancel := context.WithTimeout(context.Background(), dbTimeout)
		defer cancel()
		m.clearQR(deviceID)
		_, pushName := m.identity(deviceID)
		m.updateDevice(ctx, deviceID, store.DeviceConnected, e.ID.ToNonAD().String(), pushName)
		m.adoptOrphans(ctx, deviceID, e.ID.ToNonAD().String())
	case *events.StreamReplaced:
		ctx, cancel := context.WithTimeout(context.Background(), dbTimeout)
		defer cancel()
		m.log.Warn("wa stream replaced by another session", "device", deviceID)
		m.updateDevice(ctx, deviceID, store.DeviceDisconnected, "", "")
		m.broadcast(realtime.EventNotice, map[string]any{
			"device_id": deviceID,
			"level":     "warning",
			"message":   "Sesi WhatsApp diambil alih oleh koneksi lain.",
		})
	case *events.ConnectFailure:
		ctx, cancel := context.WithTimeout(context.Background(), dbTimeout)
		defer cancel()
		m.log.Error("wa connect failure", "device", deviceID, "reason", e.Reason, "message", e.Message)
		m.updateDevice(ctx, deviceID, store.DeviceDisconnected, "", "")
		m.broadcast(realtime.EventNotice, map[string]any{
			"device_id": deviceID,
			"level":     "error",
			"message":   "Koneksi WhatsApp gagal: " + e.Message,
		})
	case *events.QR:
		m.log.Debug("wa qr event", "device", deviceID, "codes", len(e.Codes))
	case *events.OfflineSyncCompleted:
		m.log.Info("wa offline sync completed", "device", deviceID, "count", e.Count)
		m.broadcast(realtime.EventNotice, map[string]any{
			"device_id": deviceID,
			"level":     "info",
			"message":   fmt.Sprintf("Sinkronisasi offline selesai (%d pesan).", e.Count),
		})
	case *events.JoinedGroup:
		m.onJoinedGroup(deviceID, e)
	case *events.GroupInfo:
		m.onGroupInfo(deviceID, e)
	}
}

// onLoggedOut forgets the pairing after the phone unlinked this device.
func (m *Manager) onLoggedOut(deviceID string, e *events.LoggedOut) {
	ctx, cancel := context.WithTimeout(context.Background(), dbTimeout)
	defer cancel()
	m.log.Warn("wa logged out", "device", deviceID, "reason", e.Reason.String())
	m.clearQR(deviceID)
	m.dropGroupCache(deviceID)
	if err := m.db.ClearDeviceJID(ctx, deviceID); err != nil {
		m.log.Error("clear device jid", "device", deviceID, "err", err)
	}
	if dev, err := m.db.DeviceByID(ctx, deviceID); err == nil {
		m.broadcast(realtime.EventDevice, dev)
	}
	go m.closeSession(deviceID)
}

// onReceipt records delivery progress of our outgoing messages.
func (m *Manager) onReceipt(deviceID string, e *events.Receipt) {
	var status string
	switch e.Type {
	case types.ReceiptTypeDelivered:
		status = "delivered"
	case types.ReceiptTypeRead, types.ReceiptTypeReadSelf:
		status = "read"
	default:
		return
	}
	ctx, cancel := context.WithTimeout(context.Background(), dbTimeout)
	defer cancel()
	for _, id := range e.MessageIDs {
		if err := m.db.UpdateMessageStatus(ctx, deviceID, id, status); err != nil {
			m.log.Warn("update message status", "device", deviceID, "wa_id", id, "err", err)
		}
	}
}

// onJoinedGroup registers a group we were just added to.
func (m *Manager) onJoinedGroup(deviceID string, e *events.JoinedGroup) {
	ctx, cancel := context.WithTimeout(context.Background(), dbTimeout)
	defer cancel()
	name := strings.TrimSpace(e.Name)
	m.cacheGroupSubject(deviceID, e.JID, name)
	chat, err := m.db.EnsureChat(ctx, deviceID, e.JID.String(), name, true)
	if err != nil {
		m.log.Warn("ensure joined group chat", "device", deviceID, "jid", e.JID, "err", err)
		return
	}
	m.broadcast(realtime.EventChat, chat)
}

// onGroupInfo keeps the stored group subject in sync.
func (m *Manager) onGroupInfo(deviceID string, e *events.GroupInfo) {
	if e.Name == nil {
		return
	}
	ctx, cancel := context.WithTimeout(context.Background(), dbTimeout)
	defer cancel()
	name := strings.TrimSpace(e.Name.Name)
	m.cacheGroupSubject(deviceID, e.JID, name)
	chat, err := m.db.EnsureChat(ctx, deviceID, e.JID.String(), name, true)
	if err != nil {
		m.log.Warn("ensure group chat", "device", deviceID, "jid", e.JID, "err", err)
		return
	}
	m.broadcast(realtime.EventChat, chat)
}

// onMessageEvent persists an inbound (or own-phone) message and fans it out.
func (m *Manager) onMessageEvent(deviceID string, e *events.Message) {
	if skipChat(e.Info.Chat) {
		return
	}
	// An edit rewrites a message that is already stored; it must never become
	// a second row and must never run the reply pipeline again.
	if e.Info.Edit == types.EditAttributeMessageEdit {
		m.onMessageEdit(deviceID, e)
		return
	}
	body, mediaType := extractText(e.Message)
	if body == "" && mediaType == "" {
		return // protocol, reaction or otherwise empty payload
	}

	ctx, cancel := context.WithTimeout(context.Background(), dbTimeout)
	defer cancel()

	dev, err := m.db.DeviceByID(ctx, deviceID)
	if err != nil {
		m.log.Error("device for inbound message", "device", deviceID, "err", err)
		return
	}

	isGroup := e.Info.IsGroup || e.Info.Chat.Server == types.GroupServer
	chatName := m.chatName(ctx, deviceID, e.Info.Chat, isGroup, true)
	chat, err := m.db.EnsureChat(ctx, deviceID, e.Info.Chat.String(), chatName, isGroup)
	if err != nil {
		m.log.Error("ensure chat", "device", deviceID, "jid", e.Info.Chat, "err", err)
		return
	}

	source := store.SourceIncoming
	if e.Info.IsFromMe {
		// Sent from the operator's own phone: keep the transcript complete, and
		// mark it so the dashboard shows it as a manual reply, not a notice.
		source = store.SourcePhone
	}
	ts := e.Info.Timestamp
	if ts.IsZero() {
		ts = time.Now()
	}
	// The attachment is downloaded after the row exists, so the row is saved
	// already saying the download is running. Without it the first render of
	// an inbound picture is indistinguishable from one that was never saved.
	meta := extractMeta(e.Message)
	media, hasMedia := inboundMediaOf(e.Message)
	if hasMedia {
		if meta == nil {
			meta = map[string]any{}
		}
		meta[metaKeyFile] = pendingFileMeta(media)
	}
	msg := &store.Message{
		DeviceID:    deviceID,
		ChatID:      chat.ID,
		ChatJID:     chat.JID,
		WAMessageID: e.Info.ID,
		SenderJID:   e.Info.Sender.ToNonAD().String(),
		SenderName:  m.senderName(ctx, deviceID, e.Info),
		FromMe:      e.Info.IsFromMe,
		Body:        body,
		MediaType:   mediaType,
		Source:      source,
		Status:      "received",
		Timestamp:   ts,
		Meta:        encodeMeta(meta),
	}
	if msg.FromMe {
		msg.Status = "sent"
	}
	if err := m.db.SaveMessage(ctx, msg); err != nil {
		if errors.Is(err, store.ErrDuplicate) {
			return
		}
		m.log.Error("save inbound message", "device", deviceID, "wa_id", e.Info.ID, "err", err)
		return
	}

	m.broadcast(realtime.EventMessage, messagePayload{Message: msg, ChatName: chat.Name})
	if fresh, err := m.db.ChatByID(ctx, chat.ID); err == nil {
		chat = fresh
	}
	m.broadcast(realtime.EventChat, chat)

	// The attachment is fetched after the row exists and the bubble is on
	// screen. It works on its own copy of the message because the reply
	// pipeline below reads the original concurrently.
	if hasMedia {
		snapshot := *msg
		m.wg.Add(1)
		go func() {
			defer m.wg.Done()
			m.fetchMedia(deviceID, &snapshot, media)
		}()
	}

	if msg.FromMe {
		// Getting this far with FromMe set means the message is ours but this
		// application did not send it: SendText and friends store every
		// outbound message at send time, so when WhatsApp echoes one back the
		// save above hits store.ErrDuplicate and returns. What is left is a
		// human typing in the WhatsApp app on the linked phone, which the bot
		// has to know about so it stops answering over the top of them.
		//
		// A message rebuilt from a WebMessageInfo is excluded: those only
		// arrive from a history sync or an unavailable-message request, so
		// they are replays of conversations that may be months old.
		if e.SourceWebMsg == nil {
			if hook := m.outgoingHook(); hook != nil {
				m.wg.Add(1)
				go func() {
					defer m.wg.Done()
					hctx, hcancel := context.WithTimeout(context.Background(), hookTimeout)
					defer hcancel()
					hook(hctx, dev, chat, msg)
				}()
			}
		}
		return
	}
	hook := m.messageHook()
	if hook == nil {
		return
	}
	m.wg.Add(1)
	go func() {
		defer m.wg.Done()
		hctx, hcancel := context.WithTimeout(context.Background(), hookTimeout)
		defer hcancel()
		hook(hctx, dev, chat, msg)
	}()
}

// senderName picks the best available display name for a sender.
func (m *Manager) senderName(ctx context.Context, deviceID string, info types.MessageInfo) string {
	if n := strings.TrimSpace(info.PushName); n != "" {
		return n
	}
	if cli := m.client(deviceID); cli != nil && cli.Store != nil && cli.Store.Contacts != nil {
		if c, err := cli.Store.Contacts.GetContact(ctx, info.Sender.ToNonAD()); err == nil && c.Found {
			if n := contactName(c); n != "" {
				return n
			}
		}
	}
	if info.Sender.User != "" {
		return "+" + info.Sender.User
	}
	return info.Sender.String()
}

// contactName flattens a whatsmeow contact into a single display name.
func contactName(c types.ContactInfo) string {
	for _, candidate := range []string{c.FullName, c.BusinessName, c.PushName, c.FirstName} {
		if n := strings.TrimSpace(candidate); n != "" {
			return n
		}
	}
	return ""
}

// skipChat filters out conversations the dashboard never shows.
func skipChat(jid types.JID) bool {
	switch jid.Server {
	case types.BroadcastServer, types.NewsletterServer:
		return true
	}
	return jid.User == types.StatusBroadcastJID.User && jid.Server == types.BroadcastServer
}

// unwrapMessage peels the wrapper payloads WhatsApp uses for ephemeral,
// view-once and captioned-document messages. whatsmeow already unwraps most of
// them, this is defensive.
func unwrapMessage(msg *waE2E.Message) *waE2E.Message {
	for i := 0; i < 8 && msg != nil; i++ {
		switch {
		case msg.GetEphemeralMessage().GetMessage() != nil:
			msg = msg.GetEphemeralMessage().GetMessage()
		case msg.GetViewOnceMessage().GetMessage() != nil:
			msg = msg.GetViewOnceMessage().GetMessage()
		case msg.GetViewOnceMessageV2().GetMessage() != nil:
			msg = msg.GetViewOnceMessageV2().GetMessage()
		case msg.GetViewOnceMessageV2Extension().GetMessage() != nil:
			msg = msg.GetViewOnceMessageV2Extension().GetMessage()
		case msg.GetDocumentWithCaptionMessage().GetMessage() != nil:
			msg = msg.GetDocumentWithCaptionMessage().GetMessage()
		case msg.GetEditedMessage().GetMessage() != nil:
			msg = msg.GetEditedMessage().GetMessage()
		case msg.GetGroupMentionedMessage().GetMessage() != nil:
			msg = msg.GetGroupMentionedMessage().GetMessage()
		default:
			return msg
		}
	}
	return msg
}

// extractText reduces a WhatsApp payload to the text the dashboard shows and
// a media type marker. Both results are empty for payloads worth skipping
// (protocol messages, reactions, unknown types).
func extractText(msg *waE2E.Message) (string, string) {
	msg = unwrapMessage(msg)
	if msg == nil {
		return "", ""
	}

	switch {
	case msg.GetConversation() != "":
		return msg.GetConversation(), ""

	case msg.GetExtendedTextMessage() != nil:
		return msg.GetExtendedTextMessage().GetText(), ""

	case msg.GetImageMessage() != nil:
		return msg.GetImageMessage().GetCaption(), "image"

	case msg.GetInstantImageMessage() != nil:
		return msg.GetInstantImageMessage().GetCaption(), "image"

	case msg.GetVideoMessage() != nil:
		return msg.GetVideoMessage().GetCaption(), "video"

	case msg.GetPtvMessage() != nil:
		return msg.GetPtvMessage().GetCaption(), "video"

	case msg.GetDocumentMessage() != nil:
		doc := msg.GetDocumentMessage()
		text := strings.TrimSpace(doc.GetCaption())
		if name := strings.TrimSpace(doc.GetFileName()); name != "" {
			if text == "" {
				text = name
			} else {
				text = name + "\n" + text
			}
		}
		return text, "document"

	case msg.GetAudioMessage() != nil:
		if msg.GetAudioMessage().GetPTT() {
			return "", "ptt"
		}
		return "", "audio"

	case msg.GetStickerMessage() != nil:
		return "", "sticker"

	case msg.GetLocationMessage() != nil:
		loc := msg.GetLocationMessage()
		return formatLocation(loc.GetDegreesLatitude(), loc.GetDegreesLongitude(), loc.GetName(), loc.GetAddress()), "location"

	case msg.GetLiveLocationMessage() != nil:
		loc := msg.GetLiveLocationMessage()
		return formatLocation(loc.GetDegreesLatitude(), loc.GetDegreesLongitude(), "", loc.GetCaption()), "location"

	case msg.GetContactMessage() != nil:
		return strings.TrimSpace(msg.GetContactMessage().GetDisplayName()), "contact"

	case msg.GetContactsArrayMessage() != nil:
		return strings.TrimSpace(msg.GetContactsArrayMessage().GetDisplayName()), "contact"

	case msg.GetPollCreationMessageV3() != nil:
		return pollText(msg.GetPollCreationMessageV3().GetName()), "poll"

	case msg.GetPollCreationMessageV2() != nil:
		return pollText(msg.GetPollCreationMessageV2().GetName()), "poll"

	case msg.GetPollCreationMessage() != nil:
		return pollText(msg.GetPollCreationMessage().GetName()), "poll"

	case msg.GetButtonsResponseMessage() != nil:
		return strings.TrimSpace(msg.GetButtonsResponseMessage().GetSelectedDisplayText()), ""

	case msg.GetTemplateButtonReplyMessage() != nil:
		return strings.TrimSpace(msg.GetTemplateButtonReplyMessage().GetSelectedDisplayText()), ""

	case msg.GetListResponseMessage() != nil:
		return strings.TrimSpace(msg.GetListResponseMessage().GetTitle()), ""
	}

	// Reactions, protocol messages and everything else are skipped.
	return "", ""
}

// formatLocation renders coordinates with an optional label.
func formatLocation(lat, lng float64, name, address string) string {
	coords := fmt.Sprintf("%.6f, %.6f", lat, lng)
	parts := make([]string, 0, 3)
	if n := strings.TrimSpace(name); n != "" {
		parts = append(parts, n)
	}
	if a := strings.TrimSpace(address); a != "" && a != strings.TrimSpace(name) {
		parts = append(parts, a)
	}
	parts = append(parts, coords)
	return "[lokasi] " + strings.Join(parts, " — ")
}

// pollText labels a poll with its question.
func pollText(name string) string {
	name = strings.TrimSpace(name)
	if name == "" {
		return "[polling]"
	}
	return "[polling] " + name
}

// editTarget pulls the id of the message being edited and its replacement
// content out of an inbound edit. whatsmeow's UnwrapRaw already peels the
// EditedMessage wrapper off evt.Message, but the contract for this feature
// reads the untouched evt.RawMessage, so both shapes are accepted and the
// handler keeps working whichever one the library hands over.
func editTarget(e *events.Message) (string, *waE2E.Message) {
	if e == nil {
		return "", nil
	}
	pm := e.RawMessage.GetEditedMessage().GetMessage().GetProtocolMessage()
	if pm == nil {
		pm = e.Message.GetProtocolMessage()
	}
	if pm == nil {
		return "", nil
	}
	return pm.GetKey().GetID(), pm.GetEditedMessage()
}

// onMessageEdit applies an edit that arrived from WhatsApp: the original row
// is rewritten in place, the dashboard is refreshed, and the bot hook is
// deliberately not called because the conversation did not actually advance.
func (m *Manager) onMessageEdit(deviceID string, e *events.Message) {
	targetID, newContent := editTarget(e)
	if targetID == "" || newContent == nil {
		return
	}
	body, _ := extractText(newContent)
	if strings.TrimSpace(body) == "" {
		return // revoke or an edit we cannot render; leave the stored text alone
	}

	ctx, cancel := context.WithTimeout(context.Background(), dbTimeout)
	defer cancel()

	editedAt := e.Info.Timestamp
	if editedAt.IsZero() {
		editedAt = time.Now()
	}
	if err := m.db.UpdateMessageBodyByWAID(ctx, deviceID, targetID, body, editedAt); err != nil {
		if errors.Is(err, store.ErrNotFound) {
			m.log.Debug("edit for an unknown message", "device", deviceID, "wa_id", targetID)
			return
		}
		m.log.Error("apply inbound edit", "device", deviceID, "wa_id", targetID, "err", err)
		return
	}
	m.broadcastMessage(ctx, deviceID, targetID)
}

// extractMeta collects the structured extras the dashboard renders alongside
// the text of a message: the coordinates of a location and the forwarding
// markers from ContextInfo. It returns nil when there is nothing to store, so
// the meta column stays empty for an ordinary message.
func extractMeta(msg *waE2E.Message) map[string]any {
	msg = unwrapMessage(msg)
	if msg == nil {
		return nil
	}
	meta := map[string]any{}

	switch {
	case msg.GetLocationMessage() != nil:
		loc := msg.GetLocationMessage()
		for k, v := range locationMeta(Location{
			Latitude:  loc.GetDegreesLatitude(),
			Longitude: loc.GetDegreesLongitude(),
			Name:      loc.GetName(),
			Address:   loc.GetAddress(),
			URL:       loc.GetURL(),
			Live:      loc.GetIsLive(),
			Accuracy:  int(loc.GetAccuracyInMeters()),
		}) {
			meta[k] = v
		}

	case msg.GetLiveLocationMessage() != nil:
		loc := msg.GetLiveLocationMessage()
		// A live location has no name or address, only a caption, which the
		// dashboard shows in the same slot as the address.
		for k, v := range locationMeta(Location{
			Latitude:  loc.GetDegreesLatitude(),
			Longitude: loc.GetDegreesLongitude(),
			Address:   loc.GetCaption(),
			Live:      true,
			Accuracy:  int(loc.GetAccuracyInMeters()),
		}) {
			meta[k] = v
		}
	}

	if ci := messageContextInfo(msg); ci != nil && ci.GetIsForwarded() {
		meta[metaKeyForwarded] = true
		if score := ci.GetForwardingScore(); score > 0 {
			meta[metaKeyForwardScore] = int(score)
		}
	}

	if len(meta) == 0 {
		return nil
	}
	return meta
}

// messageContextInfo digs the ContextInfo out of whichever payload a message
// turned out to be. Each content type carries its own copy; there is no
// accessor on waE2E.Message itself.
func messageContextInfo(msg *waE2E.Message) *waE2E.ContextInfo {
	switch {
	case msg.GetExtendedTextMessage() != nil:
		return msg.GetExtendedTextMessage().GetContextInfo()
	case msg.GetImageMessage() != nil:
		return msg.GetImageMessage().GetContextInfo()
	case msg.GetVideoMessage() != nil:
		return msg.GetVideoMessage().GetContextInfo()
	case msg.GetDocumentMessage() != nil:
		return msg.GetDocumentMessage().GetContextInfo()
	case msg.GetAudioMessage() != nil:
		return msg.GetAudioMessage().GetContextInfo()
	case msg.GetStickerMessage() != nil:
		return msg.GetStickerMessage().GetContextInfo()
	case msg.GetLocationMessage() != nil:
		return msg.GetLocationMessage().GetContextInfo()
	case msg.GetLiveLocationMessage() != nil:
		return msg.GetLiveLocationMessage().GetContextInfo()
	case msg.GetContactMessage() != nil:
		return msg.GetContactMessage().GetContextInfo()
	case msg.GetContactsArrayMessage() != nil:
		return msg.GetContactsArrayMessage().GetContextInfo()
	}
	return nil
}
