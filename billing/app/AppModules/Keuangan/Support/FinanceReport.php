<?php

namespace App\AppModules\Keuangan\Support;

use App\AppModules\Field;
use App\Http\Controllers\FinanceReportController;

/** Basis laporan Finance (FinanceReportController): filter from/to, default bulan berjalan seperti web. */
abstract class FinanceReport extends ReportModule
{
    public const METHOD_LABELS = ['cash' => 'Tunai', 'transfer' => 'Transfer', 'midtrans' => 'Midtrans', 'xendit' => 'Xendit', 'doku' => 'DOKU'];

    public function filters(): array
    {
        return [
            self::filter('from', 'Dari Tanggal (default awal bulan)', 'date'),
            self::filter('to', 'Sampai Tanggal (default akhir bulan)', 'date'),
        ];
    }

    /** Data view laporan web untuk method controller $method. */
    protected function report(string $method): array
    {
        return $this->webData(FinanceReportController::class, $method, [
            'from' => Opsi::dateOrNull($this->f('from')),
            'to'   => Opsi::dateOrNull($this->f('to')),
        ]);
    }

    protected static function periode(array $d): string
    {
        return isset($d['from'], $d['to'])
            ? Field::formatDate($d['from'], 'date') . ' — ' . Field::formatDate($d['to'], 'date') : '';
    }

    protected static function method(?string $m): string
    {
        return self::METHOD_LABELS[$m] ?? ucfirst((string) ($m ?: 'lainnya'));
    }

    /** Baris rincian transaksi kas (entries) dari laporan web. */
    protected static function entryRow($t, string $group, string $tone): array
    {
        return [
            'id' => 'trx-' . $t->id, 'title' => $t->description ?: $t->trx_number, 'amount' => $t->amount, 'badge' => $group, 'tone' => $tone,
            'subtitle' => $t->trx_date?->format('d M Y') . ' · ' . ($t->category->name ?? 'Tanpa Kategori') . ' · ' . ($t->account->name ?? '-'),
            'dt' => $t->trx_date?->toDateString(), 't1' => $t->trx_number,
        ];
    }
}
