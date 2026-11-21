package bot

import (
	"context"
	"encoding/json"
	"errors"
	"fmt"
	"strings"
	"time"

	"github.com/ragil/myasistant/internal/billing"
	"github.com/ragil/myasistant/internal/realtime"
	"github.com/ragil/myasistant/internal/store"
)

// Area maintenance. An operator declares that an area is being repaired; a
// customer in that area who writes in with a problem is told so inside the
// bot's reply, and remembered. When the operator closes the repair, exactly
// those customers are told to try again.
const (
	// maintenanceSendDelay paces the closing messages, for the same reason the
	// scheduler paces a broadcast: fifty messages in one second look like spam.
	maintenanceSendDelay   = 2 * time.Second
	maintenanceSendTimeout = 20 * time.Second

	// maintenanceRecheckWindow bounds how long after a repair is closed the
	// recheck keeps trying to reach customers who were still offline at close
	// time. After this, a customer who never came back online stops being
	// retried — the repair is long over and a late "sudah selesai" would only
	// confuse. The periodic sweep (scheduler) drives the retries inside it.
	maintenanceRecheckWindow = 24 * time.Hour

	// EventMaintenance is the realtime event the dashboard listens for.
	EventMaintenance = "maintenance"

	// DefaultCloseMessage is offered in the close dialog; {{nama}}, {{area}}
	// and {{judul}} are filled per customer.
	DefaultCloseMessage = "Halo {{nama}}, perbaikan jaringan di area {{area}} sudah selesai. " +
		"Silakan coba kembali koneksi Anda, bila perlu matikan dan nyalakan lagi modem sekitar 1 menit. " +
		"Kalau masih ada kendala, balas chat ini ya. Terima kasih atas kesabarannya."
)

// customerPlaces is where this customer is served from: the zone, ODP and
// OLT names billing returned (exact-match targets), and every free-text
// string -- address, the same names, what the follow-up analysis read off
// the tools -- for keyword matching.
type customerPlaces struct {
	zones, odps, olts []string
	texts             []string
}

func (p *customerPlaces) add(dst *[]string, v string) {
	if v = strings.TrimSpace(v); v != "" {
		*dst = append(*dst, v)
		p.texts = append(p.texts, v)
	}
}

func (p *customerPlaces) empty() bool { return len(p.texts) == 0 }

// customerPlaces collects the places from billing's answer, from the stored
// link (same shape, older), and from the chat's open follow-up row.
func (e *Engine) customerPlaces(ctx context.Context, dev *store.Device, chat *store.Chat, cust *billing.Lookup) customerPlaces {
	var p customerPlaces
	addCustomer := func(c *billing.Customer) {
		p.add(&p.zones, c.Zone)
		p.add(&p.odps, c.ODP)
		p.add(&p.olts, c.OLT)
		if a := strings.TrimSpace(c.Address); a != "" {
			p.texts = append(p.texts, a)
		}
	}
	if cust != nil {
		for i := range cust.Customers {
			addCustomer(&cust.Customers[i])
		}
	}
	if e.db != nil {
		phone := ""
		if dev != nil {
			phone = e.phoneOf(ctx, waChat{deviceID: dev.ID, jid: chat.JID, chatID: chat.ID})
		}
		if phone != "" && cust == nil {
			if link, err := e.db.CustomerLinkByPhone(ctx, phone); err == nil && link != nil {
				var l billing.Lookup
				if json.Unmarshal([]byte(link.Payload), &l) == nil {
					for i := range l.Customers {
						addCustomer(&l.Customers[i])
					}
				}
			}
		}
		if row, err := e.db.OpenFollowupForChat(ctx, chat.ID); err == nil && row != nil {
			if a := strings.TrimSpace(row.Area); a != "" {
				p.texts = append(p.texts, a)
			}
			if a := strings.TrimSpace(row.Address); a != "" {
				p.texts = append(p.texts, a)
			}
		}
	}
	return p
}

// matchMaintenance returns the first active maintenance the customer falls
// under and the area entry that matched (its display name). A prefixed entry
// must equal the customer's zone/ODP/OLT name; a bare keyword may appear
// anywhere in the customer's place strings.
func matchMaintenance(list []*store.Maintenance, places customerPlaces) (*store.Maintenance, string) {
	if len(list) == 0 || places.empty() {
		return nil, ""
	}
	lower := func(in []string) []string {
		out := make([]string, len(in))
		for i, v := range in {
			out[i] = strings.ToLower(strings.TrimSpace(v))
		}
		return out
	}
	zones, odps, olts, texts := lower(places.zones), lower(places.odps), lower(places.olts), lower(places.texts)
	has := func(list []string, want string) bool {
		for _, v := range list {
			if v == want {
				return true
			}
		}
		return false
	}
	for _, m := range list {
		if m.Status != store.MaintenanceActive {
			continue
		}
		for _, ref := range m.Areas {
			kind, name := store.ParseAreaRef(ref)
			k := strings.ToLower(name)
			if k == "" {
				continue
			}
			switch kind {
			case store.AreaKindZone:
				if has(zones, k) {
					return m, name
				}
			case store.AreaKindODP:
				if has(odps, k) {
					return m, name
				}
			case store.AreaKindOLT:
				if has(olts, k) {
					return m, name
				}
			default:
				for _, t := range texts {
					if strings.Contains(t, k) {
						return m, name
					}
				}
			}
		}
	}
	return nil, ""
}

// maintenanceSchedule says, in the customer's words, when the repair runs.
func maintenanceSchedule(m *store.Maintenance, loc *time.Location) string {
	if !m.TimeKnown || (m.StartsAt == nil && m.EndsAt == nil) {
		return "Perkiraan waktu selesai belum dapat kami sampaikan."
	}
	f := func(t *time.Time) string { return t.In(loc).Format("02 Jan 2006 pukul 15:04") }
	switch {
	case m.StartsAt != nil && m.EndsAt != nil:
		return "Pengerjaan berlangsung dari " + f(m.StartsAt) + " sampai perkiraan selesai " + f(m.EndsAt) + "."
	case m.EndsAt != nil:
		return "Perkiraan selesai " + f(m.EndsAt) + "."
	default:
		return "Pengerjaan dimulai " + f(m.StartsAt) + "; perkiraan selesai belum dapat kami sampaikan."
	}
}

// maintenanceBlock is the prompt the model gets when the customer is inside a
// repair area. It is an instruction, not a canned reply, so the bot can still
// answer what was actually asked and keep its own tone.
func maintenanceBlock(m *store.Maintenance, area string, loc *time.Location) string {
	var sb strings.Builder
	sb.WriteString("INFORMASI GANGGUAN/PERBAIKAN MASSAL (WAJIB DISAMPAIKAN)\n")
	sb.WriteString("Pelanggan ini berada di area \"" + area + "\" yang sedang dalam perbaikan massal: " + m.Title + ".\n")
	if d := strings.TrimSpace(m.Description); d != "" {
		sb.WriteString("Keterangan: " + d + "\n")
	}
	sb.WriteString(maintenanceSchedule(m, loc) + "\n")
	if n := strings.TrimSpace(m.Notice); n != "" {
		sb.WriteString("Catatan tambahan untuk pelanggan: " + n + "\n")
	}
	sb.WriteString("Aturan: sampaikan dengan empati bahwa kendala yang dialami kemungkinan besar disebabkan perbaikan massal ini, " +
		"sebutkan jadwal persis seperti di atas (jangan mengarang jam), minta pelanggan menunggu, " +
		"dan janjikan bahwa kami akan menginformasikan kembali lewat chat ini begitu perbaikan selesai. " +
		"Jangan menyuruh pelanggan membuat laporan baru, jangan meminta restart modem berulang kali, " +
		"dan jangan membuka tiket gangguan untuk kendala yang sesuai dengan perbaikan ini.")
	return sb.String()
}

// maintenanceNotice decides whether this turn gets the maintenance block and
// records the chat in the repair's audience. Only a complaint-shaped message
// counts, or a chat that is already in the audience and writes again: a
// customer asking about their bill in a repair area is answered about the
// bill.
func (e *Engine) maintenanceNotice(ctx context.Context, dev *store.Device, chat *store.Chat, msg *store.Message, cust *billing.Lookup) string {
	if e.db == nil || chat == nil || chat.IsGroup || msg == nil {
		return ""
	}
	list, err := e.db.ActiveMaintenances(ctx)
	if err != nil || len(list) == 0 {
		return ""
	}
	places := e.customerPlaces(ctx, dev, chat, cust)
	m, area := matchMaintenance(list, places)
	if m == nil {
		return ""
	}
	if !complaintWords.MatchString(msg.Body) && !e.inAudience(ctx, m.ID, chat.ID) {
		return ""
	}
	hit := &store.MaintenanceHit{MaintenanceID: m.ID, ChatID: chat.ID, ChatJID: chat.JID, Area: area, CustomerName: chat.Name}
	if dev != nil {
		hit.DeviceID = dev.ID
		hit.Phone = e.phoneOf(ctx, waChat{deviceID: dev.ID, jid: chat.JID, chatID: chat.ID})
	}
	if p := cust.Primary(); p != nil {
		hit.CustomerID, hit.CustomerName = p.CustomerID, pick(p.Name, hit.CustomerName)
	}
	if err := e.db.RecordMaintenanceHit(ctx, hit); err != nil {
		e.log.Warn("bot: gagal mencatat pelanggan terdampak maintenance", "maintenance", m.ID, "chat", chat.Name, "err", err)
	} else {
		e.broadcast(EventMaintenance, map[string]any{"id": m.ID, "chat_id": chat.ID})
	}
	loc := e.db.Location()
	if loc == nil {
		loc = time.Local
	}
	return maintenanceBlock(m, area, loc)
}

func (e *Engine) inAudience(ctx context.Context, maintenanceID, chatID int64) bool {
	hits, err := e.db.ListMaintenanceHits(ctx, maintenanceID)
	if err != nil {
		return false
	}
	for _, h := range hits {
		if h.ChatID == chatID {
			return true
		}
	}
	return false
}

// RenderCloseMessage fills the per-customer placeholders.
func RenderCloseMessage(tpl string, m *store.Maintenance, h *store.MaintenanceHit) string {
	if strings.TrimSpace(tpl) == "" {
		tpl = DefaultCloseMessage
	}
	name := "Kak"
	if h != nil && strings.TrimSpace(h.CustomerName) != "" {
		name = displayName(h.CustomerName)
	}
	area := ""
	if h != nil {
		area = h.Area
	}
	if area == "" && m != nil && len(m.Areas) > 0 {
		names := make([]string, 0, len(m.Areas))
		for _, ref := range m.Areas {
			_, n := store.ParseAreaRef(ref)
			names = append(names, n)
		}
		area = strings.Join(names, ", ")
	}
	title := ""
	if m != nil {
		title = m.Title
	}
	r := strings.NewReplacer("{{nama}}", name, "{{name}}", name, "{{area}}", area, "{{judul}}", title, "{{title}}", title)
	return plainWhatsApp(r.Replace(tpl))
}

// CloseMaintenance marks the repair finished and, in the background, tells
// every chat in its audience to try again. It returns how many messages were
// queued. A second close on an already closed row is refused, so the
// audience is never messaged twice.
func (e *Engine) CloseMaintenance(ctx context.Context, id int64, by, message string) (*store.Maintenance, int, error) {
	if e.db == nil || e.sender == nil {
		return nil, 0, errors.New("gateway belum siap")
	}
	m, err := e.db.MaintenanceByID(ctx, id)
	if err != nil {
		return nil, 0, err
	}
	if m.Status == store.MaintenanceClosed {
		return m, 0, errors.New("maintenance ini sudah ditutup")
	}
	now := time.Now()
	m.Status, m.ClosedAt, m.ClosedBy = store.MaintenanceClosed, &now, by
	m.CloseMessage = strings.TrimSpace(message)
	if m.CloseMessage == "" {
		m.CloseMessage = DefaultCloseMessage
	}
	if err := e.db.UpdateMaintenance(ctx, m); err != nil {
		return nil, 0, err
	}
	pending, err := e.db.PendingMaintenanceHits(ctx, id)
	if err != nil {
		return m, 0, err
	}
	e.db.Log(ctx, "bot", "maintenance.close",
		fmt.Sprintf("Maintenance #%d \"%s\" ditutup oleh %s, %d pelanggan akan dikabari", m.ID, m.Title, by, len(pending)))
	e.broadcast(EventMaintenance, map[string]any{"id": m.ID, "status": m.Status})
	if len(pending) == 0 {
		return m, 0, nil
	}
	detached := context.WithoutCancel(ctx)
	e.bg.Add(1)
	go func() {
		defer e.bg.Done()
		e.notifyAudience(detached, m, pending)
	}()
	return m, len(pending), nil
}

// maintenanceWaitingNote is parked in a hit's notify_error while it stays
// pending because the customer is still offline. It is informational, cleared
// the moment the message actually goes out, and tells an operator reading the
// audience why that chat has not been messaged yet.
const maintenanceWaitingNote = "menunggu pelanggan kembali online sebelum dikabari"

// notifyAudience sends the closing message to each pending chat, paced, and
// records the outcome per chat. A customer is only told the repair is over once
// we have verified they are actually back online: telling someone whose line is
// still dead to "try again" is worse than silence. A customer we cannot verify
// (billing off, no service number, or billing cannot see this ONU) is messaged
// anyway rather than held hostage; the periodic recheck revisits the ones left
// pending because they were still offline.
func (e *Engine) notifyAudience(ctx context.Context, m *store.Maintenance, pending []*store.MaintenanceHit) {
	bc := e.activeBilling(ctx)
	sender := e.maintenanceServiceSender(ctx)
	gate := bc != nil && sender != ""

	sent, failed, waiting := 0, 0, 0
	for i, h := range pending {
		if i > 0 {
			select {
			case <-ctx.Done():
				return
			case <-time.After(e.maintenanceDelay()):
			}
		}
		// Online gate: skip-and-keep-pending a customer billing can see is still
		// offline. "known" guards it — a customer billing cannot check at all is
		// not trapped forever.
		if gate {
			if online, known := e.customerOnline(ctx, bc, sender, h); known && !online {
				waiting++
				_ = e.db.MarkMaintenanceHitNotified(ctx, h.ID, false, maintenanceWaitingNote)
				continue
			}
		}
		text := RenderCloseMessage(m.CloseMessage, m, h)
		sendCtx, cancel := context.WithTimeout(ctx, maintenanceSendTimeout)
		_, err := e.sender.SendText(sendCtx, h.DeviceID, h.ChatJID, text, store.SourceSystem)
		cancel()
		if err != nil {
			failed++
			e.log.Warn("bot: pesan selesai maintenance gagal", "maintenance", m.ID, "chat", h.ChatJID, "err", err)
			_ = e.db.MarkMaintenanceHitNotified(ctx, h.ID, false, clampRunes(err.Error(), 300))
			continue
		}
		sent++
		_ = e.db.MarkMaintenanceHitNotified(ctx, h.ID, true, "")
	}
	if sent > 0 {
		_ = e.db.AddMaintenanceNotified(ctx, m.ID, sent)
	}
	e.db.Log(ctx, "bot", "maintenance.notify",
		fmt.Sprintf("Maintenance #%d: %d pelanggan dikabari, %d gagal, %d menunggu online", m.ID, sent, failed, waiting))
	if sent == 0 && waiting > 0 && failed == 0 {
		// Nothing went out this pass only because everyone is still offline;
		// that is the recheck's job to finish, not a result worth a toast.
		e.broadcast(EventMaintenance, map[string]any{"id": m.ID, "notified": sent, "waiting": waiting})
		return
	}
	level := "success"
	if failed > 0 {
		level = "warn"
	}
	e.broadcast(realtime.EventNotice, map[string]any{
		"level": level,
		"text": fmt.Sprintf("Maintenance \"%s\": %d pelanggan dikabari perbaikan selesai%s%s.",
			m.Title, sent, failedSuffix(failed), waitingSuffix(waiting)),
	})
	e.broadcast(EventMaintenance, map[string]any{"id": m.ID, "notified": sent, "waiting": waiting})
}

// RecheckMaintenanceAudiences revisits every recently-closed maintenance that
// still has customers who were offline at close time, and notifies the ones who
// have since come back online. It is best-effort and safe to call on a timer:
// the online gate in notifyAudience does the work, and a customer already
// messaged is never in the pending set.
func (e *Engine) RecheckMaintenanceAudiences(ctx context.Context) {
	if e.db == nil || e.sender == nil {
		return
	}
	list, err := e.db.RecentClosedWithPending(ctx, maintenanceRecheckWindow)
	if err != nil {
		e.log.Warn("bot: gagal memuat maintenance untuk pengecekan ulang", "err", err)
		return
	}
	for _, m := range list {
		if ctx.Err() != nil {
			return
		}
		pending, err := e.db.PendingMaintenanceHits(ctx, m.ID)
		if err != nil || len(pending) == 0 {
			continue
		}
		e.notifyAudience(ctx, m, pending)
	}
}

// customerOnline asks billing whether one affected customer is back online. It
// returns (online, known): known is false when billing cannot determine it
// (no identifier, transport error, or neither RADIUS nor ONU is checkable), in
// which case the caller does not hold the customer hostage.
func (e *Engine) customerOnline(ctx context.Context, bc *billing.Client, sender string, h *store.MaintenanceHit) (online, known bool) {
	ref := strings.TrimSpace(h.CustomerID)
	if ref == "" {
		ref = strings.TrimSpace(h.Phone)
	}
	if bc == nil || sender == "" || ref == "" {
		return false, false
	}
	args, err := json.Marshal(map[string]string{"pelanggan": ref})
	if err != nil {
		return false, false
	}
	callCtx, cancel := context.WithTimeout(ctx, maintenanceSendTimeout)
	defer cancel()
	raw, err := bc.ExecuteTechnician(callCtx, sender, "status_koneksi_pelanggan", args)
	if err != nil {
		e.log.Warn("bot: cek status koneksi untuk maintenance gagal", "pelanggan", ref, "err", err)
		return false, false
	}
	var cs connStatusResult
	if json.Unmarshal(raw, &cs) != nil {
		return false, false
	}
	switch {
	case cs.Radius.BisaDicek:
		return cs.Radius.Status == "online", true
	case cs.Onu.BisaDicek:
		return cs.Onu.Status == "online", true
	default:
		return false, false
	}
}

// maintenanceServiceSender is the identity a background notify job uses when it
// asks billing about a customer's connection: the first configured supervisor
// number, which billing already recognises as staff. Empty when none is set, in
// which case the online gate is skipped (see notifyAudience).
func (e *Engine) maintenanceServiceSender(ctx context.Context) string {
	if e.db == nil {
		return ""
	}
	nums := splitNumbers(e.db.GetSetting(ctx, "supervisor.numbers", ""))
	if len(nums) == 0 {
		return ""
	}
	return nums[0]
}

func waitingSuffix(n int) string {
	if n == 0 {
		return ""
	}
	return fmt.Sprintf(", %d menunggu online", n)
}

func failedSuffix(n int) string {
	if n == 0 {
		return ""
	}
	return fmt.Sprintf(", %d gagal", n)
}

// maintenanceDelay is the pacing between closing messages; tests shorten it.
func (e *Engine) maintenanceDelay() time.Duration {
	if e.sendDelay > 0 {
		return e.sendDelay
	}
	if e.sendDelay < 0 {
		return 0
	}
	return maintenanceSendDelay
}

// SetSendDelay overrides the pacing between broadcast messages. A negative
// value means no pause; it exists for tests.
func (e *Engine) SetSendDelay(d time.Duration) { e.sendDelay = d }
