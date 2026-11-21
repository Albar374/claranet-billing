package modem

import (
	"regexp"
	"sort"
	"strings"
)

// Config is the structured reading of a modem. Every field is a string the
// page literally showed; nothing here is computed.
type Config struct {
	Model     string `json:"model"`
	Firmware  string `json:"firmware"`
	Serial    string `json:"serial"`
	Uptime    string `json:"uptime"`
	LANIP     string `json:"lan_ip"`
	Gateway   string `json:"gateway"`
	DNS       string `json:"dns"`
	DHCPRange string `json:"dhcp_range"`
	MTU       string `json:"mtu"`
	WANMode   string `json:"wan_mode"`
	WANStatus string `json:"wan_status"`
	WANIP     string `json:"wan_ip"`
	PPPoEUser string `json:"pppoe_user"`
	PPPoEPass string `json:"pppoe_pass"`
	PONStatus string `json:"pon_status"`
	ONUState  string `json:"onu_state"`
	RxPower   string `json:"rx_power"`
	TxPower   string `json:"tx_power"`
	WiFi      []WiFi `json:"wifi"`
	Clients   []Host `json:"clients"`
	// Sumber says which fields came from form values ("form") versus the
	// model's reading of the text ("ai"), so an operator knows what to trust.
	Sumber map[string]string `json:"sumber,omitempty"`
}

// WiFi is one SSID (band) as configured.
type WiFi struct {
	Band     string `json:"band"` // 2.4 GHz | 5 GHz | ""
	SSID     string `json:"ssid"`
	Password string `json:"password"`
	Security string `json:"security"`
	Channel  string `json:"channel"`
	Enabled  string `json:"enabled"`
	Hidden   string `json:"hidden"`
}

// Host is one attached device.
type Host struct {
	Name  string `json:"name"`
	MAC   string `json:"mac"`
	IP    string `json:"ip"`
	Iface string `json:"iface"` // LAN1 | WiFi 2.4G | ...
}

var (
	reRx      = regexp.MustCompile(`(?i)(?:rx|receive[d]?|input|terima|optical\s*rx)[^\n]{0,40}?(-?\d{1,2}(?:[.,]\d{1,3})?)\s*dBm`)
	reTx      = regexp.MustCompile(`(?i)(?:tx|transmit|output|kirim|optical\s*tx)[^\n]{0,40}?(-?\d{1,2}(?:[.,]\d{1,3})?)\s*dBm`)
	reMAC     = regexp.MustCompile(`(?i)\b([0-9a-f]{2}[:-]){5}[0-9a-f]{2}\b`)
	reIPv4    = regexp.MustCompile(`\b(?:\d{1,3}\.){3}\d{1,3}\b`)
	reUser    = regexp.MustCompile(`(?i)(ppp|wan|internet|account|acc)?.*(user|name|usr|login|account)`)
	reUserBad = regexp.MustCompile(`(?i)host|device|ssid|wlan|wifi|dns|domain|admin|serial|model|loginid|frm_username|web`)
	reSSID    = regexp.MustCompile(`(?i)ssid|essid|wlan.*name|wifi.*name|network.*name`)
	reWKey    = regexp.MustCompile(`(?i)psk|passphrase|wpa.*key|key.*pass|wlan.*pass|wifi.*pass|pre.?shared|wep.*key|wl.*key`)
	reChan    = regexp.MustCompile(`(?i)channel|chan\b|kanal`)
	reSec     = regexp.MustCompile(`(?i)security|auth|encrypt|wpa|mode.*sec|beacon`)
	re5G      = regexp.MustCompile(`(?i)5\s*g|5ghz|_5|5g_|ac\b|ax\b|band.?5`)
	re24G     = regexp.MustCompile(`(?i)2[.,]?4|24g|bgn|band.?2`)

	// WAN: mode/type, status, and the WAN-side IP. All are labelled so a LAN
	// address or an unrelated status word is not mistaken for them; the WAN IP
	// is additionally only read on a WAN-ish page. Value is the LAST capture.
	reWANMode = regexp.MustCompile(`(?i)(?:connection\s*(?:type|mode)|tipe\s*koneksi|wan\s*mode|mode\s*wan|encapsulation)[^\n]{0,25}?\b(pppoe|dhcp|ipoe|static|bridge|bridging|route|routing|dynamic|l2tp|pptp)\b`)
	reWANStat = regexp.MustCompile(`(?i)(?:connection\s*status|wan\s*status|status\s*(?:koneksi|wan|internet)|link\s*status|internet\s*status)[^\n]{0,25}?\b(connected|disconnected|up|down|online|offline|terhubung|tersambung|terputus|putus|connecting)\b`)
	reWANIP   = regexp.MustCompile(`(?i)(?:wan\s*ip|ip\s*address|alamat\s*ip|ipaddr|wan\s*address)[^\n]{0,25}?((?:\d{1,3}\.){3}\d{1,3})`)

	// PON line status and the ONU/ONT registration state. Same OLT vocabulary
	// the monitoring side uses (los/o5/dying-gasp/registered/…), always behind a
	// label so a stray keyword in body text is not read as a status.
	rePONStat = regexp.MustCompile(`(?i)(?:pon\s*(?:link\s*)?status|gpon\s*status|line\s*status|optical\s*(?:link\s*)?status|status\s*(?:pon|optik|optical))[^\n]{0,25}?\b(los|o5\s*operation|o[1-5]|operation|online|offline|up|down|registered|ranging|working|initial|standby)\b`)
	reONU     = regexp.MustCompile(`(?i)(?:onu\s*state|ont\s*state|onu\s*status|ont\s*status|registration\s*(?:state|status)|reg\s*state|auth\s*state|gpon\s*state|phase\s*state)[^\n]{0,25}?\b(working|online|offline|los|dying\s*gasp|auth\s*fail(?:ed)?|authfailed|logging|sync\s*mib|syncmib|unknown|o[1-5]|registered|unregistered|ranging|initial)\b`)

	// Network settings: LAN IP, gateway, a DNS server, MTU, and the DHCP pool.
	reLANIP     = regexp.MustCompile(`(?i)(?:lan\s*ip(?:\s*address)?|ip\s*lan|alamat\s*ip\s*lan|device\s*ip(?:\s*address)?|management\s*ip|ip\s*modem)[^\n]{0,25}?((?:\d{1,3}\.){3}\d{1,3})`)
	reGateway   = regexp.MustCompile(`(?i)(?:default\s*gateway|gateway|gerbang)[^\n]{0,25}?((?:\d{1,3}\.){3}\d{1,3})`)
	reDNS       = regexp.MustCompile(`(?i)(?:dns(?:\s*server)?(?:\s*[12])?|name\s*server|server\s*dns)[^\n]{0,40}?((?:\d{1,3}\.){3}\d{1,3})`)
	reMTU       = regexp.MustCompile(`(?i)\bmtu\b[^\n]{0,20}?(\d{3,5})`)
	reDhcpStart = regexp.MustCompile(`(?i)(?:start\s*(?:ip|address)?|ip\s*start|mulai|awal|pool\s*start|from\s*ip)[^\n]{0,20}?((?:\d{1,3}\.){3}\d{1,3})`)
	reDhcpEnd   = regexp.MustCompile(`(?i)(?:end\s*(?:ip|address)?|ip\s*end|akhir|sampai|pool\s*end|to\s*ip|hingga)[^\n]{0,20}?((?:\d{1,3}\.){3}\d{1,3})`)
)

// Extract pulls what it can from form values and text, without a model. Form
// values are exact, so they beat anything a model would guess; the text
// regexes are deliberately narrow.
func Extract(in *Inspection) Config {
	var cfg Config
	src := map[string]string{}
	set := func(field *string, v, how string, key string) {
		v = strings.TrimSpace(v)
		if v == "" || *field != "" {
			return
		}
		*field = v
		src[key] = how
	}
	wifi := map[string]*WiFi{} // keyed by band guess + page
	wifiOrder := []string{}
	wifiFor := func(pageIdx int, hint string) *WiFi {
		band := ""
		if re5G.MatchString(hint) {
			band = "5 GHz"
		} else if re24G.MatchString(hint) {
			band = "2.4 GHz"
		}
		key := band
		if key == "" {
			key = "p" + string(rune('0'+pageIdx%10))
		}
		w, ok := wifi[key]
		if !ok {
			w = &WiFi{Band: band}
			wifi[key] = w
			wifiOrder = append(wifiOrder, key)
		}
		return w
	}
	for pi, p := range in.Pages {
		lp := strings.ToLower(p.URL + " " + p.Title)
		pageIsWAN := scoreURL(p.URL) > 0 && (strings.Contains(lp, "wan") || strings.Contains(lp, "ppp") || strings.Contains(lp, "internet"))
		// Halaman WiFi dari URL/judulnya: di sini kolom password apa pun kemungkinan
		// besar kunci WiFi, bahkan bila nama field-nya tidak cocok pola reWKey.
		pageIsWiFi := strings.Contains(lp, "wlan") || strings.Contains(lp, "wifi") || strings.Contains(lp, "wireless") || strings.Contains(lp, "ssid") || strings.Contains(lp, "wl_")
		for _, i := range p.Inputs {
			id := strings.ToLower(i.Name + " " + i.ID + " " + i.Label)
			switch {
			case reSSID.MatchString(id) && i.Type != "password" && i.Type != "checkbox":
				w := wifiFor(pi, id)
				if w.SSID == "" && i.Value != "" {
					w.SSID = i.Value
					src["wifi.ssid"] = "form"
				}
			case reWKey.MatchString(id):
				w := wifiFor(pi, id)
				if w.Password == "" && i.Value != "" {
					w.Password = i.Value
					src["wifi.password"] = "form"
				}
			case reChan.MatchString(id) && i.Type == "select":
				w := wifiFor(pi, id)
				if w.Channel == "" {
					w.Channel = i.Value
				}
			case reSec.MatchString(id) && i.Type == "select":
				w := wifiFor(pi, id)
				if w.Security == "" {
					w.Security = i.Value
				}
			// Kolom password di halaman WiFi (yang BUKAN akun PPPoE) dijadikan
			// kunci WiFi — menangkap field yang namanya tak mengandung psk/key.
			case i.Type == "password" && pageIsWiFi && !pageIsWAN && !strings.Contains(id, "ppp"):
				w := wifiFor(pi, id)
				if w.Password == "" && i.Value != "" {
					w.Password = i.Value
					src["wifi.password"] = "form"
				}
			case i.Type == "password" && (pageIsWAN || strings.Contains(id, "ppp")):
				set(&cfg.PPPoEPass, i.Value, "form", "pppoe_pass")
			case reUser.MatchString(id) && !reUserBad.MatchString(id) && (pageIsWAN || strings.Contains(id, "ppp")) && i.Type != "password":
				set(&cfg.PPPoEUser, i.Value, "form", "pppoe_user")
			}
		}
		if m := reRx.FindStringSubmatch(p.Text); m != nil {
			set(&cfg.RxPower, strings.ReplaceAll(m[1], ",", ".")+" dBm", "teks", "rx_power")
		}
		if m := reTx.FindStringSubmatch(p.Text); m != nil {
			set(&cfg.TxPower, strings.ReplaceAll(m[1], ",", ".")+" dBm", "teks", "tx_power")
		}
		// WAN mode and status are labelled, so they are safe to read on any page;
		// the WAN IP only on a WAN-ish page so the LAN address is not mistaken
		// for it.
		if m := reWANMode.FindStringSubmatch(p.Text); m != nil {
			set(&cfg.WANMode, strings.ToUpper(m[1]), "teks", "wan_mode")
		}
		if m := reWANStat.FindStringSubmatch(p.Text); m != nil {
			set(&cfg.WANStatus, m[1], "teks", "wan_status")
		}
		if pageIsWAN {
			if m := reWANIP.FindStringSubmatch(p.Text); m != nil {
				set(&cfg.WANIP, m[1], "teks", "wan_ip")
			}
		}
		// PON line status and ONU/ONT registration state.
		if m := rePONStat.FindStringSubmatch(p.Text); m != nil {
			set(&cfg.PONStatus, strings.TrimSpace(m[1]), "teks", "pon_status")
		}
		if m := reONU.FindStringSubmatch(p.Text); m != nil {
			set(&cfg.ONUState, strings.TrimSpace(m[1]), "teks", "onu_state")
		}
		// Network settings: LAN IP, gateway, a DNS server, MTU, and the DHCP
		// pool (only when the page actually talks about DHCP, so two unrelated
		// addresses are not read as a range).
		if m := reLANIP.FindStringSubmatch(p.Text); m != nil {
			set(&cfg.LANIP, m[1], "teks", "lan_ip")
		}
		if m := reGateway.FindStringSubmatch(p.Text); m != nil {
			set(&cfg.Gateway, m[1], "teks", "gateway")
		}
		if m := reDNS.FindStringSubmatch(p.Text); m != nil {
			set(&cfg.DNS, m[1], "teks", "dns")
		}
		if m := reMTU.FindStringSubmatch(p.Text); m != nil {
			set(&cfg.MTU, m[1], "teks", "mtu")
		}
		if strings.Contains(strings.ToLower(p.Text), "dhcp") {
			if s, e := reDhcpStart.FindStringSubmatch(p.Text), reDhcpEnd.FindStringSubmatch(p.Text); s != nil && e != nil {
				set(&cfg.DHCPRange, s[1]+" – "+e[1], "teks", "dhcp_range")
			}
		}
		// Attached devices: any line carrying a MAC address, with the IP on
		// the same line when there is one.
		for _, line := range strings.Split(p.Text, "\n") {
			mac := reMAC.FindString(line)
			if mac == "" {
				continue
			}
			ip := reIPv4.FindString(line)
			name := strings.TrimSpace(strings.Split(line, mac)[0])
			name = strings.Trim(name, " \t|:-")
			if len(name) > 40 {
				name = name[len(name)-40:]
			}
			cfg.Clients = append(cfg.Clients, Host{Name: name, MAC: strings.ToUpper(mac), IP: ip})
		}
	}
	// One entry per MAC.
	seen := map[string]bool{}
	var hosts []Host
	for _, h := range cfg.Clients {
		if seen[h.MAC] {
			continue
		}
		seen[h.MAC] = true
		hosts = append(hosts, h)
	}
	cfg.Clients = hosts
	sort.Strings(wifiOrder)
	for _, k := range wifiOrder {
		w := wifi[k]
		if w.SSID != "" || w.Password != "" {
			cfg.WiFi = append(cfg.WiFi, *w)
		}
	}
	if len(src) > 0 {
		cfg.Sumber = src
	}
	return cfg
}

// Merge fills the blanks of a with b and marks where each value came from.
// a is the exact reading (form values), b the model's; b never overrides a.
func Merge(a, b Config) Config {
	if a.Sumber == nil {
		a.Sumber = map[string]string{}
	}
	fill := func(dst *string, v string, key string) {
		if strings.TrimSpace(*dst) == "" && strings.TrimSpace(v) != "" {
			*dst = strings.TrimSpace(v)
			a.Sumber[key] = "ai"
		}
	}
	fill(&a.Model, b.Model, "model")
	fill(&a.Firmware, b.Firmware, "firmware")
	fill(&a.Serial, b.Serial, "serial")
	fill(&a.Uptime, b.Uptime, "uptime")
	fill(&a.LANIP, b.LANIP, "lan_ip")
	fill(&a.Gateway, b.Gateway, "gateway")
	fill(&a.DNS, b.DNS, "dns")
	fill(&a.DHCPRange, b.DHCPRange, "dhcp_range")
	fill(&a.MTU, b.MTU, "mtu")
	fill(&a.WANMode, b.WANMode, "wan_mode")
	fill(&a.WANStatus, b.WANStatus, "wan_status")
	fill(&a.WANIP, b.WANIP, "wan_ip")
	fill(&a.PPPoEUser, b.PPPoEUser, "pppoe_user")
	fill(&a.PPPoEPass, b.PPPoEPass, "pppoe_pass")
	fill(&a.PONStatus, b.PONStatus, "pon_status")
	fill(&a.ONUState, b.ONUState, "onu_state")
	fill(&a.RxPower, b.RxPower, "rx_power")
	fill(&a.TxPower, b.TxPower, "tx_power")
	if len(a.WiFi) == 0 {
		a.WiFi = b.WiFi
		if len(b.WiFi) > 0 {
			a.Sumber["wifi"] = "ai"
		}
	} else {
		// Same band: let the model add what the form did not show.
		for i := range a.WiFi {
			for _, bw := range b.WiFi {
				if bw.Band != "" && bw.Band == a.WiFi[i].Band || (bw.SSID != "" && bw.SSID == a.WiFi[i].SSID) {
					if a.WiFi[i].Channel == "" {
						a.WiFi[i].Channel = bw.Channel
					}
					if a.WiFi[i].Security == "" {
						a.WiFi[i].Security = bw.Security
					}
					if a.WiFi[i].Enabled == "" {
						a.WiFi[i].Enabled = bw.Enabled
					}
					if a.WiFi[i].Band == "" {
						a.WiFi[i].Band = bw.Band
					}
				}
			}
		}
	}
	if len(a.Clients) == 0 {
		a.Clients = b.Clients
		if len(b.Clients) > 0 {
			a.Sumber["clients"] = "ai"
		}
	} else {
		// Names and interfaces from the model, keyed by MAC.
		byMAC := map[string]Host{}
		for _, h := range b.Clients {
			byMAC[strings.ToUpper(h.MAC)] = h
		}
		for i := range a.Clients {
			if bh, ok := byMAC[a.Clients[i].MAC]; ok {
				if a.Clients[i].Name == "" {
					a.Clients[i].Name = bh.Name
				}
				if a.Clients[i].IP == "" {
					a.Clients[i].IP = bh.IP
				}
				if a.Clients[i].Iface == "" {
					a.Clients[i].Iface = bh.Iface
				}
			}
		}
	}
	if len(a.Sumber) == 0 {
		a.Sumber = nil
	}
	return a
}
