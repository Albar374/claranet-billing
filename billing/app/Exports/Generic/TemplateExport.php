<?php

namespace App\Exports\Generic;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Template import generik (xlsx berpetunjuk):
 *   1. sheet "Data"      — heading (snake_case, tanpa '*') + baris contoh. Importer hanya membaca sheet PERTAMA.
 *   2. sheet "Petunjuk"  — judul + satu baris per catatan.
 *   3. sheet referensi   — $refSheets = ['Departemen' => [['nama','kode'], ['IT','IT01'], ...]] (baris pertama = heading).
 * Lebar kolom otomatis.
 */
class TemplateExport implements WithMultipleSheets
{
    public function __construct(
        private string $title,
        private array $headings,
        private array $exampleRows = [],
        private array $notes = [],
        private array $refSheets = [],
    ) {}

    public function sheets(): array
    {
        $sheets = [
            new RowsExport('Data', $this->headings, $this->exampleRows),
            new TemplateNotesSheet($this->title, $this->notes),
        ];
        foreach ($this->refSheets as $name => $rows) {
            $rows = array_values((array) $rows);
            $head = array_values((array) ($rows[0] ?? []));
            $sheets[] = new RowsExport((string) $name, $head, array_slice($rows, 1));
        }
        return $sheets;
    }
}

class TemplateNotesSheet implements FromArray, WithTitle, WithStyles, WithColumnWidths
{
    public function __construct(private string $title, private array $notes) {}

    public function title(): string { return 'Petunjuk'; }

    public function array(): array
    {
        $rows = [['PETUNJUK ' . mb_strtoupper($this->title)], ['']];
        $rows[] = ['• Isi data pada sheet "Data" mulai baris ke-2 (hapus/timpa baris contoh). Sheet lain hanya referensi & tidak diimport.'];
        $rows[] = ['• Baris pertama (judul kolom) jangan diubah. Kolom ditandai * di halaman Import wajib diisi.'];
        foreach ($this->notes as $note) {
            $rows[] = [(string) $note];
        }
        $rows[] = [''];
        $rows[] = ['• Format file: .xlsx, .xls, atau .csv (maks. 10 MB). Import tidak pernah menghapus data yang sudah ada.'];
        return $rows;
    }

    public function columnWidths(): array { return ['A' => 110]; }

    public function styles(Worksheet $sheet): array
    {
        return [1 => ['font' => ['bold' => true, 'size' => 14, 'color' => ['rgb' => '1D4ED8']]]];
    }
}
