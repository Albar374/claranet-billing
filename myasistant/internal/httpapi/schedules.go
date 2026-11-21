package httpapi

import (
	"context"
	"errors"
	"net/http"
	"strconv"
	"strings"
	"time"

	"github.com/ragil/myasistant/internal/cacti"
	"github.com/ragil/myasistant/internal/scheduler"
	"github.com/ragil/myasistant/internal/store"
)

// scheduleRequest is the body of POST and PATCH /api/schedules.
type scheduleRequest struct {
	DeviceID   *string `json:"device_id"`
	Name       *string `json:"name"`
	TargetJID  *string `json:"target_jid"`
	TargetName *string `json:"target_name"`
	// Targets is a pointer to a slice so the three things a request can mean
	// stay distinguishable. Absent: leave whatever the row carries alone, or a
	// PATCH that only renames a schedule would wipe its other nineteen
	// destinations. Present and empty: collapse to the single target_jid, the
	// shape every schedule had before this field existed. Present and filled:
	// replace the list with exactly these.
	Targets   *[]store.ScheduleTarget `json:"targets"`
	Message   *string                 `json:"message"`
	Mode      *string                 `json:"mode"`
	RunAt     *string                 `json:"run_at"`
	CronExpr  *string                 `json:"cron_expr"`
	Status    *string                 `json:"status"`
	Kind      *string                 `json:"kind"`
	SourceURL *string                 `json:"source_url"`
	// GraphID and GraphRange replace the hand-pasted source_url for new graph
	// schedules: the server address lives in cacti.base_url and only these two
	// ever differ between schedules. Both are pointers so a PATCH that touches
	// neither leaves whatever the row already carries.
	GraphID    *string `json:"graph_id"`
	GraphRange *int    `json:"graph_range"`
	// ReportDays and ReportStatus belong to a report schedule, and are
	// pointers for the same reason the graph fields are: a PATCH that only
	// moves the cron must not reset the window to "today so far".
	ReportDays   *int    `json:"report_days"`
	ReportStatus *string `json:"report_status"`
}

// reportStatusValue normalises the problem-status filter a report schedule
// carries. It accepts the same words as the dashboard's own filter, including
// the Indonesian ones, so a value copied from the page URL works.
func reportStatusValue(raw string) (string, error) {
	switch st := strings.ToLower(strings.TrimSpace(raw)); st {
	case "", "all", "semua":
		return "", nil
	case "active", "aktif":
		return "active", nil
	case store.FollowupOpen, store.FollowupProgress, store.FollowupDone:
		return st, nil
	}
	return "", errors.New("status laporan harus all, active, open, progress, atau done")
}

// isDigits reports whether raw is a non-empty run of ASCII digits. A Cacti
// local_graph_id always is one; anything else is an operator who pasted a whole
// URL — or a page address — into the id box, and letting that through would
// build a nonsense address that only fails at the first run.
func isDigits(raw string) bool {
	if raw == "" {
		return false
	}
	for i := 0; i < len(raw); i++ {
		if raw[i] < '0' || raw[i] > '9' {
			return false
		}
	}
	return true
}

// applyScheduleGraph resolves kind, graph_id, graph_range and source_url from
// the request on top of whatever the schedule already holds, validates them and
// writes them back. Every field is optional in a PATCH, so an edit that only
// moves the cron expression must not quietly turn a graph schedule back into a
// text one, nor drop the id it was built from.
func applyScheduleGraph(sc *store.Schedule, req scheduleRequest) error {
	kind := sc.Kind
	if req.Kind != nil {
		kind = strings.ToLower(strings.TrimSpace(*req.Kind))
	}
	if kind == "" {
		kind = store.ScheduleKindText
	}
	source := sc.SourceURL
	if req.SourceURL != nil {
		source = strings.TrimSpace(*req.SourceURL)
	}
	graphID := sc.GraphID
	if req.GraphID != nil {
		graphID = strings.TrimSpace(*req.GraphID)
	}
	graphRange := sc.GraphRange
	if req.GraphRange != nil {
		graphRange = *req.GraphRange
	}
	reportDays := sc.ReportDays
	if req.ReportDays != nil {
		reportDays = *req.ReportDays
	}
	reportStatus := sc.ReportStatus
	if req.ReportStatus != nil {
		reportStatus = *req.ReportStatus
	}

	switch kind {
	case store.ScheduleKindText:
		// A text schedule with nothing to say would send an empty bubble, so
		// the message is required here rather than for every kind. A graph
		// carries its own content: the caption is genuinely optional, and
		// demanding one only forces operators to invent filler.
		if strings.TrimSpace(sc.Message) == "" {
			return errors.New("pesan wajib diisi")
		}
		// Dropping all three keeps a schedule switched back to text from
		// carrying a stale graph address that nothing reads any more.
		source, graphID, graphRange = "", "", 0
		reportDays, reportStatus = 0, ""
	case store.ScheduleKindReport:
		// The report carries its own content, so the caption is optional for
		// the same reason a graph's is.
		//
		// The window is validated rather than clamped: a schedule saying "400
		// hari" would silently deliver a year, and the operator would never
		// learn that the number they typed is not the number that runs.
		if reportDays < 0 || reportDays > store.MaxReportDays {
			return errors.New("rentang laporan harus antara 0 dan " +
				strconv.Itoa(store.MaxReportDays) + " hari (0 = hari ini sampai jam kirim)")
		}
		st, err := reportStatusValue(reportStatus)
		if err != nil {
			return err
		}
		reportStatus = st
		// Same reasoning as the text branch: a schedule switched to a report
		// must not keep a Cacti address nothing reads any more.
		source, graphID, graphRange = "", "", 0
	case store.ScheduleKindGraph:
		// Cacti answers a missing login with HTTP 200 and its login page, so a
		// graph schedule with nothing usable to fetch would "succeed" at every
		// run and deliver nothing anyone notices. One of the two ways of naming
		// a graph is therefore required, and the message says which are empty.
		switch {
		case graphID != "":
			if !isDigits(graphID) {
				return errors.New("ID grafik harus berupa angka saja, misalnya 2570 — " +
					"salin angka id= atau local_graph_id= dari alamat grafik di Cacti")
			}
			if graphRange < 0 {
				return errors.New("rentang waktu grafik harus lebih dari 0 detik")
			}
			if graphRange == 0 {
				// Borrowed rather than repeated: the fetcher falls back to the
				// same window, and two copies of "a day" would drift.
				graphRange = cacti.DefaultRangeSeconds
			}
			// The address is derived from cacti.base_url and the id now, so any
			// URL that came with it is dropped. Keeping both would leave two
			// sources of truth and no way to tell which one a run used.
			source = ""
		case source != "":
			// The pre-id schedules. They keep working untouched: nobody has to
			// retype a URL that has been delivering a graph for months.
			if !isHTTPURL(source) {
				return errors.New("URL grafik harus alamat http:// atau https:// yang valid")
			}
			// A range means nothing without an id — the window is already baked
			// into the pasted URL's graph_start.
			graphRange = 0
		default:
			return errors.New("jadwal grafik butuh ID grafik (beserta rentang waktu) " +
				"atau URL grafik lengkap — keduanya masih kosong")
		}
	default:
		return errors.New("kind harus text, graph, atau report")
	}
	if kind != store.ScheduleKindReport {
		reportDays, reportStatus = 0, ""
	}
	sc.Kind = kind
	sc.SourceURL = source
	sc.GraphID = graphID
	sc.GraphRange = graphRange
	sc.ReportDays = reportDays
	sc.ReportStatus = reportStatus
	return nil
}

// parseTime accepts an RFC3339 timestamp or a local "2006-01-02T15:04" value.
func (s *Server) parseTime(raw string) (time.Time, error) {
	raw = strings.TrimSpace(raw)
	if raw == "" {
		return time.Time{}, errors.New("waktu kosong")
	}
	if t, err := time.Parse(time.RFC3339, raw); err == nil {
		return t, nil
	}
	for _, layout := range []string{"2006-01-02T15:04:05", "2006-01-02T15:04", "2006-01-02 15:04"} {
		if t, err := time.ParseInLocation(layout, raw, s.loc); err == nil {
			return t, nil
		}
	}
	return time.Time{}, errors.New("format waktu tidak valid")
}

// resolveTarget normalises a WhatsApp destination, when the manager is up.
func (s *Server) resolveTarget(raw string) (string, error) {
	raw = strings.TrimSpace(raw)
	if raw == "" {
		return "", errors.New("nomor tujuan wajib diisi")
	}
	if s.wa == nil {
		return raw, nil
	}
	jid, err := s.wa.ResolveJID(raw)
	if err != nil {
		return "", errors.New("nomor tujuan tidak valid")
	}
	return jid.String(), nil
}

// targetLabel names one entry of a targets list in an error message. The name
// is what the operator picked in the form, so it is what they can find again;
// the JID is the fallback for a list built by a script, and "kosong" for an
// entry that carries neither — which is itself the usual reason it was
// rejected.
func targetLabel(t store.ScheduleTarget) string {
	if n := strings.TrimSpace(t.Name); n != "" {
		return n
	}
	if j := strings.TrimSpace(t.JID); j != "" {
		return j
	}
	return "kosong"
}

// applyScheduleTargets resolves and validates the destinations list.
//
// Every JID goes through the same resolveTarget the single target has always
// used, so a list cannot smuggle in a destination the one-target form would
// have refused. A bad entry rejects the whole request and the message names
// it: with twenty groups chosen, a bare "nomor tujuan tidak valid" leaves the
// operator to find the offender by bisection.
func (s *Server) applyScheduleTargets(sc *store.Schedule, req scheduleRequest) error {
	if req.Targets == nil {
		return nil
	}
	raw := *req.Targets
	// Counted before resolving: a caller that posted nine hundred entries gets
	// one clear 400 instead of nine hundred JID lookups and then the same 400.
	// The cap lives in store because the sender honours it too; it is far
	// below the gateway's maxBulkTargets on purpose, a schedule repeating
	// itself unattended being a very different risk from one watched blast.
	if len(raw) > store.MaxScheduleTargets {
		return errors.New("maksimal " + itoa(store.MaxScheduleTargets) +
			" tujuan per jadwal, dikirim " + itoa(len(raw)))
	}
	seen := make(map[string]bool, len(raw))
	out := make([]store.ScheduleTarget, 0, len(raw))
	for i, t := range raw {
		jid, err := s.resolveTarget(t.JID)
		if err != nil {
			return errors.New("tujuan ke-" + itoa(i+1) + " (" + targetLabel(t) + ") tidak valid: " + err.Error())
		}
		// The same group listed twice would be messaged twice in one run,
		// which reads as a malfunction to everyone in it. Two different
		// spellings can resolve to one JID, so the collapse happens after
		// resolving, and the first occurrence wins so the order the operator
		// built stays recognisable.
		if seen[jid] {
			continue
		}
		seen[jid] = true
		out = append(out, store.ScheduleTarget{JID: jid, Name: strings.TrimSpace(t.Name)})
	}
	sc.Targets = out
	if len(out) > 0 {
		// target_jid/target_name mirror the first entry. That mirroring is why
		// the gateway, the scheduler and every existing reader kept working
		// untouched -- and it is an implementation detail: the form never
		// tells the operator that one of their choices is the primary one.
		sc.TargetJID = out[0].JID
		sc.TargetName = out[0].Name
		if sc.TargetName == "" {
			sc.TargetName = out[0].JID
		}
	}
	return nil
}

// applySchedule copies the request onto a schedule and validates it.
func (s *Server) applySchedule(sc *store.Schedule, req scheduleRequest) error {
	if req.DeviceID != nil {
		sc.DeviceID = strings.TrimSpace(*req.DeviceID)
	}
	if req.Name != nil {
		sc.Name = strings.TrimSpace(*req.Name)
	}
	if req.TargetName != nil {
		sc.TargetName = strings.TrimSpace(*req.TargetName)
	}
	if req.Message != nil {
		sc.Message = strings.TrimSpace(*req.Message)
	}
	if req.Mode != nil {
		sc.Mode = strings.ToLower(strings.TrimSpace(*req.Mode))
	}
	if req.CronExpr != nil {
		sc.CronExpr = strings.TrimSpace(*req.CronExpr)
	}
	if req.Status != nil {
		sc.Status = strings.ToLower(strings.TrimSpace(*req.Status))
	}
	// target_jid and targets describe the same thing from two eras, so exactly
	// one of them wins and the other is derived. A request carrying a list
	// wins, and the pair is mirrored from it below. A request that moves only
	// target_jid is a single-target caller -- the gateway's /schedule, a
	// script, a browser tab opened before this shipped -- and means "send
	// here"; it therefore replaces the whole list instead of quietly becoming
	// the first of twenty destinations the caller never asked about.
	if req.TargetJID != nil {
		jid, err := s.resolveTarget(*req.TargetJID)
		if err != nil {
			return err
		}
		sc.TargetJID = jid
		if req.Targets == nil {
			sc.Targets = nil
		}
	}
	if err := s.applyScheduleTargets(sc, req); err != nil {
		return err
	}
	if req.RunAt != nil {
		raw := strings.TrimSpace(*req.RunAt)
		if raw == "" {
			sc.RunAt = nil
		} else {
			t, err := s.parseTime(raw)
			if err != nil {
				return errors.New("run_at tidak valid, gunakan format RFC3339")
			}
			sc.RunAt = &t
		}
	}

	if sc.DeviceID == "" {
		return errors.New("perangkat wajib dipilih")
	}
	if sc.Name == "" {
		return errors.New("nama jadwal wajib diisi")
	}
	if sc.TargetJID == "" {
		return errors.New("nomor tujuan wajib diisi")
	}
	if len([]rune(sc.Message)) > maxMessageRunes {
		return errors.New("pesan terlalu panjang, maksimal 4096 karakter")
	}
	if err := applyScheduleGraph(sc, req); err != nil {
		return err
	}
	if sc.Mode == "" {
		sc.Mode = "once"
	}
	if sc.Status == "" {
		sc.Status = "active"
	}
	switch sc.Status {
	case "active", "paused", "done", "failed":
	default:
		return errors.New("status harus active, paused, done atau failed")
	}

	switch sc.Mode {
	case "once":
		if sc.RunAt == nil {
			return errors.New("waktu kirim wajib diisi untuk jadwal sekali jalan")
		}
		sc.CronExpr = ""
		next := *sc.RunAt
		sc.NextRunAt = &next
	case "cron":
		if sc.CronExpr == "" {
			return errors.New("ekspresi cron wajib diisi")
		}
		next, err := scheduler.NextRun(sc.CronExpr, time.Now(), s.loc)
		if err != nil {
			return errors.New("ekspresi cron tidak valid")
		}
		sc.RunAt = nil
		sc.NextRunAt = next
	default:
		return errors.New("mode harus once atau cron")
	}
	return nil
}

// apiListSchedules answers GET /api/schedules.
func (s *Server) apiListSchedules(w http.ResponseWriter, r *http.Request) {
	q := r.URL.Query()
	rows, err := s.db.ListSchedules(r.Context(),
		strings.TrimSpace(q.Get("device_id")), strings.TrimSpace(q.Get("status")))
	if err != nil {
		s.fail(w, r, err, "gagal memuat daftar jadwal")
		return
	}
	if rows == nil {
		rows = []*store.Schedule{}
	}
	writeJSON(w, http.StatusOK, rows)
}

// apiCreateSchedule answers POST /api/schedules.
func (s *Server) apiCreateSchedule(w http.ResponseWriter, r *http.Request) {
	var req scheduleRequest
	if !decodeBody(w, r, &req) {
		return
	}
	sc := &store.Schedule{Mode: "once", Status: "active"}
	if u := userFrom(r.Context()); u != nil {
		sc.CreatedBy = u.Username
	}
	if err := s.applySchedule(sc, req); err != nil {
		writeErr(w, http.StatusBadRequest, err.Error())
		return
	}
	if _, err := s.db.DeviceByID(r.Context(), sc.DeviceID); err != nil {
		writeErr(w, http.StatusBadRequest, "perangkat tidak ditemukan")
		return
	}
	if err := s.db.CreateSchedule(r.Context(), sc); err != nil {
		s.fail(w, r, err, "gagal menyimpan jadwal")
		return
	}
	s.audit(r, "schedule.create", sc.Name)
	writeJSON(w, http.StatusCreated, sc)
}

// apiUpdateSchedule answers PATCH /api/schedules/{id}.
func (s *Server) apiUpdateSchedule(w http.ResponseWriter, r *http.Request) {
	id, err := idParam(r)
	if err != nil {
		writeErr(w, http.StatusBadRequest, "id jadwal tidak valid")
		return
	}
	sc, err := s.db.ScheduleByID(r.Context(), id)
	if err != nil {
		s.fail(w, r, err, "gagal memuat jadwal")
		return
	}
	var req scheduleRequest
	if !decodeBody(w, r, &req) {
		return
	}
	if err := s.applySchedule(sc, req); err != nil {
		writeErr(w, http.StatusBadRequest, err.Error())
		return
	}
	if err := s.db.UpdateSchedule(r.Context(), sc); err != nil {
		s.fail(w, r, err, "gagal menyimpan jadwal")
		return
	}
	s.audit(r, "schedule.update", sc.Name)
	writeJSON(w, http.StatusOK, sc)
}

// apiDeleteSchedule answers DELETE /api/schedules/{id}.
func (s *Server) apiDeleteSchedule(w http.ResponseWriter, r *http.Request) {
	id, err := idParam(r)
	if err != nil {
		writeErr(w, http.StatusBadRequest, "id jadwal tidak valid")
		return
	}
	sc, err := s.db.ScheduleByID(r.Context(), id)
	if err != nil {
		s.fail(w, r, err, "gagal memuat jadwal")
		return
	}
	if err := s.db.DeleteSchedule(r.Context(), id); err != nil {
		s.fail(w, r, err, "gagal menghapus jadwal")
		return
	}
	s.audit(r, "schedule.delete", sc.Name)
	writeJSON(w, http.StatusOK, map[string]any{"ok": true})
}

// apiRunSchedule answers POST /api/schedules/{id}/run.
func (s *Server) apiRunSchedule(w http.ResponseWriter, r *http.Request) {
	id, err := idParam(r)
	if err != nil {
		writeErr(w, http.StatusBadRequest, "id jadwal tidak valid")
		return
	}
	if s.scheduler == nil {
		writeErr(w, http.StatusServiceUnavailable, "penjadwal belum siap")
		return
	}
	// Resolve the schedule on the request so a bad id is still an immediate
	// 404 rather than a silent background no-op.
	sc, err := s.db.ScheduleByID(r.Context(), id)
	if err != nil {
		if errors.Is(err, store.ErrNotFound) {
			writeErr(w, http.StatusNotFound, "jadwal tidak ditemukan")
			return
		}
		s.fail(w, r, err, "gagal memuat jadwal")
		return
	}

	// The run itself is detached from the request. A schedule may now carry up
	// to fifty destinations paced two seconds apart, so holding the connection
	// open could mean a minute and a half — and a closed tab or a client
	// timeout would cancel the context mid-run: some targets already messaged,
	// the rest abandoned, and the bookkeeping write cancelled with it, so the
	// row would not even record what happened. The operator would then press
	// the button again and double-message whoever already received it.
	//
	// The dashboard does not lose anything by this: it already listens for the
	// schedule event the run broadcasts, and refreshes the row when it lands.
	runCtx := context.WithoutCancel(r.Context())
	go func() {
		if err := s.scheduler.RunSchedule(runCtx, id); err != nil {
			s.log.Warn("httpapi: jadwal dijalankan manual dan gagal", "err", err, "id", id)
		}
	}()

	s.audit(r, "schedule.run", sc.Name)
	writeJSON(w, http.StatusAccepted, sc)
}

// reportJobRequest is the body of POST and PATCH /api/report-jobs.
type reportJobRequest struct {
	DeviceID    *string `json:"device_id"`
	Name        *string `json:"name"`
	ChatJID     *string `json:"chat_jid"`
	ChatName    *string `json:"chat_name"`
	CronExpr    *string `json:"cron_expr"`
	WindowHours *int    `json:"window_hours"`
	Prompt      *string `json:"prompt"`
	DeliverMode *string `json:"deliver_mode"`
	DeliverJID  *string `json:"deliver_jid"`
	Enabled     *bool   `json:"enabled"`
}

// applyReportJob copies the request onto a report job and validates it.
func (s *Server) applyReportJob(j *store.ReportJob, req reportJobRequest) error {
	if req.DeviceID != nil {
		j.DeviceID = strings.TrimSpace(*req.DeviceID)
	}
	if req.Name != nil {
		j.Name = strings.TrimSpace(*req.Name)
	}
	if req.ChatName != nil {
		j.ChatName = strings.TrimSpace(*req.ChatName)
	}
	if req.CronExpr != nil {
		j.CronExpr = strings.TrimSpace(*req.CronExpr)
	}
	if req.Prompt != nil {
		j.Prompt = strings.TrimSpace(*req.Prompt)
	}
	if req.DeliverMode != nil {
		j.DeliverMode = strings.ToLower(strings.TrimSpace(*req.DeliverMode))
	}
	j.WindowHours = intOr(req.WindowHours, j.WindowHours)
	j.Enabled = boolOr(req.Enabled, j.Enabled)

	if req.ChatJID != nil {
		jid, err := s.resolveTarget(*req.ChatJID)
		if err != nil {
			return errors.New("jid percakapan tidak valid")
		}
		j.ChatJID = jid
	}
	if req.DeliverJID != nil {
		raw := strings.TrimSpace(*req.DeliverJID)
		if raw == "" {
			j.DeliverJID = ""
		} else {
			jid, err := s.resolveTarget(raw)
			if err != nil {
				return errors.New("nomor tujuan tidak valid")
			}
			j.DeliverJID = jid
		}
	}

	if j.DeviceID == "" {
		return errors.New("perangkat wajib dipilih")
	}
	if j.Name == "" {
		return errors.New("nama laporan wajib diisi")
	}
	if j.ChatJID == "" {
		return errors.New("percakapan wajib dipilih")
	}
	if j.CronExpr == "" {
		return errors.New("ekspresi cron wajib diisi")
	}
	next, err := scheduler.NextRun(j.CronExpr, time.Now(), s.loc)
	if err != nil {
		return errors.New("ekspresi cron tidak valid")
	}
	j.NextRunAt = next

	if j.WindowHours <= 0 {
		j.WindowHours = 24
	}
	if j.WindowHours > 24*30 {
		return errors.New("window_hours maksimal 720 jam")
	}
	if j.DeliverMode == "" {
		j.DeliverMode = "dashboard"
	}
	switch j.DeliverMode {
	case "dashboard":
	case "whatsapp", "both":
		if j.DeliverJID == "" {
			return errors.New("nomor tujuan wajib diisi untuk pengiriman WhatsApp")
		}
	default:
		return errors.New("deliver_mode harus dashboard, whatsapp atau both")
	}
	return nil
}

// apiListReportJobs answers GET /api/report-jobs.
func (s *Server) apiListReportJobs(w http.ResponseWriter, r *http.Request) {
	rows, err := s.db.ListReportJobs(r.Context(), strings.TrimSpace(r.URL.Query().Get("device_id")))
	if err != nil {
		s.fail(w, r, err, "gagal memuat daftar laporan terjadwal")
		return
	}
	if rows == nil {
		rows = []*store.ReportJob{}
	}
	writeJSON(w, http.StatusOK, rows)
}

// apiCreateReportJob answers POST /api/report-jobs.
func (s *Server) apiCreateReportJob(w http.ResponseWriter, r *http.Request) {
	var req reportJobRequest
	if !decodeBody(w, r, &req) {
		return
	}
	job := &store.ReportJob{WindowHours: 24, DeliverMode: "dashboard", Enabled: true}
	if err := s.applyReportJob(job, req); err != nil {
		writeErr(w, http.StatusBadRequest, err.Error())
		return
	}
	if _, err := s.db.DeviceByID(r.Context(), job.DeviceID); err != nil {
		writeErr(w, http.StatusBadRequest, "perangkat tidak ditemukan")
		return
	}
	if err := s.db.CreateReportJob(r.Context(), job); err != nil {
		s.fail(w, r, err, "gagal menyimpan laporan terjadwal")
		return
	}
	s.audit(r, "report_job.create", job.Name)
	writeJSON(w, http.StatusCreated, job)
}

// apiUpdateReportJob answers PATCH /api/report-jobs/{id}.
func (s *Server) apiUpdateReportJob(w http.ResponseWriter, r *http.Request) {
	id, err := idParam(r)
	if err != nil {
		writeErr(w, http.StatusBadRequest, "id laporan terjadwal tidak valid")
		return
	}
	job, err := s.db.ReportJobByID(r.Context(), id)
	if err != nil {
		s.fail(w, r, err, "gagal memuat laporan terjadwal")
		return
	}
	var req reportJobRequest
	if !decodeBody(w, r, &req) {
		return
	}
	if err := s.applyReportJob(job, req); err != nil {
		writeErr(w, http.StatusBadRequest, err.Error())
		return
	}
	if err := s.db.UpdateReportJob(r.Context(), job); err != nil {
		s.fail(w, r, err, "gagal menyimpan laporan terjadwal")
		return
	}
	s.audit(r, "report_job.update", job.Name)
	writeJSON(w, http.StatusOK, job)
}

// apiDeleteReportJob answers DELETE /api/report-jobs/{id}.
func (s *Server) apiDeleteReportJob(w http.ResponseWriter, r *http.Request) {
	id, err := idParam(r)
	if err != nil {
		writeErr(w, http.StatusBadRequest, "id laporan terjadwal tidak valid")
		return
	}
	job, err := s.db.ReportJobByID(r.Context(), id)
	if err != nil {
		s.fail(w, r, err, "gagal memuat laporan terjadwal")
		return
	}
	if err := s.db.DeleteReportJob(r.Context(), id); err != nil {
		s.fail(w, r, err, "gagal menghapus laporan terjadwal")
		return
	}
	s.audit(r, "report_job.delete", job.Name)
	writeJSON(w, http.StatusOK, map[string]any{"ok": true})
}

// apiRunReportJob answers POST /api/report-jobs/{id}/run.
func (s *Server) apiRunReportJob(w http.ResponseWriter, r *http.Request) {
	id, err := idParam(r)
	if err != nil {
		writeErr(w, http.StatusBadRequest, "id laporan terjadwal tidak valid")
		return
	}
	if s.scheduler == nil {
		writeErr(w, http.StatusServiceUnavailable, "penjadwal belum siap")
		return
	}
	report, err := s.scheduler.RunReportJob(r.Context(), id)
	if err != nil {
		if errors.Is(err, store.ErrNotFound) {
			writeErr(w, http.StatusNotFound, "laporan terjadwal tidak ditemukan")
			return
		}
		s.log.Warn("httpapi: gagal menjalankan laporan terjadwal", "err", err, "id", id)
		writeErr(w, http.StatusBadGateway, "gagal menjalankan laporan: "+err.Error())
		return
	}
	s.audit(r, "report_job.run", report.ChatName)
	writeJSON(w, http.StatusCreated, report)
}

// apiListReports answers GET /api/reports.
//
// The body stays a bare JSON array by default: the dashboard's fetch helper
// hands pages the parsed body only, so changing the shape would break the
// reports page the moment this ships. The total therefore rides along as the
// X-Total-Count header, and a caller that wants it inside the body asks for
// it with with_total=1 and gets {items, total, limit, offset}. Both are
// additive -- a client that ignores them still receives exactly its rows.
func (s *Server) apiListReports(w http.ResponseWriter, r *http.Request) {
	f := store.ReportFilter{
		DeviceID: strings.TrimSpace(r.URL.Query().Get("device_id")),
		Search:   strings.TrimSpace(r.URL.Query().Get("q")),
		Limit:    intQuery(r, "limit", 50, 1, 200),
		Offset:   intQuery(r, "offset", 0, 0, 1_000_000),
	}
	rows, err := s.db.ListReports(r.Context(), f)
	if err != nil {
		s.fail(w, r, err, "gagal memuat daftar laporan")
		return
	}
	if rows == nil {
		rows = []*store.Report{}
	}
	total, err := s.db.CountReports(r.Context(), f)
	if err != nil {
		s.fail(w, r, err, "gagal menghitung jumlah laporan")
		return
	}
	w.Header().Set("X-Total-Count", strconv.Itoa(total))
	if boolQuery(r, "with_total") {
		writeJSON(w, http.StatusOK, map[string]any{
			"items": rows, "total": total, "limit": f.Limit, "offset": f.Offset,
		})
		return
	}
	writeJSON(w, http.StatusOK, rows)
}

// apiGetReport answers GET /api/reports/{id}.
func (s *Server) apiGetReport(w http.ResponseWriter, r *http.Request) {
	id, err := idParam(r)
	if err != nil {
		writeErr(w, http.StatusBadRequest, "id laporan tidak valid")
		return
	}
	report, err := s.db.ReportByID(r.Context(), id)
	if err != nil {
		s.fail(w, r, err, "gagal memuat laporan")
		return
	}
	writeJSON(w, http.StatusOK, report)
}

// apiDeleteReport answers DELETE /api/reports/{id}.
func (s *Server) apiDeleteReport(w http.ResponseWriter, r *http.Request) {
	id, err := idParam(r)
	if err != nil {
		writeErr(w, http.StatusBadRequest, "id laporan tidak valid")
		return
	}
	if _, err := s.db.ReportByID(r.Context(), id); err != nil {
		s.fail(w, r, err, "gagal memuat laporan")
		return
	}
	if err := s.db.DeleteReport(r.Context(), id); err != nil {
		s.fail(w, r, err, "gagal menghapus laporan")
		return
	}
	s.audit(r, "report.delete", itoa(int(id)))
	writeJSON(w, http.StatusOK, map[string]any{"ok": true})
}
