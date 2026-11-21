package scheduler

import (
	"context"
	"errors"
	"io"
	"log/slog"
	"strings"
	"sync"
	"testing"
	"time"

	"github.com/ragil/myasistant/internal/realtime"
	"github.com/ragil/myasistant/internal/store"
	"github.com/ragil/myasistant/internal/wa"
)

// fakeSender records what would have gone to WhatsApp. No device, no network.
type fakeSender struct {
	mu     sync.Mutex
	texts  []string
	images []wa.Attachment
	capts  []string
	jids   []string
	err    error
	docs   []wa.Attachment
}

func (f *fakeSender) SendText(_ context.Context, _, toJID, text, _ string) (*store.Message, error) {
	f.mu.Lock()
	defer f.mu.Unlock()
	f.texts = append(f.texts, text)
	f.jids = append(f.jids, toJID)
	return &store.Message{}, f.err
}

func (f *fakeSender) SendImage(_ context.Context, _, toJID string, file wa.Attachment, caption, _ string) (*store.Message, error) {
	f.mu.Lock()
	defer f.mu.Unlock()
	f.images = append(f.images, file)
	f.capts = append(f.capts, caption)
	f.jids = append(f.jids, toJID)
	return &store.Message{}, f.err
}

// SendDocument is the fallback for a picture WhatsApp will not render inline.
func (f *fakeSender) SendDocument(_ context.Context, _, toJID string, file wa.Attachment, caption, _ string) (*store.Message, error) {
	f.mu.Lock()
	defer f.mu.Unlock()
	f.docs = append(f.docs, file)
	f.capts = append(f.capts, caption)
	f.jids = append(f.jids, toJID)
	return &store.Message{}, f.err
}

func (f *fakeSender) sentDocs() []wa.Attachment {
	f.mu.Lock()
	defer f.mu.Unlock()
	return append([]wa.Attachment(nil), f.docs...)
}

func (f *fakeSender) sent() (int, int) {
	f.mu.Lock()
	defer f.mu.Unlock()
	return len(f.texts), len(f.images)
}

type fakeFetcher struct {
	data     []byte
	mime     string
	err      error
	calls    int
	gotURL   string
	gotMode  string
	gotUser  string
	gotPass  string
	configed int
}

func (f *fakeFetcher) Configure(mode, user, pass string) {
	f.configed++
	f.gotMode, f.gotUser, f.gotPass = mode, user, pass
}

func (f *fakeFetcher) Fetch(_ context.Context, rawURL string) ([]byte, string, error) {
	f.calls++
	f.gotURL = rawURL
	if f.err != nil {
		return nil, "", f.err
	}
	return f.data, f.mime, nil
}

func testScheduler(t *testing.T) (*Scheduler, *fakeSender, *fakeFetcher) {
	t.Helper()
	loc := jakarta(t)
	db, err := store.Open("file:"+t.TempDir()+"/sched.db?_pragma=busy_timeout(5000)", loc)
	if err != nil {
		t.Fatalf("open db: %v", err)
	}
	t.Cleanup(func() { _ = db.Close() })

	log := slog.New(slog.NewTextHandler(io.Discard, nil))
	send := &fakeSender{}
	s := New(db, send, nil, realtime.NewHub(log), loc, log)
	fetch := &fakeFetcher{data: []byte{0x89, 'P', 'N', 'G', '\r', '\n', 0x1a, '\n', 1, 2, 3}, mime: "image/png"}
	s.graphs = fetch
	return s, send, fetch
}

func TestRunScheduleGraphSendsImageWithCaption(t *testing.T) {
	ctx := context.Background()
	s, send, fetch := testScheduler(t)
	if err := s.db.SetSetting(ctx, "cacti.auth", "session"); err != nil {
		t.Fatal(err)
	}
	_ = s.db.SetSetting(ctx, "cacti.username", "admin")
	_ = s.db.SetSetting(ctx, "cacti.password", "rahasia")

	due := time.Now().In(s.loc).Add(-time.Minute)
	sc := &store.Schedule{
		DeviceID: "dev1", Name: "Trafik Uplink", TargetJID: "12036@g.us", TargetName: "NOC",
		Message: "Grafik {{name}} per {{date}} {{time}}", Kind: store.ScheduleKindGraph,
		SourceURL: "http://cacti.local/graph_image.php?local_graph_id=7",
		Mode:      "cron", CronExpr: "0 8 * * *", Status: "active", NextRunAt: &due,
	}
	if err := s.db.CreateSchedule(ctx, sc); err != nil {
		t.Fatalf("create: %v", err)
	}
	if err := s.RunSchedule(ctx, sc.ID); err != nil {
		t.Fatalf("run: %v", err)
	}

	texts, images := send.sent()
	if texts != 0 || images != 1 {
		t.Fatalf("texts=%d images=%d, mau 0 dan 1", texts, images)
	}
	if got := send.capts[0]; !strings.HasPrefix(got, "Grafik NOC per ") || strings.Contains(got, "{{") {
		t.Fatalf("caption tidak diekspansi: %q", got)
	}
	if got := send.images[0]; got.MIME != "image/png" || len(got.Data) != 11 {
		t.Fatalf("attachment %+v", got)
	}
	if !strings.HasPrefix(send.images[0].Name, "trafik-uplink-") || !strings.HasSuffix(send.images[0].Name, ".png") {
		t.Fatalf("nama berkas %q", send.images[0].Name)
	}
	if fetch.gotURL != sc.SourceURL {
		t.Fatalf("url %q", fetch.gotURL)
	}
	if fetch.gotMode != "session" || fetch.gotUser != "admin" || fetch.gotPass != "rahasia" {
		t.Fatalf("kredensial dari settings tidak terbaca: %q %q %q", fetch.gotMode, fetch.gotUser, fetch.gotPass)
	}

	after, err := s.db.ScheduleByID(ctx, sc.ID)
	if err != nil {
		t.Fatal(err)
	}
	if after.Status != "active" || after.LastError != "" || after.NextRunAt == nil {
		t.Fatalf("state setelah sukses: %+v", after)
	}
}

func TestRunScheduleGraphDefaultsToNoAuth(t *testing.T) {
	ctx := context.Background()
	s, _, fetch := testScheduler(t)
	due := time.Now().In(s.loc).Add(-time.Minute)
	sc := &store.Schedule{DeviceID: "dev1", Name: "g", TargetJID: "x@s.whatsapp.net",
		Kind: store.ScheduleKindGraph, SourceURL: "http://cacti.local/g.png",
		Mode: "once", Status: "active", RunAt: &due}
	if err := s.db.CreateSchedule(ctx, sc); err != nil {
		t.Fatal(err)
	}
	if err := s.RunSchedule(ctx, sc.ID); err != nil {
		t.Fatal(err)
	}
	if fetch.gotMode != "none" || fetch.gotUser != "" || fetch.gotPass != "" {
		t.Fatalf("default bukan none/kosong: %q %q %q", fetch.gotMode, fetch.gotUser, fetch.gotPass)
	}
}

// A failed fetch must send nothing at all and stay visible in last_error,
// while a cron schedule keeps its place in the queue for the next tick.
func TestRunScheduleGraphFetchFailureSendsNothing(t *testing.T) {
	ctx := context.Background()
	s, send, fetch := testScheduler(t)
	fetch.err = errors.New("autentikasi Cacti gagal: server membalas halaman login")

	due := time.Now().In(s.loc).Add(-time.Minute)
	sc := &store.Schedule{DeviceID: "dev1", Name: "Trafik", TargetJID: "12036@g.us",
		Message: "Grafik harian", Kind: store.ScheduleKindGraph,
		SourceURL: "http://cacti.local/graph_image.php?local_graph_id=7",
		Mode:      "cron", CronExpr: "*/5 * * * *", Status: "active", NextRunAt: &due}
	if err := s.db.CreateSchedule(ctx, sc); err != nil {
		t.Fatal(err)
	}

	err := s.RunSchedule(ctx, sc.ID)
	if err == nil {
		t.Fatal("mau error")
	}
	if texts, images := send.sent(); texts != 0 || images != 0 {
		t.Fatalf("ada yang terkirim meski fetch gagal: texts=%d images=%d", texts, images)
	}

	after, dbErr := s.db.ScheduleByID(ctx, sc.ID)
	if dbErr != nil {
		t.Fatal(dbErr)
	}
	if after.Status != "active" {
		t.Fatalf("jadwal cron harus tetap aktif, dapat %q", after.Status)
	}
	if !strings.Contains(after.LastError, "autentikasi Cacti gagal") {
		t.Fatalf("last_error = %q", after.LastError)
	}
	if after.RunCount != 1 {
		t.Fatalf("run_count = %d", after.RunCount)
	}
	if after.NextRunAt == nil || !after.NextRunAt.After(time.Now().In(s.loc).Add(-time.Second)) {
		t.Fatalf("next_run_at tidak dimajukan: %v", after.NextRunAt)
	}
}

func TestRunScheduleGraphOnceFailureMarksFailed(t *testing.T) {
	ctx := context.Background()
	s, send, fetch := testScheduler(t)
	fetch.err = errors.New("balasan bukan gambar")
	due := time.Now().In(s.loc).Add(-time.Minute)
	sc := &store.Schedule{DeviceID: "dev1", Name: "sekali", TargetJID: "x@s.whatsapp.net",
		Kind: store.ScheduleKindGraph, SourceURL: "http://cacti.local/g.png",
		Mode: "once", Status: "active", RunAt: &due}
	if err := s.db.CreateSchedule(ctx, sc); err != nil {
		t.Fatal(err)
	}
	if err := s.RunSchedule(ctx, sc.ID); err == nil {
		t.Fatal("mau error")
	}
	if texts, images := send.sent(); texts != 0 || images != 0 {
		t.Fatalf("texts=%d images=%d", texts, images)
	}
	after, _ := s.db.ScheduleByID(ctx, sc.ID)
	if after.Status != "failed" || after.LastError == "" {
		t.Fatalf("state %+v", after)
	}
}

func TestRunScheduleGraphWithoutURLFails(t *testing.T) {
	ctx := context.Background()
	s, send, fetch := testScheduler(t)
	due := time.Now().In(s.loc).Add(-time.Minute)
	sc := &store.Schedule{DeviceID: "dev1", Name: "kosong", TargetJID: "x@s.whatsapp.net",
		Kind: store.ScheduleKindGraph, Mode: "once", Status: "active", RunAt: &due}
	if err := s.db.CreateSchedule(ctx, sc); err != nil {
		t.Fatal(err)
	}
	if err := s.RunSchedule(ctx, sc.ID); err == nil {
		t.Fatal("mau error")
	}
	if fetch.calls != 0 {
		t.Fatalf("fetch dipanggil %d kali untuk URL kosong", fetch.calls)
	}
	if texts, images := send.sent(); texts != 0 || images != 0 {
		t.Fatalf("texts=%d images=%d", texts, images)
	}
}

// The text path must behave exactly as it did before graphs existed.
func TestRunScheduleTextUnchanged(t *testing.T) {
	ctx := context.Background()
	s, send, fetch := testScheduler(t)
	due := time.Now().In(s.loc).Add(-time.Minute)
	sc := &store.Schedule{DeviceID: "dev1", Name: "Sapaan", TargetJID: "628123@s.whatsapp.net",
		TargetName: "Budi", Message: "Halo {{name}}, hari ini {{date}}",
		Mode: "once", Status: "active", RunAt: &due}
	if err := s.db.CreateSchedule(ctx, sc); err != nil {
		t.Fatal(err)
	}
	stored, err := s.db.ScheduleByID(ctx, sc.ID)
	if err != nil {
		t.Fatal(err)
	}
	if stored.Kind != store.ScheduleKindText {
		t.Fatalf("kind default = %q", stored.Kind)
	}
	if err := s.RunSchedule(ctx, sc.ID); err != nil {
		t.Fatalf("run: %v", err)
	}
	texts, images := send.sent()
	if texts != 1 || images != 0 {
		t.Fatalf("texts=%d images=%d", texts, images)
	}
	want := expandTemplate(sc.Message, "Budi", time.Now().In(s.loc))
	if send.texts[0] != want {
		t.Fatalf("teks %q, mau %q", send.texts[0], want)
	}
	if fetch.calls != 0 || fetch.configed != 0 {
		t.Fatalf("jadwal teks menyentuh Cacti: calls=%d configure=%d", fetch.calls, fetch.configed)
	}
	after, _ := s.db.ScheduleByID(ctx, sc.ID)
	if after.Status != "done" || after.LastError != "" || after.RunCount != 1 {
		t.Fatalf("state %+v", after)
	}
}

// A row written before the kind column existed (empty kind) is still text.
func TestRunScheduleLegacyRowIsText(t *testing.T) {
	ctx := context.Background()
	s, send, _ := testScheduler(t)
	due := time.Now().In(s.loc).Add(-time.Minute)
	sc := &store.Schedule{DeviceID: "dev1", Name: "lama", TargetJID: "x@s.whatsapp.net",
		Message: "pesan lama", Mode: "once", Status: "active", RunAt: &due}
	if err := s.db.CreateSchedule(ctx, sc); err != nil {
		t.Fatal(err)
	}
	if _, err := s.db.ExecContext(ctx, `UPDATE schedules SET kind = '' WHERE id = ?`, sc.ID); err != nil {
		t.Fatal(err)
	}
	if err := s.RunSchedule(ctx, sc.ID); err != nil {
		t.Fatal(err)
	}
	if texts, images := send.sent(); texts != 1 || images != 0 {
		t.Fatalf("texts=%d images=%d", texts, images)
	}
}

func TestGraphFileName(t *testing.T) {
	now := time.Date(2026, 10, 23, 8, 5, 0, 0, time.UTC)
	cases := []struct{ name, mime, want string }{
		{"Trafik Uplink", "image/png", "trafik-uplink-20261023-0805.png"},
		{"CPU/RAM!!", "image/jpeg", "cpuram-20261023-0805.jpg"},
		{"", "image/gif", "grafik-20261023-0805.gif"},
		{"???", "image/webp", "grafik-20261023-0805.webp"},
	}
	for _, c := range cases {
		if got := graphFileName(c.name, c.mime, now); got != c.want {
			t.Fatalf("%q -> %q, mau %q", c.name, got, c.want)
		}
	}
}

// The fetcher accepts any picture, but WhatsApp renders only JPEG, PNG and
// WebP inline. A graph that comes back as something else must still arrive —
// as a file — instead of failing on every run after a fetch that looked fine.
func TestGraphInAnUnrenderableFormatIsSentAsAFile(t *testing.T) {
	ctx := context.Background()
	s, send, fetch := testScheduler(t)
	gif := append([]byte("GIF89a"), make([]byte, 32)...)
	fetch.data, fetch.mime = gif, "image/gif"

	due := time.Now().In(s.loc).Add(-time.Minute)
	sc := &store.Schedule{
		DeviceID: "dev1", Name: "Trafik Uplink", TargetJID: "12036@g.us", TargetName: "NOC",
		Message: "Grafik harian", Kind: store.ScheduleKindGraph,
		SourceURL: "http://cacti.local/graph_image.php?local_graph_id=9",
		Mode:      "cron", CronExpr: "0 8 * * *", Status: "active", NextRunAt: &due,
	}
	if err := s.db.CreateSchedule(ctx, sc); err != nil {
		t.Fatalf("create: %v", err)
	}
	if err := s.RunSchedule(ctx, sc.ID); err != nil {
		t.Fatalf("RunSchedule: %v", err)
	}

	texts, images := send.sent()
	if texts != 0 || images != 0 {
		t.Fatalf("an unrenderable picture was sent as text/image: %d/%d", texts, images)
	}
	docs := send.sentDocs()
	if len(docs) != 1 {
		t.Fatalf("documents sent = %d, want 1 — the graph never arrived", len(docs))
	}
	if docs[0].MIME != "image/gif" || len(docs[0].Data) != len(gif) {
		t.Errorf("attachment = %q, %d bytes", docs[0].MIME, len(docs[0].Data))
	}

	fresh, err := s.db.ScheduleByID(ctx, sc.ID)
	if err != nil {
		t.Fatal(err)
	}
	if fresh.LastError != "" {
		t.Errorf("a delivered graph still recorded an error: %q", fresh.LastError)
	}
}

// A schedule built from parts fetches exactly the URL cacti.GraphURL
// produces — the id and the window from the row, the server from settings,
// and nothing pasted anywhere.
func TestRunScheduleGraphBuildsURLFromParts(t *testing.T) {
	ctx := context.Background()
	s, send, fetch := testScheduler(t)
	if err := s.db.SetSetting(ctx, "cacti.base_url", "https://mrtg.pgt.net.id/cacti/"); err != nil {
		t.Fatal(err)
	}

	due := time.Now().In(s.loc).Add(-time.Minute)
	sc := &store.Schedule{
		DeviceID: "dev1", Name: "Trafik Uplink", TargetJID: "12036@g.us", TargetName: "NOC",
		Message: "Grafik {{name}}", Kind: store.ScheduleKindGraph,
		GraphID: "2570", GraphRange: 86400,
		Mode: "cron", CronExpr: "0 8 * * *", Status: "active", NextRunAt: &due,
	}
	if err := s.db.CreateSchedule(ctx, sc); err != nil {
		t.Fatalf("create: %v", err)
	}
	if err := s.RunSchedule(ctx, sc.ID); err != nil {
		t.Fatalf("run: %v", err)
	}

	const want = "https://mrtg.pgt.net.id/cacti/graph_image.php?local_graph_id=2570&rra_id=0&graph_start=-86400&graph_end=-300"
	if fetch.gotURL != want {
		t.Fatalf("URL yang diambil\n %q\nmau\n %q", fetch.gotURL, want)
	}
	if _, images := send.sent(); images != 1 {
		t.Fatalf("gambar terkirim = %d", images)
	}
}

// A weekly window is not a special case; it is the same arithmetic.
func TestRunScheduleGraphWeeklyWindow(t *testing.T) {
	ctx := context.Background()
	s, _, fetch := testScheduler(t)
	_ = s.db.SetSetting(ctx, "cacti.base_url", "http://cacti.local/cacti")
	due := time.Now().In(s.loc).Add(-time.Minute)
	sc := &store.Schedule{DeviceID: "dev1", Name: "mingguan", TargetJID: "x@s.whatsapp.net",
		Kind: store.ScheduleKindGraph, GraphID: "88", GraphRange: 604800,
		Mode: "once", Status: "active", RunAt: &due}
	if err := s.db.CreateSchedule(ctx, sc); err != nil {
		t.Fatal(err)
	}
	if err := s.RunSchedule(ctx, sc.ID); err != nil {
		t.Fatal(err)
	}
	const want = "http://cacti.local/cacti/graph_image.php?local_graph_id=88&rra_id=0&graph_start=-604800&graph_end=-300"
	if fetch.gotURL != want {
		t.Fatalf("URL %q, mau %q", fetch.gotURL, want)
	}
}

// The two graph schedules already running in production carry a pasted
// source_url and no graph id. They must keep fetching that exact URL.
func TestRunScheduleGraphLegacySourceURLStillWins(t *testing.T) {
	ctx := context.Background()
	s, send, fetch := testScheduler(t)
	// A base URL is configured, and must be ignored: the row says nothing
	// about an id, so there is nothing to build.
	_ = s.db.SetSetting(ctx, "cacti.base_url", "https://mrtg.pgt.net.id/cacti")

	const legacy = "https://mrtg.pgt.net.id/cacti/graph_image.php?local_graph_id=2570&rra_id=0&graph_start=-86400&graph_end=0"
	due := time.Now().In(s.loc).Add(-time.Minute)
	sc := &store.Schedule{DeviceID: "dev1", Name: "lama", TargetJID: "12036@g.us",
		Kind: store.ScheduleKindGraph, SourceURL: legacy,
		Mode: "cron", CronExpr: "0 8 * * *", Status: "active", NextRunAt: &due}
	if err := s.db.CreateSchedule(ctx, sc); err != nil {
		t.Fatal(err)
	}
	if err := s.RunSchedule(ctx, sc.ID); err != nil {
		t.Fatalf("run: %v", err)
	}
	if fetch.gotURL != legacy {
		t.Fatalf("URL lama diubah: %q, mau %q", fetch.gotURL, legacy)
	}
	if _, images := send.sent(); images != 1 {
		t.Fatalf("gambar terkirim = %d", images)
	}
	// And the row itself is untouched.
	after, err := s.db.ScheduleByID(ctx, sc.ID)
	if err != nil {
		t.Fatal(err)
	}
	if after.SourceURL != legacy || after.GraphID != "" || after.GraphRange != 0 {
		t.Fatalf("baris lama ditulis ulang: %+v", after)
	}
}

// An id with no server configured is a settings mistake, and it has to read
// like one: recorded, nothing sent, nothing fetched.
func TestRunScheduleGraphWithoutBaseURLRecordsError(t *testing.T) {
	ctx := context.Background()
	s, send, fetch := testScheduler(t)
	due := time.Now().In(s.loc).Add(-time.Minute)
	sc := &store.Schedule{DeviceID: "dev1", Name: "tanpa server", TargetJID: "x@s.whatsapp.net",
		Kind: store.ScheduleKindGraph, GraphID: "2570", GraphRange: 3600,
		Mode: "cron", CronExpr: "*/5 * * * *", Status: "active", NextRunAt: &due}
	if err := s.db.CreateSchedule(ctx, sc); err != nil {
		t.Fatal(err)
	}
	if err := s.RunSchedule(ctx, sc.ID); err == nil {
		t.Fatal("mau error")
	}
	if fetch.calls != 0 {
		t.Fatalf("fetch dipanggil %d kali tanpa alamat server", fetch.calls)
	}
	if texts, images := send.sent(); texts != 0 || images != 0 {
		t.Fatalf("texts=%d images=%d", texts, images)
	}
	after, err := s.db.ScheduleByID(ctx, sc.ID)
	if err != nil {
		t.Fatal(err)
	}
	if !strings.Contains(after.LastError, "alamat server Cacti") {
		t.Fatalf("last_error = %q", after.LastError)
	}
	if after.Status != "active" {
		t.Fatalf("jadwal cron harus tetap aktif, dapat %q", after.Status)
	}
}

// Neither an id nor a URL: a configuration error, not a panic and not a fetch
// of the empty string.
func TestRunScheduleGraphWithNeitherIDNorURL(t *testing.T) {
	ctx := context.Background()
	s, send, fetch := testScheduler(t)
	_ = s.db.SetSetting(ctx, "cacti.base_url", "https://mrtg.pgt.net.id/cacti")
	due := time.Now().In(s.loc).Add(-time.Minute)
	sc := &store.Schedule{DeviceID: "dev1", Name: "kosong total", TargetJID: "x@s.whatsapp.net",
		Kind: store.ScheduleKindGraph, Mode: "once", Status: "active", RunAt: &due}
	if err := s.db.CreateSchedule(ctx, sc); err != nil {
		t.Fatal(err)
	}
	if err := s.RunSchedule(ctx, sc.ID); err == nil {
		t.Fatal("mau error")
	}
	if fetch.calls != 0 {
		t.Fatalf("fetch dipanggil %d kali", fetch.calls)
	}
	if texts, images := send.sent(); texts != 0 || images != 0 {
		t.Fatalf("texts=%d images=%d", texts, images)
	}
	after, err := s.db.ScheduleByID(ctx, sc.ID)
	if err != nil {
		t.Fatal(err)
	}
	if !strings.Contains(after.LastError, "ID grafik") {
		t.Fatalf("last_error = %q", after.LastError)
	}
	if after.Status != "failed" {
		t.Fatalf("jadwal sekali-jalan harus gagal, dapat %q", after.Status)
	}
}

// A stored range of 0 means the row predates the field or the form left it
// out; it falls back to a day rather than failing the send.
func TestRunScheduleGraphUnsetRangeFallsBack(t *testing.T) {
	ctx := context.Background()
	s, _, fetch := testScheduler(t)
	_ = s.db.SetSetting(ctx, "cacti.base_url", "https://mrtg.pgt.net.id/cacti")
	due := time.Now().In(s.loc).Add(-time.Minute)
	sc := &store.Schedule{DeviceID: "dev1", Name: "tanpa rentang", TargetJID: "x@s.whatsapp.net",
		Kind: store.ScheduleKindGraph, GraphID: "2570",
		Mode: "once", Status: "active", RunAt: &due}
	if err := s.db.CreateSchedule(ctx, sc); err != nil {
		t.Fatal(err)
	}
	if err := s.RunSchedule(ctx, sc.ID); err != nil {
		t.Fatal(err)
	}
	if !strings.Contains(fetch.gotURL, "graph_start=-86400") {
		t.Fatalf("rentang kosong tidak jatuh ke 24 jam: %q", fetch.gotURL)
	}
}
