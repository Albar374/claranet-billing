package cacti

import (
	"errors"
	"strings"
	"testing"
)

const graphRoot = "https://mrtg.pgt.net.id/cacti"

// want is the one URL shape the whole feature agrees on, written out in full
// so a change to the builder has to be made on purpose.
const want24h = graphRoot + "/graph_image.php?local_graph_id=2570&rra_id=0&graph_start=-86400&graph_end=-300"

// Whatever the operator pastes into cacti.base_url, the same URL comes out:
// the root, the root with slashes, the image script, or the complete graph
// address they had in their clipboard from the browser.
func TestGraphURLAcceptsEveryShapeOfBaseURL(t *testing.T) {
	cases := []struct{ name, base string }{
		{"root", graphRoot},
		{"trailing slash", graphRoot + "/"},
		{"several trailing slashes", graphRoot + "///"},
		{"surrounding spaces", "  " + graphRoot + "  "},
		{"graph_image.php path", graphRoot + "/graph_image.php"},
		{"complete graph URL", graphRoot + "/graph_image.php?local_graph_id=9&rra_id=0&graph_start=-86400&graph_end=0"},
		{"page URL from the browser", graphRoot + "/graphs.php?action=graph_edit&id=2570"},
		{"uppercase scheme", "HTTPS://mrtg.pgt.net.id/cacti"},
		{"fragment", graphRoot + "/graph_image.php#top"},
	}
	for _, c := range cases {
		t.Run(c.name, func(t *testing.T) {
			got, err := GraphURL(c.base, "2570", 86400)
			if err != nil {
				t.Fatalf("GraphURL(%q): %v", c.base, err)
			}
			if got != want24h {
				t.Fatalf("GraphURL(%q) =\n %q\nmau\n %q", c.base, got, want24h)
			}
		})
	}
}

// Cacti at the web root, with no /cacti directory, must not grow a double
// slash or lose its host.
func TestGraphURLAtWebRoot(t *testing.T) {
	for _, base := range []string{"http://cacti.local", "http://cacti.local/", "http://cacti.local/graph_image.php"} {
		got, err := GraphURL(base, "7", 3600)
		if err != nil {
			t.Fatalf("GraphURL(%q): %v", base, err)
		}
		const want = "http://cacti.local/graph_image.php?local_graph_id=7&rra_id=0&graph_start=-3600&graph_end=-300"
		if got != want {
			t.Fatalf("GraphURL(%q) = %q, mau %q", base, got, want)
		}
	}
}

// A port and a nested path are part of plenty of real installations.
func TestGraphURLKeepsPortAndNestedPath(t *testing.T) {
	got, err := GraphURL("http://10.1.200.16:8081/monitoring/cacti/", "12", 86400)
	if err != nil {
		t.Fatal(err)
	}
	const want = "http://10.1.200.16:8081/monitoring/cacti/graph_image.php?local_graph_id=12&rra_id=0&graph_start=-86400&graph_end=-300"
	if got != want {
		t.Fatalf("got %q, mau %q", got, want)
	}
}

// The window maths is the part nobody notices when it is wrong: the graph
// still arrives, it just covers the wrong span.
func TestGraphURLWindows(t *testing.T) {
	cases := []struct {
		name    string
		seconds int
		want    string
	}{
		{"1 jam", 3600, "graph_start=-3600&graph_end=-300"},
		{"24 jam", 86400, "graph_start=-86400&graph_end=-300"},
		{"7 hari", 604800, "graph_start=-604800&graph_end=-300"},
		{"30 hari", 2592000, "graph_start=-2592000&graph_end=-300"},
	}
	for _, c := range cases {
		t.Run(c.name, func(t *testing.T) {
			got, err := GraphURL(graphRoot, "2570", c.seconds)
			if err != nil {
				t.Fatal(err)
			}
			if !strings.HasSuffix(got, c.want) {
				t.Fatalf("GraphURL(... %d) = %q, mau berakhiran %q", c.seconds, got, c.want)
			}
		})
	}
}

// graph_end is never 0. The newest polling step is usually still empty, and a
// graph that ends at "now" draws it as a drop to the floor on a healthy link.
func TestGraphURLNeverEndsAtNow(t *testing.T) {
	got, err := GraphURL(graphRoot, "2570", 86400)
	if err != nil {
		t.Fatal(err)
	}
	if strings.Contains(got, "graph_end=0") {
		t.Fatalf("graph_end=0 akan menggambar interval poll terakhir yang belum lengkap: %q", got)
	}
	if !strings.Contains(got, "rra_id=0") {
		t.Fatalf("rra_id=0 hilang, Cacti tidak lagi memilih arsip sesuai rentang: %q", got)
	}
	// image_format belongs to Client.Fetch; two owners of one parameter is how
	// they end up disagreeing.
	if strings.Contains(got, "image_format") {
		t.Fatalf("image_format ditambahkan dua kali: %q", got)
	}
}

// A range of zero is "the schedule never stored one", not a mistake worth
// failing a send over.
func TestGraphURLUnsetRangeFallsBackToOneDay(t *testing.T) {
	for _, seconds := range []int{0, -1} {
		got, err := GraphURL(graphRoot, "2570", seconds)
		if err != nil {
			t.Fatalf("rentang %d: %v", seconds, err)
		}
		if got != want24h {
			t.Fatalf("rentang %d -> %q, mau default 24 jam %q", seconds, got, want24h)
		}
	}
}

// The three mistakes an operator actually makes, each with its own words.
func TestGraphURLErrors(t *testing.T) {
	cases := []struct {
		name, base, id string
		sentinel       error
		mentions       string
	}{
		{"base kosong", "", "2570", ErrBaseURL, "kosong"},
		{"base hanya spasi", "   ", "2570", ErrBaseURL, "kosong"},
		{"base tanpa skema", "mrtg.pgt.net.id/cacti", "2570", ErrBaseURL, "https://"},
		{"base skema salah", "ftp://mrtg.pgt.net.id/cacti", "2570", ErrBaseURL, "https://"},
		{"base tanpa host", "https:///cacti", "2570", ErrBaseURL, "host"},
		{"id kosong", graphRoot, "", ErrGraphID, "kosong"},
		{"id hanya spasi", graphRoot, "  ", ErrGraphID, "kosong"},
		{"id bukan angka", graphRoot, "abc", ErrGraphID, "angka"},
		{"id setengah angka", graphRoot, "2570a", ErrGraphID, "angka"},
		{"id negatif", graphRoot, "-1", ErrGraphID, "angka"},
		{"id berisi query", graphRoot, "local_graph_id=2570", ErrGraphID, "angka"},
	}
	for _, c := range cases {
		t.Run(c.name, func(t *testing.T) {
			got, err := GraphURL(c.base, c.id, 86400)
			if err == nil {
				t.Fatalf("mau error, dapat URL %q", got)
			}
			if got != "" {
				t.Fatalf("URL ikut dikembalikan bersama error: %q", got)
			}
			if !errors.Is(err, c.sentinel) {
				t.Fatalf("error %v bukan %v", err, c.sentinel)
			}
			if !strings.Contains(err.Error(), c.mentions) {
				t.Fatalf("pesan %q tidak menyebut %q", err.Error(), c.mentions)
			}
		})
	}
}

// Someone whose Cacti sits behind HTTP Basic may have the credentials in the
// address itself; dropping them would break a configuration that worked.
func TestNormalizeBaseURLKeepsUserinfo(t *testing.T) {
	got, err := NormalizeBaseURL("https://noc:rahasia@mrtg.pgt.net.id/cacti/graph_image.php?local_graph_id=1")
	if err != nil {
		t.Fatal(err)
	}
	const want = "https://noc:rahasia@mrtg.pgt.net.id/cacti"
	if got != want {
		t.Fatalf("got %q, mau %q", got, want)
	}
}

func TestNormalizeBaseURLTrimsToTheDirectory(t *testing.T) {
	cases := map[string]string{
		graphRoot:                      graphRoot,
		graphRoot + "/":                graphRoot,
		graphRoot + "/graph_image.php": graphRoot,
		graphRoot + "/graph.php?action=view&id=1":   graphRoot,
		"http://cacti.local/graph_image.php":        "http://cacti.local",
		"http://cacti.local/a/b/graph_image.php":    "http://cacti.local/a/b",
		"https://mrtg.pgt.net.id/cacti/index.php#x": graphRoot,
	}
	for in, want := range cases {
		got, err := NormalizeBaseURL(in)
		if err != nil {
			t.Fatalf("NormalizeBaseURL(%q): %v", in, err)
		}
		if got != want {
			t.Fatalf("NormalizeBaseURL(%q) = %q, mau %q", in, got, want)
		}
	}
}
