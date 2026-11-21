<?php

namespace App\AppModules\Jaringan;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Models\Customer;
use App\Models\OltDevice;
use App\Models\OnuData;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * OLT → ONU (OnuMonitorController): daftar ONU hasil sinkron terakhir (tabel onu_data, baca-saja)
 * dengan filter OLT/status/sinyal, detail optik & pelanggan tertaut. Aksi: tautkan pelanggan (DB saja)
 * dan sinkron ONU dari OLT (global, menghubungi OLT). Register/unregister/ganti SN/pindah PON/konfigurasi
 * ONU (perintah langsung ke OLT) tetap di WebView.
 */
class OnuModule extends JaringanModule
{
    public const WEAK_SIGNAL_DBM = -26.0;
    public const QUALITY = ['good' => 'Bagus', 'fair' => 'Cukup', 'poor' => 'Lemah', 'critical' => 'Kritis', 'unknown' => 'Tidak diketahui'];

    public function key(): string { return 'olt-onus'; }
    public function menuRoutes(): array { return ['onu.index']; }
    public function title(): string { return 'ONU'; }
    public function icon(): string { return 'fa-circle-nodes'; }

    /** Sama dengan OnuMonitorController::baseOnuQuery + applyOnuOrder (LEFT JOIN OLT, urut OLT/port/ONU). */
    public function query(User $user, Request $request): Builder
    {
        return OnuData::with(['oltDevice'])
            ->leftJoin('olt_devices', 'olt_devices.id', '=', 'onu_data.olt_device_id')
            ->select('onu_data.*', 'olt_devices.name as olt_name', 'olt_devices.brand as olt_brand')
            ->orderBy('olt_devices.name')
            ->orderByRaw("CAST(SUBSTRING_INDEX(onu_data.port, '/', 1) AS UNSIGNED)")
            ->orderByRaw("CAST(SUBSTRING_INDEX(SUBSTRING_INDEX(onu_data.port, '/', 2), '/', -1) AS UNSIGNED)")
            ->orderByRaw("CAST(SUBSTRING_INDEX(onu_data.port, '/', -1) AS UNSIGNED)")
            ->orderByRaw('CAST(onu_data.onu_id AS UNSIGNED)');
    }

    /** Urutan default = urutan web (OLT → port → ONU id). */
    public function defaultSort(): array { return []; }
    public function sortable(): array { return ['rx_power' => 'Sinyal RX', 'last_synced_at' => 'Sinkron terakhir']; }
    public function searchable(): array { return ['serial_number', 'description', 'onu_name', 'customer.name', 'customer.customer_id']; }

    private function oltOptions(): \Closure
    {
        return fn () => OltDevice::on('mysql')->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all();
    }

    public function filters(): array
    {
        return [
            Field::make('olt_id', 'OLT')->type('select')->options($this->oltOptions())
                ->apply(fn ($q, $v) => $q->where('onu_data.olt_device_id', (int) $v)),
            // Web: online/offline = kolom status, selain itu = phase.
            Field::make('status', 'Status')->type('select')->options([
                'online' => 'Online', 'offline' => 'Offline', 'los' => 'LOS', 'dyinggasp' => 'Dying Gasp',
                'working' => 'Working', 'authfailed' => 'Auth Failed', 'logging' => 'Logging', 'syncmib' => 'Sync MIB',
            ])->apply(fn ($q, $v) => in_array($v, ['online', 'offline'], true)
                ? $q->where('onu_data.status', $v)
                : $q->whereRaw('LOWER(onu_data.phase) = ?', [strtolower((string) $v)])),
            Field::make('signal', 'Sinyal Lemah')->type('toggle')
                ->apply(fn ($q, $v) => filter_var($v, FILTER_VALIDATE_BOOLEAN)
                    ? $q->whereNotNull('onu_data.rx_power')->where('onu_data.rx_power', '<', self::WEAK_SIGNAL_DBM) : null),
        ];
    }

    /** Pelanggan tertaut (olt_device_id + port + onu_id) di DB perusahaan aktif, fallback DB lawan — sama dengan web. */
    private static function linkedCustomer(Model $onu): ?Customer
    {
        if ($onu->relationLoaded('linkedCustomer')) return $onu->getRelation('linkedCustomer');
        $find = fn (string $conn) => Customer::on($conn)->with('zone')->where('olt_device_id', $onu->olt_device_id)
            ->where('olt_port', $onu->port)->where('olt_ont_id', $onu->onu_id)->first();
        $current = config('database.default');
        $other = $current === CompanyContext::CONNECTION_B ? CompanyContext::CONNECTION_A : CompanyContext::CONNECTION_B;
        $c = $find($current);
        if (!$c) {
            try { $c = $find($other); } catch (\Throwable) { $c = null; }
        }
        $onu->setRelation('linkedCustomer', $c);
        return $c;
    }

    private static function rx(?float $v): string
    {
        return $v === null ? '-' : number_format($v, 2, ',', '.') . ' dBm';
    }

    public function row(Model $model): array
    {
        $c = self::linkedCustomer($model);
        $online = $model->status === 'online';
        return [
            'id'       => $model->id,
            'title'    => $c?->name ?? ($model->clean_description ?: ($model->onu_name ?: $model->serial_number ?: 'ONU ' . $model->onu_id)),
            'subtitle' => ($model->olt_name ?? 'OLT tidak ditemukan') . ' · ' . $model->port . ':' . $model->onu_id . ($model->serial_number ? ' · ' . $model->serial_number : ''),
            'badge'    => ['label' => $online ? 'Online' : ($model->phase ?: ucfirst((string) $model->status ?: 'Offline')), 'tone' => $online ? 'success' : 'danger'],
            'meta'     => 'RX ' . self::rx($model->rx_power) . ($model->last_synced_at ? ' · ' . Field::formatDate($model->last_synced_at) : ''),
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('olt_name', 'OLT'),
            Field::make('port', 'Port'),
            Field::make('onu_id', 'ONU ID'),
            Field::make('serial_number', 'Serial Number'),
            Field::make('status', 'Status')->badge(['online' => 'success', 'offline' => 'danger']),
            Field::make('rx_power', 'RX')->display(fn ($v) => self::rx($v)),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('olt_name', 'OLT')->display(fn ($v) => $v ?: 'OLT tidak ditemukan'),
            Field::make('port', 'Port'),
            Field::make('onu_id', 'ONU ID'),
            Field::make('onu_name', 'Nama ONU'),
            Field::make('description', 'Deskripsi')->value(fn ($m) => $m->clean_description),
            Field::make('serial_number', 'Serial Number'),
            Field::make('mac_address', 'MAC Address'),
            Field::make('onu_type', 'Tipe ONU'),
            Field::make('status', 'Status')->badge(['online' => 'success', 'offline' => 'danger']),
            Field::make('phase', 'Phase'),
            Field::make('rx_power', 'RX Power (ONU)')->display(fn ($v) => self::rx($v)),
            Field::make('tx_power', 'TX Power (ONU)')->display(fn ($v) => self::rx($v)),
            Field::make('olt_rx', 'RX di OLT')->display(fn ($v) => self::rx($v)),
            Field::make('rx_quality', 'Kualitas Sinyal')->value(fn ($m) => $m->rx_quality)->display(fn ($v) => self::QUALITY[$v] ?? $v),
            Field::make('last_synced_at', 'Sinkron Terakhir')->type('datetime'),
        ];
    }

    public function detail(Model $model): array
    {
        $c = self::linkedCustomer($model);
        $out = ['fields' => $this->resolveFields($this->detailFields(), $model)];
        if ($c) {
            $out['sections'] = [[
                'title'  => 'Pelanggan Tertaut',
                'fields' => [
                    ['label' => 'Nama', 'value' => $c->name, 'display' => $c->name],
                    ['label' => 'ID Pelanggan', 'value' => $c->customer_id, 'display' => (string) $c->customer_id],
                    ['label' => 'Zona', 'value' => $c->zone?->name, 'display' => $c->zone?->name ?? '-'],
                    ['label' => 'PPPoE', 'value' => $c->pppoe_username, 'display' => $c->pppoe_username ?: '-'],
                ],
            ]];
        }
        return $out;
    }

    public function actions(): array
    {
        return [
            // DB saja: set olt_device_id/olt_port/olt_ont_id pelanggan (lepas tautan pelanggan lain di ONU ini).
            Action::make('link-customer', 'Tautkan ke Pelanggan')->route('onu.link-customer')->icon('fa-link')->tone('neutral')
                ->fields([Field::make('customer_id', 'Pelanggan')->type('select')->required()->remote()]),
            // Menghubungi OLT (job sinkron berjalan setelah respons).
            Action::make('sync', 'Sinkron ONU dari OLT')->route('onu.sync')->icon('fa-rotate')->global()->tone('warning')
                ->fields([Field::make('olt_id', 'OLT')->type('select')->options($this->oltOptions())->help('Kosongkan = semua OLT')])
                ->confirm('Ambil ulang data ONU dari OLT? Proses berjalan beberapa menit.'),
        ];
    }

    /** Sama dengan onu.customer-search: cari nama / ID pelanggan / PPPoE. */
    public function options(string $field, string $q): array
    {
        if ($field !== 'customer_id') return [];
        return Customer::query()
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('name', 'like', "%{$q}%")
                ->orWhere('customer_id', 'like', "%{$q}%")->orWhere('pppoe_username', 'like', "%{$q}%")))
            ->orderBy('name')->limit(30)->get(['id', 'name', 'customer_id'])
            ->map(fn ($c) => ['value' => $c->id, 'label' => $c->name . ($c->customer_id ? ' · ' . $c->customer_id : '')])->all();
    }
}
