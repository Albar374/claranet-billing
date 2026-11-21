<?php

namespace App\AppModules\JaringanLive;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Http\Controllers\GenieacsController;
use App\Models\Customer;
use App\Models\Setting;
use App\Models\User;
use App\Services\GenieacsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * GenieACS (GenieacsController::index + devices): status server (ping seperti tombol status web),
 * daftar perangkat TR-069 dari aksi `devices` web (cache 2 menit + auto-link PPPoE, sama dengan web),
 * pencarian lintas field (client-side di web), "Live" = refresh cache. Aksi → route web:
 * Sync TR-069, Reboot, Refresh parameter, Factory reset, Hapus, Tautkan pelanggan, Set WiFi pelanggan.
 * Server tak terjangkau → blok peringatan "Tidak bisa terhubung ke GenieACS" (bukan 500).
 */
class GenieacsPage extends LivePage
{
    public function key(): string { return 'genieacs'; }
    public function menuRoutes(): array { return ['genieacs.index']; }
    public function title(): string { return 'GenieACS'; }
    public function icon(): string { return 'fa-satellite-dish'; }

    public function filters(): array
    {
        return [
            Field::make('q', 'Cari')->placeholder('ID, serial, ID PPPoE, IP, pelanggan'),
            Field::make('link', 'Tautan')->type('select')->options(['linked' => 'Tertaut pelanggan', 'unlinked' => 'Belum tertaut']),
            Field::make('live', 'Ambil live (abaikan cache)')->type('toggle')->default(false),
        ];
    }

    private function uiUrl(): string
    {
        return Setting::get('genieacs_scheme', 'http') . '://' . Setting::get('genieacs_host', '127.0.0.1') . ':' . Setting::get('genieacs_ui_port', '3000');
    }

    /** Payload devices() web (limit=100 seperti halaman web → kunci cache sama). */
    private function loadDevices(bool $live): array
    {
        $req = Request::create('/genieacs/devices', 'GET', array_filter(['limit' => 100, 'refresh' => $live ? 1 : null]));
        $res = app(GenieacsController::class)->devices($req);
        return $res->getData(true);
    }

    public function blocks(User $user, Request $request): array
    {
        $online = false;
        try {
            $online = (new GenieacsService())->ping();
        } catch (\Throwable) {
        }
        $blocks = [];
        if (!$online) {
            return [
                ['type' => 'stats', 'items' => [
                    ['label' => 'Status', 'value' => 0, 'display' => 'Tidak Terhubung', 'icon' => 'fa-plug', 'tone' => 'danger'],
                ]],
                self::warn('Tidak bisa terhubung ke GenieACS. URL: ' . $this->uiUrl() . "\nPeriksa konfigurasi GenieACS (host/port NBI) di web."),
            ];
        }

        try {
            $d = $this->loadDevices((bool) $this->filterValue('live'));
        } catch (\Throwable $e) {
            return [self::warn('Tidak bisa mengambil perangkat dari GenieACS: ' . $e->getMessage())];
        }
        $all = collect($d['devices'] ?? []);
        $linked = $all->filter(fn ($x) => !empty($x['customer_db_id']))->count();

        // Cari lintas field (sama dengan filter client-side halaman web).
        $rows = $all;
        if (($q = mb_strtolower(trim((string) $this->filterValue('q', '')))) !== '') {
            $rows = $rows->filter(function ($x) use ($q) {
                foreach (['id', 'serial', 'pppoe_user', 'pppoe_ip', 'ip_wan', 'customer_name', 'customer_uid', 'model', 'ssid'] as $k) {
                    if (str_contains(mb_strtolower((string) ($x[$k] ?? '')), $q)) return true;
                }
                return false;
            });
        }
        $link = $this->filterValue('link');
        if ($link === 'linked') $rows = $rows->filter(fn ($x) => !empty($x['customer_db_id']));
        if ($link === 'unlinked') $rows = $rows->filter(fn ($x) => empty($x['customer_db_id']));
        $rows = $rows->values();
        $shown = $rows->take(self::MAX_ROWS);

        $blocks[] = ['type' => 'stats', 'items' => [
            ['label' => 'Status', 'value' => 1, 'display' => 'Terhubung', 'icon' => 'fa-circle-check', 'tone' => 'success'],
            ['label' => 'Perangkat', 'value' => $all->count(), 'display' => self::num($all->count()), 'icon' => 'fa-satellite-dish', 'tone' => 'primary'],
            ['label' => 'Tertaut Pelanggan', 'value' => $linked, 'display' => self::num($linked), 'icon' => 'fa-link', 'tone' => 'info'],
            ['label' => 'Belum Tertaut', 'value' => $all->count() - $linked, 'display' => self::num($all->count() - $linked), 'icon' => 'fa-link-slash', 'tone' => 'warning'],
        ]];
        $blocks[] = self::info(!empty($d['cached']) ? 'Data dari cache · ' . ($d['cached_at'] ?? '') . ' (aktifkan "Ambil live" untuk data terbaru).' : 'Data langsung dari GenieACS.', 'neutral');
        $blocks[] = ['type' => 'list', 'title' => 'Perangkat TR-069', 'empty' => 'Belum ada perangkat.',
            'items' => $shown->map(fn ($x) => [
                'title'    => trim(($x['manufacturer'] !== '-' ? $x['manufacturer'] . ' ' : '') . ($x['model'] !== '-' ? $x['model'] : $x['model_class'])) ?: $x['id'],
                'subtitle' => 'SN ' . $x['serial'] . ' · PPPoE ' . $x['pppoe_user'] . ' · IP ' . ($x['pppoe_ip'] !== '-' ? $x['pppoe_ip'] : $x['ip_wan']),
                'meta'     => 'RX ' . $x['rx_power'] . ' · SSID ' . $x['ssid'] . ' · Inform ' . $x['last_inform'] . "\nID: " . $x['id'],
                'badge'    => !empty($x['customer_db_id'])
                    ? ['label' => $x['customer_name'], 'tone' => 'success']
                    : ['label' => 'Belum tertaut', 'tone' => 'neutral'],
                'icon'     => 'fa-satellite-dish',
            ] + (!empty($x['customer_db_id']) ? ['link' => ['module' => 'customers', 'id' => (string) $x['customer_db_id']]] : []))->all(),
        ];
        $blocks[] = self::truncNote($rows->count(), $shown->count());
        $blocks[] = ['type' => 'actions', 'items' => ['sync-pppoe', 'link-customer', 'set-wifi', 'reboot', 'refresh-device']];

        return $blocks;
    }

    /** Opsi perangkat dari cache daftar web (tanpa memanggil GenieACS lagi). */
    private function acsDeviceOptions(): array
    {
        $cached = Cache::get('genieacs_devices_' . md5('|100|0'));
        $opts = [];
        foreach (($cached['devices'] ?? []) as $x) {
            $opts[$x['id']] = $x['id'] . ' · ' . ($x['pppoe_user'] !== '-' ? $x['pppoe_user'] : $x['serial']) . (!empty($x['customer_name']) ? ' · ' . $x['customer_name'] : '');
        }
        return $opts;
    }

    private function deviceIdField(): Field
    {
        return Field::make('device_id', 'Perangkat')->type('select')->remote()->required()
            ->help('Cari ID / PPPoE / serial perangkat (dari daftar).');
    }

    public function options(string $field, string $q): array
    {
        if ($field === 'device_id') {
            $out = [];
            foreach ($this->acsDeviceOptions() as $v => $l) {
                if ($q === '' || mb_stripos($l, $q) !== false) $out[] = ['value' => (string) $v, 'label' => $l];
            }
            return array_slice($out, 0, 50);
        }
        if ($field === 'customer_id') {
            // Sama dengan GenieacsController::customerSearch (cakupan zona/reseller aman).
            $sz = safe_zone_ids(); $sr = safe_reseller_ids();
            return Customer::query()
                ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w->where('name', 'like', "%$q%")
                    ->orWhere('customer_id', 'like', "%$q%")->orWhere('pppoe_username', 'like', "%$q%")))
                ->when($sz !== null, fn ($query) => $query->where(fn ($w) => $w
                    ->where(fn ($i) => $i->whereNull('reseller_id')->whereIn('zone_id', $sz))
                    ->orWhere(fn ($i) => $i->whereNotNull('reseller_id')->whereIn('reseller_id', $sr ?? []))))
                ->orderBy('name')->limit(20)->get(['id', 'customer_id', 'name', 'pppoe_username'])
                ->map(fn ($c) => ['value' => (string) $c->id, 'label' => $c->name . ' (' . $c->customer_id . ($c->pppoe_username ? ' · ' . $c->pppoe_username : '') . ')'])
                ->all();
        }
        return [];
    }

    /** Nilai isian aksi dari body request (root JSON atau `data:{}`). */
    private function payloadValue(string $key): mixed
    {
        $r = $this->request ?? request();
        return $r->input("data.$key", $r->input($key));
    }

    private function deviceAction(string $key, string $label, string $route, string $icon, string $tone, string $confirm): Action
    {
        return Action::make($key, $label)->route($route)->icon($icon)->tone($tone)->global()->confirm($confirm)
            ->fields([$this->deviceIdField()])
            ->input(fn ($m, array $data) => ['id' => (string) ($data['device_id'] ?? '')]);
    }

    public function actions(): array
    {
        return [
            Action::make('sync-pppoe', 'Sync TR-069')->route('genieacs.sync-pppoe')->icon('fa-wand-magic-sparkles')->global()
                ->confirm('Tautkan otomatis semua pelanggan ber-PPPoE yang belum tertaut ke perangkat GenieACS yang cocok?'),
            Action::make('link-customer', 'Tautkan Pelanggan')->route('genieacs.link-customer')->icon('fa-link')->global()
                ->fields([
                    $this->deviceIdField(),
                    Field::make('customer_id', 'Pelanggan')->type('select')->remote()->help('Kosongkan untuk melepas tautan.'),
                ])
                ->input(fn ($m, array $data) => ['device_id' => (string) ($data['device_id'] ?? ''), 'customer_id' => ($data['customer_id'] ?? null) ?: null]),
            Action::make('set-wifi', 'Set WiFi Pelanggan')->route('genieacs.set-wifi')->icon('fa-wifi')->global()
                ->fields([
                    Field::make('customer_id', 'Pelanggan')->type('select')->remote()->required(),
                    Field::make('ssid', 'SSID')->required()->max(32),
                    Field::make('password', 'Password WiFi')->required()->min(8)->max(64),
                ])
                ->params(fn () => [(int) $this->payloadValue('customer_id')]),
            $this->deviceAction('reboot', 'Reboot', 'genieacs.reboot', 'fa-power-off', 'warning', 'Reboot perangkat ini?'),
            $this->deviceAction('refresh-device', 'Refresh Parameter', 'genieacs.refresh', 'fa-rotate', 'neutral', 'Minta perangkat mengirim ulang parameternya?'),
            $this->deviceAction('factory-reset', 'Factory Reset', 'genieacs.factory-reset', 'fa-triangle-exclamation', 'danger', 'Factory reset perangkat? Semua konfigurasi ONT akan hilang.'),
            $this->deviceAction('delete', 'Hapus Perangkat', 'genieacs.delete', 'fa-trash', 'danger', 'Hapus perangkat dari GenieACS?')->method('DELETE'),
        ];
    }
}
