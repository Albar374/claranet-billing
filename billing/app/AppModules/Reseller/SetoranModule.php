<?php

namespace App\AppModules\Reseller;

use App\AppModules\Field;
use App\AppModules\Kemitraan\SetoranModule as AdminSetoran;
use App\Models\Reseller;
use App\Models\ResellerDeposit;
use App\Models\User;
use App\Support\ResellerSetoran;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Portal Reseller → Keuangan → Setoran ke ISP (ResellerSetoranController::index), tab "Riwayat Setoran".
 * Ringkasan di atas daftar: kewajiban bulan ini, disetor, sisa total, jatuh tempo terdekat.
 * Tambah = ajukan setoran + bukti (reseller.setoran.store, status Menunggu); hapus = batalkan
 * setoran yang masih menunggu (reseller.setoran.cancel). Tab "Per Periode" = SetoranPeriodModule.
 */
class SetoranModule extends ResellerModule
{
    public function key(): string { return 'reseller-setoran'; }
    public function menuRoutes(): array { return ['reseller.setoran']; }
    public function title(): string { return 'Setoran ke ISP'; }
    public function icon(): string { return 'fa-hand-holding-dollar'; }
    public function tabLabel(): ?string { return 'Riwayat Setoran'; }

    public function query(User $user, Request $request): Builder
    {
        return ResellerDeposit::where('reseller_id', $this->rid($user))->latest();
    }

    public function filters(): array
    {
        return [
            Field::make('status', 'Status')->type('select')->options(AdminSetoran::STATUS),
            Field::make('period', 'Periode')->type('select')->options(fn () => AdminSetoran::pastMonths()),
        ];
    }

    /** Ringkasan kewajiban setoran reseller (dipakai juga tab Per Periode). */
    public static function summaryStats(Reseller $r): array
    {
        $current = ResellerSetoran::periodSummary($r, now()->format('Y-m'));
        $periods = ResellerSetoran::periods($r, 24);
        // Jatuh tempo terdekat = periode tertua yang masih punya sisa; selain itu tempo bulan ini.
        $open = collect($periods)->filter(fn ($p) => $p['outstanding'] > 0)->sortBy('period')->first();
        $due = $open['due_date'] ?? $current['due_date'];
        $late = $open && $open['status'] === 'terlambat';

        return [
            ['label' => 'Kewajiban ' . $current['label'], 'value' => (float) $current['obligation']['amount'], 'type' => 'money', 'tone' => 'info'],
            ['label' => 'Disetor ' . $current['label'], 'value' => (float) $current['approved'], 'type' => 'money', 'tone' => 'success'],
            ['label' => 'Sisa Total', 'value' => (float) ResellerSetoran::outstandingTotal($r), 'type' => 'money', 'tone' => $late ? 'danger' : 'warning'],
            ['label' => 'Menunggu Verifikasi', 'value' => (float) ResellerSetoran::pendingTotal($r), 'type' => 'money', 'tone' => 'neutral'],
            ['label' => 'Jatuh Tempo' . ($open ? ' (' . $open['label'] . ')' : ''), 'value' => $due?->format('Y-m-d'),
                'display' => $due ? Field::formatDate($due, 'date') : '-', 'type' => 'text', 'tone' => $late ? 'danger' : 'neutral'],
            ['label' => 'Mode', 'value' => $r->revenue_mode, 'display' => $r->modeLabel(), 'type' => 'text', 'tone' => $r->isSetoran() ? 'warning' : 'info'],
        ];
    }

    public function listSummary(Builder $q, User $user): array
    {
        return self::summaryStats($this->reseller($user));
    }

    public function row(Model $m): array
    {
        return [
            'id'       => $m->id,
            'title'    => Field::formatMoney($m->amount),
            'subtitle' => 'Periode ' . AdminSetoran::periodLabel($m->period) . ' · ' . (AdminSetoran::METHODS[$m->method] ?? $m->method),
            'badge'    => ['label' => AdminSetoran::STATUS[$m->status] ?? $m->status, 'tone' => AdminSetoran::TONE[$m->status] ?? 'neutral'],
            'meta'     => Field::formatDate($m->created_at) . ($m->status === ResellerDeposit::STATUS_REJECTED && $m->reject_reason ? ' · Ditolak: ' . $m->reject_reason : ($m->notes ? ' · ' . $m->notes : '')),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('period', 'Periode')->display(fn ($v) => AdminSetoran::periodLabel($v)),
            Field::make('amount', 'Jumlah Setoran')->money(),
            Field::make('status', 'Status')->type('select')->options(AdminSetoran::STATUS)->badge(AdminSetoran::TONE),
            Field::make('method', 'Metode')->type('select')->options(AdminSetoran::METHODS),
            Field::make('bank_name', 'Bank Asal'),
            Field::make('reference', 'No. Referensi'),
            Field::make('notes', 'Catatan')->type('textarea'),
            Field::make('proof', 'Bukti Setoran')->type('url')->value(fn ($m) => AdminSetoran::proofUrl($m, 'reseller.setoran.proof')),
            Field::make('created_at', 'Diajukan')->type('datetime'),
            Field::make('approved_at', 'Diverifikasi')->type('datetime'),
            Field::make('reject_reason', 'Alasan Ditolak')->type('textarea'),
        ];
    }

    /** Form ajukan setoran (tanpa metode payment gateway — itu dicatat admin). */
    public function formFields(): array
    {
        return array_map(fn (Field $f) => $f->on('create'), AdminSetoran::depositFields(false, true));
    }

    public function routes(): array
    {
        return ['store' => 'reseller.setoran.store', 'destroy' => 'reseller.setoran.cancel'];
    }

    /** Tidak ada ubah; batalkan hanya setoran yang masih menunggu. */
    public function allows(string $ability, Model $m): bool
    {
        if ($ability === 'edit') return false;
        return $ability !== 'delete' || $m->status === ResellerDeposit::STATUS_PENDING;
    }
}
