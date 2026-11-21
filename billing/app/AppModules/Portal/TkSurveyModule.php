<?php

namespace App\AppModules\Portal;

use App\AppModules\Action;
use App\AppModules\Field;
use Illuminate\Database\Eloquent\Model;

/**
 * Teknisi → Tiket Survei (surveyTickets + survey-show): isi hasil survei lapangan
 * (foto ODP/Jalur/Rumah/Output ODP + kendala) lewat teknisi.tickets.survey.result.
 */
class TkSurveyModule extends TeknisiTicketBase
{
    private const PHOTOS = ['survey_photo_odp' => 'Foto ODP', 'survey_photo_jalur' => 'Foto Jalur',
        'survey_photo_rumah' => 'Foto Rumah', 'survey_photo_output_odp' => 'Foto Output ODP'];

    public function key(): string { return 'tk-survey'; }
    public function menuRoutes(): array { return ['teknisi.tickets.survey']; }
    public function title(): string { return 'Tiket Survei'; }
    public function icon(): string { return 'fa-clipboard-list'; }
    protected function ticketType(): string { return 'survei'; }

    public function row(Model $model): array
    {
        $row = parent::row($model);
        if ($model->surveyed_at) $row['meta'] = 'Disurvei ' . Field::formatDate($model->surveyed_at) . ' · ' . $row['meta'];
        return $row;
    }

    protected function photoFields(): array
    {
        $out = [];
        foreach (self::PHOTOS as $col => $label) {
            $out[] = Field::make($col, $label)->type('image')->value(fn ($m) => self::photo($m->$col));
        }
        $out[] = Field::make('survey_notes', 'Kendala / Catatan Survei')->type('textarea');
        $out[] = Field::make('surveyed_at', 'Disurvei')->type('datetime');
        return $out;
    }

    public function actions(): array
    {
        $fields = [];
        foreach (self::PHOTOS as $col => $label) {
            $fields[] = Field::make($col, $label)->type('image')->help('Maks 5 MB');
        }
        $fields = array_merge($fields, $this->prefill([Field::make('survey_notes', 'Kendala / Catatan')->type('textarea')->max(2000)]));

        return [
            Action::make('survey-result', 'Isi Hasil Survei')->route('teknisi.tickets.survey.result')->icon('fa-clipboard-check')
                ->visible(fn ($m) => self::isOpen($m))
                ->fields($fields),
        ];
    }
}
