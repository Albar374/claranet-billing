<?php

namespace App\Services\Signup;

use App\Models\Customer;
use App\Models\InstallationRequest;
use App\Models\Package;
use App\Models\ProspectCustomer;
use App\Models\Ticket;
use App\Services\CompanyContext;
use App\Services\CoverageService;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * PENDAFTARAN ONLINE — logika bersama form publik /daftar, modal landing
 * (InstallationRequestController::store) dan halaman lacak status.
 *
 * API publik (semua static; boleh juga dipanggil lewat app(SignupService::class)->...):
 *   SignupService::enabled(): bool                               — setting signup_enabled (default '1')
 *   SignupService::rules(): array / messages(): array            — aturan validasi request pemasangan publik
 *   SignupService::storePhotos(Request $r, array $data): array   — simpan foto KTP/rumah (disk public)
 *   SignupService::trackUrl(InstallationRequest $r): string      — URL /daftar/status/{token} (token dibuat bila kosong)
 *   SignupService::timeline(InstallationRequest $r): array       — [['key','label','done','at'], ...]
 *   SignupService::currentStage(InstallationRequest $r): string  — key tahap terakhir yang done
 *   SignupService::publicCoverage(float $lat, float $lng): array — ['status'=>tercover|dekat|belum,'label','message']
 *
 * Privasi: publicCoverage TIDAK PERNAH mengembalikan nama/koordinat ODP, nama/jumlah pelanggan.
 */
class SignupService
{
    public const DUPLICATE_HOURS = 24;

    private static ?bool $trackingReady = null;

    // ── Saklar & skema ───────────────────────────────────────────────────────

    public static function enabled(): bool
    {
        return (string) setting('signup_enabled', '1') === '1';
    }

    /** Kolom track_token & coverage_status sudah ada (migrasi sudah jalan)? */
    public static function trackingReady(): bool
    {
        if (self::$trackingReady !== null) return self::$trackingReady;
        try {
            $s = Schema::connection((new InstallationRequest())->getConnectionName() ?: 'mysql');
            return self::$trackingReady = $s->hasColumn('installation_requests', 'track_token')
                && $s->hasColumn('installation_requests', 'coverage_status');
        } catch (\Throwable) {
            return self::$trackingReady = false;
        }
    }

    /** Lupakan hasil cek skema (dipakai tes / setelah migrasi dalam proses yang sama). */
    public static function resetCache(): void
    {
        self::$trackingReady = null;
    }

    // ── Validasi & penyimpanan (sama dengan form landing) ────────────────────

    public static function rules(): array
    {
        return [
            'name'          => 'required|string|max:150',
            'address'       => 'required|string|max:500',
            'whatsapp'      => 'required|string|max:20',
            'nik'           => 'required|string|max:20|regex:/^[0-9]{6,20}$/',
            'email'         => 'required|email|max:150',
            'maps_pin'      => 'nullable|string|max:500',
            'package_id'    => 'nullable|exists:packages,id',
            'notes'         => 'nullable|string|max:500',
            'id_card_photo' => 'nullable|image|max:5120',
            'house_photo'   => 'nullable|image|max:5120',
        ];
    }

    public static function messages(): array
    {
        return [
            'nik.regex' => 'NIK harus berupa angka, panjang 6–20 digit.',
        ];
    }

    /** Simpan foto KTP/rumah ke disk public; mengganti UploadedFile di $data dengan path. */
    public static function storePhotos(Request $request, array $data): array
    {
        if ($request->hasFile('id_card_photo')) {
            $data['id_card_photo'] = $request->file('id_card_photo')
                ->store('installation-requests/ktp', 'public');
        }
        if ($request->hasFile('house_photo')) {
            $data['house_photo'] = $request->file('house_photo')
                ->store('installation-requests/rumah', 'public');
        }
        return $data;
    }

    /** Normalisasi nomor WA: buang non-digit, awalan 0 → 62. */
    public static function normalizeWhatsapp(string $wa): string
    {
        $digits = preg_replace('/[^0-9]/', '', $wa);
        return preg_replace('/^0/', '62', $digits);
    }

    /** Variasi penulisan nomor yang sama (62…, 0…, 8…) untuk pencocokan data lama. */
    public static function whatsappVariants(string $wa): array
    {
        $n = self::normalizeWhatsapp($wa);
        if ($n === '') return [];
        $local = str_starts_with($n, '62') ? substr($n, 2) : $n;
        return array_values(array_unique(array_filter([
            $n, '0' . $local, $local, '+' . $n, trim($wa),
        ])));
    }

    /** Request PENDING dengan nomor WA sama dalam 24 jam terakhir (duplikat). */
    public static function recentDuplicate(string $wa): ?InstallationRequest
    {
        $variants = self::whatsappVariants($wa);
        if (!$variants) return null;
        return InstallationRequest::whereIn('whatsapp', $variants)
            ->where('status', 'pending')
            ->where('created_at', '>=', now()->subHours(self::DUPLICATE_HOURS))
            ->latest('id')
            ->first();
    }

    /** Paket yang ditampilkan publik (sama dengan landing page). */
    public static function publicPackages(): Collection
    {
        return Package::where('is_active', true)->where('show_on_landing', true)->orderBy('price')->get();
    }

    // ── Token & link lacak ───────────────────────────────────────────────────

    public static function newToken(): string
    {
        return Str::random(40);
    }

    /** Pastikan request punya token lacak; null bila kolom belum ada. */
    public static function ensureToken(InstallationRequest $r): ?string
    {
        if (!self::trackingReady()) return null;
        if (!empty($r->track_token)) return $r->track_token;
        $token = self::newToken();
        try {
            // Query dasar: tidak menyentuh updated_at & tidak memicu event model.
            InstallationRequest::whereKey($r->getKey())->toBase()->update(['track_token' => $token]);
            $r->track_token = $token;
            $r->syncOriginalAttribute('track_token');
        } catch (\Throwable $e) {
            Log::warning('Signup: gagal menyimpan track_token: ' . $e->getMessage(), ['req_id' => $r->id]);
            return null;
        }
        return $token;
    }

    /** URL lacak status publik. Bila token tak tersedia → halaman cek manual (/daftar/cek). */
    public static function trackUrl(InstallationRequest $r): string
    {
        $token = self::ensureToken($r);
        if ($token && Route::has('signup.status')) {
            return route('signup.status', $token);
        }
        return Route::has('signup.lookup') ? route('signup.lookup') : url('/daftar/cek');
    }

    // ── Cek area publik ──────────────────────────────────────────────────────

    /** Koneksi DB pelanggan yang dibaca untuk cek area (B hanya bila terkonfigurasi). */
    public static function coverageConnections(): array
    {
        try {
            $conns = app(CompanyContext::class)->allConnections();
        } catch (\Throwable) {
            $conns = [CompanyContext::CONNECTION_A];
        }
        $conns = array_values(array_filter($conns, fn ($c) => is_array(config("database.connections.{$c}"))));
        return $conns ?: [CompanyContext::CONNECTION_A];
    }

    /**
     * Ringkasan cek area AMAN untuk publik: hanya status/label/message.
     * Pemetaan dari CoverageService::verdict:
     *   tercover            → tercover
     *   survei              → dekat
     *   penuh (≤ NEARBY m)  → dekat   (perlu pengecekan/penambahan port)
     *   penuh (jauh)/tidak  → belum
     */
    public static function publicCoverage(float $lat, float $lng): array
    {
        try {
            $res     = app(CoverageService::class)->check($lat, $lng, self::coverageConnections());
            $kode    = $res['status']['kode'] ?? 'tidak';
            $nearest = $res['odps'][0]['jarak'] ?? null;

            $status = match ($kode) {
                'tercover' => 'tercover',
                'survei'   => 'dekat',
                'penuh'    => ($nearest !== null && $nearest <= CoverageService::NEARBY_METERS) ? 'dekat' : 'belum',
                default    => 'belum',
            };
        } catch (\Throwable $e) {
            Log::warning('Signup: cek area publik gagal: ' . $e->getMessage());
            $status = 'dekat'; // tak bisa dipastikan otomatis → tim akan cek manual
        }

        return self::coverageInfo($status);
    }

    /** Label & pesan ramah per status cek area publik. */
    public static function coverageInfo(?string $status): array
    {
        return match ($status) {
            'tercover' => [
                'status'  => 'tercover',
                'label'   => 'Area Anda sudah terjangkau',
                'message' => 'Kabar baik! Lokasi Anda berada dalam jangkauan jaringan kami. Silakan lanjutkan pendaftaran.',
            ],
            'dekat' => [
                'status'  => 'dekat',
                'label'   => 'Dekat dengan jaringan kami',
                'message' => 'Lokasi Anda dekat dengan jaringan kami. Tim teknis akan melakukan survei untuk memastikan pemasangan.',
            ],
            default => [
                'status'  => 'belum',
                'label'   => 'Area belum terjangkau',
                'message' => 'Saat ini lokasi Anda belum masuk jangkauan jaringan kami. Anda tetap bisa mendaftar — kami akan menghubungi Anda bila jaringan sudah tersedia.',
            ],
        };
    }

    /** Parse "lat,lng" → [lat, lng] atau null. */
    public static function parsePin(?string $pin): ?array
    {
        if (!$pin) return null;
        [$lat, $lng] = array_pad(explode(',', $pin, 2), 2, null);
        $lat = trim((string) $lat); $lng = trim((string) $lng);
        if (!is_numeric($lat) || !is_numeric($lng)) return null;
        $lat = (float) $lat; $lng = (float) $lng;
        if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) return null;
        return [$lat, $lng];
    }

    // ── Pembuatan request & notifikasi ───────────────────────────────────────

    /** Buat InstallationRequest dari data tervalidasi (+ token lacak & hasil cek area). */
    public static function createRequest(array $data): InstallationRequest
    {
        if (self::trackingReady()) {
            $data['track_token'] = self::newToken();
            $pin = self::parsePin($data['maps_pin'] ?? null);
            $data['coverage_status'] = $pin ? self::publicCoverage($pin[0], $pin[1])['status'] : null;
        } else {
            unset($data['track_token'], $data['coverage_status']);
        }
        $data['status'] = 'pending';

        return InstallationRequest::create($data);
    }

    /** Kirim WA "request diterima" (+ link lacak). Tidak pernah melempar exception. */
    public static function notifyReceived(InstallationRequest $r): void
    {
        if (!setting('whatsapp_enabled')) return;
        try {
            app(\App\Services\WhatsappService::class)->sendInstallationRequestReceived($r);
        } catch (\Throwable $e) {
            Log::warning('WA installation_request_received (daftar online) gagal: ' . $e->getMessage(), ['req_id' => $r->id]);
        }
    }

    // ── Timeline status ──────────────────────────────────────────────────────

    public const STAGES = [
        'diterima'     => 'Pendaftaran diterima',
        'diverifikasi' => 'Data diverifikasi',
        'survei'       => 'Survei lokasi',
        'dijadwalkan'  => 'Dijadwalkan pemasangan',
        'terpasang'    => 'Terpasang & aktif',
    ];

    /** Koneksi DB perusahaan tujuan (assigned_company). */
    private static function targetConnection(InstallationRequest $r): string
    {
        $conn = $r->assigned_company === 'b' ? CompanyContext::CONNECTION_B : CompanyContext::CONNECTION_A;
        return is_array(config("database.connections.{$conn}")) ? $conn : CompanyContext::CONNECTION_A;
    }

    private static function findProspect(InstallationRequest $r, string $conn): ?ProspectCustomer
    {
        if ($r->status !== 'processed') return null;
        try {
            $p = null;
            if ($r->prospect_id) {
                $p = ProspectCustomer::on($conn)->find($r->prospect_id);
            }
            if (!$p && $r->whatsapp) { // data lama tanpa prospect_id
                $p = ProspectCustomer::on($conn)->where('whatsapp', $r->whatsapp)->latest('id')->first();
            }
            return $p;
        } catch (\Throwable $e) {
            Log::warning('Signup: baca prospect gagal: ' . $e->getMessage(), ['req_id' => $r->id]);
            return null;
        }
    }

    private static function iso($dt): ?string
    {
        if (!$dt) return null;
        try {
            return \Illuminate\Support\Carbon::parse($dt)->toIso8601String();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Timeline tahapan pendaftaran:
     * Diterima → Diverifikasi (jadi prospect) → Survei (tiket survei) → Dijadwalkan (tiket pemasangan)
     * → Terpasang (prospect activated / pelanggan terbentuk). Bila ditolak: Diterima → Ditolak.
     */
    public static function timeline(InstallationRequest $r): array
    {
        $at = array_fill_keys(array_keys(self::STAGES), null);
        $done = array_fill_keys(array_keys(self::STAGES), false);

        $done['diterima'] = true;
        $at['diterima']   = self::iso($r->created_at);

        if ($r->status === 'rejected') {
            return [
                ['key' => 'diterima', 'label' => self::STAGES['diterima'], 'done' => true, 'at' => $at['diterima']],
                ['key' => 'ditolak',  'label' => 'Pendaftaran tidak dapat diproses', 'done' => true, 'at' => self::iso($r->updated_at)],
            ];
        }

        if ($r->status === 'processed') {
            $conn     = self::targetConnection($r);
            $prospect = self::findProspect($r, $conn);

            $done['diverifikasi'] = true;
            $at['diverifikasi']   = self::iso($prospect?->created_at ?? $r->updated_at);

            if ($prospect) {
                try {
                    $tickets = Ticket::on($conn)->where('prospect_id', $prospect->id)
                        ->whereIn('type', ['survei', 'pemasangan'])
                        ->orderBy('id')
                        ->get(['id', 'type', 'status', 'created_at', 'surveyed_at', 'activated_at', 'closed_at']);
                } catch (\Throwable $e) {
                    Log::warning('Signup: baca tiket gagal: ' . $e->getMessage(), ['req_id' => $r->id]);
                    $tickets = collect();
                }

                $survey = $tickets->firstWhere('type', 'survei');
                if ($survey) {
                    $done['survei'] = true;
                    $at['survei']   = self::iso($survey->surveyed_at ?? $survey->created_at);
                }

                $install = $tickets->where('type', 'pemasangan')->last();
                if ($install || in_array($prospect->status, ['ticketed', 'in_progress', 'activated'], true)) {
                    $done['dijadwalkan'] = true;
                    $at['dijadwalkan']   = self::iso($install?->created_at);
                }

                // suggested_customer_id sudah diisi saat approve (ID calon, belum tentu dipakai) →
                // hanya sah sebagai bukti terpasang setelah prospect activated.
                $customer = null;
                if ($prospect->status === 'activated' && $prospect->suggested_customer_id) {
                    try {
                        $customer = Customer::on($conn)->where('customer_id', $prospect->suggested_customer_id)
                            ->first(['id', 'created_at']);
                    } catch (\Throwable) {
                        $customer = null;
                    }
                }
                if ($prospect->status === 'activated' || $customer) {
                    $done['terpasang'] = true;
                    $at['terpasang']   = self::iso($install?->activated_at ?? $customer?->created_at ?? $prospect->updated_at);
                }
            }
        }

        // Tahap sesudahnya selesai → tahap sebelumnya dianggap terlewati/selesai.
        $keys = array_keys(self::STAGES);
        for ($i = count($keys) - 1, $later = false; $i >= 0; $i--) {
            if ($done[$keys[$i]]) $later = true;
            elseif ($later) $done[$keys[$i]] = true;
        }

        return array_map(fn ($k) => [
            'key'   => $k,
            'label' => self::STAGES[$k],
            'done'  => $done[$k],
            'at'    => $at[$k],
        ], $keys);
    }

    /** Key tahap terakhir yang sudah selesai. */
    public static function currentStage(InstallationRequest $r): string
    {
        $current = 'diterima';
        foreach (self::timeline($r) as $step) {
            if ($step['done']) $current = $step['key'];
        }
        return $current;
    }

    /** Sensor nama untuk halaman publik ("Budi Santoso" → "Bu** Sa*****"). */
    public static function maskName(?string $name): string
    {
        return CoverageService::maskName($name);
    }
}
