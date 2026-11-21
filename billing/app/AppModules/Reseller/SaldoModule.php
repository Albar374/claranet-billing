<?php

namespace App\AppModules\Reseller;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Models\CommissionDeduction;
use App\Models\Invoice;
use App\Models\Reseller;
use App\Models\ResellerWithdrawal;
use App\Models\User;
use App\Support\ResellerRevenue;
use App\Support\ResellerSetoran;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Portal Reseller → Keuangan → Saldo & Pencairan (ResellerPortalController::saldo/saldoStore).
 * Satu baris = akun reseller sendiri. Detail = saldo yang bisa dicairkan (net komisi all-time −
 * dicairkan − tertahan) + rincian bulan ini (PPN, potongan pemerintah, beban, net).
 * Aksi "Ajukan Pencairan" (saldo.store) — diblokir bila masih ada pencairan menunggu/diproses.
 * Mode Setoran ke ISP: saldo hanya dari invoice yang lunas saat mode Bagi Hasil berlaku
 * (ResellerSetoran::scopePaidInMode); saldo lama tetap bisa dicairkan, kewajiban setor di modul reseller-setoran.
 */
class SaldoModule extends ResellerModule
{
    public function key(): string { return 'reseller-saldo'; }
    public function menuRoutes(): array { return ['reseller.saldo']; }
    public function title(): string { return 'Saldo & Pencairan'; }
    public function icon(): string { return 'fa-wallet'; }

    public function query(User $user, Request $request): Builder
    {
        return Reseller::whereKey($this->rid($user));
    }

    /** Hitungan sama dengan saldo(): beban aktif yang dipilih reseller. */
    private function figures(Reseller $r, ?array $range = null): array
    {
        $r->loadMissing('deductions');
        $applied = CommissionDeduction::active()->orderBy('sort_order')->orderBy('id')->get()
            ->whereIn('id', $r->deductions->pluck('id')->all())->values();
        $paid = fn () => ResellerSetoran::scopePaidInMode(
            Invoice::where('status', 'paid')->whereHas('customer', fn ($q) => $q->where('reseller_id', $r->id)),
            $r, Reseller::MODE_BAGI_HASIL
        );

        $allRevenue = (float) $paid()->sum(DB::raw('total_amount - COALESCE(admin_fee, 0)'));
        $allNet = ResellerRevenue::breakdown($allRevenue, $applied)['net'];
        $withdrawn = (float) ResellerWithdrawal::where('reseller_id', $r->id)->where('status', 'completed')->sum('amount');
        $pending = (float) ResellerWithdrawal::where('reseller_id', $r->id)->whereIn('status', ResellerWithdrawal::LOCKED_STATUSES)->sum('amount');

        [$start, $end] = $range ?? [now()->startOfMonth(), now()->endOfMonth()];
        $pq = $paid()->whereBetween('paid_at', [$start, $end]);
        $periodCount = (clone $pq)->count();
        $periodRevenue = (float) (clone $pq)->sum(DB::raw('total_amount - COALESCE(admin_fee, 0)'));
        $periodWithdrawn = (float) ResellerWithdrawal::where('reseller_id', $r->id)->where('status', 'completed')
            ->whereBetween('approved_at', [$start, $end])->sum('amount');

        return [
            'saldo'     => (int) floor($allNet - $withdrawn - $pending),
            'all_net'   => $allNet,
            'withdrawn' => $withdrawn,
            'pending'   => $pending,
            'count'     => $periodCount,
            'bd'        => ResellerRevenue::breakdown($periodRevenue, $applied),
            'period_withdrawn' => $periodWithdrawn,
            'start'     => $start,
        ];
    }

    private function locked(Model $r): ?ResellerWithdrawal
    {
        return ResellerWithdrawal::where('reseller_id', $r->id)->whereIn('status', ResellerWithdrawal::LOCKED_STATUSES)->latest()->first();
    }

    public function row(Model $m): array
    {
        $f = $this->figures($m);
        $lock = $this->locked($m);
        return [
            'id'       => $m->id,
            'title'    => 'Saldo ' . Field::formatMoney($f['saldo']),
            'subtitle' => 'Net komisi ' . Field::formatMoney($f['all_net']) . ' · dicairkan ' . Field::formatMoney($f['withdrawn']),
            'badge'    => $lock ? ['label' => 'Pencairan ' . $lock->statusLabel(), 'tone' => 'warning']
                : ($m->isSetoran() ? ['label' => 'Mode Setoran ke ISP', 'tone' => 'info'] : null),
            'meta'     => $f['pending'] > 0 ? 'Tertahan ' . Field::formatMoney($f['pending']) : null,
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('name', 'Reseller'),
            Field::make('bank', 'Rekening')->value(fn ($m) => collect([$m->bank_name, $m->bank_account, $m->bank_account_name])->filter()->implode(' · ')),
        ];
    }

    public function detail(Model $m): array
    {
        $f = $this->figures($m);
        $bd = $f['bd'];
        $pph = (float) setting('pph21_percent', 2.5);
        $period = $f['start']->locale('id')->isoFormat('MMMM YYYY');

        $month = [
            self::line('Invoice Lunas', $f['count'], number_format($f['count'], 0, ',', '.')),
            self::money('Pendapatan (tanpa biaya admin)', $bd['revenue']),
            self::money('PPN (' . Field::formatNumber($bd['ppn_percent']) . '%)', -1 * $bd['ppn']),
        ];
        foreach ($bd['gov_lines'] as $g) $month[] = self::money($g['name'] . ' (' . Field::formatNumber($g['percent']) . '%)', -1 * $g['amount']);
        foreach ($bd['beban_lines'] as $b) $month[] = self::money($b['name'], -1 * $b['amount']);
        $month[] = self::money('Net Komisi', $bd['net']);
        $month[] = self::money('Dicairkan (selesai)', $f['period_withdrawn']);

        $lock = $this->locked($m);
        $setoran = [];
        if ($m->isSetoran()) {
            // Mode setoran: pendapatan bulan berjalan milik mitra, bagian ISP disetor (menu Setoran ke ISP).
            $cur = ResellerSetoran::periodSummary($m, now()->format('Y-m'));
            $setoran[] = ['title' => 'Setoran ke ISP', 'fields' => [
                self::line('Mode', $m->revenue_mode, $m->modeLabel() . ' — pendapatan sejak mode ini tidak menambah saldo'),
                self::money('Kewajiban ' . $cur['label'], $cur['obligation']['amount']),
                self::money('Disetor ' . $cur['label'], $cur['approved']),
                self::money('Sisa Setoran (semua periode)', ResellerSetoran::outstandingTotal($m)),
                self::line('Jatuh Tempo', null, Field::formatDate($cur['due_date'], 'date')),
            ]];
        }
        return [
            'fields'   => $this->resolveFields($this->detailFields(), $m),
            'sections' => [
                ...$setoran,
                ['title' => 'Saldo', 'fields' => [
                    self::money('Saldo Bisa Dicairkan', $f['saldo']),
                    self::money('Net Komisi Semua Waktu', $f['all_net']),
                    self::money('Sudah Dicairkan', $f['withdrawn']),
                    self::money('Tertahan (menunggu/diproses)', $f['pending']),
                    self::line('PPh 21 per pencairan', $pph, Field::formatNumber($pph) . '%'),
                    self::line('Pencairan Berjalan', $lock?->id, $lock ? Field::formatMoney($lock->amount) . ' · ' . $lock->statusLabel() : '-'),
                ]],
                ['title' => 'Rincian ' . $period, 'fields' => $month],
            ],
        ];
    }

    /** Saldo maksimal pencairan untuk baris yang sedang dibuka (null bila tidak ada konteks). */
    private function maxWithdraw(): ?int
    {
        $m = $this->contextModel();
        return $m ? max(0, $this->figures($m)['saldo']) : null;
    }

    public function actions(): array
    {
        return [
            // Form "Ajukan Pencairan" (saldo): amount (≤ saldo aman), notes.
            Action::make('withdraw', 'Ajukan Pencairan')->route('reseller.saldo.store')->icon('fa-money-bill-transfer')->tone('success')
                ->params(fn () => [])
                ->visible(fn ($m) => $m && !$this->locked($m))
                ->fields([
                    Field::make('amount', 'Nominal')->money()->required()->min(1)->max($max = $this->maxWithdraw())
                        ->help($max !== null ? 'Maksimal ' . Field::formatMoney($max) . ' (saldo bagi hasil)' : null),
                    Field::make('notes', 'Catatan')->type('textarea')->max(500),
                ])
                ->confirm('Ajukan pencairan saldo ke admin?'),
        ];
    }
}
