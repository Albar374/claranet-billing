<?php

namespace App\AppModules\Pelanggan;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Tiket → Tiket Survei (TicketController::surveyIndex/surveyShow).
 * Aksi: atur teknisi, isi hasil survei (foto + kendala), tandai selesai, layak pasang → antrian.
 */
class SurveyTicketModule extends TicketBase
{
    public function key(): string { return 'survey-tickets'; }
    public function menuRoutes(): array { return ['survey-tickets.index']; }
    public function title(): string { return 'Tiket Survei'; }
    public function icon(): string { return 'fa-clipboard-list'; }

    public function query(User $user, Request $request): Builder
    {
        $q = self::ticketQuery()
            ->with(['prospect.package', 'prospect.zone', 'technicians', 'createdBy'])
            ->where('type', 'survei')
            ->whereNull('closed_at');
        $this->scopeTechnician($q, $user);
        $this->applyTicketSearch($q, $this->takeSearch($request), customer: false);

        return $q;
    }

    public function filters(): array
    {
        return [
            Field::make('status', 'Status')->type('select')->options(self::TICKET_STATUS),
            $this->technicianFilter(),
        ];
    }

    public function detailFields(): array
    {
        $photo = fn (string $col) => Field::make($col, match ($col) {
            'survey_photo_odp' => 'Foto ODP', 'survey_photo_jalur' => 'Foto Jalur',
            'survey_photo_rumah' => 'Foto Rumah', default => 'Foto Output ODP',
        })->type('image')->value(fn ($m) => $m->$col ? asset('storage/' . $m->$col) : null);

        return array_merge(parent::detailFields(), [
            Field::make('surveyed_at', 'Disurvei')->type('datetime'),
            Field::make('survey_notes', 'Kendala / Hasil Survei')->type('textarea'),
            $photo('survey_photo_odp'), $photo('survey_photo_jalur'), $photo('survey_photo_rumah'), $photo('survey_photo_output_odp'),
        ]);
    }

    public function routes(): array
    {
        return ['destroy' => 'survey-tickets.destroy'];
    }

    public function actions(): array
    {
        return [
            $this->technicianAction('survey-tickets.technicians'),
            Action::make('result', 'Isi Hasil Survei')->route('survey-tickets.result')->icon('fa-camera')->tone('primary')
                ->fields([
                    Field::make('survey_photo_odp', 'Foto ODP')->type('image'),
                    Field::make('survey_photo_jalur', 'Foto Jalur')->type('image'),
                    Field::make('survey_photo_rumah', 'Foto Rumah')->type('image'),
                    Field::make('survey_photo_output_odp', 'Foto Output ODP')->type('image'),
                    Field::make('survey_notes', 'Kendala / Catatan')->type('textarea')->max(2000),
                ]),
            Action::make('to-queue', 'Layak Pasang → Antrian')->route('survey-tickets.to-queue')->icon('fa-arrow-right')->tone('success')
                ->visible(fn ($m) => $m && $m->surveyed_at && $m->prospect)
                ->confirm('Survei layak pasang? Calon pelanggan di-approve & masuk Antrian Pelanggan Baru.'),
            Action::make('complete', 'Tandai Selesai')->route('survey-tickets.complete')->icon('fa-circle-check')->tone('neutral')
                ->confirm('Arsipkan tiket survei ini (selesai)?'),
        ];
    }
}
