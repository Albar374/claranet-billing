<?php

namespace App\AppModules\Operasional\Hr;

/** hr_offboardings (baca-saja, modul native). */
class Offboarding extends HrTable
{
    protected $table = 'hr_offboardings';

    public const TYPES = ['RESIGN' => 'Resign', 'PHK' => 'PHK', 'KONTRAK_HABIS' => 'Kontrak Habis', 'PENSIUN' => 'Pensiun', 'MENINGGAL' => 'Meninggal', 'LAINNYA' => 'Lainnya'];
    public const STATUSES = ['PROCESS' => 'Dalam Proses', 'DONE' => 'Selesai', 'CANCELLED' => 'Dibatalkan'];
    public const TONES = ['PROCESS' => 'warning', 'DONE' => 'success', 'CANCELLED' => 'neutral'];

    protected $casts = [
        'notice_date' => 'date', 'last_working_date' => 'date', 'completed_at' => 'datetime',
        'checklist' => 'array', 'assets' => 'array', 'settlement' => 'array',
    ];
}
