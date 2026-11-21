package httpapi

import (
	"errors"
	"net/http"
	"strings"

	"github.com/ragil/myasistant/internal/bot"
	"github.com/ragil/myasistant/internal/store"

	"github.com/ragil/myasistant/internal/wa"
)

// pageDashboard renders the overview with counters and charts.
func (s *Server) pageDashboard(w http.ResponseWriter, r *http.Request) {
	ctx := r.Context()
	data := map[string]any{}

	if stats, err := s.db.Stats(ctx); err == nil {
		data["stats"] = stats
	} else {
		s.log.Warn("httpapi: gagal memuat statistik", "err", err)
	}
	if rows, err := s.db.MessagesPerHour(ctx, 24); err == nil {
		data["per_hour"] = rows
	}
	if rows, err := s.db.MessagesPerDay(ctx, 14); err == nil {
		data["per_day"] = rows
	}
	if rows, err := s.db.TopChats(ctx, 8); err == nil {
		data["top_chats"] = rows
	}
	if acts, err := s.db.ListActivity(ctx, 12); err == nil {
		data["activity"] = acts
	}
	data["devices"] = s.deviceViews(ctx)

	s.renderPage(w, r, "dashboard", "Dasbor", data)
}

// pageInbox renders the chat workspace.
func (s *Server) pageInbox(w http.ResponseWriter, r *http.Request) {
	ctx := r.Context()
	data := map[string]any{
		"devices":   s.deviceViews(ctx),
		"selected":  r.URL.Query().Get("chat"),
		"device_id": r.URL.Query().Get("device_id"),
		// The page must refuse an oversized file before spending a slow
		// connection on it, and it must refuse at exactly the size the server
		// refuses. Sending the number means the two cannot drift apart.
		"max_upload": wa.MaxMediaBytes,
	}
	s.renderPage(w, r, "inbox", "Kotak Masuk", data)
}

// pageDevices renders the WhatsApp pairing screen.
func (s *Server) pageDevices(w http.ResponseWriter, r *http.Request) {
	ctx := r.Context()
	data := map[string]any{"devices": s.deviceViews(ctx)}
	if agents, err := s.db.ListAgents(ctx); err == nil {
		data["agents"] = agents
	}
	s.renderPage(w, r, "devices", "Perangkat", data)
}

// pageSchedules renders scheduled messages and report jobs.
func (s *Server) pageSchedules(w http.ResponseWriter, r *http.Request) {
	ctx := r.Context()
	data := map[string]any{"devices": s.deviceViews(ctx)}
	// The graph form shows the address an id-and-range schedule will fetch, so
	// a wrong server address is visible while editing rather than after the
	// first silent failure. It rides along on the page instead of costing the
	// schedules screen an extra /api/settings round trip it needs nothing else
	// from.
	data["cacti_base_url"] = strings.TrimSpace(s.db.GetSetting(ctx, "cacti.base_url", ""))
	if rows, err := s.db.ListSchedules(ctx, "", ""); err == nil {
		data["schedules"] = rows
	} else {
		s.log.Warn("httpapi: gagal memuat jadwal", "err", err)
	}
	if rows, err := s.db.ListReportJobs(ctx, ""); err == nil {
		data["report_jobs"] = rows
	}
	s.renderPage(w, r, "schedules", "Jadwal", data)
}

// pageReports lists the generated reports.
func (s *Server) pageReports(w http.ResponseWriter, r *http.Request) {
	ctx := r.Context()
	data := map[string]any{"devices": s.deviceViews(ctx)}
	f := store.ReportFilter{
		DeviceID: strings.TrimSpace(r.URL.Query().Get("device_id")),
		Search:   strings.TrimSpace(r.URL.Query().Get("q")),
		Limit:    intQuery(r, "limit", 50, 1, 200),
		Offset:   intQuery(r, "offset", 0, 0, 1_000_000),
	}
	if rows, err := s.db.ListReports(ctx, f); err == nil {
		data["reports"] = rows
	} else {
		s.log.Warn("httpapi: gagal memuat laporan", "err", err)
	}
	// The first paint carries the total too, so numbered pagination can label
	// itself before the first XHR comes back.
	if total, err := s.db.CountReports(ctx, f); err == nil {
		data["reports_total"] = total
	} else {
		s.log.Warn("httpapi: gagal menghitung laporan", "err", err)
	}
	s.renderPage(w, r, "reports", "Laporan", data)
}

// pageReportDetail renders a single report.
func (s *Server) pageReportDetail(w http.ResponseWriter, r *http.Request) {
	id, err := idParam(r)
	if err != nil {
		s.renderErrorPage(w, r, http.StatusBadRequest, "ID laporan tidak valid.")
		return
	}
	report, err := s.db.ReportByID(r.Context(), id)
	if err != nil {
		if errors.Is(err, store.ErrNotFound) {
			s.renderErrorPage(w, r, http.StatusNotFound, "Laporan tidak ditemukan.")
			return
		}
		s.log.Error("httpapi: gagal memuat laporan", "err", err, "id", id)
		s.renderErrorPage(w, r, http.StatusInternalServerError, "Gagal memuat laporan.")
		return
	}
	s.renderPage(w, r, "report_detail", "Laporan "+report.ChatName, map[string]any{
		"report": report,
	})
}

// pageAgents renders the AI persona editor.
func (s *Server) pageAgents(w http.ResponseWriter, r *http.Request) {
	ctx := r.Context()
	data := map[string]any{}
	if agents, err := s.db.ListAgents(ctx); err == nil {
		data["agents"] = agents
	} else {
		s.log.Warn("httpapi: gagal memuat agent", "err", err)
	}
	if s.ai != nil {
		_, _, model := s.ai.Config()
		data["default_model"] = model
	}
	// Katalog tugas dikirim apa adanya ke halaman, supaya daftar pilihan di
	// editor selalu sama dengan yang benar-benar bisa dijalankan.
	data["tasks"] = bot.AgentTaskCatalog()
	s.renderPage(w, r, "agents", "Agen AI", data)
}

// pageRules renders the keyword auto-reply editor.
func (s *Server) pageRules(w http.ResponseWriter, r *http.Request) {
	ctx := r.Context()
	data := map[string]any{"devices": s.deviceViews(ctx)}
	if rules, err := s.db.ListRules(ctx, ""); err == nil {
		data["rules"] = rules
	} else {
		s.log.Warn("httpapi: gagal memuat aturan", "err", err)
	}
	s.renderPage(w, r, "rules", "Aturan Balasan", data)
}

// pageUsers renders the admin-only user list.
func (s *Server) pageUsers(w http.ResponseWriter, r *http.Request) {
	users, err := s.db.ListUsers(r.Context())
	if err != nil {
		s.log.Error("httpapi: gagal memuat pengguna", "err", err)
		s.renderErrorPage(w, r, http.StatusInternalServerError, "Gagal memuat daftar pengguna.")
		return
	}
	s.renderPage(w, r, "users", "Pengguna", map[string]any{
		"users": users,
		"roles": []string{store.RoleAdmin, store.RoleOperator, store.RoleViewer},
	})
}

// pageSettings renders the configuration screen.
func (s *Server) pageSettings(w http.ResponseWriter, r *http.Request) {
	ctx := r.Context()
	data := map[string]any{"devices": s.deviceViews(ctx)}
	settings, err := s.db.AllSettings(ctx)
	if err != nil {
		s.log.Warn("httpapi: gagal memuat pengaturan", "err", err)
		settings = map[string]string{}
	}
	data["settings"] = maskSettings(settings)
	data["ai"] = s.aiSummary(settings)
	if keys, err := s.db.ListAPIKeys(ctx); err == nil {
		data["keys"] = keys
	}
	if agents, err := s.db.ListAgents(ctx); err == nil {
		data["agents"] = agents
	}
	s.renderPage(w, r, "settings", "Pengaturan", data)
}

// pageProfile renders the own-account screen.
func (s *Server) pageProfile(w http.ResponseWriter, r *http.Request) {
	s.renderPage(w, r, "profile", "Profil", map[string]any{
		"user": userFrom(r.Context()),
	})
}
