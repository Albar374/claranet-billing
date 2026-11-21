<?php

namespace App\AppModules\Kemitraan;

use App\AppModules\Field;
use App\Models\CustomerChangeRequest;
use App\Models\Package;
use App\Models\User;
use App\Models\Zone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Kemitraan → Request → Update Pelanggan (KemitraanController::requestUpdate*). Permintaan reseller
 * (tambah/edit/teknis/off/aktif/...) dengan data lama vs baru. Setujui/tolak (catatan admin),
 * ubah isi request (kemitraan.request-update.edit, PUT), hapus.
 */
class CustomerChangeRequestModule extends KemitraanModule
{
    public const TYPES = [
        'create' => 'Tambah Pelanggan', 'update' => 'Edit Data', 'technical' => 'Edit Data Teknis', 'field_photos' => 'Upload Foto Lapangan',
        'set_off' => 'Set Off Sementara', 'unset_off' => 'Aktifkan dari Off Sementara', 'set_inactive' => 'Nonaktifkan Permanen',
        'set_active' => 'Aktifkan dari Nonaktif', 'install_ticket' => 'Tiket Pemasangan', 'invoice_set_pending' => 'Pending Jatuh Tempo Invoice',
    ];

    public function key(): string { return 'kemitraan-request-update'; }
    public function menuRoutes(): array { return ['kemitraan.request-update']; }
    public function title(): string { return 'Update Pelanggan'; }
    public function icon(): string { return 'fa-clipboard-check'; }

    public function query(User $user, Request $request): Builder
    {
        $q = self::scopeSafeReseller(CustomerChangeRequest::with(['reseller', 'customer', 'reviewer']));
        if (($s = $this->takeSearch($request)) !== '') {
            $q->where(fn ($w) => $w->whereHas('reseller', fn ($x) => $x->where('name', 'like', "%{$s}%"))
                ->orWhereHas('customer', fn ($x) => $x->where('name', 'like', "%{$s}%")->orWhere('customer_id', 'like', "%{$s}%"))
                ->orWhere('new_data', 'like', "%{$s}%"));
        }
        return $q;
    }

    public function searchable(): array { return ['notes']; }
    public function sortable(): array { return ['created_at' => 'Terbaru']; }

    public function filters(): array
    {
        return [
            $this->requestStatusFilter(),
            Field::make('type', 'Jenis')->type('select')->options(self::TYPES)->apply(fn ($q, $v) => $q->where('request_type', $v)),
            $this->resellerFilter(),
            Field::make('from', 'Dari Tanggal')->type('date')->apply(fn ($q, $v) => $q->whereDate('created_at', '>=', $v)),
            Field::make('to', 'Sampai Tanggal')->type('date')->apply(fn ($q, $v) => $q->whereDate('created_at', '<=', $v)),
        ];
    }

    private static function subject(Model $m): string
    {
        return $m->customer?->name ?? ($m->new_data['name'] ?? '-');
    }

    public function row(Model $m): array
    {
        return [
            'id'       => $m->id,
            'title'    => self::subject($m),
            'subtitle' => (self::TYPES[$m->request_type] ?? $m->type_label) . ' · ' . ($m->reseller?->name ?? '-'),
            'badge'    => self::reqBadge($m->status),
            'meta'     => Field::formatDate($m->created_at) . ($m->customer ? ' · ' . $m->customer->customer_id : ''),
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('subject', 'Pelanggan')->value(fn ($m) => self::subject($m)),
            Field::make('request_type', 'Jenis')->type('select')->options(self::TYPES),
            Field::make('reseller', 'Reseller')->value(fn ($m) => $m->reseller?->name),
            Field::make('status', 'Status')->type('select')->options(self::REQ_STATUS)->badge(self::REQ_TONE),
            Field::make('created_at', 'Diajukan')->type('datetime'),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('subject', 'Pelanggan')->value(fn ($m) => self::subject($m)),
            Field::make('customer_code', 'ID Pelanggan')->value(fn ($m) => $m->customer?->customer_id),
            Field::make('request_type', 'Jenis Request')->type('select')->options(self::TYPES),
            Field::make('reseller', 'Reseller')->value(fn ($m) => $m->reseller?->name),
            Field::make('status', 'Status')->type('select')->options(self::REQ_STATUS)->badge(self::REQ_TONE),
            Field::make('notes', 'Catatan Reseller')->type('textarea'),
            Field::make('admin_notes', 'Catatan Admin')->type('textarea'),
            Field::make('reviewer', 'Direview oleh')->value(fn ($m) => $m->reviewer?->name),
            Field::make('reviewed_at', 'Direview')->type('datetime'),
            Field::make('created_at', 'Diajukan')->type('datetime'),
        ];
    }

    public function detail(Model $m): array
    {
        $old = (array) $m->old_data;
        $new = (array) $m->new_data;
        // Perubahan: field baru yang berbeda dari data lama (seperti tabel "Lama → Baru" web).
        $changes = [];
        foreach ($new as $k => $v) {
            $o = $old[$k] ?? null;
            if ($old && $o == $v) continue;
            $fmt = fn ($x) => is_array($x) ? json_encode($x, JSON_UNESCAPED_UNICODE) : (is_bool($x) ? ($x ? 'Ya' : 'Tidak') : (string) ($x ?? '-'));
            $changes[] = self::line(ucfirst(str_replace('_', ' ', (string) $k)), $v, $old ? $fmt($o) . ' → ' . $fmt($v) : $fmt($v));
        }
        return [
            'fields'   => $this->resolveFields($this->detailFields(), $m),
            'sections' => [['title' => $old ? 'Perubahan (Lama → Baru)' : 'Data Diajukan', 'fields' => $changes]],
        ];
    }

    /** Form edit (requestUpdateEdit): field umum new_data; nilai awal dari new_data. */
    public function formFields(): array
    {
        $nd = fn (string $k) => fn ($m) => ((array) $m->new_data)[$k] ?? null;
        return array_map(fn (Field $f) => $f->on('edit'), [
            Field::make('name', 'Nama')->max(150)->value($nd('name')),
            Field::make('whatsapp', 'No. WhatsApp')->type('phone')->max(20)->value($nd('whatsapp')),
            Field::make('email', 'Email')->type('email')->value($nd('email')),
            Field::make('id_card', 'No. KTP')->max(30)->value($nd('id_card')),
            Field::make('address', 'Alamat')->type('textarea')->value($nd('address')),
            Field::make('package_id', 'Paket')->type('select')->value($nd('package_id'))
                ->options(fn () => Package::where('is_active', true)->where(fn ($q) => $q->whereNotNull('reseller_id')->orWhere('is_official', true))
                    ->orderBy('name')->pluck('name', 'id')->all()),
            Field::make('zone_id', 'Zona')->type('select')->value($nd('zone_id'))
                ->options(fn () => Zone::whereNotNull('reseller_id')->orderBy('name')->pluck('name', 'id')->all()),
            Field::make('billing_date', 'Tanggal Tagihan')->type('number')->min(1)->max(28)->value($nd('billing_date')),
            Field::make('join_date', 'Tanggal Bergabung')->type('date')->value($nd('join_date')),
            Field::make('connection_type', 'Tipe Koneksi')->type('select')->options(['pppoe' => 'PPPoE', 'static' => 'IP Static'])->value($nd('connection_type')),
            Field::make('pppoe_username', 'PPPoE Username')->max(100)->value($nd('pppoe_username'))->showIf('connection_type', '=', 'pppoe'),
            Field::make('pppoe_password', 'PPPoE Password')->max(100)->value($nd('pppoe_password'))->showIf('connection_type', '=', 'pppoe'),
            Field::make('ip_address', 'IP Address')->value($nd('ip_address'))->showIf('connection_type', '=', 'static'),
            Field::make('notes_customer', 'Catatan Pelanggan')->type('textarea')->value($nd('notes')),
            Field::make('notes', 'Catatan Request')->type('textarea')->max(500),
            Field::make('admin_notes', 'Catatan Admin')->type('textarea')->max(500),
        ]);
    }

    public function routes(): array
    {
        return ['update' => 'kemitraan.request-update.edit', 'destroy' => 'kemitraan.request-update.destroy', 'show' => 'kemitraan.request-update.show'];
    }

    public function actions(): array
    {
        return [
            $this->reviewAction('approve', 'Setujui', 'kemitraan.request-update.approve', 'success', 'fa-check', 'Setujui & terapkan permintaan ini ke data pelanggan?'),
            $this->reviewAction('reject', 'Tolak', 'kemitraan.request-update.reject', 'danger', 'fa-xmark', 'Tolak permintaan ini?'),
        ];
    }
}
