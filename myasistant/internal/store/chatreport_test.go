package store

import (
	"context"
	"path/filepath"
	"strconv"
	"testing"
	"time"
)

func TestChatReportCountsHandledAndShares(t *testing.T) {
	db, err := Open("file:"+filepath.Join(t.TempDir(), "r.db"), time.UTC)
	if err != nil {
		t.Fatal(err)
	}
	defer db.Close()
	ctx := context.Background()
	dev := &Device{Name: "CS", Status: DeviceConnected}
	_ = db.CreateDevice(ctx, dev)
	now := time.Now()
	mk := func(jid, name string, in, ai, manual int) *Chat {
		c, _ := db.EnsureChat(ctx, dev.ID, jid, name, false)
		i := 0
		for ; i < in; i++ {
			_ = db.SaveMessage(ctx, &Message{DeviceID: dev.ID, ChatID: c.ID, ChatJID: jid, WAMessageID: jid + "i" + string(rune('a'+i)), Body: "halo", Source: SourceIncoming, Timestamp: now.Add(-time.Hour)})
		}
		for j := 0; j < ai; j++ {
			_ = db.SaveMessage(ctx, &Message{DeviceID: dev.ID, ChatID: c.ID, ChatJID: jid, WAMessageID: jid + "a" + string(rune('a'+j)), FromMe: true, Body: "ok", Source: SourceAI, Timestamp: now.Add(-time.Hour)})
		}
		for k := 0; k < manual; k++ {
			_ = db.SaveMessage(ctx, &Message{DeviceID: dev.ID, ChatID: c.ID, ChatJID: jid, WAMessageID: jid + "m" + string(rune('a'+k)), FromMe: true, Body: "ok", Source: SourceManual, Timestamp: now.Add(-time.Hour)})
		}
		return c
	}
	a := mk("1@s.whatsapp.net", "A", 2, 1, 0) // answered, problem resolved -> handled
	b := mk("2@s.whatsapp.net", "B", 1, 1, 0) // answered, problem open -> unhandled
	_ = mk("3@s.whatsapp.net", "C", 1, 0, 0)  // never answered -> unhandled
	_ = mk("4@s.whatsapp.net", "D", 1, 0, 1)  // operator answered, nothing open -> handled
	g, _ := db.EnsureChat(ctx, dev.ID, "5@g.us", "Grup", true)
	_ = db.SaveMessage(ctx, &Message{DeviceID: dev.ID, ChatID: g.ID, ChatJID: g.JID, WAMessageID: "g1", Body: "grup", Source: SourceIncoming, Timestamp: now.Add(-time.Hour)})

	done := &Followup{ChatID: a.ID, CustomerName: "A", Area: "Cibinong", Category: "gangguan", Kind: "redaman", Cause: "Redaman -28 dBm", Issue: "mati", Signal: "-28.0 dBm", ConnStatus: "offline", Status: FollowupDone, Note: "Ganti patchcord"}
	_ = db.CreateFollowup(ctx, done)
	resolved := time.Now().Add(90 * time.Minute)
	done.ResolvedAt = &resolved
	_ = db.UpdateFollowup(ctx, done)
	_ = db.CreateFollowup(ctx, &Followup{ChatID: b.ID, CustomerName: "B", Area: "cibinong", Category: "gangguan", Issue: "LOS merah, mati total", ConnStatus: "offline", Status: FollowupOpen})
	_ = db.CreateFollowup(ctx, &Followup{ChatID: a.ID, CustomerName: "A", Category: "tagihan", Issue: "tagihan", Status: FollowupDone})
	// A problem without an area whose customer billing knows: the zone is
	// filled from the link at report time and written back.
	_ = db.UpsertCustomerLink(ctx, &CustomerLink{Phone: "628777", CustomerID: "PLG-9", Name: "Z",
		Payload: `{"pelanggan":[{"customer_id":"PLG-9","name":"Z","zone":"Cileungsi"}]}`})
	noArea := &Followup{ChatID: b.ID, CustomerName: "Z", Phone: "628777", Category: "gangguan", Issue: "lemot", Status: FollowupDone}
	_ = db.CreateFollowup(ctx, noArea)
	_ = db.CreateProspect(ctx, &Prospect{Name: "Calon", Phone: "628", Source: "ai"})

	r, err := db.ChatReportFor(ctx, now.Add(-24*time.Hour), now.Add(time.Hour), "")
	if err != nil {
		t.Fatal(err)
	}
	if r.Chats != 4 || r.Incoming != 5 || r.AIReplies != 2 || r.ManualReplies != 1 {
		t.Errorf("percakapan = %+v", r)
	}
	if r.Handled != 2 || r.Unhandled != 2 || r.Unanswered != 1 {
		t.Errorf("tertangani=%d tidak=%d tanpa balasan=%d", r.Handled, r.Unhandled, r.Unanswered)
	}
	if r.Problems != 4 || r.ProblemsDone != 3 || r.ProblemsOpen != 1 || r.Prospects != 1 {
		t.Errorf("kendala = %+v", r)
	}
	kinds := map[string]float64{}
	for _, s := range r.ByKind {
		kinds[s.Key] = s.Percent
	}
	if kinds["redaman"] != 25 || kinds["putus_total"] != 25 || kinds["lainnya"] != 25 || kinds["lambat"] != 25 {
		t.Errorf("jenis = %v", r.ByKind)
	}
	if len(r.Causes) != 1 || r.Causes[0].Label != "Redaman -28 dBm" || len(r.Fixes) != 1 || r.Fixes[0].Label != "Ganti patchcord" {
		t.Errorf("penyebab=%v perbaikan=%v", r.Causes, r.Fixes)
	}
	if len(r.Items) != 4 || r.AvgResolveHour <= 0 {
		t.Errorf("items=%d avg=%v", len(r.Items), r.AvgResolveHour)
	}
	// Areas fold case, the unknown bucket goes last, and the top area is named.
	if r.TopArea != "Cibinong" || len(r.ByArea) != 3 || r.ByArea[0].Count != 2 || r.ByArea[0].Percent != 50 || r.ByArea[1].Label != "Cileungsi" || r.ByArea[2].Label != "Tidak diketahui" {
		t.Errorf("area = %q %v", r.TopArea, r.ByArea)
	}
	if got, _ := db.FollowupByID(ctx, noArea.ID); got.Area != "Cileungsi" {
		t.Errorf("area tidak ditulis balik: %q", got.Area)
	}
	sig := map[string]int{}
	for _, s := range r.BySignal {
		sig[s.Key] = s.Count
	}
	if sig["buruk"] != 1 {
		t.Errorf("redaman = %v", r.BySignal)
	}

	// The status filter narrows the problems section only: the conversation
	// tiles keep seeing the open problem that makes chat B unhandled.
	onlyDone, err := db.ChatReportFor(ctx, now.Add(-24*time.Hour), now.Add(time.Hour), FollowupDone)
	if err != nil {
		t.Fatal(err)
	}
	if onlyDone.Problems != 3 || onlyDone.ProblemsOpen != 0 || len(onlyDone.Items) != 3 || onlyDone.Handled != 2 || onlyDone.Unhandled != 2 {
		t.Errorf("filter selesai = %+v", onlyDone)
	}
	open, _ := db.ChatReportFor(ctx, now.Add(-24*time.Hour), now.Add(time.Hour), "active")
	if open.Problems != 1 || len(open.ByKind) != 1 || open.ByKind[0].Key != "putus_total" || open.ByKind[0].Percent != 100 {
		t.Errorf("filter terbuka = %+v", open.ByKind)
	}
}

func TestChatReportResolverAndVisit(t *testing.T) {
	db, err := Open("file:"+filepath.Join(t.TempDir(), "rv.db"), time.UTC)
	if err != nil {
		t.Fatal(err)
	}
	defer db.Close()
	ctx := context.Background()
	dev := &Device{Name: "CS", Status: DeviceConnected}
	_ = db.CreateDevice(ctx, dev)
	c, _ := db.EnsureChat(ctx, dev.ID, "1@s.whatsapp.net", "A", false)

	// AI auto-close records resolved_by "pelanggan"; a manual close records the
	// operator; an open row is nobody's yet. Visit flag rides along.
	_ = db.CreateFollowup(ctx, &Followup{ChatID: c.ID, Category: "gangguan", Issue: "a", Status: FollowupDone, ResolvedBy: "pelanggan", NeedsVisit: false})
	_ = db.CreateFollowup(ctx, &Followup{ChatID: c.ID, Category: "gangguan", Issue: "b", Status: FollowupDone, ResolvedBy: "andi", NeedsVisit: true})
	_ = db.CreateFollowup(ctx, &Followup{ChatID: c.ID, Category: "gangguan", Issue: "c", Status: FollowupOpen, NeedsVisit: true})

	now := time.Now()
	r, err := db.ChatReportFor(ctx, now.Add(-24*time.Hour), now.Add(time.Hour), "")
	if err != nil {
		t.Fatal(err)
	}
	res := map[string]int{}
	for _, s := range r.ByResolver {
		res[s.Key] = s.Count
	}
	if res["ai"] != 1 || res["petugas"] != 1 || res["belum"] != 1 {
		t.Errorf("by_resolver = %v", r.ByResolver)
	}
	vis := map[string]int{}
	for _, s := range r.ByVisit {
		vis[s.Key] = s.Count
	}
	if vis["perlu"] != 2 || vis["jauh"] != 1 {
		t.Errorf("by_visit = %v", r.ByVisit)
	}
	// The derived fields reach each item (and needs_visit round-tripped the DB).
	seen := map[string]ChatReportItem{}
	for _, it := range r.Items {
		seen[it.Issue] = it
	}
	if seen["a"].Resolver != "ai" || seen["b"].Resolver != "petugas" || seen["c"].Resolver != "belum" {
		t.Errorf("resolver per item salah: a=%q b=%q c=%q", seen["a"].Resolver, seen["b"].Resolver, seen["c"].Resolver)
	}
	if seen["a"].NeedsVisit || !seen["b"].NeedsVisit || !seen["c"].NeedsVisit {
		t.Errorf("needs_visit per item salah: %+v", seen)
	}
}

func TestClassifyKindFromText(t *testing.T) {
	for _, c := range []struct {
		f    Followup
		want string
	}{
		{Followup{Issue: "internet mati, lampu LOS merah"}, "putus_total"},
		{Followup{Issue: "lemot banget dari kemarin"}, "lambat"},
		{Followup{SystemCheck: "ONU hidup, redaman -27.4 dBm"}, "redaman"},
		{Followup{Issue: "pppoe tidak naik"}, "pppoe"},
		{Followup{Category: "tagihan", Issue: "tagihan"}, "lainnya"},
		{Followup{Kind: "kabel", Issue: "mati total"}, "kabel"},
		{Followup{Issue: "x", Signal: "-29 dBm"}, "redaman"},
	} {
		if got := ClassifyKind(&c.f); got != c.want {
			t.Errorf("%+v -> %q, mau %q", c.f, got, c.want)
		}
	}
}

func TestCapSharesFoldsTheTail(t *testing.T) {
	var list []Share
	for i := 0; i < 14; i++ {
		list = append(list, Share{Key: "a" + strconv.Itoa(i), Label: "A" + strconv.Itoa(i), Count: 14 - i, Percent: 5})
	}
	list = append(list, Share{Key: "tidak diketahui", Label: "Tidak diketahui", Count: 3, Percent: 10})
	got := CapShares(list, 10, "Area lain")
	if len(got) != 12 || got[10].Label != "Area lain (4 area)" || got[10].Count != 1+2+3+4 || got[10].Percent != 20 || got[11].Key != "tidak diketahui" {
		t.Errorf("cap = %v", got)
	}
	if short := CapShares(list[:5], 10, "x"); len(short) != 5 {
		t.Errorf("daftar pendek diubah: %v", short)
	}
}
