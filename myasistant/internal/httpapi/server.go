// Package httpapi implements the whole HTTP surface of MyAsistant: the server-side
// rendered Indonesian dashboard, the session-authenticated JSON API used by
// that dashboard, and the API-key authenticated `/api/v1` gateway that external
// integrations call.
//
// The package owns nothing but transport concerns: it validates input, calls
// into internal/store, internal/wa, internal/bot, internal/ai and
// internal/scheduler, and renders the result as HTML or JSON.
package httpapi

import (
	"crypto/sha256"
	"encoding/hex"
	"encoding/json"
	"fmt"
	"html/template"
	"io/fs"
	"log/slog"
	"net/http"
	"sort"
	"strings"
	"sync"
	"sync/atomic"
	"time"

	"github.com/go-chi/chi/v5"

	"github.com/ragil/myasistant/internal/ai"
	"github.com/ragil/myasistant/internal/appchat"
	"github.com/ragil/myasistant/internal/billing"
	"github.com/ragil/myasistant/internal/bot"
	"github.com/ragil/myasistant/internal/config"
	"github.com/ragil/myasistant/internal/realtime"
	"github.com/ragil/myasistant/internal/scheduler"
	"github.com/ragil/myasistant/internal/store"
	"github.com/ragil/myasistant/internal/wa"
)

// sessionCookie is the name of the dashboard session cookie.
const sessionCookie = "myasistant_session"

// sessionTTL is how long a dashboard login stays valid.
const sessionTTL = 7 * 24 * time.Hour

// pageNames lists every renderable page. The name is both the `Page` key handed
// to the template and the file name under `templates/pages/`.
var pageNames = []string{
	"dashboard",
	"docs",
	"inbox",
	"devices",
	"schedules",
	"reports",
	"report_detail",
	"followups",
	"maintenance",
	"technicians",
	"chat_report",
	"knowledge",
	"prospects",
	"modem_bot",
	"agents",
	"rules",
	"users",
	"settings",
	"profile",
	"login",
	"error",
}

// Deps carries everything the HTTP layer needs. Cfg, DB and Web are mandatory;
// the remaining collaborators may be nil in tests, in which case the routes
// that need them answer 503.
type Deps struct {
	Cfg       *config.Config
	DB        *store.DB
	WA        *wa.Manager
	Bot       *bot.Engine
	AI        *ai.Client
	Billing   *billing.Client
	Scheduler *scheduler.Scheduler
	Hub       *realtime.Hub
	Log       *slog.Logger
	Web       fs.FS // the embedded web/ directory: templates/… and static/…

	// App is the "Aplikasi Pelanggan" channel. Optional: without it
	// /api/v1/inbound answers 503.
	App *appchat.Channel

	// Version is shown in the page footer. It is optional and defaults to "dev".
	Version string
}

// Server renders the dashboard and serves both JSON APIs.
type Server struct {
	cfg     *config.Config
	db      *store.DB
	wa      *wa.Manager
	bot     *bot.Engine
	ai      *ai.Client
	billing *billing.Client
	// billingTools caches the tool count seen by the last connection test, and
	// billingNames the names behind it, so the settings page can show which
	// customer capabilities the gateway actually offers today.
	billingTools atomic.Int64
	billingNames atomic.Value // []string
	scheduler    *scheduler.Scheduler
	app          *appchat.Channel
	hub          *realtime.Hub
	log          *slog.Logger
	web          fs.FS
	version      string
	loc          *time.Location

	tpl    map[string]*template.Template
	router chi.Router
	logins *loginLimiter

	// chatterMu melindungi chatter: obrolan ruang kantor yang disusun AI, di-cache
	// supaya LLM tidak dipanggil tiap permintaan halaman.
	chatterMu sync.Mutex
	chatter   chatterCache
}

// New validates the dependencies, parses every page template and wires the
// router. It returns an error when a mandatory dependency or template is
// missing so the process fails fast at boot instead of at the first request.
func New(d Deps) (*Server, error) {
	if d.Cfg == nil {
		return nil, fmt.Errorf("httpapi: Deps.Cfg wajib diisi")
	}
	if d.DB == nil {
		return nil, fmt.Errorf("httpapi: Deps.DB wajib diisi")
	}
	if d.Web == nil {
		return nil, fmt.Errorf("httpapi: Deps.Web wajib diisi")
	}
	log := d.Log
	if log == nil {
		log = slog.Default()
	}
	version := strings.TrimSpace(d.Version)
	if version == "" {
		version = "dev"
	}

	loc := d.DB.Location()
	if loc == nil {
		loc = time.Local
	}
	if d.Cfg.Timezone != "" {
		if l, err := time.LoadLocation(d.Cfg.Timezone); err == nil {
			loc = l
		}
	}

	s := &Server{
		cfg:       d.Cfg,
		db:        d.DB,
		wa:        d.WA,
		bot:       d.Bot,
		ai:        d.AI,
		billing:   d.Billing,
		scheduler: d.Scheduler,
		app:       d.App,
		hub:       d.Hub,
		log:       log,
		web:       d.Web,
		version:   version,
		loc:       loc,
		logins:    newLoginLimiter(5, 15*time.Minute),
	}

	tpl, err := parseTemplates(d.Web, s.templateFuncs())
	if err != nil {
		return nil, err
	}
	s.tpl = tpl
	s.router = s.routes()
	return s, nil
}

// Handler returns the root http.Handler with every route already mounted.
func (s *Server) Handler() http.Handler { return s.router }

// parseTemplates builds one template set per page: the layout first, then every
// shared partial in a stable order, then the page itself. Parsing the page last
// lets a page redefine a block of the layout, which the login page does.
func parseTemplates(web fs.FS, funcs template.FuncMap) (map[string]*template.Template, error) {
	const layoutPath = "templates/layout.html"
	if _, err := fs.Stat(web, layoutPath); err != nil {
		return nil, fmt.Errorf("httpapi: template %s tidak ditemukan: %w", layoutPath, err)
	}

	partials, err := fs.Glob(web, "templates/partials/*.html")
	if err != nil {
		return nil, fmt.Errorf("httpapi: gagal membaca templates/partials: %w", err)
	}
	sort.Strings(partials)

	out := make(map[string]*template.Template, len(pageNames))
	for _, page := range pageNames {
		pagePath := "templates/pages/" + page + ".html"
		if _, err := fs.Stat(web, pagePath); err != nil {
			return nil, fmt.Errorf("httpapi: template halaman %q hilang (%s): %w", page, pagePath, err)
		}
		files := make([]string, 0, len(partials)+2)
		files = append(files, layoutPath)
		files = append(files, partials...)
		files = append(files, pagePath)

		t, err := template.New(page).Funcs(funcs).ParseFS(web, files...)
		if err != nil {
			return nil, fmt.Errorf("httpapi: gagal parse template halaman %q: %w", page, err)
		}
		if t.Lookup("layout") == nil {
			return nil, fmt.Errorf("httpapi: template halaman %q tidak mendefinisikan blok \"layout\"", page)
		}
		out[page] = t
	}
	return out, nil
}

// templateFuncs is the function map every page template may use.
func (s *Server) templateFuncs() template.FuncMap {
	return template.FuncMap{
		"json":     jsonFunc,
		"fmtTime":  s.fmtTime,
		"fmtDate":  s.fmtDate,
		"since":    s.since,
		"initials": initials,
		"yesno":    yesno,
		"now":      func() time.Time { return time.Now().In(s.loc) },
		"add":      func(a, b int) int { return a + b },
		"dict":     dict,
	}
}

// jsonFunc marshals a value for embedding inside an inline <script> block.
//
// encoding/json does the dangerous part itself: Marshal escapes <, > and & to
// \u003c, \u003e and \u0026, and U+2028/U+2029 to their escapes, so a chat
// name or a message body containing "</script>" cannot terminate the script
// element. This function used to "re-escape" those characters afterwards with
// five ReplaceAll calls whose search and replacement strings were identical —
// the HTML entities in the source had been decoded at some point, leaving
// no-ops that looked like a safety net. They are gone; TestJSONFuncEscaping
// is the real net, and it fails if the marshalling is ever switched to an
// encoder with SetEscapeHTML(false).
func jsonFunc(v any) template.JS {
	b, err := json.Marshal(v)
	if err != nil {
		return template.JS("null")
	}
	return template.JS(b)
}

// anyTime coerces the time-ish values templates receive into a time.Time.
func anyTime(v any) (time.Time, bool) {
	switch t := v.(type) {
	case time.Time:
		return t, !t.IsZero()
	case *time.Time:
		if t == nil {
			return time.Time{}, false
		}
		return *t, !t.IsZero()
	case string:
		for _, layout := range []string{time.RFC3339Nano, time.RFC3339, "2006-01-02 15:04:05", "2006-01-02"} {
			if parsed, err := time.Parse(layout, t); err == nil {
				return parsed, true
			}
		}
	}
	return time.Time{}, false
}

// fmtTime renders a timestamp as "02 Jan 2006 15:04" in the app timezone.
func (s *Server) fmtTime(v any) string {
	t, ok := anyTime(v)
	if !ok {
		return "-"
	}
	return t.In(s.loc).Format("02 Jan 2006 15:04")
}

// fmtDate renders a timestamp as "02 Jan 2006" in the app timezone.
func (s *Server) fmtDate(v any) string {
	t, ok := anyTime(v)
	if !ok {
		return "-"
	}
	return t.In(s.loc).Format("02 Jan 2006")
}

// since renders an Indonesian relative time such as "5 menit lalu".
func (s *Server) since(v any) string {
	t, ok := anyTime(v)
	if !ok {
		return "-"
	}
	d := time.Since(t)
	if d < 0 {
		d = -d
	}
	switch {
	case d < time.Minute:
		return "baru saja"
	case d < time.Hour:
		return fmt.Sprintf("%d menit lalu", int(d.Minutes()))
	case d < 24*time.Hour:
		return fmt.Sprintf("%d jam lalu", int(d.Hours()))
	case d < 30*24*time.Hour:
		return fmt.Sprintf("%d hari lalu", int(d.Hours()/24))
	case d < 365*24*time.Hour:
		return fmt.Sprintf("%d bulan lalu", int(d.Hours()/24/30))
	default:
		return fmt.Sprintf("%d tahun lalu", int(d.Hours()/24/365))
	}
}

// initials reduces a name to at most two uppercase letters for avatars.
func initials(v any) string {
	name := strings.TrimSpace(fmt.Sprintf("%v", v))
	if name == "" {
		return "?"
	}
	parts := strings.Fields(name)
	var sb strings.Builder
	for _, p := range parts {
		r := []rune(p)
		if len(r) == 0 {
			continue
		}
		sb.WriteString(strings.ToUpper(string(r[0])))
		if sb.Len() >= 2 {
			break
		}
	}
	if sb.Len() == 0 {
		r := []rune(name)
		return strings.ToUpper(string(r[0]))
	}
	return sb.String()
}

// yesno renders a boolean as Indonesian "Ya" or "Tidak".
func yesno(v any) string {
	truthy := false
	switch b := v.(type) {
	case bool:
		truthy = b
	case *bool:
		truthy = b != nil && *b
	case string:
		truthy = b != "" && b != "0" && !strings.EqualFold(b, "false")
	case int:
		truthy = b != 0
	case int64:
		truthy = b != 0
	}
	if truthy {
		return "Ya"
	}
	return "Tidak"
}

// dict builds a map from alternating key/value pairs, the usual trick for
// passing several values into a partial.
func dict(values ...any) (map[string]any, error) {
	if len(values)%2 != 0 {
		return nil, fmt.Errorf("dict: jumlah argumen harus genap")
	}
	out := make(map[string]any, len(values)/2)
	for i := 0; i < len(values); i += 2 {
		key, ok := values[i].(string)
		if !ok {
			return nil, fmt.Errorf("dict: kunci harus berupa string")
		}
		out[key] = values[i+1]
	}
	return out, nil
}

// routes wires every handler. The mount order is static assets, the
// unauthenticated auth pages, the authenticated HTML pages, the session JSON
// API and finally the API-key gateway.
func (s *Server) routes() chi.Router {
	r := chi.NewRouter()
	r.Use(s.recoverer, s.requestLogger)

	// 1. static assets (embedded web/static)
	if sub, err := fs.Sub(s.web, "static"); err == nil {
		fileSrv := http.StripPrefix("/static/", http.FileServer(http.FS(sub)))
		r.Handle("/static/*", staticCache(assetETags(sub), fileSrv))
	} else {
		s.log.Warn("httpapi: direktori web/static tidak ditemukan", "err", err)
	}

	// 2. authentication pages
	r.Group(func(g chi.Router) {
		g.Use(s.noStore)
		g.Get("/login", s.handleLoginPage)
		g.Post("/login", s.handleLoginSubmit)
		g.Post("/logout", s.handleLogout)
		g.Get("/logout", s.handleLogout)
	})

	// 3. authenticated HTML pages
	r.Group(func(g chi.Router) {
		g.Use(s.noStore, s.sessionPage)
		g.Get("/", s.pageDashboard)
		g.Get("/inbox", s.pageInbox)
		g.Get("/devices", s.pageDevices)
		g.Get("/schedules", s.pageSchedules)
		g.Get("/reports", s.pageReports)
		g.Get("/reports/{id}", s.pageReportDetail)
		g.Get("/followups", s.pageFollowups)
		g.Get("/maintenance", s.pageMaintenance)
		g.Get("/technicians", s.pageTechnicians)
		g.Get("/maintenance/bot", s.pageModemBot)
		g.Get("/reports/chat", s.pageChatReport)
		g.Get("/knowledge", s.pageKnowledge)
		g.Get("/sales/prospects", s.pageProspects)
		g.Get("/agents", s.pageAgents)
		g.Get("/rules", s.pageRules)
		g.With(s.requireRolePage(store.RoleAdmin)).Get("/users", s.pageUsers)
		g.Get("/settings", s.pageSettings)
		g.Get("/profile", s.pageProfile)
		g.Get("/docs", s.pageDocs)
	})

	// 4. session JSON API, and 5. the API-key gateway mounted beneath it.
	r.Route("/api", func(api chi.Router) {
		api.NotFound(func(w http.ResponseWriter, r *http.Request) {
			writeErr(w, http.StatusNotFound, "endpoint tidak ditemukan")
		})
		api.MethodNotAllowed(func(w http.ResponseWriter, r *http.Request) {
			writeErr(w, http.StatusMethodNotAllowed, "metode tidak diizinkan")
		})

		api.Group(func(a chi.Router) {
			a.Use(s.noStore, s.sessionAPI, s.requireFetchHeader, s.readOnlyGuard)
			s.mountSessionAPI(a)
		})

		api.Mount("/v1", s.gatewayRouter())
	})

	r.NotFound(s.handleNotFound)
	r.MethodNotAllowed(s.handleMethodNotAllowed)
	return r
}

// mountSessionAPI registers every `/api` route that a dashboard session may call.
func (s *Server) mountSessionAPI(a chi.Router) {
	admin := s.requireRoleAPI(store.RoleAdmin)

	// account + realtime
	a.Get("/me", s.apiMe)
	a.Get("/ws", s.apiWS)
	a.Get("/activity", s.apiActivity)
	a.Get("/search", s.apiSearch)
	a.Get("/stats", s.apiStats)
	a.Get("/resource", s.apiResourceInfo)
	a.Post("/profile", s.apiUpdateProfile)

	// devices
	a.Route("/devices", func(d chi.Router) {
		d.Get("/", s.apiListDevices)
		d.Post("/", s.apiCreateDevice)
		d.Patch("/{id}", s.apiUpdateDevice)
		d.With(admin).Delete("/{id}", s.apiDeleteDevice)
		d.Post("/{id}/connect", s.apiConnectDevice)
		d.Post("/{id}/disconnect", s.apiDisconnectDevice)
		d.Post("/{id}/logout", s.apiLogoutDevice)
		d.With(admin).Post("/{id}/reset", s.apiResetDevice)
		d.Get("/{id}/qr", s.apiDeviceQR)
		d.Post("/{id}/pair", s.apiPairDevice)
		d.Post("/{id}/sync", s.apiSyncDevice)
		d.Get("/{id}/groups", s.apiDeviceGroups)
		d.Get("/{id}/contacts", s.apiDeviceContacts)
	})

	// chats
	a.Route("/chats", func(c chi.Router) {
		c.Get("/", s.apiListChats)
		c.Get("/{id}", s.apiGetChat)
		c.Patch("/{id}", s.apiPatchChat)
		c.Get("/{id}/messages", s.apiListMessages)
		c.Post("/{id}/messages", s.apiSendMessage)
		c.Post("/{id}/read", s.apiMarkChatRead)
		c.Post("/{id}/mode", s.apiChatMode)
		c.Post("/{id}/suggest", s.apiSuggestReply)
		c.Post("/{id}/report", s.apiChatReport)
		c.Post("/{id}/location", s.apiSendLocation)
		c.Post("/{id}/forward", s.apiForwardMessage)
		c.Post("/{id}/media", s.apiSendChatMedia)
		// Conversation memory: what the assistant carries from one
		// conversation to the next, and the only way to correct it.
		c.Post("/{id}/finish", s.apiFinishChat)
		c.Get("/{id}/mentions", s.apiChatMentions)
		c.Get("/{id}/memory", s.apiChatMemory)
		c.Delete("/{id}/memory", s.apiForgetChat)
		c.Post("/{id}/memory/refresh", s.apiRefreshChatMemory)
		c.Post("/{id}/followup", s.apiChatFollowup)
		c.Post("/{id}/memory/facts", s.apiPutChatFact)
		c.Delete("/{id}/memory/facts/{key}", s.apiDeleteChatFact)
	})

	// messages
	a.Route("/messages", func(m chi.Router) {
		m.Patch("/{id}", s.apiEditMessage)
		// A plain GET: the dashboard points an <img src> straight at it, so it
		// authenticates with the session cookie alone.
		m.Get("/{id}/media", s.apiMessageMedia)
		m.Get("/{id}/media/thumb", s.apiMessageThumb)
	})

	// follow-up work list
	a.Route("/followups", func(f chi.Router) {
		f.Get("/", s.apiListFollowups)
		// A plain GET: the dashboard opens it in a new tab, so it has to work
		// with the session cookie alone.
		f.Get("/export.pdf", s.apiExportFollowupsPDF)
		f.Post("/", s.apiCreateFollowup)
		f.Patch("/{id}", s.apiUpdateFollowup)
		f.Post("/{id}/status", s.apiFollowupStatus)
		f.Post("/{id}/recheck", s.apiRecheckFollowup)
		f.With(admin).Delete("/{id}", s.apiDeleteFollowup)
	})

	// area maintenance
	a.Route("/maintenances", func(m chi.Router) {
		m.Get("/", s.apiListMaintenances)
		m.Get("/areas", s.apiMaintenanceAreas)
		m.Post("/", s.apiCreateMaintenance)
		m.Patch("/{id}", s.apiUpdateMaintenance)
		m.Get("/{id}/hits", s.apiMaintenanceHits)
		m.Post("/{id}/close", s.apiCloseMaintenance)
		m.Post("/{id}/reopen", s.apiReopenMaintenance)
		m.With(admin).Delete("/{id}", s.apiDeleteMaintenance)
	})

	// chat report and sales leads
	// knowledge
	a.Route("/knowledge", func(k chi.Router) {
		k.Get("/", s.apiListKnowledge)
		k.Post("/", s.apiCreateKnowledge)
		k.Get("/stats", s.apiKnowledgeStats)
		k.Get("/export", s.apiExportKnowledge)
		k.Post("/import", s.apiImportKnowledge)
		k.Post("/learn", s.apiLearnKnowledge)
		k.Patch("/{id}", s.apiUpdateKnowledge)
		k.Post("/{id}/review", s.apiReviewKnowledge)
		k.Delete("/{id}", s.apiDeleteKnowledge)
	})

	a.Get("/reports/chat", s.apiChatAnalytics)
	a.Get("/reports/chat/export.pdf", s.apiChatAnalyticsPDF)
	a.Route("/prospects", func(p chi.Router) {
		p.Get("/", s.apiListProspects)
		p.Post("/", s.apiCreateProspect)
		p.Patch("/{id}", s.apiUpdateProspect)
		p.Post("/{id}/status", s.apiProspectStatus)
		p.With(admin).Delete("/{id}", s.apiDeleteProspect)
	})

	// modem bot
	a.Route("/modem", func(m chi.Router) {
		m.Get("/status", s.apiModemStatus)
		m.Get("/profiles", s.apiListModemProfiles)
		m.With(admin).Post("/profiles", s.apiCreateModemProfile)
		m.With(admin).Patch("/profiles/{id}", s.apiUpdateModemProfile)
		m.With(admin).Delete("/profiles/{id}", s.apiDeleteModemProfile)
		m.Post("/check", s.apiRunModemCheck)
		m.Post("/wifi", s.apiModemWiFi)
		m.Get("/checks", s.apiListModemChecks)
		m.Get("/checks/{id}", s.apiModemCheck)
		m.Get("/checks/{id}/screenshot", s.apiModemShot)
		m.Post("/inspect", s.apiModemInspect)
		m.Get("/checks/{id}/shots/{n}", s.apiModemShotN)
	})

	// field technicians
	a.Route("/technicians", func(t chi.Router) {
		t.Get("/", s.apiListTechnicians)
		t.With(admin).Post("/", s.apiCreateTechnician)
		t.With(admin).Patch("/{id}", s.apiUpdateTechnician)
		t.With(admin).Delete("/{id}", s.apiDeleteTechnician)
	})

	// agents and rules
	a.Route("/agents", func(g chi.Router) {
		g.Get("/", s.apiListAgents)
		// Panggung agen: data visualisasi, dan ruang coba percakapan per agen.
		// Keduanya hanya membaca konfigurasi dan memanggil AI; tidak ada pesan
		// WhatsApp yang terkirim dari sini.
		g.Get("/stage", s.apiAgentStage)
		g.Get("/chatter", s.apiAgentChatter)
		g.Post("/{id}/chat", s.apiAgentChat)
		g.Post("/", s.apiCreateAgent)
		g.Patch("/{id}", s.apiUpdateAgent)
		g.Delete("/{id}", s.apiDeleteAgent)
	})
	a.Route("/rules", func(g chi.Router) {
		g.Get("/", s.apiListRules)
		g.Post("/", s.apiCreateRule)
		g.Patch("/{id}", s.apiUpdateRule)
		g.Delete("/{id}", s.apiDeleteRule)
	})

	// schedules, report jobs and reports
	a.Route("/schedules", func(g chi.Router) {
		g.Get("/", s.apiListSchedules)
		g.Post("/", s.apiCreateSchedule)
		g.Patch("/{id}", s.apiUpdateSchedule)
		g.Delete("/{id}", s.apiDeleteSchedule)
		g.Post("/{id}/run", s.apiRunSchedule)
	})
	a.Route("/report-jobs", func(g chi.Router) {
		g.Get("/", s.apiListReportJobs)
		g.Post("/", s.apiCreateReportJob)
		g.Patch("/{id}", s.apiUpdateReportJob)
		g.Delete("/{id}", s.apiDeleteReportJob)
		g.Post("/{id}/run", s.apiRunReportJob)
	})
	a.Route("/reports", func(g chi.Router) {
		g.Get("/", s.apiListReports)
		g.Get("/{id}", s.apiGetReport)
		g.Delete("/{id}", s.apiDeleteReport)
	})

	// settings and AI
	a.Get("/settings", s.apiGetSettings)
	a.With(admin).Put("/settings", s.apiPutSettings)
	a.Post("/settings/ai-test", s.apiAITest)
	a.With(admin).Post("/settings/billing-test", s.apiBillingTest)
	a.With(admin).Post("/settings/supervisor-test", s.apiSupervisorTest)
	a.With(admin).Post("/settings/supervisor-digest", s.apiSupervisorDigestNow)
	a.With(admin).Post("/settings/owner-digest", s.apiOwnerDigestNow)
	a.With(admin).Post("/settings/cacti-test", s.apiCactiTest)
	a.With(admin).Post("/settings/google-test", s.apiGoogleTest)
	a.Get("/escalations", s.apiListEscalations)
	a.Post("/escalations/{id}/resolve", s.apiResolveEscalation)
	a.Get("/ai/models", s.apiAIModels)

	// users and API keys (admin only)
	a.Route("/users", func(g chi.Router) {
		g.Use(admin)
		g.Get("/", s.apiListUsers)
		g.Post("/", s.apiCreateUser)
		g.Patch("/{id}", s.apiUpdateUser)
		g.Delete("/{id}", s.apiDeleteUser)
	})
	a.Route("/keys", func(g chi.Router) {
		g.Use(admin)
		g.Get("/", s.apiListKeys)
		g.Post("/", s.apiCreateKey)
		g.Delete("/{id}", s.apiDeleteKey)
	})
}

// assetETags hashes every embedded asset once at startup so the browser can
// revalidate cheaply. Without this, embed.FS files carry a zero ModTime, so
// net/http sends neither Last-Modified nor ETag and a long max-age would pin a
// stale stylesheet in the browser for an hour after every deploy.
func assetETags(root fs.FS) map[string]string {
	tags := make(map[string]string)
	_ = fs.WalkDir(root, ".", func(path string, d fs.DirEntry, err error) error {
		if err != nil || d.IsDir() {
			return nil
		}
		data, err := fs.ReadFile(root, path)
		if err != nil {
			return nil
		}
		sum := sha256.Sum256(data)
		tags["/"+path] = `"` + hex.EncodeToString(sum[:8]) + `"`
		return nil
	})
	return tags
}

// staticCache serves embedded assets with a content ETag and asks the browser
// to revalidate every time. Responses stay cached, but a changed file is picked
// up on the next request instead of after the cache expires.
func staticCache(tags map[string]string, next http.Handler) http.Handler {
	return http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		if tag, ok := tags[strings.TrimPrefix(r.URL.Path, "/static")]; ok {
			w.Header().Set("ETag", tag)
			if match := r.Header.Get("If-None-Match"); match != "" && strings.Contains(match, tag) {
				w.WriteHeader(http.StatusNotModified)
				return
			}
		}
		w.Header().Set("Cache-Control", "no-cache")
		next.ServeHTTP(w, r)
	})
}

// handleNotFound answers unknown paths with JSON or the error page.
func (s *Server) handleNotFound(w http.ResponseWriter, r *http.Request) {
	if wantsJSON(r) {
		writeErr(w, http.StatusNotFound, "endpoint tidak ditemukan")
		return
	}
	s.renderErrorPage(w, r, http.StatusNotFound, "Halaman yang kamu cari tidak ditemukan.")
}

// handleMethodNotAllowed answers wrong-verb requests.
func (s *Server) handleMethodNotAllowed(w http.ResponseWriter, r *http.Request) {
	if wantsJSON(r) {
		writeErr(w, http.StatusMethodNotAllowed, "metode tidak diizinkan")
		return
	}
	s.renderErrorPage(w, r, http.StatusMethodNotAllowed, "Metode permintaan tidak diizinkan.")
}
