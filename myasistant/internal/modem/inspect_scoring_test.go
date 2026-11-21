package modem

import "testing"

// The queue is sorted by score, so a score is a claim about what the crawl
// should spend its page budget on. A technician diagnosing a dead connection
// needs the network menu, and it used to rank below every wireless page.
func TestNetworkPagesRankWithTheRestOfTheConfiguration(t *testing.T) {
	// A wireless URL naturally matches several words at once ("wlan" also
	// contains "lan"), so the test does not chase a ratio against it. What
	// matters is that a network page scores like configuration rather than
	// like an unknown page, which is what decides whether the crawl ever
	// opens it.
	const floor = 5
	if neutral := scoreURL("/help/index.html"); neutral >= floor {
		t.Fatalf("halaman netral justru bernilai %d; ambang tes ini tidak bermakna", neutral)
	}
	for _, u := range []string{
		"/getpage.gch?pid=1002&nextpage=net_wan_t.gch",
		"/html/network/wan.asp",
		"/net_dhcp_t.html",
		"/network/routing.html",
		"/cgi-bin/net_bridge.cgi",
	} {
		got := scoreURL(u)
		if got <= 0 {
			t.Errorf("halaman jaringan %s tidak punya skor sama sekali", u)
		}
		if got < floor {
			t.Errorf("skor %s = %d, di bawah ambang %d: halaman jaringan bisa kehabisan jatah crawl", u, got, floor)
		}
	}
	// And the action URLs stay out, whatever they are named.
	for _, u := range []string{"/net_wan_t.gch?action=save", "/network/reboot.asp", "/logout.html", "/net_ping.gch"} {
		if !dangerous(u) {
			t.Errorf("%s harus tetap dilewati", u)
		}
	}
}
