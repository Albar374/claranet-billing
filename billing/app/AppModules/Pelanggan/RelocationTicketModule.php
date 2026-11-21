<?php

namespace App\AppModules\Pelanggan;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Models\MikrotikDevice;
use App\Models\Odp;
use App\Models\OltDevice;
use App\Models\RelocationTicket;
use App\Models\User;
use App\Models\Zone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Tiket → Tiket Relokasi (RelocationTicketController). Tambah lewat relocation-tickets.store.
 * Route ubah web memakai PATCH (engine update = PUT), jadi "Ubah Tiket" dijadikan aksi PATCH.
 * Aksi: tetapkan teknisi, selesaikan (pindah alamat pelanggan), batalkan, kirim WA.
 * Aktivasi data teknis (OLT/MikroTik/provisioning) & foto lapangan tetap di web.
 */
class RelocationTicketModule extends PelangganModule
{
    public const STATUS = ['pending' => 'Pending', 'in_progress' => 'Dalam Proses', 'done' => 'Selesai', 'cancelled' => 'Dibatalkan'];
    public const STATUS_TONE = ['pending' => 'warning', 'in_progress' => 'info', 'done' => 'success', 'cancelled' => 'neutral'];

    public function key(): string { return 'relocation-tickets'; }
    public function menuRoutes(): array { return ['relocation-tickets.index']; }
    public function title(): string { return 'Tiket Relokasi'; }
    public function icon(): string { return 'fa-map-location-dot'; }

    public function query(User $user, Request $request): Builder
    {
        $q = RelocationTicket::with(['customer', 'technician'])->has('customer');
        if (($s = $this->takeSearch($request)) !== '') {
            $q->where(fn ($w) => $w->where('ticket_number', 'like', "%{$s}%")
                ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%{$s}%")->orWhere('customer_id', 'like', "%{$s}%")));
        }

        return $q;
    }

    public function searchable(): array { return ['ticket_number', 'customer.name', 'customer.customer_id']; }
    public function defaultSort(): array { return ['created_at', 'desc']; }

    public function filters(): array
    {
        return [Field::make('status', 'Status')->type('select')->options(self::STATUS)];
    }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => $model->ticket_number . ' · ' . ($model->customer?->name ?? '-'),
            'subtitle' => $model->new_address,
            'badge'    => ['label' => self::STATUS[$model->status] ?? (string) $model->status, 'tone' => self::STATUS_TONE[$model->status] ?? 'neutral'],
            'meta'     => 'Teknisi: ' . self::names($model->technicians_list),
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('ticket_number', 'No. Tiket'),
            Field::make('customer', 'Pelanggan')->value(fn ($m) => $m->customer?->name),
            Field::make('status', 'Status')->type('select')->options(self::STATUS)->badge(self::STATUS_TONE),
        ];
    }

    public function detailFields(): array
    {
        $loc = fn (string $p) => fn ($m) => $m->{$p . '_latitude'} && $m->{$p . '_longitude'}
            ? ['lat' => (float) $m->{$p . '_latitude'}, 'lng' => (float) $m->{$p . '_longitude'}] : null;
        $fmt = fn ($v) => $v ? number_format($v['lat'], 6) . ', ' . number_format($v['lng'], 6) : '-';

        return [
            Field::make('ticket_number', 'No. Tiket'),
            Field::make('customer', 'Pelanggan')->value(fn ($m) => self::customerLabel($m->customer)),
            Field::make('status', 'Status')->type('select')->options(self::STATUS)->badge(self::STATUS_TONE),
            Field::make('technicians', 'Teknisi')->value(fn ($m) => self::names($m->technicians_list)),
            Field::make('old_address', 'Alamat Lama')->type('textarea'),
            Field::make('old_location', 'Lokasi Lama')->type('location')->value($loc('old'))->display($fmt),
            Field::make('new_address', 'Alamat Baru')->type('textarea'),
            Field::make('new_location', 'Lokasi Baru')->type('location')->value($loc('new'))->display($fmt),
            Field::make('new_zone', 'Zona Baru')->value(fn ($m) => $m->move_zone ? $m->newZone?->name : null),
            Field::make('new_odp', 'ODP Baru')->value(fn ($m) => $m->move_odp ? $m->newOdp?->name : null),
            Field::make('new_olt', 'OLT Baru')->value(fn ($m) => $m->move_olt ? $m->newOltDevice?->name : null),
            Field::make('new_mikrotik', 'MikroTik Baru')->value(fn ($m) => $m->move_mikrotik ? $m->newMikrotik?->name : null),
            Field::make('new_house_photo', 'Foto Rumah Baru')->type('image')->value(fn ($m) => $m->new_house_photo ? asset('storage/' . $m->new_house_photo) : null),
            Field::make('notes', 'Catatan')->type('textarea'),
            Field::make('creator', 'Dibuat oleh')->value(fn ($m) => $m->creator?->name),
            Field::make('created_at', 'Dibuat')->type('datetime'),
            Field::make('completed_at', 'Selesai')->type('datetime'),
        ];
    }

    /** Input sama dengan tickets/relocation/create.blade.php. */
    public function formFields(): array
    {
        return [
            Field::make('customer_id', 'Pelanggan')->type('select')->remote()->required()->on('create'),
            Field::make('technician_ids', 'Teknisi')->type('multiselect')->options($this->activeTechnicianOptions())->on('create'),
            Field::make('old_latitude', 'Latitude Lokasi Saat Ini')->type('number')->min(-90)->max(90)->on('create')->help('Kosong = koordinat pelanggan'),
            Field::make('old_longitude', 'Longitude Lokasi Saat Ini')->type('number')->min(-180)->max(180)->on('create'),
            Field::make('new_address', 'Alamat Baru')->type('textarea')->required()->on('create'),
            Field::make('new_latitude', 'Latitude Baru')->type('number')->required()->on('create'),
            Field::make('new_longitude', 'Longitude Baru')->type('number')->required()->on('create'),
            Field::make('new_house_photo', 'Foto Rumah Baru')->type('image')->on('create'),
            Field::make('notes', 'Catatan')->type('textarea')->max(1000)->on('create'),
            Field::make('move_zone', 'Pindah Zona')->type('toggle')->default(false)->on('create'),
            Field::make('new_zone_id', 'Zona Baru')->type('select')->showIf('move_zone', '=', true)->on('create')
                ->options(fn () => Zone::where('is_active', true)->whereNull('reseller_id')->orderBy('name')->pluck('name', 'id')->all()),
            Field::make('move_odp', 'Pindah ODP')->type('toggle')->default(false)->on('create'),
            Field::make('new_odp_id', 'ODP Baru')->type('select')->showIf('move_odp', '=', true)->on('create')
                ->options(fn () => Odp::where('is_active', true)->orderBy('name')->pluck('name', 'id')->all()),
            Field::make('move_olt', 'Pindah OLT')->type('toggle')->default(false)->on('create'),
            Field::make('new_olt_device_id', 'OLT Baru')->type('select')->showIf('move_olt', '=', true)->on('create')
                ->options(fn () => OltDevice::where('is_active', true)->orderBy('name')->pluck('name', 'id')->all()),
            Field::make('new_olt_category', 'Jenis OLT')->type('select')->options(['gpon' => 'GPON', 'epon' => 'EPON'])->showIf('move_olt', '=', true)->on('create'),
            Field::make('move_mikrotik', 'Pindah MikroTik')->type('toggle')->default(false)->on('create'),
            Field::make('new_mikrotik_device_id', 'MikroTik Baru')->type('select')->showIf('move_mikrotik', '=', true)->on('create')
                ->options(fn () => MikrotikDevice::where('is_active', true)->whereNull('reseller_id')->orderBy('name')->pluck('name', 'id')->all()),
            Field::make('send_notification', 'Kirim notifikasi WhatsApp')->type('toggle')->default(false)->on('create'),
        ];
    }

    public function routes(): array
    {
        return ['store' => 'relocation-tickets.store', 'destroy' => 'relocation-tickets.destroy', 'show' => 'relocation-tickets.show'];
    }

    public function options(string $field, string $q): array
    {
        return $field === 'customer_id' ? $this->customerOptions($q, ['active', 'inactive', 'off_sementara']) : [];
    }

    public function allows(string $ability, Model $model): bool
    {
        return $ability === 'delete' ? $model->status !== 'done' : true;
    }

    /** Isi nilai yang tidak dikirim aplikasi dengan nilai tiket saat ini (aksi = form tanpa nilai awal). */
    private static function keep(Model $m, array $data, array $cols): array
    {
        $out = [];
        foreach ($cols as $c) {
            $v = $data[$c] ?? null;
            if ($v === null || $v === '' || $v === []) {
                $out[$c] = $c === 'technician_ids' ? ($m->technician_ids ?? ($m->technician_id ? [$m->technician_id] : [])) : $m->$c;
            }
        }
        return $out;
    }

    public function actions(): array
    {
        $open = fn ($m) => $m && !in_array($m->status, ['done', 'cancelled'], true);

        return [
            Action::make('edit', 'Ubah Tiket')->route('relocation-tickets.update')->method('PATCH')->icon('fa-pen')->tone('primary')
                ->visible(fn ($m) => $m && $m->status !== 'done')
                ->fields([
                    Field::make('technician_ids', 'Teknisi')->type('multiselect')->options($this->activeTechnicianOptions())->help('Kosong = tetap'),
                    Field::make('new_address', 'Alamat Baru')->type('textarea')->help('Kosong = tetap'),
                    Field::make('new_latitude', 'Latitude Baru')->type('number'),
                    Field::make('new_longitude', 'Longitude Baru')->type('number'),
                    Field::make('status', 'Status')->type('select')->options(['pending' => 'Pending', 'in_progress' => 'Dalam Proses', 'cancelled' => 'Dibatalkan']),
                    Field::make('notes', 'Catatan')->type('textarea')->max(1000),
                ])
                ->input(fn ($m, $data) => self::keep($m, $data, ['technician_ids', 'new_address', 'new_latitude', 'new_longitude', 'notes'])),
            Action::make('assign', 'Tetapkan Teknisi')->route('relocation-tickets.assign')->method('PATCH')->icon('fa-user-gear')->tone('primary')
                ->visible($open)
                ->fields([Field::make('technician_ids', 'Teknisi')->type('multiselect')->options($this->activeTechnicianOptions())]),
            Action::make('complete', 'Selesaikan Relokasi')->route('relocation-tickets.complete')->method('PATCH')->icon('fa-circle-check')->tone('success')
                ->visible($open)
                ->fields([
                    Field::make('new_address', 'Alamat Baru')->type('textarea')->help('Kosong = alamat di tiket'),
                    Field::make('new_latitude', 'Latitude Baru')->type('number'),
                    Field::make('new_longitude', 'Longitude Baru')->type('number'),
                ])
                ->input(fn ($m, $data) => self::keep($m, $data, ['new_address', 'new_latitude', 'new_longitude']))
                ->confirm('Selesaikan relokasi? Alamat & lokasi pelanggan diperbarui.'),
            Action::make('cancel', 'Batalkan Tiket')->route('relocation-tickets.cancel')->method('PATCH')->icon('fa-ban')->tone('warning')
                ->visible($open)
                ->confirm('Batalkan tiket relokasi ini?'),
            Action::make('notify-tech', 'Kirim WA Teknisi')->route('relocation-tickets.notify-tech')->icon('fa-whatsapp')->tone('neutral')
                ->confirm('Kirim notifikasi WhatsApp ke teknisi?'),
            Action::make('notify-customer', 'Kirim WA Pelanggan')->route('relocation-tickets.notify-customer')->icon('fa-whatsapp')->tone('neutral')
                ->confirm('Kirim notifikasi WhatsApp ke pelanggan?'),
        ];
    }
}
