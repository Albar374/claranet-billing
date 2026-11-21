<?php

namespace App\AppModules\Reseller;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Models\CustomerChangeRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Portal Reseller → Request Update (ResellerPortalController::changeRequests). Riwayat permintaan
 * reseller ke admin (tambah/edit pelanggan, ubah status, pending invoice, ...). Filter status & jenis,
 * cari nama/ID pelanggan atau isi new_data. Aksi: ubah catatan (pending), hapus (selain disetujui).
 */
class ChangeRequestModule extends ResellerModule
{
    public const STATUS = ['pending' => 'Menunggu', 'approved' => 'Disetujui', 'rejected' => 'Ditolak'];
    public const TONE = ['pending' => 'warning', 'approved' => 'success', 'rejected' => 'danger'];
    public const TYPES = [
        'create' => 'Tambah Pelanggan', 'update' => 'Edit Data', 'technical' => 'Edit Data Teknis', 'field_photos' => 'Upload Foto Lapangan',
        'set_off' => 'Set Off Sementara', 'unset_off' => 'Aktifkan dari Off', 'set_inactive' => 'Nonaktifkan Permanen',
        'set_active' => 'Aktifkan dari Nonaktif', 'install_ticket' => 'Tiket Pemasangan', 'invoice_set_pending' => 'Pending Invoice',
    ];

    public function key(): string { return 'reseller-requests'; }
    public function menuRoutes(): array { return ['reseller.requests']; }
    public function title(): string { return 'Request Update'; }
    public function icon(): string { return 'fa-clipboard-check'; }

    public function query(User $user, Request $request): Builder
    {
        $q = CustomerChangeRequest::with(['customer', 'reviewer'])->where('reseller_id', $this->rid($user));
        if (($s = $this->takeSearch($request)) !== '') {
            $q->where(fn ($w) => $w->whereHas('customer', fn ($c) => $c->where('name', 'like', "%{$s}%")->orWhere('customer_id', 'like', "%{$s}%"))
                ->orWhere('new_data', 'like', "%{$s}%"));
        }
        return $q->latest();
    }

    public function searchable(): array { return ['notes']; }

    public function filters(): array
    {
        return [
            Field::make('status', 'Status')->type('select')->options(self::STATUS),
            Field::make('type', 'Jenis')->type('select')->options(self::TYPES)->apply(fn ($q, $v) => $q->where('request_type', $v)),
        ];
    }

    private static function subject(Model $m): string
    {
        $nd = (array) ($m->new_data ?? []);
        return $m->customer?->name ?? ($nd['name'] ?? $nd['prospect_name'] ?? $nd['invoice_number'] ?? '-');
    }

    public function row(Model $m): array
    {
        return [
            'id'       => $m->id,
            'title'    => self::subject($m),
            'subtitle' => (self::TYPES[$m->request_type] ?? $m->request_type) . ' · ' . Field::formatDate($m->created_at),
            'badge'    => ['label' => self::STATUS[$m->status] ?? $m->status, 'tone' => self::TONE[$m->status] ?? 'neutral'],
            'meta'     => $m->admin_notes ? 'Admin: ' . $m->admin_notes : $m->notes,
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('request_type', 'Jenis')->type('select')->options(self::TYPES),
            Field::make('subject', 'Pelanggan')->value(fn ($m) => self::subject($m)),
            Field::make('status', 'Status')->type('select')->options(self::STATUS)->badge(self::TONE),
            Field::make('notes', 'Catatan Saya')->type('textarea'),
            Field::make('admin_notes', 'Catatan Admin')->type('textarea'),
            Field::make('reviewer', 'Diproses Oleh')->value(fn ($m) => $m->reviewer?->name),
            Field::make('reviewed_at', 'Diproses')->type('datetime'),
            Field::make('created_at', 'Diajukan')->type('datetime'),
        ];
    }

    private static function dataLines(?array $data): array
    {
        $out = [];
        foreach ($data ?? [] as $k => $v) {
            if (is_array($v)) $v = json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if (is_bool($v)) $v = $v ? 'Ya' : 'Tidak';
            $out[] = self::line(ucfirst(str_replace('_', ' ', (string) $k)), $v);
        }
        return $out;
    }

    public function detail(Model $m): array
    {
        $sections = [];
        if ($new = self::dataLines((array) ($m->new_data ?? []))) $sections[] = ['title' => 'Data Baru', 'fields' => $new];
        if ($old = self::dataLines((array) ($m->old_data ?? []))) $sections[] = ['title' => 'Data Lama', 'fields' => $old];
        return ['fields' => $this->resolveFields($this->detailFields(), $m), 'sections' => $sections];
    }

    public function routes(): array
    {
        return ['destroy' => 'reseller.requests.destroy'];
    }

    /** Web: request yang sudah disetujui tidak bisa dihapus. */
    public function allows(string $ability, Model $m): bool
    {
        return $ability !== 'delete' || $m->status !== 'approved';
    }

    public function actions(): array
    {
        return [
            // Modal "Edit catatan" (PUT requests.notes) — hanya status pending.
            Action::make('notes', 'Ubah Catatan')->route('reseller.requests.notes')->method('PUT')->icon('fa-pen')
                ->visible(fn ($m) => $m && $m->status === 'pending')
                ->fields($this->prefill([Field::make('notes', 'Catatan')->type('textarea')->max(500)])),
        ];
    }
}
