<?php

namespace App\Support\Features\Upgrade;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\StaffNotification;
use App\Models\SubscriptionHold;
use App\Services\InvoiceService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Cuti berlangganan (vacation hold): berhenti sementara 1–N bulan tanpa tagihan.
 *
 * Memakai mekanisme EXISTING "Off Sementara":
 *  - mulai cuti  → customers.status = off_sementara (+ temp_off_scheduled_at = hari mulai).
 *                  InvoiceService::markOverdue (enforceTempOff) & customers:process-scheduled-temp-off
 *                  mengisolir di MikroTik/RADIUS; bulkGenerate hanya menagih status=active → tanpa tagihan.
 *  - selesai cuti → status kembali active; bila tak ada tunggakan jatuh tempo, isolir dibuka
 *                  (InvoiceService::applyMikrotikUnisolate — PPPoE/static/RADIUS).
 * Command subscription:resume-holds (harian) memulai cuti terjadwal & mengaktifkan kembali yang selesai.
 */
final class SubscriptionHolds
{
    public static function maxMonths(): int
    {
        return max(1, (int) PackageChange::setting('upgrade_hold_max_months'));
    }

    public static function submit(Customer $c, int $months, string $startDate, string $source = 'portal', ?string $reason = null, ?int $userId = null): SubscriptionHold
    {
        $selfService = in_array($source, ['portal', 'api'], true);
        if ($selfService && !PackageChange::enabled('upgrade_hold_enabled')) {
            throw new \RuntimeException('Pengajuan cuti berlangganan sedang tidak tersedia. Hubungi CS kami.');
        }
        if ($c->status !== 'active') {
            throw new \RuntimeException('Cuti berlangganan hanya untuk pelanggan berstatus aktif.');
        }
        if ($months < 1 || $months > self::maxMonths()) {
            throw new \RuntimeException('Lama cuti 1–' . self::maxMonths() . ' bulan.');
        }
        $start = Carbon::parse($startDate)->startOfDay();
        if ($start->lt(today())) throw new \RuntimeException('Tanggal mulai tidak boleh sebelum hari ini.');
        if ($start->gt(today()->addDays(60))) throw new \RuntimeException('Tanggal mulai maksimal 60 hari dari sekarang.');

        if (SubscriptionHold::where('customer_id', $c->id)->whereIn('status', ['pending', 'scheduled', 'active'])->exists()) {
            throw new \RuntimeException('Masih ada pengajuan/cuti yang berjalan.');
        }
        if ($selfService && self::hasOverdue($c)) {
            throw new \RuntimeException('Lunasi tagihan yang sudah jatuh tempo sebelum mengajukan cuti.');
        }

        $hold = SubscriptionHold::create([
            'customer_id' => $c->id,
            'reseller_id' => $c->reseller_id ?: null,
            'months'      => $months,
            'start_date'  => $start->toDateString(),
            'end_date'    => $start->copy()->addMonthsNoOverflow($months)->toDateString(),
            'status'      => 'pending',
            'source'      => $source,
            'reason'      => $reason ? mb_substr($reason, 0, 1000) : null,
        ]);

        if (!$selfService) {
            return self::approve($hold, $userId, null);
        }

        self::notifyApprovers($hold);
        return $hold;
    }

    public static function approve(SubscriptionHold $h, ?int $userId, ?string $note): SubscriptionHold
    {
        if ($h->status !== 'pending') throw new \RuntimeException('Pengajuan sudah diproses.');
        // Tanggal mulai yang sudah lewat saat disetujui → mulai hari ini, durasi tetap.
        if ($h->start_date->lt(today())) {
            $h->start_date = today();
            $h->end_date   = today()->addMonthsNoOverflow($h->months);
        }
        $h->fill(['status' => 'scheduled', 'admin_note' => $note, 'processed_by' => $userId, 'processed_at' => now()]);
        $h->appendLog('Disetujui.');
        $h->save();

        if ($h->start_date->lte(today())) self::start($h);

        $h->refresh();
        PackageChange::notifyCustomer($h->customer, 'Cuti Berlangganan Disetujui',
            'Layanan dihentikan sementara mulai ' . $h->start_date->isoFormat('D MMM YYYY')
            . ' dan aktif kembali otomatis ' . $h->end_date->isoFormat('D MMM YYYY') . '. Tidak ada tagihan selama cuti.',
            'hold_approved', (int) $h->id);
        return $h;
    }

    public static function reject(SubscriptionHold $h, ?int $userId, ?string $note): void
    {
        if ($h->status !== 'pending') throw new \RuntimeException('Pengajuan sudah diproses.');
        $h->update(['status' => 'rejected', 'admin_note' => $note, 'processed_by' => $userId, 'processed_at' => now()]);
        PackageChange::notifyCustomer($h->customer, 'Pengajuan Cuti Ditolak',
            'Pengajuan cuti berlangganan Anda ditolak.' . ($note ? " Catatan: {$note}" : ''),
            'hold_rejected', (int) $h->id);
    }

    /** Batalkan: pending/terjadwal → cancelled; sedang cuti → aktifkan kembali sekarang. */
    public static function cancel(SubscriptionHold $h, ?int $userId = null): void
    {
        if (in_array($h->status, ['pending', 'scheduled'], true)) {
            $h->appendLog('Dibatalkan.');
            $h->fill(['status' => 'cancelled', 'processed_by' => $userId ?? $h->processed_by])->save();
            return;
        }
        if ($h->status === 'active') {
            self::resume($h, 'Diakhiri lebih awal.');
            return;
        }
        throw new \RuntimeException('Cuti sudah selesai.');
    }

    /** Mulai cuti: pelanggan → off_sementara (enforcement isolir oleh mekanisme existing). */
    public static function start(SubscriptionHold $h): void
    {
        $c = Customer::find($h->customer_id);
        if (!$c) { $h->fill(['status' => 'cancelled'])->save(); return; }
        if ($c->status !== 'active') {
            $h->appendLog("Batal mulai: status pelanggan {$c->status}.");
            $h->fill(['status' => 'cancelled'])->save();
            return;
        }
        $h->prev_status = $c->status;
        $c->update(['status' => 'off_sementara', 'temp_off_scheduled_at' => today()]);
        $h->appendLog('Cuti dimulai (status off sementara, isolir oleh sistem).');
        $h->fill(['status' => 'active', 'started_at' => now()])->save();
    }

    /** Akhiri cuti: status active, buka isolir bila tak ada tunggakan jatuh tempo. */
    public static function resume(SubscriptionHold $h, string $why = 'Masa cuti selesai.'): string
    {
        $c = Customer::with(['package', 'mikrotikDevice'])->find($h->customer_id);
        $msg = 'Pelanggan tidak ditemukan.';
        if ($c) {
            if ($c->status === 'off_sementara') {
                $overdue = self::hasOverdue($c);
                $wasIsolir = $c->service_status === 'isolir';
                $c->update([
                    'status'                => 'active',
                    'service_status'        => ($overdue && $wasIsolir) ? 'isolir' : 'aktif',
                    'temp_off_scheduled_at' => null,
                ]);
                if ($wasIsolir && !$overdue) {
                    try {
                        $svc = app(InvoiceService::class);
                        (fn () => $this->applyMikrotikUnisolate($c))->call($svc);
                        $msg = 'Layanan aktif kembali (isolir dibuka).';
                    } catch (\Throwable $e) {
                        Log::warning('SubscriptionHolds unisolate gagal cust=' . $c->id . ': ' . $e->getMessage());
                        $msg = 'Status aktif; buka isolir gagal: ' . $e->getMessage();
                    }
                } else {
                    $msg = $overdue ? 'Status aktif, tetap isolir (ada tunggakan jatuh tempo).' : 'Status aktif.';
                }
            } else {
                $msg = "Status pelanggan {$c->status} (bukan off sementara) — tidak diubah.";
            }
        }
        $h->appendLog("{$why} {$msg}");
        $h->fill(['status' => 'completed', 'resumed_at' => now()])->save();
        if ($c) {
            PackageChange::notifyCustomer($c, 'Layanan Aktif Kembali', 'Masa cuti berlangganan Anda telah selesai. ' . $msg, 'hold_ended', (int) $h->id);
        }
        return $msg;
    }

    /**
     * Proses harian: mulai cuti terjadwal yang tanggalnya tiba & aktifkan kembali yang selesai.
     * Return ['started' => n, 'resumed' => n, 'lines' => [...]].
     */
    public static function processDue(bool $dryRun = false): array
    {
        $out = ['started' => 0, 'resumed' => 0, 'lines' => []];

        foreach (SubscriptionHold::where('status', 'scheduled')->whereDate('start_date', '<=', today())->get() as $h) {
            $out['lines'][] = "MULAI   #{$h->id} cust={$h->customer_id} {$h->start_date->toDateString()} s/d {$h->end_date->toDateString()}";
            if (!$dryRun) { try { self::start($h); } catch (\Throwable $e) { $out['lines'][] = '  gagal: ' . $e->getMessage(); } }
            $out['started']++;
        }
        foreach (SubscriptionHold::where('status', 'active')->whereDate('end_date', '<=', today())->get() as $h) {
            $out['lines'][] = "AKTIF   #{$h->id} cust={$h->customer_id} (selesai {$h->end_date->toDateString()})";
            if (!$dryRun) { try { $out['lines'][] = '  ' . self::resume($h); } catch (\Throwable $e) { $out['lines'][] = '  gagal: ' . $e->getMessage(); } }
            $out['resumed']++;
        }
        return $out;
    }

    public static function hasOverdue(Customer $c): bool
    {
        return Invoice::where('customer_id', $c->id)
            ->whereIn('status', ['unpaid', 'overdue'])
            ->where(function ($q) {
                $q->where(fn ($qq) => $qq->whereNotNull('due_at')->where('due_at', '<', now()))
                  ->orWhere(fn ($qq) => $qq->whereNull('due_at')->where('due_date', '<', today()));
            })
            ->where(fn ($q) => $q->whereNull('pending_due_date')->orWhere('pending_due_date', '<', today()))
            ->exists();
    }

    public static function notifyApprovers(SubscriptionHold $h): void
    {
        $h->loadMissing(['customer', 'reseller']);
        $title = 'Pengajuan Cuti Berlangganan';
        $body  = ($h->customer?->name ?? 'Pelanggan') . " mengajukan cuti {$h->months} bulan mulai " . $h->start_date->isoFormat('D MMM YYYY') . '.';
        try {
            if ($h->reseller_id) {
                if ($uid = $h->reseller?->user_id) {
                    StaffNotification::create(['user_id' => $uid, 'reseller_id' => $h->reseller_id, 'type' => 'subscription_hold',
                        'title' => $title, 'body' => $body, 'url' => route('reseller.package-changes.index', ['tab' => 'cuti'])]);
                }
            } else {
                foreach (\App\Models\User::whereHas('roles', fn ($q) => $q->where('name', 'Administrator'))->pluck('id') as $uid) {
                    StaffNotification::create(['user_id' => $uid, 'type' => 'subscription_hold',
                        'title' => $title, 'body' => $body, 'url' => route('package-changes.index', ['tab' => 'cuti'])]);
                }
            }
        } catch (\Throwable) {}
        try {
            \App\Services\GroupNotifier::notify('subscription.request', [
                'subject'     => $h,
                'reseller_id' => $h->reseller_id ? (int) $h->reseller_id : null,
                'vars'        => [
                    'jenis'        => 'Cuti Berlangganan',
                    'pelanggan'    => (string) ($h->customer?->name ?? '-'),
                    'id_pelanggan' => (string) ($h->customer?->customer_id ?? '-'),
                    'detail'       => "{$h->months} bulan, " . $h->start_date->isoFormat('D MMM YYYY') . ' – ' . $h->end_date->isoFormat('D MMM YYYY'),
                    'mitra'        => (string) ($h->reseller?->name ?? '-'),
                    'nama_isp'     => (string) setting('company_name', config('app.name')),
                    'waktu'        => now()->format('d/m/Y H:i'),
                    'link'         => $h->reseller_id ? route('reseller.package-changes.index', ['tab' => 'cuti']) : route('package-changes.index', ['tab' => 'cuti']),
                ],
            ]);
        } catch (\Throwable) {}
    }
}
