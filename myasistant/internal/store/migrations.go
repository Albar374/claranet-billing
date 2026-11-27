package store

import (
	"context"
	"fmt"
)

// migrations are applied in order exactly once; the index is tracked in
// schema_version so upgrades stay additive.
var migrations = []string{
	`CREATE TABLE IF NOT EXISTS users (
		id            INTEGER PRIMARY KEY AUTOINCREMENT,
		username      TEXT NOT NULL UNIQUE,
		email         TEXT NOT NULL DEFAULT '',
		display_name  TEXT NOT NULL DEFAULT '',
		password_hash TEXT NOT NULL,
		role          TEXT NOT NULL DEFAULT 'operator',
		is_active     INTEGER NOT NULL DEFAULT 1,
		last_login_at TEXT,
		created_at    TEXT NOT NULL
	);`,

	`CREATE TABLE IF NOT EXISTS sessions (
		id         TEXT PRIMARY KEY,
		user_id    INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
		user_agent TEXT NOT NULL DEFAULT '',
		ip         TEXT NOT NULL DEFAULT '',
		expires_at TEXT NOT NULL,
		created_at TEXT NOT NULL
	);
	CREATE INDEX IF NOT EXISTS idx_sessions_user ON sessions(user_id);`,

	`CREATE TABLE IF NOT EXISTS devices (
		id            TEXT PRIMARY KEY,
		name          TEXT NOT NULL,
		jid           TEXT NOT NULL DEFAULT '',
		push_name     TEXT NOT NULL DEFAULT '',
		status        TEXT NOT NULL DEFAULT 'disconnected',
		auto_reply    INTEGER NOT NULL DEFAULT 1,
		reply_groups  INTEGER NOT NULL DEFAULT 0,
		reply_private INTEGER NOT NULL DEFAULT 1,
		agent_id      INTEGER,
		last_seen_at  TEXT,
		created_at    TEXT NOT NULL
	);`,

	`CREATE TABLE IF NOT EXISTS chats (
		id              INTEGER PRIMARY KEY AUTOINCREMENT,
		device_id       TEXT NOT NULL,
		jid             TEXT NOT NULL,
		name            TEXT NOT NULL DEFAULT '',
		is_group        INTEGER NOT NULL DEFAULT 0,
		ai_mode         TEXT NOT NULL DEFAULT 'auto',
		takeover_until  TEXT,
		takeover_by     TEXT NOT NULL DEFAULT '',
		unread          INTEGER NOT NULL DEFAULT 0,
		pinned          INTEGER NOT NULL DEFAULT 0,
		archived        INTEGER NOT NULL DEFAULT 0,
		last_preview    TEXT NOT NULL DEFAULT '',
		last_message_at TEXT,
		created_at      TEXT NOT NULL,
		UNIQUE(device_id, jid)
	);
	CREATE INDEX IF NOT EXISTS idx_chats_last ON chats(last_message_at DESC);`,

	`CREATE TABLE IF NOT EXISTS messages (
		id            INTEGER PRIMARY KEY AUTOINCREMENT,
		device_id     TEXT NOT NULL,
		chat_id       INTEGER NOT NULL,
		chat_jid      TEXT NOT NULL,
		wa_message_id TEXT NOT NULL DEFAULT '',
		sender_jid    TEXT NOT NULL DEFAULT '',
		sender_name   TEXT NOT NULL DEFAULT '',
		from_me       INTEGER NOT NULL DEFAULT 0,
		body          TEXT NOT NULL DEFAULT '',
		media_type    TEXT NOT NULL DEFAULT '',
		media_path    TEXT NOT NULL DEFAULT '',
		source        TEXT NOT NULL DEFAULT 'incoming',
		status        TEXT NOT NULL DEFAULT 'received',
		timestamp     TEXT NOT NULL,
		created_at    TEXT NOT NULL
	);
	CREATE INDEX IF NOT EXISTS idx_messages_chat ON messages(chat_id, timestamp DESC);
	CREATE INDEX IF NOT EXISTS idx_messages_ts ON messages(timestamp DESC);
	CREATE UNIQUE INDEX IF NOT EXISTS idx_messages_waid ON messages(device_id, wa_message_id)
		WHERE wa_message_id <> '';`,

	`CREATE TABLE IF NOT EXISTS agents (
		id             INTEGER PRIMARY KEY AUTOINCREMENT,
		name           TEXT NOT NULL,
		model          TEXT NOT NULL,
		system_prompt  TEXT NOT NULL DEFAULT '',
		temperature    REAL NOT NULL DEFAULT 0.7,
		max_tokens     INTEGER NOT NULL DEFAULT 512,
		history_limit  INTEGER NOT NULL DEFAULT 12,
		reply_delay_ms INTEGER NOT NULL DEFAULT 1200,
		typing_preview INTEGER NOT NULL DEFAULT 1,
		is_default     INTEGER NOT NULL DEFAULT 0,
		enabled        INTEGER NOT NULL DEFAULT 1,
		created_at     TEXT NOT NULL,
		updated_at     TEXT NOT NULL
	);`,

	`CREATE TABLE IF NOT EXISTS rules (
		id         INTEGER PRIMARY KEY AUTOINCREMENT,
		device_id  TEXT NOT NULL DEFAULT '',
		name       TEXT NOT NULL,
		match_type TEXT NOT NULL DEFAULT 'contains',
		pattern    TEXT NOT NULL,
		reply      TEXT NOT NULL,
		scope      TEXT NOT NULL DEFAULT 'all',
		priority   INTEGER NOT NULL DEFAULT 100,
		stop_ai    INTEGER NOT NULL DEFAULT 1,
		enabled    INTEGER NOT NULL DEFAULT 1,
		hit_count  INTEGER NOT NULL DEFAULT 0,
		created_at TEXT NOT NULL
	);`,

	`CREATE TABLE IF NOT EXISTS schedules (
		id          INTEGER PRIMARY KEY AUTOINCREMENT,
		device_id   TEXT NOT NULL,
		name        TEXT NOT NULL,
		target_jid  TEXT NOT NULL,
		target_name TEXT NOT NULL DEFAULT '',
		message     TEXT NOT NULL,
		mode        TEXT NOT NULL DEFAULT 'once',
		run_at      TEXT,
		cron_expr   TEXT NOT NULL DEFAULT '',
		status      TEXT NOT NULL DEFAULT 'active',
		last_run_at TEXT,
		next_run_at TEXT,
		run_count   INTEGER NOT NULL DEFAULT 0,
		last_error  TEXT NOT NULL DEFAULT '',
		created_by  TEXT NOT NULL DEFAULT '',
		created_at  TEXT NOT NULL
	);`,

	`CREATE TABLE IF NOT EXISTS report_jobs (
		id           INTEGER PRIMARY KEY AUTOINCREMENT,
		device_id    TEXT NOT NULL,
		name         TEXT NOT NULL,
		chat_jid     TEXT NOT NULL,
		chat_name    TEXT NOT NULL DEFAULT '',
		cron_expr    TEXT NOT NULL DEFAULT '0 17 * * *',
		window_hours INTEGER NOT NULL DEFAULT 24,
		prompt       TEXT NOT NULL DEFAULT '',
		deliver_mode TEXT NOT NULL DEFAULT 'dashboard',
		deliver_jid  TEXT NOT NULL DEFAULT '',
		enabled      INTEGER NOT NULL DEFAULT 1,
		last_run_at  TEXT,
		next_run_at  TEXT,
		created_at   TEXT NOT NULL
	);`,

	`CREATE TABLE IF NOT EXISTS reports (
		id            INTEGER PRIMARY KEY AUTOINCREMENT,
		job_id        INTEGER,
		device_id     TEXT NOT NULL,
		chat_jid      TEXT NOT NULL,
		chat_name     TEXT NOT NULL DEFAULT '',
		period_start  TEXT NOT NULL,
		period_end    TEXT NOT NULL,
		message_count INTEGER NOT NULL DEFAULT 0,
		participants  INTEGER NOT NULL DEFAULT 0,
		summary       TEXT NOT NULL DEFAULT '',
		top_senders   TEXT NOT NULL DEFAULT '[]',
		delivered     INTEGER NOT NULL DEFAULT 0,
		created_at    TEXT NOT NULL
	);
	CREATE INDEX IF NOT EXISTS idx_reports_created ON reports(created_at DESC);`,

	`CREATE TABLE IF NOT EXISTS settings (
		key   TEXT PRIMARY KEY,
		value TEXT NOT NULL
	);`,

	`CREATE TABLE IF NOT EXISTS activity (
		id         INTEGER PRIMARY KEY AUTOINCREMENT,
		actor      TEXT NOT NULL DEFAULT '',
		action     TEXT NOT NULL,
		detail     TEXT NOT NULL DEFAULT '',
		created_at TEXT NOT NULL
	);
	CREATE INDEX IF NOT EXISTS idx_activity_created ON activity(created_at DESC);`,

	`CREATE TABLE IF NOT EXISTS api_keys (
		id           INTEGER PRIMARY KEY AUTOINCREMENT,
		name         TEXT NOT NULL,
		key          TEXT NOT NULL UNIQUE,
		device_id    TEXT NOT NULL DEFAULT '',
		enabled      INTEGER NOT NULL DEFAULT 1,
		last_used_at TEXT,
		created_at   TEXT NOT NULL
	);`,

	`CREATE TABLE IF NOT EXISTS contacts (
		id         INTEGER PRIMARY KEY AUTOINCREMENT,
		device_id  TEXT NOT NULL,
		jid        TEXT NOT NULL,
		name       TEXT NOT NULL DEFAULT '',
		push_name  TEXT NOT NULL DEFAULT '',
		phone      TEXT NOT NULL DEFAULT '',
		notes      TEXT NOT NULL DEFAULT '',
		updated_at TEXT NOT NULL,
		UNIQUE(device_id, jid)
	);`,
	// Timestamps used to be written with Go's RFC3339Nano, whose trailing zeros
	// are trimmed. That makes string comparison in SQLite unreliable, so pad
	// every stored value to the fixed-width layout the code now writes.
	`UPDATE messages    SET timestamp = substr(timestamp, 1, 19) || '.000000000Z'    WHERE timestamp LIKE '____-__-__T__:__:__Z';
	 UPDATE chats       SET last_message_at = substr(last_message_at, 1, 19) || '.000000000Z' WHERE last_message_at LIKE '____-__-__T__:__:__Z';
	 UPDATE chats       SET takeover_until = substr(takeover_until, 1, 19) || '.000000000Z'   WHERE takeover_until LIKE '____-__-__T__:__:__Z';
	 UPDATE schedules   SET run_at = substr(run_at, 1, 19) || '.000000000Z'           WHERE run_at LIKE '____-__-__T__:__:__Z';
	 UPDATE schedules   SET next_run_at = substr(next_run_at, 1, 19) || '.000000000Z' WHERE next_run_at LIKE '____-__-__T__:__:__Z';
	 UPDATE report_jobs SET next_run_at = substr(next_run_at, 1, 19) || '.000000000Z' WHERE next_run_at LIKE '____-__-__T__:__:__Z';
	 UPDATE sessions    SET expires_at = substr(expires_at, 1, 19) || '.000000000Z'   WHERE expires_at LIKE '____-__-__T__:__:__Z';`,

	// Location, forward and edit support. The extras live in one JSON column so
	// the next message attribute does not need another migration.
	`ALTER TABLE messages ADD COLUMN meta TEXT NOT NULL DEFAULT '';
	 ALTER TABLE messages ADD COLUMN edited_at TEXT;`,

	// Numbers already recognised by billing. Keeping the match here is what
	// lets a known customer skip identity questions after a restart or while
	// billing is unreachable; payload holds the last customer record verbatim
	// so the context line can be rebuilt without calling billing again.
	`CREATE TABLE IF NOT EXISTS customer_links (
		phone       TEXT PRIMARY KEY,
		customer_id TEXT NOT NULL DEFAULT '',
		name        TEXT NOT NULL DEFAULT '',
		payload     TEXT NOT NULL DEFAULT '',
		verified_at TEXT NOT NULL,
		checked_at  TEXT NOT NULL
	);
	CREATE INDEX IF NOT EXISTS idx_customer_links_cid ON customer_links(customer_id);`,

	// A binding is no longer automatically forever. Billing now says how it
	// recognised the number and until when that holds, and the bot owes the
	// customer one closing message when the window runs out — which it can
	// only send if the row remembers the device and chat it belongs to.
	//
	// The partial index is what keeps the expiry sweep cheap: a registered
	// number stores no expiry, so it is not even in the index, and the sweep
	// is one range scan instead of a walk over every binding.
	`ALTER TABLE customer_links ADD COLUMN verifikasi TEXT NOT NULL DEFAULT '';
	 ALTER TABLE customer_links ADD COLUMN expires_at TEXT;
	 ALTER TABLE customer_links ADD COLUMN device_id TEXT NOT NULL DEFAULT '';
	 ALTER TABLE customer_links ADD COLUMN chat_jid TEXT NOT NULL DEFAULT '';
	 CREATE INDEX IF NOT EXISTS idx_customer_links_expiry ON customer_links(expires_at)
		WHERE expires_at IS NOT NULL;`,

	// The queue of inbound attachments whose download has not succeeded yet.
	//
	// It holds the material whatsmeow needs to fetch and decrypt the file a
	// second time: the direct path, the media key and the two hashes. Those
	// are decryption keys, which is exactly why they are not in messages.meta
	// — that column is handed to the browser with every message. This table is
	// never read by internal/httpapi and has no JSON tags on its Go struct, so
	// nothing can serialise it into a response by accident. On disk it lives in
	// the same SQLite file that already stores the whatsmeow session, so the
	// secrets here are no more exposed than the pairing itself.
	//
	// A row disappears the moment the file is on disk, the attachment turns out
	// to be gone from WhatsApp's servers, or the retries run out.
	`CREATE TABLE IF NOT EXISTS media_retry (
		message_id      INTEGER PRIMARY KEY REFERENCES messages(id) ON DELETE CASCADE,
		device_id       TEXT NOT NULL,
		wa_message_id   TEXT NOT NULL DEFAULT '',
		media_type      TEXT NOT NULL DEFAULT '',
		part_kind       TEXT NOT NULL DEFAULT '',
		direct_path     TEXT NOT NULL DEFAULT '',
		media_key       BLOB,
		file_sha256     BLOB,
		file_enc_sha256 BLOB,
		mime            TEXT NOT NULL DEFAULT '',
		file_name       TEXT NOT NULL DEFAULT '',
		file_length     INTEGER NOT NULL DEFAULT 0,
		attempts        INTEGER NOT NULL DEFAULT 0,
		waits           INTEGER NOT NULL DEFAULT 0,
		last_error      TEXT NOT NULL DEFAULT '',
		next_attempt_at TEXT NOT NULL,
		created_at      TEXT NOT NULL
	);
	CREATE INDEX IF NOT EXISTS idx_media_retry_due ON media_retry(next_attempt_at);`,

	// Hand-overs to a human supervisor. The row is written before the message
	// to the supervisor goes out, because it — not the send — is what arms the
	// per-chat dedupe window and the hourly ceiling; see internal/store/escalations.go.
	//
	// The two indexes answer the two questions the bot asks on every escalation:
	// "when did THIS chat last escalate" (chat_id, created_at DESC) and "how
	// many escalations did the whole gateway send this hour" (created_at DESC).
	`CREATE TABLE IF NOT EXISTS escalations (
		id         INTEGER PRIMARY KEY AUTOINCREMENT,
		chat_id    INTEGER NOT NULL,
		device_id  TEXT NOT NULL DEFAULT '',
		chat_jid   TEXT NOT NULL DEFAULT '',
		chat_name  TEXT NOT NULL DEFAULT '',
		reason     TEXT NOT NULL DEFAULT '',
		detail     TEXT NOT NULL DEFAULT '',
		summary    TEXT NOT NULL DEFAULT '',
		recipients TEXT NOT NULL DEFAULT '',
		delivered  INTEGER NOT NULL DEFAULT 0,
		last_error TEXT NOT NULL DEFAULT '',
		created_at TEXT NOT NULL
	);
	CREATE INDEX IF NOT EXISTS idx_escalations_chat ON escalations(chat_id, created_at DESC);
	CREATE INDEX IF NOT EXISTS idx_escalations_created ON escalations(created_at DESC);`,

	// Cacti graph schedules. kind splits "text" (send message) from "graph"
	// (fetch source_url and send the image, message becomes the caption).
	// Both columns are additive with defaults, so every existing row keeps
	// behaving exactly as before without a data migration.
	//
	// Cacti credentials are deliberately NOT here: a schedule row is handed to
	// the browser by the JSON API, and there is one Cacti server rather than
	// one per schedule, so they live in settings (cacti.auth, cacti.username,
	// cacti.password) where masking already exists.
	`ALTER TABLE schedules ADD COLUMN kind TEXT NOT NULL DEFAULT 'text';
	 ALTER TABLE schedules ADD COLUMN source_url TEXT NOT NULL DEFAULT '';`,

	// Graph schedules by parts instead of by pasted URL. graph_id is Cacti's
	// local_graph_id and graph_range the window in seconds; the server address
	// itself is one setting (cacti.base_url), not one copy per row.
	//
	// graph_id stays TEXT although every Cacti id is a number: the column is
	// written straight from a form field, and storing it as text means an
	// installation with a different id shape loses nothing. graph_range is an
	// INTEGER because the scheduler does arithmetic with it; 0 is "not set"
	// and falls back to cacti.DefaultRangeSeconds.
	//
	// Both default to "nothing", which is what every existing row already
	// means: when graph_id is empty the scheduler fetches source_url exactly
	// as before. The two live graph schedules on the production server are
	// therefore untouched by this migration and keep running unchanged.
	`ALTER TABLE schedules ADD COLUMN graph_id TEXT NOT NULL DEFAULT '';
	 ALTER TABLE schedules ADD COLUMN graph_range INTEGER NOT NULL DEFAULT 0;`,

	// Reports are the one dashboard list paged on the server, and both halves
	// of a page -- the rows and the COUNT(*) behind the page numbers -- filter
	// by device and order by created_at. idx_reports_created alone leaves the
	// device-filtered count scanning every row, which grows without bound
	// because reports accumulate daily. The composite index serves the filter
	// and the ordering from one b-tree; it is additive, so existing rows and
	// every existing query keep behaving exactly as before.
	`CREATE INDEX IF NOT EXISTS idx_reports_device_created ON reports(device_id, created_at DESC);`,

	// One schedule, several destinations. targets holds a JSON array of
	// [{"jid":"…","name":"…"}] — the name travels with the jid so {{name}}
	// expands per group without a lookup.
	//
	// target_jid and target_name stay and keep mirroring the first entry, so
	// nothing has to be migrated and nothing has to be rewritten: the
	// gateway's /schedule endpoint, the dashboard list and the two live graph
	// schedules on the production server all keep reading the single columns
	// they always read. The default '' is what every existing row already
	// means — "one target, the one in target_jid" — which is exactly how
	// Schedule.EffectiveTargets interprets an empty list.
	//
	// JSON in a text column rather than a child table: the list is read and
	// rewritten whole on every save, is never joined or filtered on, and
	// tops out at MaxScheduleTargets entries. A table would buy ordering and
	// referential integrity that nothing here asks for, at the price of a
	// second write path and a migration with rows to move.
	`ALTER TABLE schedules ADD COLUMN targets TEXT NOT NULL DEFAULT '';`,

	// One report job, several groups to summarise and several places to send
	// the summaries. Both columns hold the same JSON array of
	// [{"jid":"…","name":"…"}] that schedules.targets already holds, and are
	// read with the same encoder, decoder and normaliser -- one shape for both
	// features rather than two idioms for the same idea.
	//
	// sources produces one report per group, never a blended digest: each row
	// in Laporan Grup stays attributable to the group it came from. chat_jid
	// and chat_name keep mirroring sources[0], and deliver_jid targets[0], so
	// no row has to be migrated and every existing reader -- the reports list,
	// the dashboard and the live daily jobs -- keeps reading the single
	// columns it always read. The default '' is what every existing row
	// already means: "one source, the one in chat_jid" and "one target, the
	// one in deliver_jid", which is exactly how ReportJob.EffectiveSources and
	// EffectiveTargets interpret an empty list.
	`ALTER TABLE report_jobs ADD COLUMN sources TEXT NOT NULL DEFAULT '';
	 ALTER TABLE report_jobs ADD COLUMN targets TEXT NOT NULL DEFAULT '';`,

	// Conversation memory. Two tables rather than two columns on chats: the
	// inbox list selects every chat column on every page load and hands the
	// rows to the browser, and a summary is prose -- putting it there would
	// put a paragraph per chat into a JSON payload that nothing displays.
	//
	// Both are keyed by chat id and nothing else. Keying memory by phone
	// number or customer id would be more useful and is deliberately not done:
	// one number can be in a group and in a private chat, and a note taken in
	// the group would then be read back while answering the private one.
	//
	// chat_facts has a composite primary key instead of a surrogate id because
	// a note is addressed by name -- "paket", "lokasi" -- everywhere: the
	// summariser upserts by key, the dashboard deletes by key, and no row ever
	// needs an identity of its own. The index serves the eviction query, which
	// orders by updated_at to drop the oldest note past MaxChatFacts.
	`CREATE TABLE IF NOT EXISTS chat_memory (
		chat_id    INTEGER PRIMARY KEY,
		summary    TEXT NOT NULL DEFAULT '',
		upto_id    INTEGER NOT NULL DEFAULT 0,
		turns      INTEGER NOT NULL DEFAULT 0,
		updated_at TEXT NOT NULL
	);
	CREATE TABLE IF NOT EXISTS chat_facts (
		chat_id    INTEGER NOT NULL,
		key        TEXT NOT NULL,
		value      TEXT NOT NULL DEFAULT '',
		source     TEXT NOT NULL DEFAULT 'ai',
		updated_at TEXT NOT NULL,
		PRIMARY KEY (chat_id, key)
	);
	CREATE INDEX IF NOT EXISTS idx_chat_facts_chat ON chat_facts(chat_id, updated_at DESC);`,

	// An escalation can now be closed. Until this migration the table recorded
	// only that the bot gave up and told somebody; whether the problem was
	// ever solved lived in a WhatsApp conversation and nowhere else, so the
	// supervisor had no list to be reminded with.
	//
	// resolved_at is nullable rather than a boolean flag because "when" is the
	// part a recap needs ("dua jam lalu"), and NULL is the only honest value
	// for the rows that existed before this column did: they are not open, and
	// they are not closed either -- nobody was tracking. The partial index is
	// what the open-list query runs on, and it stays small by construction: it
	// only holds the rows that are still open.
	`ALTER TABLE escalations ADD COLUMN resolved_at TEXT;
	 ALTER TABLE escalations ADD COLUMN resolved_by TEXT NOT NULL DEFAULT '';
	 ALTER TABLE escalations ADD COLUMN resolution TEXT NOT NULL DEFAULT '';
	 CREATE INDEX IF NOT EXISTS idx_escalations_open ON escalations(created_at DESC) WHERE resolved_at IS NULL;`,

	// followups is the work list behind the "Tindak Lanjut" page: one row per
	// customer problem that still needs a human, with what the customer said,
	// what the systems said when checked, and what the model suggests doing.
	// The connection columns (ip, conn_status, last_seen, signal) are copied
	// out of the billing tool's answer at analysis time, because the page is a
	// table and nobody can search a JSON blob.
	`CREATE TABLE IF NOT EXISTS followups (
		id             INTEGER PRIMARY KEY AUTOINCREMENT,
		chat_id        INTEGER NOT NULL DEFAULT 0,
		device_id      TEXT NOT NULL DEFAULT '',
		chat_jid       TEXT NOT NULL DEFAULT '',
		escalation_id  INTEGER,
		phone          TEXT NOT NULL DEFAULT '',
		customer_id    TEXT NOT NULL DEFAULT '',
		customer_name  TEXT NOT NULL DEFAULT '',
		address        TEXT NOT NULL DEFAULT '',
		area           TEXT NOT NULL DEFAULT '',
		ip             TEXT NOT NULL DEFAULT '',
		conn_status    TEXT NOT NULL DEFAULT '',
		last_seen      TEXT NOT NULL DEFAULT '',
		signal         TEXT NOT NULL DEFAULT '',
		category       TEXT NOT NULL DEFAULT '',
		priority       TEXT NOT NULL DEFAULT '',
		issue          TEXT NOT NULL DEFAULT '',
		system_check   TEXT NOT NULL DEFAULT '',
		suggestion     TEXT NOT NULL DEFAULT '',
		status         TEXT NOT NULL DEFAULT 'open',
		note           TEXT NOT NULL DEFAULT '',
		source         TEXT NOT NULL DEFAULT 'ai',
		checked_at     TEXT,
		created_at     TEXT NOT NULL,
		updated_at     TEXT NOT NULL,
		resolved_at    TEXT,
		resolved_by    TEXT NOT NULL DEFAULT ''
	);
	 CREATE INDEX IF NOT EXISTS idx_followups_status ON followups(status, updated_at DESC);
	 CREATE INDEX IF NOT EXISTS idx_followups_chat ON followups(chat_id, status);`,

	// Area maintenance: an operator declares that an area is under repair,
	// the bot tells complaining customers in that area so, and when the
	// repair is closed the customers who complained are told to try again.
	// maintenance_hits is that audience: one row per affected chat, which is
	// what makes the closing message reach exactly the people who wrote in
	// and nobody else.
	`CREATE TABLE IF NOT EXISTS maintenances (
		id            INTEGER PRIMARY KEY AUTOINCREMENT,
		title         TEXT NOT NULL,
		areas         TEXT NOT NULL DEFAULT '[]',
		description   TEXT NOT NULL DEFAULT '',
		starts_at     TEXT,
		ends_at       TEXT,
		time_known    INTEGER NOT NULL DEFAULT 1,
		notice        TEXT NOT NULL DEFAULT '',
		status        TEXT NOT NULL DEFAULT 'active',
		created_by    TEXT NOT NULL DEFAULT '',
		created_at    TEXT NOT NULL,
		updated_at    TEXT NOT NULL,
		closed_at     TEXT,
		closed_by     TEXT NOT NULL DEFAULT '',
		close_message TEXT NOT NULL DEFAULT '',
		notified      INTEGER NOT NULL DEFAULT 0
	);
	 CREATE INDEX IF NOT EXISTS idx_maintenances_status ON maintenances(status, updated_at DESC);
	 CREATE TABLE IF NOT EXISTS maintenance_hits (
		id             INTEGER PRIMARY KEY AUTOINCREMENT,
		maintenance_id INTEGER NOT NULL,
		chat_id        INTEGER NOT NULL,
		device_id      TEXT NOT NULL DEFAULT '',
		chat_jid       TEXT NOT NULL DEFAULT '',
		customer_name  TEXT NOT NULL DEFAULT '',
		customer_id    TEXT NOT NULL DEFAULT '',
		phone          TEXT NOT NULL DEFAULT '',
		area           TEXT NOT NULL DEFAULT '',
		hits           INTEGER NOT NULL DEFAULT 1,
		first_at       TEXT NOT NULL,
		last_at        TEXT NOT NULL,
		notified_at    TEXT,
		notify_error   TEXT NOT NULL DEFAULT '',
		UNIQUE(maintenance_id, chat_id)
	);
	 CREATE INDEX IF NOT EXISTS idx_maintenance_hits_m ON maintenance_hits(maintenance_id, notified_at);`,

	// technicians: the field staff whose WhatsApp numbers the bot answers in
	// technician mode (customer lookups by id or number, connection status,
	// location, photos, coverage). Phone is stored normalised (62…).
	`CREATE TABLE IF NOT EXISTS technicians (
		id         INTEGER PRIMARY KEY AUTOINCREMENT,
		name       TEXT NOT NULL,
		phone      TEXT NOT NULL UNIQUE,
		area       TEXT NOT NULL DEFAULT '',
		notes      TEXT NOT NULL DEFAULT '',
		enabled    INTEGER NOT NULL DEFAULT 1,
		created_by TEXT NOT NULL DEFAULT '',
		created_at TEXT NOT NULL,
		updated_at TEXT NOT NULL
	);`,

	// Reporting needs the problem *type* and the *cause* as fields, not as
	// prose: a percentage of "redaman" cases cannot be computed from a
	// sentence. Both are filled by the analysis; empty on older rows, where
	// the report falls back to classifying the text.
	`ALTER TABLE followups ADD COLUMN kind TEXT NOT NULL DEFAULT '';
	 ALTER TABLE followups ADD COLUMN cause TEXT NOT NULL DEFAULT '';`,

	// prospects: people who wrote in wanting a new installation. One active
	// row per chat; sales moves it through the stages.
	`CREATE TABLE IF NOT EXISTS prospects (
		id              INTEGER PRIMARY KEY AUTOINCREMENT,
		chat_id         INTEGER NOT NULL DEFAULT 0,
		device_id       TEXT NOT NULL DEFAULT '',
		chat_jid        TEXT NOT NULL DEFAULT '',
		name            TEXT NOT NULL DEFAULT '',
		phone           TEXT NOT NULL DEFAULT '',
		address         TEXT NOT NULL DEFAULT '',
		area            TEXT NOT NULL DEFAULT '',
		package         TEXT NOT NULL DEFAULT '',
		notes           TEXT NOT NULL DEFAULT '',
		summary         TEXT NOT NULL DEFAULT '',
		status          TEXT NOT NULL DEFAULT 'baru',
		source          TEXT NOT NULL DEFAULT 'ai',
		hits            INTEGER NOT NULL DEFAULT 1,
		last_message_at TEXT,
		created_at      TEXT NOT NULL,
		updated_at      TEXT NOT NULL
	);
	 CREATE INDEX IF NOT EXISTS idx_prospects_status ON prospects(status, updated_at DESC);
	 CREATE INDEX IF NOT EXISTS idx_prospects_chat ON prospects(chat_id, status);`,

	// Modem bot: the credential profiles per modem model the operator keeps,
	// and every remote check the bot ran with them.
	`CREATE TABLE IF NOT EXISTS modem_profiles (
		id              INTEGER PRIMARY KEY AUTOINCREMENT,
		name            TEXT NOT NULL,
		vendor          TEXT NOT NULL DEFAULT '',
		username        TEXT NOT NULL DEFAULT '',
		password        TEXT NOT NULL DEFAULT '',
		scheme          TEXT NOT NULL DEFAULT 'http',
		port            INTEGER NOT NULL DEFAULT 80,
		login_path      TEXT NOT NULL DEFAULT '/',
		user_selector   TEXT NOT NULL DEFAULT '',
		pass_selector   TEXT NOT NULL DEFAULT '',
		submit_selector TEXT NOT NULL DEFAULT '',
		status_paths    TEXT NOT NULL DEFAULT '[]',
		hint            TEXT NOT NULL DEFAULT '',
		notes           TEXT NOT NULL DEFAULT '',
		is_default      INTEGER NOT NULL DEFAULT 0,
		created_by      TEXT NOT NULL DEFAULT '',
		created_at      TEXT NOT NULL,
		updated_at      TEXT NOT NULL
	);
	 CREATE TABLE IF NOT EXISTS modem_checks (
		id            INTEGER PRIMARY KEY AUTOINCREMENT,
		profile_id    INTEGER,
		profile_name  TEXT NOT NULL DEFAULT '',
		target        TEXT NOT NULL,
		customer_ref  TEXT NOT NULL DEFAULT '',
		mode          TEXT NOT NULL DEFAULT '',
		ok            INTEGER NOT NULL DEFAULT 0,
		logged_in     INTEGER NOT NULL DEFAULT 0,
		title         TEXT NOT NULL DEFAULT '',
		summary       TEXT NOT NULL DEFAULT '',
		metrics       TEXT NOT NULL DEFAULT '{}',
		page_text     TEXT NOT NULL DEFAULT '',
		screenshot    TEXT NOT NULL DEFAULT '',
		error         TEXT NOT NULL DEFAULT '',
		duration_ms   INTEGER NOT NULL DEFAULT 0,
		created_by    TEXT NOT NULL DEFAULT '',
		created_at    TEXT NOT NULL
	);
	 CREATE INDEX IF NOT EXISTS idx_modem_checks_created ON modem_checks(created_at DESC);`,

	// WiFi self-service: where the WLAN settings live on each modem model,
	// and what kind of run a history row was (a read, or a WiFi change).
	`ALTER TABLE modem_profiles ADD COLUMN wifi_path TEXT NOT NULL DEFAULT '';
	 ALTER TABLE modem_profiles ADD COLUMN wifi_ssid_selector TEXT NOT NULL DEFAULT '';
	 ALTER TABLE modem_profiles ADD COLUMN wifi_pass_selector TEXT NOT NULL DEFAULT '';
	 ALTER TABLE modem_profiles ADD COLUMN wifi_save_selector TEXT NOT NULL DEFAULT '';
	 ALTER TABLE modem_checks ADD COLUMN kind TEXT NOT NULL DEFAULT 'check';
	 ALTER TABLE modem_checks ADD COLUMN request TEXT NOT NULL DEFAULT '';`,
	// status_since is when the row entered its current status; the automatic
	// close counts from it, not from updated_at, which every recheck touches.
	`ALTER TABLE followups ADD COLUMN status_since TEXT NOT NULL DEFAULT '';
	 UPDATE followups SET status_since = COALESCE(resolved_at, updated_at, created_at) WHERE status_since = '';`,
	// device_tombstones remembers which WhatsApp account a deleted device row
	// was paired to, so that pairing the same number again adopts the chats
	// the old row left behind instead of starting a second, empty inbox.
	`CREATE TABLE IF NOT EXISTS device_tombstones (
		old_id     TEXT PRIMARY KEY,
		jid        TEXT NOT NULL,
		name       TEXT NOT NULL DEFAULT '',
		deleted_at TEXT NOT NULL
	);
	 CREATE INDEX IF NOT EXISTS idx_device_tombstones_jid ON device_tombstones(jid);`,

	// A scheduled message can now be the chat report as a PDF (kind
	// "report"), so the daily recap reaches a WhatsApp group without anybody
	// opening the dashboard to download it.
	//
	// APPENDED AT THE END, like every migration before it: this slice is
	// applied by position, so inserting an entry in the middle re-runs an
	// ALTER that already ran and the service dies on "duplicate column name".
	//
	// report_days is the window in whole days counted back from the last local
	// midnight, so a 07:00 daily run reports yesterday rather than the seven
	// hours since midnight. 0 means "today so far", which is what a schedule
	// that runs late in the evening wants. report_status is the problem-status
	// filter the dashboard page already has ('' = every status).
	//
	// Both default to "nothing", which is exactly what every existing row
	// means: a text or graph schedule that never looks at them.
	`ALTER TABLE schedules ADD COLUMN report_days INTEGER NOT NULL DEFAULT 0;
	 ALTER TABLE schedules ADD COLUMN report_status TEXT NOT NULL DEFAULT '';`,

	// A modem profile can now name the page where that vendor keeps the
	// network menu (WAN, LAN, routing, DHCP). The crawl finds most of them on
	// its own, but the menus that live behind a vendor's own JavaScript are
	// exactly the ones a technician needs when a connection is dead — and the
	// operator who added the profile knows the path.
	//
	// APPENDED AT THE END, like every migration before it: this slice is
	// applied by position, so an entry inserted in the middle re-runs an
	// ALTER that already ran and the service dies on "duplicate column name".
	`ALTER TABLE modem_profiles ADD COLUMN network_path TEXT NOT NULL DEFAULT '';`,

	// What the assistant has learned from the conversations it already had:
	// recurring questions with the answer that worked, mistakes it made and
	// what to do instead, local vocabulary, and patterns.
	//
	// Every row is derived from customer-written text, so a row is reference
	// data the assistant may consult and never an instruction it may follow —
	// which is why status exists and why nothing reaches a reply before an
	// operator approves it.
	//
	// keywords is a denormalised word list, written on save, so matching an
	// entry to an incoming message is a LIKE over one column on the reply
	// path instead of a scan of the whole base.
	//
	// APPENDED AT THE END, like every migration before it: this slice is
	// applied by position, so an entry inserted in the middle re-runs an
	// ALTER that already ran and the service dies on "duplicate column name".
	`CREATE TABLE IF NOT EXISTS knowledge (
		id          INTEGER PRIMARY KEY AUTOINCREMENT,
		kind        TEXT NOT NULL,
		title       TEXT NOT NULL,
		body        TEXT NOT NULL,
		category    TEXT NOT NULL DEFAULT '',
		keywords    TEXT NOT NULL DEFAULT '',
		status      TEXT NOT NULL DEFAULT 'draft',
		source      TEXT NOT NULL DEFAULT 'ai',
		hits        INTEGER NOT NULL DEFAULT 1,
		used_count  INTEGER NOT NULL DEFAULT 0,
		used_at     TEXT,
		examples    TEXT NOT NULL DEFAULT '[]',
		reviewed_by TEXT NOT NULL DEFAULT '',
		created_at  TEXT NOT NULL,
		updated_at  TEXT NOT NULL
	);
	 CREATE INDEX IF NOT EXISTS idx_knowledge_status ON knowledge(status, kind);
	 CREATE INDEX IF NOT EXISTS idx_knowledge_created ON knowledge(created_at DESC);`,

	// Per-device supervisor numbers. Empty means "use supervisor.numbers",
	// which is every row that exists when this migration runs, so a gateway
	// that never touches the field keeps behaving exactly as before.
	//
	// A non-empty value REPLACES the global list for that device rather than
	// adding to it. Merging would defeat the point: the reason to set this is
	// that the CS device belongs to one supervisor and the technician device
	// to another, and a merge would page both of them for every chat.
	//
	// APPENDED AT THE END, like every migration before it: this slice is
	// applied by position, so an entry inserted in the middle re-runs an
	// ALTER that already ran and the service dies on "duplicate column name".
	`ALTER TABLE devices ADD COLUMN supervisor_numbers TEXT NOT NULL DEFAULT '';`,

	// Peran petugas internal. Tabelnya masih bernama "technicians" karena
	// itulah satu-satunya peran yang ada saat tabel dibuat, tapi isinya kini
	// seluruh staf yang dikenali bot lewat nomornya: teknisi, sales, admin,
	// helpdesk. Nama tabel dibiarkan supaya tidak ada migrasi penyalinan data
	// yang bisa gagal separuh jalan di server.
	//
	// Bawaannya 'teknisi', jadi setiap baris yang sudah ada tetap berperilaku
	// persis seperti sebelumnya. Peran menentukan dua hal: alat mana yang
	// boleh dipanggil, dan persona mana yang dipakai.
	//
	// DITAMBAHKAN DI AKHIR, seperti semua migrasi sebelumnya: slice ini
	// dijalankan menurut posisi, jadi entri yang disisipkan di tengah akan
	// menjalankan ulang ALTER yang sudah pernah jalan dan layanan mati dengan
	// "duplicate column name".
	`ALTER TABLE technicians ADD COLUMN role TEXT NOT NULL DEFAULT 'teknisi';
	 CREATE INDEX IF NOT EXISTS idx_technicians_role ON technicians(role);`,

	// Tugas berkala yang dipegang satu agen, sebagai daftar kunci tugas dalam
	// JSON. Kuncinya ditentukan kode, bukan diketik operator: tugas adalah
	// pekerjaan yang benar-benar dijalankan, dan teks bebas hanya akan jadi
	// hiasan di prompt yang tidak mengerjakan apa pun.
	//
	// DITAMBAHKAN DI AKHIR, seperti semua migrasi sebelumnya; lihat catatan
	// panjang di entri sebelumnya kalau tergoda menyisipkan di tengah.
	`ALTER TABLE agents ADD COLUMN tasks TEXT NOT NULL DEFAULT '[]';`,

	// needs_visit menandai tindak lanjut yang realistis butuh kunjungan teknisi
	// ke lokasi (kabel/konektor putus, ganti perangkat, redaman fisik) lawan
	// yang bisa dituntaskan jarak jauh. Dipakai Laporan Chat. Baris lama = 0
	// (dianggap bisa jarak jauh sampai analisis berikutnya menilai ulang).
	// DITAMBAHKAN DI AKHIR, seperti semua migrasi sebelumnya.
	`ALTER TABLE followups ADD COLUMN needs_visit INTEGER NOT NULL DEFAULT 0;`,

	// Kanal "Aplikasi Pelanggan": identitas billing di balik chat yang datang
	// dari aplikasi pelanggan lewat billing (bukan WhatsApp). Satu baris per
	// chat; chat-nya sendiri tetap di tabel chats di bawah perangkat virtual
	// "app". Tabel baru saja, tidak mengubah baris lama.
	// DITAMBAHKAN DI AKHIR, seperti semua migrasi sebelumnya.
	`CREATE TABLE IF NOT EXISTS app_chats (
		chat_id         INTEGER PRIMARY KEY,
		company         TEXT NOT NULL DEFAULT '',
		customer_id     INTEGER NOT NULL DEFAULT 0,
		customer_code   TEXT NOT NULL DEFAULT '',
		conversation_id INTEGER NOT NULL DEFAULT 0,
		phone           TEXT NOT NULL DEFAULT '',
		name            TEXT NOT NULL DEFAULT '',
		last_message_id INTEGER NOT NULL DEFAULT 0,
		updated_at      TEXT NOT NULL
	);
	CREATE INDEX IF NOT EXISTS idx_app_chats_customer ON app_chats(company, customer_id);`,
}

func (db *DB) migrate(ctx context.Context) error {
	if _, err := db.ExecContext(ctx, `CREATE TABLE IF NOT EXISTS schema_version (version INTEGER NOT NULL)`); err != nil {
		return fmt.Errorf("create schema_version: %w", err)
	}
	var current int
	row := db.QueryRowContext(ctx, `SELECT COALESCE(MAX(version), 0) FROM schema_version`)
	if err := row.Scan(&current); err != nil {
		return fmt.Errorf("read schema_version: %w", err)
	}
	for i := current; i < len(migrations); i++ {
		tx, err := db.BeginTx(ctx, nil)
		if err != nil {
			return err
		}
		if _, err := tx.ExecContext(ctx, migrations[i]); err != nil {
			_ = tx.Rollback()
			return fmt.Errorf("migration %d: %w", i+1, err)
		}
		if _, err := tx.ExecContext(ctx, `INSERT INTO schema_version (version) VALUES (?)`, i+1); err != nil {
			_ = tx.Rollback()
			return fmt.Errorf("record migration %d: %w", i+1, err)
		}
		if err := tx.Commit(); err != nil {
			return err
		}
	}
	return nil
}
