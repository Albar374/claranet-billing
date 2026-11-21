<?php

namespace App\AppModules\Pelanggan;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Models\SalesLead;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Sales → Lead Management (LeadController). CRUD lewat leads.store/update/destroy + aksi catat progres.
 * Default daftar = lead yang belum konversi (filter status "Semua" untuk menampilkan semua).
 */
class LeadModule extends PelangganModule
{
    public const STATUS = ['baru' => 'Baru', 'dihubungi' => 'Dihubungi', 'tertarik' => 'Tertarik', 'konversi' => 'Konversi', 'batal' => 'Batal'];
    public const STATUS_TONE = ['baru' => 'info', 'dihubungi' => 'warning', 'tertarik' => 'success', 'konversi' => 'success', 'batal' => 'neutral'];
    public const EDITABLE_STATUS = ['baru' => 'Baru', 'dihubungi' => 'Dihubungi', 'tertarik' => 'Tertarik', 'batal' => 'Batal'];

    public function key(): string { return 'leads'; }
    public function menuRoutes(): array { return ['leads.index']; }
    public function title(): string { return 'Lead Management'; }
    public function icon(): string { return 'fa-user-tag'; }

    public function query(User $user, Request $request): Builder
    {
        $q = SalesLead::with(['package', 'creator']);
        if (($s = $this->takeSearch($request)) !== '') {
            $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")->orWhere('whatsapp', 'like', "%{$s}%")
                ->orWhere('nik', 'like', "%{$s}%")->orWhere('address', 'like', "%{$s}%"));
        }
        // Default: hanya lead yang BELUM jadi request pemasangan (sama dengan LeadController::index).
        if ($this->hidesByDefault($request, 'status')) {
            $q->where('status', '!=', 'konversi');
        }

        return $q;
    }

    public function searchable(): array { return ['name', 'whatsapp', 'nik', 'address']; }
    public function defaultSort(): array { return ['created_at', 'desc']; }
    public function sortable(): array { return ['created_at' => 'Terbaru', 'name' => 'Nama']; }

    private function salesUsers(): \Closure
    {
        return fn () => User::whereHas('roles', fn ($q) => $q->where('portal', 'sales'))->orderBy('name')->pluck('name', 'id')->all();
    }

    public function filters(): array
    {
        return [
            Field::make('status', 'Status')->type('select')->options(['all' => 'Semua'] + self::STATUS)
                ->apply(fn ($q, $v) => $v === 'all' ? null : $q->where('status', $v)),
            Field::make('sales_id', 'Sales')->type('select')->options($this->salesUsers())
                ->apply(fn ($q, $v) => $q->where('created_by', $v)),
        ];
    }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => $model->name,
            'subtitle' => collect([$model->whatsapp, $model->lead_type === 'dedicated' ? ($model->service ?: 'Dedicated') : $model->package?->name])->filter()->implode(' · ') ?: null,
            'badge'    => ['label' => self::STATUS[$model->status] ?? (string) $model->status, 'tone' => self::STATUS_TONE[$model->status] ?? 'neutral'],
            'meta'     => $model->sales_display ? 'Sales: ' . $model->sales_display : null,
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('name', 'Nama'),
            Field::make('whatsapp', 'WhatsApp')->type('phone'),
            Field::make('status', 'Status')->type('select')->options(self::STATUS)->badge(self::STATUS_TONE),
            Field::make('sales', 'Sales')->value(fn ($m) => $m->sales_display),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('name', 'Nama'),
            Field::make('whatsapp', 'No. WhatsApp')->type('phone'),
            Field::make('email', 'Email')->type('email'),
            Field::make('nik', 'NIK'),
            Field::make('address', 'Alamat')->type('textarea'),
            Field::make('status', 'Status')->type('select')->options(self::STATUS)->badge(self::STATUS_TONE),
            Field::make('lead_type', 'Tipe Lead')->type('select')->options(['home' => 'Home (Rumahan)', 'dedicated' => 'Dedicated']),
            Field::make('package', 'Paket')->value(fn ($m) => $m->package ? $m->package->name . ' · ' . Field::formatMoney($m->package->price) : null),
            Field::make('service', 'Layanan (Dedicated)'),
            Field::make('existing_isp', 'ISP Saat Ini'),
            Field::make('existing_fee', 'Biaya ISP Saat Ini')->money(),
            Field::make('maps_pin', 'Titik Lokasi'),
            Field::make('sales', 'Sales')->value(fn ($m) => $m->sales_display),
            Field::make('notes', 'Catatan')->type('textarea'),
            Field::make('created_at', 'Dibuat')->type('datetime'),
        ];
    }

    public function detail(Model $model): array
    {
        $model->loadMissing('progress.creator');
        return parent::detail($model) + ['sections' => [
            ['title' => 'Progres Follow-up', 'fields' => $model->progress->map(fn ($p) => self::line(
                Field::formatDate($p->created_at) . ' · ' . ($p->creator?->name ?? '-'),
                $p->note,
                (self::STATUS[$p->status] ?? $p->status) . ' — ' . $p->note
            ))->values()->all()],
        ]];
    }

    /** Input sama dengan leads/form.blade.php. */
    public function formFields(): array
    {
        return [
            Field::make('name', 'Nama')->required()->max(150),
            Field::make('whatsapp', 'No. WhatsApp')->type('phone')->required()->max(30),
            Field::make('email', 'Email')->type('email')->max(150),
            Field::make('nik', 'NIK')->max(30),
            Field::make('address', 'Alamat')->type('textarea')->max(500),
            Field::make('status', 'Status')->type('select')->options(self::EDITABLE_STATUS)->default('baru'),
            Field::make('existing_isp', 'ISP Saat Ini')->max(150),
            Field::make('existing_fee', 'Biaya ISP Saat Ini')->money()->min(0),
            Field::make('lead_type', 'Tipe Lead')->type('select')->options(['home' => 'Home (Rumahan)', 'dedicated' => 'Dedicated'])->default('home'),
            Field::make('package_id', 'Paket')->type('select')->options($this->ispPackageOptions())->showIf('lead_type', '=', 'home'),
            Field::make('service', 'Layanan Dedicated')->max(200)->showIf('lead_type', '=', 'dedicated'),
            Field::make('latitude', 'Latitude')->type('number')->min(-90)->max(90)
                ->value(fn ($m) => self::pin($m->maps_pin)[0]),
            Field::make('longitude', 'Longitude')->type('number')->min(-180)->max(180)
                ->value(fn ($m) => self::pin($m->maps_pin)[1]),
            Field::make('notes', 'Catatan')->type('textarea')->max(500),
        ];
    }

    private static function pin(?string $pin): array
    {
        [$lat, $lng] = array_pad(explode(',', (string) $pin, 2), 2, null);
        return [is_numeric(trim((string) $lat)) ? (float) $lat : null, is_numeric(trim((string) $lng)) ? (float) $lng : null];
    }

    public function routes(): array
    {
        return ['store' => 'leads.store', 'update' => 'leads.update', 'destroy' => 'leads.destroy'];
    }

    /** Lead yang sudah konversi tidak bisa diedit (LeadController::edit/update). */
    public function allows(string $ability, Model $model): bool
    {
        return $ability === 'edit' ? !$model->isConverted() : true;
    }

    public function actions(): array
    {
        return [
            Action::make('progress', 'Catat Progres')->route('leads.progress')->icon('fa-comment-dots')->tone('primary')
                ->fields([
                    Field::make('note', 'Catatan Progres')->type('textarea')->required()->max(1000),
                    Field::make('status', 'Ubah Status')->type('select')->options(self::EDITABLE_STATUS)->help('Kosong = status tetap'),
                ]),
        ];
    }
}
