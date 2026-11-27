package store

import (
	"encoding/json"
	"fmt"
	"strings"
	"time"
)

// Role values for dashboard users.
const (
	RoleAdmin    = "admin"
	RoleOperator = "operator"
	RoleViewer   = "viewer"
)

// AI handling mode of a single conversation.
const (
	AIModeAuto   = "auto"   // the AI answers automatically
	AIModeManual = "manual" // a human has taken over
	AIModeOff    = "off"    // no AI at all for this chat
)

// Message origin markers.
const (
	SourceIncoming  = "incoming"
	SourceManual    = "manual"
	SourceAI        = "ai"
	SourceScheduled = "scheduled"
	SourceRule      = "rule"
	SourceAPI       = "api"
	SourceSystem    = "system"
	// SourcePhone marks an outbound message a human typed in the WhatsApp app
	// on the linked phone: not sent by this application, but a reply all the same.
	SourcePhone = "phone"
)

// Device connection states.
const (
	DeviceDisconnected = "disconnected"
	DeviceConnecting   = "connecting"
	DeviceQR           = "qr"
	DeviceConnected    = "connected"
	DeviceLoggedOut    = "logged_out"
)

type User struct {
	ID          int64      `json:"id"`
	Username    string     `json:"username"`
	Email       string     `json:"email"`
	DisplayName string     `json:"display_name"`
	Password    string     `json:"-"`
	Role        string     `json:"role"`
	IsActive    bool       `json:"is_active"`
	LastLoginAt *time.Time `json:"last_login_at"`
	CreatedAt   time.Time  `json:"created_at"`
}

type Session struct {
	ID        string
	UserID    int64
	UserAgent string
	IP        string
	ExpiresAt time.Time
	CreatedAt time.Time
}

type Device struct {
	ID           string `json:"id"`
	Name         string `json:"name"`
	JID          string `json:"jid"`
	PushName     string `json:"push_name"`
	Status       string `json:"status"`
	AutoReply    bool   `json:"auto_reply"`
	ReplyGroups  bool   `json:"reply_groups"`
	ReplyPrivate bool   `json:"reply_private"`
	AgentID      *int64 `json:"agent_id"`
	// SupervisorNumbers is this device's own escalation recipients, comma
	// separated and already normalised. Empty means the global
	// supervisor.numbers setting applies; non-empty replaces it for this
	// device only. See the migration that adds the column for why it
	// replaces rather than merges.
	SupervisorNumbers string     `json:"supervisor_numbers"`
	LastSeenAt        *time.Time `json:"last_seen_at"`
	CreatedAt         time.Time  `json:"created_at"`
}

type Chat struct {
	ID            int64      `json:"id"`
	DeviceID      string     `json:"device_id"`
	JID           string     `json:"jid"`
	Name          string     `json:"name"`
	IsGroup       bool       `json:"is_group"`
	AIMode        string     `json:"ai_mode"`
	TakeoverUntil *time.Time `json:"takeover_until"`
	TakeoverBy    string     `json:"takeover_by"`
	Unread        int        `json:"unread"`
	Pinned        bool       `json:"pinned"`
	Archived      bool       `json:"archived"`
	LastPreview   string     `json:"last_preview"`
	LastMessageAt *time.Time `json:"last_message_at"`
	CreatedAt     time.Time  `json:"created_at"`
	// CustomerName and CustomerID come from billing, through the customer
	// link for this number, when the link is still valid. The dashboard shows
	// that name ahead of the WhatsApp push name: it is the name on the
	// account, not whatever the customer typed into their profile.
	CustomerName string `json:"customer_name"`
	CustomerID   string `json:"customer_id"`
	// Channel is where the conversation happens: "wa" for WhatsApp, "app" for
	// the customer app relayed through billing (see appchat.go).
	Channel string `json:"channel"`
}

type Message struct {
	ID          int64     `json:"id"`
	DeviceID    string    `json:"device_id"`
	ChatID      int64     `json:"chat_id"`
	ChatJID     string    `json:"chat_jid"`
	WAMessageID string    `json:"wa_message_id"`
	SenderJID   string    `json:"sender_jid"`
	SenderName  string    `json:"sender_name"`
	FromMe      bool      `json:"from_me"`
	Body        string    `json:"body"`
	MediaType   string    `json:"media_type"`
	MediaPath   string    `json:"media_path"`
	Source      string    `json:"source"`
	Status      string    `json:"status"`
	Timestamp   time.Time `json:"timestamp"`
	CreatedAt   time.Time `json:"created_at"`
	// Meta is a free-form JSON object with the extras a message can carry:
	// location coordinates, forwarding markers and so on. It is a single
	// column on purpose, so a new attribute never needs another migration.
	// It is nil when the row has none, which keeps the key out of the JSON.
	Meta json.RawMessage `json:"meta,omitempty"`
	// EditedAt is set once the message has been edited on WhatsApp.
	EditedAt *time.Time `json:"edited_at,omitempty"`
}

type Agent struct {
	ID            int64   `json:"id"`
	Name          string  `json:"name"`
	Model         string  `json:"model"`
	SystemPrompt  string  `json:"system_prompt"`
	Temperature   float64 `json:"temperature"`
	MaxTokens     int     `json:"max_tokens"`
	HistoryLimit  int     `json:"history_limit"`
	ReplyDelayMS  int     `json:"reply_delay_ms"`
	TypingPreview bool    `json:"typing_preview"`
	IsDefault     bool    `json:"is_default"`
	Enabled       bool    `json:"enabled"`
	// Tasks adalah kunci tugas berkala yang dipegang agen ini. Kuncinya
	// ditentukan kode; lihat bot.AgentTaskCatalog.
	Tasks     []string  `json:"tasks"`
	CreatedAt time.Time `json:"created_at"`
	UpdatedAt time.Time `json:"updated_at"`
}

type Rule struct {
	ID        int64     `json:"id"`
	DeviceID  string    `json:"device_id"`
	Name      string    `json:"name"`
	MatchType string    `json:"match_type"` // contains | exact | prefix | regex
	Pattern   string    `json:"pattern"`
	Reply     string    `json:"reply"`
	Scope     string    `json:"scope"` // all | private | group
	Priority  int       `json:"priority"`
	StopAI    bool      `json:"stop_ai"`
	Enabled   bool      `json:"enabled"`
	HitCount  int       `json:"hit_count"`
	CreatedAt time.Time `json:"created_at"`
}

// Schedule kinds. A "text" schedule sends Message; a "graph" schedule fetches
// a Cacti image — built from GraphID and GraphRange, or, for rows written
// before those existed, from SourceURL — and sends it with Message as the
// caption. Rows that predate the column read back as "text", so nothing had
// to be migrated.
const (
	ScheduleKindText  = "text"
	ScheduleKindGraph = "graph"
	// ScheduleKindReport sends the chat report as a PDF document, with
	// Message as the caption. It is the same report the dashboard page
	// downloads; what the schedule adds is the window, computed at run time
	// from ReportDays, and the delivery.
	ScheduleKindReport = "report"
)

// ScheduleKinds is every kind a schedule may have, for validation and for the
// dashboard's picker.
var ScheduleKinds = []string{ScheduleKindText, ScheduleKindGraph, ScheduleKindReport}

// MaxReportDays caps a scheduled report's window. A year of chats in one PDF
// is not a report anybody reads on a phone, and the page's own limit is the
// same.
const MaxReportDays = 366

type Schedule struct {
	ID         int64  `json:"id"`
	DeviceID   string `json:"device_id"`
	Name       string `json:"name"`
	TargetJID  string `json:"target_jid"`
	TargetName string `json:"target_name"`
	Message    string `json:"message"` // graph: the caption
	Kind       string `json:"kind"`    // text | graph | report
	// SourceURL is a complete Cacti graph URL, the only way a graph schedule
	// could be written before GraphID existed. Rows created since fill in
	// GraphID and GraphRange instead and leave this empty; rows that still
	// carry it keep being fetched verbatim, so no live schedule had to be
	// rewritten. Credentials never live here: this struct is returned by the
	// JSON API and there is one Cacti server, so they belong in settings
	// (cacti.auth/username/password), and the server address in cacti.base_url.
	SourceURL string `json:"source_url"`
	// GraphID is Cacti's local_graph_id. Kept as text although Cacti's ids are
	// numeric, so nothing is lost if an installation ever uses another shape.
	// When it is set the scheduler builds the URL with cacti.GraphURL and
	// SourceURL is ignored.
	GraphID string `json:"graph_id"`
	// GraphRange is the window in seconds, e.g. 86400 for the last day. Zero
	// means "not set" and falls back to cacti.DefaultRangeSeconds.
	GraphRange int `json:"graph_range"`
	// Targets is the full list of destinations, stored as a JSON array in the
	// targets column. TargetJID/TargetName above mirror Targets[0] and are
	// never dropped: the gateway's /schedule endpoint, the dashboard list and
	// the two live graph schedules on the production server all read them, and
	// a row written before this column existed has an empty Targets and means
	// "one target, the one in TargetJID". Read it through EffectiveTargets so
	// no caller has to know which of the two is authoritative.
	Targets []ScheduleTarget `json:"targets"`
	// ReportDays is the window of a report schedule, in whole days counted
	// back from the last local midnight: 1 is yesterday, 7 the week before
	// today. 0 means "today so far", which is what a schedule that runs in
	// the evening wants. Ignored by the other kinds.
	ReportDays int `json:"report_days"`
	// ReportStatus filters the problem list by follow-up status, exactly like
	// the dashboard page's filter. Empty means every status.
	ReportStatus string     `json:"report_status"`
	Mode         string     `json:"mode"` // once | cron
	RunAt        *time.Time `json:"run_at"`
	CronExpr     string     `json:"cron_expr"`
	Status       string     `json:"status"` // active | paused | done | failed
	LastRunAt    *time.Time `json:"last_run_at"`
	NextRunAt    *time.Time `json:"next_run_at"`
	RunCount     int        `json:"run_count"`
	LastError    string     `json:"last_error"`
	CreatedBy    string     `json:"created_by"`
	CreatedAt    time.Time  `json:"created_at"`
}

// MaxScheduleTargets caps how many destinations one schedule may carry.
//
// It is deliberately far below maxBulkTargets (500) in the gateway: a bulk
// send is one deliberate blast an operator watches, while a schedule repeats
// itself unattended, possibly every day, and WhatsApp bans the account rather
// than the message. Fifty is well past the "twenty groups" this was asked for
// and still delivers a whole run inside two minutes at the scheduler's pacing.
const MaxScheduleTargets = 50

// Target is one WhatsApp chat picked by an operator: a destination to send to,
// or -- for a report job -- a group to summarise. Name is carried alongside the
// JID so {{name}} can be expanded without a lookup, and so the dashboard can
// label a group whose metadata is not synced.
type Target struct {
	JID  string `json:"jid"`
	Name string `json:"name"`
}

// ScheduleTarget is the name this type was born with, kept as an alias so the
// schedule code, the gateway and the dashboard handlers all keep compiling and
// so both features share one type, one JSON shape and one normaliser instead
// of drifting into two.
type ScheduleTarget = Target

// EffectiveTargets returns the destinations this schedule actually sends to,
// whichever of the two representations the row uses. An empty targets column
// means the row predates multi-target support (or was written by the gateway's
// single-target endpoint), so target_jid is the one destination.
//
// The returned slice is a copy: callers iterate it while sending and must not
// be able to mutate the schedule underneath themselves.
func (s *Schedule) EffectiveTargets() []ScheduleTarget {
	if len(s.Targets) > 0 {
		return append([]ScheduleTarget(nil), s.Targets...)
	}
	return []ScheduleTarget{{JID: s.TargetJID, Name: s.TargetName}}
}

// normalizeTargets cleans the target list and mirrors the first entry into
// TargetJID/TargetName. It runs on every write so the two representations can
// never disagree: a reader that only knows target_jid still sees the schedule's
// primary destination, exactly as it did before this column existed.
//
// Entries without a JID are dropped (an operator who picked a row and cleared
// it) and a repeated JID is dropped too, because sending the same group the
// same message twice in one run looks like a malfunction. A list that collapses
// to nothing leaves TargetJID untouched: the caller may be the gateway, which
// sets only that field and never touches Targets.
func (s *Schedule) normalizeTargets() error {
	clean, err := normalizeTargetList(s.Targets, MaxScheduleTargets, "tujuan per jadwal")
	if err != nil {
		return err
	}
	s.Targets = clean
	if len(clean) > 0 {
		s.TargetJID = clean[0].JID
		s.TargetName = clean[0].Name
	}
	return nil
}

// normalizeTargetList trims, drops and de-duplicates one list of chats and
// enforces its cap. It is shared by schedules and report jobs so the two can
// never disagree about what a cleaned list looks like; what differs between
// them is only the cap and the noun in the refusal, which the caller names.
func normalizeTargetList(list []Target, max int, what string) ([]Target, error) {
	seen := make(map[string]bool, len(list))
	clean := make([]Target, 0, len(list))
	for _, t := range list {
		t.JID = strings.TrimSpace(t.JID)
		t.Name = strings.TrimSpace(t.Name)
		if t.JID == "" || seen[t.JID] {
			continue
		}
		seen[t.JID] = true
		clean = append(clean, t)
	}
	if len(clean) > max {
		return nil, fmt.Errorf("maksimal %d %s, dipilih %d", max, what, len(clean))
	}
	return clean, nil
}

// encodeTargets renders the targets column. A single-target schedule written
// the old way stores "" rather than a one-element array, so rows the gateway
// creates stay byte-identical to the ones it created before.
func encodeTargets(list []Target) string {
	if len(list) == 0 {
		return ""
	}
	b, err := json.Marshal(list)
	if err != nil {
		return ""
	}
	return string(b)
}

// decodeTargets parses the targets column. Anything unparseable reads back as
// "no list", which falls through to target_jid in EffectiveTargets: a single
// corrupt cell must not fail the whole schedules query and blank the dashboard,
// and the schedule still delivers to its primary destination.
func decodeTargets(raw string) []Target {
	raw = strings.TrimSpace(raw)
	if raw == "" {
		return nil
	}
	var list []Target
	if err := json.Unmarshal([]byte(raw), &list); err != nil {
		return nil
	}
	out := make([]Target, 0, len(list))
	for _, t := range list {
		if strings.TrimSpace(t.JID) == "" {
			continue
		}
		out = append(out, t)
	}
	if len(out) == 0 {
		return nil
	}
	return out
}

// MaxReportSources caps how many groups one report job may summarise, and
// MaxReportTargets how many places each of those reports is delivered to.
//
// The two numbers are not the same because what they cost is not the same.
// A target is one WhatsApp message; a source is a whole report -- a window
// query, a transcript and, above all, one model call, which is the slowest
// and the only metered thing a run does. Ten sources is already more groups
// than a shift watches by hand, and it keeps the model bill of one daily job
// at ten calls instead of fifty.
//
// MaxReportTargets is lower than MaxScheduleTargets (50) for the opposite
// reason: here the two caps multiply. A run sends sources x targets messages,
// so 10 x 50 would be 500 paced sends -- about seventeen minutes of one
// scheduler tick -- while 10 x 20 is 200 sends, under seven minutes, which
// still finishes comfortably inside the shortest cron period a daily report
// is ever given. Reports go to the handful of people who read them, not to a
// broadcast list, so twenty is not a limit an operator will meet.
const (
	MaxReportSources = 10
	MaxReportTargets = 20
)

type ReportJob struct {
	ID       int64  `json:"id"`
	DeviceID string `json:"device_id"`
	Name     string `json:"name"`
	ChatJID  string `json:"chat_jid"`
	ChatName string `json:"chat_name"`
	// Sources are the groups this job summarises, stored as a JSON array in
	// the sources column. Each source produces its own report and its own row
	// in Laporan Grup: a run never blends several groups into one digest,
	// because the reader's next question is always which group it was.
	// ChatJID/ChatName mirror Sources[0] and are never dropped -- the reports
	// list, the dashboard and every live job read them -- and an empty list
	// means "one source, the one in chat_jid". Read it through
	// EffectiveSources so no caller has to know which field is authoritative.
	Sources     []Target `json:"sources"`
	CronExpr    string   `json:"cron_expr"`
	WindowHours int      `json:"window_hours"`
	Prompt      string   `json:"prompt"`
	DeliverMode string   `json:"deliver_mode"` // dashboard | whatsapp | both
	DeliverJID  string   `json:"deliver_jid"`
	// Targets is where every report of this job goes, stored as a JSON array
	// in the targets column, exactly as Schedule.Targets is. DeliverJID
	// mirrors Targets[0].JID; the name has nowhere to be mirrored to, which
	// costs nothing because a destination's name is only ever a label.
	// An empty list means "one target, the one in deliver_jid" -- and an empty
	// deliver_jid has always meant "send each report back to the group it
	// summarises", which is why EffectiveTargets can return an entry with no
	// JID and the scheduler fills in the source there.
	Targets   []Target   `json:"targets"`
	Enabled   bool       `json:"enabled"`
	LastRunAt *time.Time `json:"last_run_at"`
	NextRunAt *time.Time `json:"next_run_at"`
	CreatedAt time.Time  `json:"created_at"`
}

// EffectiveSources returns the groups this job actually summarises, whichever
// representation the row uses. An empty sources column means the row predates
// multi-source support, so chat_jid is the one group.
//
// The returned slice is a copy: a caller iterates it while building reports
// and must not be able to mutate the job underneath itself.
func (j *ReportJob) EffectiveSources() []Target {
	if len(j.Sources) > 0 {
		return append([]Target(nil), j.Sources...)
	}
	return []Target{{JID: j.ChatJID, Name: j.ChatName}}
}

// EffectiveTargets returns where this job's reports are delivered. An empty
// targets column means the row predates multi-target support, so deliver_jid
// is the one destination -- and when that is empty too the single entry has no
// JID, which the scheduler reads as "back to the group being summarised", the
// behaviour every job written before this column already had.
func (j *ReportJob) EffectiveTargets() []Target {
	if len(j.Targets) > 0 {
		return append([]Target(nil), j.Targets...)
	}
	return []Target{{JID: j.DeliverJID}}
}

// normalizeLists cleans both lists and mirrors their first entries into the
// old single fields. It runs on every write, exactly as Schedule does it, so
// the two representations can never disagree and no reader that only knows
// chat_jid/deliver_jid has to learn anything new.
//
// A list that collapses to nothing leaves the old field untouched: the caller
// may be a client that only sets chat_jid and never touches Sources.
func (j *ReportJob) normalizeLists() error {
	sources, err := normalizeTargetList(j.Sources, MaxReportSources, "grup sumber per laporan")
	if err != nil {
		return err
	}
	targets, err := normalizeTargetList(j.Targets, MaxReportTargets, "tujuan per laporan")
	if err != nil {
		return err
	}
	j.Sources = sources
	if len(sources) > 0 {
		j.ChatJID = sources[0].JID
		j.ChatName = sources[0].Name
	}
	j.Targets = targets
	if len(targets) > 0 {
		j.DeliverJID = targets[0].JID
	}
	return nil
}

type Report struct {
	ID           int64     `json:"id"`
	JobID        *int64    `json:"job_id"`
	DeviceID     string    `json:"device_id"`
	ChatJID      string    `json:"chat_jid"`
	ChatName     string    `json:"chat_name"`
	PeriodStart  time.Time `json:"period_start"`
	PeriodEnd    time.Time `json:"period_end"`
	MessageCount int       `json:"message_count"`
	Participants int       `json:"participants"`
	Summary      string    `json:"summary"`
	TopSenders   string    `json:"top_senders"`
	Delivered    bool      `json:"delivered"`
	CreatedAt    time.Time `json:"created_at"`
}

type Activity struct {
	ID        int64     `json:"id"`
	Actor     string    `json:"actor"`
	Action    string    `json:"action"`
	Detail    string    `json:"detail"`
	CreatedAt time.Time `json:"created_at"`
}

type APIKey struct {
	ID         int64      `json:"id"`
	Name       string     `json:"name"`
	Key        string     `json:"key"`
	DeviceID   string     `json:"device_id"`
	Enabled    bool       `json:"enabled"`
	LastUsedAt *time.Time `json:"last_used_at"`
	CreatedAt  time.Time  `json:"created_at"`
}
