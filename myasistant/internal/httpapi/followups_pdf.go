package httpapi

import (
	"bytes"
	"strconv"
	"strings"
	"time"

	"github.com/go-pdf/fpdf"

	"github.com/ragil/myasistant/internal/reportpdf"
	"github.com/ragil/myasistant/internal/store"
)

// maxExportRows bounds one PDF. Past this the file stops being something a
// person reads and the filters are the answer.
const maxExportRows = 2000

// describeFollowupFilter is the one line under the title that says what the
// table was filtered by, so a printed page is not mistaken for the whole list.
func describeFollowupFilter(f store.FollowupFilter, loc *time.Location) string {
	var parts []string
	switch f.Status {
	case "active":
		parts = append(parts, "Status: terbuka & diproses")
	case "":
		parts = append(parts, "Status: semua")
	case store.FollowupOpen:
		parts = append(parts, "Status: terbuka")
	case store.FollowupProgress:
		parts = append(parts, "Status: diproses")
	case store.FollowupDone:
		parts = append(parts, "Status: selesai")
	}
	if f.Category != "" {
		parts = append(parts, "Kategori: "+f.Category)
	}
	if f.Priority != "" {
		parts = append(parts, "Prioritas: "+f.Priority)
	}
	switch f.Conn {
	case "online", "offline":
		parts = append(parts, "Koneksi: "+f.Conn)
	case "none":
		parts = append(parts, "Koneksi: belum dicek")
	}
	if !f.From.IsZero() || !f.To.IsZero() {
		from, to := "awal", "sekarang"
		if !f.From.IsZero() {
			from = f.From.In(loc).Format("02/01/2006")
		}
		if !f.To.IsZero() {
			to = f.To.In(loc).Format("02/01/2006")
		}
		parts = append(parts, "Periode: "+from+" - "+to)
	}
	if q := strings.TrimSpace(f.Search); q != "" {
		parts = append(parts, "Cari: \""+q+"\"")
	}
	return strings.Join(parts, "  |  ")
}

// The PDF text helpers live in internal/reportpdf, which the scheduler also
// needs: see the package comment there. These stay as names this file already
// uses so there is one copy of each rule, not two that drift.
func pdfText(s string) string          { return reportpdf.Text(s) }
func dash(s string) string             { return reportpdf.Dash(s) }
func joinLines(parts ...string) string { return reportpdf.JoinLines(parts...) }
func prefixed(prefix, v string) string { return reportpdf.Prefixed(prefix, v) }
func connWord(s string) string         { return reportpdf.ConnWord(s) }

// followupsPDF lays the rows out as a landscape A4 table. Row height follows
// the tallest wrapped cell, and a row that would cross the bottom margin
// starts a new page with the header repeated.
func followupsPDF(brand, filterLine string, rows []*store.Followup, loc *time.Location) ([]byte, error) {
	pdf := fpdf.New("L", "mm", "A4", "")
	tr := pdf.UnicodeTranslatorFromDescriptor("")
	pdf.SetMargins(10, 12, 10)
	pdf.SetAutoPageBreak(false, 10)
	pageW, pageH := pdf.GetPageSize()
	usable := pageW - 20

	title := "Daftar Tindak Lanjut"
	if brand != "" {
		title = "Daftar Tindak Lanjut - " + brand
	}
	pdf.SetFooterFunc(func() {
		pdf.SetY(-8)
		pdf.SetFont("Helvetica", "", 7)
		pdf.SetTextColor(120, 120, 120)
		pdf.CellFormat(usable/2, 4, tr(pdfText("Dicetak "+time.Now().In(loc).Format("02 Jan 2006 15:04"))), "", 0, "L", false, 0, "")
		pdf.CellFormat(usable/2, 4, "Halaman "+strconv.Itoa(pdf.PageNo()), "", 0, "R", false, 0, "")
	})

	type col struct {
		head string
		w    float64
	}
	cols := []col{
		{"No", 8}, {"Pelanggan", 40}, {"Alamat / Area", 42}, {"Koneksi", 36},
		{"Kendala", 52}, {"Hasil pengecekan", 48}, {"Saran", 48}, {"Status", 22}, {"Waktu", 24},
	}
	sum := 0.0
	for _, c := range cols {
		sum += c.w
	}
	// Scale to the usable width so the table always fills the page.
	for i := range cols {
		cols[i].w = cols[i].w * usable / sum
	}

	const lineH = 3.6
	header := func() {
		pdf.AddPage()
		pdf.SetFont("Helvetica", "B", 13)
		pdf.SetTextColor(20, 20, 20)
		pdf.CellFormat(usable, 7, tr(pdfText(title)), "", 1, "L", false, 0, "")
		pdf.SetFont("Helvetica", "", 8)
		pdf.SetTextColor(90, 90, 90)
		pdf.CellFormat(usable, 4.5, tr(pdfText(filterLine+"  |  "+strconv.Itoa(len(rows))+" baris")), "", 1, "L", false, 0, "")
		pdf.Ln(2)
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
	header()

	for i, f := range rows {
		cells := []string{
			strconv.Itoa(i + 1),
			joinLines(dash(f.CustomerName), f.CustomerID, f.Phone),
			joinLines(dash(f.Address), prefixed("Area ", f.Area)),
			joinLines(connWord(f.ConnStatus), prefixed("IP ", f.IP), prefixed("Redaman ", f.Signal), prefixed("Terakhir ", f.LastSeen)),
			joinLines(dash(f.Issue), prefixed("Prioritas ", f.Priority)),
			dash(f.SystemCheck),
			joinLines(dash(f.Suggestion), prefixed("Catatan: ", f.Note)),
			joinLines(statusWord(f.Status), f.Category, resolvedLine(f, loc)),
			joinLines(f.UpdatedAt.In(loc).Format("02/01/06 15:04"), sourceWord(f.Source)),
		}
		// Height of the tallest cell decides the row.
		maxLines := 1
		wrapped := make([][]string, len(cells))
		for j, c := range cells {
			var lines []string
			for _, para := range strings.Split(c, "\n") {
				// SplitText decodes its argument as UTF-8 and indexes a 256-entry
				// width table by rune, so it must get the Latin-1 text, never the
				// cp1252 bytes tr() makes: those decode to U+FFFD and panic.
				lines = append(lines, pdf.SplitText(pdfText(para), cols[j].w-2)...)
			}
			if len(lines) == 0 {
				lines = []string{""}
			}
			wrapped[j] = lines
			if len(lines) > maxLines {
				maxLines = len(lines)
			}
		}
		rowH := float64(maxLines)*lineH + 2
		if pdf.GetY()+rowH > pageH-14 {
			header()
		}
		x, y := pdf.GetX(), pdf.GetY()
		if i%2 == 1 {
			pdf.SetFillColor(248, 249, 251)
		} else {
			pdf.SetFillColor(255, 255, 255)
		}
		for j, lines := range wrapped {
			pdf.Rect(x, y, cols[j].w, rowH, "FD")
			pdf.SetXY(x+1, y+1)
			for _, l := range lines {
				pdf.CellFormat(cols[j].w-2, lineH, tr(l), "", 2, "L", false, 0, "")
			}
			x += cols[j].w
		}
		pdf.SetXY(10, y+rowH)
	}
	if len(rows) == 0 {
		pdf.Ln(4)
		pdf.SetFont("Helvetica", "I", 9)
		pdf.CellFormat(usable, 6, tr("Tidak ada baris yang cocok dengan filter ini."), "", 1, "L", false, 0, "")
	}

	var buf bytes.Buffer
	if err := pdf.Output(&buf); err != nil {
		return nil, err
	}
	return buf.Bytes(), nil
}

func statusWord(s string) string {
	switch s {
	case store.FollowupOpen:
		return "Terbuka"
	case store.FollowupProgress:
		return "Diproses"
	case store.FollowupDone:
		return "Selesai"
	}
	return s
}

func sourceWord(s string) string {
	switch s {
	case "manual":
		return "Manual"
	case "escalation":
		return "Eskalasi"
	}
	return "AI"
}

func resolvedLine(f *store.Followup, loc *time.Location) string {
	if f.ResolvedAt == nil {
		return ""
	}
	s := "Selesai " + f.ResolvedAt.In(loc).Format("02/01 15:04")
	if f.ResolvedBy != "" {
		s += " oleh " + f.ResolvedBy
	}
	return s
}
