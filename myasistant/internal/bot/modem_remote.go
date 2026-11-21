package bot

import (
	"context"
	"encoding/json"
	"path/filepath"
	"strconv"
	"strings"
	"time"

	"github.com/ragil/myasistant/internal/ai"
	"github.com/ragil/myasistant/internal/billing"
	"github.com/ragil/myasistant/internal/modem"
	"github.com/ragil/myasistant/internal/modemsvc"
)

// Remote into a customer's modem, from a technician's WhatsApp chat.
//
// The two halves that make it work are already here: billing knows the IP the
// RADIUS session handed out, and the dashboard knows how to log into a modem
// and read its configuration. This joins them, so a technician standing at a
// pole can ask for the modem's PPPoE account, WiFi keys and optical power
// without a laptop, a VPN and six browser tabs.
//
// The IP comes from RADIUS and nowhere else. A technician who types an address
// may name any host on the network, including one that is not a customer
// modem, so the address must be something the system already knows belongs to
// this customer's live session.

const remoteModemToolName = "remote_modem"

// remoteModemTimeout bounds the whole thing: up to four login probes and one
// crawl. It is long because a home uplink is slow, and the model is told to
// warn the technician before calling it.
const remoteModemTimeout = 6 * time.Minute

var remoteModemTool = ai.Tool{Type: "function", Function: ai.ToolFunction{
	Name: remoteModemToolName,
	Description: "Remote ke modem/ONT pelanggan lalu baca SELURUH konfigurasinya: akun PPPoE, mode WAN, nama dan password WiFi tiap band, channel, perangkat yang terhubung, redaman, uptime, model dan firmware. " +
		"Alamat modem diambil otomatis dari IP sesi PPPoE pelanggan di RADIUS — jadi sesinya harus online. " +
		"Profil login dicoba otomatis (ditebak dari nomor seri ONT, lalu profil yang pernah berhasil di alamat itu, lalu profil default). " +
		"Butuh 1-3 menit: beri tahu teknisi dulu bahwa kamu sedang masuk ke modemnya, lalu panggil alat ini. Hanya membaca, tidak mengubah apa pun di modem.",
	Parameters: json.RawMessage(`{"type":"object","properties":{` +
		`"pelanggan":{"type":"string","description":"ID pelanggan atau nomor HP/WA terdaftar"},` +
		`"profil":{"type":"string","description":"Opsional: nama profil modem yang dipaksa dipakai, kalau teknisi sudah tahu mereknya"}},` +
		`"required":["pelanggan"]}`),
}}

const remoteModemGuardPrompt = `Kamu bisa remote ke modem pelanggan dengan alat remote_modem. Aturan:
- Sebutkan dulu ke teknisi bahwa kamu sedang masuk ke modemnya (prosesnya 1-3 menit), baru panggil alatnya.
- Sesi PPPoE pelanggan harus online; kalau alat bilang belum ada IP di RADIUS, sampaikan itu apa adanya beserta alasannya — jangan dicoba dengan alamat tebakan.
- Laporan lengkapnya dikirim otomatis ke teknisi sebagai pesan terpisah sesudah jawabanmu. Jadi jawabanmu cukup 2-3 kalimat: temuan yang paling penting dan apa yang sebaiknya dilakukan. JANGAN mengulang seluruh daftar konfigurasinya.
- Kalau ada yang mencolok, sebutkan: redaman di luar batas wajar, WAN tidak connected, WiFi terbuka tanpa password, channel bentrok, atau password WiFi default.
- Sebutkan profil modem mana yang cocok. Kalau tidak ada profil yang bisa login, sebutkan profil apa saja yang sudah dicoba dan sarankan menambahkan profil untuk merek modem itu di dashboard.
- Jangan mengarang nilai yang tidak ada di hasil alat.`

// remoteModemTool is offered only when the pieces are actually there: a
// browser on the server and at least one modem profile. Offering it otherwise
// teaches the model to promise a remote session that cannot happen.
func (e *Engine) remoteModemTool(ctx context.Context) *ai.Tool {
	if e.db == nil || !modem.BrowserAvailable() {
		return nil
	}
	if list, err := e.db.ListModemProfiles(ctx); err != nil || len(list) == 0 {
		return nil
	}
	t := remoteModemTool
	return &t
}

// modemService builds the shared reader with this engine's paths.
func (e *Engine) modemService() *modemsvc.Service {
	return &modemsvc.Service{DB: e.db, AI: e.ai, MediaDir: e.mediaRoot(), DataDir: e.chromeParent(), Log: e.log}
}

// radiusTarget is the part of billing's status_koneksi_pelanggan this needs.
//
// Only these fields are modelled: the answer is a large object and the rest of
// it is the model's business, not this code's.
type radiusTarget struct {
	Pelanggan struct {
		CustomerID string `json:"customer_id"`
		Name       string `json:"name"`
		OltSN      string `json:"olt_sn"`
		IPAddress  string `json:"ip_address"`
	} `json:"pelanggan"`
	Radius struct {
		Status   string `json:"status"`
		CanCheck bool   `json:"bisa_dicek"`
		IP       string `json:"ip"`
		Since    string `json:"sejak"`
		Reason   string `json:"alasan"`
		Cause    string `json:"penyebab_putus"`
	} `json:"radius"`
	Error string `json:"error"`
}

// runRemoteModem is the tool. It never returns an error: every refusal is a
// sentence the model can pass on.
func (e *Engine) runRemoteModem(ctx context.Context, bc *billing.Client, ch waChat, sender string, args json.RawMessage) string {
	var in struct {
		Pelanggan string `json:"pelanggan"`
		Profil    string `json:"profil"`
	}
	_ = json.Unmarshal(args, &in)
	ref := strings.TrimSpace(in.Pelanggan)
	if ref == "" {
		return toolJSON(map[string]any{"error": "Sebutkan ID pelanggan atau nomor HP terdaftarnya dulu."})
	}
	if bc == nil {
		return toolJSON(map[string]any{"error": "Integrasi billing tidak aktif, jadi IP sesi pelanggan tidak bisa dibaca."})
	}

	// 1. The address, from the live RADIUS session.
	tgt, why := e.radiusIPFor(ctx, bc, sender, ref)
	if tgt == nil {
		return toolJSON(map[string]any{"error": why})
	}
	ip := strings.TrimSpace(tgt.Radius.IP)
	source := "sesi PPPoE di RADIUS"
	if ip == "" {
		// Billing could not reach RADIUS at all. The address on file is then
		// the only thing left; it may be stale, so the answer says where it
		// came from and the model passes that on.
		if !tgt.Radius.CanCheck && strings.TrimSpace(tgt.Pelanggan.IPAddress) != "" {
			ip, source = strings.TrimSpace(tgt.Pelanggan.IPAddress), "IP statis di data pelanggan (RADIUS tidak bisa dicek)"
		}
	}
	if ip == "" {
		return toolJSON(map[string]any{"error": radiusNoIP(tgt), "pelanggan": tgt.Pelanggan.Name,
			"customer_id": tgt.Pelanggan.CustomerID})
	}

	// 2. Which profile, if the technician named one.
	var forceID int64
	if name := strings.TrimSpace(in.Profil); name != "" {
		if id, ok := e.modemProfileByName(ctx, name); ok {
			forceID = id
		} else {
			return toolJSON(map[string]any{"error": "Profil modem \"" + name + "\" tidak ada di dashboard. " +
				"Kosongkan profilnya supaya dideteksi otomatis, atau sebutkan nama profil yang benar."})
		}
	}

	// 3. Log in and read. Detached from the chat turn: the crawl outlives the
	// model's patience, and a half-finished read is worse than a slow one.
	runCtx, cancel := context.WithTimeout(context.WithoutCancel(ctx), remoteModemTimeout)
	defer cancel()
	res, err := e.modemService().Inspect(runCtx, modemsvc.Request{
		Host: ip, Serial: tgt.Pelanggan.OltSN, ProfileID: forceID,
		CustomerRef: strings.TrimSpace(tgt.Pelanggan.CustomerID + " " + tgt.Pelanggan.Name),
		Actor:       "teknisi " + displayName(sender),
	})
	if err != nil {
		e.log.Warn("bot: remote modem gagal", "ip", ip, "err", err)
		return toolJSON(map[string]any{"error": err.Error(), "ip": ip, "sumber_ip": source})
	}

	out := map[string]any{
		"pelanggan":   tgt.Pelanggan.Name,
		"customer_id": tgt.Pelanggan.CustomerID,
		"ip":          ip,
		"sumber_ip":   source,
		"login":       res.Check.LoggedIn,
		"profil_dicoba": func() []map[string]any {
			list := make([]map[string]any, 0, len(res.Attempts))
			for _, a := range res.Attempts {
				// Only what was actually attempted: detection stops at the
				// first match, and reporting the rest as failures would tell
				// the technician the bot tried a brand it never touched.
				if !a.Tried {
					continue
				}
				row := map[string]any{"profil": a.ProfileName, "alasan_dicoba": a.Reason, "login": a.LoggedIn}
				if a.Error != "" {
					row["gagal"] = a.Error
				}
				list = append(list, row)
			}
			return list
		}(),
	}
	if res.Profile != nil {
		out["profil_cocok"] = res.Profile.Name
	}
	if res.Check.OK {
		out["konfigurasi"] = res.Config
		out["ringkasan"] = res.Check.Summary
		out["halaman_dibaca"] = len(res.Pages)
		if base := strings.TrimRight(strings.TrimSpace(e.db.GetSetting(ctx, "app.base_url", "")), "/"); base != "" {
			out["tautan_dashboard"] = base + "/maintenance/modem?check=" + strconv.FormatInt(res.Check.ID, 10)
		}
	} else {
		out["error"] = firstNonEmptyStr(res.Check.Error, res.Note, "tidak bisa membaca konfigurasi modem")
	}
	// The full report goes to the technician as its own message, verbatim.
	// Only on a successful read: a failure is one sentence and the model's
	// own reply says it better than a form with every field empty.
	if res.Check.OK {
		report := modemReportText(res, tgt.Pelanggan.Name, tgt.Pelanggan.CustomerID, ip, source,
			e.db.Location(), e.db.GetSetting(ctx, "app.base_url", ""))
		supervisorTurnFrom(ctx).addReport(report)
		out["laporan_terkirim"] = true
		out["catatan_untuk_model"] = "Laporan lengkap sudah dikirim ke teknisi sebagai pesan terpisah. " +
			"Cukup sebutkan temuan pentingnya dalam 2-3 kalimat, jangan mengulang seluruh daftarnya."
	}
	e.log.Info("bot: remote modem oleh teknisi", "ip", ip, "pelanggan", tgt.Pelanggan.CustomerID,
		"login", res.Check.LoggedIn, "profil", res.Check.ProfileName)
	return toolJSON(out)
}

// radiusIPFor asks billing for the customer's live session.
func (e *Engine) radiusIPFor(ctx context.Context, bc *billing.Client, sender, ref string) (*radiusTarget, string) {
	args, err := json.Marshal(map[string]string{"pelanggan": ref})
	if err != nil {
		return nil, "Permintaan ke billing tidak bisa disusun."
	}
	raw, err := bc.ExecuteTechnician(ctx, sender, "status_koneksi_pelanggan", args)
	if err != nil {
		e.log.Warn("bot: gagal membaca status koneksi untuk remote modem", "err", err)
		return nil, "Status koneksi pelanggan tidak bisa dibaca dari billing sekarang."
	}
	var tgt radiusTarget
	if err := json.Unmarshal(raw, &tgt); err != nil {
		e.log.Warn("bot: jawaban status koneksi tidak terbaca", "err", err)
		return nil, "Jawaban billing tidak terbaca."
	}
	if strings.TrimSpace(tgt.Error) != "" {
		return nil, tgt.Error
	}
	if strings.TrimSpace(tgt.Pelanggan.CustomerID) == "" {
		return nil, "Pelanggan tidak ditemukan. Periksa ID pelanggan atau nomor HP terdaftarnya."
	}
	return &tgt, ""
}

// radiusNoIP explains why there is nothing to remote into, in the words
// billing used. This is the "ip-nya belum ada di RADIUS" case, and it is a
// real answer: a modem with no session has no address to reach it on.
func radiusNoIP(t *radiusTarget) string {
	switch {
	case !t.Radius.CanCheck && strings.TrimSpace(t.Radius.Reason) != "":
		return "Sesi internet pelanggan ini belum bisa dicek: " + t.Radius.Reason +
			". Tanpa IP dari RADIUS tidak ada alamat modem yang bisa diremote."
	case t.Radius.Status == "offline":
		msg := "Sesi PPPoE pelanggan ini sedang OFFLINE, jadi belum ada IP di RADIUS dan modemnya tidak bisa diremote."
		if c := strings.TrimSpace(t.Radius.Cause); c != "" {
			msg += " Penyebab putus terakhir: " + c + "."
		}
		return msg + " Pastikan ONU hidup dan sesinya naik dulu."
	default:
		return "Sesi pelanggan ini tidak melaporkan IP di RADIUS, jadi belum ada alamat modem yang bisa diremote."
	}
}

// modemProfileByName resolves a profile the technician named, case- and
// space-insensitively, by exact name first and then as a substring.
func (e *Engine) modemProfileByName(ctx context.Context, name string) (int64, bool) {
	list, err := e.db.ListModemProfiles(ctx)
	if err != nil {
		return 0, false
	}
	want := strings.ToLower(strings.TrimSpace(name))
	for _, p := range list {
		if strings.ToLower(strings.TrimSpace(p.Name)) == want {
			return p.ID, true
		}
	}
	for _, p := range list {
		if strings.Contains(strings.ToLower(p.Name+" "+p.Vendor), want) {
			return p.ID, true
		}
	}
	return 0, false
}

// chromeParent is the directory whose "chrome" subdirectory Chrome may write
// to. It is derived the same way chromeDir() derives the profile path, so the
// two can never point at different places.
func (e *Engine) chromeParent() string {
	root := e.mediaRoot()
	if root == "" {
		return ""
	}
	return filepath.Dir(root)
}

func firstNonEmptyStr(v ...string) string {
	for _, s := range v {
		if strings.TrimSpace(s) != "" {
			return s
		}
	}
	return ""
}
