<?php

namespace App\AppModules\Portal;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Models\MikrotikDevice;
use App\Models\OltDevice;
use App\Models\RelocationTicket;
use App\Models\User;
use App\Models\Zone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Teknisi → Tiket Relokasi (relocationTickets + relocation-ticket-show): tiket milik teknisi
 * (technician_id / technician_ids) berstatus pending/in_progress. Aksi: simpan data aktivasi ulang
 * (OLT/ODP/Zona/MikroTik), provisioning OLT & MikroTik, unggah foto lapangan (field_photos[], banyak
 * sekaligus), selesaikan (alamat + titik GPS baru).
 */
class TkRelocationModule extends TeknisiBase
{
    public const STATUS = ['pending' => 'Pending', 'in_progress' => 'Dalam Proses', 'done' => 'Selesai', 'cancelled' => 'Dibatalkan'];
    public const STATUS_TONE = ['pending' => 'warning', 'in_progress' => 'info', 'done' => 'success', 'cancelled' => 'neutral'];

    public function key(): string { return 'tk-relocation'; }
    public function menuRoutes(): array { return ['teknisi.tickets.relocation']; }
    public function title(): string { return 'Tiket Relokasi'; }
    public function icon(): string { return 'fa-map-location-dot'; }

    public function query(User $user, Request $request): Builder
    {
        $q = RelocationTicket::with(['customer.package', 'newOltDevice', 'newOdp', 'newMikrotik', 'newZone'])
            ->where(fn ($w) => $w->where('technician_id', $user->id)->orWhereJsonContains('technician_ids', $user->id));
        if ($this->isListing($request)) $q->whereIn('status', ['pending', 'in_progress']);
        if (($s = $this->takeSearch($request)) !== '') {
            $q->where(fn ($w) => $w->whereHas('customer', fn ($c) => $c->where('name', 'like', "%$s%")->orWhere('customer_id', 'like', "%$s%"))
                ->orWhere('ticket_number', 'like', "%$s%"));
        }
        return $q;
    }

    public function searchable(): array { return ['ticket_number']; }
    public function defaultSort(): array { return ['created_at', 'desc']; }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => $model->ticket_number . ' · ' . ($model->customer?->name ?? '-'),
            'subtitle' => $model->new_address ?: $model->old_address,
            'badge'    => self::badgeOf(self::STATUS, self::STATUS_TONE, $model->status),
            'meta'     => collect([$model->customer?->customer_id, Field::formatDate($model->created_at)])->filter()->implode(' · '),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('ticket_number', 'No. Tiket'),
            Field::make('status', 'Status')->type('select')->options(self::STATUS)->badge(self::STATUS_TONE),
            Field::make('customer', 'Pelanggan')->value(fn ($m) => $m->customer ? $m->customer->name . ' (' . $m->customer->customer_id . ')' : null),
            Field::make('customer_phone', 'WhatsApp')->type('phone')->value(fn ($m) => $m->customer?->whatsapp),
            Field::make('package', 'Paket')->value(fn ($m) => $m->customer?->package?->name),
            Field::make('old_address', 'Alamat Lama')->type('textarea'),
            Field::make('old_location', 'Lokasi Lama')->type('location')->value(fn ($m) => self::latLng($m->old_latitude, $m->old_longitude)),
            Field::make('new_address', 'Alamat Baru')->type('textarea'),
            Field::make('new_location', 'Lokasi Baru')->type('location')->value(fn ($m) => self::latLng($m->new_latitude, $m->new_longitude)),
            Field::make('new_olt', 'OLT Baru')->value(fn ($m) => $m->move_olt ? collect([$m->newOltDevice?->name, $m->new_olt_port, $m->new_olt_ont_id ? 'ONT ' . $m->new_olt_ont_id : null, $m->new_olt_sn])->filter()->implode(' · ') : null),
            Field::make('new_odp', 'ODP Baru')->value(fn ($m) => $m->move_odp ? $m->newOdp?->name : null),
            Field::make('new_zone', 'Zona Baru')->value(fn ($m) => $m->move_zone ? $m->newZone?->name : null),
            Field::make('new_mikrotik', 'MikroTik Baru')->value(fn ($m) => $m->move_mikrotik ? collect([$m->newMikrotik?->name, $m->new_pppoe_username, $m->new_ip_address])->filter()->implode(' · ') : null),
            Field::make('new_house_photo', 'Foto Rumah Baru')->type('image')->value(fn ($m) => self::photo($m->new_house_photo)),
            Field::make('field_photos', 'Foto Lapangan')->type('image')->multiple()
                ->value(fn ($m) => collect($m->field_photos ?? [])->filter(fn ($p) => is_string($p) && $p !== '')->map(fn ($p) => ['url' => self::photo($p), 'value' => $p])->values()->all()),
            Field::make('notes', 'Catatan')->type('textarea'),
            Field::make('olt_provisioned_at', 'OLT diprovisioning')->type('datetime'),
            Field::make('mikrotik_provisioned_at', 'MikroTik diprovisioning')->type('datetime'),
            Field::make('created_at', 'Dibuat')->type('datetime'),
            Field::make('completed_at', 'Selesai')->type('datetime'),
        ];
    }

    private function scoped(string $model): \Closure
    {
        return function () use ($model) {
            $rid = $this->user ? self::resellerIdOf($this->user) : null;
            return $model::where('is_active', true)->when($rid !== null, fn ($q) => $q->where('reseller_id', $rid))
                ->orderBy('name')->pluck('name', 'id')->all();
        };
    }

    public function actions(): array
    {
        $open = fn ($m) => $m && !in_array($m->status, ['done', 'cancelled'], true);
        $activate = $this->prefill([
            Field::make('move_olt', 'Pindah OLT')->type('toggle'),
            Field::make('new_olt_device_id', 'OLT Baru')->type('select')->options($this->scoped(OltDevice::class))->showIf('move_olt', '=', true),
            Field::make('new_olt_port', 'Port OLT')->max(50)->showIf('move_olt', '=', true),
            Field::make('new_olt_ont_id', 'ONT ID')->max(50)->showIf('move_olt', '=', true),
            Field::make('new_olt_sn', 'Serial Number ONT')->max(100)->showIf('move_olt', '=', true),
            Field::make('new_olt_type', 'Tipe ONU')->max(100)->default('ALL')->showIf('move_olt', '=', true),
            Field::make('move_odp', 'Pindah ODP')->type('toggle'),
            Field::make('new_odp_id', 'ODP Baru')->type('select')->options($this->scoped(\App\Models\Odp::class))->showIf('move_odp', '=', true),
            Field::make('move_zone', 'Pindah Zona')->type('toggle'),
            Field::make('new_zone_id', 'Zona Baru')->type('select')->options(function () {
                $rid = $this->user ? self::resellerIdOf($this->user) : null;
                return Zone::where('is_active', true)->when($rid !== null, fn ($q) => $q->where('reseller_id', $rid), fn ($q) => $q->whereNull('reseller_id'))
                    ->orderBy('name')->pluck('name', 'id')->all();
            })->showIf('move_zone', '=', true),
            Field::make('move_mikrotik', 'Pindah MikroTik')->type('toggle'),
            Field::make('new_mikrotik_device_id', 'MikroTik Baru')->type('select')
                ->options(fn () => MikrotikDevice::where('is_active', true)->whereNull('reseller_id')->orderBy('name')->pluck('name', 'id')->all())
                ->showIf('move_mikrotik', '=', true),
            Field::make('new_pppoe_username', 'Username PPPoE')->max(100)->showIf('move_mikrotik', '=', true),
            Field::make('new_pppoe_password', 'Password PPPoE')->max(100)->showIf('move_mikrotik', '=', true),
            Field::make('new_ip_address', 'IP Address')->max(50)->showIf('move_mikrotik', '=', true),
            Field::make('new_pppoe_profile', 'Profile PPPoE')->max(100)->showIf('move_mikrotik', '=', true),
        ]);
        $complete = $this->prefill([
            Field::make('new_address', 'Alamat Baru')->type('textarea')->required(),
            Field::make('new_location', 'Titik Lokasi Baru')->type('location')->required()
                ->value(fn ($m) => self::latLng($m->new_latitude, $m->new_longitude))->help('Ambil dari GPS di lokasi baru'),
        ]);

        return [
            Action::make('activate', 'Data Aktivasi Ulang')->route('teknisi.tickets.relocation.activate')->method('PATCH')->icon('fa-sliders')
                ->visible($open)->fields($activate),
            Action::make('provision-olt', 'Provisioning OLT')->route('teknisi.tickets.relocation.provision-olt')->icon('fa-server')
                ->visible(fn ($m) => $open($m) && $m->move_olt && $m->new_olt_device_id)
                ->confirm('Jalankan provisioning ONU di OLT baru?'),
            Action::make('provision-mikrotik', 'Provisioning MikroTik')->route('teknisi.tickets.relocation.provision-mikrotik')->icon('fa-network-wired')
                ->visible(fn ($m) => $open($m) && $m->move_mikrotik && $m->new_mikrotik_device_id)
                ->confirm('Buat/ubah PPP secret di MikroTik baru?'),
            Action::make('field-photos', 'Foto Lapangan')->route('teknisi.tickets.relocation.field-photos')->icon('fa-camera')
                ->visible($open)
                ->fields([Field::make('field_photos', 'Foto Lapangan')->type('image')->multiple()->required()->help('Boleh beberapa foto sekaligus, maks 5 MB per foto')]),
            Action::make('complete', 'Selesaikan Relokasi')->route('teknisi.tickets.relocation.complete')->method('PATCH')
                ->icon('fa-circle-check')->tone('success')->visible($open)->fields($complete)
                ->input(function ($m, $d) {
                    [$lat, $lng] = self::parseLocation($d['new_location'] ?? null);
                    return ['new_latitude' => $lat, 'new_longitude' => $lng, 'new_location' => null];
                })
                ->confirm('Selesaikan relokasi & perbarui data pelanggan?'),
        ];
    }
}
