<?php

namespace App\AppModules\Pengaturan\Support;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Logika bersama modul native Notifikasi Grup (admin & mitra). Dipakai sebagai trait oleh
 * Pengaturan\NotificationChannelModule (PengaturanModule) dan Reseller\NotifGroupModule (ResellerModule).
 *
 * Tulis selalu lewat route web (WebProxy) → validasi/penyimpanan identik dengan form web:
 * input datar name, type, bot_token (kosong = token lama), chat_id, thread_id, group_jid, group_name,
 * events[], ticket_types[], priorities[], overdue_hours, include_link, is_active, templates[event]
 * (admin memetakan ulang lewat mapInput()).
 * Update web menimpa templates dari input → setiap update/aksi mengirim ulang template tersimpan.
 */
trait GroupChannelModule
{
    /** Katalog event yang boleh dipilih modul ini. */
    abstract protected function eventCatalog(): array;

    /** Nama route web per jenis: store|update|destroy|test|toggle (null = tidak ada). */
    abstract protected function webRoute(string $kind): ?string;

    /** Builder saluran dalam scope user (dipakai query() & opsi chat Telegram). */
    abstract protected function scopedChannels(User $user): Builder;

    /** Nilai awal field tambahan dari baris. */
    protected function scopeValues(Model $m): array { return []; }

    /**
     * Input datar (lihat docblock trait) → input route web modul ini. Default apa adanya (portal mitra);
     * admin memetakan ke filters[..] / options[..] / gateway. $data = isian mentah aplikasi
     * (+ `_gateway_pick` = gateway dari pemilih grup WA bila dipakai).
     */
    protected function mapInput(array $flat, array $data, ?Model $m): array { return $flat; }

    /** Field detail tambahan. */
    protected function scopeDetailLines(Model $m): array { return []; }

    /** Pemilih grup WA (remote) — opsi value "jid|gateway|nama" (gateway boleh kosong). */
    abstract protected function waGroupPickOptions(string $q): array;

    protected function ticketTypeOptions(): array { return GroupChannelKit::TICKET_TYPES; }

    // ── Akses ────────────────────────────────────────────────────────────────
    public function canView(User $user): bool
    {
        return GroupChannelKit::available() && parent::canView($user);
    }

    public function canWrite(User $user): bool
    {
        return GroupChannelKit::available() && parent::canWrite($user);
    }

    // ── Daftar ───────────────────────────────────────────────────────────────
    public function query(User $user, Request $request): Builder
    {
        return $this->scopedChannels($user)->orderBy('name');
    }

    public function defaultSort(): array { return ['name', 'asc']; }
    public function sortable(): array { return ['name' => 'Nama', 'last_sent_at' => 'Terakhir kirim', 'created_at' => 'Tanggal dibuat']; }
    public function searchable(): array { return ['name']; }

    public function filters(): array
    {
        return [
            Field::make('type', 'Jenis')->type('select')->options(GroupChannelKit::TYPES)
                ->apply(fn ($q, $v) => $q->where($q->qualifyColumn('type'), $v)),
            Field::make('status', 'Status')->type('select')->options(['active' => 'Aktif', 'inactive' => 'Nonaktif', 'error' => 'Error terakhir'])
                ->apply(function ($q, $v) {
                    if ($v === 'error') {
                        $q->whereNotNull($q->qualifyColumn('last_error'))->where($q->qualifyColumn('last_error'), '!=', '');
                    } else {
                        $q->where($q->qualifyColumn('is_active'), $v === 'active');
                    }
                }),
        ];
    }

    public function row(Model $m): array
    {
        return [
            'id'       => $m->id,
            'title'    => $m->name,
            'subtitle' => GroupChannelKit::typeLabel($m->type) . ' · ' . GroupChannelKit::target($m),
            'badge'    => GroupChannelKit::badge($m),
            'meta'     => count(GroupChannelKit::arr($m, 'events')) . ' event · ' . GroupChannelKit::lastStatus($m),
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('name', 'Nama'),
            Field::make('type', 'Jenis')->type('select')->options(GroupChannelKit::TYPES),
            Field::make('is_active', 'Aktif')->type('toggle'),
            Field::make('last_sent_at', 'Terakhir kirim')->type('datetime'),
        ];
    }

    // ── Detail ───────────────────────────────────────────────────────────────
    public function detailFields(): array
    {
        return [
            Field::make('name', 'Nama Saluran'),
            Field::make('type', 'Jenis')->type('select')->options(GroupChannelKit::TYPES),
            Field::make('target', 'Tujuan')->value(fn ($m) => GroupChannelKit::target($m)),
            Field::make('events', 'Event')->value(fn ($m) => GroupChannelKit::arr($m, 'events'))->display(fn ($v, $m) => GroupChannelKit::eventsDisplay($m)),
            Field::make('is_active', 'Aktif')->type('toggle'),
            Field::make('last_status', 'Status Terakhir')->value(fn ($m) => GroupChannelKit::lastStatus($m)),
            Field::make('last_sent_at', 'Terakhir Kirim')->type('datetime'),
            Field::make('created_at', 'Dibuat')->type('datetime'),
        ];
    }

    public function detail(Model $m): array
    {
        $c = GroupChannelKit::cfg($m);
        $f = GroupChannelKit::arr($m, 'filters');
        $o = GroupChannelKit::arr($m, 'options');
        $join = fn (array $vals, array $labels) => $vals ? implode(', ', array_map(fn ($v) => $labels[$v] ?? (string) $v, $vals)) : 'Semua';

        $cfgLines = $m->type === 'telegram'
            ? [
                self::kitLine('Bot Token', PengaturanModule::mask($c['bot_token'] ?? null)),
                self::kitLine('Chat ID', $c['chat_id'] ?? null),
                self::kitLine('Thread / Topik', $c['thread_id'] ?? null),
            ]
            : [
                self::kitLine('Grup', $c['group_name'] ?? null),
                self::kitLine('ID Grup (JID)', $c['group_jid'] ?? null),
                self::kitLine('Provider', $c['provider'] ?? null),
            ];

        $filterLines = array_merge([
            self::kitLine('Jenis Tiket', $join((array) ($f['ticket_types'] ?? []), $this->ticketTypeOptions())),
            self::kitLine('Prioritas', $join((array) ($f['priorities'] ?? []), GroupChannelKit::PRIORITIES)),
            self::kitLine('Batas SLA (jam)', (string) ($o['overdue_hours'] ?? 24)),
            self::kitLine('Sertakan Link', ($o['include_link'] ?? true) ? 'Ya' : 'Tidak'),
        ], $this->scopeDetailLines($m));

        return [
            'fields'   => $this->resolveFields($this->detailFields(), $m),
            'sections' => [
                ['title' => 'Konfigurasi Tujuan', 'fields' => $cfgLines],
                ['title' => 'Filter', 'fields' => $filterLines],
                GroupChannelKit::templateSection($m),
                GroupChannelKit::logSection($m),
            ],
        ];
    }

    protected static function kitLine(string $label, mixed $value): array
    {
        return ['label' => $label, 'value' => $value, 'display' => ($value === null || $value === '') ? '-' : (string) $value];
    }

    // ── Form ─────────────────────────────────────────────────────────────────
    public function formFields(): array
    {
        $tg = fn (Field $f) => $f->showIf('type', '=', 'telegram');
        $wa = fn (Field $f) => $f->showIf('type', '=', 'whatsapp_group');

        return array_merge([
            Field::make('name', 'Nama Saluran')->required()->max(100)->placeholder('cth: Grup NOC Teknisi'),
            Field::make('type', 'Jenis')->type('select')->required()->options(GroupChannelKit::TYPES)->default('telegram'),

            $tg(Field::make('bot_token', 'Bot Token Telegram')->type('password')->max(200)
                ->help('Dari @BotFather. Saat mengubah, kosongkan bila tidak diganti.')),
            $tg(Field::make('chat_pick', 'Pilih Chat Terdeteksi')->type('select')->remote()
                ->help('Tambahkan bot ke grup lalu kirim satu pesan di grup. Daftar diambil dari bot saluran Telegram yang sudah tersimpan.')),
            $tg(Field::make('chat_id', 'Chat ID')->max(50)->placeholder('-1001234567890')
                ->help('ID grup/supergroup/channel (angka, biasanya diawali -100) atau @username channel.')),
            $tg(Field::make('thread_id', 'Thread / Topik ID')->type('number')->min(1)
                ->help('Opsional, untuk grup forum (topik).')),
        ], [
            $wa(Field::make('group_pick', 'Pilih Grup WhatsApp')->type('select')->remote()
                ->help('Daftar grup diambil dari gateway WhatsApp. Atau isi ID grup manual di bawah.')),
            $wa(Field::make('group_jid', 'ID Grup (JID)')->max(100)->placeholder('120363xxxxxxxx@g.us')),
            $wa(Field::make('group_name', 'Nama Grup')->max(150)),

            Field::make('events', 'Event Dikirim')->type('multiselect')->required()
                ->options(fn () => GroupChannelKit::eventOptions($this->eventCatalog())),
            Field::make('ticket_types', 'Filter Jenis Tiket')->type('multiselect')->options(fn () => $this->ticketTypeOptions())
                ->help('Kosong = semua jenis tiket.'),
            Field::make('priorities', 'Filter Prioritas')->type('multiselect')->options(GroupChannelKit::PRIORITIES)
                ->help('Kosong = semua prioritas.'),
            Field::make('overdue_hours', 'Batas SLA Tiket (jam)')->type('number')->min(1)->max(720)->default(24)
                ->help('Untuk event "Tiket melewati SLA".'),
            Field::make('include_link', 'Sertakan Link')->type('toggle')->default(true),
            Field::make('is_active', 'Aktif')->type('toggle')->default(true),
        ]);
    }

    public function formValues(Model $m): array
    {
        $c = GroupChannelKit::cfg($m);
        $f = GroupChannelKit::arr($m, 'filters');
        $o = GroupChannelKit::arr($m, 'options');

        return array_merge([
            'name'          => $m->name,
            'type'          => $m->type,
            'bot_token'     => null,
            'chat_pick'     => null,
            'chat_id'       => $c['chat_id'] ?? null,
            'thread_id'     => isset($c['thread_id']) ? (int) $c['thread_id'] : null,
            'group_pick'    => null,
            'group_jid'     => $c['group_jid'] ?? null,
            'group_name'    => $c['group_name'] ?? null,
            'events'        => array_values(GroupChannelKit::arr($m, 'events')),
            'ticket_types'  => array_values((array) ($f['ticket_types'] ?? [])),
            'priorities'    => array_values((array) ($f['priorities'] ?? [])),
            'overdue_hours' => (int) ($o['overdue_hours'] ?? 24),
            'include_link'  => (bool) ($o['include_link'] ?? true),
            'is_active'     => (bool) $m->is_active,
        ], $this->scopeValues($m));
    }

    /** Data aplikasi → input web (lihat docblock trait). Field yang tak dikirim = nilai tersimpan. */
    public function toWebInput(array $data, string $mode, ?Model $model = null): array
    {
        $cur = $model ? $this->formValues($model) : [];
        $get = fn (string $k, $def = null) => array_key_exists($k, $data) ? $data[$k] : ($cur[$k] ?? $def);
        $list = fn ($v) => array_values(array_filter(array_map(fn ($x) => is_scalar($x) ? (string) $x : null, (array) ($v ?? [])), fn ($x) => $x !== null && $x !== ''));
        $str = fn ($v) => $v === null ? '' : trim((string) $v);

        $chatId = $str($get('chat_id'));
        $pickChat = $str($data['chat_pick'] ?? '');
        if ($pickChat !== '' && ($chatId === '' || !array_key_exists('chat_id', $data) || $chatId === $str($cur['chat_id'] ?? ''))) {
            $chatId = $pickChat;
        }

        $jid = $str($get('group_jid'));
        $gname = $str($get('group_name'));
        // Nilai pemilih grup: "jid|gateway|nama" (gateway kosong untuk portal mitra).
        $pickGw = '';
        $pickGroup = $str($data['group_pick'] ?? '');
        if ($pickGroup !== '') {
            [$pj, $pg, $pn] = array_pad(explode('|', $pickGroup, 3), 3, '');
            if ($pj !== '') {
                $jid = $pj;
                $pickGw = $pg;
                if ($pn !== '') $gname = $pn;
            }
        }

        $input = [
            'name'          => $str($get('name')),
            'type'          => $str($get('type', 'telegram')),
            'chat_id'       => $chatId !== '' ? $chatId : null,
            'thread_id'     => $str($get('thread_id')) ?: null,
            'group_jid'     => $jid !== '' ? $jid : null,
            'group_name'    => $gname !== '' ? $gname : null,
            'events'        => $list($get('events', [])),
            'ticket_types'  => $list($get('ticket_types', [])),
            'priorities'    => $list($get('priorities', [])),
            'overdue_hours' => $str($get('overdue_hours', 24)) ?: '24',
            'include_link'  => filter_var($get('include_link', true), FILTER_VALIDATE_BOOLEAN) ? '1' : '0',
            'is_active'     => filter_var($get('is_active', true), FILTER_VALIDATE_BOOLEAN) ? '1' : '0',
        ];
        $token = $str($data['bot_token'] ?? '');
        if ($token !== '') $input['bot_token'] = $token;
        if ($model) $input['templates'] = GroupChannelKit::arr($model, 'templates');
        if ($pickGw !== '') $data['_gateway_pick'] = $pickGw;

        return $this->mapInput($input, $data, $model);
    }

    public function routes(): array
    {
        return array_filter([
            'store'   => $this->webRoute('store'),
            'update'  => $this->webRoute('update'),
            'destroy' => $this->webRoute('destroy'),
        ]);
    }

    public function options(string $field, string $q): array
    {
        if (!$this->user || !GroupChannelKit::available()) return [];
        try {
            if ($field === 'chat_pick') {
                $channels = $this->scopedChannels($this->user)->where('type', 'telegram')->limit(20)->get();
                return GroupChannelKit::telegramChatOptions($channels, $q);
            }
            if ($field === 'group_pick') {
                return GroupChannelKit::filterOptions($this->waGroupPickOptions($q), $q);
            }
        } catch (\Throwable) {
            return [];
        }
        return [];
    }

    // ── Aksi ─────────────────────────────────────────────────────────────────
    public function actions(): array
    {
        $out = [];
        if ($r = $this->webRoute('test')) {
            $out[] = Action::make('test', 'Tes Kirim')->route($r)->icon('fa-paper-plane')->tone('success')
                ->confirm('Kirim pesan tes ke saluran ini sekarang?');
        }
        if ($r = $this->webRoute('toggle')) {
            $out[] = Action::make('toggle', 'Aktif/Nonaktif')->route($r)->icon('fa-power-off')->tone('warning')
                ->labelUsing(fn ($m) => $m->is_active ? 'Nonaktifkan' : 'Aktifkan')
                ->confirm('Ubah status aktif saluran ini?');
        } elseif ($r = $this->webRoute('update')) {
            // Tanpa route toggle: kirim ulang seluruh isian tersimpan dengan is_active dibalik.
            $out[] = RawAction::make('toggle', 'Aktif/Nonaktif')->route($r)->method('PUT')->icon('fa-power-off')->tone('warning')
                ->labelUsing(fn ($m) => $m->is_active ? 'Nonaktifkan' : 'Aktifkan')
                ->confirm('Ubah status aktif saluran ini?')
                ->input(fn ($m) => $m ? $this->toWebInput(['is_active' => !$m->is_active], 'edit', $m) : []);
        }
        if ($r = $this->webRoute('update')) {
            $catalog = $this->eventCatalog();
            $out[] = RawAction::make('templates', 'Template Pesan')->route($r)->method('PUT')->icon('fa-message')->tone('neutral')
                ->fields(GroupChannelKit::templateFields($catalog))
                ->fieldValues(function ($m) use ($catalog) {
                    $tpl = GroupChannelKit::arr($m, 'templates');
                    $vals = [];
                    foreach ($catalog as $k => $_) {
                        $vals[GroupChannelKit::tplKey((string) $k)] = $tpl[$k] ?? (GroupChannelKit::defaultTemplate((string) $k) ?? '');
                    }
                    return $vals;
                })
                ->input(function ($m, array $data) use ($catalog) {
                    if (!$m) return [];
                    $input = $this->toWebInput([], 'edit', $m);
                    // Teks sama dengan default = tidak disimpan sebagai kustom.
                    $tpl = GroupChannelKit::templatesFromData($catalog, $data, GroupChannelKit::arr($m, 'templates'));
                    foreach ($tpl as $k => $v) {
                        $def = GroupChannelKit::defaultTemplate((string) $k);
                        if ($def !== null && trim($def) === $v) unset($tpl[$k]);
                    }
                    $input['templates'] = $tpl;
                    return $input;
                });
        }
        return $out;
    }
}
