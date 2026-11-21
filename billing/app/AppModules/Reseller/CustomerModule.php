<?php

namespace App\AppModules\Reseller;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Models\Addon;
use App\Models\Customer;
use App\Models\CustomerChangeRequest;
use App\Models\MikrotikDevice;
use App\Models\Odp;
use App\Models\OltDevice;
use App\Models\Package;
use App\Models\User;
use App\Models\Zone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Portal Reseller → Pelanggan (ResellerPortalController::customers/customerShow).
 * Tambah & ubah TIDAK langsung: web membuat CustomerChangeRequest (create/update) untuk disetujui admin.
 * Aksi: isolir/aktifkan (langsung, CustomerController), kirim ulang WA isolir, set off/aktif/nonaktif
 * (lewat request approval), atur password portal pelanggan.
 * Aksi perangkat (resync Mikrotik, ping, reboot/power ONU, remote modem, cek online) tetap di web.
 */
class CustomerModule extends ResellerModule
{
    public const STATUS = ['active' => 'Aktif', 'isolir' => 'Isolir', 'off_sementara' => 'Off Sementara', 'inactive' => 'Off Permanen'];

    public function key(): string { return 'reseller-customers'; }
    public function menuRoutes(): array { return ['reseller.customers']; }
    public function title(): string { return 'Pelanggan'; }
    public function icon(): string { return 'fa-users'; }

    public function query(User $user, Request $request): Builder
    {
        return Customer::with(['package', 'zone'])->where('reseller_id', $this->rid($user))->latest();
    }

    public function searchable(): array { return ['name', 'customer_id', 'pppoe_username', 'whatsapp']; }

    public function filters(): array
    {
        return [
            Field::make('status', 'Status')->type('select')->options(self::STATUS)
                ->apply(fn ($q, $v) => $v === 'isolir' ? $q->where('service_status', 'isolir') : $q->where('status', $v)),
            Field::make('zone_id', 'Zona')->type('select')->options(fn () => Zone::where('reseller_id', $this->rid())->orderBy('name')->pluck('name', 'id')->all())
                ->apply(fn ($q, $v) => $q->where('zone_id', (int) $v)),
            // customerPackageOptions: paket reseller + paket admin yang dipakai pelanggan reseller.
            Field::make('package_id', 'Paket')->type('select')->options(function () {
                $rid = $this->rid();
                $ids = Package::where('reseller_id', $rid)->pluck('id')
                    ->merge(Customer::where('reseller_id', $rid)->whereNotNull('package_id')->pluck('package_id'))->unique()->values();
                return Package::whereIn('id', $ids)->orderBy('name')->pluck('name', 'id')->all();
            })->apply(fn ($q, $v) => $q->where('package_id', (int) $v)),
            Field::make('incomplete', 'Data Kurang')->type('select')
                ->options(fn () => ['any' => 'Semua field inti'] + array_map(fn ($l) => $l . ' kosong', Customer::CHECKABLE_FIELDS))
                ->apply(fn ($q, $v) => $q->incomplete($v)),
        ];
    }

    protected static function statusBadge(Model $m): array
    {
        if ($m->service_status === 'isolir') return ['label' => 'Isolir', 'tone' => 'danger'];
        return match ($m->status) {
            'active'        => ['label' => 'Aktif', 'tone' => 'success'],
            'off_sementara' => ['label' => 'Off Sementara', 'tone' => 'warning'],
            'inactive'      => ['label' => 'Off Permanen', 'tone' => 'neutral'],
            default         => ['label' => ucfirst((string) $m->status), 'tone' => 'neutral'],
        };
    }

    public function row(Model $m): array
    {
        return [
            'id'       => $m->id,
            'title'    => $m->name,
            'subtitle' => collect([$m->customer_id, $m->package?->name])->filter()->implode(' · '),
            'badge'    => self::statusBadge($m),
            'meta'     => collect([$m->zone?->name, $m->pppoe_username ?: $m->ip_address])->filter()->implode(' · '),
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('customer_id', 'ID Pelanggan'),
            Field::make('name', 'Nama'),
            Field::make('package', 'Paket')->value(fn ($m) => $m->package?->name),
            Field::make('status', 'Status')->type('select')->options(self::STATUS),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('customer_id', 'ID Pelanggan'),
            Field::make('name', 'Nama'),
            Field::make('status', 'Status')->type('select')->options(self::STATUS),
            Field::make('service_status', 'Status Layanan'),
            Field::make('whatsapp', 'WhatsApp')->type('phone'),
            Field::make('email', 'Email')->type('email'),
            Field::make('id_card', 'No. KTP'),
            Field::make('address', 'Alamat')->type('textarea'),
            Field::make('zone', 'Zona')->value(fn ($m) => $m->zone?->name),
            Field::make('package', 'Paket')->value(fn ($m) => $m->package?->name),
            Field::make('price', 'Harga Paket')->money()->value(fn ($m) => $m->package?->price),
            Field::make('connection_type', 'Tipe Koneksi')->type('select')->options(['pppoe' => 'PPPoE', 'static' => 'IP Static']),
            Field::make('pppoe_username', 'PPPoE Username'),
            Field::make('ip_address', 'IP Address'),
            Field::make('mikrotik', 'MikroTik')->value(fn ($m) => $m->mikrotikDevice?->name),
            Field::make('odp', 'ODP')->value(fn ($m) => $m->odp?->name),
            Field::make('olt', 'OLT')->value(fn ($m) => $m->oltDevice?->name),
            Field::make('join_date', 'Tanggal Bergabung')->type('date'),
            Field::make('billing_date', 'Tanggal Tagihan')->type('number'),
            Field::make('notes', 'Catatan')->type('textarea'),
        ];
    }

    public function detail(Model $m): array
    {
        $m->loadMissing(['odp', 'oltDevice', 'mikrotikDevice']);
        $inv = $m->invoices()->latest()->limit(12)->get()->map(fn ($i) => self::line(
            $i->invoice_number . ' · ' . ucfirst((string) $i->status) . ($i->period_start ? ' · ' . $i->period_start->format('M Y') : ''),
            (float) $i->total_amount, \App\AppModules\Field::formatMoney($i->total_amount)))->all();
        $pend = CustomerChangeRequest::where('customer_id', $m->id)->where('status', 'pending')->latest()->get()
            ->map(fn ($r) => self::line(ChangeRequestModule::TYPES[$r->request_type] ?? $r->request_type, $r->notes, Field::formatDate($r->created_at)))->all();

        $sections = [['title' => 'Tagihan Terbaru', 'fields' => $inv ?: [self::line('Belum ada tagihan', null)]]];
        if ($pend) $sections[] = ['title' => 'Permintaan Menunggu Admin', 'fields' => $pend];

        return ['fields' => $this->resolveFields($this->detailFields(), $m), 'sections' => $sections];
    }

    // ── Form (permintaan tambah / edit) ─────────────────────────────────────
    /** resellerPackages(): paket Official aktif + paket milik reseller (tidak hidden); edit: + paket saat ini. */
    private function packageOptions(): \Closure
    {
        return function () {
            $rid = $this->rid();
            $cur = $this->contextModel()?->package_id;
            return Package::where('is_active', true)->where('is_hidden', false)
                ->where(fn ($w) => $w->where('reseller_id', $rid)->orWhere(fn ($o) => $o->whereNull('reseller_id')->where('is_official', true)))
                ->when($cur, fn ($q) => $q->orWhere('id', $cur))
                ->orderBy('price')->get()
                ->mapWithKeys(fn ($p) => [$p->id => $p->name . ' - ' . Field::formatMoney($p->price)])->all();
        };
    }

    private function own(string $model, bool $activeOnly = true): \Closure
    {
        return fn () => $model::where('reseller_id', $this->rid())->when($activeOnly, fn ($q) => $q->where('is_active', true))
            ->orderBy('name')->pluck('name', 'id')->all();
    }

    /**
     * customer-create (customerStoreRequest) & customer-form (customerUpdateRequest).
     * File KTP/rumah opsional; data OLT hanya disimpan web bila olt_sync dicentang.
     */
    public function formFields(): array
    {
        $static = fn (Field $f) => $f->showIf('connection_type', '=', 'static');
        $pppoe = fn (Field $f) => $f->showIf('connection_type', '=', 'pppoe');
        $olt = fn (Field $f) => $f->showIf('olt_sync', '=', true)->on('create');

        return [
            Field::make('name', 'Nama Pelanggan')->required()->max(150),
            Field::make('whatsapp', 'No. WhatsApp')->type('phone')->required()->max(20),
            Field::make('email', 'Email')->type('email'),
            Field::make('id_card', 'No. KTP')->max(30),
            Field::make('address', 'Alamat')->type('textarea')->required(),
            Field::make('zone_id', 'Zona')->type('select')->required()->options($this->own(Zone::class, false)),
            Field::make('package_id', 'Paket Internet')->type('select')->required()->options($this->packageOptions()),
            Field::make('addon_ids', 'Addon')->type('multiselect')->on('create')
                ->options(fn () => Addon::active()->where('reseller_id', $this->rid())->orderBy('sort_order')->orderBy('name')->get()
                    ->mapWithKeys(fn ($a) => [$a->id => $a->name . ' · ' . Field::formatMoney($a->price)])->all()),
            Field::make('join_date', 'Tanggal Bergabung')->type('date')->required()->on('create')->default(now()->toDateString()),
            Field::make('latitude', 'Latitude')->type('number')->min(-90)->max(90),
            Field::make('longitude', 'Longitude')->type('number')->min(-180)->max(180),
            Field::make('maps_url', 'Link Google Maps')->type('url')->max(2048),
            Field::make('ktp_photo', 'Foto KTP')->type('image')->help('Opsional, maks 10 MB'),
            Field::make('photo_house', 'Foto Rumah')->type('image')->help('Opsional, maks 5 MB'),
            Field::make('connection_type', 'Tipe Koneksi')->type('select')->required()->options(['pppoe' => 'PPPoE', 'static' => 'IP Static'])->default('pppoe'),
            $pppoe(Field::make('pppoe_username', 'PPPoE Username')->max(100)),
            $pppoe(Field::make('pppoe_password', 'PPPoE Password')->max(100)),
            $static(Field::make('ip_address', 'IP Address')),
            $static(Field::make('netmask', 'Netmask')->max(45)),
            $static(Field::make('gateway', 'Gateway')->max(45)),
            $static(Field::make('dns', 'DNS')->max(255)),
            Field::make('mikrotik_device_id', 'MikroTik')->type('select')->required()->options($this->own(MikrotikDevice::class)),
            Field::make('odp_id', 'ODP')->type('select')->options($this->own(Odp::class)),
            Field::make('olt_sync', 'Sinkronisasi OLT')->type('toggle')->default(false)->on('create'),
            $olt(Field::make('olt_type', 'Tipe OLT')->type('select')->options(['gpon' => 'GPON', 'epon' => 'EPON'])),
            $olt(Field::make('olt_device_id', 'Perangkat OLT')->type('select')->options($this->own(OltDevice::class))),
            $olt(Field::make('olt_port', 'Port OLT')->max(50)),
            $olt(Field::make('olt_ont_id', 'ONT ID')->max(50)),
            $olt(Field::make('olt_sn', 'SN ONT')->max(100)),
            $olt(Field::make('modem_sn', 'SN Modem')->max(100)),
            Field::make('invoice_due_days', 'Jatuh Tempo (hari)')->type('number')->min(1)->max(60),
            Field::make('notes', 'Catatan Pelanggan')->type('textarea'),
            Field::make('admin_notes', 'Catatan untuk Admin')->type('textarea')->value(fn () => null),
        ];
    }

    /** Tambah: ID pelanggan sementara (customer_id_suggest) sama dengan hidden input customer-create. */
    public function extraInput(string $mode, ?Model $model, array $data): array
    {
        return $mode === 'create' ? ['customer_id_suggest' => Customer::generateId()] : [];
    }

    public function routes(): array
    {
        return ['store' => 'reseller.customers.store', 'update' => 'reseller.customers.update'];
    }

    public function actions(): array
    {
        $notes = fn () => [Field::make('notes', 'Catatan untuk Admin')->type('textarea')];
        return [
            Action::make('suspend', 'Isolir')->route('reseller.customers.suspend')->icon('fa-ban')->tone('danger')
                ->visible(fn ($m) => $m && $m->service_status !== 'isolir' && $m->status === 'active')
                ->confirm('Isolir pelanggan ini?'),
            Action::make('activate', 'Aktifkan Layanan')->route('reseller.customers.activate')->icon('fa-check')->tone('success')
                ->visible(fn ($m) => $m && $m->service_status === 'isolir')
                ->confirm('Buka isolir pelanggan ini?'),
            Action::make('notify-suspension', 'Kirim Ulang WA Isolir')->route('reseller.customers.notify-suspension')->icon('fa-brands fa-whatsapp')->tone('neutral')
                ->visible(fn ($m) => $m && $m->service_status === 'isolir' && $m->whatsapp)
                ->confirm('Kirim ulang notifikasi isolir via WhatsApp?'),
            Action::make('set-off', 'Ajukan Off Sementara')->route('reseller.customers.set-temporarily-off')->icon('fa-pause')->tone('warning')
                ->visible(fn ($m) => $m && $m->status === 'active')->fields($notes())
                ->confirm('Ajukan off sementara ke admin?'),
            Action::make('unset-off', 'Ajukan Aktif dari Off')->route('reseller.customers.unset-temporarily-off')->icon('fa-play')->tone('success')
                ->visible(fn ($m) => $m && $m->status === 'off_sementara')->fields($notes())
                ->confirm('Ajukan aktifkan kembali ke admin?'),
            Action::make('set-inactive', 'Ajukan Nonaktif Permanen')->route('reseller.customers.set-inactive')->icon('fa-power-off')->tone('danger')
                ->visible(fn ($m) => $m && in_array($m->status, ['active', 'off_sementara'], true))->fields($notes())
                ->confirm('Ajukan nonaktif permanen ke admin?'),
            Action::make('set-active', 'Ajukan Aktif dari Nonaktif')->route('reseller.customers.set-active')->icon('fa-rotate-right')->tone('success')
                ->visible(fn ($m) => $m && $m->status === 'inactive')->fields($notes())
                ->confirm('Ajukan aktifkan kembali ke admin?'),
            Action::make('portal-password', 'Atur Password Portal')->route('reseller.customers.set-portal-password')->icon('fa-key')->tone('neutral')
                ->fields([
                    Field::make('portal_password', 'Password Baru')->type('password')->required()->min(6),
                    Field::make('portal_password_confirmation', 'Konfirmasi Password')->type('password')->required(),
                ]),
        ];
    }
}
