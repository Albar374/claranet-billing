<?php

namespace App\Exports\Generic;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Export generik satu sheet: heading tebal + baris data (array nilai, urutan sama dengan $headings).
 * Dipakai untuk "Export" data di Pengaturan → Import Data (kolom = kolom template → bisa diedit lalu
 * diimport ulang), dan sebagai sheet Data/referensi di TemplateExport.
 *
 * Normalisasi nilai: bool → 'ya'/'tidak', tanggal → 'Y-m-d' (atau 'Y-m-d H:i' bila ada jam), null → ''.
 * String angka berawalan 0 / '+' (no. HP, kode) & teks berawalan '=' ditulis sebagai teks.
 */
class RowsExport extends DefaultValueBinder implements FromArray, WithTitle, WithHeadings, WithStyles, ShouldAutoSize, WithCustomValueBinder, WithEvents
{
    private array $data;

    public function __construct(private string $title, private array $headings, iterable $rows)
    {
        $out = [];
        foreach ($rows as $row) {
            $row = $row instanceof \Illuminate\Contracts\Support\Arrayable ? $row->toArray() : (array) $row;
            $out[] = array_map([self::class, 'normalize'], array_values($row));
        }
        $this->data = $out;
    }

    public static function normalize(mixed $v): mixed
    {
        if ($v === null) return '';
        if (is_bool($v)) return $v ? 'ya' : 'tidak';
        if ($v instanceof \DateTimeInterface) {
            return $v->format('H:i:s') === '00:00:00' ? $v->format('Y-m-d') : $v->format('Y-m-d H:i');
        }
        if ($v instanceof \BackedEnum) return $v->value;
        if (is_array($v)) return implode(', ', array_map(fn ($x) => is_scalar($x) ? (string) $x : '', $v));
        if (is_object($v)) return method_exists($v, '__toString') ? (string) $v : '';
        return $v;
    }

    public function array(): array
    {
        return $this->data;
    }

    public function headings(): array
    {
        return $this->headings;
    }

    public function title(): string
    {
        // Nama sheet Excel: maks 31 karakter, tanpa : \ / ? * [ ]
        $t = trim(preg_replace('/[:\\\\\/?*\[\]]/', ' ', $this->title)) ?: 'Data';
        return mb_substr($t, 0, 31);
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => [
                'font'      => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '2563EB']],
                'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
            ],
        ];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $sheet->getRowDimension(1)->setRowHeight(22);
                $sheet->freezePane('A2');
            },
        ];
    }

    /** Teks yang tampak angka tapi bermakna (0812…, +62…, 007, digit >15) jangan dikonversi ke angka; '=' bukan rumus. */
    public function bindValue(Cell $cell, $value): bool
    {
        if (is_string($value) && $value !== '' && (
            $value[0] === '=' || $value[0] === '+' ||
            (strlen($value) > 1 && $value[0] === '0' && ctype_digit($value)) ||
            (strlen($value) > 15 && ctype_digit($value))   // NIK 16 digit / no. rekening: presisi Excel hanya 15 digit
        )) {
            $cell->setValueExplicit($value, DataType::TYPE_STRING);
            return true;
        }
        return parent::bindValue($cell, $value);
    }
}
