package store

import (
	"context"
	"regexp"
	"sort"
	"strconv"
	"strings"
	"time"
)

// The chat report: what came in over a period, how much of it was handled,
// and what the problems were. It is computed from the rows the bot already
// keeps (messages, follow-ups, escalations) rather than from a log of its
// own, so it is true for the past as well as from today on.

// Problem kinds the report groups by. The analysis writes these into
// followups.kind; older rows are classified from their text (ClassifyKind).
var FollowupKinds = []string{"putus_total", "redaman", "pppoe", "lambat", "perangkat", "kabel", "listrik", "isolir", "lainnya"}

// KindLabel is the Indonesian label for a kind.
func KindLabel(k string) string {
	switch k {
	case "putus_total":
		return "Putus total / LOS"
	case "redaman":
		return "Redaman tinggi"
	case "pppoe":
		return "Sesi PPPoE tidak naik"
	case "lambat":
		return "Lambat / tidak stabil"
	case "perangkat":
		return "Perangkat (modem/ONT)"
	case "kabel":
		return "Kabel / drop core"
	case "listrik":
		return "Listrik padam"
	case "isolir":
		return "Isolir / tagihan"
	case "":
		return "Belum diklasifikasi"
	}
	return "Lainnya"
}

var kindRules = []struct {
	kind string
	re   *regexp.Regexp
}{
	{"isolir", regexp.MustCompile(`(?i)\bisolir|belum bayar|tunggakan`)},
	{"listrik", regexp.MustCompile(`(?i)mati lampu|listrik|pln\b|padam`)},
	{"kabel", regexp.MustCompile(`(?i)kabel|drop ?core|patch ?cord|konektor`)},
	{"redaman", regexp.MustCompile(`(?i)redaman|rx ?power|-2[6-9](\.\d+)? ?dbm|-3\d(\.\d+)? ?dbm`)},
	{"putus_total", regexp.MustCompile(`(?i)\blos\b|mati total|lampu merah|putus total|tidak ada internet|tidak tersambung`)},
	{"pppoe", regexp.MustCompile(`(?i)pppoe|sesi .*offline|offline sejak|tidak naik|dial`)},
	{"perangkat", regexp.MustCompile(`(?i)modem|ont\b|onu\b|router|restart|wifi mati|perangkat`)},
	{"lambat", regexp.MustCompile(`(?i)lemot|lambat|lelet|putus[- ]?nyambung|tidak stabil|buffering|rto|lag\b`)},
}

// ClassifyKind guesses a kind from the texts of a follow-up row when the
// analysis did not record one. Order matters: the more specific signals
// (isolir, cabling, attenuation) are checked before the generic ones.
func ClassifyKind(f *Followup) string {
	if f == nil {
		return ""
	}
	if f.Kind != "" {
		return f.Kind
	}
	if f.Category != "" && f.Category != "gangguan" {
		return "lainnya"
	}
	text := strings.ToLower(f.Issue + " " + f.SystemCheck + " " + f.Cause)
	if f.ConnStatus == "offline" && strings.Contains(text, "los") {
		return "putus_total"
	}
	for _, r := range kindRules {
		if r.re.MatchString(text) {
			return r.kind
		}
	}
	if db := SignalDBm(f.Signal); db != nil && *db < -26 {
		return "redaman"
	}
	if f.ConnStatus == "offline" {
		return "putus_total"
	}
	return "lainnya"
}

var dbmRe = regexp.MustCompile(`-?\d+(\.\d+)?`)

// SignalDBm reads the number out of "-24.3 dBm"; nil when there is none.
func SignalDBm(s string) *float64 {
	m := dbmRe.FindString(s)
	if m == "" {
		return nil
	}
	v, err := strconv.ParseFloat(m, 64)
	if err != nil {
		return nil
	}
	if v > 0 {
		v = -v
	}
	return &v
}

// SignalClass buckets an attenuation reading the way billing colours it.
func SignalClass(s string) string {
	v := SignalDBm(s)
	switch {
	case v == nil:
		return "tidak_ada"
	case *v >= -24:
		return "baik"
	case *v >= -26:
		return "waspada"
	default:
		return "buruk"
	}
}

// Share is one slice of a breakdown.
type Share struct {
	Key     string  `json:"key"`
	Label   string  `json:"label"`
	Count   int     `json:"count"`
	Percent float64 `json:"percent"`
}

// ChatReportItem is one problem in the detail list.
type ChatReportItem struct {
	ID           int64  `json:"id"`
	ChatID       int64  `json:"chat_id"`
	CustomerName string `json:"customer_name"`
	CustomerID   string `json:"customer_id"`
	Phone        string `json:"phone"`
	Area         string `json:"area"`
	Category     string `json:"category"`
	Kind         string `json:"kind"`
	KindLabel    string `json:"kind_label"`
	Issue        string `json:"issue"`
	Cause        string `json:"cause"`
	SystemCheck  string `json:"system_check"`
	Suggestion   string `json:"suggestion"`
	Note         string `json:"note"`
	Priority     string `json:"priority"`
	ConnStatus   string `json:"conn_status"`
	Signal       string `json:"signal"`
	Status       string `json:"status"`
	Handled      bool   `json:"handled"`
	NeedsVisit   bool   `json:"needs_visit"`
	ResolvedBy   string `json:"resolved_by"`
	// Resolver buckets who closed it: "ai" (auto-closed after the customer
	// confirmed normal), "petugas" (a human operator closed it), or "belum"
	// (still open). Derived, so the page and PDF need no logic of their own.
	Resolver   string     `json:"resolver"`
	CreatedAt  time.Time  `json:"created_at"`
	ResolvedAt *time.Time `json:"resolved_at"`
	Hours      float64    `json:"hours"` // time to resolution, 0 when open
}

// resolverBucket decides who resolved a follow-up, for the report breakdown.
// The AI auto-close records resolved_by "pelanggan" (the customer confirmed the
// service was normal, no human involved); a manual close records the operator's
// username. A still-open row is "belum".
func resolverBucket(f *Followup) string {
	if f == nil || f.Status != FollowupDone {
		return "belum"
	}
	if strings.EqualFold(strings.TrimSpace(f.ResolvedBy), "pelanggan") {
		return "ai"
	}
	return "petugas"
}

// ChatReport is the whole report for a period.
type ChatReport struct {
	From, To     time.Time `json:"-"`
	StatusFilter string    `json:"status_filter"`
	// Conversations.
	Chats         int `json:"chats"`    // private chats with incoming messages
	Incoming      int `json:"incoming"` // incoming messages
	AIReplies     int `json:"ai_replies"`
	ManualReplies int `json:"manual_replies"`
	Handled       int `json:"handled"`    // chats answered and not left open
	Unhandled     int `json:"unhandled"`  // chats unanswered, or with an open problem
	Unanswered    int `json:"unanswered"` // chats with no reply at all
	Escalations   int `json:"escalations"`
	OpenEscal     int `json:"open_escalations"`
	// Problems (follow-ups) in the period.
	Problems       int     `json:"problems"`
	ProblemsOpen   int     `json:"problems_open"`
	ProblemsDone   int     `json:"problems_done"`
	AvgResolveHour float64 `json:"avg_resolve_hours"`
	Prospects      int     `json:"prospects"`

	ByCategory []Share `json:"by_category"`
	ByKind     []Share `json:"by_kind"`
	ByConn     []Share `json:"by_conn"`
	BySignal   []Share `json:"by_signal"`
	ByStatus   []Share `json:"by_status"`
	// ByResolver: who closed each problem (AI vs petugas vs belum). ByVisit:
	// whether each problem needs a technician on site or can be done remotely.
	ByResolver []Share `json:"by_resolver"`
	ByVisit    []Share `json:"by_visit"`
	// ByArea is where the problems came from (follow-up area; "Tidak
	// diketahui" when billing gave none), most first; TopArea is the first.
	ByArea  []Share          `json:"by_area"`
	TopArea string           `json:"top_area"`
	Causes  []Share          `json:"causes"` // most frequent causes (normalised text)
	Fixes   []Share          `json:"fixes"`  // most frequent suggestions/notes on resolved rows
	Items   []ChatReportItem `json:"items"`
}

func shares(counts map[string]int, label func(string) string, order []string) []Share {
	total := 0
	for _, n := range counts {
		total += n
	}
	keys := make([]string, 0, len(counts))
	seen := map[string]bool{}
	for _, k := range order {
		if counts[k] > 0 {
			keys = append(keys, k)
			seen[k] = true
		}
	}
	var rest []string
	for k := range counts {
		if !seen[k] && counts[k] > 0 {
			rest = append(rest, k)
		}
	}
	sort.Slice(rest, func(i, j int) bool { return counts[rest[i]] > counts[rest[j]] })
	keys = append(keys, rest...)
	out := make([]Share, 0, len(keys))
	for _, k := range keys {
		pct := 0.0
		if total > 0 {
			pct = float64(counts[k]) * 100 / float64(total)
		}
		out = append(out, Share{Key: k, Label: label(k), Count: counts[k], Percent: float64(int(pct*10+0.5)) / 10})
	}
	return out
}

func topTexts(texts []string, limit int) []Share {
	counts := map[string]int{}
	display := map[string]string{}
	for _, t := range texts {
		t = strings.Join(strings.Fields(t), " ")
		if t == "" {
			continue
		}
		k := strings.ToLower(strings.TrimRight(t, ". "))
		if len([]rune(k)) > 140 {
			k = string([]rune(k)[:140])
		}
		counts[k]++
		if _, ok := display[k]; !ok {
			display[k] = t
		}
	}
	keys := make([]string, 0, len(counts))
	for k := range counts {
		keys = append(keys, k)
	}
	sort.Slice(keys, func(i, j int) bool {
		if counts[keys[i]] != counts[keys[j]] {
			return counts[keys[i]] > counts[keys[j]]
		}
		return keys[i] < keys[j]
	})
	total := len(texts)
	out := []Share{}
	for i, k := range keys {
		if i >= limit {
			break
		}
		pct := 0.0
		if total > 0 {
			pct = float64(counts[k]) * 100 / float64(total)
		}
		out = append(out, Share{Key: k, Label: display[k], Count: counts[k], Percent: float64(int(pct*10+0.5)) / 10})
	}
	return out
}

// ChatReportFor computes the report for [from, to]. status narrows the
// problems section (counts, shares, causes, fixes, items) to one follow-up
// status: "" or "all" for every status, "active" for open and in progress,
// or one of open/progress/done. The conversation tiles always see every
// problem, because whether a chat is handled does not depend on the filter.
func (db *DB) ChatReportFor(ctx context.Context, from, to time.Time, status string) (*ChatReport, error) {
	r := &ChatReport{From: from, To: to, StatusFilter: status}
	inFilter := func(st string) bool {
		switch status {
		case "", "all":
			return true
		case "active":
			return st != FollowupDone
		}
		return st == status
	}
	f, t := formatTime(from), formatTime(to)

	// Conversations: per private chat, what came in and what went out.
	type chatRow struct{ in, ai, manual int }
	chats := map[int64]*chatRow{}
	rows, err := db.QueryContext(ctx, `
		SELECT m.chat_id,
		       SUM(CASE WHEN m.from_me = 0 THEN 1 ELSE 0 END),
		       SUM(CASE WHEN m.source = ? THEN 1 ELSE 0 END),
		       SUM(CASE WHEN m.source = ? THEN 1 ELSE 0 END)
		FROM messages m JOIN chats c ON c.id = m.chat_id
		WHERE m.timestamp >= ? AND m.timestamp <= ? AND c.is_group = 0
		GROUP BY m.chat_id`, SourceAI, SourceManual, f, t)
	if err != nil {
		return nil, err
	}
	for rows.Next() {
		var id int64
		var cr chatRow
		if err := rows.Scan(&id, &cr.in, &cr.ai, &cr.manual); err != nil {
			rows.Close()
			return nil, err
		}
		if cr.in > 0 {
			chats[id] = &cr
			r.Chats++
			r.Incoming += cr.in
			r.AIReplies += cr.ai
			r.ManualReplies += cr.manual
		}
	}
	rows.Close()

	// Open problems per chat: an escalation still open, a follow-up not done.
	openChat := map[int64]bool{}
	erows, err := db.QueryContext(ctx,
		`SELECT chat_id, resolved_at IS NULL FROM escalations WHERE created_at >= ? AND created_at <= ?`, f, t)
	if err != nil {
		return nil, err
	}
	for erows.Next() {
		var id int64
		var open bool
		if err := erows.Scan(&id, &open); err != nil {
			erows.Close()
			return nil, err
		}
		r.Escalations++
		if open {
			r.OpenEscal++
			openChat[id] = true
		}
	}
	erows.Close()

	fus, err := db.ListFollowups(ctx, FollowupFilter{From: from, To: to, Limit: 2000})
	if err != nil {
		return nil, err
	}
	// ListFollowups filters on updated_at; for the report, created_at is the
	// honest window (a problem belongs to the day it was raised).
	byCat, byKind, byConn, bySig, bySt := map[string]int{}, map[string]int{}, map[string]int{}, map[string]int{}, map[string]int{}
	byArea := map[string]int{}
	byResolver, byVisit := map[string]int{}, map[string]int{}
	areaName := map[string]string{} // folded key -> display spelling
	var causes, fixes []string
	var resolveHours float64
	resolved := 0
	for _, fu := range fus {
		if fu.CreatedAt.Before(from) || fu.CreatedAt.After(to) {
			continue
		}
		if fu.Status != FollowupDone {
			openChat[fu.ChatID] = true
		}
		if !inFilter(fu.Status) {
			continue
		}
		r.Problems++
		// A problem recorded before billing sent zones has no area; the
		// customer's zone is looked up now and written back, so the next
		// report (and the Tindak Lanjut page) do not have to ask again.
		if strings.TrimSpace(fu.Area) == "" && fu.Phone != "" {
			if zone := db.CustomerAreaByPhone(ctx, fu.Phone); zone != "" {
				fu.Area = zone
				_, _ = db.ExecContext(ctx, `UPDATE followups SET area = ? WHERE id = ? AND area = ''`, zone, fu.ID)
			}
		}
		kind := ClassifyKind(fu)
		cat := fu.Category
		if cat == "" {
			cat = "lainnya"
		}
		byCat[cat]++
		byKind[kind]++
		conn := fu.ConnStatus
		if conn == "" {
			conn = "belum_dicek"
		}
		byConn[conn]++
		if fu.CheckedAt != nil || fu.Signal != "" {
			bySig[SignalClass(fu.Signal)]++
		}
		bySt[fu.Status]++
		byResolver[resolverBucket(fu)]++
		if fu.NeedsVisit {
			byVisit["perlu"]++
		} else {
			byVisit["jauh"]++
		}
		area := strings.Join(strings.Fields(fu.Area), " ")
		if area == "" {
			area = "Tidak diketahui"
		}
		ak := strings.ToLower(area)
		// Keep the better-cased spelling: "Cibinong" over "cibinong".
		if cur, ok := areaName[ak]; !ok || (cur == strings.ToLower(cur) && area != strings.ToLower(area)) {
			areaName[ak] = area
		}
		byArea[ak]++
		handled := fu.Status == FollowupDone
		if !handled {
			r.ProblemsOpen++
		} else {
			r.ProblemsDone++
		}
		if fu.Cause != "" {
			causes = append(causes, fu.Cause)
		}
		hours := 0.0
		if fu.ResolvedAt != nil {
			hours = fu.ResolvedAt.Sub(fu.CreatedAt).Hours()
			if hours < 0 {
				hours = 0
			}
			resolveHours += hours
			resolved++
			if fu.Note != "" {
				fixes = append(fixes, fu.Note)
			} else if fu.Suggestion != "" {
				fixes = append(fixes, fu.Suggestion)
			}
		}
		r.Items = append(r.Items, ChatReportItem{
			ID: fu.ID, ChatID: fu.ChatID, CustomerName: fu.CustomerName, CustomerID: fu.CustomerID, Phone: fu.Phone, Area: fu.Area,
			Category: cat, Kind: kind, KindLabel: KindLabel(kind), Issue: fu.Issue, Cause: fu.Cause, SystemCheck: fu.SystemCheck,
			Suggestion: fu.Suggestion, Note: fu.Note, Priority: fu.Priority, ConnStatus: fu.ConnStatus, Signal: fu.Signal, Status: fu.Status,
			Handled: handled, NeedsVisit: fu.NeedsVisit, ResolvedBy: fu.ResolvedBy, Resolver: resolverBucket(fu),
			CreatedAt: fu.CreatedAt, ResolvedAt: fu.ResolvedAt, Hours: float64(int(hours*10+0.5)) / 10,
		})
	}
	if resolved > 0 {
		r.AvgResolveHour = float64(int(resolveHours/float64(resolved)*10+0.5)) / 10
	}
	for id, cr := range chats {
		switch {
		case cr.ai+cr.manual == 0:
			r.Unanswered++
			r.Unhandled++
		case openChat[id]:
			r.Unhandled++
		default:
			r.Handled++
		}
	}
	if n, err := db.count(ctx, `SELECT COUNT(*) FROM prospects WHERE created_at >= ? AND created_at <= ?`, f, t); err == nil {
		r.Prospects = n
	}

	catLabel := func(k string) string {
		switch k {
		case "gangguan":
			return "Gangguan"
		case "tagihan":
			return "Tagihan"
		case "permintaan":
			return "Permintaan"
		}
		return "Lainnya"
	}
	connLabel := func(k string) string {
		switch k {
		case "online":
			return "Online"
		case "offline":
			return "Offline"
		}
		return "Belum dicek"
	}
	sigLabel := func(k string) string {
		switch k {
		case "baik":
			return "Baik (≥ -24 dBm)"
		case "waspada":
			return "Waspada (-24 s.d. -26 dBm)"
		case "buruk":
			return "Buruk (< -26 dBm)"
		}
		return "Tidak terbaca"
	}
	stLabel := func(k string) string {
		switch k {
		case FollowupOpen:
			return "Terbuka"
		case FollowupProgress:
			return "Diproses"
		case FollowupDone:
			return "Selesai"
		}
		return k
	}
	r.ByCategory = shares(byCat, catLabel, []string{"gangguan", "tagihan", "permintaan", "lainnya"})
	r.ByKind = shares(byKind, KindLabel, FollowupKinds)
	r.ByConn = shares(byConn, connLabel, []string{"offline", "online", "belum_dicek"})
	r.BySignal = shares(bySig, sigLabel, []string{"buruk", "waspada", "baik", "tidak_ada"})
	r.ByStatus = shares(bySt, stLabel, []string{FollowupOpen, FollowupProgress, FollowupDone})
	resolverLabel := func(k string) string {
		switch k {
		case "ai":
			return "Diselesaikan AI"
		case "petugas":
			return "Diselesaikan petugas"
		}
		return "Belum selesai"
	}
	visitLabel := func(k string) string {
		if k == "perlu" {
			return "Perlu kunjungan"
		}
		return "Bisa jarak jauh"
	}
	r.ByResolver = shares(byResolver, resolverLabel, []string{"ai", "petugas", "belum"})
	r.ByVisit = shares(byVisit, visitLabel, []string{"perlu", "jauh"})
	r.ByArea = shares(byArea, func(k string) string { return areaName[k] }, nil)
	// Unknown goes last: "most problems from an unknown area" is not a
	// finding anyone can act on.
	sort.SliceStable(r.ByArea, func(i, j int) bool {
		ui, uj := r.ByArea[i].Key == "tidak diketahui", r.ByArea[j].Key == "tidak diketahui"
		if ui != uj {
			return !ui
		}
		return r.ByArea[i].Count > r.ByArea[j].Count
	})
	if len(r.ByArea) > 0 && r.ByArea[0].Key != "tidak diketahui" {
		r.TopArea = r.ByArea[0].Label
	}
	r.Causes = topTexts(causes, 8)
	r.Fixes = topTexts(fixes, 8)
	if r.Items == nil {
		r.Items = []ChatReportItem{}
	}
	sort.Slice(r.Items, func(i, j int) bool { return r.Items[i].CreatedAt.After(r.Items[j].CreatedAt) })
	return r, nil
}

// CapShares keeps the n largest entries of a breakdown, folds the rest into
// one labelled otherLabel, and keeps an entry keyed "tidak diketahui" last.
// The report page and the PDF both use it for the area list, which is long
// while customers still carry street addresses as their area.
func CapShares(list []Share, n int, otherLabel string) []Share {
	var unknown, known []Share
	for _, sh := range list {
		if sh.Key == "tidak diketahui" {
			unknown = append(unknown, sh)
		} else {
			known = append(known, sh)
		}
	}
	if len(known) <= n+1 {
		return append(known, unknown...)
	}
	rest := known[n:]
	count, pct := 0, 0.0
	for _, sh := range rest {
		count += sh.Count
		pct += sh.Percent
	}
	out := append([]Share{}, known[:n]...)
	out = append(out, Share{Key: "lainnya", Label: otherLabel + " (" + strconv.Itoa(len(rest)) + " area)", Count: count, Percent: float64(int(pct*10+0.5)) / 10})
	return append(out, unknown...)
}
