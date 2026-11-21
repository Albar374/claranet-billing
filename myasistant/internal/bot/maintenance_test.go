package bot

import (
	"context"
	"strings"
	"testing"
	"time"

	"github.com/ragil/myasistant/internal/store"
)

func TestMatchMaintenanceExactAndKeyword(t *testing.T) {
	list := []*store.Maintenance{
		{ID: 1, Status: store.MaintenanceClosed, Areas: []string{"zona:Cibinong"}},
		{ID: 2, Status: store.MaintenanceActive, Areas: []string{"odp:ODP-CBN-07", "zona:Cileungsi"}},
		{ID: 3, Status: store.MaintenanceActive, Areas: []string{"melati"}},
	}
	// Exact ODP name wins, case-insensitively.
	m, area := matchMaintenance(list, customerPlaces{odps: []string{"odp-cbn-07"}, texts: []string{"odp-cbn-07"}})
	if m == nil || m.ID != 2 || area != "ODP-CBN-07" {
		t.Fatalf("odp match = %v %q", m, area)
	}
	// A zone name only matches the zone field, never the address text.
	m, _ = matchMaintenance(list, customerPlaces{texts: []string{"Jl. Raya Cileungsi 5"}})
	if m != nil {
		t.Fatalf("zona cocok lewat alamat: %v", m)
	}
	m, area = matchMaintenance(list, customerPlaces{zones: []string{"Cileungsi"}, texts: []string{"Cileungsi"}})
	if m == nil || m.ID != 2 || area != "Cileungsi" {
		t.Fatalf("zone match = %v %q", m, area)
	}
	// A bare keyword matches anywhere in the address.
	m, area = matchMaintenance(list, customerPlaces{texts: []string{"Jl. Melati 3, Cibinong"}})
	if m == nil || m.ID != 3 || area != "melati" {
		t.Fatalf("keyword match = %v %q", m, area)
	}
	// Closed maintenances and customers without places never match.
	if m, _ := matchMaintenance(list, customerPlaces{zones: []string{"Cibinong"}, texts: []string{"Cibinong"}}); m != nil {
		t.Fatal("maintenance yang sudah ditutup ikut cocok")
	}
	if m, _ := matchMaintenance(list, customerPlaces{}); m != nil {
		t.Fatal("tanpa data tempat tidak boleh cocok")
	}
}

func TestAreaRefRoundTrip(t *testing.T) {
	for _, c := range []struct{ in, kind, name string }{
		{"zona:Cibinong", "zona", "Cibinong"}, {"ODP: ODP-07", "odp", "ODP-07"}, {"olt:OLT-1", "olt", "OLT-1"}, {"melati", "", "melati"},
	} {
		k, n := store.ParseAreaRef(c.in)
		if k != c.kind || n != c.name {
			t.Errorf("%q -> %q %q", c.in, k, n)
		}
	}
	got := store.NormalizeAreas([]string{"zona:Cibinong", "ZONA: cibinong", " melati ", "", "odp:ODP-07"})
	if len(got) != 3 || got[0] != "zona:Cibinong" || got[1] != "melati" || got[2] != "odp:ODP-07" {
		t.Errorf("normalize = %v", got)
	}
}

func TestMaintenanceScheduleWording(t *testing.T) {
	loc := time.UTC
	at := time.Date(2026, 10, 25, 9, 0, 0, 0, loc)
	end := at.Add(3 * time.Hour)
	if s := maintenanceSchedule(&store.Maintenance{TimeKnown: false, StartsAt: &at, EndsAt: &end}, loc); !strings.Contains(s, "belum dapat kami sampaikan") {
		t.Errorf("waktu dirahasiakan = %q", s)
	}
	if s := maintenanceSchedule(&store.Maintenance{TimeKnown: true, StartsAt: &at, EndsAt: &end}, loc); !strings.Contains(s, "09:00") || !strings.Contains(s, "12:00") {
		t.Errorf("rentang = %q", s)
	}
	if s := maintenanceSchedule(&store.Maintenance{TimeKnown: true}, loc); !strings.Contains(s, "belum dapat") {
		t.Errorf("tanpa waktu = %q", s)
	}
}

// lastReplySystem is the system prompt of the model's most recent reply turn,
// skipping the follow-up analysis calls that run after a complaint.
func lastReplySystem(m *stubModel) string {
	for i := m.rounds() - 1; i >= 0; i-- {
		sys := m.body(i)["messages"].([]any)[0].(map[string]any)["content"].(string)
		if !strings.Contains(sys, "analis NOC") {
			return sys
		}
	}
	return ""
}

// A complaint from a customer whose billing address is in a repair area gets
// the maintenance instruction in the prompt and lands the chat in the
// audience; a billing question from the same customer does neither.
func TestMaintenanceNoticeReachesComplainingCustomer(t *testing.T) {
	model := &stubModel{script: func(round int, body map[string]any) string {
		msgs, _ := body["messages"].([]any)
		sys, _ := msgs[0].(map[string]any)["content"].(string)
		if strings.Contains(sys, "analis NOC") {
			return textReply(`{"perlu_tindak_lanjut": false}`)
		}
		return textReply("Baik kak.")
	}}
	bill := &billingStub{customer: `{"ok":true,"count":1,"terverifikasi":true,"pelanggan":[
		{"company":"a","id":7,"customer_id":"PLG-007","name":"Budi","whatsapp":"628111222",
		 "status":"active","service_status":"aktif","package":"Home 20Mbps","address":"Jl. Melati 3","zone":"Cibinong","odp":"ODP-CBN-07","olt":"OLT-CBN-1","verifikasi":"nomor_terdaftar"}]}`}
	eng, sender, dev, chat := toolFixture(t, model, bill)
	ctx := context.Background()
	end := time.Now().Add(2 * time.Hour)
	m := &store.Maintenance{Title: "Perbaikan backbone Cibinong", Areas: []string{"zona:Cibinong"}, TimeKnown: true, EndsAt: &end, Notice: "Teknisi sudah di lokasi"}
	if err := eng.db.CreateMaintenance(ctx, m); err != nil {
		t.Fatal(err)
	}

	// A question about the bill: answered normally, no maintenance talk.
	eng.HandleIncoming(ctx, dev, chat, incoming(chat, dev, "M1", "tagihan saya berapa ya?"))
	eng.WaitBackground()
	sys := model.body(0)["messages"].([]any)[0].(map[string]any)["content"].(string)
	if strings.Contains(sys, "PERBAIKAN MASSAL") {
		t.Errorf("pertanyaan tagihan mendapat blok maintenance")
	}
	if hits, _ := eng.db.ListMaintenanceHits(ctx, m.ID); len(hits) != 0 {
		t.Errorf("pertanyaan tagihan dicatat sebagai terdampak")
	}

	// A complaint: the block is there, with the schedule and the note.
	eng.HandleIncoming(ctx, dev, chat, incoming(chat, dev, "M2", "internet saya mati dari pagi"))
	eng.WaitBackground()
	sys = lastReplySystem(model)
	for _, want := range []string{"PERBAIKAN MASSAL", "Perbaikan backbone Cibinong", "Cibinong", "Perkiraan selesai", "Teknisi sudah di lokasi", "menginformasikan kembali"} {
		if !strings.Contains(sys, want) {
			t.Errorf("blok maintenance tidak memuat %q", want)
		}
	}
	hits, _ := eng.db.ListMaintenanceHits(ctx, m.ID)
	if len(hits) != 1 || hits[0].ChatID != chat.ID || hits[0].Area != "Cibinong" || hits[0].CustomerID != "PLG-007" {
		t.Fatalf("hits = %+v", hits)
	}
	// Writing again, even without complaint words, keeps the customer informed
	// and does not add a second audience row.
	eng.HandleIncoming(ctx, dev, chat, incoming(chat, dev, "M3", "jadi gimana kak?"))
	eng.WaitBackground()
	sys = lastReplySystem(model)
	if !strings.Contains(sys, "PERBAIKAN MASSAL") {
		t.Errorf("pelanggan terdampak yang menulis lagi tidak diberi tahu")
	}
	hits, _ = eng.db.ListMaintenanceHits(ctx, m.ID)
	if len(hits) != 1 || hits[0].Hits != 2 {
		t.Fatalf("hits setelah pesan ketiga = %+v", hits)
	}

	// Closing tells exactly that chat, with the placeholders filled, and a
	// second close is refused.
	before := sender.count()
	eng.SetSendDelay(-1)
	closed, queued, err := eng.CloseMaintenance(ctx, m.ID, "admin", "Halo {{nama}}, area {{area}} sudah normal ({{judul}}). Coba lagi ya.")
	if err != nil || queued != 1 || closed.Status != store.MaintenanceClosed {
		t.Fatalf("close: %v %d %+v", err, queued, closed)
	}
	eng.WaitBackground()
	if sender.count() != before+1 {
		t.Fatalf("pesan penutup terkirim %d kali", sender.count()-before)
	}
	text, src := sender.last()
	if src != store.SourceSystem || text != "Halo Budi, area Cibinong sudah normal (Perbaikan backbone Cibinong). Coba lagi ya." {
		t.Fatalf("pesan penutup = %q (%s)", text, src)
	}
	hits, _ = eng.db.ListMaintenanceHits(ctx, m.ID)
	if hits[0].NotifiedAt == nil {
		t.Errorf("pelanggan tidak ditandai sudah dikabari")
	}
	if got, _ := eng.db.MaintenanceByID(ctx, m.ID); got.Notified != 1 {
		t.Errorf("notified = %d", got.Notified)
	}
	if _, _, err := eng.CloseMaintenance(ctx, m.ID, "admin", ""); err == nil {
		t.Error("penutupan kedua harus ditolak")
	}
	// Closed: the next complaint gets no maintenance block.
	eng.HandleIncoming(ctx, dev, chat, incoming(chat, dev, "M4", "masih mati nih"))
	eng.WaitBackground()
	sys = lastReplySystem(model)
	if strings.Contains(sys, "PERBAIKAN MASSAL") {
		t.Errorf("maintenance yang sudah ditutup masih disampaikan")
	}
}

// A customer outside the area is never touched.
func TestMaintenanceIgnoresOtherAreas(t *testing.T) {
	model := &stubModel{script: func(int, map[string]any) string { return textReply("Baik kak.") }}
	bill := &billingStub{customer: `{"ok":true,"count":1,"terverifikasi":true,"pelanggan":[
		{"company":"a","id":8,"customer_id":"PLG-008","name":"Sari","whatsapp":"628111333",
		 "status":"active","service_status":"aktif","package":"Home 20Mbps","address":"Jl. Anggrek 9, Depok","zone":"Depok","verifikasi":"nomor_terdaftar"}]}`}
	eng, sender, dev, chat := toolFixture(t, model, bill)
	ctx := context.Background()
	m := &store.Maintenance{Title: "Cibinong", Areas: []string{"zona:Cibinong"}, TimeKnown: false}
	_ = eng.db.CreateMaintenance(ctx, m)
	eng.HandleIncoming(ctx, dev, chat, incoming(chat, dev, "N1", "internet mati"))
	eng.WaitBackground()
	sys := model.body(0)["messages"].([]any)[0].(map[string]any)["content"].(string)
	if strings.Contains(sys, "PERBAIKAN MASSAL") {
		t.Error("pelanggan di luar area diberi tahu maintenance")
	}
	eng.SetSendDelay(-1)
	if _, queued, _ := eng.CloseMaintenance(ctx, m.ID, "admin", ""); queued != 0 {
		t.Errorf("queued = %d, mau 0", queued)
	}
	eng.WaitBackground()
	if sender.count() != 1 {
		t.Errorf("pesan terkirim = %d, mau 1 (balasan bot saja)", sender.count())
	}
}
