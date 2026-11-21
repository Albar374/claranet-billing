<?php

namespace App\Console\Commands;

use App\Services\CompanyContext;
use App\Support\GroupNotifyEvents;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ringkasan harian ke Notifikasi Grup (Telegram / grup WhatsApp):
 *  - `payment.daily_summary`  : jumlah & total pembayaran HARI INI — HANYA pelanggan ISP
 *                               (customers.reseller_id NULL). Pendapatan mitra TIDAK ikut.
 *  - `customer.isolir_summary`: jumlah pelanggan ISP isolir + perubahan sejak ringkasan kemarin
 *                               (snapshot ID di cache: baru isolir / sudah dibuka).
 * Satu pesan gabungan untuk Perusahaan A (+B bila multi-perusahaan); rincian per perusahaan.
 * Dijadwalkan harian 20:00 Asia/Jakarta (routes/console.php). Tidak mengubah koneksi default.
 */
class NotifDailySummary extends Command
{
    protected $signature = 'notif:daily-summary
        {--dry-run : Tampilkan ringkasan saja, jangan kirim ke grup}
        {--date= : Tanggal (Y-m-d), default hari ini}
        {--only= : payment|isolir (default keduanya)}';

    protected $description = 'Kirim ringkasan harian pembayaran (ISP) & isolir ke Notifikasi Grup';

    public function handle(): int
    {
        $dry  = (bool) $this->option('dry-run');
        $only = (string) ($this->option('only') ?? '');
        try {
            $date = $this->option('date')
                ? Carbon::createFromFormat('Y-m-d', (string) $this->option('date'), 'Asia/Jakarta')->startOfDay()
                : now('Asia/Jakarta')->startOfDay();
        } catch (\Throwable) {
            $this->error('Format --date harus Y-m-d.');
            return self::FAILURE;
        }
        $isToday = $date->isSameDay(now('Asia/Jakarta'));
        $multi   = !CompanyContext::singleCompany();
        $conns   = $multi ? [CompanyContext::CONNECTION_A, CompanyContext::CONNECTION_B] : [CompanyContext::CONNECTION_A];

        if ($only === '' || $only === 'payment') $this->paymentSummary($conns, $date, $multi, $dry);
        if ($only === '' || $only === 'isolir')  $this->isolirSummary($conns, $date, $multi, $dry, $isToday);

        return self::SUCCESS;
    }

    // ── payment.daily_summary ─────────────────────────────────────────────

    private function paymentSummary(array $conns, Carbon $date, bool $multi, bool $dry): void
    {
        $count = 0; $total = 0.0; $monthTotal = 0.0; $methods = []; $lines = [];
        $from  = $date->copy()->startOfDay();
        $to    = $date->copy()->endOfDay();
        $mFrom = $date->copy()->startOfMonth();

        foreach ($conns as $conn) {
            try {
                if (!Schema::connection($conn)->hasTable('payments')) continue;
                // ISP-only: pembayaran pelanggan tanpa reseller_id (mitra dikecualikan).
                $base = fn () => DB::connection($conn)->table('payments as p')
                    ->join('customers as c', 'c.id', '=', 'p.customer_id')
                    ->whereNull('c.reseller_id');

                $rows = $base()->whereBetween('p.paid_at', [$from, $to])
                    ->selectRaw("COALESCE(NULLIF(p.method, ''), 'lainnya') as m, COUNT(*) as n, SUM(p.amount) as t")
                    ->groupBy('m')->get();
                $cCount = 0; $cTotal = 0.0;
                foreach ($rows as $r) {
                    $cCount += (int) $r->n; $cTotal += (float) $r->t;
                    $key = $this->methodLabel((string) $r->m);
                    $methods[$key] = ($methods[$key] ?? 0) + (float) $r->t;
                }
                $cMonth = (float) $base()->whereBetween('p.paid_at', [$mFrom, $to])->sum('p.amount');

                $count += $cCount; $total += $cTotal; $monthTotal += $cMonth;
                if ($multi) $lines[] = $this->companyName($conn) . ": {$cCount} transaksi · " . $this->rp($cTotal);
            } catch (\Throwable $e) {
                $this->warn("[{$conn}] pembayaran gagal dihitung: " . $e->getMessage());
            }
        }

        arsort($methods);
        $rincianMetode = $methods
            ? implode("\n", array_map(fn ($k, $v) => "• {$k}: " . $this->rp($v), array_keys($methods), $methods))
            : '-';

        $vars = [
            'tanggal'          => $date->copy()->locale('id')->isoFormat('dddd, D MMMM YYYY'),
            'jumlah_transaksi' => (string) $count,
            'total'            => $this->rp($total),
            'total_bulan'      => $this->rp($monthTotal),
            'rincian_metode'   => $rincianMetode,
            'rincian'          => $lines ? implode("\n", $lines) : '-',
            'link'             => GroupNotifyEvents::link(['payments.index', 'dashboard']),
        ];
        $this->report('payment.daily_summary', $vars, $dry);
        if (!$dry) {
            GroupNotifyEvents::fire('payment.daily_summary', [
                'reseller_id' => null,
                'vars'        => $vars,
                'url'         => $vars['link'],
                'dedupe_key'  => 'payment_daily:' . $date->format('Y-m-d'),
            ]);
        }
    }

    // ── customer.isolir_summary ───────────────────────────────────────────

    private function isolirSummary(array $conns, Carbon $date, bool $multi, bool $dry, bool $isToday): void
    {
        $total = 0; $new = 0; $opened = 0; $active = 0; $lines = []; $hasBaseline = true;

        foreach ($conns as $conn) {
            try {
                if (!Schema::connection($conn)->hasTable('customers')) continue;
                $ids = DB::connection($conn)->table('customers')
                    ->whereNull('reseller_id')
                    ->where('service_status', 'isolir')
                    ->pluck('id')->map(fn ($v) => (int) $v)->all();
                $cActive = (int) DB::connection($conn)->table('customers')
                    ->whereNull('reseller_id')->where('status', 'active')
                    ->where(fn ($q) => $q->whereNull('service_status')->orWhere('service_status', '!=', 'isolir'))
                    ->count();

                $snapKey = "notif:isolir-snapshot:{$conn}";
                $prev = Cache::get($snapKey);
                if (is_array($prev)) {
                    $prevSet = array_fill_keys($prev, true);
                    $curSet  = array_fill_keys($ids, true);
                    $cNew    = count(array_diff_key($curSet, $prevSet));
                    $cOpened = count(array_diff_key($prevSet, $curSet));
                } else {
                    $hasBaseline = false; $cNew = 0; $cOpened = 0;
                }
                // Snapshot hanya diperbarui pada run sungguhan untuk hari ini.
                if (!$dry && $isToday) Cache::forever($snapKey, $ids);

                $total += count($ids); $new += $cNew; $opened += $cOpened; $active += $cActive;
                if ($multi) $lines[] = $this->companyName($conn) . ': ' . count($ids) . ' isolir'
                    . (is_array($prev) ? " (+{$cNew} / -{$cOpened})" : '');
            } catch (\Throwable $e) {
                $this->warn("[{$conn}] isolir gagal dihitung: " . $e->getMessage());
            }
        }

        $vars = [
            'tanggal'     => $date->copy()->locale('id')->isoFormat('dddd, D MMMM YYYY'),
            'total_isolir' => (string) $total,
            'isolir_baru' => $hasBaseline ? (string) $new : '-',
            'dibuka'      => $hasBaseline ? (string) $opened : '-',
            'aktif'       => (string) $active,
            'rincian'     => $lines ? implode("\n", $lines) : '-',
            'link'        => GroupNotifyEvents::link(['customers.index', 'dashboard']),
        ];
        $this->report('customer.isolir_summary', $vars, $dry);
        if (!$dry) {
            GroupNotifyEvents::fire('customer.isolir_summary', [
                'reseller_id' => null,
                'vars'        => $vars,
                'url'         => $vars['link'],
                'dedupe_key'  => 'isolir_daily:' . $date->format('Y-m-d'),
            ]);
        }
    }

    // ── Helpers ───────────────────────────────────────────────────────────

    private function report(string $event, array $vars, bool $dry): void
    {
        $this->info($event . ($dry ? ' (dry-run, tidak dikirim)' : ''));
        foreach ($vars as $k => $v) {
            $this->line('  ' . str_pad($k, 17) . ': ' . str_replace("\n", "\n" . str_repeat(' ', 21), (string) $v));
        }
    }

    private function methodLabel(string $m): string
    {
        return match (strtolower($m)) {
            'cash', 'tunai'          => 'Tunai',
            'transfer', 'bank'       => 'Transfer',
            'gateway', 'online'      => 'Payment Gateway',
            'qris'                   => 'QRIS',
            'lainnya'                => 'Lainnya',
            default                  => ucwords(str_replace(['_', '-'], ' ', $m)),
        };
    }

    private function companyName(string $conn): string
    {
        try {
            $id = $conn === CompanyContext::CONNECTION_A ? CompanyContext::COMPANY_A : CompanyContext::COMPANY_B;
            return (string) (CompanyContext::nameFor($id) ?: $conn);
        } catch (\Throwable) {
            return $conn;
        }
    }

    private function rp(float $amount): string
    {
        return 'Rp ' . number_format($amount, 0, ',', '.');
    }
}
