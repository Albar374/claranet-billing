package modem

import (
	"context"
	"fmt"
	"net/url"
	"regexp"
	"sort"
	"strings"
	"time"

	"github.com/chromedp/chromedp"
)

// Inspect is the one-click configuration read: log in, follow the modem's own
// menu (links, frames and the page ids buried in onclick handlers), harvest
// the text and every form value on the way, and photograph the pages that
// matter. Nothing is ever clicked or submitted: navigation is by URL only, and
// URLs that smell like an action (reboot, reset, logout, apply, …) are never
// opened, so reading a modem cannot change it.

// InspectOptions bounds one inspection.
type InspectOptions struct {
	MaxPages int           // pages opened after login; 0 = 40
	MaxShots int           // screenshots kept; 0 = 8
	Budget   time.Duration // wall clock for the crawl; 0 = 130s
	// ExtraPaths are opened first, before anything the crawl discovers:
	// the profile's status and WiFi pages, or paths the operator knows.
	ExtraPaths []string
}

// InputDump is one form field as the page had it.
type InputDump struct {
	Name  string `json:"name"`
	ID    string `json:"id"`
	Type  string `json:"type"`
	Value string `json:"value"`
	Label string `json:"label"`
}

// PageDump is one page the crawl read.
type PageDump struct {
	URL    string      `json:"url"`
	Title  string      `json:"title"`
	Score  int         `json:"score"`
	Text   string      `json:"text"`
	Inputs []InputDump `json:"inputs"`
	Shot   []byte      `json:"-"`
}

// Inspection is the crawl's result.
type Inspection struct {
	BaseURL  string        `json:"base_url"`
	LoggedIn bool          `json:"logged_in"`
	Title    string        `json:"title"`
	Note     string        `json:"note"`
	Pages    []PageDump    `json:"pages"`
	Skipped  int           `json:"skipped"` // links left unopened for lack of budget
	Elapsed  time.Duration `json:"-"`
}

// Text joins every page for a model or a reader.
func (in *Inspection) Text() string {
	var b strings.Builder
	for _, p := range in.Pages {
		b.WriteString("=== ")
		b.WriteString(p.URL)
		if p.Title != "" {
			b.WriteString(" (" + p.Title + ")")
		}
		b.WriteString(" ===\n")
		b.WriteString(p.Text)
		if len(p.Inputs) > 0 {
			b.WriteString("\n-- isian form --\n")
			for _, i := range p.Inputs {
				b.WriteString(fmt.Sprintf("%s [%s] = %q\n", firstNonEmpty(i.Label, i.Name, i.ID), i.Type, i.Value))
			}
		}
		b.WriteString("\n")
	}
	return b.String()
}

// harvestScript reads one document and its same-origin frames: visible text,
// every form value (hidden ones included, they often carry the real config),
// and every URL the page knows about, including the ones ZTE and friends hide
// in onclick handlers.
const harvestScript = `(function(){
  var out = { title: document.title || '', text: [], inputs: [], links: [] };
  var urlRe = /[\w./-]+\.(?:gch|html?|asp|aspx|cgi|php|htm|jsp|lp|shtml)(?:\?[^\s"'<>)]*)?/g;
  function labelFor(doc, e){
    try {
      if (e.id) { var l = doc.querySelector('label[for="'+e.id+'"]'); if (l && l.innerText) return l.innerText.trim(); }
      var td = e.closest && e.closest('td,th,div,li,p');
      if (td) { var prev = td.previousElementSibling; if (prev && prev.innerText && prev.innerText.trim().length < 80) return prev.innerText.trim(); }
      if (e.placeholder) return e.placeholder;
    } catch(err){}
    return '';
  }
  function grab(doc, base){
    try {
      if (doc.body && doc.body.innerText) out.text.push(doc.body.innerText);
      doc.querySelectorAll('input,select,textarea').forEach(function(e){
        var t = (e.type || e.tagName).toLowerCase();
        if (t === 'submit' || t === 'button' || t === 'image' || t === 'reset' || t === 'file') return;
        var v = '';
        if (t === 'select-one' || t === 'select-multiple' || e.tagName === 'SELECT') { var o = e.options[e.selectedIndex]; v = o ? (o.text || o.value) : ''; t = 'select'; }
        else if (t === 'checkbox' || t === 'radio') { if (!e.checked) return; v = e.value || 'on'; }
        else v = e.value || '';
        if (v === '' && t !== 'password') return;
        out.inputs.push({ name: e.name || '', id: e.id || '', type: t, value: String(v).slice(0, 300), label: labelFor(doc, e) });
      });
      doc.querySelectorAll('a[href],area[href],iframe[src],frame[src]').forEach(function(e){
        var h = e.getAttribute('href') || e.getAttribute('src') || '';
        if (h && h.indexOf('javascript:') !== 0 && h.indexOf('#') !== 0) { try { out.links.push(new URL(h, base).href); } catch(err){} }
      });
      var html = doc.documentElement ? doc.documentElement.outerHTML : '';
      var m; var n = 0;
      while ((m = urlRe.exec(html)) && n < 400) { n++; try { out.links.push(new URL(m[0], base).href); } catch(err){} }
      doc.querySelectorAll('iframe,frame').forEach(function(f){ try { if (f.contentDocument) grab(f.contentDocument, f.contentDocument.baseURI || base); } catch(err){} });
    } catch(err){}
  }
  grab(document, document.baseURI);
  return out;
})()`

type harvest struct {
	Title  string      `json:"title"`
	Text   []string    `json:"text"`
	Inputs []InputDump `json:"inputs"`
	Links  []string    `json:"links"`
}

// Words that mark a URL as an action rather than a page. A crawl that opened
// one of these could log itself out at best and factory-reset the customer's
// modem at worst, so the match is deliberately broad.
var dangerWords = []string{
	"logout", "logoff", "signout", "exit", "reboot", "restart", "reset", "restore", "factory", "default",
	"upgrade", "update", "firmware", "flash", "delete", "remove", "save", "apply", "commit", "submit",
	"format", "erase", "clear", "kill", "poweroff", "shutdown", "action=", "cmd=", "do=", "op=", "wps", "ping", "trace",
}

var assetExt = regexp.MustCompile(`(?i)\.(js|css|png|jpe?g|gif|ico|svg|woff2?|ttf|eot|map|json|xml|txt|pdf|zip|bin|img)(\?|$)`)

// pageWords score a URL by how likely it is to hold configuration.
//
// The scores are relative, and that is the whole point: the queue is sorted by
// them, so a page budget spent on WiFi pages is a page budget not spent on the
// network menu. The network family used to score 1-2 against WiFi's 6, which
// meant a modem with a few wireless pages could use up the crawl before
// reaching WAN, routing or DHCP at all — the pages a technician diagnosing a
// dead connection actually needs. They now rank with the rest of the
// configuration.
var pageWords = map[string]int{
	"pppoe": 6, "ppp": 4, "wan": 6, "internet": 5, "wlan": 6, "wifi": 6, "wireless": 6, "ssid": 6, "security": 3, "radio": 3,
	"lan": 5, "dhcp": 5, "client": 4, "host": 3, "device": 3, "attached": 4, "station": 3, "terminal": 2,
	"optic": 6, "optical": 6, "pon": 5, "gpon": 5, "epon": 5, "status": 4, "info": 3, "overview": 3, "system": 2, "version": 2,
	"2.4g": 3, "5g": 3, "channel": 4, "basic": 2, "advanced": 1, "net": 2, "network": 5, "ont": 2, "ip": 1, "link": 1,
	// The network menu, by the names vendors give its pages.
	"route": 5, "routing": 5, "nat": 4, "forward": 3, "dmz": 3, "bridge": 4, "vlan": 4,
	"ipv4": 4, "ipv6": 4, "gateway": 3, "ethernet": 3, "binding": 2, "mtu": 3, "ddns": 2, "dns": 3,
}

func dangerous(u string) bool {
	l := strings.ToLower(u)
	for _, w := range dangerWords {
		if strings.Contains(l, w) {
			return true
		}
	}
	return false
}

func scoreURL(u string) int {
	l := strings.ToLower(u)
	s := 0
	for w, v := range pageWords {
		if strings.Contains(l, w) {
			s += v
		}
	}
	return s
}

func firstNonEmpty(v ...string) string {
	for _, s := range v {
		if strings.TrimSpace(s) != "" {
			return strings.TrimSpace(s)
		}
	}
	return ""
}

// Inspect runs the crawl. The session's own timeout is widened to the budget,
// because a modem menu is many pages, not one.
func (c *Checker) Inspect(ctx context.Context, t Target, p Profile, opt InspectOptions) (*Inspection, error) {
	if opt.MaxPages <= 0 {
		// Cukup dalam untuk menjangkau menu WiFi/jaringan yang bersarang,
		// bukan hanya beranda + sedikit halaman teratas. Tetap dibatasi
		// supaya satu pembacaan tidak berjam-jam, dan dangerWords tetap
		// mencegah membuka URL aksi (reboot/reset/apply/logout).
		opt.MaxPages = 40
	}
	if opt.MaxShots <= 0 {
		opt.MaxShots = 8
	}
	if opt.Budget <= 0 {
		opt.Budget = 130 * time.Second
	}
	started := time.Now()
	wide := *c
	wide.Timeout = opt.Budget + 30*time.Second
	sess, err := wide.openSession(ctx, t, p)
	if err != nil {
		base, _ := BaseURL(t, p)
		return &Inspection{BaseURL: base}, err
	}
	defer sess.close()
	in := &Inspection{BaseURL: sess.base, LoggedIn: sess.loggedIn, Title: sess.title, Note: sess.note}
	if !sess.loggedIn {
		in.Elapsed = time.Since(started)
		return in, nil
	}
	origin, _ := url.Parse(sess.base)

	seen := map[string]bool{}
	type cand struct {
		url   string
		score int
		order int
	}
	var queue []cand
	order := 0
	push := func(raw string, bonus int) {
		u, err := url.Parse(strings.TrimSpace(raw))
		if err != nil || u.Scheme == "" || origin == nil || !strings.EqualFold(u.Host, origin.Host) {
			return
		}
		u.Fragment = ""
		key := u.String()
		if seen[key] || dangerous(key) || assetExt.MatchString(u.Path) {
			return
		}
		seen[key] = true
		order++
		queue = append(queue, cand{url: key, score: scoreURL(key) + bonus, order: order})
	}
	// The page the login landed on is read as-is (""), then the operator's
	// own paths, then whatever the menu offers, best guesses first.
	for _, ep := range opt.ExtraPaths {
		if strings.TrimSpace(ep) != "" {
			push(sess.base+ep, 50)
		}
	}
	deadline := started.Add(opt.Budget)
	shots := 0
	visit := func(target string, score int) {
		if target != "" {
			if err := chromedp.Do(sess.ctx, chromedp.Navigate(target), chromedp.Sleep(1500*time.Millisecond)); err != nil {
				in.Pages = append(in.Pages, PageDump{URL: target, Score: score, Text: "(gagal dibuka: " + err.Error() + ")"})
				return
			}
		}
		cur, _ := chromedp.Run(sess.ctx, chromedp.Location())
		var h harvest
		h, err := chromedp.Run(sess.ctx, chromedp.Evaluate[harvest](harvestScript))
		pd := PageDump{URL: firstNonEmpty(cur, target), Title: h.Title, Score: score}
		if err != nil {
			pd.Text = "(gagal dibaca: " + err.Error() + ")"
			in.Pages = append(in.Pages, pd)
			return
		}
		pd.Text = c.clip(cleanText(strings.Join(h.Text, "\n")))
		pd.Inputs = h.Inputs
		if len(pd.Inputs) > 200 {
			pd.Inputs = pd.Inputs[:200]
		}
		for _, l := range h.Links {
			push(l, 0)
		}
		if shots < opt.MaxShots && (score > 0 || target == "" || len(pd.Inputs) > 0) {
			if shot, err := chromedp.Run(sess.ctx, chromedp.CaptureScreenshot()); err == nil && len(shot) > 0 {
				pd.Shot = shot
				shots++
			}
		}
		in.Pages = append(in.Pages, pd)
	}

	visit("", 1)
	for len(in.Pages) <= opt.MaxPages && len(queue) > 0 {
		if time.Now().After(deadline) {
			break
		}
		sort.SliceStable(queue, func(i, j int) bool {
			if queue[i].score != queue[j].score {
				return queue[i].score > queue[j].score
			}
			return queue[i].order < queue[j].order
		})
		next := queue[0]
		queue = queue[1:]
		if next.score <= 0 && len(in.Pages) > opt.MaxPages/2 {
			// Half the budget is enough for pages that promise nothing.
			continue
		}
		visit(next.url, next.score)
	}
	in.Skipped = len(queue)
	in.Elapsed = time.Since(started)
	return in, nil
}
