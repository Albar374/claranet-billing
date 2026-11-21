package bot

import (
	"context"
	"strings"
	"testing"
)

// Gelembung di atas kepala harus menyebut lawan bicaranya, bukan hanya aksi.
func TestLabelForMenyebutLawanBicara(t *testing.T) {
	cases := []struct{ kind, detail, want string }{
		{ActWrite, "Budi", "menyusun jawaban untuk Budi"},
		{ActRead, "Budi", "membaca pesan Budi"},
		{ActSend, "Budi", "membalas Budi"},
		{ActTool, "status koneksi", "memeriksa status koneksi"},
		{ActConsult, "Sari", "bertanya ke Sari"},
		{ActWrite, "", "menyusun jawaban"},
	}
	for _, c := range cases {
		if got := labelFor(c.kind, c.detail); got != c.want {
			t.Errorf("labelFor(%q,%q) = %q, mau %q", c.kind, c.detail, got, c.want)
		}
	}
}

// Langkah pemeriksaan alat ikut menyebut pelanggan yang sedang dilayani, jadi
// gelembungnya berbunyi "memeriksa status koneksi untuk A", bukan nama alat saja.
func TestMarkTurnAlatMenyebutPelanggan(t *testing.T) {
	e := &Engine{} // hub nil: broadcast aman, hanya actState yang diisi
	ctx := withAgentTurn(context.Background(), 7, "Utama")
	setTurnCustomer(ctx, "Budi")
	e.markTurn(ctx, ActTool, "status koneksi")

	var label string
	for _, st := range e.AgentStates() {
		if st.AgentID == 7 {
			label = st.Label
		}
	}
	if !strings.Contains(label, "status koneksi") || !strings.Contains(label, "Budi") {
		t.Fatalf("label = %q, harus memuat alat dan nama pelanggan", label)
	}
}

// Tanpa pelanggan di giliran (mis. jalur petugas), label alat tetap apa adanya.
func TestMarkTurnAlatTanpaPelanggan(t *testing.T) {
	e := &Engine{}
	ctx := withAgentTurn(context.Background(), 9, "Teknisi")
	e.markTurn(ctx, ActTool, "status koneksi")
	for _, st := range e.AgentStates() {
		if st.AgentID == 9 && strings.Contains(st.Label, "untuk") {
			t.Fatalf("label = %q, tidak boleh menambah 'untuk' tanpa pelanggan", st.Label)
		}
	}
}
