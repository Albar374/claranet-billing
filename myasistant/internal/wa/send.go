package wa

import (
	"context"
	"encoding/json"
	"errors"
	"fmt"
	"math"
	"regexp"
	"strings"
	"time"

	"go.mau.fi/whatsmeow"
	"go.mau.fi/whatsmeow/proto/waE2E"
	"go.mau.fi/whatsmeow/types"
	"google.golang.org/protobuf/proto"

	"github.com/ragil/myasistant/internal/realtime"
	"github.com/ragil/myasistant/internal/store"
)

// rawGroupID matches a bare group identifier such as "1203630001-1616161616".
var rawGroupID = regexp.MustCompile(`^\d{5,}-\d{5,}$`)

// allowedServers lists the JID servers the dashboard may address.
var allowedServers = map[string]bool{
	types.DefaultUserServer: true,
	types.GroupServer:       true,
	types.HiddenUserServer:  true,
	types.NewsletterServer:  true,
	types.BroadcastServer:   true,
}

// SendText sends a plain text message, stores it as an outgoing row and pushes
// it to the dashboard. source is one of the store.Source* constants.
func (m *Manager) SendText(ctx context.Context, deviceID, toJID, text, source string) (*store.Message, error) {
	cli, err := m.liveClient(deviceID)
	if err != nil {
		return nil, err
	}
	jid, err := m.ResolveJID(toJID)
	if err != nil {
		return nil, err
	}
	if strings.TrimSpace(text) == "" {
		return nil, errors.New("pesan kosong")
	}
	if source == "" {
		source = store.SourceManual
	}

	resp, err := cli.SendMessage(ctx, jid, &waE2E.Message{Conversation: proto.String(text)})
	if err != nil {
		return nil, fmt.Errorf("kirim pesan ke %s: %w", jid, err)
	}
	return m.storeOutgoing(ctx, deviceID, jid, resp.ID, resp.Timestamp, text, "", "", source, nil)
}

// storeOutgoing persists a message we have just handed to WhatsApp and pushes
// it to the dashboard. Every sender in this package goes through it so the
// stored row, the preview and the realtime events stay identical no matter
// whether the payload was text, a location or a forward.
func (m *Manager) storeOutgoing(ctx context.Context, deviceID string, jid types.JID, waID string, ts time.Time, body, mediaType, mediaPath, source string, meta map[string]any) (*store.Message, error) {
	isGroup := jid.Server == types.GroupServer
	chat, err := m.db.EnsureChat(ctx, deviceID, jid.String(), m.knownChatName(ctx, deviceID, jid), isGroup)
	if err != nil {
		return nil, fmt.Errorf("ensure chat %s: %w", jid, err)
	}
	if ts.IsZero() {
		ts = time.Now()
	}
	senderJID, senderName := m.identity(deviceID)
	msg := &store.Message{
		DeviceID:    deviceID,
		ChatID:      chat.ID,
		ChatJID:     chat.JID,
		WAMessageID: waID,
		SenderJID:   senderJID,
		SenderName:  senderName,
		FromMe:      true,
		Body:        body,
		MediaType:   mediaType,
		MediaPath:   mediaPath,
		Source:      source,
		Status:      "sent",
		Timestamp:   ts,
		Meta:        encodeMeta(meta),
	}
	if err := m.db.SaveMessage(ctx, msg); err != nil {
		return nil, fmt.Errorf("simpan pesan keluar: %w", err)
	}
	m.broadcast(realtime.EventMessage, messagePayload{Message: msg, ChatName: chat.Name})
	// Re-read the chat so the inbox reorders on the summary SaveMessage just wrote.
	if fresh, err := m.db.ChatByID(ctx, chat.ID); err == nil {
		m.broadcast(realtime.EventChat, fresh)
	}
	return msg, nil
}

// SendTyping toggles the "composing" indicator in a conversation.
func (m *Manager) SendTyping(ctx context.Context, deviceID, toJID string, typing bool) error {
	cli, err := m.liveClient(deviceID)
	if err != nil {
		return err
	}
	jid, err := m.ResolveJID(toJID)
	if err != nil {
		return err
	}
	state := types.ChatPresencePaused
	if typing {
		state = types.ChatPresenceComposing
	}
	if err := cli.SendChatPresence(ctx, jid, state, types.ChatPresenceMediaText); err != nil {
		return fmt.Errorf("kirim status mengetik ke %s: %w", jid, err)
	}
	return nil
}

// MarkRead acknowledges a message so the sender sees the blue ticks.
func (m *Manager) MarkRead(ctx context.Context, deviceID, chatJID, senderJID, msgID string) error {
	cli, err := m.liveClient(deviceID)
	if err != nil {
		return err
	}
	if strings.TrimSpace(msgID) == "" {
		return errors.New("id pesan kosong")
	}
	chat, err := m.ResolveJID(chatJID)
	if err != nil {
		return err
	}
	sender := chat
	if strings.TrimSpace(senderJID) != "" {
		sender, err = m.ResolveJID(senderJID)
		if err != nil {
			return err
		}
	}
	if err := cli.MarkRead(ctx, []types.MessageID{msgID}, time.Now(), chat, sender); err != nil {
		return fmt.Errorf("tandai dibaca %s: %w", msgID, err)
	}
	return nil
}

// ResolveJID normalises operator input into a WhatsApp JID. It accepts local
// Indonesian numbers (08xx), international numbers (62xx, +62 xxx), numbers
// written with spaces or dashes, a full user JID and a group JID.
func (m *Manager) ResolveJID(input string) (types.JID, error) {
	return resolveJID(input)
}

func resolveJID(input string) (types.JID, error) {
	raw := strings.TrimSpace(input)
	if raw == "" {
		return types.EmptyJID, errors.New("tujuan kosong")
	}

	if strings.Contains(raw, "@") {
		jid, err := types.ParseJID(raw)
		if err != nil {
			return types.EmptyJID, fmt.Errorf("jid tidak valid %q: %w", input, err)
		}
		if jid.Server == types.LegacyUserServer {
			jid.Server = types.DefaultUserServer
		}
		if jid.User == "" || !allowedServers[jid.Server] {
			return types.EmptyJID, fmt.Errorf("jid tidak valid %q", input)
		}
		return jid.ToNonAD(), nil
	}

	// A bare group id keeps its dash; phone numbers do not.
	compact := strings.Join(strings.Fields(raw), "")
	if rawGroupID.MatchString(compact) {
		return types.NewJID(compact, types.GroupServer), nil
	}

	digits := digitsOnly(raw)
	if digits == "" {
		return types.EmptyJID, fmt.Errorf("nomor tujuan tidak valid %q", input)
	}
	switch {
	case strings.HasPrefix(digits, "00"): // 0062… international prefix
		digits = strings.TrimPrefix(digits, "00")
	case strings.HasPrefix(digits, "0"): // 08… local Indonesian number
		digits = "62" + digits[1:]
	}
	if len(digits) < 8 || len(digits) > 15 {
		return types.EmptyJID, fmt.Errorf("panjang nomor tujuan tidak wajar %q", input)
	}
	return types.NewJID(digits, types.DefaultUserServer), nil
}

// digitsOnly strips every character that is not a decimal digit.
func digitsOnly(s string) string {
	var b strings.Builder
	for _, r := range s {
		if r >= '0' && r <= '9' {
			b.WriteRune(r)
		}
	}
	return b.String()
}

// Keys of the JSON object stored in store.Message.Meta. They are declared once
// here because both the outgoing path in this file and the inbound path in
// events.go write them, and the dashboard reads exactly these names: a typo in
// one of the two places would silently drop a location from the UI.
const (
	metaKeyLat          = "lat"           // float64, degrees
	metaKeyLon          = "lon"           // float64, degrees
	metaKeyName         = "name"          // string, location label
	metaKeyAddress      = "address"       // string, street address
	metaKeyMapURL       = "map_url"       // string, map link from the sender
	metaKeyLive         = "live"          // bool, live location
	metaKeyAccuracy     = "accuracy"      // int, metres
	metaKeyForwarded    = "forwarded"     // bool, the message was forwarded
	metaKeyForwardScore = "forward_score" // int, how often it was forwarded
	metaKeyForwardFrom  = "forward_from"  // string, name of the source chat
	metaKeyEdited       = "edited"        // bool, the message was edited
	metaKeyFile         = "file"          // object, the attachment: name, mime, size
)

// Location is a point sent or received over WhatsApp. The JSON tags match the
// keys stored in store.Message.Meta, so a Location can be marshalled straight
// into the meta column and read back from it.
type Location struct {
	Latitude  float64 `json:"lat"`
	Longitude float64 `json:"lon"`
	Name      string  `json:"name"`
	Address   string  `json:"address"`
	URL       string  `json:"map_url"`
	Live      bool    `json:"live"`
	Accuracy  int     `json:"accuracy"`
}

// validateCoordinates rejects a point WhatsApp would never accept. It runs
// before the send so the operator gets an Indonesian error instead of an
// opaque server rejection, and so a typo cannot be stored as a real place.
func validateCoordinates(lat, lon float64) error {
	if math.IsNaN(lat) || math.IsInf(lat, 0) || math.IsNaN(lon) || math.IsInf(lon, 0) {
		return errors.New("koordinat tidak valid")
	}
	if lat < -90 || lat > 90 {
		return fmt.Errorf("lintang %.6f di luar rentang -90 sampai 90", lat)
	}
	if lon < -180 || lon > 180 {
		return fmt.Errorf("bujur %.6f di luar rentang -180 sampai 180", lon)
	}
	return nil
}

// encodeMeta turns a meta map into the raw JSON stored on a message row. An
// empty map becomes nil so the column stays empty and the key disappears from
// the dashboard payload instead of being serialised as null.
func encodeMeta(meta map[string]any) json.RawMessage {
	if len(meta) == 0 {
		return nil
	}
	raw, err := json.Marshal(meta)
	if err != nil {
		return nil
	}
	return json.RawMessage(raw)
}

// decodeMeta reads a stored meta object back. It never returns nil and never
// fails: a row written by an older build, or a column someone edited by hand,
// must not be able to break a forward.
func decodeMeta(raw json.RawMessage) map[string]any {
	out := map[string]any{}
	if len(raw) == 0 {
		return out
	}
	if err := json.Unmarshal(raw, &out); err != nil {
		return map[string]any{}
	}
	return out
}

// locationMeta builds the meta object of a location message. Empty labels are
// left out entirely so the dashboard can test for presence instead of for the
// empty string.
func locationMeta(loc Location) map[string]any {
	meta := map[string]any{
		metaKeyLat: loc.Latitude,
		metaKeyLon: loc.Longitude,
	}
	if n := strings.TrimSpace(loc.Name); n != "" {
		meta[metaKeyName] = n
	}
	if a := strings.TrimSpace(loc.Address); a != "" {
		meta[metaKeyAddress] = a
	}
	if u := strings.TrimSpace(loc.URL); u != "" {
		meta[metaKeyMapURL] = u
	}
	if loc.Live {
		meta[metaKeyLive] = true
	}
	if loc.Accuracy > 0 {
		meta[metaKeyAccuracy] = loc.Accuracy
	}
	return meta
}

// metaLocation reads a Location back out of a stored meta object. ok is false
// when the object has no usable coordinates, which is how a forward discovers
// that a row marked as a location lost its meta somewhere along the way.
func metaLocation(meta map[string]any) (Location, bool) {
	lat, okLat := metaFloat(meta, metaKeyLat)
	lon, okLon := metaFloat(meta, metaKeyLon)
	if !okLat || !okLon {
		return Location{}, false
	}
	if err := validateCoordinates(lat, lon); err != nil {
		return Location{}, false
	}
	accuracy, _ := metaFloat(meta, metaKeyAccuracy)
	return Location{
		Latitude:  lat,
		Longitude: lon,
		Name:      metaString(meta, metaKeyName),
		Address:   metaString(meta, metaKeyAddress),
		URL:       metaString(meta, metaKeyMapURL),
		Live:      metaBool(meta, metaKeyLive),
		Accuracy:  int(accuracy),
	}, true
}

// metaFloat reads a number out of a meta object. JSON round-trips every number
// as a float64, but a map built in this process still holds the original Go
// type, so both have to be accepted.
func metaFloat(meta map[string]any, key string) (float64, bool) {
	switch v := meta[key].(type) {
	case float64:
		return v, true
	case float32:
		return float64(v), true
	case int:
		return float64(v), true
	case int64:
		return float64(v), true
	case json.Number:
		f, err := v.Float64()
		return f, err == nil
	}
	return 0, false
}

// metaString reads a text value out of a meta object, empty when absent.
func metaString(meta map[string]any, key string) string {
	s, _ := meta[key].(string)
	return strings.TrimSpace(s)
}

// metaBool reads a flag out of a meta object, false when absent.
func metaBool(meta map[string]any, key string) bool {
	b, _ := meta[key].(bool)
	return b
}

// SendLocation shares a point on the map, stores it as an outgoing row with
// media type "location" and pushes it to the dashboard just like SendText.
// source is one of the store.Source* constants.
func (m *Manager) SendLocation(ctx context.Context, deviceID, toJID string, loc Location, source string) (*store.Message, error) {
	cli, err := m.liveClient(deviceID)
	if err != nil {
		return nil, err
	}
	jid, err := m.ResolveJID(toJID)
	if err != nil {
		return nil, err
	}
	if err := validateCoordinates(loc.Latitude, loc.Longitude); err != nil {
		return nil, err
	}
	if source == "" {
		source = store.SourceManual
	}

	resp, err := cli.SendMessage(ctx, jid, &waE2E.Message{LocationMessage: locationProto(loc, nil)})
	if err != nil {
		return nil, fmt.Errorf("kirim lokasi ke %s: %w", jid, err)
	}
	body := formatLocation(loc.Latitude, loc.Longitude, loc.Name, loc.Address)
	return m.storeOutgoing(ctx, deviceID, jid, resp.ID, resp.Timestamp, body, "location", "", source, locationMeta(loc))
}

// locationProto renders a Location as the protobuf WhatsApp expects. Optional
// fields stay unset when empty so the receiving client falls back to its own
// rendering instead of showing a blank label.
func locationProto(loc Location, ctxInfo *waE2E.ContextInfo) *waE2E.LocationMessage {
	out := &waE2E.LocationMessage{
		DegreesLatitude:  proto.Float64(loc.Latitude),
		DegreesLongitude: proto.Float64(loc.Longitude),
		ContextInfo:      ctxInfo,
	}
	if n := strings.TrimSpace(loc.Name); n != "" {
		out.Name = proto.String(n)
	}
	if a := strings.TrimSpace(loc.Address); a != "" {
		out.Address = proto.String(a)
	}
	if u := strings.TrimSpace(loc.URL); u != "" {
		out.URL = proto.String(u)
	}
	if loc.Live {
		out.IsLive = proto.Bool(true)
	}
	if loc.Accuracy > 0 {
		out.AccuracyInMeters = proto.Uint32(uint32(loc.Accuracy))
	}
	return out
}

// Attachment is one file on its way to WhatsApp. Name is the filename the
// recipient sees for a document, MIME the content type the caller believes it
// has and Data the raw bytes. Nothing in it is trusted: the bytes decide the
// real type and the stored filename is generated, never taken from Name.
type Attachment struct {
	Name string
	MIME string
	Data []byte
}

// prepare validates a file and reduces it to the meta object stored on the
// message row. It runs before any connection or upload so an operator who
// picked a 90 MB video is told exactly that, instead of being blamed on a
// phone that happens to be offline.
func (a Attachment) prepare() (fileMeta, error) {
	if len(a.Data) == 0 {
		return fileMeta{}, errors.New("berkas kosong")
	}
	if len(a.Data) > MaxMediaBytes {
		return fileMeta{}, fmt.Errorf("ukuran berkas %d MB melebihi batas %d MB",
			len(a.Data)/(1<<20), MaxMediaBytes/(1<<20))
	}
	name := safeDisplayName(a.Name)
	return fileMeta{
		Name: name,
		MIME: SniffMIME(name, a.MIME, a.Data),
		Size: int64(len(a.Data)),
	}, nil
}

// SendImage sends a picture with an optional caption, stores it as an outgoing
// row with media type "image" and pushes it to the dashboard just like
// SendText. Only the formats WhatsApp renders everywhere are accepted; the
// caller is expected to route everything else to SendDocument. source is one
// of the store.Source* constants.
func (m *Manager) SendImage(ctx context.Context, deviceID, toJID string, file Attachment, caption, source string) (*store.Message, error) {
	jid, err := m.ResolveJID(toJID)
	if err != nil {
		return nil, err
	}
	info, err := file.prepare()
	if err != nil {
		return nil, err
	}
	if !IsImageMIME(info.MIME) {
		return nil, fmt.Errorf("format %s tidak bisa dikirim sebagai gambar, kirim sebagai dokumen", info.MIME)
	}
	caption = strings.TrimSpace(caption)
	if source == "" {
		source = store.SourceManual
	}
	cli, err := m.liveClient(deviceID)
	if err != nil {
		return nil, err
	}

	up, err := cli.Upload(ctx, file.Data, whatsmeow.MediaImage)
	if err != nil {
		return nil, fmt.Errorf("unggah gambar untuk %s: %w", jid, err)
	}
	payload := &waE2E.ImageMessage{
		Mimetype:      proto.String(info.MIME),
		URL:           proto.String(up.URL),
		DirectPath:    proto.String(up.DirectPath),
		MediaKey:      up.MediaKey,
		FileEncSHA256: up.FileEncSHA256,
		FileSHA256:    up.FileSHA256,
		FileLength:    proto.Uint64(up.FileLength),
	}
	if caption != "" {
		payload.Caption = proto.String(caption)
	}
	resp, err := cli.SendMessage(ctx, jid, &waE2E.Message{ImageMessage: payload})
	if err != nil {
		return nil, fmt.Errorf("kirim gambar ke %s: %w", jid, err)
	}
	stored := m.keepOutgoingFile(file, &info, "image")
	return m.storeOutgoing(ctx, deviceID, jid, resp.ID, resp.Timestamp, caption, "image", stored, source,
		map[string]any{metaKeyFile: info})
}

// SendDocument sends a file as an attachment WhatsApp lists by name, stores it
// as an outgoing row with media type "document" and pushes it to the dashboard
// just like SendText. Anything that is not a picture WhatsApp renders reliably
// belongs here, including video and audio, because a document always arrives.
// source is one of the store.Source* constants.
func (m *Manager) SendDocument(ctx context.Context, deviceID, toJID string, file Attachment, caption, source string) (*store.Message, error) {
	jid, err := m.ResolveJID(toJID)
	if err != nil {
		return nil, err
	}
	info, err := file.prepare()
	if err != nil {
		return nil, err
	}
	// WhatsApp shows the filename as the body of the bubble, so an empty one
	// would arrive as a nameless attachment nobody dares to open.
	if info.Name == "" {
		info.Name = "lampiran" + mediaExt(info.MIME, "", "document")
	}
	caption = strings.TrimSpace(caption)
	if source == "" {
		source = store.SourceManual
	}
	cli, err := m.liveClient(deviceID)
	if err != nil {
		return nil, err
	}

	up, err := cli.Upload(ctx, file.Data, whatsmeow.MediaDocument)
	if err != nil {
		return nil, fmt.Errorf("unggah dokumen untuk %s: %w", jid, err)
	}
	payload := &waE2E.DocumentMessage{
		FileName:      proto.String(info.Name),
		Mimetype:      proto.String(info.MIME),
		URL:           proto.String(up.URL),
		DirectPath:    proto.String(up.DirectPath),
		MediaKey:      up.MediaKey,
		FileEncSHA256: up.FileEncSHA256,
		FileSHA256:    up.FileSHA256,
		FileLength:    proto.Uint64(up.FileLength),
	}
	if caption != "" {
		payload.Caption = proto.String(caption)
	}
	resp, err := cli.SendMessage(ctx, jid, &waE2E.Message{DocumentMessage: payload})
	if err != nil {
		return nil, fmt.Errorf("kirim dokumen ke %s: %w", jid, err)
	}
	// The stored body matches what extractText builds for an inbound document,
	// so both sides of the transcript read the same way.
	body := info.Name
	if caption != "" {
		body += "\n" + caption
	}
	stored := m.keepOutgoingFile(file, &info, "document")
	return m.storeOutgoing(ctx, deviceID, jid, resp.ID, resp.Timestamp, body, "document", stored, source,
		map[string]any{metaKeyFile: info})
}

// isSameChat reports whether a forward target is the very conversation the
// source message already lives in. The same number reached through a different
// device is a different thread, so the device has to match as well.
func isSameChat(srcDeviceID, srcChatJID, deviceID string, target types.JID) bool {
	if !strings.EqualFold(strings.TrimSpace(srcDeviceID), strings.TrimSpace(deviceID)) {
		return false
	}
	if jid, err := resolveJID(srcChatJID); err == nil {
		return jid.String() == target.String()
	}
	return strings.EqualFold(strings.TrimSpace(srcChatJID), target.String())
}

// buildForward reassembles the payload of a forwarded message from its stored
// row. The original protobuf is never kept, so a text row becomes text again
// and a location row is rebuilt from its meta; media cannot be rebuilt at all
// because this application does not download it. It returns the payload to
// send together with the meta object of the new row.
func buildForward(src *store.Message, fromName string) (*waE2E.Message, map[string]any, error) {
	if src == nil {
		return nil, nil, errors.New("pesan sumber tidak ditemukan")
	}
	srcMeta := decodeMeta(src.Meta)
	score, _ := metaFloat(srcMeta, metaKeyForwardScore)
	newScore := int(score) + 1
	ctxInfo := &waE2E.ContextInfo{
		IsForwarded:     proto.Bool(true),
		ForwardingScore: proto.Uint32(uint32(newScore)),
	}

	meta := map[string]any{
		metaKeyForwarded:    true,
		metaKeyForwardScore: newScore,
	}
	if n := strings.TrimSpace(fromName); n != "" {
		meta[metaKeyForwardFrom] = n
	}

	if src.MediaType == "location" {
		loc, ok := metaLocation(srcMeta)
		if !ok {
			return nil, nil, errors.New("koordinat pesan lokasi tidak tersimpan, tidak bisa diteruskan")
		}
		for k, v := range locationMeta(loc) {
			meta[k] = v
		}
		return &waE2E.Message{LocationMessage: locationProto(loc, ctxInfo)}, meta, nil
	}
	if src.MediaType != "" {
		return nil, nil, fmt.Errorf("pesan %s belum bisa diteruskan karena isinya tidak diunduh ke server", src.MediaType)
	}
	text := strings.TrimSpace(src.Body)
	if text == "" {
		return nil, nil, errors.New("pesan kosong tidak bisa diteruskan")
	}
	return &waE2E.Message{ExtendedTextMessage: &waE2E.ExtendedTextMessage{
		Text:        proto.String(text),
		ContextInfo: ctxInfo,
	}}, meta, nil
}

// ForwardMessage re-sends a stored message into another conversation. The
// payload is rebuilt from the database row rather than copied from the
// original protobuf, so only text and locations can travel; media is refused
// because this application never downloads it. source is one of the
// store.Source* constants.
func (m *Manager) ForwardMessage(ctx context.Context, deviceID string, src *store.Message, toJID, source string) (*store.Message, error) {
	if src == nil {
		return nil, errors.New("pesan sumber tidak ditemukan")
	}
	jid, err := m.ResolveJID(toJID)
	if err != nil {
		return nil, err
	}
	// Without this guard a forward back into the source chat would show up as
	// a new message there, ready to be forwarded again.
	if isSameChat(src.DeviceID, src.ChatJID, deviceID, jid) {
		return nil, errors.New("pesan tidak bisa diteruskan ke chat asalnya sendiri")
	}
	if source == "" {
		source = store.SourceManual
	}

	fromName := strings.TrimSpace(src.ChatJID)
	if chat, err := m.db.ChatByID(ctx, src.ChatID); err == nil && strings.TrimSpace(chat.Name) != "" {
		fromName = strings.TrimSpace(chat.Name)
	}
	// Content and destination are judged before the connection, so an operator
	// forwarding to the wrong place is told exactly that instead of being
	// blamed on a phone that happens to be offline.
	payload, meta, err := buildForward(src, fromName)
	if err != nil {
		return nil, err
	}
	cli, err := m.liveClient(deviceID)
	if err != nil {
		return nil, err
	}

	resp, err := cli.SendMessage(ctx, jid, payload)
	if err != nil {
		return nil, fmt.Errorf("teruskan pesan ke %s: %w", jid, err)
	}
	return m.storeOutgoing(ctx, deviceID, jid, resp.ID, resp.Timestamp, src.Body, src.MediaType, "", source, meta)
}

// EditMessage replaces the text of a message we sent earlier. WhatsApp answers
// the edit with a brand new message id, so the stored row keeps its original
// wa_message_id and is updated in place; the dashboard is then refreshed with
// the row as it now reads.
func (m *Manager) EditMessage(ctx context.Context, deviceID, chatJID, waMessageID, newText string) error {
	cli, err := m.liveClient(deviceID)
	if err != nil {
		return err
	}
	jid, err := m.ResolveJID(chatJID)
	if err != nil {
		return err
	}
	if strings.TrimSpace(waMessageID) == "" {
		return errors.New("id pesan kosong")
	}
	text := strings.TrimSpace(newText)
	if text == "" {
		return errors.New("teks pengganti kosong")
	}

	edit := cli.BuildEdit(jid, waMessageID, &waE2E.Message{Conversation: proto.String(text)})
	resp, err := cli.SendMessage(ctx, jid, edit)
	if err != nil {
		return fmt.Errorf("sunting pesan %s: %w", waMessageID, err)
	}
	editedAt := resp.Timestamp
	if editedAt.IsZero() {
		editedAt = time.Now()
	}
	if err := m.db.UpdateMessageBodyByWAID(ctx, deviceID, waMessageID, text, editedAt); err != nil {
		return fmt.Errorf("simpan hasil suntingan: %w", err)
	}
	m.broadcastMessage(ctx, deviceID, waMessageID)
	return nil
}

// broadcastMessage re-reads a stored message and pushes it to the dashboard.
// An edit does not create a row, so this is the only way the open chat window
// learns that an existing bubble changed.
func (m *Manager) broadcastMessage(ctx context.Context, deviceID, waMessageID string) {
	msg, err := m.db.MessageByWAID(ctx, deviceID, waMessageID)
	if err != nil {
		m.log.Warn("reload edited message", "device", deviceID, "wa_id", waMessageID, "err", err)
		return
	}
	chatName := ""
	if chat, err := m.db.ChatByID(ctx, msg.ChatID); err == nil {
		chatName = chat.Name
		m.broadcast(realtime.EventChat, chat)
	}
	m.broadcast(realtime.EventMessage, messagePayload{Message: msg, ChatName: chatName})
}
