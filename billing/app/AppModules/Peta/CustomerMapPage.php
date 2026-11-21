<?php

namespace App\AppModules\Peta;

use App\AppModules\Field;
use App\Models\Customer;
use App\Models\Odc;
use App\Models\Odp;
use App\Models\Package;
use App\Models\Reseller;
use App\Models\User;
use App\Models\Zone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Pelanggan → Map Pelanggan (CustomerController::map). Sama dengan web: semua pelanggan ber-koordinat
 * (termasuk pelanggan reseller), ODP & ODC aktif ber-koordinat, garis pelanggan→ODP dan ODP→ODC.
 * Warna marker per status (Aktif hijau, Isolir merah, Off Sementara biru, Off Permanen abu).
 * Tambahan aplikasi: filter status/paket/reseller/area + batas MAX_CUSTOMERS marker.
 * Status online PPPoE (web: polling MikroTik) tidak dimuat — tidak menghubungi perangkat.
 */
class CustomerMapPage extends PetaPage
{
    public const STATUS = ['active' => 'Aktif', 'isolir' => 'Isolir', 'off_sementara' => 'Off Sementara', 'inactive' => 'Off Permanen'];
    public const TONE = ['active' => 'success', 'isolir' => 'danger', 'off_sementara' => 'info', 'inactive' => 'neutral'];
    private const LIST_NO_COORD = 20;

    public function key(): string { return 'customers-map'; }
    public function menuRoutes(): array { return ['customers.map']; }
    public function title(): string { return 'Map Pelanggan'; }
    public function icon(): string { return 'fa-map-marked-alt'; }

    public function filters(): array
    {
        return [
            Field::make('status', 'Status')->type('select')->options(self::STATUS),
            Field::make('package_id', 'Paket')->type('select')
                ->options(fn () => Package::orderBy('name')->pluck('name', 'id')->all()),
            Field::make('reseller', 'Pemilik')->type('select')
                ->options(fn () => ['isp' => 'ISP (non-reseller)'] + Reseller::orderBy('name')->pluck('name', 'id')->all()),
            Field::make('zone_id', 'Area / Zona')->type('select')
                ->options(fn () => Zone::orderBy('name')->pluck('name', 'id')->all()),
            Field::make('infra', 'Tampilkan ODP/ODC')->type('toggle')->default(true),
        ];
    }

    /** Status efektif: isolir (service_status) mengalahkan kolom status — sama dengan daftar pelanggan. */
    public static function statusKey(Customer $c): string
    {
        return $c->service_status === 'isolir' ? 'isolir' : (string) $c->status;
    }

    /** Filter status/paket/reseller/zona (tanpa syarat koordinat). */
    private function filtered(): Builder
    {
        $q = Customer::query();
        $status = $this->filterValue('status');
        if ($status === 'isolir') $q->where('service_status', 'isolir');
        elseif ($status !== null) $q->where('status', $status)->where(fn ($w) => $w->whereNull('service_status')->orWhere('service_status', '!=', 'isolir'));
        if (($pkg = $this->filterValue('package_id')) !== null) $q->where('package_id', $pkg);
        if (($zone = $this->filterValue('zone_id')) !== null) $q->where('zone_id', $zone);
        $res = $this->filterValue('reseller');
        if ($res === 'isp') $q->whereNull('reseller_id');
        elseif ($res !== null) $q->where('reseller_id', $res);
        return $q;
    }

    /** Syarat koordinat CustomerController::map. */
    private static function withCoords(Builder $q): Builder
    {
        return $q->whereNotNull('latitude')->whereNotNull('longitude')
            ->where('latitude', '!=', '')->where('longitude', '!=', '');
    }

    public function blocks(User $user, Request $request): array
    {
        $base = $this->filtered();
        $mapQ = self::withCoords(clone $base);
        $total = (clone $mapQ)->count();

        // Jumlah per status (pelanggan di peta).
        $counts = array_fill_keys(array_keys(self::STATUS), 0);
        $counts['isolir'] = (clone $mapQ)->where('service_status', 'isolir')->count();
        (clone $mapQ)->where(fn ($w) => $w->whereNull('service_status')->orWhere('service_status', '!=', 'isolir'))
            ->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status')
            ->each(function ($n, $s) use (&$counts) { $counts[$s] = ($counts[$s] ?? 0) + (int) $n; });

        $customers = (clone $mapQ)->with(['package:id,name', 'zone:id,name'])
            ->select(['id', 'customer_id', 'name', 'latitude', 'longitude', 'status', 'service_status', 'package_id', 'zone_id', 'odp_id', 'pppoe_username', 'reseller_id'])
            ->orderBy('id')->limit(self::MAX_CUSTOMERS)->get();

        $showInfra = $this->boolFilter('infra', true);
        $zone = $this->filterValue('zone_id');
        $odcs = $odps = collect();
        if ($showInfra) {
            $odcs = Odc::where('is_active', true)->whereNotNull('latitude')->whereNotNull('longitude')
                ->when($zone !== null, fn ($q) => $q->where('zone_id', $zone))->get(['id', 'name', 'address', 'latitude', 'longitude']);
            $odps = Odp::where('is_active', true)->whereNotNull('latitude')->whereNotNull('longitude')
                ->when($zone !== null, fn ($q) => $q->where('zone_id', $zone))->get(['id', 'name', 'address', 'latitude', 'longitude', 'odc_id']);
        }

        $markers = []; $lines = [];
        $odcPos = []; $odpPos = [];
        foreach ($odcs as $o) {
            if (!($c = self::coord($o->latitude, $o->longitude))) continue;
            $odcPos[$o->id] = $c;
            $markers[] = self::marker($c, $o->name, trim('ODC' . ($o->address ? ' · ' . $o->address : '')), 'primary', 'fa-box-open', ['module' => 'infra-odcs', 'id' => (string) $o->id]);
        }
        foreach ($odps as $o) {
            if (!($c = self::coord($o->latitude, $o->longitude))) continue;
            $odpPos[$o->id] = $c;
            $markers[] = self::marker($c, $o->name, trim('ODP' . ($o->address ? ' · ' . $o->address : '')), 'warning', 'fa-code-branch', ['module' => 'infra-odps', 'id' => (string) $o->id]);
            if (isset($odcPos[$o->odc_id])) $lines[] = self::line($c, $odcPos[$o->odc_id], 'info');
        }
        foreach ($customers as $cu) {
            if (!($c = self::coord($cu->latitude, $cu->longitude))) continue;
            $st = self::statusKey($cu);
            $markers[] = self::marker($c, $cu->name,
                collect([self::STATUS[$st] ?? ucfirst($st), $cu->package?->name, $cu->zone?->name, $cu->pppoe_username])->filter()->implode(' · '),
                self::TONE[$st] ?? 'warning', 'fa-user', ['module' => 'customers', 'id' => (string) $cu->id]);
            if ($cu->odp_id && isset($odpPos[$cu->odp_id])) $lines[] = self::line($odpPos[$cu->odp_id], $c, 'neutral');
        }

        $noCoordQ = (clone $base)->where(fn ($w) => $w->whereNull('latitude')->orWhereNull('longitude')->orWhere('latitude', '')->orWhere('longitude', ''));
        $noCoordTotal = (clone $noCoordQ)->count();
        $noCoord = $noCoordQ->with('zone:id,name')->orderByDesc('id')->limit(self::LIST_NO_COORD)->get(['id', 'customer_id', 'name', 'status', 'service_status', 'zone_id']);

        $stats = [self::stat('Pelanggan di peta', $total, 'fa-map-marker-alt', 'primary')];
        foreach (self::STATUS as $k => $label) {
            $stats[] = self::stat($label, $counts[$k] ?? 0, 'fa-circle', self::TONE[$k], null, ['module' => 'customers', 'f' => ['status' => $k, 'include_reseller' => true]]);
        }
        if ($showInfra) {
            $stats[] = self::stat('ODP', count($odpPos), 'fa-code-branch', 'warning', null, ['module' => 'infra-odps', 'f' => ['status' => 'active']]);
            $stats[] = self::stat('ODC', count($odcPos), 'fa-box-open', 'primary', null, ['module' => 'infra-odcs', 'f' => ['status' => 'active']]);
        }
        $stats[] = self::stat('Tanpa koordinat', $noCoordTotal, 'fa-location-crosshairs', 'neutral');

        return [
            ['type' => 'stats', 'items' => $stats],
            $total > self::MAX_CUSTOMERS ? ['type' => 'text', 'tone' => 'warning',
                'text' => 'Menampilkan ' . self::num(self::MAX_CUSTOMERS) . ' dari ' . self::num($total) . ' pelanggan. Gunakan filter status/paket/reseller/area untuk mempersempit.'] : null,
            ['type' => 'map', 'title' => 'Peta Pelanggan', 'height' => 480, 'fit' => true,
                'center' => ['lat' => -2.5, 'lng' => 118.0], 'zoom' => 5, 'markers' => $markers, 'lines' => $lines],
            ['type' => 'kv', 'title' => 'Legenda', 'items' => [
                ['label' => 'Aktif', 'display' => 'Hijau', 'tone' => 'success'],
                ['label' => 'Isolir', 'display' => 'Merah', 'tone' => 'danger'],
                ['label' => 'Off Sementara', 'display' => 'Biru', 'tone' => 'info'],
                ['label' => 'Off Permanen', 'display' => 'Abu-abu', 'tone' => 'neutral'],
                ['label' => 'ODP / ODC', 'display' => 'Kuning / Ungu', 'tone' => 'warning'],
            ]],
            $noCoordTotal > 0 ? ['type' => 'list', 'title' => 'Belum ada koordinat (' . self::num($noCoordTotal) . ')',
                'items' => $noCoord->map(fn ($c) => [
                    'title' => $c->name,
                    'subtitle' => trim(($c->customer_id ?: '') . ($c->zone?->name ? ' · ' . $c->zone->name : ''), ' ·') ?: null,
                    'badge' => ['label' => self::STATUS[self::statusKey($c)] ?? ucfirst((string) $c->status), 'tone' => self::TONE[self::statusKey($c)] ?? 'neutral'],
                    'icon' => 'fa-user', 'link' => ['module' => 'customers', 'id' => (string) $c->id],
                ])->all()] : null,
        ];
    }
}
