package httpapi

import (
	"bytes"
	"testing"
	"time"

	"github.com/ragil/myasistant/internal/reportpdf"
	"github.com/ragil/myasistant/internal/store"
)

// Accented letters, typographic dashes and emoji used to crash both exports:
// SplitText was fed cp1252 bytes and indexed a 256-entry table with U+FFFD.
func TestPDFExportsSurviveNonASCIIText(t *testing.T) {
	loc := time.FixedZone("WIB", 7*3600)
	nasty := "Café Résumé – koneksi “putus” … 📶 señor ≥ -25 dBm ° Ω"
	now := time.Now()

	rows := []*store.Followup{{
		ID: 1, CustomerName: nasty, CustomerID: "PLG-É1", Phone: "6281", Address: nasty, Area: "Zona Ñ",
		Issue: nasty, SystemCheck: nasty, Suggestion: nasty, Note: nasty, Status: store.FollowupOpen,
		Category: "gangguan", Priority: "tinggi", Signal: "-27.5 dBm", CreatedAt: now, UpdatedAt: now,
	}}
	out, err := followupsPDF("MyAsistant", "Status: "+nasty, rows, loc)
	if err != nil {
		t.Fatalf("followupsPDF: %v", err)
	}
	if !bytes.HasPrefix(out, []byte("%PDF")) {
		t.Fatalf("bukan PDF: %q", out[:8])
	}

	rep := &store.ChatReport{From: now.Add(-24 * time.Hour), To: now, StatusFilter: "all",
		ByCategory: []store.Share{{Label: nasty, Count: 1, Percent: 100}},
		Items: []store.ChatReportItem{{ID: 1, CustomerName: nasty, Area: nasty, Issue: nasty, Cause: nasty,
			SystemCheck: nasty, Suggestion: nasty, Note: nasty, Signal: "-27 dBm", Status: "open", CreatedAt: now}},
	}
	out, err = reportpdf.ChatReport("MyAsistant", rep, loc)
	if err != nil {
		t.Fatalf("reportpdf.ChatReport: %v", err)
	}
	if !bytes.HasPrefix(out, []byte("%PDF")) {
		t.Fatalf("bukan PDF: %q", out[:8])
	}
}
