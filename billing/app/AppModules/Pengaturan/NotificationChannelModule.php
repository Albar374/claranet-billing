<?php

namespace App\AppModules\Pengaturan;

use App\AppModules\Field;
use App\AppModules\Pengaturan\Support\GroupChannelKit;
use App\AppModules\Pengaturan\Support\GroupChannelModule;
use App\AppModules\Pengaturan\Support\PengaturanModule;
use App\Models\Reseller;
use App\Models\User;
use App\Models\WhatsappGateway;
use App\Models\Zone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Pengaturan → Notifikasi Grup (NotificationChannelController, route notification-channels.*).
 * Saluran grup Telegram / grup WhatsApp penerima notifikasi tiket & pemberitahuan (GroupNotifier).
 *
 * Input web admin: gateway ("gw:<id>" | "local:<sesi>"), filters[ticket_types|priorities|zone_ids|
 * reseller_scope|reseller_ids], options[overdue_hours|include_link], templates[event].
 * Saluran milik mitra (owner_type reseller) hanya bisa diubah dari portal mitra — di sini
 * cukup lihat, tes, aktif/nonaktif, hapus (sama dengan web).
 */
class NotificationChannelModule extends PengaturanModule
{
    use GroupChannelModule {
        formFields as groupFormFields;
        formValues as groupFormValues;
        filters as groupFilters;
        row as groupRow;
    }

    public const SCOPES = ['isp' => 'Hanya ISP (tanpa mitra)', 'all' => 'Semua (ISP + mitra)', 'reseller' => 'Mitra tertentu'];

    public function key(): string { return 'notification-channels'; }
    public function menuRoutes(): array { return ['notification-channels.index']; }
    public function title(): string { return 'Notifikasi Grup'; }
    public function icon(): string { return 'fa-bell'; }

    protected function eventCatalog(): array
    {
        return GroupChannelKit::catalog();
    }

    protected function ticketTypeOptions(): array
    {
        $c = \App\Http\Controllers\NotificationChannelController::class;
        return defined($c . '::TICKET_TYPES') ? constant($c . '::TICKET_TYPES') : GroupChannelKit::TICKET_TYPES;
    }

    protected function webRoute(string $kind): ?string
    {
        return in_array($kind, ['store', 'update', 'destroy', 'test', 'toggle'], true) ? 'notification-channels.' . $kind : null;
    }

    protected function scopedChannels(User $user): Builder
    {
        $class = GroupChannelKit::MODEL;
        return $class::query();
    }

    /** Saluran mitra: tidak bisa diubah / ganti template dari admin (web menolak update). */
    public function allows(string $ability, Model $model): bool
    {
        if (in_array($ability, ['edit', 'templates'], true)) {
            return ($model->owner_type ?? 'isp') !== 'reseller';
        }
        return true;
    }

    public function filters(): array
    {
        return array_merge($this->groupFilters(), [
            Field::make('owner', 'Pemilik')->type('select')->options(['isp' => 'ISP', 'reseller' => 'Mitra'])
                ->apply(fn ($q, $v) => $v === 'reseller'
                    ? $q->where($q->qualifyColumn('owner_type'), 'reseller')
                    : $q->where(fn ($w) => $w->whereNull('owner_type')->orWhere('owner_type', '!=', 'reseller'))),
        ]);
    }

    public function row(Model $m): array
    {
        $row = $this->groupRow($m);
        if (($m->owner_type ?? 'isp') === 'reseller') {
            $row['subtitle'] = 'Mitra ' . $this->resellerName($m->reseller_id) . ' · ' . $row['subtitle'];
        }
        return $row;
    }

    private array $resellerNames = [];

    private function resellerName(?int $id): string
    {
        if (!$id) return '-';
        if (!array_key_exists($id, $this->resellerNames)) {
            try {
                $this->resellerNames[$id] = (string) (Reseller::whereKey($id)->value('name') ?? ('#' . $id));
            } catch (\Throwable) {
                $this->resellerNames[$id] = '#' . $id;
            }
        }
        return $this->resellerNames[$id];
    }

    protected function scopeDetailLines(Model $m): array
    {
        $f = GroupChannelKit::arr($m, 'filters');
        $c = GroupChannelKit::cfg($m);
        $lines = [];
        if (($m->owner_type ?? 'isp') === 'reseller') {
            $lines[] = self::kitLine('Pemilik', 'Mitra ' . $this->resellerName($m->reseller_id) . ' (diubah dari portal mitra)');
        } else {
            $scope = (string) ($f['reseller_scope'] ?? 'isp');
            $lines[] = self::kitLine('Cakupan', self::SCOPES[$scope] ?? $scope);
            if ($scope === 'reseller') {
                $lines[] = self::kitLine('Mitra', implode(', ', array_map(fn ($id) => $this->resellerName((int) $id), (array) ($f['reseller_ids'] ?? []))) ?: '-');
            }
            $zones = array_map('intval', (array) ($f['zone_ids'] ?? []));
            $lines[] = self::kitLine('Zona', $zones ? implode(', ', $this->zoneOptionsFor($zones)) : 'Semua');
        }
        if ($m->type === 'whatsapp_group') {
            $gw = !empty($c['gateway_id']) ? WhatsappGateway::find($c['gateway_id']) : null;
            $lines[] = self::kitLine('Gateway', $gw ? $gw->name . ' (' . $gw->provider . ')' : 'Lokal' . (!empty($c['session_id']) ? ' — ' . $c['session_id'] : ' — sesi terhubung pertama'));
        }
        return $lines;
    }

    private function zoneOptionsFor(array $ids): array
    {
        try {
            return Zone::whereIn('id', $ids)->orderBy('name')->pluck('name')->all();
        } catch (\Throwable) {
            return array_map(fn ($i) => '#' . $i, $ids);
        }
    }

    // ── Form ─────────────────────────────────────────────────────────────────
    public function formFields(): array
    {
        $out = [];
        foreach ($this->groupFormFields() as $f) {
            if ($f->key() === 'group_pick') {
                $out[] = Field::make('gateway', 'Gateway WhatsApp')->type('select')->options(fn () => $this->gatewayOptions())
                    ->default('local:')->showIf('type', '=', 'whatsapp_group')
                    ->help('Kirim ke grup didukung gateway Lokal (Baileys) dan Fonnte.');
                $f = (clone $f)->help('Grup dari semua gateway yang mendukung grup (gateway ikut terpilih). Atau isi ID grup manual.');
            }
            $out[] = $f;
            if ($f->key() === 'priorities') {
                $out[] = Field::make('zone_ids', 'Filter Zona')->type('multiselect')
                    ->options(fn () => Zone::orderBy('name')->get(['id', 'name'])->map(fn ($z) => ['value' => $z->id, 'label' => $z->name])->all())
                    ->help('Kosong = semua zona.');
                $out[] = Field::make('reseller_scope', 'Cakupan Mitra')->type('select')->options(self::SCOPES)->default('isp')
                    ->help('Tiket/pemberitahuan dari pelanggan ISP saja, semua, atau mitra tertentu.');
                $out[] = Field::make('reseller_ids', 'Mitra')->type('multiselect')
                    ->options(fn () => Reseller::orderBy('name')->get(['id', 'name'])->map(fn ($r) => ['value' => $r->id, 'label' => $r->name])->all())
                    ->showIf('reseller_scope', '=', 'reseller');
            }
        }
        return $out;
    }

    public function formValues(Model $m): array
    {
        $f = GroupChannelKit::arr($m, 'filters');
        $c = GroupChannelKit::cfg($m);
        $gw = null;
        if ($m->type === 'whatsapp_group') {
            $gw = !empty($c['gateway_id']) ? 'gw:' . $c['gateway_id'] : 'local:' . ($c['session_id'] ?? '');
        }
        return array_merge($this->groupFormValues($m), [
            'gateway'        => $gw,
            'zone_ids'       => array_values(array_map('intval', (array) ($f['zone_ids'] ?? []))),
            'reseller_scope' => (string) ($f['reseller_scope'] ?? 'isp'),
            'reseller_ids'   => array_values(array_map('intval', (array) ($f['reseller_ids'] ?? []))),
        ]);
    }

    /** Input datar → bentuk form web admin (NotificationChannelController::validated). */
    protected function mapInput(array $flat, array $data, ?Model $m): array
    {
        $cur = $m ? $this->formValues($m) : [];
        $get = fn (string $k, $def = null) => array_key_exists($k, $data) ? $data[$k] : ($cur[$k] ?? $def);
        $ids = fn ($v) => array_values(array_filter(array_map(fn ($x) => is_numeric($x) ? (int) $x : null, (array) ($v ?? []))));

        $gateway = (string) ($data['_gateway_pick'] ?? '') ?: (string) ($get('gateway', 'local:') ?? 'local:');
        $scope = (string) ($get('reseller_scope', 'isp') ?: 'isp');

        $input = [
            'name'       => $flat['name'],
            'type'       => $flat['type'],
            'chat_id'    => $flat['chat_id'],
            'thread_id'  => $flat['thread_id'],
            'gateway'    => $flat['type'] === 'whatsapp_group' ? $gateway : null,
            'group_jid'  => $flat['group_jid'],
            'group_name' => $flat['group_name'],
            'events'     => $flat['events'],
            'filters'    => [
                'ticket_types'   => $flat['ticket_types'],
                'priorities'     => $flat['priorities'],
                'zone_ids'       => $ids($get('zone_ids', [])),
                'reseller_scope' => $scope,
                'reseller_ids'   => $scope === 'reseller' ? $ids($get('reseller_ids', [])) : [],
            ],
            'options'    => ['overdue_hours' => $flat['overdue_hours'], 'include_link' => $flat['include_link']],
            'is_active'  => $flat['is_active'],
        ];
        if (isset($flat['bot_token'])) $input['bot_token'] = $flat['bot_token'];
        if (array_key_exists('templates', $flat)) $input['templates'] = $flat['templates'];

        return $input;
    }

    /** Opsi gateway: WhatsappGateway (non-qiscus) + sesi gateway lokal — sama dengan form web. */
    private function gatewayOptions(): array
    {
        $opts = [];
        foreach (WhatsappGateway::where('provider', '!=', 'qiscus')->orderByDesc('is_default')->orderBy('name')->get() as $gw) {
            $opts[] = ['value' => 'gw:' . $gw->id, 'label' => $gw->name . ' (' . $gw->provider . ')'
                . ($gw->is_active ? '' : ' — nonaktif') . (GroupChannelKit::supportsGroups($gw) ? '' : ' — tidak mendukung grup')];
        }
        $opts[] = ['value' => 'local:', 'label' => 'Lokal — sesi terhubung pertama'];
        foreach ($this->localSessions() as $s) {
            $sid = (string) ($s['id'] ?? '');
            if ($sid === '') continue;
            $opts[] = ['value' => 'local:' . $sid, 'label' => 'Lokal — ' . $sid . (!empty($s['phone']) ? ' (' . $s['phone'] . ')' : '') . ' · ' . ($s['status'] ?? '?')];
        }
        return $opts;
    }

    /** Sesi gateway lokal (timeout pendek, cache 60 dtk). */
    private function localSessions(): array
    {
        return Cache::remember('grpnotif:wa-sessions', 60, function () {
            try {
                $url = rtrim((string) config('services.wa_gateway.url', 'http://localhost:3001'), '/');
                $r = Http::withHeaders(['x-api-key' => (string) config('services.wa_gateway.key', '')])
                    ->timeout(2)->connectTimeout(2)->get($url . '/status');
                return array_values(array_filter((array) ($r->json('sessions') ?? []), 'is_array'));
            } catch (\Throwable) {
                return [];
            }
        });
    }

    /** Grup dari gateway lokal (sesi default) + gateway aktif yang mendukung grup (maks 5). */
    protected function waGroupPickOptions(string $q): array
    {
        $out = [];
        if (GroupChannelKit::supportsGroups(null)) {
            $out = array_merge($out, GroupChannelKit::waGroupOptions(null, null, 'local',
                fn ($g) => $g['id'] . '|local:|' . ($g['name'] ?? ''), ' · Lokal'));
        }
        $gws = WhatsappGateway::where('is_active', true)->where('provider', '!=', 'qiscus')->where('provider', '!=', 'local')
            ->orderByDesc('is_default')->orderBy('name')->limit(5)->get();
        foreach ($gws as $gw) {
            if (!GroupChannelKit::supportsGroups($gw)) continue;
            $out = array_merge($out, GroupChannelKit::waGroupOptions($gw, null, 'gw' . $gw->id . ':' . sha1((string) $gw->updated_at),
                fn ($g) => $g['id'] . '|gw:' . $gw->id . '|' . ($g['name'] ?? ''), ' · ' . $gw->name));
        }
        return $out;
    }
}
