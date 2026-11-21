<?php

namespace App\AppModules\Operasional;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Models\InventoryTransaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Basis daftar transaksi inventaris (Perpindahan, Barang Rusak, Perlu Dicek, Penyerahan).
 */
abstract class InventoryTransactionBase extends OperasionalModule
{
    public const TYPES = [
        'in' => 'Barang Masuk', 'out' => 'Barang Keluar', 'adjustment' => 'Pindah / Penyesuaian',
        'damaged' => 'Rusak', 'check' => 'Perlu Dicek',
    ];
    public const TYPE_TONES = ['in' => 'success', 'out' => 'warning', 'adjustment' => 'info', 'damaged' => 'danger', 'check' => 'warning'];

    /** Barang rusak / perlu dicek yang masih aktif (InventoryController::damaged & checks). */
    protected function pendingQuery(string $type): Builder
    {
        return InventoryTransaction::with(['item.category', 'relatedCustomer'])
            ->where('type', $type)
            ->whereNotNull('approved_at')
            ->whereNull('rejected_at')
            ->whereNull('returned_at');
    }

    public function defaultSort(): array { return ['created_at', 'desc']; }
    public function sortable(): array { return ['created_at' => 'Tanggal']; }
    public function searchable(): array { return ['item.name', 'item.code']; }

    /** Status persetujuan (partials/trx-status-badge). */
    protected static function approvalLabel(InventoryTransaction $t): string
    {
        return $t->rejected_at ? 'Ditolak' : ($t->approved_at === null ? 'Menunggu' : 'Sah');
    }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => $model->item?->name ?? '—',
            'subtitle' => $model->reference_number . ' · ' . ($model->item?->code ?? '-'),
            'badge'    => ['label' => self::TYPES[$model->type] ?? $model->type, 'tone' => self::TYPE_TONES[$model->type] ?? 'neutral'],
            'meta'     => 'Qty ' . $model->quantity . ($model->sn ? ' · SN ' . $model->sn : '') . ' · ' . Field::formatDate($model->created_at),
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('reference_number', 'Ref'),
            Field::make('item_code', 'Kode')->value(fn ($m) => $m->item?->code),
            Field::make('item', 'Nama Barang')->value(fn ($m) => $m->item?->name),
            Field::make('quantity', 'Qty')->type('number'),
            Field::make('sn', 'SN'),
            Field::make('created_at', 'Tanggal')->type('datetime'),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('reference_number', 'Ref'),
            Field::make('item_code', 'Kode Barang')->value(fn ($m) => $m->item?->code),
            Field::make('item', 'Nama Barang')->value(fn ($m) => $m->item?->name),
            Field::make('category', 'Kategori')->value(fn ($m) => $m->item?->category?->name),
            Field::make('type', 'Jenis')->type('select')->options(self::TYPES),
            Field::make('quantity', 'Qty')->type('number'),
            Field::make('stock', 'Stok')->value(fn ($m) => $m->stock_before . ' → ' . $m->stock_after),
            Field::make('sn', 'Serial Number'),
            Field::make('customer', 'Pelanggan')->value(fn ($m) => $m->relatedCustomer?->name),
            Field::make('reason', 'Alasan'),
            Field::make('notes', 'Keterangan')->type('textarea'),
            Field::make('created_at', 'Tanggal')->type('datetime'),
        ];
    }

    // ── Aksi transaksi rusak/cek (fetch JSON di damaged/checks.blade.php) ─────
    protected function returnAction(): Action
    {
        return Action::make('return-to-stock', 'Kembalikan ke Stok')->route('inventory.return-to-stock')->icon('fa-undo')->tone('success')
            ->confirm('Barang akan dikembalikan ke stok. Lanjutkan?');
    }

    protected function checkAction(): Action
    {
        return Action::make('mark-check', 'Masukkan ke Pengecekan')->route('inventory.mark-check')->icon('fa-magnifying-glass')->tone('warning')
            ->confirm('Barang akan dimasukkan ke data pengecekan. Lanjutkan?');
    }

    protected function damagedAction(): Action
    {
        return Action::make('mark-damaged', 'Tandai Rusak')->route('inventory.mark-damaged')->icon('fa-triangle-exclamation')->tone('danger')
            ->confirm('Barang akan ditandai rusak. Lanjutkan?');
    }
}
