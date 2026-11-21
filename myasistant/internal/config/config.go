package config

import (
	"fmt"
	"os"
	"path/filepath"
	"strconv"
	"strings"
)

// Config holds every runtime knob of the gateway. Values come from environment
// variables so the binary stays deployable without a config file.
type Config struct {
	AppName     string
	Env         string
	Listen      string
	BaseURL     string
	DataDir     string
	DatabaseDSN string
	SessionKey  string
	APIKey      string

	AdminUsername string
	AdminPassword string
	// AdminResetPassword memaksa password admin disetel ulang ke AdminPassword
	// saat boot, meski database sudah terisi. Berguna untuk pemulihan akses:
	// akun admin biasanya hanya dibuat sekali (saat DB kosong), sehingga
	// mengubah ADMIN_PASSWORD setelah itu tidak berpengaruh tanpa flag ini.
	AdminResetPassword bool

	AIBaseURL string
	AIAPIKey  string
	AIModel   string

	Timezone string
	LogLevel string
}

func env(key, def string) string {
	if v := strings.TrimSpace(os.Getenv(key)); v != "" {
		return v
	}
	return def
}

func envBool(key string, def bool) bool {
	v := strings.TrimSpace(os.Getenv(key))
	if v == "" {
		return def
	}
	b, err := strconv.ParseBool(v)
	if err != nil {
		return def
	}
	return b
}

// Load builds a Config from the environment, applying sane defaults.
func Load() (*Config, error) {
	home, _ := os.UserHomeDir()
	defaultData := filepath.Join(home, ".myasistant")
	if wd, err := os.Getwd(); err == nil {
		if _, err := os.Stat(filepath.Join(wd, "go.mod")); err == nil {
			defaultData = filepath.Join(wd, "data")
		}
	}

	c := &Config{
		AppName:            env("APP_NAME", "MyAsistant"),
		Env:                env("APP_ENV", "development"),
		Listen:             env("LISTEN_ADDR", ":8080"),
		BaseURL:            env("BASE_URL", "http://localhost:8080"),
		DataDir:            env("DATA_DIR", defaultData),
		SessionKey:         env("SESSION_KEY", ""),
		APIKey:             env("API_KEY", ""),
		AdminUsername:      env("ADMIN_USERNAME", "admin"),
		AdminPassword:      env("ADMIN_PASSWORD", "admin12345"),
		AdminResetPassword: envBool("ADMIN_RESET_PASSWORD", false),
		AIBaseURL:          env("AI_BASE_URL", "https://api.9router.com/v1"),
		AIAPIKey:           env("AI_API_KEY", ""),
		AIModel:            env("AI_MODEL", "openai/gpt-4o-mini"),
		Timezone:           env("TZ_NAME", "Asia/Jakarta"),
		LogLevel:           env("LOG_LEVEL", "INFO"),
	}

	if err := os.MkdirAll(c.DataDir, 0o750); err != nil {
		return nil, fmt.Errorf("create data dir: %w", err)
	}
	if err := os.MkdirAll(filepath.Join(c.DataDir, "media"), 0o750); err != nil {
		return nil, fmt.Errorf("create media dir: %w", err)
	}

	c.DatabaseDSN = env("DATABASE_DSN", "file:"+filepath.Join(c.DataDir, "myasistant.db")+
		"?_pragma=busy_timeout(10000)&_pragma=journal_mode(WAL)&_pragma=foreign_keys(1)&_txlock=immediate")

	return c, nil
}

// MediaDir is where downloaded WhatsApp media is persisted.
func (c *Config) MediaDir() string { return filepath.Join(c.DataDir, "media") }

// SecureCookies reports whether the session cookie must carry the Secure flag.
//
// It defaults to on in production, but an explicit SECURE_COOKIE=false turns it
// off. That escape hatch matters for an internal deployment reached over plain
// HTTP on a LAN address: a browser refuses to store or return a Secure cookie
// over http, so leaving the flag on would lock every operator out of a server
// that is otherwise working perfectly, with no error message to explain why.
func (c *Config) SecureCookies() bool {
	if v := strings.TrimSpace(os.Getenv("SECURE_COOKIE")); v != "" {
		return envBool("SECURE_COOKIE", true)
	}
	return strings.EqualFold(c.Env, "production") || envBool("FORCE_SECURE_COOKIE", false)
}

// IsProduction reports whether the app runs with production defaults.
func (c *Config) IsProduction() bool {
	return strings.EqualFold(c.Env, "production")
}
