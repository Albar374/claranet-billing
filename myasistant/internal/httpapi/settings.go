package httpapi

import (
	"context"
	"encoding/json"
	"errors"
	"fmt"
	"net/http"
	"net/mail"
	"net/url"
	"strconv"
	"strings"
	"time"

	"go.mau.fi/whatsmeow/types"

	"github.com/ragil/myasistant/internal/ai"
	"github.com/ragil/myasistant/internal/bot"
	"github.com/ragil/myasistant/internal/cacti"
	"github.com/ragil/myasistant/internal/google"
	"github.com/ragil/myasistant/internal/scheduler"
	"github.com/ragil/myasistant/internal/store"
	"github.com/ragil/myasistant/internal/wa"
)

// settingKeys is the closed set of configuration keys the dashboard may write.
var settingKeys = map[string]bool{
	"ai.base_url":          true,
	"ai.api_key":           true,
	"ai.model":             true,
	"ai.system_prompt":     true,
	"ai.temperature":       true,
	"ai.max_tokens":        true,
	"ai.history_limit":     true,
	"ai.enabled":           true,
	"bot.takeover_minutes": true,
	"bot.reply_delay_ms":   true,
	// bot.debounce_ms: tunggu beberapa milidetik mengumpulkan beberapa bubble
	// pelanggan yang beruntun, lalu balas sekali untuk gabungannya. 0 = matikan
	// (balas tiap pesan seperti dulu). Lihat Engine.debounceWindow.
	"bot.debounce_ms": true,
	// bot.history_window_minutes: hanya pesan dalam N menit terakhir yang ikut
	// ke model. 0 = tanpa batas waktu. Lihat Engine.history.
	"bot.history_window_minutes": true,
	"bot.group_trigger":          true,
	"bot.ignore_from_me":         true,
	"ai.vision":                  true,
	"bot.scope":                  true,

	// Conversation memory. ai.memory switches it off without a deploy, which
	// is what an operator needs while reviewing notes or while deciding
	// whether to keep the feature at all; ai.memory_every is the interval in
	// messages, and therefore the knob that decides what memory costs in model
	// calls.
	"ai.memory":       true,
	"ai.memory_every": true,

	// The knowledge base: whether the bot keeps learning from conversations,
	// whether what it learns is published without review, and whether
	// approved entries ride into replies at all. Three switches rather than
	// one, because "stop learning", "stop reviewing" and "stop using" are
	// three different decisions.
	"knowledge.auto":           true,
	"knowledge.autoapprove":    true,
	"knowledge.use_in_reply":   true,
	"knowledge.interval_hours": true,
	"billing.base_url":         true,
	"billing.service_key":      true,
	"billing.enabled":          true,
	"billing.timeout":          true,
	"app.brand":                true,
	"app.timezone":             true,
	"app.base_url":             true,

	// Cacti graph fetching: a schedule can send a monitoring graph instead of
	// text, and Cacti normally sits behind a login. cacti.password is a secret
	// and is masked out of every response like the other two secrets.
	//
	// cacti.base_url is the installation root (".../cacti"). It lives here and
	// not on the schedule row because there is one Cacti server: repeating the
	// host on every schedule is how half of them end up pointing at the old
	// address after a migration, with no single place to correct it.
	"cacti.base_url": true,
	"cacti.auth":     true,
	"cacti.username": true,
	"cacti.password": true,

	// Supervisor escalation: when the bot gives up on a conversation it pings a
	// human once and then stays quiet. None of these are secrets — a supervisor
	// number has to stay readable in the form or nobody can correct a typo.
	"supervisor.enabled":          true,
	"supervisor.numbers":          true,
	"supervisor.window_minutes":   true,
	"supervisor.max_per_hour":     true,
	"supervisor.allow_ai_request": true,

	// supervisor.fleet_tools lets a supervisor's own conversation with the bot
	// reach the billing gateway's fleet-wide, read-only tools (MikroTik and
	// OLT device state, ticket counts). Off by default and a setting rather
	// than a constant: it widens what a WhatsApp chat can learn about the
	// network, and the billing side has its own switch for the same reason.
	"supervisor.fleet_tools": true,

	// supervisor.buat_tiket lets a supervisor's chat CREATE a trouble ticket
	// in billing. Separate from fleet_tools because it is the only one of the
	// two that writes: an owner who wants supervisors to read OLT state has
	// not thereby asked for tickets to be opened from WhatsApp. Billing has
	// its own switch for it as well, and both must be on.
	"supervisor.buat_tiket": true,

	// supervisor.kirim_pesan lets a supervisor's chat tell the bot to message
	// somebody else: a registered staff member, a group the bot is in, or a
	// customer who has written before. The widest of the three supervisor
	// switches, and the only one that speaks to people who are not part of
	// the conversation, so it is off by default and separate from the others.
	"supervisor.kirim_pesan": true,

	// Google: kalender jadwal kunjungan dan satu spreadsheet sebagai buku
	// catatan tim. Kredensialnya rahasia (lihat secretSettings); sisanya id
	// dan saklar, semuanya mati secara bawaan.
	"google.credentials":      true,
	"google.calendar_id":      true,
	"google.calendar_enabled": true,
	"google.sheet_id":         true,
	"google.sheet_tab":        true,
	"google.sheets_enabled":   true,

	// Modem bot: WiFi self-service for verified customers over WhatsApp.
	"modem.wifi_self_service":     true,
	"modem.wifi_cooldown_minutes": true,
	// When no stored profile logs in, try a short list of published factory
	// default credentials. Off by default: a run of wrong passwords can lock a
	// modem, so it is an explicit operator choice.
	"modem.try_default_logins": true,

	// Periodic digest to the supervisor numbers: every customer the bot
	// answered in the window, sent at the chosen times of day.
	"supervisor.digest_enabled":      true,
	"supervisor.digest_times":        true,
	"supervisor.digest_window_hours": true,

	// Mode owner: nomor owner (pemilik usaha) dilayani asisten bisnis yang
	// membaca ringkasan bisnis, tunggakan, jaringan, dan analitik semua
	// perusahaan dari billing (X-Peran: owner, baca-saja), plus ringkasan
	// harian terjadwal. Mati secara bawaan; billing punya saklar `owner`
	// sendiri dan keduanya harus hidup.
	"owner.enabled":        true,
	"owner.numbers":        true,
	"owner.digest_enabled": true,
	"owner.digest_times":   true,
}

// secretSettings are the keys whose value never leaves the server. Each one is
// published only as a "<key>_set" boolean, and an empty value in a PUT keeps
// whatever is stored rather than wiping it.
var secretSettings = []string{"ai.api_key", "billing.service_key", "cacti.password", "google.credentials"}

// isSecretSetting reports whether a key holds a secret.
func isSecretSetting(key string) bool {
	for _, k := range secretSettings {
		if k == key {
			return true
		}
	}
	return false
}

// maskSettings removes the stored secrets and reports whether each one exists.
func maskSettings(in map[string]string) map[string]any {
	out := make(map[string]any, len(in)+len(secretSettings)+1)
	for k, v := range in {
		if isSecretSetting(k) {
			continue
		}
		out[k] = v
	}
	for _, k := range secretSettings {
		out[k+"_set"] = strings.TrimSpace(in[k]) != ""
	}
	// Both spellings are published for the AI key: the settings page read the
	// short one before the generic "<key>_set" flags existed.
	out["api_key_set"] = out["ai.api_key_set"]
	return out
}

// aiSummary describes the live AI client for the settings screen.
func (s *Server) aiSummary(settings map[string]string) map[string]any {
	baseURL := settings["ai.base_url"]
	model := settings["ai.model"]
	ready := strings.TrimSpace(settings["ai.api_key"]) != ""
	if s.ai != nil {
		b, _, m := s.ai.Config()
		baseURL, model = b, m
		ready = s.ai.Ready()
	}
	if baseURL == "" {
		baseURL = s.cfg.AIBaseURL
	}
	if model == "" {
		model = s.cfg.AIModel
	}
	// Absent means on: the bot reads the setting with "true" as its default.
	return map[string]any{"base_url": baseURL, "model": model, "ready": ready,
		"vision": settings["ai.vision"] != "false",
		"memory": settings["ai.memory"] != "false"}
}

// billingSummary describes the live billing client for the settings screen.
// tools is the count seen by the last successful connection test, 0 if unknown.
func (s *Server) billingSummary(settings map[string]string) map[string]any {
	baseURL := strings.TrimSpace(settings["billing.base_url"])
	ready := baseURL != "" && strings.TrimSpace(settings["billing.service_key"]) != ""
	if s.billing != nil {
		if b, _ := s.billing.Config(); b != "" {
			baseURL = b
		}
		ready = s.billing.Ready()
	}
	names, _ := s.billingNames.Load().([]string)
	if names == nil {
		names = []string{}
	}
	return map[string]any{"base_url": baseURL, "ready": ready, "tools": int(s.billingTools.Load()), "tool_names": names}
}

// appSummary resolves the application-wide values whose fallback lives in the
// environment rather than the database. app.base_url is the one that matters:
// the supervisor message carries a dashboard link, and an empty setting must
// still produce a working link, so the configured BASE_URL stands in.
func (s *Server) appSummary(settings map[string]string) map[string]any {
	base := strings.TrimSpace(settings["app.base_url"])
	if base == "" && s.cfg != nil {
		base = strings.TrimSpace(s.cfg.BaseURL)
	}
	return map[string]any{"base_url": base}
}

// apiGetSettings answers GET /api/settings.
func (s *Server) apiGetSettings(w http.ResponseWriter, r *http.Request) {
	settings, err := s.db.AllSettings(r.Context())
	if err != nil {
		s.fail(w, r, err, "gagal memuat pengaturan")
		return
	}
	writeJSON(w, http.StatusOK, map[string]any{
		"settings": maskSettings(settings),
		"ai":       s.aiSummary(settings),
		"billing":  s.billingSummary(settings),
		"app":      s.appSummary(settings),
	})
}

// apiPutSettings merge-writes settings and hot-reloads the AI client.
func (s *Server) apiPutSettings(w http.ResponseWriter, r *http.Request) {
	var payload map[string]json.RawMessage
	if !decodeBody(w, r, &payload) {
		return
	}
	if len(payload) == 0 {
		writeErr(w, http.StatusBadRequest, "tidak ada pengaturan yang dikirim")
		return
	}

	values := make(map[string]string, len(payload))
	for key, raw := range payload {
		key = strings.TrimSpace(key)
		if !settingKeys[key] {
			writeErr(w, http.StatusBadRequest, "pengaturan tidak dikenal: "+key)
			return
		}
		v, err := rawToString(raw)
		if err != nil {
			writeErr(w, http.StatusBadRequest, "nilai pengaturan tidak valid: "+key)
			return
		}
		values[key] = v
	}
	if err := validateSettings(values); err != nil {
		writeErr(w, http.StatusBadRequest, err.Error())
		return
	}
	if err := s.supervisorHasRecipients(r.Context(), values); err != nil {
		writeErr(w, http.StatusBadRequest, err.Error())
		return
	}

	current, err := s.db.AllSettings(r.Context())
	if err != nil {
		s.fail(w, r, err, "gagal memuat pengaturan")
		return
	}

	for key, value := range values {
		// An empty secret means "keep the stored one": the form never holds the
		// value it would otherwise be re-submitting.
		if isSecretSetting(key) && strings.TrimSpace(value) == "" {
			continue
		}
		if err := s.db.SetSetting(r.Context(), key, value); err != nil {
			s.fail(w, r, err, "gagal menyimpan pengaturan")
			return
		}
		current[key] = value
	}

	if s.ai != nil {
		baseURL := firstNonEmpty(current["ai.base_url"], s.cfg.AIBaseURL)
		apiKey := firstNonEmpty(current["ai.api_key"], s.cfg.AIAPIKey)
		model := firstNonEmpty(current["ai.model"], s.cfg.AIModel)
		s.ai.Configure(baseURL, apiKey, model)
	}
	if s.billing != nil {
		s.billing.Configure(strings.TrimSpace(current["billing.base_url"]), strings.TrimSpace(current["billing.service_key"]))
		// The timeout is a separate setter, so without this the saved value
		// would sit in the database doing nothing.
		if secs, err := strconv.Atoi(strings.TrimSpace(current["billing.timeout"])); err == nil && secs > 0 {
			s.billing.SetTimeout(time.Duration(secs) * time.Second)
		}
	}
	// No Cacti client is reloaded here on purpose: the scheduler re-reads
	// cacti.auth/username/password from the settings table before every graph
	// fetch, so a saved credential already takes effect at once.
	s.audit(r, "settings.update", strings.Join(sortedKeys(values), ", "))

	writeJSON(w, http.StatusOK, map[string]any{
		"settings": maskSettings(current),
		"ai":       s.aiSummary(current),
		"billing":  s.billingSummary(current),
		"app":      s.appSummary(current),
	})
}

// rawToString renders a JSON scalar as the string the settings table stores.
func rawToString(raw json.RawMessage) (string, error) {
	trimmed := strings.TrimSpace(string(raw))
	switch {
	case trimmed == "" || trimmed == "null":
		return "", nil
	case strings.HasPrefix(trimmed, `"`):
		var s string
		if err := json.Unmarshal(raw, &s); err != nil {
			return "", err
		}
		return s, nil
	case trimmed == "true" || trimmed == "false":
		return trimmed, nil
	default:
		var f float64
		if err := json.Unmarshal(raw, &f); err != nil {
			return "", err
		}
		return strings.TrimSuffix(strconv.FormatFloat(f, 'f', -1, 64), ".0"), nil
	}
}

// validateSettings rejects out-of-range numeric settings.
func validateSettings(values map[string]string) error {
	numeric := map[string][2]float64{
		"ai.temperature":       {0, 2},
		"ai.max_tokens":        {1, 32000},
		"ai.history_limit":     {0, 100},
		"bot.takeover_minutes": {0, 7 * 24 * 60},
		"bot.reply_delay_ms":   {0, 120000},
		// 0 = matikan; 30 detik batas atas yang masih masuk akal untuk menunggu
		// burst bubble pelanggan sebelum membalas.
		"bot.debounce_ms": {0, 30000},
		// 0 = tanpa batas waktu; 1440 menit (sehari) batas atas yang wajar.
		"bot.history_window_minutes": {0, 1440},
	}
	for key, bounds := range numeric {
		raw, ok := values[key]
		if !ok || strings.TrimSpace(raw) == "" {
			continue
		}
		v, err := strconv.ParseFloat(strings.TrimSpace(raw), 64)
		if err != nil {
			return errors.New("nilai " + key + " harus berupa angka")
		}
		if v < bounds[0] || v > bounds[1] {
			return errors.New("nilai " + key + " di luar batas yang diizinkan")
		}
	}
	if tz, ok := values["app.timezone"]; ok && strings.TrimSpace(tz) != "" {
		if _, err := time.LoadLocation(strings.TrimSpace(tz)); err != nil {
			return errors.New("zona waktu tidak dikenal")
		}
	}
	if base, ok := values["ai.base_url"]; ok && strings.TrimSpace(base) != "" {
		if !strings.HasPrefix(base, "http://") && !strings.HasPrefix(base, "https://") {
			return errors.New("ai.base_url harus diawali http:// atau https://")
		}
	}
	if base, ok := values["billing.base_url"]; ok && strings.TrimSpace(base) != "" {
		if !isHTTPURL(base) {
			return errors.New("billing.base_url harus alamat http:// atau https:// yang valid")
		}
	}
	// An empty scope would leave the guard reading "kamu HANYA melayani hal
	// seputar ." — a rule that says nothing, which is worse than no rule at
	// all because it still looks like one.
	if raw, ok := values["bot.scope"]; ok && strings.TrimSpace(raw) == "" {
		return errors.New("batas tugas bot tidak boleh kosong")
	}
	// Vision is a plain switch, but a typo here would silently read as "off"
	// and nobody would know why pictures stopped reaching the model.
	if raw, ok := values["ai.vision"]; ok {
		if v := strings.TrimSpace(raw); v != "true" && v != "false" {
			return errors.New("ai.vision harus true atau false")
		}
	}
	for _, key := range []string{"knowledge.auto", "knowledge.autoapprove", "knowledge.use_in_reply"} {
		if raw, ok := values[key]; ok {
			if v := strings.TrimSpace(raw); v != "true" && v != "false" {
				return errors.New(key + " harus true atau false")
			}
		}
	}
	// The period of the automatic learning pass. Refused outside the range the
	// engine honours, so the form says no instead of storing "every 5 minutes"
	// and quietly running hourly.
	if raw, ok := values["knowledge.interval_hours"]; ok && strings.TrimSpace(raw) != "" {
		n, err := strconv.Atoi(strings.TrimSpace(raw))
		if err != nil {
			return errors.New("knowledge.interval_hours harus berupa bilangan bulat (jumlah jam)")
		}
		if n < bot.LearnIntervalMinHours || n > bot.LearnIntervalMaxHours {
			return fmt.Errorf("periode belajar harus antara %d dan %d jam",
				bot.LearnIntervalMinHours, bot.LearnIntervalMaxHours)
		}
	}
	if raw, ok := values["supervisor.fleet_tools"]; ok {
		if v := strings.TrimSpace(raw); v != "true" && v != "false" {
			return errors.New("supervisor.fleet_tools harus true atau false")
		}
	}
	if raw, ok := values["supervisor.buat_tiket"]; ok {
		if v := strings.TrimSpace(raw); v != "true" && v != "false" {
			return errors.New("supervisor.buat_tiket harus true atau false")
		}
	}
	if raw, ok := values["supervisor.kirim_pesan"]; ok {
		if v := strings.TrimSpace(raw); v != "true" && v != "false" {
			return errors.New("supervisor.kirim_pesan harus true atau false")
		}
	}
	for _, k := range []string{"google.calendar_enabled", "google.sheets_enabled"} {
		if raw, ok := values[k]; ok {
			if v := strings.TrimSpace(raw); v != "true" && v != "false" {
				return errors.New(k + " harus true atau false")
			}
		}
	}
	// Kredensial diperiksa bentuknya di sini, bukan saat alat dipanggil.
	// Berkas yang salah tempel akan ketahuan di layar orang yang menempelkan,
	// bukan nanti di depan teknisi yang sedang di lapangan.
	if raw, ok := values["google.credentials"]; ok && strings.TrimSpace(raw) != "" {
		if _, err := google.ParseCredentials([]byte(raw)); err != nil {
			return err
		}
	}
	// Same reasoning for memory: a typo must not read as "off".
	if raw, ok := values["ai.memory"]; ok {
		if v := strings.TrimSpace(raw); v != "true" && v != "false" {
			return errors.New("ai.memory harus true atau false")
		}
	}
	// The interval is refused outside the range the engine would clamp it to
	// anyway, so the form says no instead of silently storing something that
	// does not mean what it says.
	if raw, ok := values["ai.memory_every"]; ok && strings.TrimSpace(raw) != "" {
		n, err := strconv.Atoi(strings.TrimSpace(raw))
		if err != nil {
			return errors.New("ai.memory_every harus berupa bilangan bulat (jumlah pesan)")
		}
		if n < 4 || n > 200 {
			return errors.New("ai.memory_every harus antara 4 dan 200 pesan")
		}
	}
	if raw, ok := values["billing.timeout"]; ok && strings.TrimSpace(raw) != "" {
		n, err := strconv.Atoi(strings.TrimSpace(raw))
		if err != nil {
			return errors.New("billing.timeout harus berupa bilangan bulat (detik)")
		}
		if n < 5 || n > 120 {
			return errors.New("billing.timeout harus antara 5 dan 120 detik")
		}
	}
	if raw, ok := values["billing.enabled"]; ok && raw != "true" && raw != "false" {
		return errors.New("billing.enabled harus true atau false")
	}
	if base, ok := values["app.base_url"]; ok && strings.TrimSpace(base) != "" {
		if !isHTTPURL(base) {
			return errors.New("app.base_url harus alamat http:// atau https:// yang valid")
		}
	}
	if err := validateCacti(values); err != nil {
		return err
	}
	if err := validateSupervisor(values); err != nil {
		return err
	}
	if err := validateOwner(values); err != nil {
		return err
	}
	return nil
}

// validateOwner memeriksa setelan mode owner dan, untuk nomor serta jam,
// menulis ulang nilainya ke bentuk baku — sama persis dengan setelan
// supervisor, supaya yang tersimpan adalah yang benar-benar dibaca bot.
func validateOwner(values map[string]string) error {
	for _, key := range []string{"owner.enabled", "owner.digest_enabled"} {
		if raw, ok := values[key]; ok {
			if v := strings.TrimSpace(raw); v != "true" && v != "false" {
				return errors.New(key + " harus true atau false")
			}
		}
	}
	if raw, ok := values["owner.numbers"]; ok {
		cleaned, err := normalizeNumberList(raw, "owner")
		if err != nil {
			return err
		}
		values["owner.numbers"] = cleaned
	}
	if raw, ok := values["owner.digest_times"]; ok {
		mins, err := scheduler.ParseDigestTimes(raw)
		if err != nil {
			return err
		}
		if len(mins) > 3 {
			return errors.New("jam ringkasan owner maksimal 3 waktu per hari")
		}
		values["owner.digest_times"] = scheduler.FormatDigestTimes(mins)
	}
	// Mengaktifkan mode owner tanpa satu pun nomor ditolak, tapi hanya bila
	// daftar nomornya ikut dikirim: formulir owner selalu mengirim keduanya,
	// dan PUT sebagian yang mengubah setelan lain tidak boleh ikut gagal.
	if on, ok := values["owner.enabled"]; ok && strings.TrimSpace(on) == "true" {
		if nums, ok := values["owner.numbers"]; ok && strings.TrimSpace(nums) == "" {
			return errors.New("isi minimal satu nomor owner sebelum mengaktifkan mode owner")
		}
	}
	if on, ok := values["owner.digest_enabled"]; ok && strings.TrimSpace(on) == "true" {
		if times, ok := values["owner.digest_times"]; ok && strings.TrimSpace(times) == "" {
			return errors.New("isi jam kirim sebelum mengaktifkan ringkasan harian owner")
		}
	}
	return nil
}

// isHTTPURL reports whether raw is an absolute http:// or https:// address
// with a host. This is the one URL check in the dashboard: billing.base_url,
// app.base_url and a graph schedule's source_url all go through it, so an
// address accepted in one place cannot be rejected in another.
func isHTTPURL(raw string) bool {
	u, err := url.Parse(strings.TrimSpace(raw))
	return err == nil && (u.Scheme == "http" || u.Scheme == "https") && u.Host != ""
}

// cactiAuthModes are the three ways the graph fetcher may talk to Cacti. The
// values come from the client itself: it silently falls back to "none" for any
// mode it does not know, so a spelling that drifted apart here would turn
// authentication off without a word.
var cactiAuthModes = map[string]bool{
	cacti.AuthNone: true, cacti.AuthBasic: true, cacti.AuthSession: true,
}

// validateCacti checks the Cacti credentials.
//
// The username rule is deliberately strict: "basic" and "session" both dial
// Cacti with a username, and Cacti answers a missing login with HTTP 200 and
// its login page rather than an error. A graph schedule configured without a
// username therefore keeps "succeeding" while delivering an HTML page nobody
// looks at. Because validateSettings sees only the submitted values, a PUT
// that switches the mode must carry the username with it — the settings form
// always sends all three fields together, and an explicit rejection beats a
// silent half-configuration.
func validateCacti(values map[string]string) error {
	// Checked before the auth mode and independently of it: the base address is
	// what every id-and-range schedule is built on, so a typo here breaks every
	// graph at once while the credentials still look perfectly fine.
	if base, ok := values["cacti.base_url"]; ok && strings.TrimSpace(base) != "" {
		if !isHTTPURL(base) {
			return errors.New("cacti.base_url harus alamat http:// atau https:// yang valid")
		}
	}
	raw, ok := values["cacti.auth"]
	if !ok {
		return nil
	}
	mode := strings.TrimSpace(raw)
	if mode == "" {
		mode = cacti.AuthNone
	}
	if !cactiAuthModes[mode] {
		return errors.New("cacti.auth harus none, basic atau session")
	}
	if mode == cacti.AuthNone {
		return nil
	}
	if user, ok := values["cacti.username"]; !ok || strings.TrimSpace(user) == "" {
		return errors.New("nama pengguna Cacti (cacti.username) wajib diisi untuk mode " + mode)
	}
	return nil
}

// supervisorBounds are the two counters that keep an escalation storm from
// turning the supervisor's phone into an alarm clock. Both are whole numbers:
// one is minutes, the other a count, and "7.5" means the operator mistyped.
var supervisorBounds = map[string][2]int{
	"supervisor.window_minutes":      {5, 1440},
	"supervisor.max_per_hour":        {1, 200},
	"supervisor.digest_window_hours": {1, 168},
}

// validateSupervisor checks the escalation settings and, for the numbers,
// rewrites values in place with the normalised form.
func validateSupervisor(values map[string]string) error {
	if raw, ok := values["modem.wifi_self_service"]; ok {
		if v := strings.TrimSpace(raw); v != "true" && v != "false" {
			return errors.New("modem.wifi_self_service harus true atau false")
		}
	}
	if raw, ok := values["modem.try_default_logins"]; ok {
		if v := strings.TrimSpace(raw); v != "true" && v != "false" {
			return errors.New("modem.try_default_logins harus true atau false")
		}
	}
	if raw, ok := values["modem.wifi_cooldown_minutes"]; ok && strings.TrimSpace(raw) != "" {
		n, err := strconv.Atoi(strings.TrimSpace(raw))
		if err != nil || n < 0 || n > 1440 {
			return errors.New("modem.wifi_cooldown_minutes harus bilangan bulat 0 sampai 1440")
		}
	}
	for _, key := range []string{"supervisor.enabled", "supervisor.allow_ai_request", "supervisor.digest_enabled"} {
		if raw, ok := values[key]; ok {
			if v := strings.TrimSpace(raw); v != "true" && v != "false" {
				return errors.New(key + " harus true atau false")
			}
		}
	}
	for key, bounds := range supervisorBounds {
		raw, ok := values[key]
		if !ok || strings.TrimSpace(raw) == "" {
			continue
		}
		n, err := strconv.Atoi(strings.TrimSpace(raw))
		if err != nil {
			return errors.New(key + " harus berupa bilangan bulat")
		}
		if n < bounds[0] || n > bounds[1] {
			return errors.New(key + " harus antara " + strconv.Itoa(bounds[0]) + " dan " + strconv.Itoa(bounds[1]))
		}
	}
	if raw, ok := values["supervisor.numbers"]; ok {
		cleaned, err := normalizeSupervisorNumbers(raw)
		if err != nil {
			return err
		}
		// Write the normalised digits back so the database holds exactly what
		// the gateway will dial. Storing "0812…" verbatim would look right in
		// the form and fail silently at send time, which is the one failure
		// mode this feature cannot afford.
		values["supervisor.numbers"] = cleaned
	}
	if raw, ok := values["supervisor.digest_times"]; ok {
		mins, err := scheduler.ParseDigestTimes(raw)
		if err != nil {
			return err
		}
		if len(mins) > 6 {
			return errors.New("jam laporan maksimal 6 waktu per hari")
		}
		// Stored in the one form the scheduler reads, so "8:0" in the form
		// becomes "08:00" in the database and in the next page load.
		values["supervisor.digest_times"] = scheduler.FormatDigestTimes(mins)
	}
	if enabled, ok := values["supervisor.digest_enabled"]; ok && strings.TrimSpace(enabled) == "true" {
		if times, ok := values["supervisor.digest_times"]; ok && strings.TrimSpace(times) == "" {
			return errors.New("isi minimal satu jam kirim sebelum mengaktifkan laporan berkala")
		}
	}
	// The "enabled with nobody to page" check is not here: a fleet can be
	// configured entirely with per-device numbers and an empty global field,
	// and answering that needs the device rows. See supervisorHasRecipients.
	return nil
}

// supervisorHasRecipients rejects switching escalation on when nobody would be
// paged. The global list is not the only place recipients can live any more:
// a device carries its own, so a fleet where every device names its own
// supervisor and the global field is blank is correctly configured and must be
// allowed to turn the feature on.
//
// Only checked when the switch itself is in the payload, which is what the
// settings form sends: a partial PUT that changes an unrelated field must not
// start failing because of this.
func (s *Server) supervisorHasRecipients(ctx context.Context, values map[string]string) error {
	enabled, ok := values["supervisor.enabled"]
	if !ok || strings.TrimSpace(enabled) != "true" {
		return nil
	}
	// The payload wins over the stored value when it carries the list, since
	// that is the value about to be written.
	numbers, inPayload := values["supervisor.numbers"]
	if !inPayload {
		numbers = s.db.GetSetting(ctx, "supervisor.numbers", "")
	}
	if strings.TrimSpace(numbers) != "" {
		return nil
	}
	devs, err := s.db.ListDevices(ctx)
	if err != nil {
		// Unreadable devices must not block a settings save; the escalation
		// path checks its own recipients again before it pages anyone.
		s.log.Warn("httpapi: gagal memuat perangkat untuk cek supervisor", "err", err)
		return nil
	}
	for _, d := range devs {
		if strings.TrimSpace(d.SupervisorNumbers) != "" {
			return nil
		}
	}
	return errors.New("isi minimal satu nomor supervisor sebelum mengaktifkan eskalasi — " +
		"di pengaturan ini, atau di salah satu perangkat")
}

// normalizeSupervisorNumbers turns the operator's comma-separated list into the
// canonical digits the gateway dials, rejecting the whole value as soon as one
// entry is unusable — a half-accepted list would page only some of the shift.
func normalizeSupervisorNumbers(raw string) (string, error) {
	return normalizeNumberList(raw, "supervisor")
}

// normalizeNumberList adalah isi normalizeSupervisorNumbers dengan label
// peran di pesan galatnya, supaya daftar owner divalidasi dengan aturan yang
// sama persis tanpa menyebut dirinya "nomor supervisor".
func normalizeNumberList(raw, label string) (string, error) {
	// ResolveJID needs no live WhatsApp session: it is pure parsing, and this
	// borrows it so the dashboard normalises numbers exactly like the sender.
	resolver := &wa.Manager{}

	out := make([]string, 0, 4)
	seen := make(map[string]bool, 4)
	for _, part := range strings.Split(raw, ",") {
		entry := strings.TrimSpace(part)
		if entry == "" {
			continue
		}
		jid, err := resolver.ResolveJID(entry)
		if err != nil {
			return "", errors.New("nomor " + label + " tidak valid: \"" + entry +
				"\" — pakai format 08xxxxxxxxxx, 62xxxxxxxxxx atau +62xxxxxxxxxx")
		}
		if jid.Server != types.DefaultUserServer {
			return "", errors.New("nomor " + label + " \"" + entry +
				"\" bukan nomor pribadi — grup dan alamat tersembunyi tidak bisa dipakai")
		}
		if seen[jid.User] {
			continue
		}
		seen[jid.User] = true
		out = append(out, jid.User)
	}
	return strings.Join(out, ","), nil
}

// firstNonEmpty returns the first non-blank value.
func firstNonEmpty(values ...string) string {
	for _, v := range values {
		if strings.TrimSpace(v) != "" {
			return v
		}
	}
	return ""
}

// sortedKeys lists map keys in a stable order for the audit log.
func sortedKeys(m map[string]string) []string {
	out := make([]string, 0, len(m))
	for k := range m {
		out = append(out, k)
	}
	for i := 1; i < len(out); i++ {
		for j := i; j > 0 && out[j] < out[j-1]; j-- {
			out[j], out[j-1] = out[j-1], out[j]
		}
	}
	return out
}

// aiTestRequest is the body of POST /api/settings/ai-test. AgentID is optional
// and lets the agents page try one specific persona instead of the global one.
type aiTestRequest struct {
	Prompt  string `json:"prompt"`
	AgentID int64  `json:"agent_id"`
}

// apiAITest sends one short prompt through the live AI client.
func (s *Server) apiAITest(w http.ResponseWriter, r *http.Request) {
	var req aiTestRequest
	if !decodeBody(w, r, &req) {
		return
	}
	prompt := strings.TrimSpace(req.Prompt)
	if prompt == "" {
		prompt = "halo"
	}
	if s.ai == nil || !s.ai.Ready() {
		writeErr(w, http.StatusServiceUnavailable, "AI belum dikonfigurasi, isi API key terlebih dahulu")
		return
	}
	system := "Kamu adalah asisten uji coba. Jawab singkat dalam bahasa Indonesia."
	req2 := ai.ChatRequest{Messages: []ai.Message{}}
	if req.AgentID > 0 {
		agent, err := s.db.AgentByID(r.Context(), req.AgentID)
		if err != nil {
			writeErr(w, http.StatusNotFound, "agen tidak ditemukan")
			return
		}
		if strings.TrimSpace(agent.SystemPrompt) != "" {
			system = agent.SystemPrompt
		}
		req2.Model = agent.Model
		req2.Temperature = agent.Temperature
		req2.MaxTokens = agent.MaxTokens
	}
	req2.Messages = []ai.Message{{Role: "system", Content: system}, {Role: "user", Content: prompt}}

	start := time.Now()
	var reply string
	resp, err := s.ai.Chat(r.Context(), req2)
	if err == nil {
		reply = resp.Content
	}
	latency := time.Since(start).Milliseconds()
	if err != nil {
		writeJSON(w, http.StatusBadGateway, map[string]any{
			"ok":         false,
			"error":      err.Error(),
			"latency_ms": latency,
		})
		return
	}
	writeJSON(w, http.StatusOK, map[string]any{
		"ok":         true,
		"reply":      reply,
		"latency_ms": latency,
	})
}

// truncate shortens upstream error text for display.
func truncate(v string, n int) string {
	r := []rune(strings.TrimSpace(v))
	if len(r) <= n {
		return string(r)
	}
	return string(r[:n]) + "…"
}

// apiBillingTest answers POST /api/settings/billing-test: it pings the billing
// gateway and counts the tools it offers.
func (s *Server) apiBillingTest(w http.ResponseWriter, r *http.Request) {
	if s.billing == nil || !s.billing.Ready() {
		writeErr(w, http.StatusServiceUnavailable, "Billing belum dikonfigurasi, isi URL dan kunci layanan terlebih dahulu")
		return
	}
	start := time.Now()
	err := s.billing.Ping(r.Context())
	latency := time.Since(start).Milliseconds()
	count := 0
	names := []string{}
	if err == nil {
		var tools []ai.Tool
		if tools, err = s.billing.Tools(r.Context()); err == nil {
			count = len(tools)
			for _, t := range tools {
				names = append(names, t.Function.Name)
			}
		}
	}
	if err != nil {
		s.log.Warn("httpapi: tes billing gagal", "err", err)
		writeJSON(w, http.StatusBadGateway, map[string]any{
			"ok":         false,
			"error":      "Billing tidak dapat dihubungi: " + truncate(err.Error(), 300),
			"latency_ms": latency,
		})
		return
	}
	s.billingTools.Store(int64(count))
	s.billingNames.Store(names)
	writeJSON(w, http.StatusOK, map[string]any{"ok": true, "latency_ms": latency, "tools": count, "tool_names": names})
}

// apiGoogleTest answers POST /api/settings/google-test.
//
// Membaca kalender dan spreadsheet yang dikonfigurasi, satu per satu, dan
// melaporkan keduanya terpisah. Ada karena satu langkah pemasangan tidak bisa
// dikerjakan dari dalam aplikasi ini: kalender dan spreadsheet-nya harus
// DIBAGIKAN ke alamat email service account. Tanpa tombol ini, pemilik baru
// tahu ia lupa membagikan saat teknisi di lapangan bertanya jadwal dan
// mendapat jawaban "gagal".
func (s *Server) apiGoogleTest(w http.ResponseWriter, r *http.Request) {
	current, err := s.db.AllSettings(r.Context())
	if err != nil {
		s.fail(w, r, err, "gagal membaca pengaturan")
		return
	}
	raw := strings.TrimSpace(current["google.credentials"])
	if raw == "" {
		writeErr(w, http.StatusServiceUnavailable, "Kredensial Google belum diisi")
		return
	}
	creds, err := google.ParseCredentials([]byte(raw))
	if err != nil {
		writeJSON(w, http.StatusOK, map[string]any{"ok": false, "error": err.Error()})
		return
	}
	klien := google.New(creds)
	out := map[string]any{"ok": true, "email": creds.Email()}

	// Dua pemeriksaan terpisah, dan yang satu tidak membatalkan yang lain:
	// kalender yang sudah benar tetap dilaporkan benar walaupun spreadsheet
	// belum dibagikan, karena keduanya memang dipasang satu per satu.
	if id := strings.TrimSpace(current["google.calendar_id"]); id != "" {
		nama, err := klien.PeriksaKalender(r.Context(), id)
		if err != nil {
			out["ok"] = false
			out["calendar_error"] = truncate(err.Error(), 300)
		} else {
			out["calendar"] = nama
		}
	}
	if id := strings.TrimSpace(current["google.sheet_id"]); id != "" {
		judul, tab, err := klien.PeriksaSheet(r.Context(), id)
		if err != nil {
			out["ok"] = false
			out["sheet_error"] = truncate(err.Error(), 300)
		} else {
			out["sheet"] = judul
			out["sheet_tabs"] = tab
		}
	}
	if out["calendar"] == nil && out["sheet"] == nil && out["calendar_error"] == nil && out["sheet_error"] == nil {
		out["ok"] = false
		out["error"] = "Belum ada id kalender atau id spreadsheet yang diisi"
	}
	writeJSON(w, http.StatusOK, out)
}

// apiAIModels answers GET /api/ai/models.
func (s *Server) apiAIModels(w http.ResponseWriter, r *http.Request) {
	if s.ai == nil {
		writeErr(w, http.StatusServiceUnavailable, "AI belum dikonfigurasi")
		return
	}
	models, err := s.ai.Models(r.Context())
	if err != nil {
		s.log.Warn("httpapi: gagal memuat daftar model", "err", err)
		writeErr(w, http.StatusBadGateway, "gagal memuat daftar model: "+err.Error())
		return
	}
	if models == nil {
		models = []ai.ModelInfo{}
	}
	writeJSON(w, http.StatusOK, models)
}

// apiMe answers GET /api/me.
func (s *Server) apiMe(w http.ResponseWriter, r *http.Request) {
	user := userFrom(r.Context())
	out := map[string]any{"user": user}
	if stats, err := s.db.Stats(r.Context()); err == nil {
		out["stats"] = stats
	} else {
		s.log.Warn("httpapi: gagal memuat statistik", "err", err)
		out["stats"] = nil
	}
	writeJSON(w, http.StatusOK, out)
}

// apiWS upgrades an authenticated request to the realtime event stream.
func (s *Server) apiWS(w http.ResponseWriter, r *http.Request) {
	if s.hub == nil {
		writeErr(w, http.StatusServiceUnavailable, "layanan realtime belum siap")
		return
	}
	s.hub.ServeWS(w, r)
}

// apiActivity answers GET /api/activity.
func (s *Server) apiActivity(w http.ResponseWriter, r *http.Request) {
	limit := intQuery(r, "limit", 50, 1, 200)
	rows, err := s.db.ListActivity(r.Context(), limit)
	if err != nil {
		s.fail(w, r, err, "gagal memuat aktivitas")
		return
	}
	if rows == nil {
		rows = []*store.Activity{}
	}
	writeJSON(w, http.StatusOK, rows)
}

// apiSearch answers GET /api/search across messages and chats.
func (s *Server) apiSearch(w http.ResponseWriter, r *http.Request) {
	q := strings.TrimSpace(r.URL.Query().Get("q"))
	if len([]rune(q)) < 2 {
		writeErr(w, http.StatusBadRequest, "kata kunci minimal 2 karakter")
		return
	}
	limit := intQuery(r, "limit", 30, 1, 100)

	messages, err := s.db.SearchMessages(r.Context(), q, limit)
	if err != nil {
		s.fail(w, r, err, "gagal mencari pesan")
		return
	}
	if messages == nil {
		messages = []*store.Message{}
	}
	chats, err := s.db.ListChats(r.Context(), store.ChatFilter{Search: q, Limit: limit})
	if err != nil {
		s.fail(w, r, err, "gagal mencari percakapan")
		return
	}
	if chats == nil {
		chats = []*store.Chat{}
	}
	writeJSON(w, http.StatusOK, map[string]any{"messages": messages, "chats": chats})
}

// apiStats answers GET /api/stats with everything the dashboard draws.
func (s *Server) apiStats(w http.ResponseWriter, r *http.Request) {
	ctx := r.Context()
	stats, err := s.db.Stats(ctx)
	if err != nil {
		s.fail(w, r, err, "gagal memuat statistik")
		return
	}
	out := map[string]any{"stats": stats}

	perHour, err := s.db.MessagesPerHour(ctx, intQuery(r, "hours", 24, 1, 72))
	if err != nil {
		s.fail(w, r, err, "gagal memuat grafik per jam")
		return
	}
	out["per_hour"] = perHour

	perDay, err := s.db.MessagesPerDay(ctx, intQuery(r, "days", 14, 1, 90))
	if err != nil {
		s.fail(w, r, err, "gagal memuat grafik harian")
		return
	}
	out["per_day"] = perDay

	topChats, err := s.db.TopChats(ctx, intQuery(r, "top", 8, 1, 50))
	if err != nil {
		s.fail(w, r, err, "gagal memuat percakapan teratas")
		return
	}
	out["top_chats"] = topChats

	activity, err := s.db.ListActivity(ctx, 12)
	if err != nil {
		s.fail(w, r, err, "gagal memuat aktivitas")
		return
	}
	if activity == nil {
		activity = []*store.Activity{}
	}
	out["activity"] = activity
	out["devices"] = s.deviceViews(ctx)

	writeJSON(w, http.StatusOK, out)
}

// userRequest is the body of POST and PATCH /api/users.
type userRequest struct {
	Username    *string `json:"username"`
	Email       *string `json:"email"`
	DisplayName *string `json:"display_name"`
	Password    *string `json:"password"`
	Role        *string `json:"role"`
	IsActive    *bool   `json:"is_active"`
}

// validRole reports whether a role string is one of the three known roles.
func validRole(role string) bool {
	switch role {
	case store.RoleAdmin, store.RoleOperator, store.RoleViewer:
		return true
	}
	return false
}

// apiListUsers answers GET /api/users.
func (s *Server) apiListUsers(w http.ResponseWriter, r *http.Request) {
	users, err := s.db.ListUsers(r.Context())
	if err != nil {
		s.fail(w, r, err, "gagal memuat daftar pengguna")
		return
	}
	if users == nil {
		users = []*store.User{}
	}
	writeJSON(w, http.StatusOK, users)
}

// apiCreateUser answers POST /api/users.
func (s *Server) apiCreateUser(w http.ResponseWriter, r *http.Request) {
	var req userRequest
	if !decodeBody(w, r, &req) {
		return
	}
	username := strings.ToLower(strOr(req.Username, ""))
	if username == "" {
		writeErr(w, http.StatusBadRequest, "nama pengguna wajib diisi")
		return
	}
	if len(username) < 3 || len(username) > 32 || strings.ContainsAny(username, " \t\n") {
		writeErr(w, http.StatusBadRequest, "nama pengguna harus 3-32 karakter tanpa spasi")
		return
	}
	password := strOr(req.Password, "")
	if len(password) < 8 {
		writeErr(w, http.StatusBadRequest, "kata sandi minimal 8 karakter")
		return
	}
	role := strOr(req.Role, store.RoleOperator)
	if !validRole(role) {
		writeErr(w, http.StatusBadRequest, "peran harus admin, operator atau viewer")
		return
	}
	email := strOr(req.Email, "")
	if email != "" {
		if _, err := mail.ParseAddress(email); err != nil {
			writeErr(w, http.StatusBadRequest, "alamat email tidak valid")
			return
		}
	}
	if _, err := s.db.UserByUsername(r.Context(), username); err == nil {
		writeErr(w, http.StatusConflict, "nama pengguna sudah digunakan")
		return
	} else if !errors.Is(err, store.ErrNotFound) {
		s.fail(w, r, err, "gagal memeriksa nama pengguna")
		return
	}

	u := &store.User{
		Username:    username,
		Email:       email,
		DisplayName: strOr(req.DisplayName, username),
		Role:        role,
		IsActive:    boolOr(req.IsActive, true),
	}
	if err := s.db.CreateUser(r.Context(), u, password); err != nil {
		s.fail(w, r, err, "gagal menyimpan pengguna")
		return
	}
	s.audit(r, "user.create", u.Username)
	writeJSON(w, http.StatusCreated, u)
}

// apiUpdateUser answers PATCH /api/users/{id}.
func (s *Server) apiUpdateUser(w http.ResponseWriter, r *http.Request) {
	id, err := idParam(r)
	if err != nil {
		writeErr(w, http.StatusBadRequest, "id pengguna tidak valid")
		return
	}
	target, err := s.db.UserByID(r.Context(), id)
	if err != nil {
		s.fail(w, r, err, "gagal memuat pengguna")
		return
	}
	var req userRequest
	if !decodeBody(w, r, &req) {
		return
	}
	actor := userFrom(r.Context())

	if req.DisplayName != nil {
		name := strings.TrimSpace(*req.DisplayName)
		if name == "" {
			writeErr(w, http.StatusBadRequest, "nama tampilan wajib diisi")
			return
		}
		target.DisplayName = name
	}
	if req.Email != nil {
		email := strings.TrimSpace(*req.Email)
		if email != "" {
			if _, err := mail.ParseAddress(email); err != nil {
				writeErr(w, http.StatusBadRequest, "alamat email tidak valid")
				return
			}
		}
		target.Email = email
	}
	if req.Role != nil {
		role := strings.TrimSpace(*req.Role)
		if !validRole(role) {
			writeErr(w, http.StatusBadRequest, "peran harus admin, operator atau viewer")
			return
		}
		if actor != nil && actor.ID == target.ID && role != store.RoleAdmin {
			writeErr(w, http.StatusBadRequest, "kamu tidak dapat menurunkan peranmu sendiri")
			return
		}
		target.Role = role
	}
	if req.IsActive != nil {
		if actor != nil && actor.ID == target.ID && !*req.IsActive {
			writeErr(w, http.StatusBadRequest, "kamu tidak dapat menonaktifkan akunmu sendiri")
			return
		}
		target.IsActive = *req.IsActive
	}

	newPassword := ""
	if req.Password != nil {
		newPassword = strings.TrimSpace(*req.Password)
		if newPassword != "" && len(newPassword) < 8 {
			writeErr(w, http.StatusBadRequest, "kata sandi minimal 8 karakter")
			return
		}
	}
	if err := s.db.UpdateUser(r.Context(), target, newPassword); err != nil {
		s.fail(w, r, err, "gagal menyimpan pengguna")
		return
	}
	s.audit(r, "user.update", target.Username)
	writeJSON(w, http.StatusOK, target)
}

// apiDeleteUser answers DELETE /api/users/{id}.
func (s *Server) apiDeleteUser(w http.ResponseWriter, r *http.Request) {
	id, err := idParam(r)
	if err != nil {
		writeErr(w, http.StatusBadRequest, "id pengguna tidak valid")
		return
	}
	actor := userFrom(r.Context())
	if actor != nil && actor.ID == id {
		writeErr(w, http.StatusBadRequest, "kamu tidak dapat menghapus akunmu sendiri")
		return
	}
	target, err := s.db.UserByID(r.Context(), id)
	if err != nil {
		s.fail(w, r, err, "gagal memuat pengguna")
		return
	}
	if err := s.db.DeleteUser(r.Context(), id); err != nil {
		s.fail(w, r, err, "gagal menghapus pengguna")
		return
	}
	s.audit(r, "user.delete", target.Username)
	writeJSON(w, http.StatusOK, map[string]any{"ok": true})
}

// apiKeyView hides the secret of an existing key behind a short preview.
type apiKeyView struct {
	*store.APIKey
	Key     string `json:"key"`
	Preview string `json:"preview"`
}

// maskKey renders only the tail of a secret.
func maskKey(key string) string {
	if len(key) <= 4 {
		return "••••"
	}
	return "••••" + key[len(key)-4:]
}

// apiListKeys answers GET /api/keys with masked secrets.
func (s *Server) apiListKeys(w http.ResponseWriter, r *http.Request) {
	keys, err := s.db.ListAPIKeys(r.Context())
	if err != nil {
		s.fail(w, r, err, "gagal memuat API key")
		return
	}
	out := make([]apiKeyView, 0, len(keys))
	for _, k := range keys {
		out = append(out, apiKeyView{APIKey: k, Key: "", Preview: maskKey(k.Key)})
	}
	writeJSON(w, http.StatusOK, out)
}

// keyRequest is the body of POST /api/keys.
type keyRequest struct {
	Name     string `json:"name"`
	DeviceID string `json:"device_id"`
}

// apiCreateKey answers POST /api/keys and returns the plaintext key once.
func (s *Server) apiCreateKey(w http.ResponseWriter, r *http.Request) {
	var req keyRequest
	if !decodeBody(w, r, &req) {
		return
	}
	name := strings.TrimSpace(req.Name)
	if name == "" {
		writeErr(w, http.StatusBadRequest, "nama API key wajib diisi")
		return
	}
	deviceID := strings.TrimSpace(req.DeviceID)
	if deviceID != "" {
		if _, err := s.db.DeviceByID(r.Context(), deviceID); err != nil {
			writeErr(w, http.StatusBadRequest, "perangkat tidak ditemukan")
			return
		}
	}
	key := &store.APIKey{Name: name, DeviceID: deviceID, Enabled: true}
	if err := s.db.CreateAPIKey(r.Context(), key); err != nil {
		s.fail(w, r, err, "gagal membuat API key")
		return
	}
	s.audit(r, "apikey.create", name)
	writeJSON(w, http.StatusCreated, key)
}

// apiDeleteKey answers DELETE /api/keys/{id}.
func (s *Server) apiDeleteKey(w http.ResponseWriter, r *http.Request) {
	id, err := idParam(r)
	if err != nil {
		writeErr(w, http.StatusBadRequest, "id API key tidak valid")
		return
	}
	if err := s.db.DeleteAPIKey(r.Context(), id); err != nil {
		s.fail(w, r, err, "gagal menghapus API key")
		return
	}
	s.audit(r, "apikey.delete", itoa(int(id)))
	writeJSON(w, http.StatusOK, map[string]any{"ok": true})
}

// apiSupervisorTest answers POST /api/settings/supervisor-test. A wrong
// supervisor number is the likeliest misconfiguration of the whole feature and
// it fails silently — the escalation simply never arrives — so the operator
// gets a way to prove the number before trusting it. The send writes no
// escalation row, spends no dedupe window and takes no chat over.
func (s *Server) apiSupervisorTest(w http.ResponseWriter, r *http.Request) {
	if s.bot == nil {
		writeErr(w, http.StatusServiceUnavailable, "Mesin bot belum siap")
		return
	}
	// An optional device_id tests that one device's own recipient list, which
	// is the only way to prove a per-device number before trusting it. Empty
	// keeps the old behaviour: the first connected device.
	start := time.Now()
	sent, err := s.bot.SendSupervisorTest(r.Context(), strings.TrimSpace(r.URL.Query().Get("device_id")))
	latency := time.Since(start).Milliseconds()
	if err != nil {
		s.log.Warn("httpapi: tes supervisor gagal", "err", err)
		writeJSON(w, http.StatusBadGateway, map[string]any{
			"ok": false, "error": truncate(err.Error(), 300), "latency_ms": latency,
		})
		return
	}
	writeJSON(w, http.StatusOK, map[string]any{
		"ok": true, "sent": len(sent), "numbers": sent, "failed": []any{}, "latency_ms": latency,
	})
}

// apiSupervisorDigestNow answers POST /api/settings/supervisor-digest. It sends
// the digest for the configured window right away, so an operator can see the
// report they are about to schedule instead of waiting for the evening.
func (s *Server) apiSupervisorDigestNow(w http.ResponseWriter, r *http.Request) {
	if s.bot == nil || s.scheduler == nil {
		writeErr(w, http.StatusServiceUnavailable, "Mesin bot belum siap")
		return
	}
	start := time.Now()
	now := time.Now()
	res, err := s.bot.SendSupervisorDigest(r.Context(), now.Add(-s.scheduler.DigestWindow(r.Context())), now)
	latency := time.Since(start).Milliseconds()
	if err != nil {
		s.log.Warn("httpapi: laporan supervisor gagal", "err", err)
		writeJSON(w, http.StatusBadGateway, map[string]any{
			"ok": false, "error": truncate(err.Error(), 300), "latency_ms": latency,
		})
		return
	}
	writeJSON(w, http.StatusOK, map[string]any{
		"ok": true, "sent": len(res.Sent), "numbers": res.Sent, "chats": res.Chats,
		"incoming": res.Incoming, "ai_replies": res.AIReplies, "text": res.Text, "latency_ms": latency,
	})
}

// apiOwnerDigestNow menjawab POST /api/settings/owner-digest: mengirim
// ringkasan harian owner saat itu juga tanpa menyentuh jadwal, supaya
// operator bisa melihat isinya — dan membuktikan nomor owner serta saklar
// owner di billing — sebelum mempercayai jadwalnya.
func (s *Server) apiOwnerDigestNow(w http.ResponseWriter, r *http.Request) {
	if s.bot == nil {
		writeErr(w, http.StatusServiceUnavailable, "Mesin bot belum siap")
		return
	}
	start := time.Now()
	res, err := s.bot.SendOwnerDigest(r.Context())
	latency := time.Since(start).Milliseconds()
	if err != nil {
		s.log.Warn("httpapi: ringkasan owner gagal", "err", err)
		writeJSON(w, http.StatusBadGateway, map[string]any{
			"ok": false, "error": truncate(err.Error(), 300), "latency_ms": latency,
		})
		return
	}
	writeJSON(w, http.StatusOK, map[string]any{
		"ok": true, "sent": len(res.Sent), "numbers": res.Sent, "ai": res.AI,
		"text": res.Text, "latency_ms": latency,
	})
}

// apiListEscalations answers GET /api/escalations. This list is the only way
// anyone can tell whether the escalation rules fire too often: without it a
// false-positive rate is anecdote, not a number.
func (s *Server) apiListEscalations(w http.ResponseWriter, r *http.Request) {
	limit := 20
	if n, err := strconv.Atoi(strings.TrimSpace(r.URL.Query().Get("limit"))); err == nil && n > 0 && n <= 200 {
		limit = n
	}
	// status narrows the list to what is still waiting on somebody, which is
	// the only part of this history an operator can act on. The Indonesian
	// words are accepted too, because that is what the dashboard and the
	// supervisor's own tool speak.
	status := ""
	switch strings.ToLower(strings.TrimSpace(r.URL.Query().Get("status"))) {
	case "open", "terbuka":
		status = store.EscalationOpen
	case "resolved", "selesai":
		status = store.EscalationResolved
	}
	rows, err := s.db.ListEscalationsByStatus(r.Context(), status, limit)
	if err != nil {
		s.fail(w, r, err, "gagal memuat riwayat eskalasi")
		return
	}
	if rows == nil {
		rows = []*store.Escalation{}
	}
	writeJSON(w, http.StatusOK, rows)
}

// resolveRequest is the body of POST /api/escalations/{id}/resolve.
type resolveRequest struct {
	Note string `json:"note"`
}

// apiResolveEscalation closes one hand-over from the dashboard.
//
// The supervisor can close a problem by replying to the bot on WhatsApp; this
// is the same act for whoever is at a keyboard instead. Both paths also hand
// the conversation back to the bot, because a problem that is finished must
// not leave the customer muted with nobody watching.
func (s *Server) apiResolveEscalation(w http.ResponseWriter, r *http.Request) {
	id, err := idParam(r)
	if err != nil {
		writeErr(w, http.StatusBadRequest, "id eskalasi tidak valid")
		return
	}
	var req resolveRequest
	if r.ContentLength > 0 && !decodeBody(w, r, &req) {
		return
	}
	row, err := s.db.EscalationByID(r.Context(), id)
	if err != nil {
		s.fail(w, r, err, "gagal memuat eskalasi")
		return
	}
	by := "operator"
	if u := userFrom(r.Context()); u != nil {
		by = u.Username
	}
	ok, err := s.db.ResolveEscalation(r.Context(), id, by, req.Note)
	if err != nil {
		s.fail(w, r, err, "gagal menutup eskalasi")
		return
	}
	if ok && s.bot != nil {
		if chat, err := s.db.ChatByID(r.Context(), row.ChatID); err == nil {
			if err := s.bot.Release(r.Context(), chat); err != nil {
				s.log.Warn("httpapi: gagal melepas chat setelah eskalasi ditutup", "chat_id", chat.ID, "err", err)
			}
		}
	}
	if ok {
		s.audit(r, "escalation.resolve", row.ChatName)
	}
	fresh, err := s.db.EscalationByID(r.Context(), id)
	if err != nil {
		s.fail(w, r, err, "gagal memuat eskalasi")
		return
	}
	writeJSON(w, http.StatusOK, fresh)
}

// apiCactiTest answers POST /api/settings/cacti-test. A graph schedule fails
// quietly: the picture simply never arrives, or arrives wrong, and nobody
// notices for days. This button proves the URL and the credentials before a
// schedule is trusted with them.
//
// It goes through the scheduler's own fetcher, so the test exercises exactly
// the path a schedule takes — same client, same cookie jar, same check that
// what came back is really an image and not Cacti's login page.
func (s *Server) apiCactiTest(w http.ResponseWriter, r *http.Request) {
	if s.scheduler == nil {
		writeErr(w, http.StatusServiceUnavailable, "penjadwal belum siap")
		return
	}
	var req struct {
		URL        string `json:"url"`
		GraphID    string `json:"graph_id"`
		GraphRange int    `json:"graph_range"`
	}
	if !decodeBody(w, r, &req) {
		return
	}
	// The page resolves an id against whatever is typed in the base-URL field
	// and sends the finished address, so an operator can prove a server before
	// saving it. That is the more useful order, so a supplied URL wins. The id
	// path is the fallback for a caller that only knows the id — it builds
	// against the *stored* base URL, which is what a schedule will use.
	target := strings.TrimSpace(req.URL)
	if target == "" && strings.TrimSpace(req.GraphID) != "" {
		built, err := cacti.GraphURL(s.db.GetSetting(r.Context(), "cacti.base_url", ""),
			req.GraphID, req.GraphRange)
		if err != nil {
			writeErr(w, http.StatusBadRequest, err.Error())
			return
		}
		target = built
	}
	if target == "" {
		writeErr(w, http.StatusBadRequest, "isi ID grafik atau URL grafik yang ingin diuji")
		return
	}

	start := time.Now()
	data, mime, err := s.scheduler.FetchGraph(r.Context(), target)
	latency := time.Since(start).Milliseconds()
	if err != nil {
		// The message is the useful part — it distinguishes a wrong URL from a
		// rejected password from Cacti's login page — so it is passed through
		// whole, as JSON, rather than truncated by the browser's plain-text
		// fallback.
		s.log.Warn("httpapi: tes grafik cacti gagal", "err", err)
		writeJSON(w, http.StatusBadGateway, map[string]any{
			"ok": false, "error": truncate(err.Error(), 400), "latency_ms": latency,
		})
		return
	}
	writeJSON(w, http.StatusOK, map[string]any{
		"ok": true, "mime": mime, "bytes": len(data), "latency_ms": latency,
	})
}
