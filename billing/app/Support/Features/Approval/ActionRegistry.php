<?php

namespace App\Support\Features\Approval;

use App\Models\User;
use App\Support\Features\Approval\Handlers\CustomerDiscountHandler;
use App\Support\Features\Approval\Handlers\InvoiceCancelHandler;
use App\Support\Features\Approval\Handlers\InvoiceDeleteHandler;
use App\Support\Features\Approval\Handlers\InvoiceDiscountHandler;
use App\Support\Features\Approval\Handlers\PackageDowngradeHandler;
use App\Support\Features\Approval\Handlers\PackagePriceHandler;
use App\Support\Features\Approval\Handlers\PaymentCancelHandler;
use App\Support\Features\Approval\Handlers\PaymentDeleteHandler;
use App\Support\Features\Approval\Handlers\WalletDebitHandler;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;

/**
 * PERSETUJUAN BERJENJANG — daftar aksi yang bisa ditahan untuk persetujuan atasan + helper gerbang.
 *
 * Gerbang dipasang di ENTRY POINT (controller web; modul aplikasi staf memanggil route web yang sama
 * lewat WebProxy), TIDAK PERNAH di InvoiceService / Wallet (jalur sistem/cron tidak boleh tertahan).
 *
 * Pola di controller:
 *   if (ActionRegistry::needs('invoice_delete')) {
 *       return ActionRegistry::hold('invoice_delete', $invoice, 'Hapus invoice X', [...payload...]);
 *   }
 * needs() = Approval::needsApproval(key, value, auth()->user()) — false bila fitur/aksi mati (default),
 * nilai di bawah ambang, user boleh menyetujui, atau sedang memutar ulang aksi yang sudah disetujui.
 * Semua error engine → false (fail-open): fitur ini tidak boleh merusak aksi yang sudah ada.
 */
final class ActionRegistry
{
    /** true selama handler memutar ulang aksi yang sudah disetujui (gerbang dilewati). */
    private static bool $replaying = false;

    public static function all(): array
    {
        return [
            'customer_discount' => [
                'label' => 'Diskon pelanggan (set / naikkan)', 'handler' => CustomerDiscountHandler::class,
                'threshold' => 'percent', 'default_on' => true,
            ],
            'invoice_discount' => [
                'label' => 'Diskon invoice', 'handler' => InvoiceDiscountHandler::class,
                'threshold' => 'amount', 'default_on' => true,
            ],
            'invoice_cancel' => [
                'label' => 'Batalkan invoice', 'handler' => InvoiceCancelHandler::class,
                'threshold' => null, 'default_on' => true,
            ],
            'invoice_delete' => [
                'label' => 'Hapus invoice', 'handler' => InvoiceDeleteHandler::class,
                'threshold' => null, 'default_on' => true,
            ],
            'payment_cancel' => [
                'label' => 'Batalkan pembayaran invoice', 'handler' => PaymentCancelHandler::class,
                'threshold' => 'amount', 'default_on' => true,
            ],
            'payment_delete' => [
                'label' => 'Hapus data pembayaran', 'handler' => PaymentDeleteHandler::class,
                'threshold' => 'amount', 'default_on' => true,
            ],
            'package_price_down' => [
                'label' => 'Turunkan harga paket', 'handler' => PackagePriceHandler::class,
                'threshold' => 'percent', 'default_on' => true,
            ],
            'package_downgrade' => [
                'label' => 'Pindah pelanggan ke paket lebih murah (edit langsung)', 'handler' => PackageDowngradeHandler::class,
                'threshold' => 'percent', 'default_on' => true,
            ],
            'wallet_debit' => [
                'label' => 'Kurangi / tarik saldo pelanggan (manual)', 'handler' => WalletDebitHandler::class,
                'threshold' => 'amount', 'default_on' => true,
            ],
        ];
    }

    // ── Gerbang ──────────────────────────────────────────────────────────────

    /** Apakah aksi ini (dengan nilai ambang $value) harus ditahan untuk user yang login sekarang. */
    public static function needs(string $key, ?float $value = null): bool
    {
        if (self::$replaying) return false;
        try {
            if (!Approval::enabled()) return false;
            $u = auth()->user();
            return Approval::needsApproval($key, $value, $u instanceof User ? $u : null);
        } catch (\Throwable $e) {
            Log::warning("Approval gate {$key} dilewati: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Simpan permintaan & kembalikan respons "menunggu persetujuan" (web: redirect back + flash success;
     * JSON/aplikasi staf: {pending_approval:true,...}). Gagal menyimpan → back() dengan error (aksi TIDAK dijalankan).
     */
    public static function hold(string $key, ?Model $subject, string $summary, array $payload, ?float $amount = null, ?string $reason = null)
    {
        try {
            $r = Approval::request($key, $subject, $summary, $payload, $amount, $reason);
            return Approval::pendingResponse($r);
        } catch (\Throwable $e) {
            report($e);
            $msg = 'Gagal membuat permintaan persetujuan: ' . $e->getMessage();
            if (request()->expectsJson()) return response()->json(['success' => false, 'message' => $msg], 422);
            return back()->withInput()->with('error', $msg);
        }
    }

    /**
     * Untuk gerbang "sebagian" (sisa form tetap disimpan, hanya satu perubahan yang ditahan).
     * Return potongan pesan flash (" · ... menunggu persetujuan atasan (#ID).") atau pesan gagal.
     */
    public static function submit(string $key, ?Model $subject, string $summary, array $payload, ?float $amount = null, ?string $reason = null): string
    {
        try {
            $r = Approval::request($key, $subject, $summary, $payload, $amount, $reason);
            return ' ' . $summary . ' menunggu persetujuan atasan (#' . $r->id . ').';
        } catch (\Throwable $e) {
            report($e);
            return ' ' . $summary . ' TIDAK diterapkan: gagal membuat permintaan persetujuan (' . $e->getMessage() . ').';
        }
    }

    /**
     * Input request untuk diputar ulang oleh handler (tanpa _token/_method & file upload).
     */
    public static function input(Request $request): array
    {
        // Hanya file upload yang dibuang; nilai null DIPERTAHANKAN (has('x') dgn null ≠ field tidak dikirim).
        $strip = function (array $a) use (&$strip): array {
            $out = [];
            foreach ($a as $k => $v) {
                if ($v instanceof UploadedFile) continue;
                $out[$k] = is_array($v) ? $strip($v) : $v;
            }
            return $out;
        };
        return $strip($request->except(['_token', '_method']));
    }

    public static function replaying(): bool
    {
        return self::$replaying;
    }

    /** Jalankan $fn dengan gerbang dimatikan (dipakai handler saat memutar ulang aksi). */
    public static function whileReplaying(callable $fn): mixed
    {
        $prev = self::$replaying;
        self::$replaying = true;
        try {
            return $fn();
        } finally {
            self::$replaying = $prev;
        }
    }

    /** Label rupiah untuk ringkasan. */
    public static function rp(float $v): string
    {
        return 'Rp ' . number_format($v, 0, ',', '.');
    }
}
