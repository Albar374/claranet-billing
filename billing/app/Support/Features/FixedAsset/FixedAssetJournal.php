<?php

namespace App\Support\Features\FixedAsset;

use App\Models\AccAccount;
use App\Models\AccJournal;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Jurnal Akuntansi (acc_journals / acc_journal_lines) untuk Aset Tetap — hanya bila setting
 * fixed_assets_journal_enabled = 1 dan akun yang dibutuhkan sudah dipetakan & valid
 * (aktif, bukan akun kas/bank yang diisi lewat Transaksi Kas, bukan akun induk).
 *
 *  - Penyusutan bulanan  (source_type fixed_asset_depr, source_id = fixed_asset_depreciations.id):
 *        Dr Beban Penyusutan / Cr Akumulasi Penyusutan — tanggal = akhir bulan periode.
 *  - Pelepasan aset      (source_type fixed_asset_disposal, source_id = fixed_assets.id):
 *        Dr Akumulasi Penyusutan (akumulasi s.d. pelepasan) + Dr Penerimaan Penjualan (harga jual)
 *        [+ Dr Rugi Pelepasan] / Cr Aset Tetap (harga perolehan) [+ Cr Laba Pelepasan].
 *
 * Setiap jurnal divalidasi seimbang (Σ debit = Σ kredit > 0) sebelum ditulis; bila tidak seimbang / akun belum
 * lengkap jurnal TIDAK dibuat (alasan dicatat di journal_note) — saldo buku besar tidak pernah dibuat timpang.
 * Unik (source_type, source_id) di acc_journals menjamin satu jurnal per baris penyusutan / per pelepasan.
 * Periode sebelum fixed_assets_journal_start (YYYY-MM, opsional) tidak dijurnal (dianggap sudah masuk saldo awal).
 * Perolehan aset TIDAK dijurnal di sini (dicatat lewat Transaksi Kas / jurnal manual / saldo awal akun Aset Tetap).
 */
class FixedAssetJournal
{
    public const SOURCE_DEPRECIATION = 'fixed_asset_depr';
    public const SOURCE_DISPOSAL     = 'fixed_asset_disposal';

    /** setting key => label akun. */
    public const ACCOUNT_SETTINGS = [
        'fixed_assets_expense_account'  => 'Beban Penyusutan',
        'fixed_assets_accum_account'    => 'Akumulasi Penyusutan',
        'fixed_assets_asset_account'    => 'Aset Tetap (harga perolehan)',
        'fixed_assets_proceeds_account' => 'Penerimaan Penjualan Aset',
        'fixed_assets_gain_account'     => 'Laba Pelepasan Aset',
        'fixed_assets_loss_account'     => 'Rugi Pelepasan Aset',
    ];

    public static function enabled(): bool
    {
        try {
            return (string) setting('fixed_assets_journal_enabled', '0') === '1' && Schema::hasTable('acc_journals') && Schema::hasTable('acc_journal_lines');
        } catch (\Throwable) {
            return false;
        }
    }

    /** Akun boleh dipakai: ada, aktif, bukan akun kas (finance_account_id), bukan induk. */
    public static function accountUsable(int $id): bool
    {
        if ($id <= 0) return false;
        try {
            $a = AccAccount::query()->find($id);
            return $a && $a->is_active && empty($a->finance_account_id) && !AccAccount::query()->where('parent_id', $a->id)->exists();
        } catch (\Throwable) {
            return false;
        }
    }

    /** Akun valid untuk setting tsb atau null. */
    public static function account(string $settingKey): ?int
    {
        $id = (int) setting($settingKey, '0');
        return self::accountUsable($id) ? $id : null;
    }

    /** [id => "kode nama"] akun yang boleh dipetakan. */
    public static function accountOptions(): array
    {
        try {
            if (!Schema::hasTable('acc_accounts')) return [];
            return app(\App\Services\AccountingService::class)->postableAccounts()
                ->mapWithKeys(fn (AccAccount $a) => [(int) $a->id => $a->label . ' (' . $a->type_label . ')'])->all();
        } catch (\Throwable) {
            return [];
        }
    }

    private static function beforeStart(string $period): bool
    {
        $start = trim((string) setting('fixed_assets_journal_start', ''));
        return $start !== '' && $period < $start;
    }

    /** Jurnal satu baris penyusutan (dipanggil di dalam transaksi pembukuan). Mengisi journal_id / journal_note. */
    public static function postDepreciation(Depreciation $d, Asset $a): ?int
    {
        if ($d->journal_id || (float) $d->amount <= 0 || !self::enabled()) return null;
        if (self::beforeStart($d->period)) {
            $d->update(['journal_note' => 'Sebelum periode mulai jurnal']);
            return null;
        }
        $exp = self::account('fixed_assets_expense_account');
        $acc = self::account('fixed_assets_accum_account');
        if (!$exp || !$acc) {
            $d->update(['journal_note' => 'Akun Beban / Akumulasi Penyusutan belum diatur']);
            return null;
        }
        $amt = round((float) $d->amount, 2);
        $memo = mb_substr("{$a->code} {$a->name}", 0, 255);
        $id = self::write(self::SOURCE_DEPRECIATION, (int) $d->id, FixedAsset::periodEnd($d->period),
            mb_substr('Penyusutan ' . FixedAsset::periodLabel($d->period) . " — {$a->code} {$a->name}", 0, 255), [
                ['account_id' => $exp, 'debit' => $amt, 'credit' => 0, 'memo' => $memo],
                ['account_id' => $acc, 'debit' => 0, 'credit' => $amt, 'memo' => $memo],
            ]);
        $d->update(['journal_id' => $id, 'journal_note' => $id ? null : 'Jurnal gagal dibuat (lihat log)']);
        return $id;
    }

    /**
     * Jurnal baris penyusutan yang belum terjurnal (mis. jurnal baru diaktifkan / akun baru dipetakan).
     * Baris sebelum periode mulai jurnal dilewati. @return int jumlah jurnal dibuat
     */
    public static function postPending(?int $assetId = null): int
    {
        if (!self::enabled() || !self::account('fixed_assets_expense_account') || !self::account('fixed_assets_accum_account')) return 0;
        $n = 0;
        $start = trim((string) setting('fixed_assets_journal_start', ''));
        Depreciation::query()->whereNull('journal_id')->where('amount', '>', 0)
            ->when($assetId, fn ($q) => $q->where('fixed_asset_id', $assetId))
            ->when($start !== '', fn ($q) => $q->where('period', '>=', $start))
            ->with('asset')
            ->chunkById(200, function ($rows) use (&$n) {
                foreach ($rows as $d) {
                    if (!$d->asset) continue;
                    try {
                        if (DB::transaction(fn () => self::postDepreciation($d, $d->asset))) $n++;
                    } catch (\Throwable $e) {
                        Log::warning('FixedAssetJournal::postPending gagal: ' . $e->getMessage(), ['depreciation_id' => $d->id]);
                    }
                }
            });
        return $n;
    }

    /** Jurnal pelepasan aset. $accumulated = akumulasi penyusutan dibukukan s.d. pelepasan. */
    public static function postDisposal(Asset $a, float $accumulated): ?int
    {
        if (!self::enabled()) return null;
        $cost  = round((float) $a->cost, 2);
        $acc   = round($accumulated, 2);
        $price = round((float) $a->disposal_price, 2);
        $gain  = round((float) $a->disposal_gain, 2);

        $need = ['fixed_assets_asset_account' => true, 'fixed_assets_accum_account' => $acc > 0,
            'fixed_assets_proceeds_account' => $price > 0, 'fixed_assets_gain_account' => $gain > 0, 'fixed_assets_loss_account' => $gain < 0];
        $ids = [];
        foreach ($need as $k => $required) {
            if (!$required) continue;
            $ids[$k] = self::account($k);
            if (!$ids[$k]) {
                Log::info("Jurnal pelepasan aset {$a->code} dilewati: akun " . self::ACCOUNT_SETTINGS[$k] . ' belum diatur.');
                return null;
            }
        }
        $memo = mb_substr("{$a->code} {$a->name}", 0, 255);
        $lines = [];
        if ($acc > 0)   $lines[] = ['account_id' => $ids['fixed_assets_accum_account'], 'debit' => $acc, 'credit' => 0, 'memo' => $memo];
        if ($price > 0) $lines[] = ['account_id' => $ids['fixed_assets_proceeds_account'], 'debit' => $price, 'credit' => 0, 'memo' => $memo];
        if ($gain < 0)  $lines[] = ['account_id' => $ids['fixed_assets_loss_account'], 'debit' => -$gain, 'credit' => 0, 'memo' => $memo];
        $lines[] = ['account_id' => $ids['fixed_assets_asset_account'], 'debit' => 0, 'credit' => $cost, 'memo' => $memo];
        if ($gain > 0)  $lines[] = ['account_id' => $ids['fixed_assets_gain_account'], 'debit' => 0, 'credit' => $gain, 'memo' => $memo];

        $label = FixedAsset::DISPOSAL_TYPES[$a->disposal_type] ?? 'Pelepasan';
        return self::write(self::SOURCE_DISPOSAL, (int) $a->id, $a->disposed_at->toDateString(),
            mb_substr("Pelepasan aset ({$label}) — {$a->code} {$a->name}", 0, 255), $lines);
    }

    /**
     * Tulis jurnal POSTED bila seimbang. Sudah ada jurnal untuk sumber yang sama → id jurnal itu.
     * Gagal / tidak seimbang → null (tidak pernah melempar ke pemanggil).
     */
    private static function write(string $source, int $sourceId, string $date, string $description, array $lines): ?int
    {
        $lines = array_values(array_filter($lines, fn ($l) => round((float) $l['debit'], 2) > 0 || round((float) $l['credit'], 2) > 0));
        $debit  = round(array_sum(array_map(fn ($l) => round((float) $l['debit'], 2), $lines)), 2);
        $credit = round(array_sum(array_map(fn ($l) => round((float) $l['credit'], 2), $lines)), 2);
        if (count($lines) < 2 || $debit <= 0 || abs($debit - $credit) >= 0.005) {
            Log::warning("Jurnal aset tetap {$source}#{$sourceId} tidak seimbang / kosong — dilewati.", ['debit' => $debit, 'credit' => $credit]);
            return null;
        }

        $existing = AccJournal::query()->where('source_type', $source)->where('source_id', $sourceId)->value('id');
        if ($existing) return (int) $existing;

        $create = fn () => DB::transaction(function () use ($source, $sourceId, $date, $description, $lines, $debit) {
            $j = AccJournal::create([
                'journal_number' => AccJournal::generateNumber($date),
                'journal_date'   => $date,
                'description'    => $description,
                'source_type'    => $source,
                'source_id'      => $sourceId,
                'status'         => 'POSTED',
                'total'          => $debit,
                'created_by'     => auth()->id(),
            ]);
            foreach ($lines as $l) {
                $j->lines()->create([
                    'account_id' => (int) $l['account_id'], 'debit' => round((float) $l['debit'], 2),
                    'credit' => round((float) $l['credit'], 2), 'memo' => $l['memo'] ?? null,
                ]);
            }
            return (int) $j->id;
        });

        try {
            try {
                return $create();
            } catch (UniqueConstraintViolationException) {
                $existing = AccJournal::query()->where('source_type', $source)->where('source_id', $sourceId)->value('id');
                if ($existing) return (int) $existing;
                return $create(); // nomor jurnal bentrok dengan proses paralel — ulang sekali
            }
        } catch (\Throwable $e) {
            Log::warning("Jurnal aset tetap {$source}#{$sourceId} gagal: " . $e->getMessage());
            return null;
        }
    }
}
