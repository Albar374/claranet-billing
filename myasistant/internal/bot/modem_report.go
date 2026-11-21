package bot

import (
	"context"
	"strconv"
	"strings"
	"time"

	"github.com/ragil/myasistant/internal/modem"
	"github.com/ragil/myasistant/internal/modemsvc"
	"github.com/ragil/myasistant/internal/store"
)

// The remote read, as a message a technician can read off a phone.
//
// The model already answers in its own words, and that answer is the
// conversation. This is the other half: the values, verbatim, in a fixed
// order. A model asked to relay thirty fields drops some, rounds others and
// reflows the rest differently every time — and a technician comparing today's
// redaman with yesterday's needs the number, not a paraphrase of it.

const (
	// modemReportCap keeps one report inside what WhatsApp will accept in a
	// single message. The rest is on the dashboard, which the report links to.
	modemReportCap = 3500
	// modemReportClients bounds the attached-device list: enough to recognise
	// the house, not a DHCP dump.
	modemReportClients = 8
)

// addReport parks a message to be sent after the model's reply.
func (t *supervisorTurn) addReport(text string) {
	if t == nil || strings.TrimSpace(text) == "" {
		return
	}
	t.mu.Lock()
	defer t.mu.Unlock()
	t.reports = append(t.reports, text)
}

// pendingReports returns and clears them.
func (t *supervisorTurn) pendingReports() []string {
	if t == nil {
		return nil
	}
	t.mu.Lock()
	defer t.mu.Unlock()
	out := t.reports
	t.reports = nil
	return out
}

// sendTurnReports delivers them, one message each, after the reply.
//
// A failure here is logged and nothing else: the technician already has the
// model's answer, and the report is the extra.
func (e *Engine) sendTurnReports(ctx context.Context, dev *store.Device, chat *store.Chat, reports []string) {
	for _, text := range reports {
		if _, err := e.sender.SendText(ctx, dev.ID, chat.JID, text, store.SourceSystem); err != nil {
			e.log.Warn("bot: gagal mengirim laporan remote modem", "chat", chat.Name, "err", err)
			return
		}
	}
}

// line appends "label: value" when the value is there. Empty fields are left
// out entirely rather than printed as "-": a report of thirty dashes is
// harder to read than a short one.
func line(b *strings.Builder, label, value string) {
	if v := strings.TrimSpace(value); v != "" {
		b.WriteString(label + ": " + v + "\n")
	}
}

// modemReportText lays the configuration out for WhatsApp: plain text, fixed
// order, no markdown.
func modemReportText(res *modemsvc.Result, customer, customerID, ip, ipSource string, loc *time.Location, baseURL string) string {
	if res == nil || res.Check == nil {
		return ""
	}
	if loc == nil {
		loc = time.Local
	}
	c := res.Config
	var b strings.Builder
	b.WriteString("LAPORAN REMOTE MODEM\n")
	who := strings.TrimSpace(customer)
	if id := strings.TrimSpace(customerID); id != "" {
		if who != "" {
			who += " (" + id + ")"
		} else {
			who = id
		}
	}
	line(&b, "Pelanggan", who)
	line(&b, "Alamat modem", ip)
	line(&b, "Sumber IP", ipSource)
	if res.Profile != nil {
		line(&b, "Profil cocok", res.Profile.Name)
	}
	line(&b, "Waktu", time.Now().In(loc).Format("02 Jan 2006 15:04"))
	if ms := res.Check.DurationMS; ms > 0 {
		line(&b, "Durasi", strconv.FormatInt(ms/1000, 10)+" detik, "+strconv.Itoa(len(res.Pages))+" halaman dibaca")
	}

	if s := strings.TrimSpace(sectionDevice(c)); s != "" {
		b.WriteString("\nPERANGKAT\n" + s)
	}
	if s := strings.TrimSpace(sectionNetwork(c)); s != "" {
		b.WriteString("\nJARINGAN\n" + s)
	}
	if s := strings.TrimSpace(sectionWiFi(c)); s != "" {
		b.WriteString("\nWIFI\n" + s)
	}
	if s := strings.TrimSpace(sectionClients(c)); s != "" {
		b.WriteString("\nPERANGKAT TERHUBUNG\n" + s)
	}
	if sum := strings.TrimSpace(res.Check.Summary); sum != "" {
		b.WriteString("\nCATATAN\n" + sum + "\n")
	}
	if base := strings.TrimRight(strings.TrimSpace(baseURL), "/"); base != "" && res.Check.ID != 0 {
		b.WriteString("\nDetail dan tangkapan layar:\n" +
			base + "/maintenance/modem?check=" + strconv.FormatInt(res.Check.ID, 10) + "\n")
	}
	out := b.String()
	if len([]rune(out)) > modemReportCap {
		out = string([]rune(out)[:modemReportCap]) + "\n… (dipotong, lihat dashboard)"
	}
	return out
}

func sectionDevice(c modem.Config) string {
	var b strings.Builder
	line(&b, "Model", c.Model)
	line(&b, "Firmware", c.Firmware)
	line(&b, "Serial", c.Serial)
	line(&b, "Uptime", c.Uptime)
	return b.String()
}

// sectionNetwork is the menu the technician asked to have covered: WAN mode
// and state, the addresses, the PPPoE account, and the optical figures that
// decide whether the problem is in the house or on the pole.
func sectionNetwork(c modem.Config) string {
	var b strings.Builder
	line(&b, "Mode WAN", c.WANMode)
	line(&b, "Status WAN", c.WANStatus)
	line(&b, "IP WAN", c.WANIP)
	line(&b, "IP LAN", c.LANIP)
	line(&b, "Gateway", c.Gateway)
	line(&b, "DNS", c.DNS)
	line(&b, "Rentang DHCP", c.DHCPRange)
	line(&b, "MTU", c.MTU)
	acc := strings.TrimSpace(c.PPPoEUser)
	if pw := strings.TrimSpace(c.PPPoEPass); acc != "" && pw != "" {
		acc += " / " + pw
	}
	line(&b, "Akun PPPoE", acc)
	line(&b, "Status PON", c.PONStatus)
	line(&b, "Status ONU", c.ONUState)
	rx, tx := strings.TrimSpace(c.RxPower), strings.TrimSpace(c.TxPower)
	switch {
	case rx != "" && tx != "":
		line(&b, "Redaman", "RX "+rx+", TX "+tx)
	case rx != "":
		line(&b, "Redaman RX", rx)
	case tx != "":
		line(&b, "Redaman TX", tx)
	}
	return b.String()
}

func sectionWiFi(c modem.Config) string {
	var b strings.Builder
	for _, w := range c.WiFi {
		if strings.TrimSpace(w.SSID) == "" {
			continue
		}
		label := strings.TrimSpace(w.Band)
		if label == "" {
			label = "WiFi"
		}
		val := w.SSID
		if p := strings.TrimSpace(w.Password); p != "" {
			val += " / " + p
		}
		var extra []string
		if s := strings.TrimSpace(w.Security); s != "" {
			extra = append(extra, s)
		}
		if ch := strings.TrimSpace(w.Channel); ch != "" {
			extra = append(extra, "ch "+ch)
		}
		if h := strings.TrimSpace(w.Hidden); h == "ya" {
			extra = append(extra, "disembunyikan")
		}
		if en := strings.TrimSpace(w.Enabled); en == "tidak" {
			extra = append(extra, "MATI")
		}
		if len(extra) > 0 {
			val += " (" + strings.Join(extra, ", ") + ")"
		}
		line(&b, label, val)
	}
	return b.String()
}

func sectionClients(c modem.Config) string {
	if len(c.Clients) == 0 {
		return ""
	}
	var b strings.Builder
	b.WriteString(strconv.Itoa(len(c.Clients)) + " perangkat\n")
	for i, h := range c.Clients {
		if i >= modemReportClients {
			b.WriteString("- dan " + strconv.Itoa(len(c.Clients)-modemReportClients) + " lainnya\n")
			break
		}
		parts := []string{}
		for _, v := range []string{h.Name, h.IP, h.MAC, h.Iface} {
			if s := strings.TrimSpace(v); s != "" {
				parts = append(parts, s)
			}
		}
		if len(parts) == 0 {
			continue
		}
		b.WriteString("- " + strings.Join(parts, ", ") + "\n")
	}
	return b.String()
}
