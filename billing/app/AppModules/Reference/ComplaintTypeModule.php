<?php

namespace App\AppModules\Reference;

use App\AppModules\Action;
use App\AppModules\AppModule;
use App\AppModules\Field;
use App\Models\ComplaintType;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Pengaturan → Jenis Gangguan (ComplaintTypeController). Modul referensi: CRUD sederhana + 2 aksi toggle.
 */
class ComplaintTypeModule extends AppModule
{
    /** Sama dengan pilihan warna di resources/views/complaint_types/index.blade.php. */
    public const COLORS = [
        'bg-gray-100 text-gray-700'     => 'Abu-abu',
        'bg-blue-100 text-blue-700'     => 'Biru',
        'bg-green-100 text-green-700'   => 'Hijau',
        'bg-yellow-100 text-yellow-700' => 'Kuning',
        'bg-orange-100 text-orange-700' => 'Oranye',
        'bg-red-100 text-red-700'       => 'Merah',
        'bg-purple-100 text-purple-700' => 'Ungu',
        'bg-pink-100 text-pink-700'     => 'Pink',
        'bg-teal-100 text-teal-700'     => 'Teal',
    ];

    public function key(): string { return 'complaint-types'; }
    public function menuRoutes(): array { return ['complaint-types.index']; }
    public function title(): string { return 'Jenis Gangguan'; }
    public function icon(): string { return 'fa-tags'; }

    /** Sama dengan ComplaintTypeController::index (semua jenis, urut nama). */
    public function query(User $user, Request $request): Builder
    {
        return ComplaintType::query()->orderBy('name');
    }

    public function defaultSort(): array { return ['name', 'asc']; }
    public function sortable(): array { return ['name' => 'Nama', 'created_at' => 'Tanggal dibuat']; }
    public function searchable(): array { return ['name', 'description']; }

    public function filters(): array
    {
        return [
            Field::make('status', 'Status')->type('select')
                ->options(['active' => 'Aktif', 'inactive' => 'Nonaktif'])
                ->apply(fn ($q, $v) => $q->where('is_active', $v === 'active')),
            Field::make('show_in_app', 'Tampil di Aplikasi')->type('toggle'),
        ];
    }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => $model->name,
            'subtitle' => $model->description ?: (self::COLORS[$model->color] ?? null),
            'badge'    => $model->is_active ? ['label' => 'Aktif', 'tone' => 'success'] : ['label' => 'Nonaktif', 'tone' => 'neutral'],
            'meta'     => $model->show_in_app ? 'Tampil di aplikasi' : 'Disembunyikan dari aplikasi',
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('name', 'Nama'),
            Field::make('is_active', 'Aktif')->type('toggle')->badge(['1' => 'success', '0' => 'neutral']),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('name', 'Nama Jenis'),
            Field::make('color', 'Warna Label')->type('select')->options(self::COLORS),
            Field::make('description', 'Deskripsi')->type('textarea'),
            Field::make('is_active', 'Aktif')->type('toggle'),
            Field::make('show_in_app', 'Tampil di Aplikasi Pelanggan')->type('toggle'),
            Field::make('created_at', 'Dibuat')->type('datetime'),
        ];
    }

    /** Nama input sama dengan form modal web (name, color, description, show_in_app). */
    public function formFields(): array
    {
        return [
            Field::make('name', 'Nama Jenis')->required()->max(100)->placeholder('cth: Internet Lambat'),
            Field::make('color', 'Warna Label')->type('select')->required()->options(self::COLORS)->default('bg-gray-100 text-gray-700'),
            Field::make('description', 'Deskripsi')->type('textarea')->placeholder('Keterangan opsional...'),
            Field::make('show_in_app', 'Tampilkan di Aplikasi Pelanggan')->type('toggle')->default(true)
                ->help('Jika dimatikan, jenis ini tidak muncul saat pelanggan buat tiket'),
        ];
    }

    public function routes(): array
    {
        return [
            'store'   => 'complaint-types.store',
            'update'  => 'complaint-types.update',
            'destroy' => 'complaint-types.destroy',
        ];
    }

    public function actions(): array
    {
        return [
            Action::make('toggle', 'Aktif/Nonaktif')->route('complaint-types.toggle')->icon('fa-power-off')
                ->labelUsing(fn ($m) => $m->is_active ? 'Nonaktifkan' : 'Aktifkan')
                ->confirm('Ubah status jenis gangguan ini?'),
            Action::make('toggle-app', 'Tampil di Aplikasi')->route('complaint-types.toggle-app')->icon('fa-mobile-screen-button')
                ->labelUsing(fn ($m) => $m->show_in_app ? 'Sembunyikan dari Aplikasi' : 'Tampilkan di Aplikasi')
                ->tone('neutral'),
        ];
    }
}
