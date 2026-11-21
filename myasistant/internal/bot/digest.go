package bot

import (
	"context"
	"fmt"
	"strconv"
	"strings"
	"time"

	"github.com/ragil/myasistant/internal/billing"
	"github.com/ragil/myasistant/internal/store"
)

// The supervisor digest is the periodic counterpart of an escalation: where an
// escalation says "this one conversation needs you now", the digest says "here
// is everyone the bot talked to since the last one". It goes to the same
// numbers, through the same device, and is switched on from the same card.
const (
	// maxDigestChats bounds the per-customer list. A supervisor reads this on
	// a phone; past this many lines the rest is a count.
	maxDigestChats = 30
	// maxDigestRunes keeps the whole message a comfortable WhatsApp read.
	maxDigestRunes = 4000
	// maxQuoteRunes is the length of a quoted customer message in the list.
	maxQuoteRunes = 90
	// maxHighlightPromptRunes caps what the model is shown when asked for the
	// highlights: one line per customer, never whole conversations.
	maxHighlightPromptRunes = 6000
	// maxHighlightRunes caps what the model may add to the digest.
	maxHighlightRunes = 700
)

// DigestResult is what one digest run produced, for the dashboard's "kirim
// sekarang" button and for the log line.
type DigestResult struct {
	From      time.Time `json:"from"`
	To        time.Time `json:"to"`
	Chats     int       `json:"chats"`
	Incoming  int       `json:"incoming"`
	AIReplies int       `json:"ai_replies"`
	Sent      []string  `json:"sent"`
	Text      string    `json:"text"`
}

// BuildSupervisorDigest composes the fleet-wide digest for a window without
// sending it.
func (e *Engine) BuildSupervisorDigest(ctx context.Context, from, to time.Time) (*DigestResult, error) {
	return e.buildDigest(ctx, from, to, nil)
}

// buildDigest composes the digest for a window, counting only the given
// devices. An empty list means the whole fleet.
func (e *Engine) buildDigest(ctx context.Context, from, to time.Time, deviceIDs []string) (*DigestResult, error) {
	if e.db == nil {
		return nil, fmt.Errorf("digest: gateway belum siap")
	}
	rows, err := e.db.AIHandledChatsForDevices(ctx, from, to, deviceIDs)
	if err != nil {
		return nil, fmt.Errorf("digest: membaca percakapan: %w", err)
	}
	escTotal, escOpen, err := e.db.EscalationCountsForDevices(ctx, from, to, deviceIDs)
	if err != nil {
		e.log.Warn("digest: gagal menghitung eskalasi", "err", err)
	}
	loc := e.db.Location()
	if loc == nil {
		loc = time.Local
	}
	res := &DigestResult{From: from, To: to, Chats: len(rows)}
	for _, r := range rows {
		res.Incoming += r.Incoming
		res.AIReplies += r.AIReplies
	}
	highlight := ""
	if len(rows) > 0 {
		highlight = e.digestHighlight(ctx, rows, loc)
	}
	brand := strings.TrimSpace(e.db.GetSetting(ctx, "app.brand", ""))
	base := strings.TrimRight(strings.TrimSpace(e.db.GetSetting(ctx, "app.base_url", "")), "/")
	res.Text = digestText(brand, base, from, to, loc, rows, escTotal, escOpen, highlight)
	return res, nil
}

// digestBucket is one digest to compose and send: the devices it covers and
// the supervisors who receive it.
type digestBucket struct {
	numbers   []string
	deviceIDs []string
}

// digestBuckets groups the fleet by who supervises it. Devices that share a
// recipient list share one digest, so two devices watched by the same person
// produce one message and not two.
//
// Every device whose own list is empty lands in the global bucket together,
// which is the whole fleet when nobody has set a per-device list -- exactly
// the single fleet-wide digest this function used to send.
func digestBuckets(devs []*store.Device, global []string) []digestBucket {
	order := []string{}
	byKey := map[string]*digestBucket{}
	for _, d := range devs {
		numbers := splitNumbers(d.SupervisorNumbers)
		if len(numbers) == 0 {
			numbers = global
		}
		if len(numbers) == 0 {
			continue // nobody supervises this device: nothing to send about it
		}
		key := strings.Join(numbers, ",")
		if _, ok := byKey[key]; !ok {
			byKey[key] = &digestBucket{numbers: numbers}
			order = append(order, key)
		}
		byKey[key].deviceIDs = append(byKey[key].deviceIDs, d.ID)
	}
	out := make([]digestBucket, 0, len(order))
	for _, key := range order {
		out = append(out, *byKey[key])
	}
	return out
}

// SendSupervisorDigest builds the digest for the window and delivers it to
// every supervisor number through a connected device. It never raises an
// escalation and never touches a chat's takeover; it is a report, not a
// hand-over. A window with nobody in it is still sent: a supervisor who gets
// a digest every evening should not have to wonder whether a quiet day was
// quiet or whether the report broke.
//
// Supervisors can be set per device, so this sends one digest per distinct
// recipient list and each one counts only the devices that list supervises.
// A supervisor who looks after one number must not be handed the customers of
// another. With no per-device list anywhere there is exactly one bucket, the
// whole fleet, which is what this always did.
//
// The returned result is the combined run: the recipients actually reached and
// the totals over every bucket, with the composed messages joined for the
// dashboard's preview.
func (e *Engine) SendSupervisorDigest(ctx context.Context, from, to time.Time) (*DigestResult, error) {
	if e.db == nil || e.sender == nil {
		return nil, fmt.Errorf("digest: gateway belum siap")
	}
	devs, err := e.db.ListDevices(ctx)
	if err != nil {
		return nil, fmt.Errorf("digest: membaca perangkat: %w", err)
	}
	buckets := digestBuckets(devs, e.supervisorConfig(ctx).numbers)
	if len(buckets) == 0 {
		return nil, fmt.Errorf("digest: belum ada nomor supervisor yang diisi")
	}

	combined := &DigestResult{From: from, To: to}
	var texts []string
	var lastErr error
	for _, b := range buckets {
		// Prefer a connected device from the bucket itself, so the report
		// arrives from the number the supervisor actually watches. Any other
		// connected device is the fallback: a digest from the wrong number
		// still beats no digest.
		dev, err := e.connectedDeviceAmong(ctx, b.deviceIDs)
		if err != nil {
			lastErr = err
			e.log.Warn("digest: tidak ada perangkat untuk mengirim", "err", err)
			continue
		}
		res, err := e.buildDigest(ctx, from, to, b.deviceIDs)
		if err != nil {
			lastErr = err
			e.log.Warn("digest: gagal menyusun laporan", "err", err)
			continue
		}
		combined.Chats += res.Chats
		combined.Incoming += res.Incoming
		combined.AIReplies += res.AIReplies
		texts = append(texts, res.Text)

		own := billing.NormalizePhone(dev.JID)
		for _, number := range b.numbers {
			if own != "" && number == own {
				continue
			}
			sendCtx, cancel := context.WithTimeout(ctx, supervisorSendTimeout)
			_, err := e.sender.SendText(sendCtx, dev.ID, number, res.Text, store.SourceSystem)
			cancel()
			if err != nil {
				lastErr = err
				e.log.Warn("digest: gagal mengirim ke supervisor", "to", number, "err", err)
				continue
			}
			combined.Sent = append(combined.Sent, number)
		}
	}
	combined.Text = strings.Join(texts, "\n\n———\n\n")
	if len(combined.Sent) == 0 {
		if lastErr != nil {
			return combined, lastErr
		}
		return combined, fmt.Errorf("digest: tidak ada nomor yang bisa dikirimi (nomor perangkat sendiri dilewati)")
	}
	e.db.Log(ctx, "bot", "supervisor.digest",
		fmt.Sprintf("Laporan pesan masuk dikirim ke %d supervisor: %d pelanggan, %d pesan", len(combined.Sent), combined.Chats, combined.Incoming))
	return combined, nil
}

// digestHighlight asks the model for a few lines of what stood out. It is
// optional on purpose: no model, or a model that fails, costs the supervisor
// nothing but this section.
func (e *Engine) digestHighlight(ctx context.Context, rows []*store.AIHandledChat, loc *time.Location) string {
	if e.ai == nil || !e.ai.Ready() {
		return ""
	}
	var sb strings.Builder
	for i, r := range rows {
		fmt.Fprintf(&sb, "%d. %s (%d pesan masuk, %d balasan AI", i+1, digestName(r), r.Incoming, r.AIReplies)
		if r.ManualReplies > 0 {
			fmt.Fprintf(&sb, ", %d balasan operator", r.ManualReplies)
		}
		sb.WriteString(")\n")
		if q := clampRunes(r.FirstQuestion, maxQuoteRunes); q != "" {
			sb.WriteString("   Awal: " + q + "\n")
		}
		if l := clampRunes(r.LastMessage, maxQuoteRunes); l != "" && l != clampRunes(r.FirstQuestion, maxQuoteRunes) {
			sb.WriteString("   Akhir: " + l + "\n")
		}
		if len([]rune(sb.String())) > maxHighlightPromptRunes {
			break
		}
	}
	system := "Kamu analis layanan pelanggan sebuah ISP. Kamu diberi daftar percakapan WhatsApp yang dijawab bot AI hari ini. " +
		"Tulis sorotan untuk supervisor dalam Bahasa Indonesia: maksimal 5 butir, tiap butir satu kalimat pendek, awali dengan tanda hubung. " +
		"Fokus pada pola keluhan yang berulang, pelanggan yang tampak belum selesai atau kesal, dan hal yang perlu ditindaklanjuti manusia. " +
		"Jangan mengarang: hanya dari data yang diberikan. Jangan pakai markdown, judul, atau pembukaan."
	hctx, cancel := context.WithTimeout(ctx, 60*time.Second)
	defer cancel()
	out, err := e.ai.Complete(hctx, system, sb.String())
	if err != nil {
		e.log.Warn("digest: sorotan AI gagal, laporan dikirim tanpa sorotan", "err", err)
		return ""
	}
	return clampRunes(strings.TrimSpace(plainWhatsApp(out)), maxHighlightRunes)
}

// digestName is how one customer is named in the list: the chat's name, with
// the number behind it when the two differ, so a supervisor can find the chat
// on their own phone.
func digestName(r *store.AIHandledChat) string {
	name := displayName(r.Name)
	num := ""
	if i := strings.IndexByte(r.JID, '@'); i > 0 && strings.HasSuffix(r.JID, "@s.whatsapp.net") {
		num = r.JID[:i]
	}
	if num != "" && num != name && !strings.Contains(name, num) {
		return name + " (" + num + ")"
	}
	return name
}

// digestText lays the message out. It is a pure function so the format can be
// tested without a database or a model.
func digestText(brand, baseURL string, from, to time.Time, loc *time.Location,
	rows []*store.AIHandledChat, escTotal, escOpen int, highlight string) string {
	var sb strings.Builder
	title := "Laporan Pesan Masuk (AI)"
	if brand != "" {
		title = "Laporan Pesan Masuk " + brand + " (AI)"
	}
	sb.WriteString("*" + title + "*\n")
	sb.WriteString("Periode: " + digestPeriod(from, to, loc) + "\n\n")

	incoming, ai, manual := 0, 0, 0
	for _, r := range rows {
		incoming += r.Incoming
		ai += r.AIReplies
		manual += r.ManualReplies
	}
	sb.WriteString("*Ringkasan*\n")
	sb.WriteString("- Pelanggan dilayani AI: " + strconv.Itoa(len(rows)) + "\n")
	sb.WriteString("- Pesan masuk: " + strconv.Itoa(incoming) + "\n")
	sb.WriteString("- Balasan AI: " + strconv.Itoa(ai) + "\n")
	if manual > 0 {
		sb.WriteString("- Balasan operator: " + strconv.Itoa(manual) + "\n")
	}
	esc := "- Eskalasi ke supervisor: " + strconv.Itoa(escTotal)
	if escOpen > 0 {
		esc += " (" + strconv.Itoa(escOpen) + " masih terbuka)"
	}
	sb.WriteString(esc + "\n")

	if highlight != "" {
		sb.WriteString("\n*Sorotan*\n" + highlight + "\n")
	}

	if len(rows) == 0 {
		sb.WriteString("\nTidak ada percakapan pelanggan yang dijawab AI pada periode ini.\n")
	} else {
		sb.WriteString("\n*Rincian pelanggan*\n")
		shown := rows
		if len(shown) > maxDigestChats {
			shown = shown[:maxDigestChats]
		}
		for i, r := range shown {
			line := fmt.Sprintf("%d. %s — %d masuk, %d AI", i+1, digestName(r), r.Incoming, r.AIReplies)
			if r.ManualReplies > 0 {
				line += ", " + strconv.Itoa(r.ManualReplies) + " operator"
			}
			if !r.LastAt.IsZero() {
				line += ", terakhir " + r.LastAt.In(loc).Format("02/01 15:04")
			}
			sb.WriteString(line + "\n")
			if q := clampRunes(oneLine(r.FirstQuestion), maxQuoteRunes); q != "" {
				sb.WriteString("   \"" + q + "\"\n")
			}
		}
		if rest := len(rows) - len(shown); rest > 0 {
			sb.WriteString("(+" + strconv.Itoa(rest) + " pelanggan lain)\n")
		}
	}
	if baseURL != "" {
		sb.WriteString("\nDashboard: " + baseURL + "/inbox")
	}
	return clampRunes(strings.TrimSpace(sb.String()), maxDigestRunes)
}

// digestPeriod writes the window the way a person says it: the date once when
// both ends fall on the same day, twice otherwise, with the zone's short name.
func digestPeriod(from, to time.Time, loc *time.Location) string {
	f, t := from.In(loc), to.In(loc)
	zone, _ := t.Zone()
	if f.Year() == t.Year() && f.YearDay() == t.YearDay() {
		return f.Format("02 Jan 2006 15:04") + "–" + t.Format("15:04") + " " + zone
	}
	return f.Format("02 Jan 15:04") + " – " + t.Format("02 Jan 2006 15:04") + " " + zone
}

// oneLine folds a quoted message onto one line.
func oneLine(s string) string {
	return strings.Join(strings.Fields(s), " ")
}
