package cacti

// Building a graph URL from parts, so the operator never has to paste one.
//
// Everything in a Cacti graph address is the same on every schedule except two
// values: which graph, and how far back. The rest — the script name, the
// archive selector, the shape of the time window — is boilerplate that is easy
// to get subtly wrong and expensive to debug, because a wrong window does not
// fail: it sends a graph that looks plausible and is not.

import (
	"errors"
	"fmt"
	"net/url"
	"path"
	"strings"
)

// DefaultRangeSeconds is the window used when a schedule stores no range at
// all (graph_range = 0, "not set"), and it is also what the old pasted URLs
// used. A missing window is not worth failing a scheduled send over; a day of
// traffic is the answer an operator who did not choose expects.
const DefaultRangeSeconds = 86400

// GraphEndOffsetSeconds ends every window five minutes before now instead of
// at now.
//
// Cacti polls on an interval (five minutes by default) and the newest step in
// the RRD is routinely still empty when the graph is rendered. Asking for
// graph_end=0 therefore draws that empty step, and the line dives to the floor
// at the right-hand edge — on a healthy network. Ending one polling interval
// back costs five minutes of history and removes the cliff.
const GraphEndOffsetSeconds = 300

// graphImageScript is the only Cacti endpoint that returns the picture itself.
const graphImageScript = "graph_image.php"

// ErrBaseURL marks an unusable cacti.base_url: empty, not parseable, or
// without an http/https scheme and a host. The HTTP layer can test for it to
// point the operator at Pengaturan rather than at the schedule form.
var ErrBaseURL = errors.New("alamat server Cacti belum benar")

// ErrGraphID marks a graph id that is blank or not a number.
var ErrGraphID = errors.New("ID grafik Cacti tidak valid")

// NormalizeBaseURL turns whatever the operator pasted into the Cacti
// installation root, e.g. "https://mrtg.pgt.net.id/cacti".
//
// It accepts the root itself, the root with any number of trailing slashes,
// and — because this is the address people actually have in their clipboard —
// a full ".../graph_image.php" path or a complete graph URL with its query
// string. In those last two cases the file name, the query and the fragment
// are dropped and the directory is kept. Userinfo is preserved: an
// installation behind HTTP Basic may legitimately be configured that way.
func NormalizeBaseURL(rawBase string) (string, error) {
	raw := strings.TrimSpace(rawBase)
	if raw == "" {
		return "", fmt.Errorf("%w: alamat server Cacti (cacti.base_url) masih kosong. Isi di Pengaturan › Cacti, contoh https://mrtg.pgt.net.id/cacti", ErrBaseURL)
	}
	u, err := url.Parse(raw)
	if err != nil {
		return "", fmt.Errorf("%w: %q tidak bisa dibaca sebagai alamat (%v)", ErrBaseURL, raw, err)
	}
	scheme := strings.ToLower(u.Scheme)
	if scheme != "http" && scheme != "https" {
		return "", fmt.Errorf("%w: %q harus diawali http:// atau https://, contoh https://mrtg.pgt.net.id/cacti", ErrBaseURL, raw)
	}
	if u.Host == "" {
		return "", fmt.Errorf("%w: %q tidak punya nama host, contoh https://mrtg.pgt.net.id/cacti", ErrBaseURL, raw)
	}
	u.Scheme = scheme
	u.RawQuery = ""
	u.ForceQuery = false
	u.Fragment = ""
	u.RawFragment = ""
	u.Path = baseDir(u.Path)
	u.RawPath = ""
	u.Opaque = ""
	return strings.TrimSuffix(u.String(), "/"), nil
}

// baseDir reduces a pasted path to the directory Cacti is installed in. A path
// whose last segment looks like a file — it has an extension, which in
// practice means graph_image.php, graph.php or graphs.php — loses that
// segment; trailing slashes are dropped either way.
func baseDir(p string) string {
	p = strings.TrimSpace(p)
	if p == "" || p == "/" {
		return ""
	}
	hadLeadingSlash := strings.HasPrefix(p, "/")
	trimmed := strings.TrimRight(p, "/")
	if trimmed == "" {
		return ""
	}
	if last := path.Base(trimmed); strings.Contains(last, ".") && !strings.HasSuffix(p, "/") {
		trimmed = path.Dir(trimmed)
		if trimmed == "." || trimmed == "/" {
			return ""
		}
	}
	if hadLeadingSlash && !strings.HasPrefix(trimmed, "/") {
		trimmed = "/" + trimmed
	}
	return strings.TrimSuffix(trimmed, "/")
}

// GraphURL builds the image URL for one graph on the configured server.
//
//	<base>/graph_image.php?local_graph_id=<id>&rra_id=0&graph_start=-<range>&graph_end=-300
//
// rra_id=0 is not a placeholder and not a guess: Cacti's own documentation for
// graph_image.php describes rra_id=0 as "pick the RRA that best fits the
// requested timespan", which is exactly what a configurable window needs. A
// fixed rra_id (1 = daily, 2 = weekly …) would pin every schedule to one
// archive's resolution and silently ignore graph_start.
//
// A rangeSeconds of zero or less means the schedule never stored a window and
// falls back to DefaultRangeSeconds; it is not an error. The three errors are
// the three mistakes an operator makes: an unusable base URL, a blank id, and
// an id that is not a number.
//
// image_format=png is deliberately absent — Client.Fetch adds it to any
// graph_image.php URL that does not already carry a format, and duplicating it
// here would only risk the two disagreeing later.
func GraphURL(baseURL, graphID string, rangeSeconds int) (string, error) {
	base, err := NormalizeBaseURL(baseURL)
	if err != nil {
		return "", err
	}
	id, err := normalizeGraphID(graphID)
	if err != nil {
		return "", err
	}
	if rangeSeconds <= 0 {
		rangeSeconds = DefaultRangeSeconds
	}
	// Built by hand rather than with url.Values: Encode sorts the parameters
	// alphabetically, and this exact order is what every example in the docs,
	// the test button and the live rows already use. The id is known to be
	// digits only by now, so there is nothing left to escape.
	return fmt.Sprintf("%s/%s?local_graph_id=%s&rra_id=0&graph_start=-%d&graph_end=-%d",
		base, graphImageScript, id, rangeSeconds, GraphEndOffsetSeconds), nil
}

// normalizeGraphID accepts the digits of a Cacti local_graph_id and nothing
// else. The id is kept as text everywhere so a future non-numeric id is not
// lost, but what an operator types today is a number, and "2570 " or
// "id=2570" pasted into the box must be rejected here rather than produce a
// URL Cacti answers with its own error page.
func normalizeGraphID(graphID string) (string, error) {
	id := strings.TrimSpace(graphID)
	if id == "" {
		return "", fmt.Errorf("%w: ID grafik masih kosong. Isi angka local_graph_id dari Cacti, contoh 2570", ErrGraphID)
	}
	for _, r := range id {
		if r < '0' || r > '9' {
			return "", fmt.Errorf("%w: %q bukan angka. Pakai angka local_graph_id dari Cacti, contoh 2570", ErrGraphID, id)
		}
	}
	return id, nil
}
