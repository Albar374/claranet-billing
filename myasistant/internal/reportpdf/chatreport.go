// Package reportpdf renders the operator reports as PDF.
//
// It lives apart from the HTTP layer because the same PDF now has two callers
// that must not import each other: the dashboard's download endpoint, and the
// scheduler, which sends the report to a WhatsApp group on a cron. httpapi
// already imports scheduler, so a renderer left in httpapi could never be
// reached from there.
package reportpdf

import (
	"bytes"
	"math"
	"strconv"
	"strings"
	"time"

	"github.com/go-pdf/fpdf"

	"github.com/ragil/myasistant/internal/store"
)

// piePalette is the validated categorical palette (light steps) — the same hues
// the dashboard uses, as RGB. A PDF surface is always light.
var piePalette = [][3]int{
	{42, 120, 214}, {235, 104, 52}, {27, 175, 122}, {237, 161, 0},
	{232, 123, 164}, {0, 131, 0}, {74, 58, 167}, {227, 73, 72},
}

// pieChart draws a filled donut for one breakdown at (cx,cy), a title above and
// a small legend to the right. Slices are filled polygons sampled along the arc
// (go-pdf/fpdf v0.9 has no Sector), with a white hole punched for the donut.
func pieChart(pdf *fpdf.Fpdf, tr func(string) string, cx, cy, r float64, title string, list []store.Share) {
	pdf.SetFont("Helvetica", "B", 8)
	pdf.SetTextColor(20, 20, 20)
	pdf.SetXY(cx-r, cy-r-5)
	pdf.CellFormat(2*r+60, 4.5, tr(Text(title)), "", 0, "L", false, 0, "")

	total := 0
	for _, s := range list {
		total += s.Count
	}
	if total == 0 {
		pdf.SetFont("Helvetica", "", 7.5)
		pdf.SetTextColor(150, 150, 150)
		pdf.SetXY(cx-r, cy-2)
		pdf.CellFormat(2*r, 4, "-", "", 0, "L", false, 0, "")
		return
	}
	ang := -90.0 // start at top, sweep clockwise
	for i, s := range list {
		if s.Count == 0 {
			continue
		}
		c := piePalette[i%len(piePalette)]
		pdf.SetFillColor(c[0], c[1], c[2])
		sweep := float64(s.Count) * 360 / float64(total)
		pts := []fpdf.PointType{{X: cx, Y: cy}}
		steps := int(sweep/6) + 2
		for k := 0; k <= steps; k++ {
			a := (ang + sweep*float64(k)/float64(steps)) * math.Pi / 180
			pts = append(pts, fpdf.PointType{X: cx + r*math.Cos(a), Y: cy + r*math.Sin(a)})
		}
		pdf.Polygon(pts, "F")
		ang += sweep
	}
	pdf.SetFillColor(255, 255, 255)
	pdf.Circle(cx, cy, r*0.52, "F")

	lx, ly := cx+r+5, cy-r
	pdf.SetFont("Helvetica", "", 7)
	for i, s := range list {
		if s.Count == 0 {
			continue
		}
		c := piePalette[i%len(piePalette)]
		pdf.SetFillColor(c[0], c[1], c[2])
		pdf.Rect(lx, ly+0.5, 2.6, 2.6, "F")
		pdf.SetTextColor(55, 55, 55)
		pdf.SetXY(lx+3.6, ly-0.3)
		lbl := s.Label
		if rr := []rune(lbl); len(rr) > 18 {
			lbl = string(rr[:18]) + "..."
		}
		pdf.CellFormat(46, 4, tr(Text(lbl+"  "+strconv.Itoa(s.Count)+" ("+strconv.FormatFloat(s.Percent, 'f', 0, 64)+"%)")), "", 0, "L", false, 0, "")
		ly += 4.3
	}
}

// resolverWord names who closed a problem, for the PDF's detail column.
func resolverWord(r string) string {
	switch r {
	case "ai":
		return "Oleh AI"
	case "petugas":
		return "Oleh petugas"
	}
	return "Belum"
}

// ChatReport lays the chat report out: a header with the period and
// filter, the headline numbers, the six breakdowns, and the problem list.
func ChatReport(brand string, rep *store.ChatReport, loc *time.Location) ([]byte, error) {
	pdf := fpdf.New("L", "mm", "A4", "")
	tr := pdf.UnicodeTranslatorFromDescriptor("")
	pdf.SetMargins(10, 12, 10)
	pdf.SetAutoPageBreak(true, 12)
	pageW, _ := pdf.GetPageSize()
	usable := pageW - 20

	title := "Laporan Chat"
	if brand != "" {
		title = "Laporan Chat - " + brand
	}
	filterWord := map[string]string{"": "semua status", "all": "semua status", "active": "terbuka & diproses",
		store.FollowupOpen: "terbuka", store.FollowupProgress: "diproses", store.FollowupDone: "selesai"}[rep.StatusFilter]
	pdf.SetFooterFunc(func() {
		pdf.SetY(-8)
		pdf.SetFont("Helvetica", "", 7)
		pdf.SetTextColor(120, 120, 120)
		pdf.CellFormat(usable/2, 4, tr(Text("Dicetak "+time.Now().In(loc).Format("02 Jan 2006 15:04"))), "", 0, "L", false, 0, "")
		pdf.CellFormat(usable/2, 4, "Halaman "+strconv.Itoa(pdf.PageNo()), "", 0, "R", false, 0, "")
	})
	pdf.AddPage()
	pdf.SetFont("Helvetica", "B", 14)
	pdf.SetTextColor(20, 20, 20)
	pdf.CellFormat(usable, 8, tr(Text(title)), "", 1, "L", false, 0, "")
	pdf.SetFont("Helvetica", "", 9)
	pdf.SetTextColor(90, 90, 90)
	pdf.CellFormat(usable, 5, tr(Text("Periode "+PeriodLabel(rep.From, rep.To, loc)+
		"  |  Status kendala: "+filterWord)), "", 1, "L", false, 0, "")
	pdf.Ln(3)

	// Headline numbers as a two-column key/value grid.
	pct := func(part, total int) string {
		if total == 0 {
			return "0%"
		}
		return strconv.FormatFloat(float64(part)*100/float64(total), 'f', 1, 64) + "%"
	}
	kv := [][2]string{
		{"Chat masuk", strconv.Itoa(rep.Chats) + " chat, " + strconv.Itoa(rep.Incoming) + " pesan masuk"},
		{"Tertangani", strconv.Itoa(rep.Handled) + " (" + pct(rep.Handled, rep.Chats) + ")"},
		{"Tidak tertangani", strconv.Itoa(rep.Unhandled) + " (" + pct(rep.Unhandled, rep.Chats) + "), " + strconv.Itoa(rep.Unanswered) + " tanpa balasan"},
		{"Balasan", strconv.Itoa(rep.AIReplies) + " AI, " + strconv.Itoa(rep.ManualReplies) + " operator"},
		{"Eskalasi", strconv.Itoa(rep.Escalations) + " (" + strconv.Itoa(rep.OpenEscal) + " masih terbuka)"},
		{"Kendala tercatat", strconv.Itoa(rep.Problems) + " (" + strconv.Itoa(rep.ProblemsDone) + " selesai, " + strconv.Itoa(rep.ProblemsOpen) + " terbuka)"},
		{"Rata-rata penyelesaian", strconv.FormatFloat(rep.AvgResolveHour, 'f', 1, 64) + " jam"},
		{"Calon pelanggan baru", strconv.Itoa(rep.Prospects)},
		{"Area terbanyak", topAreaLine(rep)},
	}
	pdf.SetFont("Helvetica", "B", 9)
	pdf.SetTextColor(20, 20, 20)
	pdf.CellFormat(usable, 6, "Ringkasan", "", 1, "L", false, 0, "")
	pdf.SetFont("Helvetica", "", 8.5)
	colW := usable / 2
	for i := 0; i < len(kv); i += 2 {
		for j := i; j < i+2 && j < len(kv); j++ {
			pdf.SetTextColor(90, 90, 90)
			pdf.CellFormat(42, 5.5, tr(Text(kv[j][0])), "", 0, "L", false, 0, "")
			pdf.SetTextColor(20, 20, 20)
			pdf.CellFormat(colW-42, 5.5, tr(Text(kv[j][1])), "", 0, "L", false, 0, "")
		}
		pdf.Ln(-1)
	}
	pdf.Ln(3)

	// Visual summary: four donuts for the small breakdowns, two per row.
	//
	// Geometri dirapikan: tiap pie+legend dipusatkan di separuh lebarnya, jarak
	// antar-baris cukup untuk menampung legenda (sampai ~34mm untuk 8 entri)
	// supaya tidak bertumpuk, dan Y setelahnya maju sesuai tinggi blok yang
	// sebenarnya agar tabel di bawahnya tidak tertimpa.
	const (
		pieR    = 15.0 // radius pie
		pieLegW = 50.0 // jarak ke legenda + lebar teksnya
		pieTtl  = 5.0  // ruang judul di atas pie
		pieRowH = 44.0 // tinggi satu baris (> tinggi legenda)
	)
	groupW := 2*pieR + 5 + pieLegW // pie + jeda + legenda, untuk memusatkan grup
	// Sisakan seluruh blok (judul + dua baris + legenda) sebelum garis putus
	// halaman otomatis (y=198).
	if pdf.GetY()+2*pieRowH+18 > 198 {
		pdf.AddPage()
	}
	py := pdf.GetY() + 16
	half := usable / 2
	pies := []struct {
		title string
		list  []store.Share
	}{
		{"Kategori kendala", rep.ByCategory}, {"Status kendala", rep.ByStatus},
		{"Diselesaikan oleh", rep.ByResolver}, {"Perlu kunjungan", rep.ByVisit},
	}
	for i, p := range pies {
		col := float64(i % 2)
		row := float64(i / 2)
		colStart := 10 + col*half
		cx := colStart + (half-groupW)/2 + pieR // pusat grup pie+legenda di separuh ini
		cy := py + row*pieRowH + pieTtl + pieR  // judul duduk di cy-r-5, tepat di atas pie
		pieChart(pdf, tr, cx, cy, pieR, p.title, p.list)
	}
	pdf.SetY(py + 2*pieRowH + 4)

	// Breakdowns, three per row.
	sections := []struct {
		title string
		list  []store.Share
	}{
		{"Rekap per area", store.CapShares(rep.ByArea, 10, "Area lain")}, {"Jenis gangguan", rep.ByKind}, {"Kategori kendala", rep.ByCategory},
		{"Hasil pengecekan koneksi", rep.ByConn}, {"Hasil pengecekan redaman", rep.BySignal},
		{"Penyebab terbanyak", rep.Causes}, {"Perbaikan yang dilakukan", rep.Fixes},
	}
	third := usable / 3
	rowH := 4.6
	for i := 0; i < len(sections); i += 3 {
		group := sections[i:min(i+3, len(sections))]
		maxRows := 1
		for _, sec := range group {
			if n := len(sec.list); n > maxRows {
				maxRows = n
			}
		}
		if pdf.GetY()+float64(maxRows+2)*rowH > 190 {
			pdf.AddPage()
		}
		y := pdf.GetY()
		for k, sec := range group {
			x := 10 + float64(k)*third
			pdf.SetXY(x, y)
			pdf.SetFont("Helvetica", "B", 8.5)
			pdf.SetTextColor(20, 20, 20)
			pdf.CellFormat(third-4, 5.5, tr(Text(sec.title)), "B", 2, "L", false, 0, "")
			pdf.SetFont("Helvetica", "", 7.5)
			if len(sec.list) == 0 {
				pdf.SetTextColor(140, 140, 140)
				pdf.CellFormat(third-4, rowH, "-", "", 2, "L", false, 0, "")
			}
			for _, sh := range sec.list {
				pdf.SetX(x)
				pdf.SetTextColor(40, 40, 40)
				label := sh.Label
				if r := []rune(label); len(r) > 48 {
					label = string(r[:48]) + "..."
				}
				pdf.CellFormat(third-30, rowH, tr(Text(label)), "", 0, "L", false, 0, "")
				pdf.CellFormat(26, rowH, strconv.FormatFloat(sh.Percent, 'f', 1, 64)+"% ("+strconv.Itoa(sh.Count)+")", "", 2, "R", false, 0, "")
			}
		}
		pdf.SetXY(10, y+float64(maxRows+1)*rowH+4)
	}

	// Problem list.
	pdf.Ln(2)
	pdf.SetFont("Helvetica", "B", 9)
	pdf.SetTextColor(20, 20, 20)
	pdf.CellFormat(usable, 6, tr(Text("Rincian kendala ("+strconv.Itoa(len(rep.Items))+")")), "", 1, "L", false, 0, "")
	type col struct {
		head string
		w    float64
	}
	cols := []col{{"Waktu", 22}, {"Pelanggan", 34}, {"Jenis", 24}, {"Kendala", 48}, {"Penyebab", 38}, {"Pengecekan", 42}, {"Perbaikan", 40}, {"Status", 20}, {"Penyelesaian", 26}}
	sum := 0.0
	for _, c := range cols {
		sum += c.w
	}
	for i := range cols {
		cols[i].w = cols[i].w * usable / sum
	}
	const lineH = 3.6
	header := func() {
		pdf.SetFont("Helvetica", "B", 7.5)
		pdf.SetFillColor(235, 238, 242)
		pdf.SetTextColor(30, 30, 30)
		pdf.SetDrawColor(200, 204, 210)
		for _, c := range cols {
			pdf.CellFormat(c.w, 6, tr(c.head), "1", 0, "L", true, 0, "")
		}
		pdf.Ln(-1)
		pdf.SetFont("Helvetica", "", 7)
	}
	pdf.SetAutoPageBreak(false, 10)
	header()
	statusWord := func(st string) string {
		switch st {
		case store.FollowupOpen:
			return "Terbuka"
		case store.FollowupProgress:
			return "Diproses"
		case store.FollowupDone:
			return "Selesai"
		}
		return st
	}
	for i, it := range rep.Items {
		fix := it.Note
		if fix == "" {
			fix = it.Suggestion
		}
		st := statusWord(it.Status)
		if it.ResolvedAt != nil {
			st += "\n" + strconv.FormatFloat(it.Hours, 'f', 1, 64) + " jam"
		}
		pen := resolverWord(it.Resolver)
		if it.NeedsVisit {
			pen = JoinLines(pen, "Perlu kunjungan")
		}
		cells := []string{
			it.CreatedAt.In(loc).Format("02/01/06 15:04"),
			JoinLines(Dash(it.CustomerName), it.CustomerID, it.Phone),
			JoinLines(it.KindLabel, Prefixed("Area ", it.Area)),
			Dash(it.Issue), Dash(it.Cause),
			JoinLines(Dash(it.SystemCheck), strings.TrimSpace(strings.Join([]string{ConnWord(it.ConnStatus), it.Signal}, " "))),
			Dash(fix), st, pen,
		}
		maxLines := 1
		wrapped := make([][]string, len(cells))
		for j, c := range cells {
			var lines []string
			for _, para := range strings.Split(c, "\n") {
				// Latin-1 in, see followups_pdf.go: tr() output would panic SplitText.
				lines = append(lines, pdf.SplitText(Text(para), cols[j].w-2)...)
			}
			if len(lines) == 0 {
				lines = []string{""}
			}
			wrapped[j] = lines
			if len(lines) > maxLines {
				maxLines = len(lines)
			}
		}
		rowHt := float64(maxLines)*lineH + 2
		if pdf.GetY()+rowHt > 196 {
			pdf.AddPage()
			header()
		}
		x, y := pdf.GetX(), pdf.GetY()
		if i%2 == 1 {
			pdf.SetFillColor(248, 249, 251)
		} else {
			pdf.SetFillColor(255, 255, 255)
		}
		for j, lines := range wrapped {
			pdf.Rect(x, y, cols[j].w, rowHt, "FD")
			pdf.SetXY(x+1, y+1)
			for _, l := range lines {
				pdf.CellFormat(cols[j].w-2, lineH, tr(l), "", 2, "L", false, 0, "")
			}
			x += cols[j].w
		}
		pdf.SetXY(10, y+rowHt)
	}
	if len(rep.Items) == 0 {
		pdf.Ln(3)
		pdf.SetFont("Helvetica", "I", 9)
		pdf.CellFormat(usable, 6, tr("Tidak ada kendala pada periode dan filter ini."), "", 1, "L", false, 0, "")
	}
	var buf bytes.Buffer
	if err := pdf.Output(&buf); err != nil {
		return nil, err
	}
	return buf.Bytes(), nil
}

func topAreaLine(rep *store.ChatReport) string {
	if rep.TopArea == "" {
		return "-"
	}
	for _, a := range rep.ByArea {
		if a.Label == rep.TopArea {
			return rep.TopArea + " (" + strconv.Itoa(a.Count) + " kendala, " + strconv.FormatFloat(a.Percent, 'f', 1, 64) + "%)"
		}
	}
	return rep.TopArea
}

// PeriodLabel describes the report's period: the dates for a span of days,
// the clock for anything shorter.
//
// It lives here because the PDF and the dashboard must not describe the same
// report differently, and a one-hour period written as "26 Okt 2026 - 26 Okt
// 2026" tells the reader nothing about which hour.
func PeriodLabel(from, to time.Time, loc *time.Location) string {
	if loc == nil {
		loc = time.Local
	}
	f, t := from.In(loc), to.In(loc)
	if to.Sub(from) >= 24*time.Hour {
		return f.Format("02 Jan 2006") + " - " + t.Format("02 Jan 2006")
	}
	if f.YearDay() == t.YearDay() && f.Year() == t.Year() {
		return f.Format("02 Jan 2006 15:04") + " - " + t.Format("15:04")
	}
	return f.Format("02 Jan 15:04") + " - " + t.Format("02 Jan 15:04")
}

// Text keeps what the core Helvetica font can draw. Customer messages carry
// emoji and the odd non-Latin letter; those become "?" rather than a box or a
// crash, and the table stays readable.
func Text(s string) string {
	var b strings.Builder
	for _, r := range strings.TrimSpace(s) {
		switch {
		case r == '\n' || r == '\t':
			b.WriteRune(' ')
		case r < 32:
		case r < 256:
			b.WriteRune(r)
		case r == '\u2013' || r == '\u2014':
			b.WriteRune('-')
		case r == '\u2018' || r == '\u2019':
			b.WriteRune('\'')
		case r == '\u201c' || r == '\u201d':
			b.WriteRune('"')
		case r == '\u2026':
			b.WriteString("...")
		case r == '\u2265':
			b.WriteString(">=")
		case r == '\u2264':
			b.WriteString("<=")
		default:
			b.WriteRune('?')
		}
	}
	return b.String()
}

// Dash renders an empty field as "-", so a table cell is never blank in a way
// that reads as a layout fault.
func Dash(s string) string {
	if strings.TrimSpace(s) == "" {
		return "-"
	}
	return s
}

// JoinLines stacks the non-empty parts inside one table cell.
func JoinLines(parts ...string) string {
	var out []string
	for _, p := range parts {
		if strings.TrimSpace(p) != "" {
			out = append(out, p)
		}
	}
	return strings.Join(out, "\n")
}

// Prefixed labels a value, or returns "" so JoinLines drops it.
func Prefixed(prefix, v string) string {
	if strings.TrimSpace(v) == "" {
		return ""
	}
	return prefix + v
}

// ConnWord is the connection state in words.
func ConnWord(s string) string {
	switch s {
	case "online":
		return "ONLINE"
	case "offline":
		return "OFFLINE"
	}
	return "Belum dicek"
}
