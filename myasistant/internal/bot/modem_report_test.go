package bot

import (
	"strings"
	"testing"
	"time"

	"github.com/ragil/myasistant/internal/modem"
	"github.com/ragil/myasistant/internal/modemsvc"
	"github.com/ragil/myasistant/internal/store"
)

func fullConfig() modem.Config {
	return modem.Config{
		Model: "ZXHN F609", Firmware: "V6.0.10P2N12", Serial: "ZTEGC8A1B2C3", Uptime: "3 hari 04:12",
		LANIP: "192.168.1.1", WANMode: "PPPoE", WANStatus: "Connected", WANIP: "100.64.12.34",
		PPPoEUser: "budi@pandawa", PPPoEPass: "rahasiappp",
		PONStatus: "Online (O5)", RxPower: "-21.43 dBm", TxPower: "2.15 dBm",
		WiFi: []modem.WiFi{
			{Band: "2.4 GHz", SSID: "PandawaNet-Budi", Password: "budi123456", Security: "WPA2-PSK", Channel: "6"},
			{Band: "5 GHz", SSID: "PandawaNet-Budi-5G", Password: "budi123456", Enabled: "tidak"},
		},
		Clients: []modem.Host{
			{Name: "iPhone Budi", IP: "192.168.1.33", MAC: "a4:5e:60:11:22:33", Iface: "WiFi 2.4G"},
			{Name: "TV", IP: "192.168.1.40", Iface: "LAN1"},
		},
	}
}

func testResult(cfg modem.Config) *modemsvc.Result {
	return &modemsvc.Result{
		Check: &store.ModemCheck{ID: 42, OK: true, LoggedIn: true, DurationMS: 48000,
			Summary: "Semua normal; WiFi 5G sedang dimatikan."},
		Profile: &store.ModemProfile{Name: "ZTE F609"},
		Config:  cfg,
		Pages:   []map[string]any{{}, {}, {}, {}, {}, {}, {}},
	}
}

// The report exists because a model paraphrasing thirty fields drops some and
// rounds others. So every value a technician reads off has to be in it,
// verbatim.
func TestModemReportCarriesEveryValue(t *testing.T) {
	got := modemReportText(testResult(fullConfig()), "Budi Santoso", "PLG-007",
		"10.2.3.4", "sesi PPPoE di RADIUS", time.UTC, "http://10.1.200.16:3010")

	for _, want := range []string{
		"LAPORAN REMOTE MODEM",
		"Budi Santoso (PLG-007)", "10.2.3.4", "sesi PPPoE di RADIUS", "ZTE F609",
		"ZXHN F609", "V6.0.10P2N12", "ZTEGC8A1B2C3", "3 hari 04:12",
		"PPPoE", "Connected", "100.64.12.34", "192.168.1.1",
		"budi@pandawa / rahasiappp", // the account, both halves
		"Online (O5)", "RX -21.43 dBm, TX 2.15 dBm",
		"PandawaNet-Budi / budi123456 (WPA2-PSK, ch 6)",
		"PandawaNet-Budi-5G", "MATI", // a disabled band says so
		"2 perangkat", "iPhone Budi", "192.168.1.33", "TV",
		"Semua normal",
		"/maintenance/modem?check=42",
		"48 detik, 7 halaman",
	} {
		if !strings.Contains(got, want) {
			t.Errorf("laporan tidak memuat %q:\n%s", want, got)
		}
	}
	// WhatsApp has no markdown, and the report is read on a phone.
	for _, bad := range []string{"**", "##", "|---", "`"} {
		if strings.Contains(got, bad) {
			t.Errorf("laporan memuat markdown %q", bad)
		}
	}
	if n := len([]rune(got)); n > modemReportCap {
		t.Errorf("panjang laporan %d melebihi batas %d", n, modemReportCap)
	}
}

// A field the modem did not show is left out, not printed as a dash: a form of
// thirty dashes is harder to read than a short report.
func TestModemReportSkipsWhatItCouldNotRead(t *testing.T) {
	got := modemReportText(testResult(modem.Config{WANStatus: "Disconnected", RxPower: "-29.8 dBm"}),
		"Budi", "PLG-007", "10.2.3.4", "sesi PPPoE di RADIUS", time.UTC, "")

	if !strings.Contains(got, "Disconnected") || !strings.Contains(got, "-29.8 dBm") {
		t.Fatalf("nilai yang ada tidak dilaporkan:\n%s", got)
	}
	for _, bad := range []string{"Model:", "Firmware:", "Akun PPPoE:", "WIFI", "PERANGKAT TERHUBUNG"} {
		if strings.Contains(got, bad) {
			t.Errorf("bagian kosong %q ikut dicetak:\n%s", bad, got)
		}
	}
	// No dashboard link when no base URL is configured: a "http://localhost"
	// link on somebody's phone is worse than none.
	if strings.Contains(got, "maintenance/modem") {
		t.Error("tautan dashboard muncul tanpa base URL")
	}
}

// A house with forty devices must not produce a message WhatsApp refuses.
func TestModemReportBoundsTheClientList(t *testing.T) {
	cfg := fullConfig()
	cfg.Clients = nil
	for i := 0; i < 40; i++ {
		cfg.Clients = append(cfg.Clients, modem.Host{Name: "perangkat", IP: "192.168.1.100", MAC: "aa:bb:cc:dd:ee:ff", Iface: "WiFi 5G"})
	}
	got := modemReportText(testResult(cfg), "Budi", "PLG-007", "10.2.3.4", "RADIUS", time.UTC, "")
	if !strings.Contains(got, "40 perangkat") {
		t.Errorf("jumlah total harus tetap disebut:\n%s", got)
	}
	if !strings.Contains(got, "lainnya") {
		t.Errorf("sisanya harus diringkas, bukan dibuang diam-diam:\n%s", got)
	}
	if n := len([]rune(got)); n > modemReportCap {
		t.Errorf("panjang %d melebihi batas", n)
	}
}

// The turn carries the report to the sender, once.
func TestTurnReportsAreDeliveredOnce(t *testing.T) {
	turn := &supervisorTurn{}
	turn.addReport("laporan A")
	turn.addReport("   ")
	turn.addReport("laporan B")
	got := turn.pendingReports()
	if len(got) != 2 || got[0] != "laporan A" || got[1] != "laporan B" {
		t.Fatalf("laporan tertunda = %v", got)
	}
	if again := turn.pendingReports(); len(again) != 0 {
		t.Errorf("laporan terkirim dua kali: %v", again)
	}
	var nilTurn *supervisorTurn
	nilTurn.addReport("aman")
	if r := nilTurn.pendingReports(); r != nil {
		t.Error("turn nil harus aman dipakai")
	}
}
