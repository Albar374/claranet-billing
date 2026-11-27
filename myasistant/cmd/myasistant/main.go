// Command myasistant runs the WhatsApp gateway, its AI auto-reply engine and the
// operator dashboard from a single binary.
package main

import (
	"context"
	"errors"
	"fmt"
	"log/slog"
	"net/http"
	"os"
	"os/signal"
	"path/filepath"
	"strconv"
	"strings"
	"syscall"
	"time"

	"github.com/ragil/myasistant"
	"github.com/ragil/myasistant/internal/ai"
	"github.com/ragil/myasistant/internal/appchat"
	"github.com/ragil/myasistant/internal/billing"
	"github.com/ragil/myasistant/internal/bot"
	"github.com/ragil/myasistant/internal/config"
	"github.com/ragil/myasistant/internal/httpapi"
	"github.com/ragil/myasistant/internal/knowledgebase"
	"github.com/ragil/myasistant/internal/realtime"
	"github.com/ragil/myasistant/internal/scheduler"
	"github.com/ragil/myasistant/internal/store"
	"github.com/ragil/myasistant/internal/wa"
)

func main() {
	if err := run(); err != nil {
		fmt.Fprintln(os.Stderr, "fatal:", err)
		os.Exit(1)
	}
}

func run() error {
	cfg, err := config.Load()
	if err != nil {
		return err
	}
	log := newLogger(cfg.LogLevel)
	slog.SetDefault(log)

	loc, err := time.LoadLocation(cfg.Timezone)
	if err != nil {
		log.Warn("zona waktu tidak dikenal, memakai waktu lokal", "tz", cfg.Timezone, "err", err)
		loc = time.Local
	}

	db, err := store.Open(cfg.DatabaseDSN, loc)
	if err != nil {
		return fmt.Errorf("buka database: %w", err)
	}
	defer func() { _ = db.Close() }()

	ctx, stop := signal.NotifyContext(context.Background(), os.Interrupt, syscall.SIGTERM)
	defer stop()

	if err := seed(ctx, db, cfg, log); err != nil {
		return err
	}
	if err := db.MarkAllDevicesOffline(ctx); err != nil {
		log.Warn("reset status perangkat gagal", "err", err)
	}

	hub := realtime.NewHub(log.With("comp", "realtime"))

	aiClient := ai.New(
		db.GetSetting(ctx, "ai.base_url", cfg.AIBaseURL),
		db.GetSetting(ctx, "ai.api_key", cfg.AIAPIKey),
		db.GetSetting(ctx, "ai.model", cfg.AIModel),
		log.With("comp", "ai"),
	)

	// Billing gateway (MyPandawa). Settings win over the environment, exactly
	// like the AI client, so an operator can point the bot at another billing
	// server from the dashboard without touching the service file. Leaving both
	// empty simply switches the integration off.
	billingClient := billing.New(
		db.GetSetting(ctx, "billing.base_url", os.Getenv("BILLING_BASE_URL")),
		db.GetSetting(ctx, "billing.service_key", os.Getenv("BILLING_SERVICE_KEY")),
		log.With("comp", "billing"),
	)
	if secs, err := strconv.Atoi(strings.TrimSpace(db.GetSetting(ctx, "billing.timeout", ""))); err == nil && secs > 0 {
		billingClient.SetTimeout(time.Duration(secs) * time.Second)
	}

	container, err := wa.NewContainer(ctx, cfg.DatabaseDSN, log.With("comp", "whatsmeow"))
	if err != nil {
		return fmt.Errorf("buka penyimpanan whatsapp: %w", err)
	}
	defer func() { _ = container.Close() }()

	manager := wa.New(wa.Options{
		DB:        db,
		Hub:       hub,
		Log:       log.With("comp", "wa"),
		MediaDir:  cfg.MediaDir(),
		Container: container,
	})

	// The bot sends through the app channel, which routes by device: chats
	// from the customer app (virtual device "app") go back to billing, every
	// WhatsApp device goes to the manager exactly as before.
	appChannel := appchat.New(db, manager, hub, log.With("comp", "appchat"))
	engine := bot.New(db, aiClient, appChannel, hub, log.With("comp", "bot"))
	engine.SetBilling(billingClient)
	appChannel.SetBilling(engine.Billing)
	appChannel.SetMessageHook(engine.HandleIncoming)
	// The same directory wa writes attachments into: it is where the reply
	// pipeline reads the pictures a customer sends before showing them to the
	// model.
	engine.SetMediaDir(cfg.MediaDir())
	manager.SetMessageHook(engine.HandleIncoming)
	// A reply typed in the WhatsApp app on the phone means a human took the
	// conversation over; without this the bot would keep answering on top.
	manager.SetOutgoingHook(engine.NoteOutgoingFromPhone)
	if base, keySet := billingClient.Config(); keySet {
		log.Info("integrasi billing aktif", "base_url", base)
	}

	sched := scheduler.New(db, manager, engine, hub, loc, log.With("comp", "scheduler"))
	// Daily database copy next to the data, where the service may write.
	sched.SetBackupDir(filepath.Join(cfg.DataDir, "backup"))

	srv, err := httpapi.New(httpapi.Deps{
		Cfg:       cfg,
		DB:        db,
		WA:        manager,
		Bot:       engine,
		AI:        aiClient,
		Billing:   billingClient,
		Scheduler: sched,
		Hub:       hub,
		App:       appChannel,
		Log:       log.With("comp", "http"),
		Web:       myasistant.Web(),
		Version:   myasistant.Version,
	})
	if err != nil {
		return fmt.Errorf("siapkan server http: %w", err)
	}

	if err := manager.Start(ctx); err != nil {
		log.Warn("sebagian perangkat gagal terhubung", "err", err)
	}
	sched.Start(ctx)

	httpSrv := &http.Server{
		Addr:              cfg.Listen,
		Handler:           srv.Handler(),
		ReadHeaderTimeout: 15 * time.Second,
		IdleTimeout:       120 * time.Second,
	}

	errCh := make(chan error, 1)
	go func() {
		log.Info("myasistant siap", "listen", cfg.Listen, "url", cfg.BaseURL, "tz", loc.String(), "versi", myasistant.Version)
		if err := httpSrv.ListenAndServe(); err != nil && !errors.Is(err, http.ErrServerClosed) {
			errCh <- err
		}
	}()

	select {
	case err := <-errCh:
		return err
	case <-ctx.Done():
		log.Info("mematikan layanan")
	}

	shutdownCtx, cancel := context.WithTimeout(context.Background(), 20*time.Second)
	defer cancel()
	if err := httpSrv.Shutdown(shutdownCtx); err != nil {
		log.Warn("shutdown http", "err", err)
	}
	sched.Stop()
	manager.Stop()
	appChannel.Wait()
	// Last: the reply pipeline writes conversation memory in the background,
	// after the answer has gone out. Waiting here lets a summary that is
	// already in flight finish instead of dying against a closed database --
	// and the manager is stopped first, so nothing new starts.
	engine.WaitBackground()
	return nil
}

func newLogger(level string) *slog.Logger {
	lv := slog.LevelInfo
	switch strings.ToUpper(strings.TrimSpace(level)) {
	case "DEBUG":
		lv = slog.LevelDebug
	case "WARN":
		lv = slog.LevelWarn
	case "ERROR":
		lv = slog.LevelError
	}
	return slog.New(slog.NewTextHandler(os.Stdout, &slog.HandlerOptions{Level: lv}))
}

// seed creates the first administrator, a default AI persona and the baseline
// settings on an empty database.
func seed(ctx context.Context, db *store.DB, cfg *config.Config, log *slog.Logger) error {
	n, err := db.CountUsers(ctx)
	if err != nil {
		return err
	}
	if n == 0 {
		u := &store.User{
			Username:    cfg.AdminUsername,
			Email:       "",
			DisplayName: "Administrator",
			Role:        store.RoleAdmin,
			IsActive:    true,
		}
		if err := db.CreateUser(ctx, u, cfg.AdminPassword); err != nil {
			return fmt.Errorf("buat admin awal: %w", err)
		}
		log.Warn("akun admin awal dibuat — segera ganti kata sandinya",
			"username", cfg.AdminUsername, "password", cfg.AdminPassword)
	} else if cfg.AdminResetPassword {
		// DB sudah terisi: akun admin TIDAK dibuat ulang. Flag ADMIN_RESET_PASSWORD
		// memaksa password admin disetel ulang ke ADMIN_PASSWORD (pemulihan akses).
		u, err := db.UserByUsername(ctx, cfg.AdminUsername)
		if err != nil {
			return fmt.Errorf("reset password admin (%s): %w", cfg.AdminUsername, err)
		}
		if err := db.UpdateUser(ctx, u, cfg.AdminPassword); err != nil {
			return fmt.Errorf("reset password admin: %w", err)
		}
		log.Warn("password admin disetel ulang via ADMIN_RESET_PASSWORD — matikan flag ini setelah login",
			"username", cfg.AdminUsername)
	}

	agents, err := db.ListAgents(ctx)
	if err != nil {
		return err
	}
	if len(agents) == 0 {
		a := &store.Agent{
			Name:  "Asisten Utama",
			Model: cfg.AIModel,
			SystemPrompt: "Kamu adalah asisten customer service WhatsApp untuk {{chat}}. " +
				"Jawab dalam Bahasa Indonesia yang ramah, singkat, dan jelas (maksimal 3 kalimat). " +
				"Gunakan sapaan yang sopan dan sebut nama pelanggan jika diketahui ({{name}}). " +
				"Jangan mengarang informasi: jika tidak yakin, katakan akan dihubungkan ke tim terkait. " +
				"Jangan pernah membagikan data internal, harga yang belum dikonfirmasi, atau janji waktu yang pasti.",
			Temperature:   0.6,
			MaxTokens:     1024,
			HistoryLimit:  12,
			ReplyDelayMS:  1200,
			TypingPreview: true,
			IsDefault:     true,
			Enabled:       true,
		}
		if err := db.CreateAgent(ctx, a); err != nil {
			return fmt.Errorf("buat agen bawaan: %w", err)
		}
	}

	defaults := map[string]string{
		"ai.base_url":                    cfg.AIBaseURL,
		"ai.model":                       cfg.AIModel,
		"ai.enabled":                     "true",
		"ai.temperature":                 "0.6",
		"ai.max_tokens":                  "1024",
		"ai.history_limit":               "12",
		"bot.takeover_minutes":           "30",
		"knowledge.interval_hours":       "24",
		"bot.reply_delay_ms":             "1200",
		"bot.group_trigger":              "",
		"bot.ignore_from_me":             "true",
		"supervisor.digest_times":        "17:00",
		"supervisor.digest_window_hours": "24",
		"app.brand":                      cfg.AppName,
		"app.timezone":                   cfg.Timezone,
	}
	if cfg.AIAPIKey != "" {
		defaults["ai.api_key"] = cfg.AIAPIKey
	}
	for k, v := range defaults {
		if db.GetSetting(ctx, k, "") == "" {
			if err := db.SetSetting(ctx, k, v); err != nil {
				return fmt.Errorf("simpan pengaturan %s: %w", k, err)
			}
		}
	}

	// The billing flows ship with the app rather than being learned from
	// chats. Seeding them every start is deliberate: a flow corrected in the
	// code reaches every installation, while any entry an operator edited or
	// reviewed is left exactly as they left it.
	if res, err := db.EnsureSystemKnowledge(ctx, knowledgebase.Billing()); err != nil {
		log.Warn("pengetahuan alur sistem gagal disimpan", "err", err)
	} else if res.Added > 0 || res.Updated > 0 {
		log.Info("pengetahuan alur sistem disiapkan", "baru", res.Added, "diperbarui", res.Updated, "dibiarkan", res.Kept)
	}

	if cfg.APIKey != "" {
		if _, err := db.APIKeyByValue(ctx, cfg.APIKey); err != nil {
			k := &store.APIKey{Name: "Kunci dari environment", Key: cfg.APIKey, Enabled: true}
			if err := db.CreateAPIKey(ctx, k); err != nil {
				log.Warn("gagal menyimpan API key dari environment", "err", err)
			}
		}
	}
	return nil
}
