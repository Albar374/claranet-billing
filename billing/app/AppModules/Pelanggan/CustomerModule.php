<?php

namespace App\AppModules\Pelanggan;

use App\AppModules\Action;
use App\AppModules\Field;
use App\AppModules\Keuangan\Support\Opsi;
use App\Models\Addon;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\MikrotikDevice;
use App\Models\Odp;
use App\Models\OltDevice;
use App\Models\Package;
use App\Models\Regional;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Vlan;
use App\Models\Zone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Pelanggan → Data Pelanggan (CustomerController index/show/create/edit + aksi status layanan).
 * Tulis lewat customers.store/update/destroy; aksi isolir/aktifkan/off sementara/off permanen,
 * kirim WA isolir, password portal & sinkron MikroTik memakai route web aslinya.
 */
class CustomerModule extends PelangganModule
{
    public const STATUS = ['active' => 'Aktif', 'inactive' => 'Off Permanen', 'off_sementara' => 'Off Sementara'];
    public const STATUS_TONE = ['active' => 'success', 'inactive' => 'neutral', 'off_sementara' => 'info'];
    public const MONTHS = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    public const INVOICE_STATUS = ['unpaid' => 'Belum Bayar', 'overdue' => 'Jatuh Tempo', 'partial' => 'Sebagian', 'paid' => 'Lunas', 'cancelled' => 'Batal', 'temporarily_off' => 'Off Sementara'];

    public function key(): string { return 'customers'; }
    public function menuRoutes(): array { return ['customers.index']; }
    public function title(): string { return 'Data Pelanggan'; }
    public function icon(): string { return 'fa-users'; }

    /**
     * Sama dengan CustomerController::index — pelanggan ISP (reseller_id NULL kecuali
     * include_reseller), safe_zone_ids, pencarian nama/ID/email/PPPoE + varian nomor HP.
     */
    public function query(User $user, Request $request): Builder
    {
        $q = Customer::query()->with(['package', 'zone', 'reseller']);
        if ($request->route('id') === null && !filter_var($this->filterValue($request, 'include_reseller'), FILTER_VALIDATE_BOOLEAN)) {
            $q->whereNull('reseller_id');
        }
        $sz = safe_zone_ids();
        if ($sz !== null) $q->whereIn('zone_id', $sz);

        if (($search = $this->takeSearch($request)) !== '') {
            $q->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('customer_id', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('pppoe_username', 'like', "%{$search}%");
                $numOnly = preg_replace('/\D/', '', $search);
                if (strlen($numOnly) >= 5) {
                    foreach (Customer::phoneVariants($numOnly) as $v) {
                        $q->orWhere('whatsapp', 'like', "%{$v}%")->orWhere('phone', 'like', "%{$v}%");
                    }
                }
            });
        }

        return $q;
    }

    public function searchable(): array { return ['name', 'customer_id', 'pppoe_username', 'whatsapp']; }
    public function defaultSort(): array { return ['created_at', 'desc']; }
    public function sortable(): array
    {
        return ['created_at' => 'Terbaru', 'name' => 'Nama', 'customer_id' => 'ID Pelanggan', 'billing_date' => 'Tanggal tagihan', 'join_date' => 'Tanggal bergabung'];
    }

    private function packageOptions(): \Closure
    {
        return fn () => Package::active()->whereNull('reseller_id')->orderBy('name')->get(['id', 'name', 'price'])
            ->mapWithKeys(fn ($p) => [$p->id => $p->name . ' · ' . Field::formatMoney($p->price)])->all();
    }

    private function zoneOptions(): \Closure
    {
        return fn () => Zone::active()->whereNull('reseller_id')->safeMode()->orderBy('name')->pluck('name', 'id')->all();
    }

    private function regionalOptions(): \Closure
    {
        return fn () => Regional::active()->orderBy('name')->get(['id', 'name', 'code'])
            ->mapWithKeys(fn ($r) => [$r->id => $r->name . ($r->code ? ' (' . $r->code . ')' : '')])->all();
    }

    public function filters(): array
    {
        return [
            // Sama dengan web: 'isolir' = service_status, selain itu kolom status.
            Field::make('status', 'Status')->type('select')
                ->options(['active' => 'Aktif', 'isolir' => 'Isolir', 'off_sementara' => 'Off Sementara', 'inactive' => 'Off Permanen'])
                ->apply(fn ($q, $v) => $v === 'isolir' ? $q->where('service_status', 'isolir') : $q->where('status', $v)),
            Field::make('package_id', 'Paket')->type('select')->options($this->packageOptions()),
            Field::make('regional_id', 'Regional')->type('select')->options($this->regionalOptions()),
            Field::make('zone_id', 'Zona / Area')->type('select')->options($this->zoneOptions()),
            Field::make('payment', 'Status Tagihan')->type('select')
                ->options(['unpaid' => 'Ada tagihan belum lunas', 'overdue' => 'Ada tagihan jatuh tempo', 'clear' => 'Tidak ada tunggakan'])
                ->apply(function ($q, $v) {
                    $open = fn ($i) => $i->whereIn('status', $v === 'overdue' ? ['overdue'] : ['unpaid', 'overdue', 'partial']);
                    $v === 'clear' ? $q->whereDoesntHave('invoices', $open) : $q->whereHas('invoices', $open);
                }),
            Field::make('incomplete', 'Data Kurang')->type('select')
                ->options(fn () => ['any' => 'Semua field inti'] + array_map(fn ($l) => $l . ' kosong', Customer::CHECKABLE_FIELDS))
                ->apply(fn ($q, $v) => $q->incomplete($v)),
            // Dibaca di query() (scope dasar web: include_reseller).
            Field::make('include_reseller', 'Termasuk Pelanggan Reseller')->type('toggle')->apply(fn () => null),
            ...self::dashboardFilters(),
        ];
    }

    /**
     * Filter tujuan kartu dashboard (DashboardController::buildIndexView) — hanya berlaku bila dikirim:
     * free (paket Rp 0), join_month (PSB bulan Y-m), off_month (Off Sementara/Permanen diubah bulan Y-m),
     * isolir_month (isolir per bulan tagihan belum lunas TERTUA; 'none' = tanpa tagihan bulanan).
     *
     * @return Field[]
     */
    public static function dashboardFilters(): array
    {
        $ym = fn ($q, $v, string $col) => ($m = Opsi::ym((string) $v)) ? $q->whereYear($q->qualifyColumn($col), $m[0])->whereMonth($q->qualifyColumn($col), $m[1]) : null;

        return [
            Field::make('free', 'Pelanggan Gratis (paket Rp 0)')->type('toggle')
                ->apply(fn ($q, $v) => filter_var($v, FILTER_VALIDATE_BOOLEAN) ? $q->whereHas('package', fn ($p) => $p->where('price', 0)) : null),
            Field::make('join_month', 'Bergabung (PSB) bulan')->type('select')->options(fn () => Opsi::months(24, 0))
                ->apply(fn ($q, $v) => $ym($q, $v, 'join_date')),
            Field::make('off_month', 'Off bulan')->type('select')->options(fn () => Opsi::months(24, 0))
                ->apply(function ($q, $v) use ($ym) {
                    if (!Opsi::ym((string) $v)) return;
                    $q->whereIn($q->qualifyColumn('status'), ['inactive', 'off_sementara']);
                    $ym($q, $v, 'updated_at');
                }),
            Field::make('isolir_month', 'Isolir bulan tagihan')->type('select')
                ->options(fn () => Opsi::months(12, 0) + ['none' => 'Tanpa tagihan bulanan'])
                ->apply(function ($q, $v) {
                    $v = (string) $v;
                    $m = Opsi::ym($v);
                    if (!$m && $v !== 'none') return;
                    $open = Invoice::query()->where('is_manual', false)->whereIn('status', ['unpaid', 'overdue', 'partial'])
                        ->whereNotNull('period_start')->select('customer_id')->groupBy('customer_id');
                    $q->where($q->qualifyColumn('service_status'), 'isolir');
                    $m
                        ? $q->whereIn($q->qualifyColumn('id'), $open->havingRaw('YEAR(MIN(period_start)) = ? AND MONTH(MIN(period_start)) = ?', $m))
                        : $q->whereNotIn($q->qualifyColumn('id'), $open);
                }),
        ];
    }

    public function row(Model $model): array
    {
        $isolir = $model->service_status === 'isolir';
        return [
            'id'       => $model->id,
            'title'    => $model->name,
            'subtitle' => trim($model->customer_id . ' · ' . ($model->package?->name ?? 'Tanpa paket'), ' ·'),
            'badge'    => $isolir
                ? ['label' => 'Isolir', 'tone' => 'danger']
                : ['label' => self::STATUS[$model->status] ?? ucfirst((string) $model->status), 'tone' => self::STATUS_TONE[$model->status] ?? 'neutral'],
            'meta'     => collect([$model->zone?->name, $model->pppoe_username ?: $model->ip_address, $model->reseller ? 'Reseller: ' . $model->reseller->name : null])->filter()->implode(' · '),
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('customer_id', 'ID Pelanggan'),
            Field::make('name', 'Nama'),
            Field::make('package', 'Paket')->value(fn ($m) => $m->package?->name),
            Field::make('zone', 'Zona')->value(fn ($m) => $m->zone?->name),
            Field::make('status', 'Status')->type('select')->options(self::STATUS)->badge(self::STATUS_TONE),
            Field::make('service_status', 'Layanan')->type('select')->options(['aktif' => 'Aktif', 'isolir' => 'Isolir'])->badge(['aktif' => 'success', 'isolir' => 'danger']),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('customer_id', 'ID Pelanggan'),
            Field::make('name', 'Nama Lengkap'),
            Field::make('whatsapp', 'No. WhatsApp')->type('phone'),
            Field::make('email', 'Email')->type('email'),
            Field::make('id_card', 'No. KTP'),
            Field::make('address', 'Alamat')->type('textarea'),
            Field::make('status', 'Status')->type('select')->options(self::STATUS)->badge(self::STATUS_TONE),
            Field::make('service_status', 'Status Layanan')->type('select')->options(['aktif' => 'Aktif', 'isolir' => 'Isolir'])->badge(['aktif' => 'success', 'isolir' => 'danger']),
            Field::make('inactive_scheduled_at', 'Jadwal Off Permanen')->type('date'),
            Field::make('temp_off_scheduled_at', 'Jadwal Isolir (Off Sementara)')->type('date'),
            Field::make('package', 'Paket')->value(fn ($m) => $m->package_id)
                ->display(fn ($v, $m) => $m?->package ? $m->package->name . ' · ' . Field::formatMoney($m->package->price) . '/bln' : '-'),
            Field::make('addons', 'Addon')->value(fn ($m) => $m->addon_ids ?: [])
                ->display(fn ($v) => $v ? Addon::whereIn('id', $v)->orderBy('sort_order')->pluck('name')->implode(', ') : '-'),
            Field::make('regional', 'Regional')->value(fn ($m) => $m->regional?->name),
            Field::make('zone', 'Zona')->value(fn ($m) => $m->zone?->name),
            Field::make('reseller', 'Reseller')->value(fn ($m) => $m->reseller?->name),
            Field::make('sales', 'Sales')->value(fn ($m) => $m->sales_display),
            Field::make('billing_date', 'Tanggal Tagihan (hari ke-)')->type('number'),
            Field::make('join_date', 'Tanggal Bergabung')->type('date'),
            Field::make('invoice_due_days', 'Jatuh Tempo Invoice (hari)')->type('number')
                ->display(fn ($v) => $v ? $v . ' hari' : 'Ikut pengaturan global'),
            Field::make('tax_enabled', 'PPN')->type('toggle'),
            Field::make('discount', 'Diskon')->value(fn ($m) => $m->discount_value)
                ->display(fn ($v, $m) => $m && $m->discount_type && $m->discount_value
                    ? ($m->discount_type === 'percentage' ? rtrim(rtrim((string) $m->discount_value, '0'), '.') . '%' : Field::formatMoney($m->discount_value))
                      . ($m->discount_period_from ? ' (' . $m->discount_period_from->format('m/Y') . ' – ' . ($m->discount_period_to?->format('m/Y') ?? '∞') . ')' : '')
                    : '-'),
            Field::make('connection_type', 'Tipe Koneksi')->type('select')->options(['pppoe' => 'PPPoE', 'static' => 'IP Static']),
            Field::make('pppoe_username', 'PPPoE Username'),
            Field::make('pppoe_password', 'PPPoE Password'),
            Field::make('ip_address', 'IP Address'),
            Field::make('use_radius', 'Pakai RADIUS')->type('toggle'),
            Field::make('mikrotik', 'MikroTik')->value(fn ($m) => $m->mikrotikDevice?->name),
            Field::make('odp', 'ODP')->value(fn ($m) => $m->odp?->name),
            Field::make('olt', 'OLT')->value(fn ($m) => $m->oltDevice ? $m->oltDevice->name . ($m->olt_port !== null ? ' · ' . $m->olt_port . ':' . $m->olt_ont_id : '') : null),
            Field::make('modem_sn', 'S/N Modem'),
            Field::make('vlan', 'VLAN'),
            Field::make('location', 'Lokasi')->type('location')
                ->value(fn ($m) => $m->latitude && $m->longitude ? ['lat' => (float) $m->latitude, 'lng' => (float) $m->longitude] : null)
                ->display(fn ($v, $m) => $v ? number_format($v['lat'], 6) . ', ' . number_format($v['lng'], 6) : ($m?->maps_url ?: '-')),
            Field::make('maps_url', 'Link Google Maps')->type('url'),
            Field::make('notes', 'Catatan')->type('textarea'),
            Field::make('created_at', 'Dibuat')->type('datetime'),
        ];
    }

    /** Detail + tagihan terbaru, ringkasan tunggakan & riwayat tiket (seperti tab di customers.show). */
    public function detail(Model $model): array
    {
        $model->loadMissing(['package', 'zone', 'regional', 'odp', 'oltDevice', 'mikrotikDevice', 'reseller', 'sales']);

        $invoices = $model->invoices()->latest()->limit(12)->get();
        $open = Invoice::where('customer_id', $model->id)->whereIn('status', ['unpaid', 'overdue', 'partial']);
        $openCount = (clone $open)->count();
        $openTotal = (float) (clone $open)->selectRaw('COALESCE(SUM(total_amount - paid_amount), 0) as t')->value('t');

        $tickets = Ticket::where('customer_id', $model->id)->latest()->limit(10)->get(['id', 'ticket_number', 'type', 'title', 'status', 'created_at']);

        return [
            'fields'   => $this->resolveFields($this->detailFields(), $model),
            'sections' => [
                ['title' => 'Ringkasan Tagihan', 'fields' => [
                    self::line('Tagihan belum lunas', $openCount, $openCount . ' invoice'),
                    self::line('Total tunggakan', $openTotal, Field::formatMoney($openTotal)),
                ]],
                ['title' => 'Tagihan Terbaru', 'fields' => $invoices->map(fn ($i) => self::line(
                    $i->invoice_number . ($i->period_start ? ' · ' . $i->period_start->locale('id')->translatedFormat('M Y') : ''),
                    (float) $i->total_amount,
                    Field::formatMoney($i->total_amount) . ' · ' . (self::INVOICE_STATUS[$i->status] ?? $i->status)
                        . ($i->due_date ? ' · jatuh tempo ' . Field::formatDate($i->due_date, 'date') : '')
                ))->values()->all()],
                ['title' => 'Riwayat Tiket', 'fields' => $tickets->map(fn ($t) => self::line(
                    $t->ticket_number . ' · ' . ucfirst((string) ($t->type ?: 'gangguan')),
                    $t->status,
                    $t->title . ' · ' . (self::TICKET_STATUS[$t->status] ?? $t->status) . ' · ' . Field::formatDate($t->created_at, 'date')
                ))->values()->all()],
            ],
        ];
    }

    // ── Form (nama input = customers/create.blade.php & edit.blade.php) ───────
    public function formFields(): array
    {
        $static = fn (Field $f) => $f->showIf('connection_type', '=', 'static');
        $pppoe  = fn (Field $f) => $f->showIf('connection_type', '=', 'pppoe');

        return [
            Field::make('customer_id', 'ID Pelanggan')->max(30)->help('Kosongkan untuk ID otomatis'),
            Field::make('name', 'Nama Lengkap')->required()->max(150),
            Field::make('email', 'Email')->type('email'),
            Field::make('whatsapp', 'No. WhatsApp')->type('phone')->required()->placeholder('628xxxxxxxxx'),
            Field::make('id_card', 'No. KTP')->max(30)->placeholder('16 digit NIK'),
            Field::make('sales_id', 'Sales (user terdaftar)')->type('select')->options($this->userOptions())->help('Opsional — atau isi nama sales manual'),
            Field::make('sales_name', 'Nama Sales (manual)')->max(150),
            Field::make('ktp_photo', 'Foto KTP')->type('image'),
            Field::make('photo_house', 'Foto Rumah')->type('image'),
            Field::make('address', 'Alamat')->type('textarea')->required(),
            Field::make('regional_id', 'Regional')->type('select')->options($this->regionalOptions())
                ->help('Kosong = mengikuti regional paket'),
            Field::make('zone_id', 'Zona')->type('select')->required()
                ->options(fn () => Zone::active()->safeMode()->orderBy('name')->pluck('name', 'id')->all()),
            Field::make('package_id', 'Paket Internet')->type('select')->required()
                ->options(fn () => Package::active()->where(fn ($q) => $q->where('is_hidden', false)->when($this->editing, fn ($w) => $w->orWhere('id', $this->editing->package_id)))
                    ->orderBy('price')->get(['id', 'name', 'price', 'reseller_id'])
                    ->mapWithKeys(fn ($p) => [$p->id => $p->name . ' - ' . Field::formatMoney($p->price) . '/bln' . ($p->reseller_id ? ' (reseller)' : '')])->all()),
            // Form tambah web hanya menawarkan "Aktif".
            Field::make('status', 'Status')->type('select')->required()->options(['active' => 'Aktif'])->default('active')->on('create'),
            Field::make('status_edit', 'Status')->type('select')->required()->input('status')->options(self::STATUS)
                ->value(fn ($m) => $m->status)->on('edit'),
            Field::make('billing_date', 'Tanggal Tagihan (hari ke-)')->type('number')->required()->min(1)->max(28)->default(1),
            Field::make('join_date', 'Tanggal Bergabung')->type('date')->required()->default(now(Field::TZ)->toDateString()),
            Field::make('invoice_due_days', 'Jatuh Tempo Invoice (hari)')->type('number')->min(1)->max(60)
                ->help('Kosong = ikut pengaturan global (' . setting('invoice_due_days', 10) . ' hari)'),
            Field::make('tax_enabled', 'Aktifkan PPN')->type('toggle')->default(false),
            Field::make('addon_ids', 'Addon')->type('multiselect')
                ->options(fn () => Addon::active()->orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'price'])
                    ->mapWithKeys(fn ($a) => [$a->id => $a->name . ' · ' . Field::formatMoney($a->price)])->all())
                ->value(fn ($m) => array_values(array_map('intval', $m->addon_ids ?: []))),
            Field::make('notes', 'Catatan')->type('textarea'),
            // Diskon (form edit admin).
            Field::make('discount_type', 'Diskon')->type('select')->options(['fixed' => 'Nominal (Rp)', 'percentage' => 'Persentase (%)'])->on('edit')
                ->help('Kosong = tidak aktif'),
            Field::make('discount_value', 'Nilai Diskon')->type('number')->min(0)->on('edit'),
            Field::make('discount_period_from_month', 'Berlaku Dari Bulan')->type('select')->options(self::MONTHS)->on('edit')
                ->value(fn ($m) => $m->discount_period_from?->month),
            Field::make('discount_period_from_year', 'Berlaku Dari Tahun')->type('select')->options(fn () => $this->years())->on('edit')
                ->value(fn ($m) => $m->discount_period_from?->year),
            Field::make('discount_period_to_month', 'Sampai Bulan')->type('select')->options(self::MONTHS)->on('edit')
                ->value(fn ($m) => $m->discount_period_to?->month),
            Field::make('discount_period_to_year', 'Sampai Tahun')->type('select')->options(fn () => $this->years())->on('edit')
                ->value(fn ($m) => $m->discount_period_to?->year),
            Field::make('discount_note', 'Catatan Diskon')->max(255)->on('edit'),
            // Lokasi
            Field::make('maps_url', 'Link Google Maps')->type('url')->max(2048),
            Field::make('latitude', 'Latitude')->type('number')->min(-90)->max(90),
            Field::make('longitude', 'Longitude')->type('number')->min(-180)->max(180),
            // Data teknis
            Field::make('connection_type', 'Tipe Koneksi')->type('select')->required()->options(['pppoe' => 'PPPoE', 'static' => 'IP Static'])->default('pppoe'),
            $pppoe(Field::make('pppoe_username', 'PPPoE Username')->placeholder('user@domain')->help('Wajib untuk PPPoE')),
            $pppoe(Field::make('pppoe_password', 'PPPoE Password')),
            $static(Field::make('ip_address', 'IP Address')->placeholder('192.168.x.x')),
            $static(Field::make('netmask', 'Subnet / Netmask')->max(45)->on('edit')),
            $static(Field::make('gateway', 'Gateway')->max(45)->on('edit')),
            $static(Field::make('dns', 'DNS')->max(255)->on('edit')),
            Field::make('use_radius', 'Pakai RADIUS')->type('toggle')->default(false)
                ->help('Auth ke server RADIUS pusat — tidak perlu memilih MikroTik'),
            Field::make('mikrotik_device_id', 'MikroTik')->type('select')->showIf('use_radius', '!=', true)
                ->options(fn () => MikrotikDevice::where('is_active', true)->orderBy('name')->pluck('name', 'id')->all())
                ->help('Wajib bila tidak memakai RADIUS'),
            Field::make('odp_id', 'ODP')->type('select')
                ->options(fn () => Odp::where('is_active', true)->orderBy('name')->pluck('name', 'id')->all()),
            Field::make('olt_device_id', 'Perangkat OLT')->type('select')
                ->options(fn () => OltDevice::active()->orderBy('name')->pluck('name', 'id')->all()),
            Field::make('olt_port', 'Port OLT')->placeholder('1/1/1'),
            Field::make('olt_ont_id', 'ONU ID'),
            Field::make('modem_sn', 'S/N Modem')->max(100),
            Field::make('vlan', 'VLAN')->type('select')
                ->options(fn () => Vlan::orderBy('vlan_id')->get(['vlan_id', 'name'])
                    ->mapWithKeys(fn ($v) => [$v->vlan_id => $v->vlan_id . ($v->name ? ' — ' . $v->name : '')])->all()),
            // Tombol "Simpan & Sinkron ke MikroTik" di form edit web.
            Field::make('sync_mikrotik', 'Sinkron ke MikroTik setelah simpan')->type('toggle')->default(false)->on('edit')
                ->value(fn () => false),
        ];
    }

    /** Model yang sedang diedit (opsi paket menyertakan paket lama walau hidden, seperti web). */
    private ?Model $editing = null;

    public function formValues(Model $model): array
    {
        $this->editing = $model;
        return parent::formValues($model);
    }

    private function years(): array
    {
        $y = (int) now()->year;
        return collect(range($y - 1, $y + 3))->mapWithKeys(fn ($v) => [$v => (string) $v])->all();
    }

    public function routes(): array
    {
        return [
            'store'   => 'customers.store',
            'update'  => 'customers.update',
            'destroy' => 'customers.destroy',
            'show'    => 'customers.show',
        ];
    }

    public function extraInput(string $mode, ?Model $model, array $data): array
    {
        // Form tambah ISP mengirim reseller_id kosong (pelanggan utama).
        return $mode === 'create' ? ['reseller_id' => ''] : [];
    }

    public function actions(): array
    {
        $isolir = fn ($m) => $m->service_status === 'isolir';

        return [
            Action::make('suspend', 'Isolir')->route('customers.suspend')->icon('fa-ban')->tone('warning')
                ->visible(fn ($m) => $m && !$isolir($m) && $m->status === 'active')
                ->input(fn () => ['send_wa' => '0'])
                ->confirm('Isolir layanan pelanggan ini? (TANPA kirim notifikasi WhatsApp)'),
            Action::make('suspend-notify', 'Isolir & Kirim Notifikasi')->route('customers.suspend')->icon('fa-whatsapp')->tone('warning')
                ->visible(fn ($m) => $m && !$isolir($m) && $m->status === 'active')
                ->input(fn () => ['send_wa' => '1'])
                ->confirm('Isolir layanan pelanggan ini DAN kirim notifikasi WhatsApp penangguhan?'),
            Action::make('activate', 'Aktifkan Layanan')->route('customers.activate')->icon('fa-check')->tone('success')
                ->visible(fn ($m) => $m && $isolir($m))
                ->confirm('Aktifkan kembali layanan pelanggan ini?'),
            Action::make('notify-suspension', 'Kirim WA Isolir')->route('customers.notify-suspension')->icon('fa-whatsapp')->tone('neutral')
                ->visible(fn ($m) => $m && $isolir($m) && $m->whatsapp)
                ->confirm('Kirim notifikasi isolir ke WhatsApp pelanggan?'),
            Action::make('reconnect-isolir', 'Reconnect Isolir')->route('customers.reconnect-isolir')->icon('fa-rotate')->tone('neutral')
                ->visible(fn ($m) => $m && $isolir($m) && $m->pppoe_username)
                ->confirm('Terapkan ulang profil ISOLIR & putus sesi aktif pelanggan?'),
            Action::make('temp-off', 'Off Sementara')->route('customers.set-temporarily-off')->icon('fa-pause-circle')->tone('neutral')
                ->visible(fn ($m) => $m && !$isolir($m) && $m->status === 'active')
                ->fields([Field::make('off_date', 'Tanggal Off')->type('date')->required()->default(now(Field::TZ)->toDateString())
                    ->help('Hari ini = langsung diisolir; tanggal depan = dijadwalkan')]),
            Action::make('unset-temp-off', 'Aktifkan dari Off Sementara')->route('customers.unset-temporarily-off')->icon('fa-play-circle')->tone('success')
                ->visible(fn ($m) => $m && !$isolir($m) && $m->status === 'off_sementara')
                ->confirm('Aktifkan kembali pelanggan dari Off Sementara?'),
            Action::make('set-inactive', 'Set Off Permanen')->route('customers.set-inactive')->icon('fa-user-slash')->tone('danger')
                ->visible(fn ($m) => $m && $m->status !== 'inactive' && !$m->inactive_scheduled_at)
                ->fields([Field::make('inactive_date', 'Tanggal Off Permanen')->type('date')
                    ->help('Kosong/hari ini = langsung; tanggal depan = dijadwalkan')])
                ->confirm('Jadikan pelanggan ini Off Permanen?'),
            Action::make('cancel-scheduled-inactive', 'Batalkan Jadwal Off Permanen')->route('customers.cancel-scheduled-inactive')->icon('fa-calendar-xmark')->tone('neutral')
                ->visible(fn ($m) => $m && $m->inactive_scheduled_at)
                ->confirm('Batalkan jadwal off permanen pelanggan ini?'),
            Action::make('set-active', 'Aktifkan Kembali')->route('customers.set-active')->icon('fa-check')->tone('success')
                ->visible(fn ($m) => $m && $m->status === 'inactive')
                ->confirm('Aktifkan kembali pelanggan ini?'),
            Action::make('portal-password', 'Password Portal')->route('customers.set-portal-password')->icon('fa-key')->tone('neutral')
                ->labelUsing(fn ($m) => $m->portal_password ? 'Ubah Password Portal' : 'Set Password Portal')
                ->fields([
                    Field::make('portal_password', 'Password Baru')->type('password')->required()->min(6),
                    Field::make('portal_password_confirmation', 'Konfirmasi Password')->type('password')->required(),
                ]),
            Action::make('push-mikrotik', 'Sinkron ke MikroTik')->route('customers.push-mikrotik')->icon('fa-server')->tone('neutral')
                ->visible(fn ($m) => $m && ($m->pppoe_username || $m->ip_address))
                ->confirm('Kirim ulang data pelanggan ini ke MikroTik?'),
        ];
    }
}
