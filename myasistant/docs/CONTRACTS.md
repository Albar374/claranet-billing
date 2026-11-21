# MyAsistant — internal package contracts (BINDING)

Module: `github.com/ragil/myasistant`. Go 1.26. Everything below is already decided.
Implement exactly these signatures. Do not rename, do not "improve" them, do not
add a package that is not yours. If you need a helper, keep it unexported inside
your own package.

Deps already in go.mod: whatsmeow, modernc.org/sqlite, chi/v5, gorilla/websocket,
robfig/cron/v3, skip2/go-qrcode, golang.org/x/crypto, google/uuid.

Logging: `*slog.Logger` everywhere.

---

## internal/config (DONE — read the file)

`config.Config` fields: AppName, Env, Listen, BaseURL, DataDir, DatabaseDSN,
SessionKey, APIKey, AdminUsername, AdminPassword, AIBaseURL, AIAPIKey, AIModel,
Timezone, LogLevel. Methods: `MediaDir() string`, `IsProduction() bool`.
`config.Load() (*Config, error)`.

## internal/realtime (DONE — read the file)

`realtime.NewHub(log *slog.Logger) *Hub`,
`(*Hub).Broadcast(evType string, payload any)`, `(*Hub).ServeWS(w, r)`,
`(*Hub).Count() int`.
Event type constants: `EventMessage, EventChat, EventDevice, EventQR,
EventReport, EventSchedule, EventNotice, EventTyping`.

## internal/store (models.go, db.go, migrations.go, users.go, devices.go,
## chats.go, messages.go, agents.go, rules.go are DONE — read them)

Types: `User, Session, Device, Chat, Message, Agent, Rule, Schedule, ReportJob,
Report, Activity, APIKey` (see models.go).
Constants: `RoleAdmin/RoleOperator/RoleViewer`, `AIModeAuto/AIModeManual/AIModeOff`,
`SourceIncoming/SourceManual/SourceAI/SourceScheduled/SourceRule/SourceAPI/SourceSystem`,
`DeviceDisconnected/DeviceConnecting/DeviceQR/DeviceConnected/DeviceLoggedOut`.
Errors: `store.ErrNotFound`, `store.ErrDuplicate`.
Helpers available inside package store: `now() string`, `nullTime(*time.Time) any`,
`scanTime(sql.NullString) *time.Time`, `scanTimeValue(sql.NullString) time.Time`,
`boolInt(bool) int`, `NewToken(n int) string`, `(*DB).Location() *time.Location`.

Already implemented (callable from other packages):

    Open(dsn string, loc *time.Location) (*DB, error)
    (*DB).CreateUser(ctx, *User, plainPassword string) error
    (*DB).UpdateUser(ctx, *User, newPassword string) error
    (*DB).DeleteUser(ctx, id int64) error
    (*DB).UserByUsername(ctx, username string) (*User, error)
    (*DB).UserByID(ctx, id int64) (*User, error)
    (*DB).ListUsers(ctx) ([]*User, error)
    (*DB).CountUsers(ctx) (int, error)
    (*DB).TouchLogin(ctx, id int64) error
    (*DB).CreateSession(ctx, userID int64, ttl time.Duration, ua, ip string) (*Session, error)
    (*DB).UserBySession(ctx, sessionID string) (*User, error)
    (*DB).DeleteSession(ctx, id string) error
    (*DB).PurgeExpiredSessions(ctx) error
    store.HashPassword(plain string) (string, error)
    store.CheckPassword(hash, plain string) bool

    (*DB).CreateDevice(ctx, *Device) error
    (*DB).UpdateDevice(ctx, *Device) error
    (*DB).SetDeviceStatus(ctx, id, status, jid, pushName string) error
    (*DB).ClearDeviceJID(ctx, id string) error
    (*DB).DeviceByID(ctx, id string) (*Device, error)
    (*DB).DeviceByJID(ctx, jid string) (*Device, error)
    (*DB).ListDevices(ctx) ([]*Device, error)
    (*DB).DeleteDevice(ctx, id string) error
    (*DB).MarkAllDevicesOffline(ctx) error

    (*DB).EnsureChat(ctx, deviceID, jid, name string, isGroup bool) (*Chat, error)
    (*DB).ChatByJID(ctx, deviceID, jid string) (*Chat, error)
    (*DB).ChatByID(ctx, id int64) (*Chat, error)
    (*DB).ListChats(ctx, ChatFilter) ([]*Chat, error)   // ChatFilter{DeviceID, Kind, Search, Archived, Limit, Offset}
    (*DB).SetChatAIMode(ctx, chatID int64, mode, by string, until *time.Time) error
    (*DB).SetChatFlags(ctx, chatID int64, pinned, archived bool) error
    (*DB).MarkChatRead(ctx, chatID int64) error
    (*DB).ExpireTakeovers(ctx) ([]*Chat, error)

    (*DB).SaveMessage(ctx, *Message) error            // returns store.ErrDuplicate on repeat wa id
    (*DB).ListMessages(ctx, chatID int64, limit int, beforeID int64) ([]*Message, error) // oldest-first
    (*DB).MessagesInWindow(ctx, deviceID, chatJID string, from, to time.Time) ([]*Message, error)
    (*DB).RecentContext(ctx, chatID int64, limit int) ([]*Message, error)
    (*DB).UpdateMessageStatus(ctx, deviceID, waID, status string) error
    (*DB).SearchMessages(ctx, q string, limit int) ([]*Message, error)

    (*DB).CreateAgent/UpdateAgent(ctx, *Agent) error
    (*DB).DeleteAgent(ctx, id int64) error
    (*DB).AgentByID(ctx, id int64) (*Agent, error)
    (*DB).DefaultAgent(ctx) (*Agent, error)
    (*DB).ListAgents(ctx) ([]*Agent, error)

    (*DB).CreateRule/UpdateRule(ctx, *Rule) error
    (*DB).DeleteRule(ctx, id int64) error
    (*DB).RuleByID(ctx, id int64) (*Rule, error)
    (*DB).ListRules(ctx, deviceID string) ([]*Rule, error)  // device-specific + global, by priority
    (*DB).BumpRuleHit(ctx, id int64) error

TO BE WRITTEN by the store agent (other agents may call these already):

    // schedules.go
    (*DB).CreateSchedule(ctx, *Schedule) error
    (*DB).UpdateSchedule(ctx, *Schedule) error
    (*DB).DeleteSchedule(ctx, id int64) error
    (*DB).ScheduleByID(ctx, id int64) (*Schedule, error)
    (*DB).ListSchedules(ctx, deviceID, status string) ([]*Schedule, error)
    (*DB).DueSchedules(ctx, at time.Time) ([]*Schedule, error)
    (*DB).MarkScheduleRun(ctx, id int64, ranAt time.Time, next *time.Time, status, errMsg string) error

    // reports.go
    (*DB).CreateReportJob(ctx, *ReportJob) error
    (*DB).UpdateReportJob(ctx, *ReportJob) error
    (*DB).DeleteReportJob(ctx, id int64) error
    (*DB).ReportJobByID(ctx, id int64) (*ReportJob, error)
    (*DB).ListReportJobs(ctx, deviceID string) ([]*ReportJob, error)
    (*DB).DueReportJobs(ctx, at time.Time) ([]*ReportJob, error)
    (*DB).MarkReportJobRun(ctx, id int64, ranAt time.Time, next *time.Time) error
    (*DB).SaveReport(ctx, *Report) error
    (*DB).ReportByID(ctx, id int64) (*Report, error)
    (*DB).ListReports(ctx, deviceID string, limit, offset int) ([]*Report, error)
    (*DB).DeleteReport(ctx, id int64) error

    // settings.go  (settings, api keys, activity log, contacts)
    (*DB).GetSetting(ctx, key, def string) string
    (*DB).SetSetting(ctx, key, value string) error
    (*DB).AllSettings(ctx) (map[string]string, error)
    (*DB).CreateAPIKey(ctx, *APIKey) error
    (*DB).ListAPIKeys(ctx) ([]*APIKey, error)
    (*DB).APIKeyByValue(ctx, key string) (*APIKey, error)
    (*DB).DeleteAPIKey(ctx, id int64) error
    (*DB).TouchAPIKey(ctx, id int64) error
    (*DB).Log(ctx, actor, action, detail string)            // never returns an error; swallow+ignore
    (*DB).ListActivity(ctx, limit int) ([]*Activity, error)
    (*DB).UpsertContact(ctx, deviceID, jid, name, pushName, phone string) error
    (*DB).ListContacts(ctx, deviceID, search string, limit int) ([]map[string]any, error)

    // stats.go
    type Stats struct {
        Devices, DevicesOnline            int
        Chats, Groups, PrivateChats       int
        MessagesToday, MessagesTotal      int
        IncomingToday, OutgoingToday      int
        AIRepliesToday, ManualRepliesToday int
        UnreadChats, ActiveSchedules, Reports int
    }
    (*DB).Stats(ctx) (*Stats, error)
    (*DB).MessagesPerHour(ctx, hours int) ([]map[string]any, error)   // [{"label":"09:00","in":3,"out":5}, …] oldest→newest
    (*DB).MessagesPerDay(ctx, days int) ([]map[string]any, error)     // [{"label":"2026-10-20","in":12,"out":9}, …]
    (*DB).TopChats(ctx, limit int) ([]map[string]any, error)          // [{"name":…,"jid":…,"is_group":bool,"count":n}]

Settings keys in use (string values): `ai.base_url`, `ai.api_key`, `ai.model`,
`ai.system_prompt`, `ai.temperature`, `ai.max_tokens`, `ai.history_limit`,
`ai.enabled`, `ai.vision` (default "true"; "false" stops any picture from being
sent to the model), `bot.takeover_minutes`, `bot.reply_delay_ms`, `bot.group_trigger`
(a mention keyword; empty = reply to everything), `bot.ignore_from_me`,
`app.brand`, `app.timezone`.

---

## internal/ai  (agent: ai+bot)

OpenAI-compatible client for 9Router (`https://api.9router.com/v1` by default;
the base URL, key and model are configurable at runtime from the settings page).

    package ai

    type Message struct {
        Role    string `json:"role"`              // system | user | assistant | tool
        Content string `json:"content"`
        Images  []Image `json:"-"`                // multi-modal half of the turn
    }

    type Image struct {
        MIME string
        Data []byte                               // the encoded file, never base64
    }

    func TextMessage(role, text string) Message
    func (m Message) WithImages(imgs ...Image) Message   // returns a copy
    func (m Message) HasImages() bool
    func StripImages(msgs []Message) ([]Message, int)    // copy without pictures + count
    func (i Image) DataURL() string                      // data:image/jpeg;base64,…
    func (i Image) PayloadBytes() int                    // base64 cost, for logs
    func EncodeImage(raw []byte) (Image, error)          // decode, shrink, re-encode as JPEG

Wire format of a Message: a turn with no pictures serialises exactly as before,
`"content":"<text>"`, because every call site and the tool loop depend on it. A
turn with pictures serialises OpenAI's multi-part array instead:

    {"role":"user","content":[
      {"type":"text","text":"ini modem saya"},
      {"type":"image_url","image_url":{"url":"data:image/jpeg;base64,…"}}]}

An empty caption produces no text part. `EncodeImage` decodes JPEG, PNG and GIF
(standard library only — WebP and HEIC are not decodable and are skipped),
area-averages the picture down to a long edge of `MaxImageEdge` (1024 px) and
re-encodes it as JPEG, dropping quality and then size until the base64 payload
fits `MaxImagePayload` (1 MiB). It errors — and the caller skips the picture —
for anything it cannot decode, for an image over 50 MP, and for one that stays
too big at the smallest size. Nothing ever sends a picture raw.

    type ChatRequest struct {
        Model       string
        Messages    []Message
        Temperature float64
        MaxTokens   int
    }

    type ChatResponse struct {
        Content          string
        Model            string
        PromptTokens     int
        CompletionTokens int
        TotalTokens      int
        Latency          time.Duration
    }

    type ModelInfo struct {
        ID      string `json:"id"`
        Name    string `json:"name"`
        Context int    `json:"context_length"`
    }

    type Client struct { /* mutex-protected config + *http.Client */ }

    func New(baseURL, apiKey, model string, log *slog.Logger) *Client
    func (c *Client) Configure(baseURL, apiKey, model string)   // hot reload, thread-safe
    func (c *Client) Config() (baseURL, apiKey, model string)
    func (c *Client) Ready() bool                               // api key present
    func (c *Client) Chat(ctx context.Context, req ChatRequest) (*ChatResponse, error)
    func (c *Client) Complete(ctx context.Context, system, user string) (string, error)
    func (c *Client) Models(ctx context.Context) ([]ModelInfo, error)   // GET {base}/models
    func (c *Client) Ping(ctx context.Context) error

Details: POST `{base}/chat/completions`, header `Authorization: Bearer <key>`,
`Content-Type: application/json`, plus `HTTP-Referer` and `X-Title: MyAsistant`
(9Router follows the OpenRouter convention). Non-streaming. 60s timeout, two
retries with backoff on 429/5xx/network errors. Surface API error bodies in the
returned error. Trim trailing whitespace from the reply content. If the model
field of ChatRequest is empty, fall back to the configured default.

## internal/bot  (agent: ai+bot)

The reply pipeline: keyword rules first, then the AI, honouring per-chat
takeover.

    package bot

    type Sender interface {
        SendText(ctx context.Context, deviceID, toJID, text, source string) (*store.Message, error)
        SendTyping(ctx context.Context, deviceID, toJID string, typing bool) error
    }

    type Engine struct { … }

    func New(db *store.DB, aiClient *ai.Client, sender Sender, hub *realtime.Hub, log *slog.Logger) *Engine

    // SetMediaDir points the engine at the directory wa stores attachments in
    // (cfg.MediaDir(), the same value wa.Options.MediaDir gets). Without it the
    // engine cannot read a picture and vision stays off.
    func (e *Engine) SetMediaDir(dir string)

    // HandleIncoming is called by internal/wa for every inbound message that is
    // not from us. It must never block the caller for long: run the slow part in
    // its own goroutine (the caller already does `go`, so just be safe with ctx).
    func (e *Engine) HandleIncoming(ctx context.Context, dev *store.Device, chat *store.Chat, msg *store.Message)

    // Suggest drafts a reply the operator can edit before sending.
    func (e *Engine) Suggest(ctx context.Context, chat *store.Chat, hint string) (string, error)

    // Summarize condenses a conversation window into a report body.
    func (e *Engine) Summarize(ctx context.Context, chatName string, msgs []*store.Message, extraPrompt string) (string, error)

    // Takeover flips a chat to manual for the configured window.
    func (e *Engine) Takeover(ctx context.Context, chat *store.Chat, by string) error
    // Release hands the chat back to the AI.
    func (e *Engine) Release(ctx context.Context, chat *store.Chat) error
    // ExpireTakeovers is called every minute by the scheduler.
    func (e *Engine) ExpireTakeovers(ctx context.Context)

Rules of the pipeline, in order:
 1. skip if msg.FromMe; skip an empty body too, unless the message carries an
    image attachment and vision is on (a photo sent without a caption is a turn);
 2. skip if device.AutoReply is false;
 3. skip if chat.IsGroup and !device.ReplyGroups, or !chat.IsGroup and !device.ReplyPrivate;
 4. skip if chat.AIMode != store.AIModeAuto (manual takeover or off);
 5. for groups, if setting `bot.group_trigger` is non-empty the body must contain
    it (case-insensitive) or quote the bot;
 6. evaluate rules from `db.ListRules(ctx, device.ID)` in priority order; on a
    match send `rule.Reply` with source `store.SourceRule`, bump the hit counter
    and stop when `rule.StopAI`;
 7. otherwise, if the AI is ready and `ai.enabled` is not "false", build the
    prompt and send the reply with source `store.SourceAI`.

Vision (setting `ai.vision`, default on, needs `SetMediaDir`): the pictures of
the message being answered are attached to its turn, and nothing else — except
that a short follow-up which opens with "ini"/"itu" or names the picture
("fotonya gimana?") may carry over the one photo the same customer sent in the
previous 10 minutes. At most two pictures per request. Each is read through
`wa.MediaFilePath`, capped at 16 MiB on disk, and shrunk by `ai.EncodeImage`; a
picture that cannot be read, decoded or shrunk is skipped and the reply goes out
without it. When pictures are attached the system prompt gains a block telling
the model to describe only what is legible and never to invent details. The attachment is
downloaded by wa in parallel with this pipeline, so the engine re-reads the row
for up to 8s until `media_path` is set or `meta.file` says the download ended
(`failed`, `too_large`, or a `state` other than `pending`). A photo the server
never stored, sent without a caption, is answered with one fixed Indonesian
sentence instead of an AI turn. If the provider refuses the request because of the pictures (a 400,
415 or 422, or an error naming images), the engine logs it once and asks the
very same turn again with the pictures stripped and the vision block removed, so
a model that cannot see still produces a reply.

Prompt building: system prompt = agent.SystemPrompt (device agent, else
`db.DefaultAgent`, else the `ai.system_prompt` setting, else a sensible Indonesian
default). Append a short context block naming the chat, whether it is a group,
and the sender's push name. History = `db.RecentContext(ctx, chat.ID, agent.HistoryLimit)`
mapped to roles (FromMe → assistant, else user, prefixing group messages with the
sender name). Before sending, emit `hub.Broadcast(realtime.EventTyping, map[string]any{"chat_id": chat.ID, "on": true})`,
call `sender.SendTyping`, wait `agent.ReplyDelayMS`, then send and broadcast
`EventTyping` with `"on": false`. Guard against concurrent replies to the same
chat with a per-chat mutex, and never reply twice to the same message id.

## internal/wa  (agent: wa)

Wraps whatsmeow. One `*whatsmeow.Client` per device row, shared `*sqlstore.Container`.

    package wa

    type Options struct {
        DB        *store.DB
        Hub       *realtime.Hub
        Log       *slog.Logger
        MediaDir  string
        Container *sqlstore.Container
        OnMessage func(ctx context.Context, dev *store.Device, chat *store.Chat, msg *store.Message)
    }

    type Manager struct { … }

    func NewContainer(ctx context.Context, dsn string, log *slog.Logger) (*sqlstore.Container, error)
    func New(opts Options) *Manager
    func (m *Manager) Start(ctx context.Context) error   // reconnect every device that already has a JID
    func (m *Manager) Stop()
    func (m *Manager) SetMessageHook(fn func(ctx context.Context, dev *store.Device, chat *store.Chat, msg *store.Message))

    func (m *Manager) AddDevice(ctx context.Context, name string) (*store.Device, error)
    func (m *Manager) Connect(ctx context.Context, deviceID string) error  // starts QR flow when unpaired
    func (m *Manager) Disconnect(deviceID string)
    func (m *Manager) Logout(ctx context.Context, deviceID string) error
    func (m *Manager) Remove(ctx context.Context, deviceID string) error   // logout + delete rows
    func (m *Manager) PairPhone(ctx context.Context, deviceID, phone string) (string, error)

    func (m *Manager) IsConnected(deviceID string) bool
    func (m *Manager) QR(deviceID string) (code string, pngDataURI string, ok bool)
    func (m *Manager) Status(deviceID string) string

    func (m *Manager) SendText(ctx context.Context, deviceID, toJID, text, source string) (*store.Message, error)
    func (m *Manager) SendTyping(ctx context.Context, deviceID, toJID string, typing bool) error
    func (m *Manager) MarkRead(ctx context.Context, deviceID, chatJID, senderJID, msgID string) error

    type Group struct {
        JID          string `json:"jid"`
        Name         string `json:"name"`
        Participants int    `json:"participants"`
        IsAdmin      bool   `json:"is_admin"`
    }
    type Contact struct {
        JID   string `json:"jid"`
        Name  string `json:"name"`
        Phone string `json:"phone"`
    }
    func (m *Manager) Groups(ctx context.Context, deviceID string) ([]Group, error)
    func (m *Manager) Contacts(ctx context.Context, deviceID string) ([]Contact, error)
    func (m *Manager) Sync(ctx context.Context, deviceID string) (groups int, contacts int, err error)
    func (m *Manager) ResolveJID(input string) (types.JID, error)  // accepts 08xx, 62xx, +62xx, full JID, group JID

Behaviour:
 - `SendText` persists the outgoing message through `db.EnsureChat` +
   `db.SaveMessage` with the given `source`, broadcasts `realtime.EventMessage`
   with the saved `*store.Message`, and returns it.
 - inbound `events.Message`: extract text from Conversation,
   ExtendedTextMessage.Text, Image/Video/Document captions; set MediaType for
   media; ignore protocol/reaction/ephemeral-only payloads; skip status@broadcast
   and newsletters; resolve chat name (group subject via GetGroupInfo, cached, or
   contact push name); persist, broadcast `EventMessage` and `EventChat`, then
   call `OnMessage` in a goroutine when the message is not from us.
 - QR flow: `cli.GetQRChannel(ctx)` before `Connect()`; on each `code` item store
   it, render a PNG data URI with `github.com/skip2/go-qrcode` (level M, 320px)
   and broadcast `EventQR` with `{"device_id":…, "code":…, "image":…}`; on
   `success`/`timeout` broadcast the final state.
 - update `db.SetDeviceStatus` on Connected / Disconnected / LoggedOut /
   PairSuccess and broadcast `EventDevice` with the fresh `*store.Device`.
 - everything is guarded by a `sync.RWMutex` keyed by device id; `Stop` closes
   every client cleanly.

## internal/scheduler  (agent: scheduler)

A single 15-second ticker; no dynamic cron registration.

    package scheduler

    type Scheduler struct { … }

    func New(db *store.DB, mgr *wa.Manager, engine *bot.Engine, hub *realtime.Hub, loc *time.Location, log *slog.Logger) *Scheduler
    func (s *Scheduler) Start(ctx context.Context)
    func (s *Scheduler) Stop()
    func (s *Scheduler) RunSchedule(ctx context.Context, id int64) error
    func (s *Scheduler) RunReportJob(ctx context.Context, id int64) (*store.Report, error)
    func (s *Scheduler) BuildReport(ctx context.Context, deviceID, chatJID string, from, to time.Time, prompt string, jobID *int64, deliverMode, deliverJID string) (*store.Report, error)
    func NextRun(cronExpr string, from time.Time, loc *time.Location) (*time.Time, error)  // robfig/cron standard 5-field parser

Each tick: `db.DueSchedules`, `db.DueReportJobs`, and once a minute
`engine.ExpireTakeovers` plus `db.PurgeExpiredSessions`. A `once` schedule becomes
`done` after it fires; a `cron` schedule gets `next_run_at` recomputed. Report
jobs gather `db.MessagesInWindow` over `WindowHours`, count participants, compute
the top senders as JSON `[{"name":…,"count":…}]`, ask `engine.Summarize`, save
through `db.SaveReport`, deliver to WhatsApp when the mode says so, and broadcast
`realtime.EventReport`. Failures are recorded in `last_error`, never fatal.

## internal/httpapi  (agent: api)

    package httpapi

    type Deps struct {
        Cfg       *config.Config
        DB        *store.DB
        WA        *wa.Manager
        Bot       *bot.Engine
        AI        *ai.Client
        Scheduler *scheduler.Scheduler
        Hub       *realtime.Hub
        Log       *slog.Logger
        Web       fs.FS   // the embedded web/ directory: templates/… and static/…
    }

    func New(d Deps) (*Server, error)
    func (s *Server) Handler() http.Handler

See `docs/API.md` for the complete route table — it is binding for both the API
agent and the frontend agent.

## cmd/myasistant (owner: lead)

Wires everything, seeds the first admin user and the default AI agent, embeds
`web/`, and shuts down gracefully.
