<?php

namespace App\Support\Features\Churn;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Setting;
use App\Models\TerminationCredit as CreditModel;
use App\Support\Features\Wallet;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * KREDIT SISA MASA AKTIF saat pelanggan berhenti berlangganan di tengah periode.
 *
 * Saat status pelanggan berubah menjadi 'inactive' (off permanen — dari detail pelanggan,
 * aksi massal, atau jadwal customers:process-scheduled-inactive; dipasang lewat observer
 * App\Observers\TerminationCreditObserver), setiap invoice bulanan LUNAS yang periodenya
 * belum habis dihitung prorata:
 *     sisa hari  = hari SETELAH tanggal berhenti s/d period_end (periode yang belum mulai = penuh)
 *     dasar      = min(dibayar, total) − biaya admin
 *     kredit     = dasar × sisa hari / total hari periode (dibulatkan rupiah)
 * dan disimpan sebagai record 'pending'. TIDAK ADA uang yang keluar otomatis — admin memutuskan
 * di halaman "Kredit Berhenti Langganan": masukkan ke saldo (fitur Saldo), catat sudah
 * dikembalikan tunai, atau tolak.
 *
 * Setting: termination_credit_enabled (default 0 — owner yang memutuskan),
 *          termination_credit_min_days (default 3; sisa hari di bawah ini diabaikan).
 */
final class TerminationCredit
{
    public const SETTINGS = [
        'termination_credit_enabled'  => ['0', 'Buat kredit sisa masa aktif saat pelanggan berhenti'],
        'termination_credit_min_days' => ['3', 'Sisa hari minimum agar kredit dibuat'],
    ];

    public static function enabled(): bool
    {
        try {
            return (string) setting('termination_credit_enabled', '0') === '1';
        } catch (\Throwable) {
            return false;
        }
    }

    public static function minDays(): int
    {
        try {
            return max(0, (int) setting('termination_credit_min_days', '3'));
        } catch (\Throwable) {
            return 3;
        }
    }

    public static function ready(?string $conn = null): bool
    {
        try {
            return Schema::connection($conn ?: DB::getDefaultConnection())->hasTable('termination_credits');
        } catch (\Throwable) {
            return false;
        }
    }

    public static function walletAvailable(?string $conn = null): bool
    {
        return class_exists(Wallet::class) && Wallet::enabled() && Wallet::ready($conn);
    }

    public static function saveSettings(array $input): void
    {
        Setting::set('termination_credit_enabled', !empty($input['termination_credit_enabled']) ? '1' : '0',
            self::SETTINGS['termination_credit_enabled'][1], 'text', 'churn');
        Setting::set('termination_credit_min_days', (string) max(0, min(31, (int) ($input['termination_credit_min_days'] ?? 3))),
            self::SETTINGS['termination_credit_min_days'][1], 'text', 'churn');
    }

    /**
     * Hitung kredit untuk satu invoice pada tanggal berhenti $stop (hari terakhir layanan dipakai).
     * @return array{total_days:int, days_unused:int, base_amount:float, amount:float, period_start:Carbon, period_end:Carbon}|null
     */
    public static function quote(Invoice $inv, Carbon $stop): ?array
    {
        if (!$inv->period_start || !$inv->period_end) return null;
        $ps = Carbon::parse($inv->period_start)->startOfDay();
        $pe = Carbon::parse($inv->period_end)->startOfDay();
        $stop = $stop->copy()->startOfDay();
        if ($pe->lte($stop) || $pe->lt($ps)) return null;

        $total = (int) $ps->diffInDays($pe) + 1;
        $unused = $stop->lt($ps) ? $total : (int) $stop->diffInDays($pe);
        $unused = max(0, min($total, $unused));

        $base = min((float) $inv->paid_amount, (float) $inv->total_amount) - (float) ($inv->admin_fee ?? 0);
        $base = max(0, round($base, 2));
        $amount = $total > 0 ? round($base * $unused / $total) : 0;

        return [
            'total_days'   => $total,
            'days_unused'  => $unused,
            'base_amount'  => $base,
            'amount'       => (float) $amount,
            'period_start' => $ps,
            'period_end'   => $pe,
        ];
    }

    /**
     * Buat record kredit 'pending' untuk pelanggan yang berhenti. Idempotent per (pelanggan, invoice).
     * Return record yang BARU dibuat (kosong bila fitur nonaktif / tidak ada sisa masa aktif).
     * @return CreditModel[]
     */
    public static function createForTermination(Customer $c, ?Carbon $stop = null): array
    {
        $conn = $c->getConnectionName() ?: DB::getDefaultConnection();
        if (!self::enabled() || !self::ready($conn)) return [];
        $stop = ($stop ?: now())->copy()->startOfDay();
        $min = self::minDays();

        $q = Invoice::on($conn)->where('customer_id', $c->id)
            ->whereIn('status', ['paid', 'verified'])
            ->whereNotNull('period_start')->whereNotNull('period_end')
            ->whereDate('period_end', '>', $stop->toDateString());
        if (Schema::connection($conn)->hasColumn('invoices', 'is_manual')) {
            $q->where(fn ($w) => $w->where('is_manual', false)->orWhereNull('is_manual'));
        }

        $created = [];
        foreach ($q->orderBy('period_start')->get() as $inv) {
            $quote = self::quote($inv, $stop);
            if (!$quote || $quote['days_unused'] < max(1, $min) || $quote['amount'] <= 0) continue;
            if (CreditModel::on($conn)->where('customer_id', $c->id)->where('invoice_id', $inv->id)->exists()) continue;
            try {
                $created[] = CreditModel::on($conn)->create([
                    'customer_id'  => $c->id,
                    'invoice_id'   => $inv->id,
                    'stop_date'    => $stop->toDateString(),
                    'period_start' => $quote['period_start']->toDateString(),
                    'period_end'   => $quote['period_end']->toDateString(),
                    'total_days'   => $quote['total_days'],
                    'days_unused'  => $quote['days_unused'],
                    'base_amount'  => $quote['base_amount'],
                    'amount'       => $quote['amount'],
                    'status'       => 'pending',
                ]);
            } catch (\Illuminate\Database\QueryException $e) {
                // race: record untuk invoice ini sudah dibuat proses lain (unique customer_id+invoice_id)
                Log::info('[TerminationCredit] lewati duplikat: ' . $e->getMessage());
            }
        }
        return $created;
    }

    /**
     * Putuskan kredit: credited (masuk saldo) | refunded_cash (sudah dikembalikan tunai) | rejected.
     * Lempar RuntimeException (pesan Indonesia) bila tidak bisa.
     */
    public static function decide(CreditModel $credit, string $action, ?int $userId, ?string $note = null): CreditModel
    {
        if (!in_array($action, ['credited', 'refunded_cash', 'rejected'], true)) {
            throw new \RuntimeException('Keputusan tidak dikenal.');
        }
        $conn = $credit->getConnectionName() ?: DB::getDefaultConnection();
        if ($action === 'credited' && !self::walletAvailable($conn)) {
            throw new \RuntimeException('Fitur Saldo tidak aktif — pilih "Sudah dikembalikan tunai" atau aktifkan Saldo.');
        }
        $note = $note !== null && trim($note) !== '' ? Str::limit(trim($note), 490, '') : null;

        return DB::connection($conn)->transaction(function () use ($credit, $action, $userId, $note, $conn) {
            $fresh = CreditModel::on($conn)->lockForUpdate()->findOrFail($credit->id);
            if ($fresh->status !== 'pending') throw new \RuntimeException('Kredit ini sudah diputuskan sebelumnya.');

            $txId = null;
            if ($action === 'credited') {
                $customer = Customer::on($conn)->findOrFail($fresh->customer_id);
                $invNo = $fresh->invoice_id ? (string) Invoice::on($conn)->whereKey($fresh->invoice_id)->value('invoice_number') : '';
                $tx = Wallet::credit($customer, (float) $fresh->amount, 'refund',
                    'Kredit sisa masa aktif ' . $fresh->days_unused . ' hari' . ($invNo ? " ({$invNo})" : '') . ' — berhenti langganan',
                    $fresh, $userId);
                $txId = $tx->id;
            }
            $fresh->update([
                'status'                => $action,
                'wallet_transaction_id' => $txId,
                'decided_by'            => $userId,
                'decided_at'            => now(),
                'note'                  => $note,
            ]);
            return $fresh;
        });
    }
}
