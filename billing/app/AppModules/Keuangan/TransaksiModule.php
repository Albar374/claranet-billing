<?php

namespace App\AppModules\Keuangan;

use App\AppModules\Field;
use App\AppModules\Keuangan\Support\Opsi;
use App\AppModules\Keuangan\Support\ReportModule;
use App\Models\Payment;
use App\Models\Reseller;
use App\Models\ResellerWithdrawal;
use App\Models\User;
use App\Support\ResellerRevenue;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Transaksi → Transaksi (KemitraanController::adminTransactions), baca saja: kredit = pembayaran invoice
 * (pelanggan ISP & reseller, nominal total − biaya admin), debit = pencairan dana reseller yang sudah approved.
 * Query & aturan nominal disalin dari controller web; ringkasan total + estimasi beban pajak di baris atas.
 */
class TransaksiModule extends ReportModule
{
    public function key(): string { return 'transaksi'; }
    public function menuRoutes(): array { return ['kemitraan.transaksi']; }
    public function title(): string { return 'Transaksi'; }
    public function icon(): string { return 'fa-money-bill-wave'; }

    public function filters(): array
    {
        return [
            self::filter('date_from', 'Dari Tanggal (default awal bulan)', 'date'),
            self::filter('date_to', 'Sampai Tanggal (default akhir bulan)', 'date'),
            self::filter('type', 'Jenis')->options(['credit' => 'Kredit (masuk)', 'debit' => 'Debit (keluar)']),
            self::filter('owner', 'Pemilik')->options(['admin' => 'Admin / ISP', 'reseller' => 'Reseller']),
            self::filter('reseller_id', 'Reseller')->options(fn () => Reseller::safeMode()->orderBy('name')->pluck('name', 'id')->all()),
        ];
    }

    protected function build(User $user, Request $request): array
    {
        $type = in_array($this->f('type'), ['credit', 'debit'], true) ? $this->f('type') : null;
        $owner = in_array($this->f('owner'), ['admin', 'reseller'], true) ? $this->f('owner') : 'all';
        $resellerId = $this->f('reseller_id') ? (int) $this->f('reseller_id') : null;
        if ($resellerId) $owner = 'reseller';

        try {
            $start = Carbon::createFromFormat('Y-m-d', Opsi::dateOrNull($this->f('date_from')) ?? now()->startOfMonth()->format('Y-m-d'))->startOfDay();
            $end   = Carbon::createFromFormat('Y-m-d', Opsi::dateOrNull($this->f('date_to')) ?? now()->endOfMonth()->format('Y-m-d'))->endOfDay();
            if ($start->gt($end)) [$start, $end] = [$end->copy()->startOfDay(), $start->copy()->endOfDay()];
        } catch (\Throwable) {
            $start = now()->startOfMonth()->startOfDay();
            $end   = now()->endOfMonth()->endOfDay();
        }

        // Pemasukan mitra (pembayaran pelanggan reseller) hanya untuk Developer: baris kredit reseller
        // tampil "Disembunyikan" & tidak ikut total; filter Pemilik=Reseller → total kredit disembunyikan.
        $hideMitra = !$this->seesMitraRevenue();
        $credits = [];
        $creditRow = function (Payment $p, string $ownerKey, string $resellerName) use (&$credits, $hideMitra) {
            $inv = $p->invoice;
            $amount = (int) round($inv ? max(0, (float) $inv->total_amount - (float) ($inv->admin_fee ?? 0)) : (float) $p->amount);
            $ref = $inv->invoice_number ?? ($p->payment_number ?? '-');
            $credits[] = [
                'id' => 'p' . $p->id, 'title' => 'Pembayaran ' . ($p->customer->name ?? '-') . ' (' . $ref . ')',
                'subtitle' => $p->paid_at?->format('d M Y H:i') . ' · ' . $resellerName . ($p->method ? ' · ' . Opsi::methodLabel($p->method) : ''),
                'badge' => 'Kredit', 'tone' => 'success', 'amount' => $amount, 'dt' => $p->paid_at?->toDateTimeString(),
                'grp' => $ownerKey, 't1' => $ref, 't2' => $resellerName, 't3' => $p->method, 'ts' => $p->paid_at?->timestamp ?? 0,
            ];
            if ($hideMitra && $ownerKey === 'reseller') {
                $credits[array_key_last($credits)] = self::hideAmount($credits[array_key_last($credits)]);
            }
        };

        if (!$type || $type === 'credit') {
            if (in_array($owner, ['all', 'admin'], true)) {
                Payment::with(['invoice', 'customer:id,name,reseller_id'])
                    ->whereHas('customer', fn ($q) => $q->whereNull('reseller_id'))
                    ->whereBetween('paid_at', [$start, $end])->orderBy('paid_at')
                    ->get()->each(fn ($p) => $creditRow($p, 'admin', 'Admin / ISP'));
            }
            if (in_array($owner, ['all', 'reseller'], true)) {
                $sr = safe_reseller_ids();
                Payment::with(['invoice', 'customer:id,name,reseller_id', 'customer.reseller:id,name'])
                    ->whereHas('customer', fn ($q) => $q->whereNotNull('reseller_id')->when($sr !== null, fn ($q) => $q->whereIn('reseller_id', $sr)))
                    ->when($resellerId, fn ($q) => $q->whereHas('customer', fn ($c) => $c->where('reseller_id', $resellerId)))
                    ->whereBetween('paid_at', [$start, $end])->orderBy('paid_at')
                    ->get()->each(fn ($p) => $creditRow($p, 'reseller', $p->customer->reseller->name ?? '-'));
            }
        }

        $debits = [];
        if ((!$type || $type === 'debit') && in_array($owner, ['all', 'reseller'], true)) {
            $sr = safe_reseller_ids();
            ResellerWithdrawal::with('reseller:id,name')->where('status', 'completed')->whereNotNull('approved_at')
                ->when($sr !== null, fn ($q) => $q->whereIn('reseller_id', $sr))
                ->when($resellerId, fn ($q) => $q->where('reseller_id', $resellerId))
                ->whereBetween('approved_at', [$start, $end])->orderBy('approved_at')
                ->get()->each(function ($w) use (&$debits) {
                    $ref = 'WD-' . str_pad($w->id, 6, '0', STR_PAD_LEFT);
                    $debits[] = [
                        'id' => 'w' . $w->id, 'title' => 'Pencairan Dana' . ($w->notes ? ' — ' . $w->notes : ''),
                        'subtitle' => $w->approved_at?->format('d M Y H:i') . ' · ' . ($w->reseller->name ?? '-') . ' · ' . $ref,
                        'badge' => 'Debit', 'tone' => 'danger', 'amount' => (int) round((float) ($w->net_amount ?? $w->amount)),
                        'dt' => $w->approved_at?->toDateTimeString(), 'grp' => 'reseller', 't1' => $ref, 't2' => $w->reseller->name ?? '-',
                        'ts' => $w->approved_at?->timestamp ?? 0,
                    ];
                });
        }

        $visibleCredits = array_filter($credits, fn ($r) => empty($r['hid']));
        $hiddenCredits = count($credits) - count($visibleCredits);
        $totalCredit = array_sum(array_column($visibleCredits, 'amount'));
        $totalDebit  = array_sum(array_column($debits, 'amount'));
        $beban = ResellerRevenue::breakdown((float) $totalCredit, []);
        $p = $start->format('d M Y') . ' — ' . $end->format('d M Y');
        $ispOnly = $p . ' · tanpa pemasukan mitra (' . $hiddenCredits . ' transaksi reseller disembunyikan)';

        $rows = [
            self::sum('total-kredit', 'Total Kredit', $totalCredit, 'Ringkasan', $hiddenCredits ? $ispOnly : $p, 'success', count($credits)),
            self::sum('total-debit', 'Total Debit', $totalDebit, 'Ringkasan', $p, 'danger', count($debits)),
            self::sum('saldo', 'Selisih (Kredit − Debit)', $totalCredit - $totalDebit, 'Ringkasan', null, 'info'),
            self::sum('ppn', 'Estimasi PPN', $beban['ppn'], 'Beban Pajak', $hiddenCredits && $owner !== 'reseller' ? 'Dari total kredit ISP' : 'Dari total kredit', 'warning'),
            self::sum('gov', 'Beban Pemerintah (' . Field::formatNumber(ResellerRevenue::govPercentTotal()) . '%)', $beban['gov_total'], 'Beban Pajak', null, 'warning'),
            self::sum('beban', 'Total Beban', $beban['ppn'] + $beban['gov_total'], 'Beban Pajak', null, 'warning'),
        ];
        if ($hideMitra && ($owner === 'reseller' || $hiddenCredits > 0)) {
            // Filter reseller: seluruh kredit = pemasukan mitra → total & turunannya disembunyikan.
            // Semua pemilik: selisih kredit−debit tidak bermakna tanpa kredit reseller → disembunyikan.
            $hideIds = $owner === 'reseller' ? ['total-kredit', 'saldo', 'ppn', 'gov', 'beban'] : ['saldo'];
            foreach ($rows as $i => $r) {
                if (in_array($r['id'], $hideIds, true)) $rows[$i] = self::hideAmount($r, $r['id'] === 'total-kredit' ? $p : $r['subtitle']);
            }
        }
        // Terbaru di atas (sortByDesc('date') web).
        $all = array_merge($credits, $debits);
        usort($all, fn ($a, $b) => $b['ts'] <=> $a['ts']);
        foreach ($all as $i => $r) {
            unset($r['ts']);
            $rows[] = $r + ['sort_key' => self::DATA_SORT + $i];
        }

        return [$rows];
    }

    public function detailFields(): array
    {
        return [
            Field::make('title', 'Keterangan'),
            Field::make('badge', 'Jenis'),
            Field::make('dt', 'Tanggal')->type('datetime'),
            Field::make('t2', 'Pemilik'),
            Field::make('t1', 'Referensi'),
            Field::make('t3', 'Metode')->display(fn ($v) => $v ? Opsi::methodLabel($v) : '-'),
            Field::make('amount', 'Nominal')->type('money'),
            Field::make('cnt', 'Jumlah Transaksi')->type('number'),
        ];
    }
}
