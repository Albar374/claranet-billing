package scheduler

import (
	"context"
	"errors"
	"strings"
	"testing"
	"time"

	"github.com/ragil/myasistant/internal/store"
	"github.com/ragil/myasistant/internal/wa"
)

// fastScheduler is testScheduler with the inter-target pause removed. Pacing
// is a WhatsApp concern, not a correctness one, and it is asserted on its own
// in TestMultiTargetSendsArePaced rather than paid for in every case here.
func fastScheduler(t *testing.T) (*Scheduler, *fakeSender, *fakeFetcher) {
	t.Helper()
	s, send, fetch := testScheduler(t)
	s.sendDelay = 0
	return s, send, fetch
}

func threeTargets() []store.ScheduleTarget {
	return []store.ScheduleTarget{
		{JID: "12036@g.us", Name: "NOC"},
		{JID: "12037@g.us", Name: "Ops"},
		{JID: "628123@s.whatsapp.net", Name: "Budi"},
	}
}

// failingSender refuses exactly the destinations named in bad, so a test can
// put the failure in the middle of the list and watch the run carry on.
type failingSender struct {
	fakeSender
	bad map[string]error
}

func (f *failingSender) SendText(ctx context.Context, dev, toJID, text, src string) (*store.Message, error) {
	if err := f.bad[toJID]; err != nil {
		f.mu.Lock()
		f.jids = append(f.jids, toJID)
		f.mu.Unlock()
		return nil, err
	}
	return f.fakeSender.SendText(ctx, dev, toJID, text, src)
}

func (f *failingSender) SendImage(ctx context.Context, dev, toJID string, file wa.Attachment, caption, src string) (*store.Message, error) {
	if err := f.bad[toJID]; err != nil {
		f.mu.Lock()
		f.jids = append(f.jids, toJID)
		f.mu.Unlock()
		return nil, err
	}
	return f.fakeSender.SendImage(ctx, dev, toJID, file, caption, src)
}

// A three-target text schedule reaches all three, in the stored order, and
// each one is addressed by its own name from the same stored message.
func TestRunScheduleTextSendsToEveryTarget(t *testing.T) {
	ctx := context.Background()
	s, send, fetch := fastScheduler(t)

	due := time.Now().In(s.loc).Add(-time.Minute)
	sc := &store.Schedule{DeviceID: "dev1", Name: "Sapaan", Targets: threeTargets(),
		Message: "Halo {{name}}, laporan {{date}}",
		Mode:    "once", Status: "active", RunAt: &due}
	if err := s.db.CreateSchedule(ctx, sc); err != nil {
		t.Fatalf("create: %v", err)
	}
	if err := s.RunSchedule(ctx, sc.ID); err != nil {
		t.Fatalf("run: %v", err)
	}

	texts, images := send.sent()
	if texts != 3 || images != 0 {
		t.Fatalf("texts=%d images=%d, mau 3 dan 0", texts, images)
	}
	wantJIDs := []string{"12036@g.us", "12037@g.us", "628123@s.whatsapp.net"}
	for i, want := range wantJIDs {
		if send.jids[i] != want {
			t.Errorf("tujuan ke-%d = %q, mau %q", i, send.jids[i], want)
		}
	}
	date := time.Now().In(s.loc).Format("02-01-2006")
	for i, name := range []string{"NOC", "Ops", "Budi"} {
		want := "Halo " + name + ", laporan " + date
		if send.texts[i] != want {
			t.Errorf("pesan ke-%d = %q, mau %q", i, send.texts[i], want)
		}
	}
	if fetch.calls != 0 {
		t.Errorf("jadwal teks menyentuh Cacti %d kali", fetch.calls)
	}

	after, err := s.db.ScheduleByID(ctx, sc.ID)
	if err != nil {
		t.Fatal(err)
	}
	if after.Status != "done" || after.LastError != "" || after.RunCount != 1 {
		t.Fatalf("state %+v", after)
	}
}

// The whole point of preparing the graph before the loop: one fetch feeds
// every destination, so Cacti is hit once and all three groups are looking at
// the same picture.
func TestRunScheduleGraphFetchesOnceForAllTargets(t *testing.T) {
	ctx := context.Background()
	s, send, fetch := fastScheduler(t)
	_ = s.db.SetSetting(ctx, "cacti.base_url", "https://mrtg.pgt.net.id/cacti")

	due := time.Now().In(s.loc).Add(-time.Minute)
	sc := &store.Schedule{DeviceID: "dev1", Name: "Trafik Uplink", Targets: threeTargets(),
		Message: "Grafik {{name}} {{date}}", Kind: store.ScheduleKindGraph,
		GraphID: "2570", GraphRange: 86400,
		Mode: "cron", CronExpr: "0 8 * * *", Status: "active", NextRunAt: &due}
	if err := s.db.CreateSchedule(ctx, sc); err != nil {
		t.Fatalf("create: %v", err)
	}
	if err := s.RunSchedule(ctx, sc.ID); err != nil {
		t.Fatalf("run: %v", err)
	}

	if fetch.calls != 1 {
		t.Fatalf("grafik diambil %d kali untuk satu kali jalan, mau 1", fetch.calls)
	}
	texts, images := send.sent()
	if texts != 0 || images != 3 {
		t.Fatalf("texts=%d images=%d, mau 0 dan 3", texts, images)
	}
	// The same bytes, not three fetches that happened to agree.
	for i := range send.images {
		if string(send.images[i].Data) != string(send.images[0].Data) {
			t.Errorf("gambar ke-%d berbeda dari yang pertama", i)
		}
		if send.images[i].Name != send.images[0].Name {
			t.Errorf("nama berkas ke-%d = %q, mau sama dengan %q", i, send.images[i].Name, send.images[0].Name)
		}
	}
	for i, name := range []string{"NOC", "Ops", "Budi"} {
		if !strings.HasPrefix(send.capts[i], "Grafik "+name+" ") {
			t.Errorf("caption ke-%d = %q, mau diawali %q", i, send.capts[i], "Grafik "+name)
		}
	}
	// One date for the whole run: expandRunTemplate runs before the loop.
	for i := range send.capts {
		if send.capts[i][len("Grafik "):] == "" {
			continue
		}
		if got, first := captionDate(send.capts[i]), captionDate(send.capts[0]); got != first {
			t.Errorf("tanggal caption ke-%d = %q, mau sama untuk satu kali jalan (%q)", i, got, first)
		}
	}
}

func captionDate(caption string) string {
	parts := strings.Fields(caption)
	return parts[len(parts)-1]
}

// One group refusing the message must not cost the other two theirs, and
// last_error has to say which group it was.
func TestRunScheduleMiddleTargetFailureStillDeliversTheRest(t *testing.T) {
	ctx := context.Background()
	s, _, _ := fastScheduler(t)
	send := &failingSender{bad: map[string]error{
		"12037@g.us": errors.New("perangkat tidak terhubung"),
	}}
	s.mgr = send

	due := time.Now().In(s.loc).Add(-time.Minute)
	sc := &store.Schedule{DeviceID: "dev1", Name: "Sapaan", Targets: threeTargets(),
		Message: "Halo {{name}}", Mode: "once", Status: "active", RunAt: &due}
	if err := s.db.CreateSchedule(ctx, sc); err != nil {
		t.Fatalf("create: %v", err)
	}
	// A partial delivery still comes back as an error so the "jalankan
	// sekarang" button reports it; the row's status says it counts as done.
	if err := s.RunSchedule(ctx, sc.ID); err == nil {
		t.Fatal("mau error untuk pengiriman sebagian")
	}

	texts, _ := send.sent()
	if texts != 2 {
		t.Fatalf("pesan terkirim = %d, mau 2 (yang gagal cuma satu)", texts)
	}
	if send.texts[0] != "Halo NOC" || send.texts[1] != "Halo Budi" {
		t.Fatalf("yang terkirim = %q", send.texts)
	}

	after, err := s.db.ScheduleByID(ctx, sc.ID)
	if err != nil {
		t.Fatal(err)
	}
	if after.Status != "done" {
		t.Errorf("status = %q, mau done: dua dari tiga sampai, mengulang akan dobel", after.Status)
	}
	want := "1 dari 3 tujuan gagal: Ops (12037@g.us): perangkat tidak terhubung"
	if after.LastError != want {
		t.Fatalf("last_error =\n %q\nmau\n %q", after.LastError, want)
	}
}

// Nothing arrived anywhere: a once-schedule is failed and may be retried.
func TestRunScheduleAllTargetsFailingMarksOnceFailed(t *testing.T) {
	ctx := context.Background()
	s, _, _ := fastScheduler(t)
	send := &failingSender{bad: map[string]error{
		"12036@g.us":            errors.New("perangkat tidak terhubung"),
		"12037@g.us":            errors.New("grup tidak ditemukan"),
		"628123@s.whatsapp.net": errors.New("nomor tidak terdaftar"),
	}}
	s.mgr = send

	due := time.Now().In(s.loc).Add(-time.Minute)
	sc := &store.Schedule{DeviceID: "dev1", Name: "Sapaan", Targets: threeTargets(),
		Message: "Halo {{name}}", Mode: "once", Status: "active", RunAt: &due}
	if err := s.db.CreateSchedule(ctx, sc); err != nil {
		t.Fatalf("create: %v", err)
	}
	if err := s.RunSchedule(ctx, sc.ID); err == nil {
		t.Fatal("mau error")
	}
	if texts, images := send.sent(); texts != 0 || images != 0 {
		t.Fatalf("texts=%d images=%d", texts, images)
	}

	after, err := s.db.ScheduleByID(ctx, sc.ID)
	if err != nil {
		t.Fatal(err)
	}
	if after.Status != "failed" {
		t.Errorf("status = %q, mau failed", after.Status)
	}
	if !strings.HasPrefix(after.LastError, "3 dari 3 tujuan gagal: ") {
		t.Fatalf("last_error = %q", after.LastError)
	}
	for _, want := range []string{"NOC (12036@g.us): perangkat tidak terhubung",
		"Ops (12037@g.us): grup tidak ditemukan",
		"Budi (628123@s.whatsapp.net): nomor tidak terdaftar"} {
		if !strings.Contains(after.LastError, want) {
			t.Errorf("last_error tidak menyebut %q: %q", want, after.LastError)
		}
	}
}

// A cron schedule stays active whether every destination failed or none did,
// and keeps its place in the queue for the next tick.
func TestRunScheduleAllTargetsFailingKeepsCronActive(t *testing.T) {
	ctx := context.Background()
	s, _, _ := fastScheduler(t)
	send := &failingSender{bad: map[string]error{
		"12036@g.us":            errors.New("perangkat tidak terhubung"),
		"12037@g.us":            errors.New("perangkat tidak terhubung"),
		"628123@s.whatsapp.net": errors.New("perangkat tidak terhubung"),
	}}
	s.mgr = send

	due := time.Now().In(s.loc).Add(-time.Minute)
	sc := &store.Schedule{DeviceID: "dev1", Name: "Harian", Targets: threeTargets(),
		Message: "Halo", Mode: "cron", CronExpr: "*/5 * * * *", Status: "active", NextRunAt: &due}
	if err := s.db.CreateSchedule(ctx, sc); err != nil {
		t.Fatal(err)
	}
	if err := s.RunSchedule(ctx, sc.ID); err == nil {
		t.Fatal("mau error")
	}
	after, err := s.db.ScheduleByID(ctx, sc.ID)
	if err != nil {
		t.Fatal(err)
	}
	if after.Status != "active" {
		t.Fatalf("jadwal cron harus tetap aktif, dapat %q", after.Status)
	}
	if after.NextRunAt == nil || !after.NextRunAt.After(time.Now().In(s.loc).Add(-time.Second)) {
		t.Fatalf("next_run_at tidak dimajukan: %v", after.NextRunAt)
	}
}

// A graph that cannot be fetched sends nothing to anyone -- the guarantee the
// single-target path already made, now for a list of groups -- and records the
// fetch error itself, not a per-target summary of sends that never happened.
func TestRunScheduleGraphFetchFailureSkipsEveryTarget(t *testing.T) {
	ctx := context.Background()
	s, send, fetch := fastScheduler(t)
	fetch.err = errors.New("autentikasi Cacti gagal: server membalas halaman login")

	due := time.Now().In(s.loc).Add(-time.Minute)
	sc := &store.Schedule{DeviceID: "dev1", Name: "Trafik", Targets: threeTargets(),
		Kind: store.ScheduleKindGraph, SourceURL: "http://cacti.local/g.png",
		Mode: "once", Status: "active", RunAt: &due}
	if err := s.db.CreateSchedule(ctx, sc); err != nil {
		t.Fatal(err)
	}
	if err := s.RunSchedule(ctx, sc.ID); err == nil {
		t.Fatal("mau error")
	}
	if texts, images := send.sent(); texts != 0 || images != 0 {
		t.Fatalf("ada yang terkirim meski fetch gagal: texts=%d images=%d", texts, images)
	}
	if fetch.calls != 1 {
		t.Fatalf("fetch dicoba %d kali, mau 1", fetch.calls)
	}
	after, _ := s.db.ScheduleByID(ctx, sc.ID)
	if after.Status != "failed" {
		t.Errorf("status = %q", after.Status)
	}
	if !strings.Contains(after.LastError, "autentikasi Cacti gagal") || strings.Contains(after.LastError, "dari 3") {
		t.Fatalf("last_error = %q", after.LastError)
	}
}

// A schedule saved before the targets column existed carries only target_jid,
// and must behave exactly as it did then: one send, the bare error on failure.
func TestRunScheduleLegacySingleTargetUnchanged(t *testing.T) {
	ctx := context.Background()
	s, _, _ := fastScheduler(t)
	send := &failingSender{bad: map[string]error{"628123@s.whatsapp.net": errors.New("nomor tidak terdaftar")}}
	s.mgr = send

	due := time.Now().In(s.loc).Add(-time.Minute)
	sc := &store.Schedule{DeviceID: "dev1", Name: "Lama", TargetJID: "628123@s.whatsapp.net",
		TargetName: "Budi", Message: "Halo {{name}}", Mode: "once", Status: "active", RunAt: &due}
	if err := s.db.CreateSchedule(ctx, sc); err != nil {
		t.Fatal(err)
	}
	// Physically pre-migration: no targets cell at all.
	if _, err := s.db.ExecContext(ctx, `UPDATE schedules SET targets = '' WHERE id = ?`, sc.ID); err != nil {
		t.Fatal(err)
	}
	if err := s.RunSchedule(ctx, sc.ID); err == nil {
		t.Fatal("mau error")
	}
	if len(send.jids) != 1 || send.jids[0] != "628123@s.whatsapp.net" {
		t.Fatalf("tujuan = %q", send.jids)
	}
	after, _ := s.db.ScheduleByID(ctx, sc.ID)
	if after.Status != "failed" {
		t.Errorf("status = %q", after.Status)
	}
	// No "1 dari 1" dressing on a schedule that has exactly one destination.
	if after.LastError != "nomor tidak terdaftar" {
		t.Fatalf("last_error = %q, mau pesan error apa adanya", after.LastError)
	}
}

// The pacing itself: sends are spaced, not fired in one burst. Measured with a
// short delay rather than the production two seconds so the test stays quick.
func TestMultiTargetSendsArePaced(t *testing.T) {
	ctx := context.Background()
	s, send, _ := fastScheduler(t)
	s.sendDelay = 40 * time.Millisecond

	due := time.Now().In(s.loc).Add(-time.Minute)
	sc := &store.Schedule{DeviceID: "dev1", Name: "Sapaan", Targets: threeTargets(),
		Message: "Halo", Mode: "once", Status: "active", RunAt: &due}
	if err := s.db.CreateSchedule(ctx, sc); err != nil {
		t.Fatal(err)
	}
	start := time.Now()
	if err := s.RunSchedule(ctx, sc.ID); err != nil {
		t.Fatal(err)
	}
	// Two gaps between three sends, and no pause before the first.
	if elapsed := time.Since(start); elapsed < 80*time.Millisecond {
		t.Fatalf("tiga pesan terkirim dalam %v, tanpa jeda di antaranya", elapsed)
	}
	if texts, _ := send.sent(); texts != 3 {
		t.Fatalf("texts=%d", texts)
	}
}

// The default is the production pacing, not whatever a test last set.
func TestSchedulerDefaultSendDelay(t *testing.T) {
	s, _, _ := testScheduler(t)
	if s.sendDelay != targetSendDelay {
		t.Fatalf("sendDelay default = %v, mau %v", s.sendDelay, targetSendDelay)
	}
}

// A cancelled run stops sending and says so, rather than reporting the
// destinations it never reached as delivered.
func TestRunScheduleStopsOnCancellation(t *testing.T) {
	s, send, _ := fastScheduler(t)
	s.sendDelay = time.Second

	ctx, cancel := context.WithCancel(context.Background())
	due := time.Now().In(s.loc).Add(-time.Minute)
	sc := &store.Schedule{DeviceID: "dev1", Name: "Sapaan", Targets: threeTargets(),
		Message: "Halo", Mode: "cron", CronExpr: "*/5 * * * *", Status: "active", NextRunAt: &due}
	if err := s.db.CreateSchedule(context.Background(), sc); err != nil {
		t.Fatal(err)
	}
	go func() {
		time.Sleep(50 * time.Millisecond)
		cancel()
	}()
	_ = s.RunSchedule(ctx, sc.ID)

	if texts, _ := send.sent(); texts != 1 {
		t.Fatalf("pesan terkirim = %d, mau 1 sebelum dibatalkan", texts)
	}
	// MarkScheduleRun runs on the cancelled context, so the row may not have
	// been updated; what matters is that nothing else went out.
	if len(send.jids) != 1 {
		t.Fatalf("tujuan dihubungi = %q", send.jids)
	}
}

// A row hand-edited past the cap still delivers to the first MaxScheduleTargets
// and names the rest as not sent, instead of refusing the whole run.
func TestRunScheduleClampsToTargetCap(t *testing.T) {
	ctx := context.Background()
	s, send, _ := fastScheduler(t)

	over := make([]store.ScheduleTarget, 0, store.MaxScheduleTargets+2)
	for i := 0; i < store.MaxScheduleTargets+2; i++ {
		over = append(over, store.ScheduleTarget{JID: jidN(i), Name: "G" + jidN(i)})
	}
	due := time.Now().In(s.loc).Add(-time.Minute)
	sc := &store.Schedule{DeviceID: "dev1", Name: "Banyak", Targets: over[:1],
		Message: "Halo", Mode: "once", Status: "active", RunAt: &due}
	if err := s.db.CreateSchedule(ctx, sc); err != nil {
		t.Fatal(err)
	}
	// Straight into the column, bypassing the write-time cap.
	raw := `[`
	for i, t := range over {
		if i > 0 {
			raw += ","
		}
		raw += `{"jid":"` + t.JID + `","name":"` + t.Name + `"}`
	}
	raw += `]`
	if _, err := s.db.ExecContext(ctx, `UPDATE schedules SET targets = ? WHERE id = ?`, raw, sc.ID); err != nil {
		t.Fatal(err)
	}
	if err := s.RunSchedule(ctx, sc.ID); err != nil {
		t.Fatalf("run: %v", err)
	}
	if texts, _ := send.sent(); texts != store.MaxScheduleTargets {
		t.Fatalf("pesan terkirim = %d, mau %d", texts, store.MaxScheduleTargets)
	}
}

func jidN(i int) string {
	return "1200" + string(rune('0'+i/10)) + string(rune('0'+i%10)) + "@g.us"
}
