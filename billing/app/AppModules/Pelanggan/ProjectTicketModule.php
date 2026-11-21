<?php

namespace App\AppModules\Pelanggan;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Models\ProjectTicket;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Tiket → Tiket Project (ProjectTicketController). CRUD lewat project-tickets.store/update/destroy,
 * aksi ubah status, tutup (close) & kirim WA teknisi. Rencana barang tidak diubah dari aplikasi:
 * saat update, rencana barang yang ada ikut dikirim ulang agar tidak terhapus.
 */
class ProjectTicketModule extends PelangganModule
{
    public const TYPE = ['umum' => 'Umum', 'odp' => 'ODP', 'odc' => 'ODC', 'fo_cut' => 'FO CUT'];
    public const STATUS = ['open' => 'Terbuka', 'in_progress' => 'Dikerjakan', 'done' => 'Selesai', 'closed' => 'Ditutup', 'cancelled' => 'Dibatalkan'];
    public const STATUS_TONE = ['open' => 'warning', 'in_progress' => 'info', 'done' => 'success', 'closed' => 'neutral', 'cancelled' => 'neutral'];
    public const PRIORITY_ID = ['low' => 'Rendah', 'medium' => 'Sedang', 'high' => 'Tinggi', 'critical' => 'Kritis'];

    public function key(): string { return 'project-tickets'; }
    public function menuRoutes(): array { return ['project-tickets.index']; }
    public function title(): string { return 'Tiket Project'; }
    public function icon(): string { return 'fa-diagram-project'; }

    public function query(User $user, Request $request): Builder
    {
        return ProjectTicket::with(['technicians', 'createdBy']);
    }

    public function searchable(): array { return ['project_number', 'name', 'client_name', 'location']; }
    public function defaultSort(): array { return ['created_at', 'desc']; }
    public function sortable(): array { return ['created_at' => 'Terbaru', 'target_date' => 'Target selesai', 'priority' => 'Prioritas']; }

    public function filters(): array
    {
        return [
            Field::make('status', 'Status')->type('select')->options(self::STATUS),
            Field::make('type', 'Jenis')->type('select')->options(self::TYPE),
        ];
    }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => $model->project_number . ' · ' . $model->name,
            'subtitle' => collect([self::TYPE[$model->type] ?? $model->type, $model->location])->filter()->implode(' · ') ?: null,
            'badge'    => ['label' => self::STATUS[$model->status] ?? (string) $model->status, 'tone' => self::STATUS_TONE[$model->status] ?? 'neutral'],
            'meta'     => collect([self::PRIORITY_ID[$model->priority] ?? null, 'Teknisi: ' . self::names($model->technicians)])->filter()->implode(' · '),
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('project_number', 'No. Project'),
            Field::make('name', 'Nama'),
            Field::make('type', 'Jenis')->type('select')->options(self::TYPE),
            Field::make('status', 'Status')->type('select')->options(self::STATUS)->badge(self::STATUS_TONE),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('project_number', 'No. Project'),
            Field::make('name', 'Nama Project'),
            Field::make('type', 'Jenis')->type('select')->options(self::TYPE),
            Field::make('status', 'Status')->type('select')->options(self::STATUS)->badge(self::STATUS_TONE),
            Field::make('priority', 'Prioritas')->type('select')->options(self::PRIORITY_ID)->badge(self::PRIORITY_TONE),
            Field::make('technicians_names', 'Teknisi')->value(fn ($m) => self::names($m->technicians)),
            Field::make('location', 'Lokasi'),
            Field::make('coords', 'Koordinat')->type('location')
                ->value(fn ($m) => $m->latitude && $m->longitude ? ['lat' => (float) $m->latitude, 'lng' => (float) $m->longitude] : null)
                ->display(fn ($v) => $v ? number_format($v['lat'], 6) . ', ' . number_format($v['lng'], 6) : '-'),
            Field::make('start_date', 'Waktu Mulai')->type('datetime'),
            Field::make('target_date', 'Waktu Selesai (target)')->type('datetime'),
            Field::make('description', 'Deskripsi')->type('textarea'),
            Field::make('notes', 'Catatan')->type('textarea'),
            Field::make('created_by_name', 'Dibuat oleh')->value(fn ($m) => $m->createdBy?->name),
            Field::make('completed_at', 'Selesai')->type('datetime'),
            Field::make('closed_at', 'Ditutup')->type('datetime'),
        ];
    }

    public function detail(Model $model): array
    {
        $model->loadMissing('plannedItems.item');
        return parent::detail($model) + ['sections' => [
            ['title' => 'Rencana Barang', 'fields' => $model->plannedItems->map(fn ($p) => self::line(
                $p->item?->name ?? ('Barang #' . $p->inventory_item_id),
                $p->qty,
                $p->length_m ? Field::formatNumber($p->length_m) . ' m' : $p->qty . ' pcs' . ($p->sn ? ' · SN ' . $p->sn : '')
            ))->values()->all()],
        ]];
    }

    /** Input sama dengan project-tickets/_form.blade.php (tanpa rencana barang). */
    public function formFields(): array
    {
        return [
            Field::make('name', 'Nama Project')->required()->max(200),
            Field::make('type', 'Jenis')->type('select')->required()->options(self::TYPE)->default('umum'),
            Field::make('priority', 'Prioritas')->type('select')->required()->options(self::PRIORITY_ID)->default('medium'),
            Field::make('status', 'Status')->type('select')->required()
                ->options(['open' => 'Terbuka', 'in_progress' => 'Dikerjakan', 'done' => 'Selesai', 'cancelled' => 'Dibatalkan'])->default('open'),
            Field::make('start_date', 'Waktu Mulai')->type('datetime'),
            Field::make('target_date', 'Waktu Selesai')->type('datetime'),
            Field::make('description', 'Deskripsi')->type('textarea')->max(5000),
            Field::make('technicians', 'Teknisi')->type('multiselect')->options($this->technicianOptions())
                ->value(fn ($m) => $m->technicians->pluck('id')->all()),
            Field::make('location', 'Lokasi')->max(255),
            Field::make('latitude', 'Latitude')->type('number')->min(-90)->max(90),
            Field::make('longitude', 'Longitude')->type('number')->min(-180)->max(180),
            Field::make('notes', 'Catatan')->type('textarea')->max(2000),
            Field::make('send_notification', 'Kirim WA ke teknisi')->type('toggle')->default(false)->on('create'),
        ];
    }

    /** Update web menyinkron ulang rencana barang dari input `items` → kirim ulang yang sudah ada. */
    public function extraInput(string $mode, ?Model $model, array $data): array
    {
        if ($mode !== 'edit' || !$model) return [];
        $items = $model->plannedItems()->get()->map(fn ($p) => array_filter([
            'id'       => $p->inventory_item_id,
            'qty'      => $p->qty,
            'length_m' => $p->length_m !== null ? (string) $p->length_m : null,
            'sn'       => $p->sn ? array_values(array_filter(array_map('trim', explode(',', $p->sn)))) : null,
        ], fn ($v) => $v !== null))->values()->all();

        return $items ? ['items' => $items] : [];
    }

    public function routes(): array
    {
        return ['store' => 'project-tickets.store', 'update' => 'project-tickets.update', 'destroy' => 'project-tickets.destroy', 'show' => 'project-tickets.show'];
    }

    public function actions(): array
    {
        return [
            Action::make('status', 'Ubah Status')->route('project-tickets.update-status')->method('PATCH')->icon('fa-arrows-rotate')->tone('primary')
                ->fields([Field::make('status', 'Status')->type('select')->required()
                    ->options(['open' => 'Terbuka', 'in_progress' => 'Dikerjakan', 'done' => 'Selesai', 'cancelled' => 'Dibatalkan'])]),
            Action::make('close', 'Tutup Project')->route('project-tickets.close')->icon('fa-lock')->tone('success')
                ->visible(fn ($m) => $m && !in_array($m->status, ['closed', 'cancelled'], true))
                ->confirm('Tutup (close) project ini secara final?'),
            Action::make('notify-tech', 'Kirim WA Teknisi')->route('project-tickets.notify-tech')->icon('fa-whatsapp')->tone('neutral')
                ->confirm('Kirim notifikasi WhatsApp ke teknisi project ini?'),
        ];
    }
}
