<?php

namespace App\AppModules\Operasional\Hr;

/** hr_loan_repayments (baca-saja, modul native). */
class LoanRepayment extends HrTable
{
    protected $table = 'hr_loan_repayments';

    public const SOURCES = ['PAYROLL' => 'Potong gaji', 'MANUAL' => 'Pelunasan manual'];

    protected $casts = ['amount' => 'float', 'paid_date' => 'date'];
}
