<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Saluran Notifikasi Grup (grup Telegram / grup WhatsApp).
 *
 * config (terenkripsi):
 *   telegram       : {bot_token, chat_id, thread_id?}
 *   whatsapp_group : {gateway_id?, provider?, session_id?, group_jid, group_name?, source?:'reseller', reseller_id?}
 * filters  : {ticket_types:[], priorities:[], zone_ids:[], reseller_scope:'isp'|'all'|'reseller', reseller_ids:[]}
 * templates: {event_key: "teks"}
 * options  : {overdue_hours:24, include_link:true, silent:false}
 *
 * Konfigurasi global → di-pin ke koneksi 'mysql' (sama seperti WhatsappGateway).
 * company_conn: null = event dari semua perusahaan; 'mysql'/'mysql_b' = hanya itu.
 * Saluran mitra otomatis diisi koneksi default saat dibuat (reseller per-DB).
 */
class GroupChannel extends Model
{
    public const TYPE_TELEGRAM = 'telegram';
    public const TYPE_WA_GROUP = 'whatsapp_group';

    protected $connection = 'mysql';
    protected $table = 'group_notification_channels';

    protected $fillable = [
        'name', 'type', 'owner_type', 'reseller_id', 'company_conn', 'config', 'events', 'filters',
        'templates', 'options', 'is_active', 'last_sent_at', 'last_error', 'created_by',
    ];

    protected $casts = [
        'config'       => 'encrypted:array',
        'events'       => 'array',
        'filters'      => 'array',
        'templates'    => 'array',
        'options'      => 'array',
        'is_active'    => 'boolean',
        'last_sent_at' => 'datetime',
    ];

    protected $hidden = ['config'];

    protected static function booted(): void
    {
        static::saving(function (self $c) {
            if (!$c->owner_type) $c->owner_type = 'isp';
            if ($c->owner_type === 'reseller' && !$c->company_conn) {
                $c->company_conn = \Illuminate\Support\Facades\DB::getDefaultConnection();
            }
        });
    }

    public function logs(): HasMany
    {
        return $this->hasMany(GroupChannelLog::class, 'channel_id');
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('is_active', true);
    }

    /** Kolom JSON `events` berisi event key (atau '*' = semua). */
    public function scopeForEvent(Builder $q, string $event): Builder
    {
        return $q->where(function ($w) use ($event) {
            $w->whereJsonContains('events', $event)->orWhereJsonContains('events', '*');
        });
    }

    public function isTelegram(): bool      { return $this->type === self::TYPE_TELEGRAM; }
    public function isWhatsappGroup(): bool { return $this->type === self::TYPE_WA_GROUP; }
    public function isReseller(): bool      { return $this->owner_type === 'reseller'; }

    public function subscribes(string $event): bool
    {
        $ev = (array) ($this->events ?? []);
        return in_array($event, $ev, true) || in_array('*', $ev, true);
    }

    public function option(string $key, mixed $default = null): mixed
    {
        return ((array) ($this->options ?? []))[$key] ?? $default;
    }

    public function configValue(string $key, mixed $default = null): mixed
    {
        try {
            return ((array) ($this->config ?? []))[$key] ?? $default;
        } catch (\Throwable) {
            return $default; // APP_KEY berubah → config tak bisa didekripsi
        }
    }

    /** Label tujuan untuk UI (tanpa token). */
    public function targetLabel(): string
    {
        if ($this->isTelegram()) {
            $t = (string) $this->configValue('thread_id', '');
            return 'Telegram ' . $this->configValue('chat_id', '-') . ($t !== '' ? ' (topik ' . $t . ')' : '');
        }
        return 'WA ' . ($this->configValue('group_name') ?: $this->configValue('group_jid', '-'));
    }

    /**
     * Apakah saluran ini menerima event dengan konteks $ctx?
     * $ctx: reseller_id, zone_id, ticket_type, priority, connection (lihat GroupNotifier::notify).
     * Filter tiket (types/priorities/zones) hanya diterapkan bila key-nya ada di $ctx.
     */
    public function matches(string $event, array $ctx): bool
    {
        if ($this->is_active === false || !$this->subscribes($event)) return false;

        $meta = \App\Services\GroupNotifier::eventCatalog()[$event] ?? null;
        if (!$meta) return false;

        $resellerId = isset($ctx['reseller_id']) && $ctx['reseller_id'] !== '' ? (int) $ctx['reseller_id'] : null;
        $conn       = $ctx['connection'] ?? null;

        if ($this->company_conn && $conn && $this->company_conn !== $conn) return false;

        if ($this->isReseller()) {
            if (empty($meta['reseller'])) return false;
            if ($resellerId === null || $resellerId !== (int) $this->reseller_id) return false;
        } elseif (!empty($meta['scoped'])) {
            $f     = (array) ($this->filters ?? []);
            $scope = $f['reseller_scope'] ?? 'all';
            if ($scope === 'isp' && $resellerId !== null) return false;
            if ($scope === 'reseller') {
                $ids = array_map('intval', (array) ($f['reseller_ids'] ?? []));
                if ($resellerId === null || !in_array($resellerId, $ids, true)) return false;
            }
        }

        $f = (array) ($this->filters ?? []);
        $checks = ['ticket_types' => 'ticket_type', 'priorities' => 'priority', 'zone_ids' => 'zone_id'];
        foreach ($checks as $filterKey => $ctxKey) {
            $allowed = array_values(array_filter((array) ($f[$filterKey] ?? []), fn ($v) => $v !== null && $v !== ''));
            if (!$allowed || !array_key_exists($ctxKey, $ctx)) continue;
            $val = $ctx[$ctxKey];
            if ($val === null || $val === '') return false;
            if (!in_array((string) $val, array_map('strval', $allowed), true)) return false;
        }

        return true;
    }
}
