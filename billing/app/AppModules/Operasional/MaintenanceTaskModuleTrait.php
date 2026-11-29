<?php

namespace App\AppModules\Operasional;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Models\User;
use App\Support\Features\Maintenance\Maintenance;
use App\Support\Features\Maintenance\MaintenanceTask;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Isi bersama modul "Tugas Perawatan" (admin: MaintenanceTaskModule, portal teknisi: TkMaintenanceTaskModule).
 * Kelas pemakai menyediakan scopeTasks() (cakupan data, salinan controller web) dan completeRoute() (route web
 * "selesaikan" yang dipanggil lewat WebProxy — aturan checklist identik dengan web).
 * Daftar default hanya tugas terbuka; filter Status "Selesai"/"Semua" membuka riwayat.
 */
trait MaintenanceTaskModuleTrait
{
    abstract protected function scopeTasks(Builder $q, User $user): void;

    abstract protected function completeRoute(): string;

    public function query(User $user, Request $request): Builder
    {
        $q = MaintenanceTask::query()->with(['assignee:id,name', 'completer:id,name'])->withCount([
            'items as items_total',
            'items as items_filled' => fn ($w) => $w->whereNotNull('result'),
        ]);
        $this->scopeTasks($q, $user);

        $f = $request->query('f', []);
        $status = is_array($f) ? (string) ($f['status'] ?? '') : '';
        $listing = $request->route('id') === null;
        $today = now()->toDateString();
        match ($status) {
            'overdue' => $q->whereIn('maintenance_tasks.status', Maintenance::OPEN)->whereDate('maintenance_tasks.due_date', '<', $today),
            'done'    => $q->where('maintenance_tasks.status', 'done'),
            'all'     => null,
            default   => $listing ? $q->whereIn('maintenance_tasks.status', Maintenance::OPEN) : null,
        };
        return $q;
    }

    public function defaultSort(): array { return ['due_date', 'asc']; }

    public function sortable(): array
    {
        return ['due_date' => 'Jatuh Tempo', 'title' => 'Nama Tugas', 'asset_label' => 'Aset', 'completed_at' => 'Tanggal Selesai'];
    }

    public function searchable(): array { return ['title', 'asset_label']; }

    public function filters(): array
    {
        return [
            // Dibaca di query() (default: hanya tugas terbuka).
            Field::make('status', 'Status')->type('select')
                ->options(['open' => 'Belum selesai', 'overdue' => 'Terlambat', 'done' => 'Selesai', 'all' => 'Semua'])
                ->apply(fn () => null),
            Field::make('asset_type', 'Tipe Aset')->type('select')->options(Maintenance::ASSET_TYPES)
                ->apply(fn ($q, $v) => $q->where('maintenance_tasks.asset_type', (string) $v)),
        ];
    }

    public function listSummary(Builder $q, User $user): array
    {
        $rows = (clone $q)->setEagerLoads([])->get(['maintenance_tasks.id', 'maintenance_tasks.status', 'maintenance_tasks.due_date']);
        $late = $rows->filter(fn ($t) => $t->isLate())->count();
        return [
            ['label' => 'Tugas', 'value' => $rows->count(), 'type' => 'number'],
            ['label' => 'Terlambat', 'value' => $late, 'type' => 'number', 'tone' => $late ? 'danger' : 'neutral'],
        ];
    }

    public function row(Model $m): array
    {
        /** @var MaintenanceTask $m */
        return [
            'id'       => $m->id,
            'title'    => $m->title,
            'subtitle' => $m->assetTypeLabel() . ' · ' . ($m->asset_label ?: '-'),
            'badge'    => ['label' => $m->statusLabel(), 'tone' => $m->statusTone()],
            'meta'     => 'Tempo ' . $m->due_date?->format('d/m/Y') . ' · ' . (int) $m->items_filled . '/' . (int) $m->items_total . ' butir'
                . ' · ' . $m->assigneeLabel(),
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('asset_label', 'Aset'),
            Field::make('due_date', 'Jatuh Tempo')->type('date'),
            Field::make('status_label', 'Status')->value(fn ($m) => $m->statusLabel()),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('asset_type_label', 'Tipe Aset')->value(fn ($m) => $m->assetTypeLabel()),
            Field::make('asset_label', 'Aset'),
            Field::make('due_date', 'Jatuh Tempo')->type('date'),
            Field::make('status_label', 'Status')->value(fn ($m) => $m->statusLabel()),
            Field::make('assignee', 'Penanggung Jawab')->value(fn ($m) => $m->assigneeLabel()),
            Field::make('progress', 'Checklist')->value(fn ($m) => (int) $m->items_filled . '/' . (int) $m->items_total . ' terisi'),
            Field::make('instructions', 'Instruksi')->type('textarea')->value(fn ($m) => $m->plan_id ? $m->plan()->value('notes') : null),
            Field::make('completed_at', 'Selesai')->type('datetime'),
            Field::make('completer', 'Diselesaikan Oleh')->value(fn ($m) => $m->completer?->name),
            Field::make('notes', 'Catatan')->type('textarea'),
        ];
    }

    public function detail(Model $model): array
    {
        $items = $model->items()->get();
        $fields = [];
        foreach ($items as $it) {
            $parts = [$it->resultLabel()];
            if ($it->valueDisplay()) $parts[] = $it->valueDisplay();
            if ($it->note) $parts[] = $it->note;
            if ($it->photo) $parts[] = 'ada foto';
            $fields[] = ['label' => $it->position . '. ' . $it->label, 'value' => $it->result, 'display' => implode(' · ', $parts)];
        }
        return [
            'fields'   => $this->resolveFields($this->detailFields(), $model),
            'sections' => [['title' => 'Checklist (isi di tab Checklist)', 'fields' => $fields]],
        ];
    }

    public function actions(): array
    {
        return [
            Action::make('selesai', 'Selesaikan Tugas')->route($this->completeRoute())->icon('fa-circle-check')->tone('success')
                ->visible(fn ($m) => $m && $m->isOpen())
                ->fields([Field::make('notes', 'Catatan Penyelesaian')->type('textarea')->max(2000)->placeholder('Opsional')])
                ->confirm('Selesaikan tugas perawatan ini? Semua butir checklist harus sudah diisi.'),
        ];
    }
}
