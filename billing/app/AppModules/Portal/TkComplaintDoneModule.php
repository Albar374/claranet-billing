<?php

namespace App\AppModules\Portal;

use App\AppModules\Field;

/**
 * Teknisi → Laporan → Gangguan Selesai (complaintTicketsDone: gangguan sudah ditutup admin). Hanya baca.
 */
class TkComplaintDoneModule extends TeknisiTicketBase
{
    public function key(): string { return 'tk-complaint-done'; }
    public function menuRoutes(): array { return ['teknisi.tickets.complaint.done']; }
    public function title(): string { return 'Gangguan Selesai'; }
    public function icon(): string { return 'fa-circle-check'; }
    protected function ticketType(): string { return 'gangguan'; }
    protected function ticketStatus(): string { return 'closed'; }

    public function query(\App\Models\User $user, \Illuminate\Http\Request $request): \Illuminate\Database\Eloquent\Builder
    {
        return parent::query($user, $request)->with('repairTypes');
    }

    public function sortable(): array { return ['created_at' => 'Terbaru', 'closed_at' => 'Tanggal ditutup']; }

    public function filters(): array
    {
        return [
            Field::make('date_from', 'Ditutup dari')->type('date')->apply(fn ($q, $v) => $q->whereDate('tickets.closed_at', '>=', $v)),
            Field::make('date_to', 'Ditutup sampai')->type('date')->apply(fn ($q, $v) => $q->whereDate('tickets.closed_at', '<=', $v)),
        ];
    }

    public function detailFields(): array
    {
        $fields = parent::detailFields();
        array_splice($fields, 4, 0, [
            Field::make('complaint_type', 'Jenis Gangguan')->value(fn ($m) => $m->complaintType?->name),
            Field::make('repair_types', 'Jenis Perbaikan')->value(fn ($m) => self::names($m->repairTypes)),
        ]);
        return $fields;
    }
}
