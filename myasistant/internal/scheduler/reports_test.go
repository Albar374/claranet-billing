package scheduler

import (
	"context"
	"errors"
	"io"
	"log/slog"
	"net/http"
	"net/http/httptest"
	"strings"
	"sync/atomic"
	"testing"
	"time"

	"github.com/ragil/myasistant/internal/ai"
	"github.com/ragil/myasistant/internal/bot"
	"github.com/ragil/myasistant/internal/store"
)

// fakeModel stands in for the summarising model: a local HTTP server, so a
// report run exercises the real bot.Engine path without a network, a key or a
// real model. Groups named in bad get a refusal instead of a summary, which is
// how a test puts a failing source in the middle of a job's list.
type fakeModel struct {
	srv   *httptest.Server
	calls int32
	bad   map[string]bool
}

func newFakeModel(t *testing.T, bad ...string) *fakeModel {
	t.Helper()
	m := &fakeModel{bad: map[string]bool{}}
	for _, b := range bad {
		m.bad[b] = true
	}
	m.srv = httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		atomic.AddInt32(&m.calls, 1)
		body, _ := io.ReadAll(r.Body)
		for name := range m.bad {
			// The prompt travels as JSON, so the quotes around the group
			// name arrive escaped.
			if strings.Contains(string(body), `Percakapan \"`+name+`\"`) {
				// 401 is the one status the client does not retry, so the
				// failure is immediate and the test stays fast.
				w.WriteHeader(http.StatusUnauthorized)
				_, _ = w.Write([]byte(`{"error":"kunci API ditolak"}`))
				return
			}
		}
		_, _ = w.Write([]byte(`{"choices":[{"message":{"content":"Ringkasan uji."}}]}`))
	}))
	t.Cleanup(m.srv.Close)
	return m
}

func (m *fakeModel) count() int { return int(atomic.LoadInt32(&m.calls)) }

// reportScheduler is fastScheduler with a summarising engine attached.
func reportScheduler(t *testing.T, model *fakeModel) (*Scheduler, *fakeSender) {
	t.Helper()
	s, send, _ := fastScheduler(t)
	log := slog.New(slog.NewTextHandler(io.Discard, nil))
	s.engine = bot.New(s.db, ai.New(model.srv.URL, "kunci-uji", "model-uji", log), nil, nil, log)
	return s, send
}

// seedGroup creates a group chat with two messages inside the report window.
func seedGroup(t *testing.T, s *Scheduler, jid, name string) {
	t.Helper()
	ctx := context.Background()
	c, err := s.db.EnsureChat(ctx, "dev1", jid, name, true)
	if err != nil {
		t.Fatalf("ensure chat %s: %v", jid, err)
	}
	for i := 0; i < 2; i++ {
		m := &store.Message{DeviceID: "dev1", ChatID: c.ID, ChatJID: jid,
			WAMessageID: jid + "-" + string(rune('a'+i)), SenderJID: "628999@s.whatsapp.net",
			SenderName: "Teknisi", Body: "Pesan uji", Source: store.SourceIncoming,
			Timestamp: time.Now().Add(-time.Hour)}
		if err := s.db.SaveMessage(ctx, m); err != nil {
			t.Fatalf("save message: %v", err)
		}
	}
}

func threeSources() []store.Target {
	return []store.Target{
		{JID: "12036@g.us", Name: "NOC"},
		{JID: "12037@g.us", Name: "Ops"},
		{JID: "12038@g.us", Name: "Lapangan"},
	}
}

func twoTargets() []store.Target {
	return []store.Target{
		{JID: "628123@s.whatsapp.net", Name: "Budi"},
		{JID: "12039@g.us", Name: "Manajemen"},
	}
}

func seedThreeGroups(t *testing.T, s *Scheduler) {
	t.Helper()
	for _, src := range threeSources() {
		seedGroup(t, s, src.JID, src.Name)
	}
}

// jidsOf returns which destinations received a message whose text names group.
func jidsOf(send *fakeSender, group string) []string {
	out := []string{}
	for i, text := range send.texts {
		if strings.HasPrefix(text, "*Laporan "+group+"*") {
			out = append(out, send.jids[i])
		}
	}
	return out
}

// Three sources produce three reports in one run -- one per group, never a
// blended digest -- and each report reaches every destination.
func TestRunReportJobThreeSourcesProduceThreeReports(t *testing.T) {
	ctx := context.Background()
	model := newFakeModel(t)
	s, send := reportScheduler(t, model)
	seedThreeGroups(t, s)

	job := &store.ReportJob{DeviceID: "dev1", Name: "Rekap harian", CronExpr: "0 17 * * *",
		WindowHours: 24, DeliverMode: "both", Enabled: true,
		Sources: threeSources(), Targets: twoTargets()}
	if err := s.db.CreateReportJob(ctx, job); err != nil {
		t.Fatalf("create: %v", err)
	}
	first, err := s.RunReportJob(ctx, job.ID)
	if err != nil {
		t.Fatalf("run: %v", err)
	}
	// The dashboard's "jalankan sekarang" shows the first group's report.
	if first == nil || first.ChatJID != "12036@g.us" {
		t.Fatalf("laporan yang dikembalikan = %+v", first)
	}

	reports, err := s.db.ListReports(ctx, store.ReportFilter{})
	if err != nil {
		t.Fatal(err)
	}
	if len(reports) != 3 {
		t.Fatalf("laporan tersimpan = %d, mau 3 (satu per grup)", len(reports))
	}
	seen := map[string]bool{}
	for _, r := range reports {
		seen[r.ChatJID] = true
		if r.JobID == nil || *r.JobID != job.ID {
			t.Errorf("laporan %d tidak terhubung ke job", r.ID)
		}
		if r.MessageCount != 2 || !r.Delivered {
			t.Errorf("laporan %s: pesan=%d delivered=%v", r.ChatJID, r.MessageCount, r.Delivered)
		}
		if r.Summary != "Ringkasan uji." {
			t.Errorf("laporan %s ringkasan = %q", r.ChatJID, r.Summary)
		}
	}
	for _, src := range threeSources() {
		if !seen[src.JID] {
			t.Errorf("tidak ada laporan untuk %s", src.JID)
		}
	}

	// One model call per source: that is what the source cap is about.
	if model.count() != 3 {
		t.Errorf("panggilan model = %d, mau 3 (satu per grup)", model.count())
	}
	// Three reports x two destinations.
	if texts, images := send.sent(); texts != 6 || images != 0 {
		t.Fatalf("texts=%d images=%d, mau 6 dan 0", texts, images)
	}
	for _, src := range threeSources() {
		got := jidsOf(send, src.Name)
		if len(got) != 2 || got[0] != "628123@s.whatsapp.net" || got[1] != "12039@g.us" {
			t.Errorf("laporan %s dikirim ke %q, mau kedua tujuan", src.Name, got)
		}
	}
}

// One source failing -- a group whose summary could not be produced -- must
// not cancel the others, and the recorded error has to name it.
func TestRunReportJobOneSourceFailingStillDeliversTheRest(t *testing.T) {
	ctx := context.Background()
	model := newFakeModel(t, "Ops")
	s, send := reportScheduler(t, model)
	seedThreeGroups(t, s)

	job := &store.ReportJob{DeviceID: "dev1", Name: "Rekap harian", CronExpr: "0 17 * * *",
		WindowHours: 24, DeliverMode: "whatsapp", Enabled: true,
		Sources: threeSources(), Targets: twoTargets()}
	if err := s.db.CreateReportJob(ctx, job); err != nil {
		t.Fatal(err)
	}
	_, err := s.RunReportJob(ctx, job.ID)
	if err == nil {
		t.Fatal("mau error untuk satu grup yang gagal")
	}
	if !strings.HasPrefix(err.Error(), "1 dari 3 grup gagal: Ops (12037@g.us): ringkas percakapan: ") {
		t.Fatalf("error = %q", err)
	}

	reports, _ := s.db.ListReports(ctx, store.ReportFilter{})
	if len(reports) != 2 {
		t.Fatalf("laporan tersimpan = %d, mau 2 (dua grup yang sehat)", len(reports))
	}
	for _, r := range reports {
		if r.ChatJID == "12037@g.us" {
			t.Errorf("grup yang gagal tetap menulis laporan: %+v", r)
		}
	}
	if texts, _ := send.sent(); texts != 4 {
		t.Fatalf("pesan terkirim = %d, mau 4 (dua grup x dua tujuan)", texts)
	}
	for _, name := range []string{"NOC", "Lapangan"} {
		if len(jidsOf(send, name)) != 2 {
			t.Errorf("laporan %s tidak sampai ke kedua tujuan", name)
		}
	}
}

// A destination refusing one group's report is named inside that group's
// entry, so the line says both which group and which reader missed out.
func TestRunReportJobTargetFailureNamesTheTarget(t *testing.T) {
	ctx := context.Background()
	model := newFakeModel(t)
	s, _ := reportScheduler(t, model)
	send := &failingSender{bad: map[string]error{"12039@g.us": errors.New("grup tidak ditemukan")}}
	s.mgr = send
	seedThreeGroups(t, s)

	job := &store.ReportJob{DeviceID: "dev1", Name: "Rekap harian", CronExpr: "0 17 * * *",
		WindowHours: 24, DeliverMode: "whatsapp", Enabled: true,
		Sources: threeSources(), Targets: twoTargets()}
	if err := s.db.CreateReportJob(ctx, job); err != nil {
		t.Fatal(err)
	}
	_, err := s.RunReportJob(ctx, job.ID)
	if err == nil {
		t.Fatal("mau error untuk tujuan yang menolak")
	}
	want := "3 dari 3 grup gagal: " +
		"NOC (12036@g.us): 1 dari 2 tujuan gagal: Manajemen (12039@g.us): grup tidak ditemukan; " +
		"Ops (12037@g.us): 1 dari 2 tujuan gagal: Manajemen (12039@g.us): grup tidak ditemukan; " +
		"Lapangan (12038@g.us): 1 dari 2 tujuan gagal: Manajemen (12039@g.us): grup tidak ditemukan"
	if err.Error() != want {
		t.Fatalf("error =\n %q\nmau\n %q", err, want)
	}
	// The reports exist and reached the destination that did answer.
	reports, _ := s.db.ListReports(ctx, store.ReportFilter{})
	if len(reports) != 3 {
		t.Fatalf("laporan tersimpan = %d, mau 3", len(reports))
	}
	for _, r := range reports {
		if !r.Delivered {
			t.Errorf("laporan %s ditandai tidak terkirim meski satu tujuan menerimanya", r.ChatJID)
		}
	}
}

// The run's clock advances once per run, not once per source, and an enabled
// cron job stays enabled whatever happened to its groups.
func TestRunReportJobTimestampsAdvanceOncePerRun(t *testing.T) {
	ctx := context.Background()
	model := newFakeModel(t, "Ops")
	s, _ := reportScheduler(t, model)
	seedThreeGroups(t, s)

	job := &store.ReportJob{DeviceID: "dev1", Name: "Rekap harian", CronExpr: "*/5 * * * *",
		WindowHours: 24, DeliverMode: "dashboard", Enabled: true, Sources: threeSources()}
	if err := s.db.CreateReportJob(ctx, job); err != nil {
		t.Fatal(err)
	}
	before := time.Now().In(s.loc)
	if _, err := s.RunReportJob(ctx, job.ID); err == nil {
		t.Fatal("mau error: satu grup gagal")
	}
	after, err := s.db.ReportJobByID(ctx, job.ID)
	if err != nil {
		t.Fatal(err)
	}
	if !after.Enabled {
		t.Error("job dimatikan oleh satu grup yang gagal")
	}
	if after.LastRunAt == nil || after.LastRunAt.Before(before.Add(-time.Second)) {
		t.Fatalf("last_run_at = %v", after.LastRunAt)
	}
	if after.NextRunAt == nil || !after.NextRunAt.After(before) {
		t.Fatalf("next_run_at = %v, mau di masa depan", after.NextRunAt)
	}
	// One advance, not three: the next run is at most one cron period away.
	if after.NextRunAt.Sub(before) > 6*time.Minute {
		t.Fatalf("next_run_at melompat %v, mau satu periode cron", after.NextRunAt.Sub(before))
	}
	last := *after.LastRunAt

	// A second run moves both stamps again, exactly once more.
	time.Sleep(10 * time.Millisecond)
	_, _ = s.RunReportJob(ctx, job.ID)
	again, _ := s.db.ReportJobByID(ctx, job.ID)
	if !again.LastRunAt.After(last) {
		t.Fatalf("last_run_at tidak bergerak pada run kedua: %v", again.LastRunAt)
	}
}

// A job saved before these columns existed -- one group, one destination --
// behaves exactly as it did then: one report, one message, one bare error.
func TestRunReportJobLegacySingleSourceSingleTarget(t *testing.T) {
	ctx := context.Background()
	model := newFakeModel(t)
	s, send := reportScheduler(t, model)
	seedGroup(t, s, "12036@g.us", "NOC")

	job := &store.ReportJob{DeviceID: "dev1", Name: "Rekap lama", CronExpr: "0 17 * * *",
		WindowHours: 24, DeliverMode: "whatsapp", Enabled: true,
		ChatJID: "12036@g.us", ChatName: "NOC", DeliverJID: "628123@s.whatsapp.net"}
	if err := s.db.CreateReportJob(ctx, job); err != nil {
		t.Fatal(err)
	}
	// Physically pre-migration: no sources or targets cells at all.
	if _, err := s.db.ExecContext(ctx,
		`UPDATE report_jobs SET sources = '', targets = '' WHERE id = ?`, job.ID); err != nil {
		t.Fatal(err)
	}
	rep, err := s.RunReportJob(ctx, job.ID)
	if err != nil {
		t.Fatalf("run: %v", err)
	}
	if rep == nil || rep.ChatJID != "12036@g.us" || rep.ChatName != "NOC" || !rep.Delivered {
		t.Fatalf("laporan = %+v", rep)
	}
	if texts, _ := send.sent(); texts != 1 {
		t.Fatalf("pesan terkirim = %d, mau 1", texts)
	}
	if send.jids[0] != "628123@s.whatsapp.net" {
		t.Fatalf("tujuan = %q", send.jids[0])
	}
	if !strings.HasPrefix(send.texts[0], "*Laporan NOC*") {
		t.Fatalf("isi pesan = %q", send.texts[0])
	}
	reports, _ := s.db.ListReports(ctx, store.ReportFilter{})
	if len(reports) != 1 {
		t.Fatalf("laporan tersimpan = %d, mau 1", len(reports))
	}

	// And when that one destination refuses, the error is the bare message:
	// no "1 dari 1" dressing on a job that has exactly one of everything.
	s.mgr = &failingSender{bad: map[string]error{"628123@s.whatsapp.net": errors.New("nomor tidak terdaftar")}}
	if _, err := s.RunReportJob(ctx, job.ID); err == nil || err.Error() != "nomor tidak terdaftar" {
		t.Fatalf("error = %v, mau pesan apa adanya", err)
	}
}

// An empty deliver_jid has always meant "send the report back to the group it
// summarises". With several sources that is per source, not one address for
// the whole run.
func TestRunReportJobEmptyDeliverJIDSendsBackToEachSource(t *testing.T) {
	ctx := context.Background()
	model := newFakeModel(t)
	s, send := reportScheduler(t, model)
	seedThreeGroups(t, s)

	job := &store.ReportJob{DeviceID: "dev1", Name: "Rekap ke grup sendiri", CronExpr: "0 17 * * *",
		WindowHours: 24, DeliverMode: "whatsapp", Enabled: true, Sources: threeSources()}
	if err := s.db.CreateReportJob(ctx, job); err != nil {
		t.Fatal(err)
	}
	if _, err := s.RunReportJob(ctx, job.ID); err != nil {
		t.Fatalf("run: %v", err)
	}
	if texts, _ := send.sent(); texts != 3 {
		t.Fatalf("pesan terkirim = %d, mau 3 (satu per grup)", texts)
	}
	for i, src := range threeSources() {
		if send.jids[i] != src.JID {
			t.Errorf("laporan ke-%d dikirim ke %q, mau grupnya sendiri %q", i, send.jids[i], src.JID)
		}
	}
}

// A job hand-edited past the source cap still reports on the first
// MaxReportSources groups instead of refusing the whole run.
func TestRunReportJobClampsToSourceCap(t *testing.T) {
	ctx := context.Background()
	model := newFakeModel(t)
	s, _ := reportScheduler(t, model)

	raw := "["
	for i := 0; i <= store.MaxReportSources; i++ {
		if i > 0 {
			raw += ","
		}
		jid := jidN(i)
		raw += `{"jid":"` + jid + `","name":"G` + jid + `"}`
		seedGroup(t, s, jid, "G"+jid)
	}
	raw += "]"

	job := &store.ReportJob{DeviceID: "dev1", Name: "Kebanyakan grup", CronExpr: "0 17 * * *",
		WindowHours: 24, DeliverMode: "dashboard", Enabled: true,
		Sources: []store.Target{{JID: jidN(0), Name: "G" + jidN(0)}}}
	if err := s.db.CreateReportJob(ctx, job); err != nil {
		t.Fatal(err)
	}
	// Straight into the column, bypassing the write-time cap.
	if _, err := s.db.ExecContext(ctx, `UPDATE report_jobs SET sources = ? WHERE id = ?`, raw, job.ID); err != nil {
		t.Fatal(err)
	}
	if _, err := s.RunReportJob(ctx, job.ID); err != nil {
		t.Fatalf("run: %v", err)
	}
	reports, _ := s.db.ListReports(ctx, store.ReportFilter{Limit: 100})
	if len(reports) != store.MaxReportSources {
		t.Fatalf("laporan = %d, mau %d", len(reports), store.MaxReportSources)
	}
	if model.count() != store.MaxReportSources {
		t.Fatalf("panggilan model = %d, mau %d", model.count(), store.MaxReportSources)
	}
}

// Sends are paced across the whole run, not restarted per source: the pause
// belongs to WhatsApp's rate limits, which do not care which group a message
// summarises.
func TestRunReportJobSendsArePacedAcrossSources(t *testing.T) {
	ctx := context.Background()
	model := newFakeModel(t)
	s, send := reportScheduler(t, model)
	s.sendDelay = 30 * time.Millisecond
	seedThreeGroups(t, s)

	job := &store.ReportJob{DeviceID: "dev1", Name: "Rekap harian", CronExpr: "0 17 * * *",
		WindowHours: 24, DeliverMode: "whatsapp", Enabled: true,
		Sources: threeSources(), Targets: twoTargets()}
	if err := s.db.CreateReportJob(ctx, job); err != nil {
		t.Fatal(err)
	}
	start := time.Now()
	if _, err := s.RunReportJob(ctx, job.ID); err != nil {
		t.Fatalf("run: %v", err)
	}
	// Six sends, five gaps, and no pause before the first.
	if elapsed := time.Since(start); elapsed < 150*time.Millisecond {
		t.Fatalf("enam pesan terkirim dalam %v, tanpa jeda di antaranya", elapsed)
	}
	if texts, _ := send.sent(); texts != 6 {
		t.Fatalf("texts=%d", texts)
	}
}
