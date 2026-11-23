<?php

namespace App\Support\Features\Upgrade;

use App\Http\Controllers\CustomerController;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Package;
use App\Models\PackageChangeRequest;
use App\Models\Setting;
use App\Models\StaffNotification;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Fitur UPGRADE — Ubah Paket Mandiri (upgrade/downgrade) dengan prorata.
 *
 * Alur: pelanggan (portal web / APK) pilih paket → submit() menghitung prorata & menyimpan
 * pengajuan → admin ISP (pelanggan ISP) atau mitra (pelanggan reseller) menyetujui → apply():
 *   1. update customers.package_id (CustomerObserver menyinkron RADIUS + kick sesi),
 *   2. ubah profile PPPoE / Simple Queue MikroTik lewat logika EXISTING CustomerController
 *      (syncPppoeCredentialChange / mikrotikSyncSimpleQueue) — dipanggil tanpa mengubah controller,
 *   3. upgrade → invoice selisih prorata (invoice manual "lainnya");
 *      downgrade → kredit saldo (fitur SALDO, Wallet::credit) atau fallback diskon invoice bulan depan.
 */
final class PackageChange
{
    /** key => [default, label] */
    public const SETTINGS = [
        'upgrade_portal_enabled'          => ['1', 'Pelanggan boleh mengajukan ubah paket dari portal/aplikasi'],
        'upgrade_auto_approve_upgrade'    => ['0', 'Upgrade pelanggan ISP disetujui otomatis'],
        'upgrade_auto_approve_downgrade'  => ['0', 'Downgrade pelanggan ISP disetujui otomatis'],
        'upgrade_allow_downgrade'         => ['1', 'Izinkan pelanggan mengajukan downgrade'],
        'upgrade_invoice_due_days'        => ['3', 'Jatuh tempo invoice selisih upgrade (hari)'],
        'upgrade_min_prorata'             => ['1000', 'Nominal prorata minimum (di bawah ini diabaikan)'],
        'upgrade_downgrade_credit'        => ['1', 'Downgrade memberi kredit selisih prorata'],
        'upgrade_hold_enabled'            => ['1', 'Pelanggan boleh mengajukan cuti berlangganan'],
        'upgrade_hold_max_months'         => ['3', 'Lama cuti maksimum (bulan)'],
    ];

    public static function setting(string $key): string
    {
        return (string) setting($key, self::SETTINGS[$key][0] ?? '');
    }

    public static function enabled(string $key): bool
    {
        return self::setting($key) === '1';
    }

    public static function saveSettings(array $input): void
    {
        foreach (self::SETTINGS as $key => [$default, $label]) {
            $isBool = in_array($default, ['0', '1'], true) && !str_contains($key, 'days') && !str_contains($key, 'months');
            $val = $isBool ? (!empty($input[$key]) ? '1' : '0') : (string) max(0, (int) ($input[$key] ?? $default));
            if ($key === 'upgrade_hold_max_months') $val = (string) min(12, max(1, (int) $val));
            Setting::set($key, $val, $label, 'text', 'upgrade');
        }
    }

    public static function tablesReady(): bool
    {
        try { return Schema::hasTable('package_change_requests'); } catch (\Throwable) { return false; }
    }

    // ── Paket yang boleh dipilih ─────────────────────────────────────────

    /**
     * Paket tujuan yang tersedia untuk pelanggan (exclude paket saat ini).
     *  - Pelanggan ISP  : paket admin (reseller_id NULL) aktif & tidak hidden, se-regional
     *                     (atau paket tanpa regional).
     *  - Pelanggan mitra: paket official admin + paket milik mitra + paket yang di-assign
     *                     ke mitra (reseller_packages) — sama dgn ResellerPortalController.
     */
    public static function availablePackages(Customer $c): Collection
    {
        $q = Package::query()->where('is_active', true)->where('is_hidden', false)
            ->where('id', '!=', (int) $c->package_id);

        if ($c->reseller_id) {
            $rid = (int) $c->reseller_id;
            $pivot = [];
            try { $pivot = DB::table('reseller_packages')->where('reseller_id', $rid)->pluck('package_id')->all(); } catch (\Throwable) {}
            $q->where(function ($w) use ($rid, $pivot) {
                $w->where('reseller_id', $rid)
                  ->orWhere(fn ($o) => $o->whereNull('reseller_id')->where('is_official', true));
                if ($pivot) $w->orWhereIn('id', $pivot);
            });
        } else {
            $q->whereNull('reseller_id');
            if ($c->regional_id) {
                $q->where(fn ($w) => $w->whereNull('regional_id')->orWhere('regional_id', $c->regional_id));
            }
        }

        return $q->orderBy('price')->orderBy('name')->get();
    }

    public static function isAllowedPackage(Customer $c, Package $p): bool
    {
        return self::availablePackages($c)->contains('id', $p->id);
    }

    // ── Prorata ──────────────────────────────────────────────────────────

    /**
     * Periode tagihan berjalan: invoice bulanan (period_start ≤ hari ini ≤ period_end) bila ada,
     * selain itu bulan kalender berjalan.
     */
    public static function currentPeriod(Customer $c, ?Carbon $at = null): array
    {
        $at = ($at ?: now())->copy()->startOfDay();
        $inv = Invoice::where('customer_id', $c->id)
            ->where('status', '!=', 'cancelled')
            ->whereNotNull('period_start')->whereNotNull('period_end')
            ->whereDate('period_start', '<=', $at)->whereDate('period_end', '>=', $at)
            ->orderByDesc('period_start')->first();

        if ($inv) {
            return [Carbon::parse($inv->period_start)->startOfDay(), Carbon::parse($inv->period_end)->startOfDay()];
        }
        return [$at->copy()->startOfMonth(), $at->copy()->endOfMonth()->startOfDay()];
    }

    /**
     * Hitung selisih prorata: (harga baru − harga lama) × sisa hari / total hari periode.
     * Hasil positif = tagihan selisih (upgrade), negatif = kredit (downgrade).
     */
    public static function quote(Customer $c, Package $to, ?Carbon $at = null): array
    {
        $at = ($at ?: now())->copy()->startOfDay();
        [$ps, $pe] = self::currentPeriod($c, $at);
        $total     = max(1, (int) $ps->diffInDays($pe) + 1);
        $remaining = max(0, min($total, (int) $at->diffInDays($pe, false) + 1));

        $old  = (float) ($c->package?->price ?? 0);
        $new  = (float) $to->price;
        $diff = round(($new - $old) * $remaining / $total);
        $min  = (float) self::setting('upgrade_min_prorata');

        $direction = $new > $old ? 'upgrade' : ($new < $old ? 'downgrade' : 'same');
        $effective = $diff;
        if (abs($diff) < $min) $effective = 0;
        if ($diff < 0 && !self::enabled('upgrade_downgrade_credit')) $effective = 0;

        return [
            'direction'      => $direction,
            'old_price'      => $old,
            'new_price'      => $new,
            'period_start'   => $ps,
            'period_end'     => $pe,
            'total_days'     => $total,
            'remaining_days' => $remaining,
            'prorata_raw'    => $diff,
            'prorata_amount' => $effective,
        ];
    }

    // ── Pengajuan ────────────────────────────────────────────────────────

    /**
     * Ajukan ubah paket. Lempar \RuntimeException (pesan Indonesia) bila tidak memenuhi syarat.
     * $source: portal | api | admin | reseller. Pengajuan admin/reseller langsung diterapkan.
     */
    public static function submit(Customer $c, Package $to, string $source = 'portal', ?string $note = null, ?int $userId = null): PackageChangeRequest
    {
        $c->loadMissing('package');
        $selfService = in_array($source, ['portal', 'api'], true);

        if ($selfService && !self::enabled('upgrade_portal_enabled')) {
            throw new \RuntimeException('Pengajuan ubah paket mandiri sedang tidak tersedia. Hubungi CS kami.');
        }
        if ($c->status !== 'active') {
            throw new \RuntimeException('Ubah paket hanya untuk pelanggan berstatus aktif.');
        }
        if ((int) $c->package_id === (int) $to->id) {
            throw new \RuntimeException('Paket tujuan sama dengan paket saat ini.');
        }
        if (!self::isAllowedPackage($c, $to)) {
            throw new \RuntimeException('Paket tidak tersedia untuk area/layanan Anda.');
        }
        if (PackageChangeRequest::where('customer_id', $c->id)->where('status', 'pending')->exists()) {
            throw new \RuntimeException('Masih ada pengajuan ubah paket yang menunggu persetujuan.');
        }
        if (class_exists(\App\Models\SubscriptionHold::class)
            && \App\Models\SubscriptionHold::where('customer_id', $c->id)->whereIn('status', ['scheduled', 'active'])->exists()) {
            throw new \RuntimeException('Tidak bisa ubah paket selama cuti berlangganan berjalan/terjadwal.');
        }

        $q = self::quote($c, $to);
        if ($selfService && $q['direction'] === 'downgrade' && !self::enabled('upgrade_allow_downgrade')) {
            throw new \RuntimeException('Downgrade paket mandiri tidak diizinkan. Hubungi CS kami.');
        }

        $req = PackageChangeRequest::create([
            'customer_id'     => $c->id,
            'reseller_id'     => $c->reseller_id ?: null,
            'from_package_id' => $c->package_id,
            'to_package_id'   => $to->id,
            'direction'       => $q['direction'],
            'old_price'       => $q['old_price'],
            'new_price'       => $q['new_price'],
            'period_start'    => $q['period_start']->toDateString(),
            'period_end'      => $q['period_end']->toDateString(),
            'remaining_days'  => $q['remaining_days'],
            'total_days'      => $q['total_days'],
            'prorata_amount'  => $q['prorata_amount'],
            'status'          => 'pending',
            'source'          => $source,
            'customer_note'   => $note ? mb_substr($note, 0, 1000) : null,
        ]);

        $auto = !$selfService
            || (!$c->reseller_id && (
                ($q['direction'] === 'upgrade' && self::enabled('upgrade_auto_approve_upgrade'))
                || ($q['direction'] !== 'upgrade' && self::enabled('upgrade_auto_approve_downgrade'))
            ));

        if ($auto) {
            return self::apply($req, $userId, $selfService ? 'Disetujui otomatis.' : null);
        }

        self::notifyApprovers($req);
        return $req;
    }

    public static function cancelByCustomer(PackageChangeRequest $r): void
    {
        if ($r->status !== 'pending') throw new \RuntimeException('Pengajuan sudah diproses.');
        $r->update(['status' => 'cancelled', 'processed_at' => now()]);
    }

    public static function reject(PackageChangeRequest $r, ?int $userId, ?string $note): void
    {
        if ($r->status !== 'pending') throw new \RuntimeException('Pengajuan sudah diproses.');
        $r->update(['status' => 'rejected', 'admin_note' => $note, 'processed_by' => $userId, 'processed_at' => now()]);
        $r->loadMissing(['customer', 'toPackage']);
        self::notifyCustomer($r->customer, 'Pengajuan Ubah Paket Ditolak',
            'Pengajuan ubah paket ke ' . ($r->toPackage?->name ?? '-') . ' ditolak.' . ($note ? " Catatan: {$note}" : ''),
            'package_change_rejected', (int) $r->id);
    }

    /**
     * Terapkan pengajuan: ganti paket + jaringan + invoice selisih / kredit. Idempoten terhadap
     * status (hanya pending). Prorata dihitung ULANG pada tanggal penerapan.
     */
    public static function apply(PackageChangeRequest $r, ?int $userId = null, ?string $note = null): PackageChangeRequest
    {
        $lock = PackageChangeRequest::whereKey($r->id)->where('status', 'pending')
            ->update(['status' => 'processing', 'processed_by' => $userId, 'processed_at' => now()]);
        if (!$lock) throw new \RuntimeException('Pengajuan sudah diproses.');

        $log = [];
        try {
            $c  = Customer::with(['package', 'mikrotikDevice'])->findOrFail($r->customer_id);
            $to = Package::findOrFail($r->to_package_id);
            $q  = self::quote($c, $to);

            $oldUser = $c->pppoe_username;
            $oldPass = $c->pppoe_password;
            $oldDev  = $c->mikrotik_device_id;
            $oldPkg  = $c->package_id;

            $upd = ['package_id' => $to->id];
            // Pelanggan ISP tanpa regional ikut regional paket (konsisten dgn CustomerController).
            if (!$c->reseller_id && !$c->regional_id && $to->regional_id) $upd['regional_id'] = $to->regional_id;
            $c->update($upd); // CustomerObserver → sinkron RADIUS + kick sesi

            $c->load(['package', 'mikrotikDevice']);
            $net = self::pushNetwork($c, $oldUser, $oldPass, $oldDev, $oldPkg);
            if ($net !== '') $log[] = trim($net);

            $invoiceId = null;
            $creditRef = null;
            $amount    = (float) $q['prorata_amount'];
            $fromName  = $r->fromPackage?->name ?? ($q['old_price'] ? 'paket lama' : '-');
            $range     = $q['period_start']->isoFormat('D MMM') . ' – ' . $q['period_end']->isoFormat('D MMM YYYY');
            $desc      = "{$fromName} → {$to->name} (prorata {$q['remaining_days']}/{$q['total_days']} hari, {$range})";

            if ($amount > 0) {
                $inv = self::createDiffInvoice($c, $amount, 'Selisih upgrade paket ' . $desc, $userId);
                $invoiceId = $inv->id;
                $log[] = "Invoice selisih {$inv->invoice_number} Rp " . number_format($amount, 0, ',', '.') . ' dibuat.';
            } elseif ($amount < 0) {
                [$creditRef, $msg] = self::giveCredit($c, abs($amount), 'Kredit downgrade paket ' . $desc, $r);
                $log[] = $msg;
            } else {
                $log[] = 'Tanpa tagihan/kredit prorata.';
            }

            $r->update([
                'status'         => 'applied',
                'direction'      => $q['direction'],
                'old_price'      => $q['old_price'],
                'new_price'      => $q['new_price'],
                'period_start'   => $q['period_start']->toDateString(),
                'period_end'     => $q['period_end']->toDateString(),
                'remaining_days' => $q['remaining_days'],
                'total_days'     => $q['total_days'],
                'prorata_amount' => $amount,
                'invoice_id'     => $invoiceId,
                'credit_ref'     => $creditRef,
                'admin_note'     => $note ?? $r->admin_note,
                'apply_log'      => implode("\n", $log),
                'processed_by'   => $userId,
                'processed_at'   => now(),
            ]);

            $body = "Paket Anda kini {$to->name}.";
            if ($amount > 0) $body .= ' Tagihan selisih Rp ' . number_format($amount, 0, ',', '.') . ' telah diterbitkan.';
            if ($amount < 0) $body .= ' Kredit selisih Rp ' . number_format(abs($amount), 0, ',', '.') . ' diberikan.';
            self::notifyCustomer($c, 'Ubah Paket Disetujui', $body, 'package_change_approved', (int) $r->id);

            return $r->fresh();
        } catch (\Throwable $e) {
            Log::warning('PackageChange apply gagal req=' . $r->id . ': ' . $e->getMessage());
            $log[] = 'GAGAL: ' . $e->getMessage();
            $r->update(['status' => 'failed', 'apply_log' => implode("\n", $log)]);
            throw new \RuntimeException('Gagal menerapkan ubah paket: ' . $e->getMessage(), 0, $e);
        }
    }

    // ── Jaringan: reuse logika CustomerController (private) tanpa mengubah controller ──

    public static function pushNetwork(Customer $c, ?string $oldUser, ?string $oldPass, $oldDev, $oldPkg): string
    {
        try {
            $ctrl = app(CustomerController::class);
            $isStatic = $c->connection_type === 'static' || (empty($c->pppoe_username) && !empty($c->ip_address));

            if ($isStatic) {
                if (!$c->ip_address || !$c->mikrotikDevice) return '';
                $ok = (fn () => $this->mikrotikSyncSimpleQueue($c, $c->mikrotikDevice))->call($ctrl);
                return $ok ? 'Simple Queue MikroTik disesuaikan dengan paket baru.' : 'Peringatan: gagal sinkron Simple Queue MikroTik.';
            }
            if (!$c->pppoe_username) return '';
            if (!$c->mikrotik_device_id) {
                // Tanpa device MikroTik = mode RADIUS murni: CustomerObserver sudah sync RADIUS + kick.
                return 'Profil RADIUS disinkron (tanpa device MikroTik).';
            }
            return (string) (fn () => $this->syncPppoeCredentialChange($c, $oldUser, $oldPass, $oldDev, $oldPkg))->call($ctrl);
        } catch (\Throwable $e) {
            Log::warning('PackageChange pushNetwork: ' . $e->getMessage());
            return 'Peringatan: sinkron jaringan gagal (' . $e->getMessage() . ').';
        }
    }

    // ── Invoice selisih & kredit ─────────────────────────────────────────

    public static function createDiffInvoice(Customer $c, float $amount, string $description, ?int $userId = null): Invoice
    {
        $due = now()->addDays(max(0, (int) self::setting('upgrade_invoice_due_days')))->toDateString();

        $inv = DB::transaction(function () use ($c, $amount, $description, $userId, $due) {
            $inv = Invoice::create([
                'invoice_number'  => Invoice::generateNumber((bool) $c->reseller_id),
                'public_token'    => bin2hex(random_bytes(16)),
                'customer_id'     => $c->id,
                'package_id'      => null,
                'period_start'    => null,
                'period_end'      => null,
                'invoice_date'    => now()->toDateString(),
                'due_date'        => $due,
                'subtotal'        => $amount,
                'tax_percent'     => 0,
                'tax_amount'      => 0,
                'discount_amount' => 0,
                'admin_fee'       => 0,
                'total_amount'    => $amount,
                'paid_amount'     => 0,
                'status'          => 'unpaid',
                'notes'           => 'Selisih ubah paket (prorata)',
                'is_manual'       => true,
                'manual_type'     => 'lainnya',
                'created_by'      => $userId,
            ]);
            InvoiceItem::create([
                'invoice_id'  => $inv->id,
                'description' => mb_substr($description, 0, 255),
                'quantity'    => 1,
                'unit_price'  => $amount,
                'total_price' => $amount,
            ]);
            return $inv;
        });

        try {
            app(\App\Services\AppNotificationService::class)
                ->notifyCustomerInvoice($c->id, $inv->invoice_number, route('pelanggan.invoices'), $inv->id);
        } catch (\Throwable) {}
        if (setting('whatsapp_enabled') && !app()->runningUnitTests()) {
            try {
                $inv->load(['customer.zone', 'items']);
                app(\App\Services\WhatsappService::class)->sendManualInvoiceNotification($inv);
            } catch (\Throwable $e) {
                Log::info('PackageChange WA invoice selisih gagal: ' . $e->getMessage());
            }
        }
        return $inv;
    }

    /**
     * Kredit downgrade: Saldo pelanggan (fitur SALDO) bila tersedia; fallback diskon nominal
     * pada invoice bulan depan (profil diskon pelanggan) bila pelanggan belum punya diskon.
     * Return [credit_ref, pesan log].
     */
    public static function giveCredit(Customer $c, float $amount, string $note, $ref = null): array
    {
        $rp = 'Rp ' . number_format($amount, 0, ',', '.');
        if (class_exists(\App\Support\Features\Wallet::class)
            && method_exists(\App\Support\Features\Wallet::class, 'credit')
            && Schema::hasTable('customer_wallets')) {
            try {
                $tx = \App\Support\Features\Wallet::credit($c, $amount, 'credit', $note, $ref);
                return ['wallet_tx:' . $tx->id, "Kredit {$rp} masuk ke saldo pelanggan."];
            } catch (\Throwable $e) {
                Log::warning('PackageChange Wallet::credit gagal: ' . $e->getMessage());
            }
        }

        $hasDiscount = $c->discount_type && (float) $c->discount_value > 0
            && (!$c->discount_period_to || Carbon::parse($c->discount_period_to)->gte(now()->startOfMonth()));
        if (!$hasDiscount) {
            $next = now()->startOfMonth()->addMonth();
            $c->update([
                'discount_type'        => 'fixed',
                'discount_value'       => $amount,
                'discount_period_from' => $next->toDateString(),
                'discount_period_to'   => $next->toDateString(),
                'discount_note'        => 'Kredit downgrade paket',
            ]);
            return ['discount:' . $next->format('Y-m'), "Kredit {$rp} diberikan sebagai diskon invoice " . $next->isoFormat('MMMM YYYY') . '.'];
        }
        return [null, "Kredit {$rp} PERLU diproses manual (pelanggan sudah punya diskon aktif & fitur saldo tidak tersedia)."];
    }

    // ── Notifikasi ───────────────────────────────────────────────────────

    /**
     * $type: package_change_approved | package_change_rejected | hold_approved | hold_rejected | hold_ended
     * (default 'package_change'); $refId = id pengajuan (package_change_requests / subscription_holds).
     */
    public static function notifyCustomer(?Customer $c, string $title, string $body, string $type = 'package_change', ?int $refId = null): void
    {
        if (!$c) return;
        $url = null;
        try { $url = route('pelanggan.paket.index'); } catch (\Throwable) {}
        // Lonceng portal + feed aplikasi + push FCM (sekali) lewat CustomerNotifier.
        \App\Support\Features\CustomerNotifier::send((int) $c->id, $type, $title, $body, $url,
            ['screen' => 'upgrade', 'id' => $refId], true, $c->getConnectionName());
        if (setting('whatsapp_enabled') && !app()->runningUnitTests() && ($phone = $c->whatsapp_number)) {
            try {
                app(\App\Services\WhatsappService::class)->send($phone,
                    "*{$title}*\n\nHalo {$c->name},\n{$body}\n\nTerima kasih.", null, 'package_change');
            } catch (\Throwable) {}
        }
    }

    /** Notifikasi ke penyetuju: mitra (pelanggan reseller) atau admin ISP. */
    public static function notifyApprovers(PackageChangeRequest $r): void
    {
        $r->loadMissing(['customer', 'toPackage', 'reseller']);
        $title = 'Pengajuan Ubah Paket';
        $body  = ($r->customer?->name ?? 'Pelanggan') . ' mengajukan ' . strtolower($r->directionLabel())
            . ' ke ' . ($r->toPackage?->name ?? '-') . '.';
        try {
            if ($r->reseller_id) {
                $uid = $r->reseller?->user_id;
                if ($uid) {
                    StaffNotification::create(['user_id' => $uid, 'reseller_id' => $r->reseller_id, 'type' => 'package_change',
                        'title' => $title, 'body' => $body, 'url' => route('reseller.package-changes.index')]);
                }
            } else {
                $ids = \App\Models\User::whereHas('roles', fn ($q) => $q->where('name', 'Administrator'))->pluck('id');
                foreach ($ids as $uid) {
                    StaffNotification::create(['user_id' => $uid, 'type' => 'package_change',
                        'title' => $title, 'body' => $body, 'url' => route('package-changes.index')]);
                }
            }
        } catch (\Throwable) {}

        try {
            \App\Services\GroupNotifier::notify('subscription.request', [
                'subject'     => $r,
                'reseller_id' => $r->reseller_id ? (int) $r->reseller_id : null,
                'vars'        => [
                    'jenis'     => $r->directionLabel(),
                    'pelanggan' => (string) ($r->customer?->name ?? '-'),
                    'id_pelanggan' => (string) ($r->customer?->customer_id ?? '-'),
                    'detail'    => ($r->fromPackage?->name ?? '-') . ' → ' . ($r->toPackage?->name ?? '-')
                                 . ' (prorata Rp ' . number_format((float) $r->prorata_amount, 0, ',', '.') . ')',
                    'mitra'     => (string) ($r->reseller?->name ?? '-'),
                    'nama_isp'  => (string) setting('company_name', config('app.name')),
                    'waktu'     => now()->format('d/m/Y H:i'),
                    'link'      => $r->reseller_id ? route('reseller.package-changes.index') : route('package-changes.index'),
                ],
            ]);
        } catch (\Throwable) {}
    }
}
