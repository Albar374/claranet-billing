<?php

namespace App\AppModules\Kemitraan;

use App\AppModules\Field;
use App\Models\PaketChangeRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Kemitraan → Request → Request Paket (KemitraanPaketController::requestIndex). Permintaan reseller
 * tambah/ubah/hapus paket, profile MikroTik, IP pool (atau bundel). Default status Pending seperti web;
 * setujui (diterapkan + auto-sync MikroTik oleh web), tolak, hapus dari riwayat.
 */
class PaketRequestModule extends KemitraanModule
{
    public const ENTITY = ['package' => 'Paket Internet', 'profile' => 'Profile MikroTik', 'pool' => 'IP Pool', 'bundled' => 'Paket + Profile + Pool'];
    public const ACTION = ['create' => 'Tambah', 'update' => 'Edit', 'delete' => 'Hapus'];

    public function key(): string { return 'kemitraan-paket-requests'; }
    public function menuRoutes(): array { return ['kemitraan.paket.request.index']; }
    public function title(): string { return 'Request Paket'; }
    public function icon(): string { return 'fa-box'; }

    /** Web: status default 'pending' (hanya daftar; detail/aksi per id tidak dibatasi). */
    public function query(User $user, Request $request): Builder
    {
        $q = self::scopeSafeReseller(PaketChangeRequest::with(['reseller', 'reviewer', 'creator']));
        $status = $this->filterValue($request, 'status');
        if ($request->route('id') === null && ($status === null || $status === '')) {
            $q->where('status', 'pending');
        }
        return $q;
    }

    public function sortable(): array { return ['created_at' => 'Terbaru']; }

    public function filters(): array
    {
        return [
            Field::make('status', 'Status')->type('select')->default('pending')
                ->options(self::REQ_STATUS + ['all' => 'Semua'])
                ->apply(fn ($q, $v) => $v === 'all' ? null : $q->where('status', $v)),
            $this->resellerFilter(),
            Field::make('entity_type', 'Tipe')->type('select')->options(self::ENTITY),
        ];
    }

    private static function itemName(Model $m): string
    {
        return $m->new_data['name'] ?? ($m->old_data['name'] ?? ($m->new_data['package']['name'] ?? '-'));
    }

    public function row(Model $m): array
    {
        return [
            'id'       => $m->id,
            'title'    => (self::ACTION[$m->action] ?? $m->action) . ' ' . (self::ENTITY[$m->entity_type] ?? $m->entity_type) . ': ' . self::itemName($m),
            'subtitle' => $m->reseller?->name,
            'badge'    => self::reqBadge($m->status),
            'meta'     => Field::formatDate($m->created_at) . ($m->status !== 'pending' && $m->reviewer ? ' · oleh ' . $m->reviewer->name : ''),
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('reseller', 'Reseller')->value(fn ($m) => $m->reseller?->name),
            Field::make('entity_type', 'Tipe')->type('select')->options(self::ENTITY),
            Field::make('action', 'Aksi')->type('select')->options(self::ACTION),
            Field::make('status', 'Status')->type('select')->options(self::REQ_STATUS)->badge(self::REQ_TONE),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('reseller', 'Reseller')->value(fn ($m) => $m->reseller?->name),
            Field::make('entity_type', 'Tipe')->type('select')->options(self::ENTITY),
            Field::make('action', 'Aksi')->type('select')->options(self::ACTION),
            Field::make('item', 'Nama')->value(fn ($m) => self::itemName($m)),
            Field::make('status', 'Status')->type('select')->options(self::REQ_STATUS)->badge(self::REQ_TONE),
            Field::make('creator', 'Diajukan oleh')->value(fn ($m) => $m->creator?->name),
            Field::make('created_at', 'Diajukan')->type('datetime'),
            Field::make('admin_notes', 'Catatan Admin')->type('textarea'),
            Field::make('reviewer', 'Direview oleh')->value(fn ($m) => $m->reviewer?->name),
            Field::make('reviewed_at', 'Direview')->type('datetime'),
        ];
    }

    public function detail(Model $m): array
    {
        $sections = [];
        if ($m->new_data) $sections[] = ['title' => 'Data Baru', 'fields' => self::dataLines($m->new_data)];
        if ($m->old_data) $sections[] = ['title' => 'Data Lama', 'fields' => self::dataLines($m->old_data)];
        return ['fields' => $this->resolveFields($this->detailFields(), $m), 'sections' => $sections];
    }

    public function routes(): array
    {
        return ['destroy' => 'kemitraan.paket.request.destroy'];
    }

    public function actions(): array
    {
        return [
            $this->reviewAction('approve', 'Setujui', 'kemitraan.paket.request.approve', 'success', 'fa-check', 'Setujui & terapkan permintaan ini?'),
            $this->reviewAction('reject', 'Tolak', 'kemitraan.paket.request.reject', 'danger', 'fa-xmark', 'Tolak permintaan ini?'),
        ];
    }
}
