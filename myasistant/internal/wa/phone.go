package wa

import (
	"context"
	"strings"

	"go.mau.fi/whatsmeow/types"
)

// PhoneForJID returns the telephone number behind a chat address.
//
// WhatsApp increasingly addresses people by a "hidden" identity — a JID on the
// `lid` server whose user part is a fifteen-digit number that is *not* a phone
// number. Anything that needs to recognise a customer (the billing gateway,
// above all) must have the real number, and the only way to get it is the
// mapping whatsmeow records when it sees both addresses for the same person.
//
// An empty result means "this chat cannot be tied to a telephone number right
// now", which callers must treat as unknown rather than guessing.
func (m *Manager) PhoneForJID(ctx context.Context, deviceID, jid string) string {
	raw := strings.TrimSpace(jid)
	if raw == "" {
		return ""
	}
	parsed, err := types.ParseJID(raw)
	if err != nil {
		return ""
	}
	switch parsed.Server {
	case types.DefaultUserServer:
		return parsed.User
	case types.HiddenUserServer:
		// fall through to the mapping lookup below
	default:
		// Groups, broadcasts and newsletters have no single owner.
		return ""
	}

	cli := m.client(deviceID)
	if cli == nil || cli.Store == nil {
		return ""
	}
	alt, err := cli.Store.GetAltJID(ctx, parsed.ToNonAD())
	if err != nil {
		m.log.Warn("wa: gagal memetakan alamat tersembunyi ke nomor telepon",
			"device", deviceID, "jid", raw, "err", err)
		return ""
	}
	if alt.IsEmpty() || alt.Server != types.DefaultUserServer {
		return ""
	}
	return alt.User
}
