<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;
use App\Services\DokuService;
use App\Services\InvoiceService;
use App\Services\WhatsappService;
use App\Services\PushNotificationService;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\CustomerFcmToken;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/* ─────────────────────────────────────────────────────────────────────────────
 |  Schedule settings dibaca dari tabel `settings` (lihat halaman
 |  Pengaturan → Schedule). Karena `php artisan schedule:run` mem-boot ulang
 |  Laravel tiap menit, file ini dievaluasi ulang dan nilai terbaru terpakai.
 |  Untuk interval sub-menit, kita pakai cache "throttle" agar interval custom
 |  bisa lebih besar dari 30 detik tanpa harus mengubah grain scheduler.
 |─────────────────────────────────────────────────────────────────────────── */

// Helper: ambil setting dengan default + cast int
$schedInt   = fn($key, $def) => (int) setting($key, $def);
$schedBool  = fn($key, $def = true) => (bool) ((string) setting($key, $def ? '1' : '0') === '1' || setting($key, $def) === true);
$schedTime  = function ($key, $def) {
    $v = (string) setting($key, $def);
    return preg_match('/^\d{2}:\d{2}$/', $v) ? $v : $def;
};

// Throttle helper: untuk closure yang dijadwalkan everyThirtySeconds tapi
// idealnya hanya jalan tiap N detik (N bisa > 30). Pakai cache lock-style.
$throttleOk = function (string $cacheKey, int $intervalSeconds): bool {
    $intervalSeconds = max(10, $intervalSeconds);
    $now  = time();
    $last = (int) Cache::get($cacheKey, 0);
    if ($now - $last < $intervalSeconds) return false;
    Cache::put($cacheKey, $now, $intervalSeconds + 60);
    return true;
};

// Instalasi baru / DB belum termigrasi: tabel `settings` belum ada. Jangan
// daftarkan jadwal (yang membaca settings) agar artisan (mis. `migrate`) tidak
// gagal saat boot. Scheduler akan aktif otomatis setelah migrasi selesai.
try {
    if (!\Illuminate\Support\Facades\Schema::hasTable('settings')) {
        return;
    }
} catch (\Throwable $e) {
    return;
}

/* ═══ Auto-generate invoice (bulanan) — multi-company aware ═══ */
$invGenDay  = max(1, min(28, $schedInt('sched_invoice_generate_day', 28)));
$invGenTime = $schedTime('sched_invoice_generate_time', '07:00');
Schedule::call(function () {
    if (!setting('sched_invoice_generate_enabled', '1')) return;
    if (!setting('auto_generate_invoice', true)) return;

    $billingDay  = max(1, min(28, (int) setting('default_billing_date', 1)));
    $nextMonth   = now()->addMonth()->format('Y-m');
    $invoiceDate = now()->addMonth()->startOfMonth()->addDays($billingDay - 1)->toDateString();

    // Loop ke kedua DB (Perusahaan A & B) — generate per company.
    foreach ([
        \App\Services\CompanyContext::CONNECTION_A,
        \App\Services\CompanyContext::CONNECTION_B,
    ] as $conn) {
        \App\Jobs\BulkGenerateInvoicesJob::dispatch($nextMonth, $invoiceDate, $conn);
        \Log::info("Auto-billing [{$conn}]: dispatched bulk generate for {$nextMonth}, invoice date {$invoiceDate}");
    }
})->monthlyOn($invGenDay, $invGenTime)->name('auto-generate-invoices')->withoutOverlapping();

/* ═══ DOKU auto-sync status pembayaran ═══ */
Schedule::call(function () use ($throttleOk, $schedInt) {
    if (!setting('sched_doku_sync_enabled', '1')) return;
    // Interval bisa diatur dari Pengaturan → Payment Gateway → DOKU.
    // Default 5 menit (300 detik). Range 1-60 menit.
    $intervalMin = (int) setting('doku_sync_interval_minutes', 5);
    $intervalMin = max(1, min($intervalMin, 60));
    if (!$throttleOk('sched:doku-sync:last', $intervalMin * 60)) return;

    $doku = app(DokuService::class);
    if (!$doku->isEnabled()) return;

    // Window scan invoice untuk auto-sync:
    //   (A) URL pembayaran masih aktif (gateway_expires_at >= now)
    //       → menjangkau VA/QRIS yang belum expired (umumnya 24-60 menit ke depan)
    //   (B) ATAU pernah dibuat order dan updated_at <= N hari yang lalu
    //       → recovery setelah downtime: kalau server mati lama, kita scan lebih lebar
    //   (C) ATAU gateway_expires_at sudah lewat tapi belum > N hari → masih dicek
    //       (DOKU kadang baru kirim webhook telat / customer bayar mepet)
    // Default recovery 7 hari (sebelumnya 2) — pelanggan kadang bayar mepet expire,
    // atau webhook delay. Lebih aman scan lebih luas.
    $recoveryDays = max(1, (int) setting('doku_sync_recovery_days', 7));

    // Scan invoice DOKU di KEDUA DB (Perusahaan A + B). Cron job tidak punya
    // user context → default connection mysql. Tanpa eksplisit cek mysql_b,
    // invoice customer B yang sudah dibayar lewat DOKU tidak akan tersinkron.
    $paid = 0;
    foreach ([
        \App\Services\CompanyContext::CONNECTION_A,
        \App\Services\CompanyContext::CONNECTION_B,
    ] as $conn) {
        try {
            // Window scan diperluas: invoice unpaid yang punya gateway_order_id
            // dengan window expand:
            //   - gateway_expires_at >= now() (URL masih aktif)
            //   - ATAU updated_at >= now() - recoveryDays
            //   - ATAU created_at >= now() - recoveryDays * 2 (catch invoice mepet expire)
            // Filter cukup `gateway_order_id` ada — beberapa invoice lama tidak punya
            // `payment_gateway='doku'` walaupun order DOKU sudah dibuat. Cek semuanya
            // yang punya order_id, biarkan DOKU API yang konfirmasi.
            // Limit per cycle bisa diatur dari Pengaturan → Payment Gateway.
            // Default 200, range 50-1000.
            $syncLimit = (int) setting('doku_sync_limit_per_cycle', 200);
            $syncLimit = max(50, min($syncLimit, 1000));

            $invoices = Invoice::on($conn)
                ->whereIn('status', ['unpaid', 'overdue', 'partial'])
                ->whereNotNull('gateway_order_id')
                ->where(function ($q) use ($recoveryDays) {
                    $q->where('gateway_expires_at', '>=', now())
                      ->orWhere('updated_at', '>=', now()->subDays($recoveryDays))
                      ->orWhere('created_at', '>=', now()->subDays($recoveryDays * 2));
                })
                ->with('customer')
                ->limit($syncLimit)
                ->get();

            if ($invoices->isEmpty()) continue;

            \Log::info("[DokuAutoSync] [{$conn}] scan {$invoices->count()} invoice");

            // Switch default DB ke koneksi ini supaya InvoiceService::pay() create
            // Payment row di DB yang benar (sesuai invoice).
            \DB::setDefaultConnection($conn);
            config(['database.default' => $conn]);

            foreach ($invoices as $invoice) {
                try {
                    $status = $doku->checkStatus($invoice);
                    if (!$status) {
                        \Log::debug("[DokuAutoSync] [{$conn}] {$invoice->invoice_number}: checkStatus null");
                        continue;
                    }
                    if (!$doku->isPaidStatus($status)) {
                        \Log::debug("[DokuAutoSync] [{$conn}] {$invoice->invoice_number}: belum lunas (status=" . ($status['transaction']['status'] ?? $status['order']['status'] ?? '?') . ')');
                        continue;
                    }

                    $extracted = $doku->extractTransactionData($status);
                    $txnId     = $extracted['txn_id'];
                    $amount    = $extracted['amount'];
                    $acquirer  = $extracted['acquirer'];

                    // Cek duplikat lintas DB
                    $isDup = false;
                    if ($txnId) {
                        foreach ([\App\Services\CompanyContext::CONNECTION_A, \App\Services\CompanyContext::CONNECTION_B] as $c) {
                            try {
                                if (Payment::on($c)->where('gateway_transaction_id', $txnId)->exists()) { $isDup = true; break; }
                            } catch (\Throwable) {}
                        }
                    }
                    if ($isDup) {
                        if ($invoice->status !== 'paid') {
                            $invoice->update(['status' => 'paid', 'paid_at' => now()]);
                        }
                        $paid++;
                        continue;
                    }

                    $payAmount = $amount > 0 ? $amount : (float) $invoice->total_amount;
                    $notes     = $doku->formatPaymentNotes($extracted, '(auto sync)');
                    $payerRef  = trim(trim(($extracted['payer_name'] ?? '') . ' / ' . ($extracted['payer_account'] ?? ''), ' /'));

                    app(InvoiceService::class)->pay(
                        $invoice,
                        $payAmount,
                        'doku',
                        $notes,
                        $acquirer,
                        $txnId,
                        $payerRef,
                        $status
                    );

                    \Log::info('[DokuAutoSync] Paid', [
                        'invoice'    => $invoice->invoice_number,
                        'txn'        => $txnId,
                        'amount'     => $payAmount,
                        'connection' => $conn,
                    ]);

                    $paid++;
                } catch (\Throwable $e) {
                    \Log::warning('[DokuAutoSync] Error on ' . $invoice->invoice_number . ' (' . $conn . '): ' . $e->getMessage());
                }
            }
        } catch (\Throwable $e) {
            \Log::warning("[DokuAutoSync] Failed scan {$conn}: " . $e->getMessage());
        }
    }

    // Reset default ke mysql setelah selesai (housekeeping)
    \DB::setDefaultConnection(\App\Services\CompanyContext::CONNECTION_A);
    config(['database.default' => \App\Services\CompanyContext::CONNECTION_A]);

    if ($paid > 0) {
        \Log::info("[DokuAutoSync] Marked {$paid} invoice(s) as paid.");
    }
})->everyMinute()->name('doku-auto-sync-status')->withoutOverlapping();

/* ═══ Mark overdue + auto-suspend ═══ */
Schedule::call(function () use ($throttleOk, $schedInt) {
    if (!setting('sched_overdue_enabled', '1')) return;
    if (!$throttleOk('sched:overdue:last', $schedInt('sched_overdue_interval_seconds', 30))) return;

    $suspendStartDay = (int) setting('invoice_due_days', 5) + (int) setting('auto_suspend_days', 3);
    if (now()->day >= $suspendStartDay) {
        app(InvoiceService::class)->markOverdue();
    }
    // Safety-net reaktivasi: pelanggan isolir yang tunggakannya sudah bersih dipulihkan
    // otomatis (set aktif + re-push profil paket/RADIUS + kick sesi) — menutup kasus
    // "sudah bayar tapi belum balik ke paket" bila push saat pembayaran sempat gagal.
    app(InvoiceService::class)->reactivateCleared();
})->everyThirtySeconds()->name('mark-overdue-invoices')->withoutOverlapping();

/* ═══ Isolir invoice pelanggan baru (per jam) ═══ */
Schedule::call(function () use ($throttleOk, $schedInt) {
    if (!setting('sched_new_customer_overdue_enabled', '1')) return;
    if (!$throttleOk('sched:new-customer-overdue:last', $schedInt('sched_overdue_interval_seconds', 30))) return;

    app(InvoiceService::class)->markNewCustomerOverdue();
})->everyThirtySeconds()->name('mark-new-customer-overdue')->withoutOverlapping();

/* ═══ WhatsApp reminder sebelum jatuh tempo ═══ */
$waReminderTime = $schedTime('sched_wa_reminder_time', '09:00');
Schedule::call(function () {
    if (!setting('sched_wa_reminder_enabled', '1')) return;
    if (!setting('whatsapp_enabled') || !setting('whatsapp_send_reminder')) return;

    $daysLeft = (int) setting('whatsapp_reminder_days', 3);
    $dueDate  = now()->addDays($daysLeft)->toDateString();
    $wa       = app(WhatsappService::class);

    // Loop ke kedua DB supaya customer Perusahaan A & B sama-sama dapat reminder
    $totalSent = 0;
    foreach ([\App\Services\CompanyContext::CONNECTION_A, \App\Services\CompanyContext::CONNECTION_B] as $conn) {
        try {
            \DB::setDefaultConnection($conn);
            config(['database.default' => $conn]);

            $invoices = Invoice::whereIn('status', ['unpaid', 'partial'])
                ->where(function ($q) use ($dueDate) {
                    $q->where(function ($q2) use ($dueDate) {
                        $q2->where('due_date', $dueDate)
                           ->where(fn($q3) => $q3->whereNull('pending_due_date')->orWhere('pending_due_date', '<', today()));
                    })
                    ->orWhere('pending_due_date', $dueDate);
                })
                // Jangan kirim ke pelanggan off permanen (inactive) / off sementara.
                ->whereHas('customer', fn($q) => $q->whereNotIn('status', ['inactive', 'off_sementara']))
                ->with(['customer.package', 'customer.zone'])
                ->get();

            foreach ($invoices as $invoice) {
                $customer = $invoice->customer;
                if (!$customer || !$customer->whatsapp_number) continue;
                if ($wa->sendPaymentReminder($invoice, $daysLeft)) {
                    $totalSent++;
                }
            }
        } catch (\Throwable $e) {
            \Log::warning("[WA Reminder] skip {$conn}: " . $e->getMessage());
        }
    }
    \DB::setDefaultConnection(\App\Services\CompanyContext::CONNECTION_A);
    config(['database.default' => \App\Services\CompanyContext::CONNECTION_A]);

    \Log::info("WA Reminder: sent {$totalSent} reminders for due date {$dueDate}");
})->dailyAt($waReminderTime)->name('send-wa-reminders')->withoutOverlapping();

/* ═══ FCM push — tagihan belum dibayar ═══ */
$fcmUnpaidTime = $schedTime('sched_fcm_unpaid_time', '08:00');
Schedule::call(function () {
    if (!setting('sched_fcm_unpaid_enabled', '1')) return;

    $push = app(PushNotificationService::class);
    if (!$push->isEnabled()) return;

    $totalSent = 0;
    foreach ([\App\Services\CompanyContext::CONNECTION_A, \App\Services\CompanyContext::CONNECTION_B] as $conn) {
        try {
            \DB::setDefaultConnection($conn);
            config(['database.default' => $conn]);

            $customerIdsWithToken = CustomerFcmToken::pluck('customer_id')->unique()->all();
            if (empty($customerIdsWithToken)) continue;

            $invoices = Invoice::whereIn('status', ['unpaid', 'overdue', 'partial'])
                ->whereIn('customer_id', $customerIdsWithToken)
                // Jangan kirim ke pelanggan off permanen (inactive) / off sementara.
                ->whereHas('customer', fn($q) => $q->whereNotIn('status', ['inactive', 'off_sementara']))
                ->with('customer')
                ->get()
                ->groupBy('customer_id');

            foreach ($invoices as $customerId => $customerInvoices) {
                $customer = $customerInvoices->first()->customer;
                if (!$customer) continue;

                $count  = $customerInvoices->count();
                $total  = $customerInvoices->sum('total_amount');
                $oldest = $customerInvoices->sortBy('due_date')->first();

                $title = 'Tagihan Belum Dibayar';
                $body  = $count > 1
                    ? "Anda memiliki {$count} tagihan belum dibayar. Total: Rp " . number_format($total, 0, ',', '.') . '.'
                    : 'Invoice ' . $oldest->invoice_number . ' sebesar Rp ' . number_format($oldest->total_amount, 0, ',', '.') . ' belum dibayar.';

                $push->notifyCustomer((int) $customerId, $title, $body, [
                    'invoice_id' => (string) $oldest->id,
                ], 'invoice_created');

                $totalSent++;
            }
        } catch (\Throwable $e) {
            \Log::warning("[FCM Unpaid] skip {$conn}: " . $e->getMessage());
        }
    }
    \DB::setDefaultConnection(\App\Services\CompanyContext::CONNECTION_A);
    config(['database.default' => \App\Services\CompanyContext::CONNECTION_A]);

    \Log::info("FCM Unpaid Reminder: sent to {$totalSent} customer(s)");
})->dailyAt($fcmUnpaidTime)->name('fcm-unpaid-invoice-reminder')->withoutOverlapping();

/* ═══ WhatsApp reminder overdue ═══ */
$waOverdueTime = $schedTime('sched_wa_overdue_time', '10:00');
Schedule::call(function () {
    if (!setting('sched_wa_overdue_enabled', '1')) return;

    $wa = app(WhatsappService::class);
    $totalSent = 0;

    foreach ([\App\Services\CompanyContext::CONNECTION_A, \App\Services\CompanyContext::CONNECTION_B] as $conn) {
        try {
            \DB::setDefaultConnection($conn);
            config(['database.default' => $conn]);

            // Jangan kirim ke pelanggan off permanen (inactive) / off sementara.
            $invoices = Invoice::where('status', 'overdue')
                ->whereHas('customer', fn($q) => $q->whereNotIn('status', ['inactive', 'off_sementara']))
                ->with('customer')->get();

            foreach ($invoices as $invoice) {
                $customer = $invoice->customer;
                if (!$customer) continue;
                $phone = $customer->whatsapp_number;
                if (!$phone) continue;

                $appName = setting('app_name', 'ISP Billing');
                $overdueDays = now()->diffInDays($invoice->due_date);
                $msg = "*TAGIHAN JATUH TEMPO*\n\n"
                    . "Halo *{$customer->name}*,\n\n"
                    . "Tagihan Anda sudah *{$overdueDays} hari* melewati jatuh tempo.\n"
                    . "Jumlah tagihan: *Rp " . number_format($invoice->total_amount, 0, ',', '.') . "*\n"
                    . "No. Invoice: *{$invoice->invoice_number}*\n\n"
                    . "Mohon segera melakukan pembayaran atau layanan Anda akan ditangguhkan.\n\n"
                    . "Terima kasih,\n{$appName}";

                if ($wa->send($phone, $msg)) $totalSent++;
            }
        } catch (\Throwable $e) {
            \Log::warning("[WA Overdue] skip {$conn}: " . $e->getMessage());
        }
    }
    \DB::setDefaultConnection(\App\Services\CompanyContext::CONNECTION_A);
    config(['database.default' => \App\Services\CompanyContext::CONNECTION_A]);

    \Log::info("WA Overdue Reminder: sent {$totalSent} overdue reminders");
})->dailyAt($waOverdueTime)->name('send-wa-overdue-reminders')->withoutOverlapping();

/* ═══ Fetch ONU data dari OLT (interval = RX power saja, ringan) ═══ */
// Pakai pengaturan dari UI admin (onu_sync_interval_minutes). Fallback ke setting
// lama sched_onu_fetch_minutes, lalu 60 menit. Cron minute field max 59, jadi
// interval >= 60 menit dibangun jadi ekspresi berbasis jam yang valid.
$onuFetchMinutes = (int) setting('onu_sync_interval_minutes', 0);
if ($onuFetchMinutes < 1) $onuFetchMinutes = max(1, $schedInt('sched_onu_fetch_minutes', 60));

$buildCron = function (int $m): string {
    if ($m < 60) {
        return "*/{$m} * * * *";                 // tiap m menit (m=1..59)
    }
    $h = intdiv($m, 60);
    if ($h >= 24) return '0 2 * * *';            // >= 24 jam → harian 02:00
    return "0 */{$h} * * *";                       // tiap h jam, di menit 0
};
$onuFetchExpr = $buildCron($onuFetchMinutes);

Schedule::call(function () {
    if (!setting('sched_onu_fetch_enabled', '1')) return;
    // RX-only: hanya update RX power (ringan). SN/nama via full sync harian/manual.
    \App\Jobs\FetchOnuDataJob::dispatchSync(null, true);
    // Redaman AWAL pelanggan: isi customers.rx_initial yang masih kosong.
    \App\Services\CustomerRxSnapshotService::safely('captureInitial');
})->cron($onuFetchExpr)->name('fetch-onu-data')->withoutOverlapping();

/* ═══ Full sync ONU harian (SN/nama/ONU baru) — jam bisa diatur admin ═══ */
// Sekali sehari saja supaya OLT & server tidak terbebani sync berat berulang.
$onuFullTime = $schedTime('onu_full_sync_time', '03:00');
Schedule::call(function () {
    if (!setting('onu_full_sync_enabled', '1')) return;
    // full + MAC + auto-link pelanggan via MAC (MAC hanya diambil di sync harian).
    \App\Jobs\FetchOnuDataJob::dispatchSync(null, false, null, true);
    // Redaman TERAKHIR pelanggan (customers.rx_last) = hasil sinkron penuh harian ini.
    \App\Services\CustomerRxSnapshotService::safely('captureDaily');
})->dailyAt($onuFullTime)->name('onu-full-sync-daily')->withoutOverlapping();

/* Pengisian manual snapshot redaman (mis. tepat setelah deploy, tanpa menunggu 03:00):
   php artisan customers:capture-rx          → isi rx_initial yang kosong
   php artisan customers:capture-rx --daily  → + timpa rx_last dari onu_data saat ini */
\Illuminate\Support\Facades\Artisan::command('customers:capture-rx {--daily : Juga perbarui redaman terakhir (rx_last)}', function () {
    $svc = app(\App\Services\CustomerRxSnapshotService::class);
    $n = $this->option('daily') ? $svc->captureDaily() : $svc->captureInitial();
    $this->info("Snapshot redaman diperbarui untuk {$n} pelanggan.");
})->purpose('Isi redaman awal/terakhir pelanggan dari data ONU');

/* ═══ Mirror OLT admin antar Perusahaan A & B (id konsisten) ═══ */
// Jaga daftar OLT identik di kedua DB supaya onu_data (shared) tak tabrakan.
// Idempotent & ringan; OLT jarang berubah → cukup tiap jam.
Schedule::command('app:mirror-olt-devices')->hourly()->name('mirror-olt-devices')->withoutOverlapping();

/* ═══ Bersihkan ghost session radacct (user online dobel/basi) tiap 5 menit ═══ */
// Tutup DUPLIKAT per-username + sesi BASI (Accounting-Stop hilang): baris terbuka yang
// interim-update-nya > 15 menit. Interim NAS = 300s, jadi 15 mnt = sudah lewat 2-3 interim
// → sesi pasti sudah putus. Cocok dgn RadiusService::SESSION_STALE_MINUTES (filter baca live).
Schedule::command('radius:close-ghosts --stale=15')
    ->everyFiveMinutes()
    ->name('radius-close-ghosts')
    ->withoutOverlapping();

/* ═══ Pantau PPPoE offline → push ke NOC Online (auto-diagnosa) ═══ */
Schedule::command('noc:watch-pppoe')
    ->everyMinute()
    ->name('noc-watch-pppoe')
    ->when(fn() => setting('noc_push_enabled', '0') === '1')
    ->withoutOverlapping();

/* ═══ Proses pelanggan inactive terjadwal ═══ */
$inactiveTime = $schedTime('sched_inactive_time', '00:05');
Schedule::command('customers:process-scheduled-inactive')
    ->dailyAt($inactiveTime)
    ->name('process-scheduled-inactive')
    ->when(fn() => (bool) setting('sched_inactive_enabled', '1'))
    ->withoutOverlapping();

/* ═══ Riwayat redaman ONU pelanggan ═══
   Rekam tgl 1,5,10,15,20,25 jam 08:00 (setelah sinkron penuh ONU 03:00) & hapus
   rekaman > 1 bulan. Upsert idempoten — aman walau scheduler terpanggil dua kali. */
Schedule::command('customers:record-rx-history')
    ->cron('0 8 1,5,10,15,20,25 * *')
    ->name('record-customer-rx-history')
    ->withoutOverlapping();

/* ═══ Proses pelanggan off sementara → isolir ═══ */
$tempOffTime = $schedTime('sched_temp_off_time', '00:10');
Schedule::command('customers:process-scheduled-temp-off')
    ->dailyAt($tempOffTime)
    ->name('process-scheduled-temp-off')
    ->when(fn() => (bool) setting('sched_temp_off_enabled', '1'))
    ->withoutOverlapping();

/* ═══ Absensi: pengingat check-in & alert terlambat (tiap 15 menit) ═══ */
Schedule::command('absensi:reminder')
    ->everyFifteenMinutes()
    ->name('absensi-reminder')
    ->withoutOverlapping();

/* ═══ HR: pengingat kontrak kerja (H-30/14/7/1) & dokumen kedaluwarsa (harian 07:00) ═══
   Sekali per ambang (reminded_at) — aman walau scheduler terpanggil dua kali. */
Schedule::command('hr:contract-reminders')
    ->dailyAt('07:00')
    ->name('hr-contract-reminders')
    ->withoutOverlapping();

/* ═══ Finance: catat Biaya Rutin yang jatuh tempo (harian) ═══
   Idempoten per bulan (last_generated_period) — aman walau terpanggil dua kali. */
Schedule::command('finance:recurring')
    ->dailyAt('00:30')
    ->name('finance-recurring')
    ->withoutOverlapping();

/* ═══ Kemitraan: pengingat setoran mitra (mode Setoran ke ISP) — harian 09:00 WIB ═══
   H-3 sebelum jatuh tempo & hari H/lewat jatuh tempo selama masih ada sisa.
   Maks. sekali per hari per reseller/periode (cache key) — aman walau terpanggil dua kali. */
Schedule::command('reseller:setoran-reminder')
    ->dailyAt('09:00')
    ->timezone('Asia/Jakarta')
    ->name('reseller-setoran-reminder')
    ->withoutOverlapping();

/* ═══ Kemitraan: polling bot Telegram reseller (getUpdates) — tiap menit ═══
   Proses /start <kode> (tautkan pelanggan/teknisi) & /stop. Offset last_update_id disimpan
   per reseller — aman walau terpanggil dua kali. Dilewati bila migrasi Telegram belum ada. */
Schedule::command('reseller:telegram-poll')
    ->everyMinute()
    ->name('reseller-telegram-poll')
    ->withoutOverlapping(5);

/* ═══ Notifikasi Grup: ringkasan harian pembayaran (ISP-only) & isolir — 20:00 WIB ═══
   Dedupe per tanggal di GroupNotifier — aman walau terpanggil dua kali. */
Schedule::command('notif:daily-summary')
    ->dailyAt('20:00')
    ->timezone('Asia/Jakarta')
    ->name('notif-daily-summary')
    ->withoutOverlapping();

/* ═══ Notifikasi Grup: deteksi PPPoE offline massal per OLT/ODP → network.alert ═══
   Hanya jalan bila ada saluran aktif yang berlangganan network.alert. Cooldown 2 jam per kelompok. */
Schedule::command('notif:network-watch')
    ->everyTwoMinutes()
    ->name('notif-network-watch')
    ->when(fn() => \App\Console\Commands\NotifNetworkWatch::hasSubscribers())
    ->withoutOverlapping();

/* ═══ Notifikasi Grup: tiket melewati SLA (ticket.overdue) + pangkas log > 90 hari ═══
   Tiap jam; maks. sekali per tiket per saluran per hari (dedupe di GroupNotifier). */
Schedule::command('notif:ticket-overdue')
    ->hourlyAt(7)
    ->timezone('Asia/Jakarta')
    ->name('notif-ticket-overdue')
    ->withoutOverlapping();

Schedule::command('survey:nps')->monthlyOn(5, '10:00')->timezone('Asia/Jakarta')->name('survey-nps')->withoutOverlapping();

/* SALDO: auto-bayar invoice dari saldo + sinkron top up online pending — harian 07:00 */

Schedule::command('wallet:autopay')->dailyAt('07:00')->timezone('Asia/Jakarta')->name('wallet-autopay')->withoutOverlapping();
/* PROMO: reward referral tertunda + potong kredit promo ke invoice belum lunas — harian 07:30 */
Schedule::command('promo:process')->dailyAt('07:30')->timezone('Asia/Jakarta')->name('promo-process')->withoutOverlapping();
/* SPEED BOOST: kembalikan kecepatan ke paket untuk boost yang sudah habis — tiap menit */
Schedule::command('boost:expire')->everyMinute()->name('boost-expire')->withoutOverlapping(10);
/* UPGRADE: mulai cuti berlangganan terjadwal & aktifkan kembali yang masa cutinya selesai — harian 00:20 */
Schedule::command('subscription:resume-holds')->dailyAt('00:20')->timezone('Asia/Jakarta')->name('subscription-resume-holds')->withoutOverlapping();
/* LAPORAN OWNER OTOMATIS: cek harian pada jam owner_report_send_time — buat & kirim laporan mingguan (hari weekly_day)
   / bulanan (tanggal monthly_day) per perusahaan bila periode itu belum ada. Master owner_report_enabled (default 0). */
Schedule::command('report:owner --send')
    ->dailyAt($schedTime('owner_report_send_time', '07:00'))
    ->timezone('Asia/Jakarta')
    ->name('owner-report')
    ->when(fn () => (string) setting('owner_report_enabled', '0') === '1')
    ->withoutOverlapping();
/* BAYAR OTOMATIS: pengingat saldo kurang H-N sebelum jatuh tempo (wallet_autopay_reminder_days, default "3,1")
   pada jam wallet_autopay_reminder_time (default 09:00). Master wallet_autopay_reminder_enabled (default 1). */
Schedule::command('wallet:autopay-reminder')
    ->dailyAt($schedTime('wallet_autopay_reminder_time', '09:00'))
    ->timezone('Asia/Jakarta')
    ->name('wallet-autopay-reminder')
    ->when(fn () => (string) setting('wallet_autopay_reminder_enabled', '1') === '1' && (bool) setting('wallet_enabled', '1'))
    ->withoutOverlapping();
/* KUALITAS KONEKSI: deteksi pelanggan flapping / offline lama dari RADIUS accounting → quality_alerts +
   notifikasi staf (opsional tiket otomatis & notifikasi pelanggan) — tiap 15 menit. Master quality_enabled (default 1). */
Schedule::command('quality:scan')
    ->everyFifteenMinutes()
    ->name('quality-scan')
    ->when(fn () => (string) setting('quality_enabled', '1') === '1')
    ->withoutOverlapping(10);
/* RETENSI: hitung ulang skor Pelanggan Berisiko (snapshot churn_scores) per perusahaan — harian 02:30.
   Master churn_enabled (default 1). */
Schedule::command('churn:score')
    ->dailyAt('02:30')
    ->timezone('Asia/Jakarta')
    ->name('churn-score')
    ->when(fn () => (string) setting('churn_enabled', '1') === '1')
    ->withoutOverlapping(60);
/* STOK MENIPIS: peringatan barang stok <= minimum ke staf gudang + WA ringkasan (maks. sekali per barang per hari) —
   harian 08:00. Master inventory_lowstock_enabled (default 1). */
Schedule::command('inventory:low-stock')
    ->dailyAt('08:00')
    ->timezone('Asia/Jakarta')
    ->name('inventory-low-stock')
    ->when(fn () => (string) setting('inventory_lowstock_enabled', '1') === '1')
    ->withoutOverlapping();
/* PAKET PRABAYAR: isolir pelanggan prabayar yang masa aktifnya habis + pengingat H-1 — tiap 5 menit.
   Master prepaid_enabled (default 0; command juga berhenti sendiri bila mati). */
Schedule::command('prepaid:expire')->everyFiveMinutes()->name('prepaid-expire')
    ->when(fn () => (string) setting('prepaid_enabled', '0') === '1')
    ->withoutOverlapping(10);
/* KESEHATAN INTEGRASI: cek payment gateway/WA/RADIUS/MikroTik/OLT/GenieACS → riwayat + notifikasi staf saat
   status berubah — harian jam health_daily_time (default 06:00). Master health_enabled (default 0). */
Schedule::command('integration:health')
    ->dailyAt($schedTime('health_daily_time', '06:00'))
    ->timezone('Asia/Jakarta')
    ->name('integration-health')
    ->when(fn () => (string) setting('health_enabled', '0') === '1')
    ->withoutOverlapping(30);
/* KAPASITAS JARINGAN: notifikasi staf saat ODP/ODC naik level (hampir penuh/penuh) — harian 07:30.
   Master capacity_enabled + capacity_notify_enabled (default 0). */
Schedule::command('capacity:check')
    ->dailyAt('07:30')
    ->timezone('Asia/Jakarta')
    ->name('capacity-check')
    ->when(fn () => (string) setting('capacity_enabled', '0') === '1' && (string) setting('capacity_notify_enabled', '0') === '1')
    ->withoutOverlapping();
/* POIN LOYALITAS: poin hangus + poin masa berlangganan + poin referal berhasil (idempoten) — tiap jam menit 17.
   Master loyalty_enabled (default 0; command juga berhenti sendiri bila mati). */
Schedule::command('loyalty:process')->hourlyAt(17)->name('loyalty-process')
    ->when(fn () => (string) setting('loyalty_enabled', '0') === '1')
    ->withoutOverlapping(30);
/* FUP & NIGHT BOOST: sampel pemakaian RADIUS + terapkan/lepas throttle & kecepatan malam — tiap 5 menit.
   Tanpa gate saklar: saat fup_enabled (default 0) mati, command hanya mengembalikan kecepatan yang masih terpasang. */
Schedule::command('fup:run')->everyFiveMinutes()->name('fup-run')->withoutOverlapping(15);
/* AUDIT & ANTI-KECURANGAN: pindai temuan (diskon, pembatalan, tunai, setoran, invoice hilang, paket, referensi ganda)
   semua perusahaan, idempoten — tiap jam menit 23; ringkasan WA owner sekali sehari setelah audit_wa_digest_time.
   Master audit_enabled (default 0; command juga berhenti sendiri bila mati). */
Schedule::command('audit:scan')->hourlyAt(23)->name('audit-scan')
    ->when(fn () => (string) setting('audit_enabled', '0') === '1')
    ->withoutOverlapping(50);
/* BAGI HASIL INVESTOR: laporan bagi hasil (draft) bulan lalu untuk semua kontrak aktif — tanggal 1 jam 06:30,
   semua perusahaan, idempoten. Master investor_enabled (default 0; command juga berhenti sendiri bila mati). */
Schedule::command('investor:statement')->monthlyOn(1, '06:30')->timezone('Asia/Jakarta')->name('investor-statement')
    ->when(fn () => (string) setting('investor_enabled', '0') === '1')
    ->withoutOverlapping(60);
/* PERAWATAN BERKALA ASET: buat tugas H-N sebelum jatuh tempo, tandai terlambat + notifikasi teknisi/admin — harian 06:45,
   semua perusahaan, idempoten. Master maintenance_enabled (default 0; command juga berhenti sendiri bila mati). */
Schedule::command('maintenance:generate')->dailyAt('06:45')->timezone('Asia/Jakarta')->name('maintenance-generate')
    ->when(fn () => (string) setting('maintenance_enabled', '0') === '1')
    ->withoutOverlapping(30);
/* BOOKING JADWAL PEMASANGAN: pengingat WA H-1 ke calon pelanggan (mulai jam booking_remind_hour, sekali per booking+slot) —
   tiap jam menit 7. Master booking_enabled (default 0; command juga berhenti sendiri bila mati). */
Schedule::command('booking:remind')->hourlyAt(7)->name('booking-remind')
    ->when(fn () => (string) setting('booking_enabled', '0') === '1')
    ->withoutOverlapping(30);
/* PERSETUJUAN BERJENJANG: permintaan pending > approval_expire_hours (default 72) → kedaluwarsa + kabari pembuat —
   tiap jam menit 41, semua perusahaan, idempoten. Tanpa gate saklar (permintaan lama tetap dibersihkan; tabel kosong = no-op). */
Schedule::command('approval:expire')->hourlyAt(41)->name('approval-expire')->withoutOverlapping(30);
/* SEWA TIANG & IZIN JARINGAN: pengingat sewa tiang jatuh tempo / izin habis (H-poles_remind_days + saat lewat) — notifikasi staf
   + WA opsional poles_wa_numbers, harian 07:10, semua perusahaan, idempoten per tanggal. Master poles_enabled (default 0). */
Schedule::command('poles:remind')->dailyAt('07:10')->timezone('Asia/Jakarta')->name('poles-remind')
    ->when(fn () => (string) setting('poles_enabled', '0') === '1')
    ->withoutOverlapping(30);
/* MONITORING TRAFIK UPLINK: baca counter interface uplink (RouterOS API, hanya baca) → sampel bps + peringatan ambang —
   tiap menit; tiap router ≤ traffic_router_timeout (5 dtk), satu putaran ≤ traffic_run_budget (45 dtk). Master traffic_enabled
   (default 0). Rollup per jam + retensi (sampel traffic_raw_days, rollup traffic_hourly_days) tiap jam menit 3, tanpa gate (tabel kosong = no-op). */
Schedule::command('traffic:collect')->everyMinute()->name('traffic-collect')
    ->when(fn () => (string) setting('traffic_enabled', '0') === '1')
    ->withoutOverlapping(5);
Schedule::command('traffic:rollup')->hourlyAt(3)->name('traffic-rollup')->withoutOverlapping(50);
/* SLA TIKET & ESKALASI: hitung SLA tiket aktif yang belum punya baris, perbarui pelanggaran, eskalasi L1/L2/L3 (sekali per level) —
   tiap 5 menit, semua perusahaan, idempoten. Master sla_enabled (default 0; command juga berhenti sendiri bila mati). */
Schedule::command('sla:check')->everyFiveMinutes()->name('sla-check')
    ->when(fn () => (string) setting('sla_enabled', '0') === '1')
    ->withoutOverlapping(10);
/* BACKUP OTOMATIS & OFFSITE: tiap 5 menit cek apakah slot jadwal (backup_auto_frequency/time/weekday) jatuh tempo → dump DB
   semua perusahaan (gzip/enkripsi) + offsite S3/SFTP + retensi + notifikasi gagal. Berjalan di latar belakang (dump bisa
   lama, jangan tahan schedule:run). Retensi harian 03:40. Master backup_auto_enabled (default 0). */
Schedule::command('backup:run')->everyFiveMinutes()->name('backup-auto-run')
    ->when(fn () => (string) setting('backup_auto_enabled', '0') === '1')
    ->withoutOverlapping(360)->runInBackground();
Schedule::command('backup:prune')->dailyAt('03:40')->timezone('Asia/Jakarta')->name('backup-auto-prune')
    ->when(fn () => (string) setting('backup_auto_enabled', '0') === '1')
    ->withoutOverlapping(60);
/* KEAMANAN LOGIN: hapus riwayat login > security_login_retention_days (default 180) + perangkat tepercaya 2FA kedaluwarsa —
   harian 03:25 (tabel di koneksi mysql). Tanpa gate saklar: tabel kosong / belum ada = no-op. */
Schedule::command('security:prune-logins')->dailyAt('03:25')->timezone('Asia/Jakarta')->name('security-prune-logins')
    ->withoutOverlapping(30);
/* WEBHOOK & API KEY MITRA: kirim antrian webhook mitra yang jatuh tempo (HMAC, retry backoff) — tiap menit, semua perusahaan,
   satu putaran ≤ 45 detik, di latar belakang. Master partner_api_enabled (default 0; command juga berhenti sendiri bila mati).
   Pangkas log permintaan API & log pengiriman lama harian 03:50, tanpa gate (tabel kosong = no-op). */
Schedule::command('partner:webhooks-dispatch --budget=45')->everyMinute()->name('partner-webhooks-dispatch')
    ->when(fn () => (string) setting('partner_api_enabled', '0') === '1')
    ->withoutOverlapping(5)->runInBackground();
Schedule::command('partner:api-prune')->dailyAt('03:50')->timezone('Asia/Jakarta')->name('partner-api-prune')
    ->withoutOverlapping(30);
/* ASET TETAP & PENYUSUTAN: bukukan penyusutan bulan lalu (menyusul bulan terlewat) + jurnal Akuntansi opsional —
   tanggal 1 jam 05:30, semua perusahaan, idempoten per aset per bulan. Master fixed_assets_enabled (default 0;
   command juga berhenti sendiri bila mati). */
Schedule::command('assets:depreciate')->monthlyOn(1, '05:30')->timezone('Asia/Jakarta')->name('assets-depreciate')
    ->when(fn () => (string) setting('fixed_assets_enabled', '0') === '1')
    ->withoutOverlapping(60);
/* PENARIKAN PERANGKAT: pengingat WA ke pelanggan berhenti yang perangkatnya belum kembali (≥ N hari, jeda & maksimum dari
   pengaturan) — harian 10:00, semua perusahaan. Master device_retrieval_enabled + device_retrieval_wa_reminder (default 0). */
Schedule::command('device-retrieval:remind')->dailyAt('10:00')->timezone('Asia/Jakarta')->name('device-retrieval-remind')
    ->when(fn () => (string) setting('device_retrieval_enabled', '0') === '1' && (string) setting('device_retrieval_wa_reminder', '0') === '1')
    ->withoutOverlapping(30);
/* MULTI CABANG — OPERASIONAL: tiket melewati SLA → grup/nomor WA cabang (branch_notify_targets) — tiap jam menit 20,
   semua perusahaan, sekali per tiket per tujuan per hari. Master branch_enabled + branch_notify_enabled (default 0). */
Schedule::command('branch:notify-overdue')->hourlyAt(20)->name('branch-notify-overdue')
    ->when(fn () => (string) setting('branch_enabled', '0') === '1' && (string) setting('branch_notify_enabled', '0') === '1')
    ->withoutOverlapping(30);
/* MODUL PERANGKAT IoT (core): iot:poll tiap menit (akun ber-driver polling, ±20 dtk per akun, backoff akun error, di latar
   belakang), iot:offline-check tiap menit (tak terlihat > iot_offline_minutes → offline), iot:rollup tiap jam menit 7
   (rollup per jam + retensi). Semua perusahaan. Master iot_enabled (default 0). */
Schedule::command('iot:poll')->everyMinute()->name('iot-poll')
    ->when(fn () => (string) setting('iot_enabled', '0') === '1')
    ->withoutOverlapping(5)->runInBackground();
Schedule::command('iot:offline-check')->everyMinute()->name('iot-offline-check')
    ->when(fn () => (string) setting('iot_enabled', '0') === '1')
    ->withoutOverlapping(5);
Schedule::command('iot:rollup')->hourlyAt(7)->name('iot-rollup')
    ->when(fn () => (string) setting('iot_enabled', '0') === '1')
    ->withoutOverlapping(50);
/* MODUL PERANGKAT IoT — MQTT: dengarkan broker akun MQTT aktif (Tasmota/ESPHome/JSON) ±55 dtk tiap menit, semua
   perusahaan, di latar belakang (tanpa akun MQTT = langsung selesai). Master iot_enabled (default 0). */
Schedule::command('iot:mqtt-listen --seconds=55')->everyMinute()->name('iot-mqtt-listen')
    ->when(fn () => (string) setting('iot_enabled', '0') === '1')
    ->withoutOverlapping(3)->runInBackground();
/* MODUL PERANGKAT IoT — ENERGI: kWh & biaya listrik harian per perangkat (kemarin + kemarin lusa, idempoten) lalu posting
   bulan tersentuh ke Laba per POP bila iot_energy_post_profit = 1 — harian 00:20, semua perusahaan. Master iot_enabled. */
Schedule::command('iot:energy-daily')->dailyAt('00:20')->timezone('Asia/Jakarta')->name('iot-energy-daily')
    ->when(fn () => (string) setting('iot_enabled', '0') === '1')
    ->withoutOverlapping(60);
/* MODUL PERANGKAT IoT — ATURAN & PERINGATAN: evaluasi aturan berdurasi / offline / jendela jadwal (pelengkap listener
   ingest) — tiap menit, semua perusahaan. Master iot_enabled + iot_rules_enabled (command juga berhenti sendiri bila mati). */
Schedule::command('iot:rules-check')->everyMinute()->name('iot-rules-check')
    ->when(fn () => (string) setting('iot_enabled', '0') === '1' && (string) setting('iot_rules_enabled', '1') === '1')
    ->withoutOverlapping(5);
/* MODE AMAN BROADCAST WA: kirim antrian broadcast massal (jeda acak, gate balasan per batch, kuota harian) —
   tiap menit, satu putaran < 50 detik. Didaftarkan PALING AKHIR agar jeda (sleep) di dalamnya tidak
   menunda jadwal lain pada menit yang sama. */
Schedule::command('wa:broadcast-run')->everyMinute()->name('wa-broadcast-run')->withoutOverlapping(5);
