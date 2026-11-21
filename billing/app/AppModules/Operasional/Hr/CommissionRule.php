<?php

namespace App\AppModules\Operasional\Hr;

/** hr_commission_rules (baca-saja, modul native). */
class CommissionRule extends HrTable
{
    protected $table = 'hr_commission_rules';

    public const SOURCES = ['NEW_CUSTOMER' => 'Pelanggan baru (sales)', 'TICKET_RESOLVED' => 'Tiket selesai (teknisi)'];
    public const AMOUNT_TYPES = ['FIXED' => 'Nominal tetap', 'PERCENT_PACKAGE' => '% harga paket'];

    protected $casts = ['amount' => 'float', 'is_active' => 'boolean'];
}
