<?php

namespace App\AppModules\Operasional\Hr;

/** hr_employee_contracts (baca-saja, modul native). */
class Contract extends HrTable
{
    protected $table = 'hr_employee_contracts';

    public const TYPES = ['PROBATION' => 'Masa Percobaan', 'PKWT' => 'PKWT (Kontrak)', 'PKWTT' => 'PKWTT (Tetap)', 'MAGANG' => 'Magang', 'HARIAN' => 'Harian Lepas'];
    public const STATUSES = ['ACTIVE' => 'Aktif', 'ENDED' => 'Berakhir', 'RENEWED' => 'Diperpanjang'];
    public const TONES = ['ACTIVE' => 'success', 'ENDED' => 'neutral', 'RENEWED' => 'info'];

    protected $casts = ['start_date' => 'date', 'end_date' => 'date', 'reminded_at' => 'date'];

    /** Sisa hari sampai end_date (null bila tanpa akhir). */
    public function daysLeft(): ?int
    {
        if (!$this->end_date) return null;
        return (int) now()->startOfDay()->diffInDays($this->end_date->copy()->startOfDay(), false);
    }
}
