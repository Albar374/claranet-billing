<?php

namespace App\AppModules\Kemitraan;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Models\ResellerImportRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Kemitraan → Request → Request Import (KemitraanController::importRequest*). File import reseller
 * (pelanggan/VLAN/zona/jenis gangguan) beserta baris datanya. Hapus baris, setujui (diimport atas
 * nama reseller), tolak.
 */
class ImportRequestModule extends KemitraanModule
{
    public function key(): string { return 'kemitraan-import-requests'; }
    public function menuRoutes(): array { return ['kemitraan.import-requests']; }
    public function title(): string { return 'Request Import'; }
    public function icon(): string { return 'fa-file-import'; }

    public function query(User $user, Request $request): Builder
    {
        return self::scopeSafeReseller(ResellerImportRequest::with(['reseller', 'reviewer']));
    }

    public function sortable(): array { return ['created_at' => 'Terbaru']; }

    public function filters(): array
    {
        return [
            $this->resellerFilter(),
            $this->requestStatusFilter(),
            Field::make('type', 'Jenis')->type('select')->options(ResellerImportRequest::$typeLabels),
        ];
    }

    public function row(Model $m): array
    {
        return [
            'id'       => $m->id,
            'title'    => 'Import ' . $m->typeLabel() . ' · ' . ($m->reseller?->name ?? '-'),
            'subtitle' => ($m->filename ?: '-') . ' · ' . $m->rowCount() . ' baris',
            'badge'    => self::reqBadge($m->status),
            'meta'     => Field::formatDate($m->created_at),
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('reseller', 'Reseller')->value(fn ($m) => $m->reseller?->name),
            Field::make('type', 'Jenis')->type('select')->options(ResellerImportRequest::$typeLabels),
            Field::make('rows_count', 'Baris')->type('number')->value(fn ($m) => $m->rowCount()),
            Field::make('status', 'Status')->type('select')->options(self::REQ_STATUS)->badge(self::REQ_TONE),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('reseller', 'Reseller')->value(fn ($m) => $m->reseller?->name),
            Field::make('type', 'Jenis')->type('select')->options(ResellerImportRequest::$typeLabels),
            Field::make('filename', 'File'),
            Field::make('rows_count', 'Jumlah Baris')->type('number')->value(fn ($m) => $m->rowCount()),
            Field::make('status', 'Status')->type('select')->options(self::REQ_STATUS)->badge(self::REQ_TONE),
            Field::make('admin_notes', 'Catatan Admin')->type('textarea'),
            Field::make('reviewer', 'Direview oleh')->value(fn ($m) => $m->reviewer?->name),
            Field::make('reviewed_at', 'Direview')->type('datetime'),
            Field::make('created_at', 'Diajukan')->type('datetime'),
        ];
    }

    /** Baris data (seperti tabel import-request-show): "#n" → kolom: nilai. */
    public function detail(Model $m): array
    {
        $lines = [];
        foreach (array_values($m->rows ?? []) as $i => $row) {
            $txt = collect((array) $row)->filter(fn ($v) => $v !== null && $v !== '')
                ->map(fn ($v, $k) => $k . ': ' . (is_scalar($v) ? $v : json_encode($v, JSON_UNESCAPED_UNICODE)))->implode(' · ');
            $lines[] = self::line('Baris ' . ($i + 1), $i, $txt !== '' ? $txt : '-');
        }
        return ['fields' => $this->resolveFields($this->detailFields(), $m), 'sections' => [['title' => 'Data Import', 'fields' => $lines]]];
    }

    public function actions(): array
    {
        return [
            Action::make('row-remove', 'Hapus Baris')->route('kemitraan.import-requests.row-remove')->method('DELETE')->icon('fa-trash')->tone('danger')
                ->visible(fn ($m) => $m && $m->status === 'pending')
                ->fields([Field::make('row_number', 'Nomor Baris')->type('number')->required()->min(1)->help('Sesuai "Baris n" di detail')])
                // Web: row_index 0-based.
                ->input(fn ($m, $data) => ['row_index' => max(0, (int) ($data['row_number'] ?? 0) - 1)])
                ->confirm('Hapus baris ini dari permintaan import?'),
            $this->reviewAction('approve', 'Setujui & Import', 'kemitraan.import-requests.approve', 'success', 'fa-check', 'Setujui & import data ini atas nama reseller?'),
            $this->reviewAction('reject', 'Tolak', 'kemitraan.import-requests.reject', 'danger', 'fa-xmark', 'Tolak permintaan import ini?'),
        ];
    }
}
