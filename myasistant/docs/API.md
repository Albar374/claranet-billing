# MyAsistant — HTTP contract (BINDING for the API agent and the frontend agent)

Everything is JSON unless stated. Errors are `{"error":"message"}` with a real
status code (400 validation, 401 unauthenticated, 403 forbidden, 404 missing,
409 conflict, 500 server). Success bodies are plain objects or arrays, never
wrapped. Timestamps are RFC3339 strings. All `/api/*` routes except the gateway
block require a valid session cookie `myasistant_session`; mutating routes also
require the CSRF-safe `X-Requested-With: fetch` header, which the frontend
always sends.

## Pages (HTML)

| Method | Path | Notes |
|---|---|---|
| GET | `/login` | standalone page, redirects to `/` when already signed in |
| POST | `/login` | form post `username`, `password`, `next`; on failure re-render with an error |
| POST | `/logout` | clears the cookie, redirects to `/login` |
| GET | `/` | dashboard |
| GET | `/inbox` | chat rooms; optional `?chat=<id>` preselects a room |
| GET | `/devices` | WhatsApp device pairing |
| GET | `/schedules` | scheduled messages + report jobs |
| GET | `/reports` | generated reports |
| GET | `/reports/{id}` | one report |
| GET | `/agents` | AI personas |
| GET | `/rules` | keyword auto-replies |
| GET | `/users` | admin only |
| GET | `/settings` | AI + bot + gateway settings, API keys |
| GET | `/profile` | own account |

Rendering contract: `web/templates/layout.html` defines `layout` and renders
`{{template "content" .}}` plus `{{block "page_scripts" .}}{{end}}`. Every page
lives in `web/templates/pages/<page>.html` and defines `content` (and optionally
`page_scripts`). Shared fragments live in `web/templates/partials/*.html`. The
login page defines its own `layout` override. Each page is executed with:

    type PageData struct {
        Title   string
        Page    string            // "dashboard" | "inbox" | "devices" | "schedules" | "reports" | "agents" | "rules" | "users" | "settings" | "profile" | "login"
        Brand   string
        Version string
        User    *store.User       // nil on the login page
        Flash   string
        Error   string
        Data    map[string]any
    }

Template funcs: `json` (marshal for inline `<script>`), `fmtTime`, `fmtDate`,
`since` (relative time), `initials`, `yesno`, `now`, `add`, `dict`.
Static assets are served from `/static/...` (embedded `web/static`).

## Session API

| Method | Path | Body / query | Response |
|---|---|---|---|
| GET | `/api/me` | | `{"user":{…},"stats":{…}}` |
| GET | `/api/ws` | | websocket upgrade (`realtime.Hub`) |
| GET | `/api/activity` | `?limit=50` | `[{id,actor,action,detail,created_at}]` |
| GET | `/api/search` | `?q=&limit=` | `{"messages":[…],"chats":[…]}` |

## Dashboard

`GET /api/stats` →

    {
      "stats": {devices, devices_online, chats, groups, private_chats,
                messages_today, messages_total, incoming_today, outgoing_today,
                ai_replies_today, manual_replies_today, unread_chats,
                active_schedules, reports},
      "per_hour": [{"label":"09:00","in":3,"out":5}],
      "per_day":  [{"label":"2026-10-20","in":12,"out":9}],
      "top_chats":[{"name":"Tim Ops","jid":"…","is_group":true,"count":42}],
      "activity": [{…}],
      "devices":  [{…device…}]
    }

## Devices

| Method | Path | Body | Response |
|---|---|---|---|
| GET | `/api/devices` | | `[{…device…, "connected":bool, "has_qr":bool}]` |
| POST | `/api/devices` | `{"name":"Sales"}` | device |
| PATCH | `/api/devices/{id}` | `{name, auto_reply, reply_groups, reply_private, agent_id, supervisor_numbers}` | device |
| DELETE | `/api/devices/{id}` | | `{"ok":true}` |

`supervisor_numbers` is this device's own escalation recipients, comma
separated. It is validated and normalised like `supervisor.numbers`, and it
**replaces** the global list for this device rather than extending it. Omit the
field to leave it unchanged; send `""` to clear it and fall back to the global
list. `POST /api/settings/supervisor-test?device_id={id}` tests one device's
list.

| POST | `/api/devices/{id}/connect` | | `{"status":"connecting"}` |
| POST | `/api/devices/{id}/disconnect` | | `{"ok":true}` |
| POST | `/api/devices/{id}/logout` | | `{"ok":true}` |
| GET | `/api/devices/{id}/qr` | | `{"code":"…","image":"data:image/png;base64,…","status":"qr"}` or 404 |
| POST | `/api/devices/{id}/pair` | `{"phone":"6281…"}` | `{"code":"ABCD-EFGH"}` |
| POST | `/api/devices/{id}/sync` | | `{"groups":n,"contacts":n}` |
| GET | `/api/devices/{id}/groups` | | `[{jid,name,participants,is_admin}]` |
| GET | `/api/devices/{id}/contacts` | | `[{jid,name,phone}]` |

The device JSON is `store.Device` plus `connected` and `has_qr`.

## Chats and messages

| Method | Path | Body / query | Response |
|---|---|---|---|
| GET | `/api/chats` | `?device_id=&kind=all|private|group|unread|ai|manual&q=&archived=0&limit=100&offset=0` | `[chat]` |
| GET | `/api/chats/{id}` | | `{"chat":{…},"device":{…}}` |
| GET | `/api/chats/{id}/messages` | `?limit=60&before=<id>` | `[message]` oldest-first |
| POST | `/api/chats/{id}/messages` | `{"text":"…"}` | the saved message; also flips the chat to manual takeover |
| POST | `/api/chats/{id}/read` | | `{"ok":true}` |
| PATCH | `/api/chats/{id}` | `{"pinned":bool,"archived":bool}` | chat |
| POST | `/api/chats/{id}/mode` | `{"mode":"auto|manual|off","minutes":30}` | chat |
| POST | `/api/chats/{id}/suggest` | `{"hint":"optional steer"}` | `{"text":"draft reply"}` |
| POST | `/api/chats/{id}/report` | `{"hours":24,"prompt":""}` | the generated `report` |
| POST | `/api/chats/{id}/location` | `{"lat":-6.2,"lon":106.8,"name":"Kantor","address":"Jl. Sudirman","keep_ai":false}` | the saved message (201) |
| POST | `/api/chats/{id}/forward` | `{"message_id":12,"targets":[3,7]}` | `{"sent":2,"failed":[{"chat_id":7,"error":"…"}],"messages":[…]}` |
| POST | `/api/chats/{id}/media` | `multipart/form-data`: `file` (required), `caption`, `keep_ai` | the saved message (201) |
| GET | `/api/chats/{id}/memory` | | `{"summary","upto_id","turns","updated_at","facts":[…],"keys":[…],"enabled"}` |
| POST | `/api/chats/{id}/memory/refresh` | | the same payload, rewritten now |
| POST | `/api/chats/{id}/memory/facts` | `{"key":"paket","value":"20 Mbps"}` | the memory payload |
| DELETE | `/api/chats/{id}/memory/facts/{key}` | | the memory payload |
| DELETE | `/api/chats/{id}/memory` | | the memory payload, now empty |
| PATCH | `/api/messages/{id}` | `{"text":"isi baru"}` | the updated message |
| GET | `/api/messages/{id}/media` | | the stored attachment bytes |

`POST /api/chats/{id}/location` validates `lat` (-90..90) and `lon` (-180..180),
both required, and takes the conversation over from the AI exactly like a manual
text reply unless the body sets `"keep_ai":true`.

`POST /api/chats/{id}/forward` takes 1 to 20 target chat ids (they may belong to
other devices). The source message must belong to chat `{id}` and be text or a
location; media is rejected with 400. One failing target never cancels the rest:
it is listed in `failed` and the response is still 200.

`PATCH /api/messages/{id}` answers 400 unless the message is `from_me`, has an
empty `media_type`, the new text is non-empty (max 4096 characters) and the
message is at most 15 minutes old. The error message states which rule failed.

`POST /api/chats/{id}/messages` is the manual takeover path: it sets
`ai_mode=manual` with the configured `bot.takeover_minutes` window and records
`takeover_by` as the operator's username, unless the body sets `"keep_ai":true`.

### Conversation memory

`keys` is the closed set of note keys the summariser may write, each with the
description the model is given for it. `POST .../memory/facts` answers 400 for
any key outside it, and stores the note with `source:"operator"` so a human
correction can be told from the model's own writing. An empty `value` deletes
the note, which is also what `DELETE .../memory/facts/{key}` does.

`POST .../memory/refresh` rewrites the summary immediately instead of waiting
for `ai.memory_every` new messages. It answers 400 for a group chat, when
`ai.memory` is `false`, or when no AI is configured, and 503 when the engine is
not wired up; the message states which. It is the only way a conversation an
operator answered by hand gets its notes updated, because the automatic run
fires after the assistant itself replies.

`DELETE .../memory` erases the summary and every note. It does not touch the
messages: the transcript is the record of what was said, and deleting that is a
different act.

## Attachments

A message that carries a picture, a document, audio, video or a sticker keeps
its `media_type` as before and gains two things: `media_path`, the file on the
server, and a `file` object inside `meta`. Incoming files are downloaded in the
background, so a message first arrives with an empty `media_path` and is pushed
again over the websocket a moment later with the file attached.

    {
      "id": 412,
      "device_id": "dev_1", "chat_id": 7, "chat_jid": "628111222333@s.whatsapp.net",
      "wa_message_id": "3EB0…", "sender_jid": "628111222333@s.whatsapp.net",
      "sender_name": "Budi", "from_me": false,
      "body": "tagihan.pdf",
      "media_type": "document",
      "media_path": "2026-10/9f1c2d3e4b5a6978f0e1d2c3b4a59687.pdf",
      "source": "incoming", "status": "received",
      "timestamp": "2026-10-23T09:14:02+07:00",
      "created_at": "2026-10-23T09:14:02+07:00",
      "meta": {"file": {"name": "tagihan.pdf", "mime": "application/pdf", "size": 12345}}
    }

`meta.file` is the only shape the dashboard should read; `media_path` is a
server-side detail and is never a URL.

| Field | Meaning |
|---|---|
| `name` | the sender's original filename, cleaned (no control characters or path separators, at most 120 characters) and possibly empty |
| `mime` | the content type of the stored file |
| `size` | bytes; the size WhatsApp announced when the file was not stored |
| `too_large` | present and `true` when the file was skipped for exceeding 32 MB |
| `failed` | present and `true` when the download was given up on |
| `state` | where the download stands; see below. Absent on rows written before states existed |
| `attempts` | how many transfers have been tried so far |

`state` is the field to render on, because it separates the cases a human can
act on from the ones that resolve themselves:

| `state` | Meaning | There will be a file |
|---|---|---|
| `pending` | the download is running right now | probably |
| `retrying` | an attempt failed, another is queued seconds to minutes away | probably |
| `too_large` | over the 32 MB ceiling, never transferred | no |
| `failed` | given up after the attempt budget ran out | no |
| `gone` | WhatsApp no longer has the file | no |
| `unsaved` | sent to WhatsApp, but the server copy could not be written | no |

`too_large` and `failed` keep their old meaning alongside `state`, so a client
written before this still works.

Until a download finishes, `media_path` is empty and
`GET /api/messages/{id}/media` answers 404; the same message is broadcast again
over the websocket with the same `id` once the file lands, so a client must
treat a repeated id as an update rather than a new bubble. When the state says
no file is coming, say so in the bubble instead of trying to render the
attachment. The message row itself is always saved, whatever happens.

`POST /api/chats/{id}/media` takes `multipart/form-data` with `file` (required,
at most **32 MB**; the whole request is capped at 33 MB) and optional `caption`
(max 4096 characters) and `keep_ai`. The content type is decided from the bytes,
not from the part header: JPEG, PNG and WebP are sent as pictures, **everything
else — including GIF, SVG, PDF, audio and video — is sent as a document**, which
always arrives. The response is the created message (201), exactly like
`POST /api/chats/{id}/messages`, and the conversation is taken over from the AI
unless `keep_ai` is truthy. Errors: 400 for an empty or unreadable upload, 413
over the size limit, 409 when the device is not connected, 503 when the WhatsApp
service is not wired.

`GET /api/messages/{id}/media` streams the stored file. `Content-Type` comes
from `meta.file.mime`, the disposition is `inline` for the picture formats
WhatsApp renders and `attachment` with the original filename for everything
else, and `Cache-Control: private, max-age=86400` keeps the bytes out of shared
caches. It is a plain GET: the session cookie alone authenticates it and the
`X-Requested-With` header is *not* required, so the URL works directly as an
`<img src>`. It answers 404 when the message has no attachment, when the file is
gone from disk, or when the stored path does not resolve inside the media
directory. Range requests are supported.

Files live under `<DATA_DIR>/media/<YYYY-MM>/<32 hex characters><ext>`. The
name is always generated by the server; a sender's filename never touches the
filesystem.

## AI personas, rules

| Method | Path | Body |
|---|---|---|
| GET/POST | `/api/agents` | `{name, model, system_prompt, temperature, max_tokens, history_limit, reply_delay_ms, typing_preview, is_default, enabled}` |
| PATCH/DELETE | `/api/agents/{id}` | same |
| GET/POST | `/api/rules` | `{device_id, name, match_type, pattern, reply, scope, priority, stop_ai, enabled}` |
| PATCH/DELETE | `/api/rules/{id}` | same |

## Schedules and reports

| Method | Path | Body |
|---|---|---|
| GET/POST | `/api/schedules` | `{device_id, name, targets, target_jid, target_name, message, kind:"text"|"graph"|"report", mode:"once"|"cron", run_at, cron_expr, status}` |
| PATCH/DELETE | `/api/schedules/{id}` | same |
| POST | `/api/schedules/{id}/run` | fire immediately |
| GET/POST | `/api/report-jobs` | `{device_id, name, chat_jid, chat_name, cron_expr, window_hours, prompt, deliver_mode, deliver_jid, enabled}` |
| PATCH/DELETE | `/api/report-jobs/{id}` | same |
| POST | `/api/report-jobs/{id}/run` | returns the generated report |
| GET | `/api/reports?limit=&offset=&device_id=` | `[report]` |
| GET/DELETE | `/api/reports/{id}` | report |

`run_at` is an RFC3339 local time; `cron_expr` is the standard 5-field syntax.

A schedule's `kind` decides what is delivered and which extra fields matter:

| Kind | Extra fields | Sends |
|---|---|---|
| `text` (default) | — | `message`, which is required |
| `graph` | `graph_id` + `graph_range`, or a legacy `source_url` | the Cacti image, `message` as the caption |
| `report` | `report_days`, `report_status` | the chat report as a PDF document, `message` as the caption |

For `report`, `report_days` is the window in whole days counted back from the
last local midnight — `1` is yesterday, `7` the week before today, and `0`
means "today so far" for a schedule that runs in the evening. It is refused
outside 0–366 rather than clamped, so a window never runs as a number the
operator did not type. `report_status` filters the problem list exactly like
the dashboard page (`""`/`all`, `active`, `open`, `progress`, `done`).

The PDF is the same document `GET /api/reports/chat/export.pdf` returns, built
once per run and sent to every destination, so two groups reading the same
scheduled report see the same numbers. A caption is optional for both `graph`
and `report`: the file carries its own content. Switching a schedule's kind
clears the fields the other kinds own, so no row keeps a window or a graph id
that nothing reads.

`targets` is the list of destinations, `[{"jid": "...", "name": "..."}]`, at most 50 per
schedule. `target_jid`/`target_name` mirror the first entry and are still written on
every response, so a client that only knows them keeps working unchanged. A request
that sends only `target_jid` is a single-target schedule, exactly as before; an empty
or absent `targets` on a stored schedule means the same. Duplicate JIDs are collapsed
and a JID that does not resolve rejects the whole request, naming the entry.

## Settings, users, API keys

Writable settings keys: `ai.*`, `bot.*`, `supervisor.*`, `cacti.*`, `app.brand`, `app.timezone` and the billing keys below.

| Key | Rule |
|---|---|
| `ai.vision` | `"true"` or `"false"`; pictures (and a video's still frame) travel with the request |
| `ai.memory` | `"true"` or `"false"`; conversation memory, see `docs/FITUR-INGATAN-PERCAKAPAN.md` |
| `ai.memory_every` | integer, 4 to 200 messages between two memory rewrites |
| `supervisor.fleet_tools` | `"true"` or `"false"`; lets a supervisor's chat reach billing's read-only network tools. The billing gateway has its own switch and both must be on |
| `google.credentials` | Service-account JSON; secret, never returned (only `google.credentials_set`), empty value in a PUT keeps the stored one. Rejected at save time if it is not a valid service-account file |
| `google.calendar_id` / `google.sheet_id` / `google.sheet_tab` | Calendar id, spreadsheet id, tab name (default `Log`) |
| `google.calendar_enabled` / `google.sheets_enabled` | `"true"` or `"false"`; the tools are offered only when the switch is on AND the matching id is filled. See `docs/FITUR-GOOGLE.md` |
| `supervisor.kirim_pesan` | `"true"` or `"false"`; lets a supervisor's chat tell the bot to message a registered staff member, a group the bot is in, or a customer who has written before. Recipients are opaque ids from `daftar_tujuan`; there is no phone-number parameter. Max 3 sends per turn |
| `supervisor.buat_tiket` | `"true"` or `"false"`; lets a supervisor's chat CREATE a trouble ticket in billing (`buat_tiket`). The only write a supervisor chat can make to billing; the gateway has its own switch (`tiket_supervisor`) and both must be on |

| Key | Rule |
|---|---|
| `billing.base_url` | absolute `http://` or `https://` URL |
| `billing.service_key` | secret; an empty value in a PUT keeps the stored one; never returned, only `"billing.service_key_set":true` |
| `billing.enabled` | `"true"` or `"false"` |
| `billing.timeout` | integer seconds, 5 to 120 |

`GET`/`PUT /api/settings` also return `"billing":{"base_url","ready","tools","tool_names"}`; `tools` is the number of allowed tools seen by the last successful `billing-test` (0 when unknown) and `tool_names` lists them, so the dashboard can show which customer capabilities the gateway offers today.

| Method | Path | Body | Notes |
|---|---|---|---|
| GET | `/api/settings` | | `{"settings":{…},"ai":{"base_url","model","ready"}}`; never returns the API key, only `"api_key_set":true` |
| PUT | `/api/settings` | `{"ai.model":"…", …}` | merge-writes; reconfigures the AI and billing clients live (admin only) |
| POST | `/api/settings/ai-test` | `{"prompt":"halo"}` | `{"ok":true,"reply":"…","latency_ms":820}` |
| POST | `/api/settings/google-test` | | admin only; reads the configured calendar and spreadsheet separately and reports each one: `{"ok":true,"email":"…@…gserviceaccount.com","calendar":"Jadwal Kunjungan","sheet":"Catatan Tim","sheet_tabs":["Log"]}`. A part that fails comes back as `calendar_error`/`sheet_error` with `ok:false` while the other part still reports its name; 503 when the credentials are empty |
| POST | `/api/settings/billing-test` | | admin only; pings the billing gateway and lists the tools it allows: `{"ok":true,"latency_ms":120,"tools":5,"tool_names":["get_customer","tagihan_saya",…]}`; 502 with `{"ok":false,"error":"…"}` (error text truncated) when the upstream fails; 503 when billing is not configured |
| GET | `/api/ai/models` | | `[{id,name,context_length}]` |
| GET/POST | `/api/users` | `{username,email,display_name,password,role,is_active}` | admin only |
| PATCH/DELETE | `/api/users/{id}` | same, `password` optional | admin only; a user cannot delete themselves |
| POST | `/api/profile` | `{display_name,email,password,current_password}` | own account |
| GET/POST | `/api/keys` | `{"name":"n8n","device_id":""}` | POST returns the plaintext key once |
| DELETE | `/api/keys/{id}` | | |

### Supervisor escalations

| Method | Path | Body / query | Notes |
|---|---|---|---|
| GET | `/api/escalations` | `?status=open|resolved&limit=20` | newest first; `status` also accepts `terbuka`/`selesai`, and anything else returns every row |
| POST | `/api/escalations/{id}/resolve` | `{"note":"ODP sudah diperbaiki"}` (optional) | closes the hand-over and hands the customer's chat back to the bot; returns the updated escalation |

An escalation carries `resolved_at` (null while it is still open), `resolved_by`
(a supervisor's number, or the operator's username) and `resolution`. Resolving
one that is already closed is not an error and does not overwrite who closed it
— the first answer is the honest one.

The same two acts are reachable from WhatsApp: a supervisor replying to the bot
can list the open problems, relay an instruction to the customer and close the
problem. See `docs/FITUR-SUPERVISOR.md`.

## Gateway API (external integrations)

Authenticated with `X-API-Key: <key>` or `Authorization: Bearer <key>`, matched
against `api_keys`, no session needed. Every call touches `last_used_at`.

| Method | Path | Body | Response |
|---|---|---|---|
| GET | `/api/v1/status` | | `{"devices":[{id,name,jid,status,connected}]}` |
| POST | `/api/v1/send` | `{"device_id":"optional","to":"628123…|120363…@g.us","message":"hi"}` | `{"id":1,"wa_message_id":"…","chat_jid":"…","status":"sent"}` |
| POST | `/api/v1/send-bulk` | `{"device_id":"","to":["628…","628…"],"message":"hi","delay_ms":1500}` | `{"queued":2}` (sent in the background) |
| POST | `/api/v1/schedule` | `{"device_id":"","to":"628…","message":"hi","run_at":"2026-10-23T09:00:00+07:00"}` or `"cron_expr":"0 9 * * *"` | the schedule |
| POST | `/api/v1/send-location` | `{"device_id":"","to":"628…","lat":-6.2,"lon":106.8,"name":"","address":""}` | `{"id":1,"wa_message_id":"…","chat_jid":"…","status":"sent"}` |
| GET | `/api/v1/chats` | `?device_id=&kind=` | `[chat]` |
| GET | `/api/v1/messages` | `?jid=&device_id=&limit=` | `[message]` |
| POST | `/api/v1/inbound` | `{"channel":"app","company":"a","conversation_id":12,"customer_id":95,"customer_code":"…","phone":"62812…","name":"…","text":"…","message_id":118}` | `202 {"accepted":true,"chat_id":34}` — chat aplikasi pelanggan dari billing, lihat FITUR-KANAL-APLIKASI.md |
| POST | `/api/v1/inbound/mode` | `{"channel":"app","company":"a","conversation_id":12,"customer_id":95,"mode":"manual|auto"}` | `{"ok":true,"mode":"manual","chat_id":34,"applied":true}` |

`to` accepts `08xx`, `62xx`, `+62xx`, `…@s.whatsapp.net` and `…@g.us`;
`wa.Manager.ResolveJID` normalises it. When `device_id` is empty the key's bound
device is used, else the first connected device.

## Websocket events (`/api/ws`)

Frames are `{"type":…,"payload":…,"at":…}`:

- `message` — payload is a `store.Message` with an extra `chat_name` where known.
- `chat` — payload is a `store.Chat`.
- `device` — payload is a device object.
- `qr` — `{"device_id":…,"code":…,"image":"data:image/png;base64,…"}`.
- `typing` — `{"chat_id":…,"on":true|false}`.
- `report` — a `store.Report`.
- `schedule` — `{"id":…,"name":…,"status":…,"error":…}`.
- `notice` — `{"level":"info|warn|error","text":"…"}`.
