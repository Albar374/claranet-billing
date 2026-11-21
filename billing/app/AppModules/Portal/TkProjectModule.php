<?php

namespace App\AppModules\Portal;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Models\ProjectTicket;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Teknisi → Tiket Project (projectTickets + project-ticket-show): hanya project yang ditugaskan ke
 * teknisi ini. Aksi: input barang dari Stok Saya, upload foto per slot (maks 5), selesaikan project.
 */
class TkProjectModule extends TeknisiBase
{
    public const STATUS = ['open' => 'Terbuka', 'in_progress' => 'Dikerjakan', 'done' => 'Selesai', 'closed' => 'Ditutup', 'cancelled' => 'Dibatalkan'];
    public const STATUS_TONE = ['open' => 'warning', 'in_progress' => 'info', 'done' => 'success', 'closed' => 'neutral', 'cancelled' => 'danger'];

    public function key(): string { return 'tk-projects'; }
    public function menuRoutes(): array { return ['teknisi.project-tickets.index']; }
    public function title(): string { return 'Tiket Project'; }
    public function icon(): string { return 'fa-diagram-project'; }

    public function query(User $user, Request $request): Builder
    {
        return ProjectTicket::with(['technicians', 'createdBy'])
            ->whereHas('technicians', fn ($t) => $t->where('users.id', $user->id));
    }

    public function searchable(): array { return ['project_number', 'name', 'client_name']; }
    public function defaultSort(): array { return ['created_at', 'desc']; }

    public function filters(): array
    {
        return [Field::make('status', 'Status')->type('select')->options(self::STATUS)];
    }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => $model->project_number . ' · ' . $model->name,
            'subtitle' => collect([$model->client_name, $model->location])->filter()->implode(' · ') ?: null,
            'badge'    => self::badgeOf(self::STATUS, self::STATUS_TONE, $model->status),
            'meta'     => collect([$model->type_label, $model->priority_label, $model->target_date ? 'Target ' . Field::formatDate($model->target_date, 'date') : null])->filter()->implode(' · '),
        ];
    }

    public function detailFields(): array
    {
        $out = [
            Field::make('project_number', 'No. Project'),
            Field::make('name', 'Nama Project'),
            Field::make('type_label', 'Jenis'),
            Field::make('status', 'Status')->type('select')->options(self::STATUS)->badge(self::STATUS_TONE),
            Field::make('priority_label', 'Prioritas'),
            Field::make('client_name', 'Klien'),
            Field::make('location', 'Lokasi')->type('textarea'),
            Field::make('coords', 'Koordinat')->type('location')->value(fn ($m) => self::latLng($m->latitude, $m->longitude)),
            Field::make('start_date', 'Mulai')->type('datetime'),
            Field::make('target_date', 'Target Selesai')->type('datetime'),
            Field::make('technicians', 'Teknisi')->value(fn ($m) => self::names($m->technicians)),
            Field::make('description', 'Deskripsi')->type('textarea'),
            Field::make('notes', 'Catatan')->type('textarea'),
            Field::make('created_by_name', 'Dibuat oleh')->value(fn ($m) => $m->createdBy?->name),
            Field::make('completed_at', 'Diselesaikan')->type('datetime'),
        ];
        foreach (ProjectTicket::PHOTO_COLUMNS as $i => $col) {
            $out[] = Field::make($col, 'Foto ' . ($i + 1))->type('image')->value(fn ($m) => self::photo($m->$col));
        }
        return $out;
    }

    public function detail(Model $model): array
    {
        $model->loadMissing(['plannedItems.item', 'items.item']);
        return parent::detail($model) + ['sections' => [
            ['title' => 'Rencana Barang', 'fields' => $model->plannedItems->map(fn ($p) => self::line(
                $p->item?->name ?? '-', $p->qty, 'Qty ' . $p->qty . ($p->length_m ? ' · ' . $p->length_m . ' m' : '') . ($p->sn ? ' · SN ' . $p->sn : '')
            ))->values()->all()],
            ['title' => 'Barang Terpakai', 'fields' => $model->items->map(fn ($t) => self::line(
                ($t->item?->name ?? '-') . ' × ' . $t->quantity, $t->sn, ($t->sn ? 'SN ' . $t->sn . ' · ' : '') . Field::formatDate($t->created_at)
            ))->values()->all()],
        ]];
    }

    public function actions(): array
    {
        $open = fn ($m) => $m && !in_array($m->status, ['done', 'closed', 'cancelled'], true);
        return [
            Action::make('items', 'Input Barang')->route('teknisi.project-tickets.items')->icon('fa-box')
                ->visible(fn ($m) => $m && !in_array($m->status, ['done', 'cancelled'], true))
                ->fields([
                    self::holdingField(),
                    Field::make('qty', 'Jumlah')->type('number')->required()->min(1)->default(1),
                    Field::make('sn', 'Serial Number')->max(2000)->help('Wajib untuk ONT, pisahkan koma sejumlah qty'),
                    Field::make('notes', 'Catatan')->type('textarea')->max(500),
                ])
                ->input(fn ($m, $d) => ['items' => [['id' => $d['item_id'] ?? null, 'qty' => $d['qty'] ?? null, 'sn' => $d['sn'] ?? null]]]),
            Action::make('photo', 'Upload Foto')->route('teknisi.project-tickets.photos')->icon('fa-camera')
                ->visible(fn ($m) => $m && !in_array($m->status, ['done', 'cancelled'], true))
                ->fields([
                    Field::make('slot', 'Slot Foto')->type('select')->required()->default('photo_1')
                        ->options(['photo_1' => 'Foto 1', 'photo_2' => 'Foto 2', 'photo_3' => 'Foto 3', 'photo_4' => 'Foto 4', 'photo_5' => 'Foto 5']),
                    Field::make('photo', 'Foto')->type('image')->required()->help('Maks 10 MB, menimpa foto lama di slot ini'),
                ]),
            Action::make('complete', 'Selesaikan Project')->route('teknisi.project-tickets.complete')->icon('fa-circle-check')->tone('success')
                ->visible($open)->confirm('Selesaikan project? Wajib minimal 1 barang & 1 foto.'),
        ];
    }
}
