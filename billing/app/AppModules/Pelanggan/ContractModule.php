<?php

namespace App\AppModules\Pelanggan;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Http\Controllers\Api\StaffApiController;
use App\Models\User;
use App\Support\Features\FieldIntegration;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/**
 * Pelanggan → Kontrak Digital (menu web contracts.index — ContractAdminController).
 * Daftar kontrak (nomor, pelanggan, status) + detail dengan link tanda tangan (dibuka di HP teknisi /
 * admin) dan PDF. Aksi: kirim ulang link via WA (contracts.resend), unduh PDF (contracts.pdf).
 * Izin lihat contracts.index; kirim ulang butuh contracts.manage atau contracts.index.edit.
 * Tersembunyi bila fitur kontrak (kelas/tabel) belum ada. Buat kontrak / batalkan / template tetap di web.
 */
class ContractModule extends PelangganModule
{
    public function key(): string { return 'contracts'; }
    public function menuRoutes(): array { return ['contracts.index']; }
    public function permission(): string { return 'contracts.index'; }
    public function title(): string { return 'Kontrak Digital'; }
    public function icon(): string { return 'fa-file-signature'; }

    public function canView(User $user): bool
    {
        return FieldIntegration::contractsReady() && parent::canView($user);
    }

    public function canWrite(User $user): bool
    {
        if (!$this->canView($user)) return false;
        return StaffApiController::canEdit($user, 'contracts.index') || StaffApiController::canMenu($user, 'contracts.manage');
    }

    /** Staf bersama melihat kontrak kedua perusahaan — hanya koneksi yang tabelnya sudah ada. */
    public function companies(User $user): array
    {
        $cls = FieldIntegration::CONTRACT;
        $conns = array_values(array_filter(self::mergedConnections(),
            fn ($c) => !method_exists($cls, 'ready') || $cls::ready($c)));
        return count($conns) >= 2 ? $conns : [];
    }

    public function query(User $user, Request $request): Builder
    {
        $cls = FieldIntegration::CONTRACT_MODEL;
        // canView() sudah memastikan kelas & tabel ada; penjaga tambahan bila dipanggil langsung.
        if (!class_exists($cls)) return \App\Models\Customer::query()->whereRaw('1 = 0');
        return $cls::query()->with('customer');
    }

    public function searchable(): array { return ['number', 'customer_name', 'customer_code', 'customer.name', 'customer.customer_id']; }
    public function defaultSort(): array { return ['created_at', 'desc']; }
    public function sortable(): array { return ['created_at' => 'Terbaru', 'signed_at' => 'Tanggal tanda tangan']; }

    public function filters(): array
    {
        return [Field::make('status', 'Status')->type('select')->options(self::statusOptions())];
    }

    protected static function statusOptions(): array
    {
        $out = [];
        foreach (array_keys(FieldIntegration::CONTRACT_STATUS) as $s) $out[$s] = FieldIntegration::statusLabel($s);
        return $out;
    }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => (string) ($model->number ?: '#' . $model->id),
            'subtitle' => (self::customerLabel($model->customer) ?? $model->customer_name),
            'badge'    => ['label' => FieldIntegration::statusLabel($model->status), 'tone' => FieldIntegration::statusTone($model->status)],
            'meta'     => $model->status === 'signed'
                ? 'Ditandatangani ' . Field::formatDate($model->signed_at)
                : 'Dibuat ' . Field::formatDate($model->created_at),
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('number', 'No. Kontrak'),
            Field::make('customer_name', 'Pelanggan')->value(fn ($m) => (self::customerLabel($m->customer) ?? $m->customer_name)),
            Field::make('status', 'Status')->type('select')->options(self::statusOptions())->badge(FieldIntegration::CONTRACT_TONE),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('number', 'No. Kontrak'),
            Field::make('customer_name', 'Pelanggan')->value(fn ($m) => (self::customerLabel($m->customer) ?? $m->customer_name)),
            Field::make('customer_phone', 'WhatsApp')->type('phone')->value(fn ($m) => $m->customer?->whatsapp),
            Field::make('status', 'Status')->type('select')->options(self::statusOptions())->badge(FieldIntegration::CONTRACT_TONE),
            Field::make('sign_url', 'Link Tanda Tangan')->type('url')
                ->help('Buka di HP supaya pelanggan tanda tangan langsung di layar')
                ->value(fn ($m) => FieldIntegration::isOpen($m) ? FieldIntegration::signUrl($m) : null),
            Field::make('pdf_url', 'PDF Kontrak')->type('url')->value(fn ($m) => FieldIntegration::pdfUrl($m)),
            Field::make('sent_at', 'Dikirim')->type('datetime'),
            Field::make('signer_name', 'Ditandatangani oleh'),
            Field::make('signed_at', 'Ditandatangani')->type('datetime'),
            Field::make('voided_reason', 'Alasan Dibatalkan')->type('textarea'),
            Field::make('created_at', 'Dibuat')->type('datetime'),
        ];
    }

    public function actions(): array
    {
        $out = [];
        if (Route::has('contracts.resend')) {
            $out[] = Action::make('resend', 'Kirim Ulang Link via WA')->route('contracts.resend')->icon('fa-whatsapp')->tone('success')
                ->visible(fn ($m) => $m && FieldIntegration::isOpen($m))
                ->confirm('Kirim ulang link tanda tangan kontrak ke WhatsApp pelanggan?');
        }
        if (Route::has('contracts.pdf')) {
            $out[] = Action::make('pdf', 'Unduh PDF')->route('contracts.pdf')->method('GET')->icon('fa-file-pdf')->tone('neutral')
                ->download()->input(fn () => ['download' => 1])
                ->visible(fn ($m) => $m && $m->status === 'signed');
        }
        return $out;
    }
}
