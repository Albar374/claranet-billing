<?php

namespace App\AppModules\Peta;

use App\AppModules\Field;
use App\Models\Customer;
use App\Models\FiberLink;
use App\Models\JointBox;
use App\Models\NetworkRouter;
use App\Models\Odc;
use App\Models\Odp;
use App\Models\OltDevice;
use App\Models\Pop;
use App\Models\User;
use App\Models\Zone;
use Illuminate\Http\Request;

/**
 * Jaringan → Peta Jaringan (NetworkMapController::getData + gambar garis di view web).
 * Marker: POP, Router, OLT, ODC, ODP, JB/Closure, pelanggan ber-koordinat. Garis: POP→Router,
 * Router→OLT, OLT→ODC, ODC→ODP (disembunyikan bila pasangan sudah punya kabel fiber manual — sama
 * dengan web), kabel fiber manual (waypoints), ODP→pelanggan.
 * Tambahan aplikasi: filter lapisan (semua/infrastruktur/pelanggan), area (zona ODC/ODP/pelanggan),
 * status pelanggan, batas MAX_CUSTOMERS marker pelanggan. Edit topologi/kabel/KML tetap di web.
 */
class NetworkMapPage extends PetaPage
{
    public const LAYERS = ['all' => 'Semua', 'infra' => 'Infrastruktur saja', 'customers' => 'Pelanggan & ODP'];

    public function key(): string { return 'network-map'; }
    public function menuRoutes(): array { return ['network-map.index']; }
    public function title(): string { return 'Peta Jaringan'; }
    public function icon(): string { return 'fa-map-location-dot'; }

    public function filters(): array
    {
        return [
            Field::make('layer', 'Lapisan')->type('select')->options(self::LAYERS)->default('all'),
            Field::make('zone_id', 'Area / Zona')->type('select')
                ->options(fn () => Zone::orderBy('name')->pluck('name', 'id')->all()),
            Field::make('status', 'Status Pelanggan')->type('select')->options(CustomerMapPage::STATUS),
        ];
    }

    private static function pairKey(string $t1, $i1, string $t2, $i2): string
    {
        $a = "$t1-$i1"; $b = "$t2-$i2";
        return $a < $b ? "$a|$b" : "$b|$a";
    }

    public function blocks(User $user, Request $request): array
    {
        $layer = (string) $this->filterValue('layer', 'all');
        if (!isset(self::LAYERS[$layer])) $layer = 'all';
        $zone = $this->filterValue('zone_id');
        $showTopo = $layer !== 'customers';          // POP/Router/OLT/ODC/JB/kabel
        $showCust = $layer !== 'infra';

        $pops    = Pop::all();
        $routers = NetworkRouter::all();
        $olts    = OltDevice::all();
        $odcs    = Odc::when($zone !== null, fn ($q) => $q->where('zone_id', $zone))->get();
        $odps    = Odp::withCount('customers')->with('odc:id,name')->when($zone !== null, fn ($q) => $q->where('zone_id', $zone))->get();
        $jbs     = JointBox::all();
        $fibers  = FiberLink::all();

        $markers = []; $lines = []; $noCoord = [];
        $pos = ['pop' => [], 'router' => [], 'olt' => [], 'odc' => [], 'odp' => [], 'jb' => []];
        $off = fn ($m) => ($m->is_active !== null && !$m->is_active) ? ' · Nonaktif' : '';

        $put = function (string $type, $m, string $label, string $tone, string $icon, ?string $module, ?string $sub) use (&$markers, &$pos, &$noCoord, $off) {
            $c = self::coord($m->latitude, $m->longitude);
            $link = $module ? ['module' => $module, 'id' => (string) $m->id] : null;
            if (!$c) { $noCoord[] = ['title' => $m->name, 'subtitle' => $label, 'icon' => $icon, 'link' => $link]; return; }
            $pos[$type][$m->id] = $c;
            $markers[] = self::marker($c, (string) $m->name, trim($label . ($sub ? ' · ' . $sub : '') . $off($m)), $tone, $icon, $link);
        };

        if ($showTopo) {
            foreach ($pops as $p)    $put('pop', $p, 'POP', 'primary', 'fa-building', 'infra-pops', $p->address);
            foreach ($routers as $r) $put('router', $r, 'Router', 'warning', 'fa-route', 'infra-routers', $r->host);
            foreach ($olts as $o)    $put('olt', $o, 'OLT', 'success', 'fa-network-wired', 'olt-devices', null);
            foreach ($odcs as $o)    $put('odc', $o, 'ODC', 'info', 'fa-box-open', 'infra-odcs', $o->capacity ? 'kapasitas ' . $o->capacity : null);
            foreach ($jbs as $j)     $put('jb', $j, 'JB/Closure', 'neutral', 'fa-box', null, $j->notes);
        }
        foreach ($odps as $o) {
            $put('odp', $o, 'ODP', 'warning', 'fa-code-branch', 'infra-odps',
                trim(($o->odc?->name ? $o->odc->name . ' · ' : '') . ($o->customers_count ?? 0) . '/' . ($o->capacity ?: '?') . ' port'));
        }

        $fiberPairs = [];
        foreach ($fibers as $f) {
            if ($f->from_type && $f->to_type) $fiberPairs[self::pairKey($f->from_type, $f->from_id, $f->to_type, $f->to_id)] = true;
        }

        if ($showTopo) {
            foreach ($routers as $r) {
                if ($r->pop_id && isset($pos['pop'][$r->pop_id], $pos['router'][$r->id])) $lines[] = self::line($pos['pop'][$r->pop_id], $pos['router'][$r->id], 'primary');
            }
            foreach ($olts as $o) {
                if ($o->router_id && isset($pos['router'][$o->router_id], $pos['olt'][$o->id])) $lines[] = self::line($pos['router'][$o->router_id], $pos['olt'][$o->id], 'warning');
            }
            foreach ($odcs as $o) {
                if ($o->olt_device_id && isset($pos['olt'][$o->olt_device_id], $pos['odc'][$o->id])
                    && !isset($fiberPairs[self::pairKey('olt', $o->olt_device_id, 'odc', $o->id)])) {
                    $lines[] = self::line($pos['olt'][$o->olt_device_id], $pos['odc'][$o->id], 'success');
                }
            }
            foreach ($odps as $o) {
                if ($o->odc_id && isset($pos['odc'][$o->odc_id], $pos['odp'][$o->id])
                    && !isset($fiberPairs[self::pairKey('odc', $o->odc_id, 'odp', $o->id)])) {
                    $lines[] = self::line($pos['odc'][$o->odc_id], $pos['odp'][$o->id], 'info');
                }
            }
            // Kabel fiber manual: waypoints (>= 2 titik) atau garis lurus antar ujung ber-koordinat.
            $endpoint = fn ($t, $id) => $t ? ($pos[$t][$id] ?? null) : null;
            foreach ($fibers as $f) {
                $pts = [];
                if (is_array($f->waypoints) && count($f->waypoints) >= 2) {
                    foreach ($f->waypoints as $w) {
                        if (is_array($w) && ($c = self::coord($w[0] ?? ($w['lat'] ?? null), $w[1] ?? ($w['lng'] ?? null)))) $pts[] = $c;
                    }
                }
                if (count($pts) < 2) {
                    $a = $endpoint($f->from_type, $f->from_id); $b = $endpoint($f->to_type, $f->to_id);
                    if (!$a || !$b) continue;
                    $pts = [$a, $b];
                }
                $lines[] = array_filter(['points' => $pts, 'tone' => 'neutral', 'label' => $f->label ?: 'Kabel fiber'], fn ($v) => $v !== null);
            }
        }

        // Pelanggan ber-koordinat (NetworkMapController::getData: whereNotNull lat/lng).
        $custTotal = 0; $custConn = 0;
        if ($showCust) {
            $cq = Customer::whereNotNull('latitude')->whereNotNull('longitude')
                ->when($zone !== null, fn ($q) => $q->where('zone_id', $zone));
            $status = $this->filterValue('status');
            if ($status === 'isolir') $cq->where('service_status', 'isolir');
            elseif ($status !== null) $cq->where('status', $status)->where(fn ($w) => $w->whereNull('service_status')->orWhere('service_status', '!=', 'isolir'));
            $custTotal = (clone $cq)->count();
            $custConn = (clone $cq)->whereNotNull('odp_id')->count();
            $customers = $cq->with(['odp:id,name', 'package:id,name'])
                ->select(['id', 'name', 'latitude', 'longitude', 'status', 'service_status', 'odp_id', 'package_id', 'pppoe_username'])
                ->orderBy('id')->limit(self::MAX_CUSTOMERS)->get();
            foreach ($customers as $cu) {
                if (!($c = self::coord($cu->latitude, $cu->longitude))) continue;
                $st = CustomerMapPage::statusKey($cu);
                $markers[] = self::marker($c, $cu->name,
                    collect([CustomerMapPage::STATUS[$st] ?? ucfirst($st), $cu->package?->name, $cu->odp?->name ? 'ODP ' . $cu->odp->name : null])->filter()->implode(' · '),
                    CustomerMapPage::TONE[$st] ?? 'warning', 'fa-user', ['module' => 'customers', 'id' => (string) $cu->id]);
                if ($cu->odp_id && isset($pos['odp'][$cu->odp_id])) $lines[] = self::line($pos['odp'][$cu->odp_id], $c, 'neutral');
            }
        }

        $stats = [];
        if ($showTopo) {
            $stats[] = self::stat('POP', $pops->count(), 'fa-building', 'primary', null, ['module' => 'infra-pops']);
            $stats[] = self::stat('Router', $routers->count(), 'fa-route', 'warning', null, ['module' => 'infra-routers']);
            $stats[] = self::stat('OLT', $olts->count(), 'fa-network-wired', 'success', null, ['module' => 'olt-devices']);
            $stats[] = self::stat('ODC', $odcs->count(), 'fa-box-open', 'info', null, ['module' => 'infra-odcs']);
        }
        $stats[] = self::stat('ODP', $odps->count(), 'fa-code-branch', 'warning', null, ['module' => 'infra-odps']);
        if ($showTopo) {
            $stats[] = self::stat('JB/Closure', $jbs->count(), 'fa-box', 'neutral');
            $stats[] = self::stat('Kabel fiber', $fibers->count(), 'fa-wave-square', 'neutral');
        }
        if ($showCust) {
            $stats[] = self::stat('Pelanggan di peta', $custTotal, 'fa-users', 'primary');
            $stats[] = self::stat('Terhubung ODP', $custConn, 'fa-link', 'success');
        }

        return [
            ['type' => 'stats', 'items' => $stats],
            $custTotal > self::MAX_CUSTOMERS ? ['type' => 'text', 'tone' => 'warning',
                'text' => 'Menampilkan ' . self::num(self::MAX_CUSTOMERS) . ' dari ' . self::num($custTotal) . ' pelanggan. Pilih area/status atau lapisan "Infrastruktur saja" untuk mempersempit.'] : null,
            ['type' => 'map', 'title' => 'Peta Jaringan', 'height' => 520, 'fit' => true,
                'center' => ['lat' => -2.5, 'lng' => 118.0], 'zoom' => 5, 'markers' => $markers, 'lines' => $lines],
            ['type' => 'kv', 'title' => 'Legenda garis', 'items' => array_values(array_filter([
                $showTopo ? ['label' => 'POP → Router', 'display' => 'Ungu', 'tone' => 'primary'] : null,
                $showTopo ? ['label' => 'Router → OLT', 'display' => 'Oranye', 'tone' => 'warning'] : null,
                $showTopo ? ['label' => 'OLT → ODC', 'display' => 'Hijau', 'tone' => 'success'] : null,
                $showTopo ? ['label' => 'ODC → ODP', 'display' => 'Biru', 'tone' => 'info'] : null,
                $showTopo ? ['label' => 'Kabel fiber manual', 'display' => 'Abu-abu (berlabel)', 'tone' => 'neutral'] : null,
                $showCust ? ['label' => 'ODP → Pelanggan', 'display' => 'Abu-abu', 'tone' => 'neutral'] : null,
            ]))],
            $noCoord ? ['type' => 'list', 'title' => 'Perangkat tanpa koordinat (' . count($noCoord) . ')',
                'items' => array_slice(array_map(fn ($i) => array_filter($i, fn ($v) => $v !== null), $noCoord), 0, 50)] : null,
        ];
    }
}
