package modem

import "testing"

// Extract must read WAN, PON/ONU, and network-settings fields deterministically
// from page text — not leave them for the AI to guess. One page per case so a
// regex can only match what the case actually contains.
func TestExtractWANPONNetworkGaps(t *testing.T) {
	cases := []struct {
		name string
		url  string
		text string
		want map[string]string // field getter key -> expected value
	}{
		{
			name: "WAN page",
			url:  "http://192.168.1.1/wan_status.html",
			text: "Connection Type: PPPoE\nConnection Status: Connected\nWAN IP Address: 100.64.12.34\n",
			want: map[string]string{"wan_mode": "PPPOE", "wan_status": "Connected", "wan_ip": "100.64.12.34"},
		},
		{
			name: "PON and ONU",
			url:  "http://192.168.1.1/status_pon.html",
			text: "PON Status: O5 Operation\nONU State: working\nRX Optical Power: -22.5 dBm\n",
			want: map[string]string{"pon_status": "O5 Operation", "onu_state": "working", "rx_power": "-22.5 dBm"},
		},
		{
			name: "LAN / DHCP page",
			url:  "http://192.168.1.1/lan_dhcp.html",
			text: "LAN IP Address: 192.168.1.1\nDefault Gateway: 100.64.0.1\nDNS Server: 8.8.8.8\n" +
				"MTU: 1492\nDHCP Server\nStart IP: 192.168.1.100\nEnd IP: 192.168.1.200\n",
			want: map[string]string{
				"lan_ip": "192.168.1.1", "gateway": "100.64.0.1", "dns": "8.8.8.8",
				"mtu": "1492", "dhcp_range": "192.168.1.100 – 192.168.1.200",
			},
		},
	}

	get := func(c Config, key string) string {
		switch key {
		case "wan_mode":
			return c.WANMode
		case "wan_status":
			return c.WANStatus
		case "wan_ip":
			return c.WANIP
		case "pon_status":
			return c.PONStatus
		case "onu_state":
			return c.ONUState
		case "rx_power":
			return c.RxPower
		case "lan_ip":
			return c.LANIP
		case "gateway":
			return c.Gateway
		case "dns":
			return c.DNS
		case "mtu":
			return c.MTU
		case "dhcp_range":
			return c.DHCPRange
		}
		return "<unknown key " + key + ">"
	}

	for _, tc := range cases {
		t.Run(tc.name, func(t *testing.T) {
			cfg := Extract(&Inspection{Pages: []PageDump{{URL: tc.url, Score: 10, Text: tc.text}}})
			for key, want := range tc.want {
				if got := get(cfg, key); got != want {
					t.Errorf("%s: got %q, want %q", key, got, want)
				}
			}
		})
	}
}

// The WAN IP is only read on a WAN-ish page, so a LAN "IP Address" label must
// not be captured as the WAN address.
func TestExtractWANIPNotFromLANPage(t *testing.T) {
	cfg := Extract(&Inspection{Pages: []PageDump{{
		URL: "http://192.168.1.1/lan_setup.html", Score: 10,
		Text: "IP Address: 192.168.1.1\n",
	}}})
	if cfg.WANIP != "" {
		t.Errorf("WAN IP wrongly read from a LAN page: %q", cfg.WANIP)
	}
}

// A WiFi page's password field whose name does not match the key patterns
// (psk/wpa/etc.) is still captured as the WiFi key, because on a wireless page
// a password input is the key. SSID on the same page is read normally.
func TestExtractWiFiPasswordByTypeOnWiFiPage(t *testing.T) {
	cfg := Extract(&Inspection{Pages: []PageDump{{
		URL: "http://192.168.1.1/wlan_basic.html", Title: "WLAN Basic", Score: 10,
		Inputs: []InputDump{
			{Name: "SSID1", Type: "text", Value: "RumahKu", Label: "Network Name"},
			{Name: "txtKey", Type: "password", Value: "rahasia123"},
		},
	}}})
	if len(cfg.WiFi) == 0 {
		t.Fatal("WiFi tidak terbaca")
	}
	w := cfg.WiFi[0]
	if w.SSID != "RumahKu" {
		t.Errorf("SSID = %q, mau RumahKu", w.SSID)
	}
	if w.Password != "rahasia123" {
		t.Errorf("password WiFi = %q, mau rahasia123 (kolom password di halaman WiFi)", w.Password)
	}
}

// A password field on a NON-WiFi, non-WAN page must NOT be mistaken for the
// WiFi key (e.g. a change-admin-password page).
func TestExtractPasswordNotWiFiOnAdminPage(t *testing.T) {
	cfg := Extract(&Inspection{Pages: []PageDump{{
		URL: "http://192.168.1.1/admin_account.html", Title: "Account", Score: 10,
		Inputs: []InputDump{
			{Name: "newAdminPass", Type: "password", Value: "bukanwifi"},
		},
	}}})
	for _, w := range cfg.WiFi {
		if w.Password == "bukanwifi" {
			t.Errorf("password admin keliru dibaca sebagai kunci WiFi: %q", w.Password)
		}
	}
}
