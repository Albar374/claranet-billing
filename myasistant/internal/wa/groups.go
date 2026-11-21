package wa

import (
	"context"
	"fmt"
	"strings"
	"time"

	"go.mau.fi/whatsmeow/types"
)

// groupCacheTTL is how long a fetched group subject stays fresh.
const groupCacheTTL = 10 * time.Minute

type groupCacheEntry struct {
	subject string
	at      time.Time
}

// Group is a WhatsApp group the device belongs to.
type Group struct {
	JID          string `json:"jid"`
	Name         string `json:"name"`
	Participants int    `json:"participants"`
	IsAdmin      bool   `json:"is_admin"`
}

// Contact is an address book entry known to the device.
type Contact struct {
	JID   string `json:"jid"`
	Name  string `json:"name"`
	Phone string `json:"phone"`
}

// Groups lists the groups the device has joined.
func (m *Manager) Groups(ctx context.Context, deviceID string) ([]Group, error) {
	cli, err := m.liveClient(deviceID)
	if err != nil {
		return nil, err
	}
	infos, err := cli.GetJoinedGroups(ctx)
	if err != nil {
		return nil, fmt.Errorf("ambil daftar grup: %w", err)
	}
	var self, selfLID types.JID
	if cli.Store != nil {
		if cli.Store.ID != nil {
			self = cli.Store.ID.ToNonAD()
		}
		selfLID = cli.Store.LID.ToNonAD()
	}

	out := make([]Group, 0, len(infos))
	for _, gi := range infos {
		if gi == nil {
			continue
		}
		name := strings.TrimSpace(gi.Name)
		m.cacheGroupSubject(deviceID, gi.JID, name)
		count := gi.ParticipantCount
		if count == 0 {
			count = len(gi.Participants)
		}
		out = append(out, Group{
			JID:          gi.JID.String(),
			Name:         name,
			Participants: count,
			IsAdmin:      isSelfAdmin(gi.Participants, self, selfLID),
		})
	}
	return out, nil
}

// isSelfAdmin reports whether our own account is an admin of the group.
func isSelfAdmin(participants []types.GroupParticipant, self, selfLID types.JID) bool {
	for _, p := range participants {
		if !p.IsAdmin && !p.IsSuperAdmin {
			continue
		}
		for _, candidate := range []types.JID{p.JID.ToNonAD(), p.PhoneNumber.ToNonAD(), p.LID.ToNonAD()} {
			if candidate.IsEmpty() {
				continue
			}
			if (!self.IsEmpty() && candidate == self) || (!selfLID.IsEmpty() && candidate == selfLID) {
				return true
			}
		}
	}
	return false
}

// Contacts lists the address book stored for the device.
func (m *Manager) Contacts(ctx context.Context, deviceID string) ([]Contact, error) {
	cli, err := m.liveClient(deviceID)
	if err != nil {
		return nil, err
	}
	if cli.Store == nil || cli.Store.Contacts == nil {
		return nil, fmt.Errorf("%s: %w", deviceID, ErrNotConnected)
	}
	all, err := cli.Store.Contacts.GetAllContacts(ctx)
	if err != nil {
		return nil, fmt.Errorf("ambil daftar kontak: %w", err)
	}
	out := make([]Contact, 0, len(all))
	for jid, info := range all {
		if jid.Server != types.DefaultUserServer && jid.Server != types.HiddenUserServer {
			continue
		}
		name := contactName(info)
		if name == "" {
			name = "+" + jid.User
		}
		phone := ""
		if jid.Server == types.DefaultUserServer {
			phone = jid.User
		}
		out = append(out, Contact{JID: jid.ToNonAD().String(), Name: name, Phone: phone})
	}
	return out, nil
}

// Sync imports joined groups and contacts into the local database so the
// dashboard can offer them as targets without a live connection.
func (m *Manager) Sync(ctx context.Context, deviceID string) (int, int, error) {
	groups, err := m.Groups(ctx, deviceID)
	if err != nil {
		return 0, 0, err
	}
	var nGroups int
	for _, g := range groups {
		if _, err := m.db.EnsureChat(ctx, deviceID, g.JID, g.Name, true); err != nil {
			m.log.Warn("sync group chat", "device", deviceID, "jid", g.JID, "err", err)
			continue
		}
		nGroups++
	}

	contacts, err := m.Contacts(ctx, deviceID)
	if err != nil {
		return nGroups, 0, err
	}
	var nContacts int
	for _, c := range contacts {
		if err := m.db.UpsertContact(ctx, deviceID, c.JID, c.Name, c.Name, c.Phone); err != nil {
			m.log.Warn("sync contact", "device", deviceID, "jid", c.JID, "err", err)
			continue
		}
		nContacts++
	}
	return nGroups, nContacts, nil
}

// chatName resolves the display name of a conversation. For groups it uses the
// cached subject; fetch allows a blocking GetGroupInfo call (only safe from the
// event path), otherwise the caller falls back to whatever is stored already.
func (m *Manager) chatName(ctx context.Context, deviceID string, jid types.JID, isGroup, fetch bool) string {
	if isGroup {
		if subject, ok := m.cachedGroupSubject(deviceID, jid); ok {
			return subject
		}
		if !fetch {
			return ""
		}
		return m.fetchGroupSubject(ctx, deviceID, jid)
	}
	if cli := m.client(deviceID); cli != nil && cli.Store != nil && cli.Store.Contacts != nil {
		if c, err := cli.Store.Contacts.GetContact(ctx, jid.ToNonAD()); err == nil && c.Found {
			if n := contactName(c); n != "" {
				return n
			}
		}
	}
	return ""
}

// knownChatName resolves a name without ever hitting the network.
func (m *Manager) knownChatName(ctx context.Context, deviceID string, jid types.JID) string {
	return m.chatName(ctx, deviceID, jid, jid.Server == types.GroupServer, false)
}

// fetchGroupSubject asks the server for a group subject and caches it.
func (m *Manager) fetchGroupSubject(ctx context.Context, deviceID string, jid types.JID) string {
	cli, err := m.liveClient(deviceID)
	if err != nil {
		return ""
	}
	info, err := cli.GetGroupInfo(ctx, jid)
	if err != nil || info == nil {
		if err != nil {
			m.log.Debug("group info lookup failed", "device", deviceID, "jid", jid, "err", err)
		}
		return ""
	}
	subject := strings.TrimSpace(info.Name)
	m.cacheGroupSubject(deviceID, jid, subject)
	return subject
}

func groupCacheKey(deviceID string, jid types.JID) string {
	return deviceID + "|" + jid.String()
}

// cachedGroupSubject returns a cached subject while it is still fresh.
func (m *Manager) cachedGroupSubject(deviceID string, jid types.JID) (string, bool) {
	m.groupMu.RLock()
	defer m.groupMu.RUnlock()
	e, ok := m.groupNames[groupCacheKey(deviceID, jid)]
	if !ok || e.subject == "" || time.Since(e.at) > groupCacheTTL {
		return "", false
	}
	return e.subject, true
}

// cacheGroupSubject remembers a group subject for groupCacheTTL.
func (m *Manager) cacheGroupSubject(deviceID string, jid types.JID, subject string) {
	if subject == "" {
		return
	}
	m.groupMu.Lock()
	m.groupNames[groupCacheKey(deviceID, jid)] = groupCacheEntry{subject: subject, at: time.Now()}
	m.groupMu.Unlock()
}

// dropGroupCache forgets every cached subject of a device.
func (m *Manager) dropGroupCache(deviceID string) {
	prefix := deviceID + "|"
	m.groupMu.Lock()
	for k := range m.groupNames {
		if strings.HasPrefix(k, prefix) {
			delete(m.groupNames, k)
		}
	}
	m.groupMu.Unlock()
}
