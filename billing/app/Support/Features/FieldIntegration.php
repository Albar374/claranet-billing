<?php

namespace App\Support\Features;

use App\Models\Customer;
use App\Models\InstallationRequest;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Jembatan lapangan (portal teknisi + aplikasi staf native) ke dua fitur opsional:
 *  - KONTRAK DIGITAL  (App\Support\Features\Contract, model App\Models\CustomerContract)
 *  - PENDAFTARAN ONLINE (App\Services\Signup\SignupService, kolom installation_requests.track_token/coverage_status)
 *
 * Semua pemanggilan dijaga class_exists/method_exists + try/catch: bila salah satu fitur belum
 * terpasang (kelas/tabel/kolom belum ada), helper mengembalikan null/false dan UI menyembunyikan
 * kartu/aksi — tidak pernah melempar error ke halaman tiket.
 */
final class FieldIntegration
{
    public const CONTRACT = 'App\\Support\\Features\\Contract';
    public const CONTRACT_MODEL = 'App\\Models\\CustomerContract';
    public const SIGNUP = 'App\\Services\\Signup\\SignupService';

    public const CONTRACT_STATUS = ['draft' => 'Draf', 'sent' => 'Terkirim', 'signed' => 'Ditandatangani', 'void' => 'Dibatalkan'];
    public const CONTRACT_TONE = ['draft' => 'neutral', 'sent' => 'warning', 'signed' => 'success', 'void' => 'danger'];

    public const COVERAGE = ['tercover' => 'Tercover', 'dekat' => 'Dekat jaringan', 'belum' => 'Belum tercover'];
    public const COVERAGE_TONE = ['tercover' => 'success', 'dekat' => 'warning', 'belum' => 'danger'];

    // ── KONTRAK ─────────────────────────────────────────────────────────────

    /** Fitur kontrak terpasang & diaktifkan (Contract::enabled()). */
    public static function contractsEnabled(): bool
    {
        $cls = self::CONTRACT;
        if (!class_exists($cls) || !class_exists(self::CONTRACT_MODEL) || !method_exists($cls, 'enabled')) {
            return false;
        }
        try {
            if (!$cls::enabled()) return false;
            // Contract::ready() = tabel kontrak sudah ada (koneksi aktif).
            return !method_exists($cls, 'ready') || (bool) $cls::ready();
        } catch (\Throwable) {
            return false;
        }
    }

    /** Kontrak terakhir pelanggan (null bila fitur mati / belum ada). */
    public static function contractFor(?Customer $customer): ?Model
    {
        if (!$customer || !self::contractsEnabled() || !method_exists(self::CONTRACT, 'forCustomer')) return null;
        $cls = self::CONTRACT;
        try {
            $k = $cls::forCustomer($customer);
            return $k instanceof Model ? $k : null;
        } catch (\Throwable $e) {
            Log::warning('FieldIntegration::contractFor gagal', ['customer' => $customer->id, 'error' => $e->getMessage()]);
            return null;
        }
    }

    public static function signUrl(?Model $contract): ?string
    {
        if (!$contract || !method_exists(self::CONTRACT, 'signUrl')) return null;
        $cls = self::CONTRACT;
        try {
            $u = $cls::signUrl($contract);
            return is_string($u) && $u !== '' ? $u : null;
        } catch (\Throwable) {
            return null;
        }
    }

    public static function pdfUrl(?Model $contract): ?string
    {
        if (!$contract || !method_exists(self::CONTRACT, 'pdfUrl')) return null;
        $cls = self::CONTRACT;
        try {
            $u = $cls::pdfUrl($contract);
            return is_string($u) && $u !== '' ? $u : null;
        } catch (\Throwable) {
            return null;
        }
    }

    public static function statusLabel(?string $status): string
    {
        $status = (string) $status;
        if ($status !== '' && method_exists(self::CONTRACT, 'statusLabel')) {
            $cls = self::CONTRACT;
            try {
                $l = $cls::statusLabel($status);
                if (is_string($l) && $l !== '') return $l;
            } catch (\Throwable) {
            }
        }
        return self::CONTRACT_STATUS[$status] ?? ($status !== '' ? ucfirst($status) : 'Belum dibuat');
    }

    public static function statusTone(?string $status): string
    {
        return self::CONTRACT_TONE[(string) $status] ?? 'neutral';
    }

    /** Kontrak masih bisa ditandatangani (belum signed / void). */
    public static function isOpen(?Model $contract): bool
    {
        return $contract !== null && !in_array((string) $contract->status, ['signed', 'void'], true);
    }

    /**
     * Kontrak siap ditandatangani untuk pelanggan: pakai yang masih terbuka (draft/sent) atau yang
     * sudah ditandatangani; bila belum ada / dibatalkan → buat baru TANPA kirim WA.
     */
    public static function ensureContract(Customer $customer, ?int $userId = null): Model
    {
        $existing = self::contractFor($customer);
        if ($existing && (string) $existing->status !== 'void') return $existing;

        return self::create($customer, $userId, false);
    }

    /**
     * Kirim (ulang) link tanda tangan via WA. Kontrak yang sudah ditandatangani tidak dikirim lagi
     * (RuntimeException). createAndSend() dipakai untuk kontrak baru maupun kirim ulang.
     */
    public static function sendContract(Customer $customer, ?int $userId = null): Model
    {
        $existing = self::contractFor($customer);
        if ($existing && (string) $existing->status === 'signed') {
            throw new \RuntimeException('Kontrak pelanggan ini sudah ditandatangani.');
        }

        return self::create($customer, $userId, true);
    }

    private static function create(Customer $customer, ?int $userId, bool $sendWa): Model
    {
        if (!self::contractsEnabled() || !method_exists(self::CONTRACT, 'createAndSend')) {
            throw new \RuntimeException('Fitur kontrak digital belum aktif.');
        }
        $cls = self::CONTRACT;
        $k = $cls::createAndSend($customer, $userId, $sendWa);
        if (!$k instanceof Model) {
            throw new \RuntimeException('Kontrak gagal dibuat.');
        }
        return $k;
    }

    /**
     * Ringkasan kartu kontrak untuk view/modul: null bila fitur mati atau pelanggan belum ada.
     * @return array{contract:?Model,status:?string,label:string,tone:string,number:?string,sign_url:?string,pdf_url:?string,signed:bool,signed_at:mixed,open:bool}|null
     */
    public static function contractCard(?Customer $customer): ?array
    {
        if (!$customer || !self::contractsEnabled()) return null;
        $k = self::contractFor($customer);
        $status = $k ? (string) $k->status : null;

        return [
            'contract'  => $k,
            'status'    => $status,
            'label'     => self::statusLabel($status),
            'tone'      => self::statusTone($status),
            'number'    => $k?->number,
            'sign_url'  => self::isOpen($k) ? self::signUrl($k) : null,
            'pdf_url'   => $status === 'signed' ? self::pdfUrl($k) : null,
            'signed'    => $status === 'signed',
            'signed_at' => $k?->signed_at,
            'open'      => self::isOpen($k),
        ];
    }

    /** Tabel kontrak sudah ada (aman untuk query daftar). */
    public static function contractsReady(): bool
    {
        if (!class_exists(self::CONTRACT_MODEL)) return false;
        try {
            $cls = self::CONTRACT_MODEL;
            $m = new $cls();
            return Schema::connection($m->getConnectionName())->hasTable($m->getTable());
        } catch (\Throwable) {
            return false;
        }
    }

    // ── PENDAFTARAN ONLINE ──────────────────────────────────────────────────

    /** Fitur pendaftaran online terpasang & kolom track_token/coverage_status sudah ada. */
    public static function signupReady(): bool
    {
        if (!class_exists(self::SIGNUP)) return false;
        if (method_exists(self::SIGNUP, 'trackingReady')) {
            return (bool) self::signup('trackingReady');
        }
        try {
            $s = Schema::connection((new InstallationRequest())->getConnectionName());
            return $s->hasColumn('installation_requests', 'track_token') && $s->hasColumn('installation_requests', 'coverage_status');
        } catch (\Throwable) {
            return false;
        }
    }

    /** Panggil SignupService::<method>(...) — statis atau lewat container. Null bila tidak ada/gagal. */
    private static function signup(string $method, mixed ...$args): mixed
    {
        $cls = self::SIGNUP;
        if (!class_exists($cls) || !method_exists($cls, $method)) return null;
        try {
            $ref = new \ReflectionMethod($cls, $method);
            return $ref->isStatic() ? $cls::$method(...$args) : app($cls)->$method(...$args);
        } catch (\Throwable) {
            return null;
        }
    }

    public static function trackUrl(InstallationRequest $r): ?string
    {
        $u = self::signup('trackUrl', $r);
        return is_string($u) && $u !== '' ? $u : null;
    }

    /** @var \WeakMap<InstallationRequest, array>|null timeline per request (dihitung sekali per request HTTP) */
    private static ?\WeakMap $timelines = null;

    /** @return array<int, array{key?:string,label?:string,done?:bool,at?:mixed}> */
    public static function timeline(InstallationRequest $r): array
    {
        self::$timelines ??= new \WeakMap();
        if (!isset(self::$timelines[$r])) {
            $t = self::signup('timeline', $r);
            self::$timelines[$r] = is_array($t) ? array_values(array_filter($t, 'is_array')) : [];
        }
        return self::$timelines[$r];
    }

    /**
     * Label tahap saat ini. Sama dengan SignupService::currentStage (key tahap terakhir yang done),
     * dihitung dari timeline yang sudah di-cache supaya daftar tidak menghitung timeline dua kali.
     */
    public static function currentStage(InstallationRequest $r): ?string
    {
        $label = null;
        foreach (self::timeline($r) as $step) {
            if (!empty($step['done'])) $label = (string) ($step['label'] ?? $step['key'] ?? '');
        }
        if ($label) return $label;

        $s = self::signup('currentStage', $r);
        if (is_array($s)) return (string) ($s['label'] ?? $s['key'] ?? '') ?: null;
        return is_string($s) && $s !== '' ? $s : null;
    }

    public static function coverageLabel(?string $status): ?string
    {
        return $status ? (self::COVERAGE[$status] ?? ucfirst($status)) : null;
    }
}
