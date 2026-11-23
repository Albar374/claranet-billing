<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\IntegrasiGateway;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Endpoint integrasi mesin-ke-mesin untuk MyAsistant (bot CS WhatsApp).
 * Autentikasi + konteks perusahaan + log: middleware EnsureServiceKey.
 * Dokumentasi: docs/integrasi-myasistant.md
 */
class IntegrasiController extends Controller
{
    public function __construct(private IntegrasiGateway $gateway) {}

    public function ping(): JsonResponse
    {
        $version = @file_get_contents(base_path('version.txt'));
        return response()->json([
            'ok'      => true,
            'app'     => 'MyPandawa',
            'version' => $version !== false ? trim($version) : null,
        ]);
    }

    /**
     * Daftar zona/ODP/OLT aktif untuk pemilih "maintenance area" di MyAsistant.
     * Baca-saja, tanpa data pelanggan; hanya nama dan jumlah pelanggan per area.
     */
    public function areas(): JsonResponse
    {
        return response()->json($this->gateway->areas());
    }

    public function tools(Request $request): JsonResponse
    {
        // Peran supervisor minta katalog yang berbeda: alat jaringan baca-saja,
        // bukan alat pelanggan. Tanpa header, jawabannya persis seperti dulu.
        if ($this->isSupervisor($request)) {
            return response()->json($this->gateway->supervisorDefinitions());
        }
        // Peran owner: ringkasan bisnis & analitik semua perusahaan, baca-saja.
        if ($this->isOwner($request)) {
            return response()->json($this->gateway->ownerDefinitions());
        }
        if ($peran = $this->staffRole($request)) {
            return response()->json($this->gateway->roleDefinitions($peran));
        }
        return response()->json($this->gateway->definitions());
    }

    /**
     * Permintaan ini mengaku sebagai supervisor? Kunci layanan sudah diperiksa
     * middleware `service.key`, jadi header ini hanya MEMILIH peran — ia tidak
     * memberi akses yang kunci itu belum punya, dan daftar alatnya tetap
     * dibatasi IntegrasiGateway::SUPERVISOR_TOOLS plus saklar Pengaturan.
     */
    private function isSupervisor(Request $request): bool
    {
        return strtolower(trim((string) $request->header('X-Peran', ''))) === IntegrasiGateway::ROLE_SUPERVISOR;
    }

    /**
     * Permintaan ini mengaku sebagai owner? Pagar yang sama dengan supervisor:
     * header hanya MEMILIH peran, daftar alatnya tetap dibatasi
     * IntegrasiGateway::OWNER_TOOLS plus saklar `owner` di Pengaturan.
     */
    private function isOwner(Request $request): bool
    {
        return strtolower(trim((string) $request->header('X-Peran', ''))) === IntegrasiGateway::ROLE_OWNER;
    }

    /** Permintaan ini mengaku sebagai teknisi lapangan? Pagar yang sama dengan supervisor. */
    private function isTechnician(Request $request): bool
    {
        return $this->staffRole($request) === IntegrasiGateway::ROLE_TEKNISI;
    }

    /**
     * Peran petugas internal yang diminta header, atau string kosong.
     *
     * Supervisor TIDAK dikembalikan di sini: jalurnya berbeda, dan
     * menggabungkan keduanya akan membuat satu pemeriksaan lupa dipakai di
     * salah satu jalur. Nilai yang tidak dikenal mengembalikan kosong, yang
     * berarti permintaan itu diperlakukan sebagai permintaan pelanggan —
     * jalur paling sempit, dan satu-satunya yang mewajibkan pengirimnya
     * pelanggan terverifikasi.
     */
    private function staffRole(Request $request): string
    {
        $peran = strtolower(trim((string) $request->header('X-Peran', '')));
        return in_array($peran, IntegrasiGateway::STAFF_ROLES, true) ? $peran : '';
    }

    public function execute(Request $request): JsonResponse
    {
        $name = $request->input('name');
        if (!is_string($name) || trim($name) === '') {
            return $this->error(422, "Kolom 'name' wajib diisi dengan nama alat.");
        }
        $name = trim($name);

        $supervisor = $this->isSupervisor($request);
        $owner      = $this->isOwner($request);
        $peran      = $this->staffRole($request);
        if ($owner) {
            if (!IntegrasiGateway::isAllowedForOwner($name)) {
                return $this->error(403, IntegrasiGateway::ownerEnabled()
                    ? "Alat '{$name}' tidak diizinkan untuk peran owner."
                    : 'Peran owner belum diaktifkan di Pengaturan › Integrasi.');
            }
        } elseif ($supervisor) {
            if (!IntegrasiGateway::isAllowedForSupervisor($name)) {
                return $this->error(403, IntegrasiGateway::supervisorEnabled()
                    ? "Alat '{$name}' tidak diizinkan untuk peran supervisor."
                    : 'Peran supervisor belum diaktifkan di Pengaturan › Integrasi.');
            }
        } elseif ($peran !== '') {
            if (!IntegrasiGateway::isAllowedForRole($peran, $name)) {
                return $this->error(403, IntegrasiGateway::roleEnabled($peran)
                    ? "Alat '{$name}' tidak diizinkan untuk peran {$peran}."
                    : "Peran {$peran} belum diaktifkan di Pengaturan › Integrasi.");
            }
        } elseif (!IntegrasiGateway::isAllowed($name)) {
            return $this->error(403, "Alat '{$name}' tidak diizinkan untuk integrasi.");
        }

        // `arguments` boleh objek JSON atau string JSON (format asli tool_call OpenAI).
        $args = $request->input('arguments', []);
        if (is_string($args)) {
            $decoded = trim($args) === '' ? [] : json_decode($args, true);
            if (!is_array($decoded)) {
                return $this->error(422, "Kolom 'arguments' bukan JSON yang valid.");
            }
            $args = $decoded;
        }
        if ($args === null) $args = [];
        if (!is_array($args)) {
            return $this->error(422, "Kolom 'arguments' harus berupa objek.");
        }

        // Yang bertanya wajib pelanggan terdaftar/terverifikasi. X-Pengirim diisi
        // KODE bot dari nomor pengirim pesan WhatsApp — bukan oleh model AI.
        $sender = $this->sender($request);
        if ($sender instanceof JsonResponse) return $sender;
        $request->attributes->set('integrasi_pengirim', $sender);

        try {
            // Supervisor bukan pelanggan: tidak ada akun yang dicocokkan, dan
            // alatnya tidak berlingkup pelanggan. X-Pengirim tetap wajib di atas
            // supaya tercatat SIAPA yang bertanya.
            // Owner juga bukan pelanggan, dan semua alatnya baca-saja serta
            // membaca semua perusahaan; X-Pengirim tetap wajib untuk jejak.
            if ($owner) {
                $run = $this->gateway->executeForOwner($name, $args, $sender);
                return response()->json([
                    'ok'          => !isset($run['result']['error']),
                    'name'        => $name,
                    'company'     => null,
                    'customer_id' => null,
                    'result'      => $run['result'],
                ], 200);
            }
            if ($supervisor) {
                // Nomor pengirim diteruskan: alat buat_tiket mencatat supervisor mana
                // yang meminta, dan itu harus bisa ditelusuri setelahnya.
                $run = $this->gateway->executeForSupervisor($name, $args, $sender);
                return response()->json([
                    'ok'          => true,
                    'name'        => $name,
                    'company'     => null,
                    'customer_id' => null,
                    'result'      => $run['result'],
                ], 200);
            }
            // Petugas internal juga bukan pelanggan: yang diverifikasi adalah
            // pelanggan yang DISEBUT (ID atau nomor terdaftar), bukan nomor
            // pengirim. Nomor pengirim tetap diteruskan karena satu alat
            // (tiket_petugas) justru berlingkup nomor itu sendiri.
            if ($peran !== '') {
                $run = $this->gateway->executeForRole($peran, $name, $args, $sender);
                if ($run['company']) $request->attributes->set('integrasi_company', $run['company']);
                return response()->json([
                    'ok'          => !isset($run['result']['error']),
                    'name'        => $name,
                    'company'     => $run['company'],
                    'customer_id' => $run['customer_id'],
                    'result'      => $run['result'],
                ], 200);
            }
            // Alat calon pelanggan (link & status pendaftaran) justru untuk
            // nomor yang BELUM pelanggan, jadi tidak menuntut verifikasi.
            // Lingkupnya tetap nomor X-Pengirim; argumen model diabaikan.
            if (IntegrasiGateway::isPublicTool($name)) {
                $run = $this->gateway->executePublic($name, $args, $sender);
                return response()->json([
                    'ok'          => !isset($run['result']['error']),
                    'name'        => $name,
                    'company'     => null,
                    'customer_id' => null,
                    'result'      => $run['result'],
                ], 200);
            }
            $owned = $this->gateway->senderCustomers($sender);
            if (!$owned) {
                return response()->json([
                    'ok'      => false,
                    'kode'    => 'belum_terverifikasi',
                    'message' => 'Nomor pengirim tidak terdaftar sebagai pelanggan. Minta ID pelanggan ATAU nomor HP yang terdaftar (salah satu saja), lalu verifikasi lewat pelanggan/verifikasi.',
                ], 403);
            }
            $run = $this->gateway->executeFor($name, $args, $owned);
        } catch (\Throwable $e) {
            report($e);
            return $this->error(500, 'Terjadi kesalahan saat menjalankan alat.');
        }

        if ($run['company']) $request->attributes->set('integrasi_company', $run['company']);
        if ($run['status'] === 403) {
            return response()->json(['ok' => false, 'kode' => 'bukan_milik_pengirim', 'message' => $run['result']['error']], 403);
        }

        return response()->json([
            'ok'          => $run['status'] === 200 && !isset($run['result']['error']),
            'name'        => $name,
            'company'     => $run['company'],
            'customer_id' => $run['customer_id'],
            'result'      => $run['result'],
        ], $run['status']);
    }

    public function cariPelanggan(Request $request): JsonResponse
    {
        $wa = $this->phone($request->input('whatsapp'), 'whatsapp');
        if ($wa instanceof JsonResponse) return $wa;

        try {
            // $sampai = kapan verifikasi pengirim habis (null bila nomornya
            // memang terdaftar — pengenalan itu tidak pernah kedaluwarsa).
            $rows = $this->gateway->senderCustomers($wa, $sampai);
        } catch (\Throwable $e) {
            report($e);
            return $this->error(500, 'Terjadi kesalahan saat mencari pelanggan.');
        }
        [$berlakuSampai, $berlakuSampaiIso] = IntegrasiGateway::expiryPair($sampai);

        return response()->json([
            'ok'          => true,
            'whatsapp'    => $wa,
            'count'       => count($rows),
            'terverifikasi' => count($rows) > 0,
            // Bot memakai ini untuk mengingatkan pelanggan sebelum sesi putus.
            'berlaku_sampai'     => $berlakuSampai,
            'berlaku_sampai_iso' => $berlakuSampaiIso,
            'pelanggan'   => $rows,
            'message'     => $rows ? null : 'Nomor ini tidak terdaftar sebagai pelanggan. Minta ID pelanggan ATAU nomor HP yang terdaftar (salah satu) untuk verifikasi.',
        ]);
    }

    /**
     * Verifikasi pengirim yang nomornya TIDAK terdaftar (nomor terdaftar tidak
     * perlu ini). Body: whatsapp (nomor pengirim) + SALAH SATU dari customer_id
     * atau nomor (nomor HP/WA yang terdaftar). Mode ketat (Pengaturan):
     * customer_id + kode (4 digit terakhir nomor terdaftar).
     */
    public function verifikasi(Request $request): JsonResponse
    {
        $wa = $this->phone($request->input('whatsapp'), 'whatsapp');
        if ($wa instanceof JsonResponse) return $wa;

        $customerId = trim((string) $request->input('customer_id', ''));
        $nomorRaw   = trim((string) $request->input('nomor', ''));
        $kode       = preg_replace('/\D/', '', (string) $request->input('kode', ''));
        if (mb_strlen($customerId) > 50) {
            return $this->error(422, "Kolom 'customer_id' terlalu panjang.");
        }

        $nomor = '';
        if ($nomorRaw !== '') {
            $nomor = $this->phone($nomorRaw, 'nomor');
            if ($nomor instanceof JsonResponse) return $nomor;
        }

        if (IntegrasiGateway::verifyNeedsCode()) {
            if ($customerId === '' || strlen($kode) !== 4) {
                return $this->error(422, "Isi 'customer_id' dan 'kode' (4 digit terakhir nomor WhatsApp yang terdaftar).");
            }
        } elseif ($customerId === '' && $nomor === '') {
            return $this->error(422, "Isi salah satu: 'customer_id' (ID pelanggan) atau 'nomor' (nomor HP/WhatsApp yang terdaftar).");
        }
        $request->attributes->set('integrasi_pengirim', $wa);

        try {
            $res = $this->gateway->verifySender($wa, $customerId, $nomor, $kode);
        } catch (\Throwable $e) {
            report($e);
            return $this->error(500, 'Terjadi kesalahan saat verifikasi.');
        }

        if ($res['status'] === 'terkunci') {
            $menit = max(1, (int) ceil($res['retry_after'] / 60));
            return response()->json(['ok' => false, 'kode' => 'terkunci',
                'message' => "Terlalu banyak percobaan verifikasi. Coba lagi dalam {$menit} menit."], 429);
        }
        if ($res['status'] === 'gagal') {
            return response()->json(['ok' => false, 'kode' => 'tidak_cocok',
                'message' => IntegrasiGateway::verifyNeedsCode()
                    ? 'ID pelanggan atau kode verifikasi tidak cocok.'
                    : 'ID pelanggan atau nomor tersebut tidak terdaftar.',
                'sisa_percobaan' => $res['sisa']], 422);
        }

        $request->attributes->set('integrasi_company', $res['pelanggan'][0]['company']);
        return response()->json([
            'ok'                 => true,
            'whatsapp'           => $wa,
            'count'              => count($res['pelanggan']),
            'pelanggan'          => $res['pelanggan'],
            'berlaku_sampai'     => $res['berlaku_sampai'],
            'berlaku_sampai_iso' => $res['berlaku_sampai_iso'],
            'message'            => 'Verifikasi berhasil.',
        ]);
    }

    /** Hapus verifikasi (ID/nomor) untuk nomor pengirim (nomor terdaftar tidak terpengaruh). */
    public function hapusVerifikasi(Request $request): JsonResponse
    {
        $wa = $this->phone($request->input('whatsapp'), 'whatsapp');
        if ($wa instanceof JsonResponse) return $wa;
        $this->gateway->forgetVerification($wa);
        return response()->json(['ok' => true, 'message' => 'Verifikasi ID pelanggan untuk nomor ini dihapus.']);
    }

    private function sender(Request $request): string|JsonResponse
    {
        $raw = $request->header('X-Pengirim');
        if ($raw === null || trim($raw) === '') {
            return $this->error(422, 'Header X-Pengirim (nomor WhatsApp pengirim) wajib diisi.');
        }
        return $this->phone($raw, 'X-Pengirim');
    }

    private function phone(mixed $raw, string $field): string|JsonResponse
    {
        if (!is_string($raw) && !is_int($raw)) {
            return $this->error(422, "Kolom '{$field}' wajib diisi.");
        }
        $wa = IntegrasiGateway::normalizeSender((string) $raw);
        if (strlen($wa) < 10 || strlen($wa) > 15) {
            return $this->error(422, 'Nomor WhatsApp tidak valid.');
        }
        return $wa;
    }

    private function error(int $status, string $message): JsonResponse
    {
        return response()->json(['ok' => false, 'message' => $message], $status);
    }
}
