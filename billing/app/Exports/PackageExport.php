<?php

namespace App\Exports;

use App\Models\Package;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Export DATA paket internet milik ISP (reseller_id null) yang sudah tersimpan.
 * Berbeda dari PackageTemplateExport (yang untuk template import) — ini export
 * data bersih 1 sheet. Menghormati filter q/regional_id dari halaman.
 */
class PackageExport implements FromCollection, WithHeadings, WithStyles, WithColumnWidths
{
    public function __construct(
        public ?string $search = null,
        public ?int $regionalId = null,
    ) {}

    public function collection()
    {
        $q = Package::with('regional')->withCount('customers')->whereNull('reseller_id');

        if ($this->search) {
            $q->where(function ($w) {
                $w->where('name', 'like', "%{$this->search}%")
                  ->orWhere('type', 'like', "%{$this->search}%")
                  ->orWhere('price', 'like', "%{$this->search}%");
            });
        }
        if ($this->regionalId) {
            $q->where(fn($w) => $w->where('regional_id', $this->regionalId)->orWhereNull('regional_id'));
        }

        return $q->orderBy('price')->get()->map(fn($p) => [
            $p->name,
            strtoupper($p->type ?? 'pppoe'),
            (float) $p->price,
            (int) ($p->billing_cycle ?: 1),
            $p->speed_limit ?? '-',
            $p->mikrotik_profile ?? '-',
            $p->regional?->name ?? '(Semua Regional)',
            $p->customers_count ?? 0,
            $p->is_active ? 'Aktif' : 'Nonaktif',
            $p->description ?? '',
        ]);
    }

    public function headings(): array
    {
        return ['Nama Paket', 'Tipe', 'Harga (Rp)', 'Siklus (bln)', 'Speed Limit',
                'Profile MikroTik', 'Regional', 'Jml Pelanggan', 'Status', 'Deskripsi'];
    }

    public function columnWidths(): array
    {
        return ['A' => 26, 'B' => 10, 'C' => 14, 'D' => 12, 'E' => 15, 'F' => 22, 'G' => 22, 'H' => 14, 'I' => 12, 'J' => 40];
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => [
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '2563EB']],
            ],
        ];
    }
}
