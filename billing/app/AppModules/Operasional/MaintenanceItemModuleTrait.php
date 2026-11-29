<?php

namespace App\AppModules\Operasional;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Models\User;
use App\Support\Features\Maintenance\Maintenance;
use App\Support\Features\Maintenance\MaintenanceTask;
use App\Support\Features\Maintenance\MaintenanceTaskItem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Isi bersama modul "Checklist Perawatan" (admin: MaintenanceItemModule, portal teknisi: TkMaintenanceItemModule):
 * satu baris = satu butir checklist dari tugas yang masih terbuka. Aksi "Isi Hasil" (OK/Tidak OK, angka, foto,
 * catatan, tiket perbaikan) diteruskan ke route web itemRoute() lewat WebProxy — foto lewat multipart (field image).
 */
trait MaintenanceItemModuleTrait
{
    abstract protected function scopeTasks(Builder $q, User $user): void;

    abstract protected function itemRoute(): string;

    /** Tugas terbuka dalam cakupan user (untuk filter & query). */
    protected function openTasks(User $user): Builder
    {
        $q = MaintenanceTask::query()->whereIn('maintenance_tasks.status', Maintenance::OPEN);
        $this->scopeTasks($q, $user);
        return $q;
    }

    public function query(User $user, Request $request): Builder
    {
        $taskIds = $this->openTasks($user)->select('maintenance_tasks.id');
        return MaintenanceTaskItem::query()->with(['task', 'ticket:id,ticket_number,status'])
            ->whereIn('maintenance_task_items.task_id', $taskIds);
    }

    public function defaultSort(): array { return ['id', 'asc']; }

    public function sortable(): array { return ['id' => 'Urutan tugas', 'label' => 'Butir']; }

    public function searchable(): array { return ['label', 'task.title', 'task.asset_label']; }

    public function filters(): array
    {
        return [
            Field::make('task_id', 'Tugas')->type('select')->options(fn () => $this->taskOptions())
                ->apply(fn ($q, $v) => $q->where('maintenance_task_items.task_id', (int) $v)),
            Field::make('result', 'Hasil')->type('select')
                ->options(['empty' => 'Belum diisi', 'ok' => 'OK', 'not_ok' => 'Tidak OK'])
                ->apply(fn ($q, $v) => $v === 'empty'
                    ? $q->whereNull('maintenance_task_items.result')
                    : $q->where('maintenance_task_items.result', (string) $v)),
        ];
    }

    private function taskOptions(): array
    {
        if (!$this->user || !Maintenance::ready()) return [];
        return $this->openTasks($this->user)->orderBy('due_date')->limit(200)->get(['id', 'title', 'asset_label', 'due_date'])
            ->mapWithKeys(fn ($t) => [$t->id => $t->title . ($t->asset_label ? ' — ' . $t->asset_label : '') . ' (' . $t->due_date->format('d/m') . ')'])
            ->all();
    }

    private static function requirement(MaintenanceTaskItem $m): string
    {
        $r = [];
        if ($m->require_photo) $r[] = 'wajib foto';
        if ($m->require_value) $r[] = 'wajib angka' . ($m->value_unit ? ' (' . $m->value_unit . ')' : '');
        return $r ? implode(' · ', $r) : 'tanpa syarat';
    }

    public function row(Model $m): array
    {
        /** @var MaintenanceTaskItem $m */
        $badge = match ($m->result) {
            'ok'     => ['label' => 'OK', 'tone' => 'success'],
            'not_ok' => ['label' => 'Tidak OK', 'tone' => 'danger'],
            default  => ['label' => 'Belum diisi', 'tone' => 'neutral'],
        };
        $t = $m->task;
        return [
            'id'       => $m->id,
            'title'    => $m->position . '. ' . $m->label,
            'subtitle' => ($t?->title ?? '-') . ' · ' . ($t?->asset_label ?: '-'),
            'badge'    => $badge,
            'meta'     => trim(($m->valueDisplay() ? $m->valueDisplay() . ' · ' : '') . self::requirement($m)
                . ($t?->due_date ? ' · tempo ' . $t->due_date->format('d/m') : '')),
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('label', 'Butir'),
            Field::make('task_title', 'Tugas')->value(fn ($m) => $m->task?->title),
            Field::make('result_label', 'Hasil')->value(fn ($m) => $m->resultLabel()),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('label', 'Butir'),
            Field::make('task_title', 'Tugas')->value(fn ($m) => $m->task?->title),
            Field::make('asset', 'Aset')->value(fn ($m) => $m->task ? $m->task->assetTypeLabel() . ' · ' . ($m->task->asset_label ?: '-') : null),
            Field::make('due_date', 'Jatuh Tempo')->type('date')->value(fn ($m) => $m->task?->due_date),
            Field::make('requirement', 'Syarat')->value(fn ($m) => self::requirement($m)),
            Field::make('result_label', 'Hasil')->value(fn ($m) => $m->resultLabel()),
            Field::make('value_display', 'Nilai')->value(fn ($m) => $m->valueDisplay()),
            Field::make('note', 'Catatan')->type('textarea'),
            Field::make('photo_url', 'Foto')->type('image')->value(fn ($m) => $m->photoUrl()),
            Field::make('ticket', 'Tiket Perbaikan')->value(fn ($m) => $m->ticket_id ? ($m->ticket?->ticket_number ?? '#' . $m->ticket_id) : null),
            Field::make('checked_at', 'Diisi')->type('datetime'),
        ];
    }

    public function actions(): array
    {
        $fields = [
            Field::make('result', 'Hasil')->type('select')->required()->options(Maintenance::RESULTS)->default('ok'),
            Field::make('value', 'Nilai Ukur')->type('number')->help('Wajib bila butir meminta angka (lihat Syarat)'),
            Field::make('photo', 'Foto')->type('image')->help('Wajib bila butir meminta foto · maks 5 MB'),
            Field::make('note', 'Catatan')->max(255)->placeholder('Opsional'),
        ];
        if (Maintenance::ticketEnabled()) {
            $fields[] = Field::make('create_ticket', 'Buat Tiket Perbaikan')->type('toggle')->default(false)
                ->showIf('result', '=', 'not_ok')->help('Membuat Tiket Gangguan untuk temuan ini');
        }
        return [
            Action::make('isi', 'Isi Hasil')->route($this->itemRoute())->icon('fa-pen-to-square')->tone('primary')
                ->visible(fn ($m) => $m && $m->task && $m->task->isOpen())
                ->labelUsing(fn ($m) => $m->result ? 'Ubah Hasil' : 'Isi Hasil')
                ->fields($fields)
                ->fieldValues(fn ($m) => ['result' => $m->result ?: 'ok', 'value' => $m->value, 'note' => $m->note]),
        ];
    }
}
