<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Zone;
use App\Models\Odp;
use App\Models\OltDevice;
use App\Models\Invoice;
use App\Models\OnuData;
use App\Models\Setting;
use App\Models\Ticket;
use App\Models\TicketProgress;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Gerbang integrasi mesin-ke-mesin (MyAsistant, bot CS WhatsApp).
 *
 * Sengaja TIPIS: tidak ada logika bisnis baru — hanya membungkus katalog alat
 * AiAssistantTools dengan daftar izin ketat, plus pencarian & verifikasi
 * pelanggan per nomor WhatsApp. Kunci layanan disimpan terenkripsi di setting
 * `integrasi_service_key`.
 *
 * Yang bertanya lewat bot SELALU pelanggan, jadi setiap alat dijalankan atas nama
 * nomor pengirim (header X-Pengirim) dan hanya boleh menyentuh data pelanggan
 * milik nomor itu: nomor terdaftar di data pelanggan, atau sudah lolos verifikasi
 * ID pelanggan (verifyByCustomerId).
 */
class IntegrasiGateway
{
    /**
     * SATU-SATUNYA daftar alat yang boleh dipanggil lewat integrasi. Semuanya
     * read-only dan bisa dibatasi ke pelanggan pengirim. Alat yang membaca data
     * seluruh perusahaan (search_customers, search_invoices, unpaid_aging,
     * outstanding_summary, mikrotik_status, stats_tickets) sengaja TIDAK
     * diizinkan, begitu juga run_sql, read_code_file, olt_send_cli, dst. → 403.
     */
    public const ALLOWED_TOOLS = [
        'get_customer',        // dipaksa ke customer_id milik pengirim
        'list_packages',       // daftar paket (info umum)
        'tagihan_saya',        // tunggakan + link bayar per invoice (milik pengirim)
        'riwayat_pembayaran',  // invoice yang sudah lunas (milik pengirim)
        'link_pembayaran',     // link bayar invoice belum lunas (milik pengirim)
        'tiket_saya',          // tiket gangguan/keluhan (milik pengirim)
        'status_koneksi_saya', // sesi PPPoE di RADIUS + ONU di OLT (milik pengirim)
        'putus_sesi_saya',     // putus sesi PPPoE aktif supaya modem tersambung ulang (milik pengirim; saklar putus_sesi)
    ];

    /**
     * Alat untuk CALON pelanggan: satu-satunya alat yang boleh dipanggil nomor
     * yang BELUM terdaftar / terverifikasi sebagai pelanggan.
     *
     * Sengaja di luar ALLOWED_TOOLS karena dua hal berbeda dari alat di sana:
     *  - pengirimnya tidak harus pelanggan (jalur `senderCustomers` dilewati);
     *  - keduanya hanya hidup bila fitur Pendaftaran Online terpasang
     *    (SignupService + rute `signup.form`). Tanpa itu, namanya tidak muncul
     *    di katalog dan eksekusinya ditolak 403 seperti alat tak dikenal.
     *
     * link_pendaftaran tidak menyentuh data siapa pun (link + katalog paket).
     * status_pendaftaran HANYA membaca pendaftaran atas nomor X-Pengirim
     * sendiri — tidak ada argumen yang bisa menyebut nomor lain.
     */
    public const PUBLIC_TOOLS = [
        'link_pendaftaran',   // link formulir /daftar + paket aktif
        'status_pendaftaran', // tahap pendaftaran terakhir atas nomor pengirim + link lacak
    ];

    /**
     * Kontrak digital milik pengirim. Di luar ALLOWED_TOOLS karena hanya hidup
     * bila fitur Kontrak terpasang DAN aktif (Contract::enabled()).
     */
    public const CONTRACT_TOOL = 'kontrak_saya';

    /** Kontrak satu pelanggan yang disebut, untuk peran petugas di CONTRACT_STAFF_ROLES. */
    public const CONTRACT_STAFF_TOOL = 'kontrak_pelanggan';

    /**
     * Peran petugas yang boleh melihat kontrak pelanggan yang disebut: admin
     * kantor (mengurus administrasi) dan helpdesk (menjawab "kontrak saya
     * mana?" yang masuk). Teknisi dan sales tidak punya keperluan.
     */
    public const CONTRACT_STAFF_ROLES = ['admin', 'helpdesk'];

    /**
     * Alat yang boleh dipanggil untuk PERAN SUPERVISOR (header X-Peran:
     * supervisor dari MyAsistant), bukan untuk pelanggan.
     *
     * Semuanya baca-saja dan hanya membaca database: status perangkat jaringan
     * dan jumlah tiket, supaya supervisor bisa menanyakan kondisi jaringan dari
     * WhatsApp. Yang sengaja TIDAK masuk, dan tidak boleh ditambahkan tanpa
     * memikirkan ulang seluruhnya:
     *
     *  - alat yang MENGUBAH perangkat (olt_register_ont, olt_send_cli): chat
     *    WhatsApp bukan tempat memprovisioning ONU, dan tidak ada konfirmasi
     *    dua langkah di sana;
     *  - alat keuangan perusahaan (outstanding_summary, unpaid_aging): ponsel
     *    supervisor bukan tempat piutang perusahaan beredar;
     *  - alat yang membaca data pelanggan lain (search_customers): peran ini
     *    untuk jaringan, bukan untuk menelusuri pelanggan.
     *
     * Keduanya — daftar ini DAN saklar `supervisor` di Pengaturan — harus lolos
     * sebelum satu pun dijalankan.
     */
    public const SUPERVISOR_TOOLS = [
        'mikrotik_status', // perangkat MikroTik: aktif, host, terakhir terhubung
        'list_olts',       // perangkat OLT: nama, merek, host, status
        'stats_tickets',   // jumlah tiket per status & per jenis
        // Jangkauan satu titik: ODP terdekat, pelanggan terdekat beserta
        // redamannya, dan kesimpulan tercover atau tidak. Ada di sini karena
        // supervisor adalah peran paling senior, dan janggal kalau admin
        // kantor serta sales bisa menjawab "lokasi ini bisa dipasang tidak"
        // sementara atasannya tidak. Bacaan, dan satu-satunya alat supervisor
        // yang memakai argumen selain buat_tiket.
        'cek_coverage',
        'buat_tiket',      // SATU-SATUNYA alat tulis peran ini; saklar `tiket_supervisor`
    ];

    /**
     * Alat yang MENULIS, dipisah sebagai daftar tersendiri.
     *
     * Dipakai untuk satu hal: memastikan tidak ada alat tulis yang lolos hanya
     * karena namanya ikut terbawa di daftar peran. Setiap nama di sini wajib
     * punya saklarnya sendiri, dan ujinya memeriksa daftar ini, bukan daftar
     * peran — jadi alat tulis baru yang lupa diberi saklar akan menggagalkan
     * uji, bukan diam-diam aktif.
     */
    /**
     * Alat yang dibaca PER PERUSAHAAN lalu digabung: perangkat jaringan, yang
     * memang berbeda isinya di tiap database.
     *
     * Dipisah dari SUPERVISOR_TOOLS, dan itu bukan kerapian belaka. Dua daftar
     * itu pernah satu, karena dulu kebetulan sama isinya — lalu cek_coverage
     * masuk ke daftar supervisor dan ikut tersapu per perusahaan, padahal
     * CoverageService sudah membaca semua perusahaan di dalam dirinya. Peran
     * lapangan langsung mendapat "Tool tidak dikenal: cek_coverage".
     *
     * Yang satu menjawab "siapa boleh memanggil", yang satu "bagaimana
     * menjalankannya". Menyatukannya berarti setiap penambahan ke daftar
     * pertama diam-diam mengubah cara kerja yang kedua.
     */
    public const NETWORK_TOOLS = ['mikrotik_status', 'list_olts', 'stats_tickets'];

    public const WRITE_TOOLS = ['putus_sesi_pelanggan', 'putus_sesi_saya', 'buat_tiket'];

    /** Nilai header X-Peran yang dikenali. */
    public const ROLE_SUPERVISOR = 'supervisor';
    public const ROLE_TEKNISI    = 'teknisi';
    public const ROLE_HELPDESK   = 'helpdesk';
    public const ROLE_SALES      = 'sales';
    public const ROLE_ADMIN      = 'admin';
    public const ROLE_OWNER      = 'owner';

    /**
     * Peran petugas internal: staf yang bertanya lewat WhatsApp dengan nomor
     * yang sudah didaftarkan di MyAsistant. Supervisor TIDAK termasuk di sini
     * karena jalurnya berbeda — ia membaca seluruh perusahaan sekaligus,
     * sementara peran di bawah selalu membaca satu pelanggan yang disebut.
     */
    public const STAFF_ROLES = [self::ROLE_TEKNISI, self::ROLE_HELPDESK, self::ROLE_SALES, self::ROLE_ADMIN];

    /**
     * Alat untuk peran TEKNISI: staf lapangan yang bertanya lewat WhatsApp
     * tentang SATU pelanggan yang disebut lewat ID pelanggan atau nomor HP
     * terdaftar. Semuanya baca-saja, dan semuanya mewajibkan pelanggan disebut
     * — tidak ada pencarian bebas, tidak ada daftar pelanggan, tidak ada data
     * keuangan, dan tidak ada foto KTP. Daftar ini DAN saklar `teknisi` di
     * Pengaturan harus lolos.
     */
    public const TECHNICIAN_TOOLS = [
        'cek_pelanggan',             // identitas + data teknis layanan
        'status_koneksi_pelanggan',  // sesi PPPoE + ONU (redaman) pelanggan itu
        'lokasi_pelanggan',          // alamat, koordinat, tautan peta, ODP/OLT
        'foto_pelanggan',            // foto rumah & foto lapangan saat pemasangan
        'cek_coverage',              // ODP terdekat dari koordinat / pelanggan
        'putus_sesi_pelanggan',      // putus sesi PPPoE pelanggan itu (satu-satunya alat tulis; saklar putus_sesi)
        'tiket_petugas',             // tiket yang ditugaskan ke nomor pengirim sendiri
    ];

    /**
     * Alat untuk peran HELPDESK: staf yang menerima keluhan masuk.
     *
     * Sama dengan teknisi dikurangi foto lapangan. Helpdesk tidak berdiri di
     * lokasi, jadi foto rumah dan foto pemasangan tidak punya kegunaan di
     * percakapannya, sementara itu justru data yang paling tidak enak kalau
     * bocor.
     */
    public const HELPDESK_TOOLS = [
        'cek_pelanggan',
        'status_koneksi_pelanggan',
        'lokasi_pelanggan',
        'cek_coverage',
        'putus_sesi_pelanggan',
        'tiket_petugas',
    ];

    /**
     * Alat untuk peran SALES: staf yang menjawab CALON pelanggan.
     *
     * Sengaja sempit. Pekerjaan sales adalah lokasi yang belum terpasang:
     * jangkauan di satu titik dan katalog paket menjawab hampir seluruh
     * pertanyaannya. Data pelanggan yang sudah berlangganan tidak ada di sini
     * sama sekali, karena tidak ada pertanyaan sales yang membutuhkannya dan
     * setiap satu tambahan adalah satu jalan kebocoran baru.
     */
    public const SALES_TOOLS = [
        'cek_coverage',
        'list_packages',
        'tiket_petugas',
    ];

    /**
     * Alat untuk peran ADMIN KANTOR: staf yang mengoordinasi lapangan dan
     * jaringan, jadi ia melihat keduanya.
     *
     * Yang tetap TIDAK ada, dan bukan karena terlupa: keuangan perusahaan
     * (outstanding_summary, unpaid_aging, search_invoices), pencarian
     * pelanggan bebas (search_customers), dan apa pun yang MENULIS ke
     * perangkat (olt_register_ont, olt_send_cli). Tiga-tiganya tetap di
     * dashboard, tempat ada orang yang bisa dimintai pertanggungjawaban dan
     * ada jejak auditnya.
     */
    public const ADMIN_TOOLS = [
        'cek_pelanggan',
        'status_koneksi_pelanggan',
        'lokasi_pelanggan',
        'foto_pelanggan',
        'cek_coverage',
        'putus_sesi_pelanggan',
        'tiket_petugas',
        'mikrotik_status',
        'list_olts',
        'stats_tickets',
    ];

    /**
     * Alat tiket milik petugas sendiri. Dipisah sebagai konstanta karena ia
     * satu-satunya alat peran petugas yang TIDAK berlingkup satu pelanggan:
     * lingkupnya nomor pengirim.
     */
    public const STAFF_TICKET_TOOL = 'tiket_petugas';

    /**
     * Alat untuk PERAN OWNER (header X-Peran: owner): pemilik usaha yang
     * bertanya lewat WhatsApp soal pendapatan, tunggakan, kondisi jaringan,
     * dan analitik. Seperti supervisor, owner membaca SEMUA perusahaan
     * sekaligus dan jawabannya dipecah per perusahaan plus total.
     *
     * BACA-SAJA seluruhnya — tidak ada satu pun nama di WRITE_TOOLS, dan
     * ujinya memeriksa itu. Owner yang ingin mengubah sesuatu tetap ke
     * dashboard. Daftar ini DAN saklar `owner` di Pengaturan harus lolos.
     */
    public const OWNER_TOOLS = [
        'ringkasan_bisnis',  // pemasukan, tagihan terbit, tunggakan, pelanggan, tiket per periode
        'tunggakan_teratas', // pelanggan dengan tunggakan terbesar
        'kondisi_jaringan',  // ringkasan MikroTik + OLT + tiket
        'analitik_bisnis',   // risiko churn + proyeksi pendapatan (Analytics)
    ];

    /** Periode yang dikenali `ringkasan_bisnis`; yang lain jatuh ke hari_ini. */
    public const OWNER_PERIODS = ['hari_ini', 'kemarin', 'minggu_ini', 'bulan_ini', 'bulan_lalu'];

    /** Alat milik gerbang ini sendiri (bukan dari AiAssistantTools). */
    private const OWN_TOOLS = ['tagihan_saya', 'riwayat_pembayaran', 'link_pembayaran', 'tiket_saya',
        'status_koneksi_saya', 'putus_sesi_saya'];

    /** Jeda minimal antar pemutusan sesi untuk satu pelanggan (menit). */
    public const SESSION_RESTART_COOLDOWN_MINUTES = 10;

    private const UNPAID_STATUSES = ['unpaid', 'overdue', 'partial'];

    public const KEY_SETTING        = 'integrasi_service_key';
    public const ROTATED_AT_SETTING = 'integrasi_service_key_rotated_at';
    public const LOG_TYPE           = 'integrasi';
    public const CALLER_NAME        = 'MyAsistant (integrasi)';

    /**
     * Konfigurasi yang bisa diubah dari Pengaturan › Integrasi › MyAsistant.
     * Disimpan di tabel settings (`integrasi_<nama>`, grup `integrasi`); bila
     * belum pernah disimpan, pakai default di bawah (rate_limit & verifikasi_jam
     * dari config/services.php → .env).
     */
    public const SETTING_DEFAULTS = [
        'enabled'          => '1',
        'rate_limit'       => null,   // config services.integrasi.rate_limit (300)
        'verifikasi_jam'   => null,   // config services.integrasi.verifikasi_jam (1)
        'verif_mode'       => 'salah_satu', // salah_satu = ID pelanggan ATAU nomor HP terdaftar; id_kode = ID + 4 digit terakhir nomor (ketat)
        'verif_max_wa'     => '5',    // salah per nomor pengirim / 30 menit
        'verif_max_id'     => '10',   // salah per ID pelanggan / 60 menit
        'supervisor'       => '0',    // izinkan peran supervisor (alat jaringan baca-saja)
        'teknisi'          => '0',    // izinkan peran teknisi (data satu pelanggan yang disebut, baca-saja)
        'helpdesk'         => '0',    // izinkan peran helpdesk (seperti teknisi, tanpa foto lapangan)
        'sales'            => '0',    // izinkan peran sales (hanya jangkauan ODP + katalog paket)
        'admin_staf'       => '0',    // izinkan peran admin kantor (lapangan + kondisi jaringan)
        'tiket_supervisor' => '0',    // izinkan supervisor MEMBUAT tiket gangguan lewat chat
        'putus_sesi'       => '1',    // izinkan bot memutus sesi PPPoE (pelanggan sendiri / teknisi) agar modem tersambung ulang
        'owner'            => '0',    // izinkan peran owner (ringkasan bisnis & analitik semua perusahaan, baca-saja)
    ];
    public const VERIFY_MODES = ['salah_satu', 'id_kode'];

    public function __construct(private AiAssistantTools $tools) {}

    // ── Konfigurasi ─────────────────────────────────────────────────────────

    public static function setting(string $name): string
    {
        $default = self::SETTING_DEFAULTS[$name] ?? null;
        $default ??= match ($name) {
            'rate_limit'     => (string) config('services.integrasi.rate_limit', 300),
            'verifikasi_jam' => (string) config('services.integrasi.verifikasi_jam', 1),
            default          => '',
        };
        $v = Setting::get('integrasi_' . $name);
        return ($v === null || $v === '') ? (string) $default : (string) $v;
    }

    public static function enabled(): bool       { return self::setting('enabled') === '1'; }
    public static function rateLimit(): int      { return max(1, (int) self::setting('rate_limit')); }
    public static function verifyHours(): int    { return max(1, (int) self::setting('verifikasi_jam')); }
    public static function maxPerSender(): int   { return max(1, (int) self::setting('verif_max_wa')); }
    public static function maxPerCustomer(): int { return max(1, (int) self::setting('verif_max_id')); }
    /** Peran supervisor aktif? Default mati: ini memperlebar apa yang bisa dibaca kunci layanan. */
    public static function supervisorEnabled(): bool { return self::setting('supervisor') === '1'; }
    /** Mode verifikasi; nilai lama "id" (ID saja) diperlakukan sebagai salah_satu. */
    public static function verifyMode(): string
    {
        $m = self::setting('verif_mode');
        return in_array($m, self::VERIFY_MODES, true) ? $m : 'salah_satu';
    }
    public static function verifyNeedsCode(): bool { return self::verifyMode() === 'id_kode'; }

    /** Simpan konfigurasi (hanya nama yang dikenal). */
    public static function saveSettings(array $values): void
    {
        $labels = [
            'enabled'        => 'Integrasi MyAsistant aktif',
            'rate_limit'     => 'Batas permintaan bot per menit',
            'verifikasi_jam' => 'Lama verifikasi ID pelanggan berlaku (jam)',
            'verif_mode'     => 'Syarat verifikasi nomor tidak terdaftar',
            'verif_max_wa'   => 'Maks. salah verifikasi per nomor / 30 menit',
            'verif_max_id'   => 'Maks. salah verifikasi per ID pelanggan / 60 menit',
            'supervisor'     => 'Izinkan nomor supervisor menanyakan kondisi jaringan',
            'teknisi'        => 'Izinkan nomor teknisi menanyakan data pelanggan yang disebut',
            'helpdesk'       => 'Izinkan nomor helpdesk menanyakan data pelanggan yang disebut (tanpa foto lapangan)',
            'sales'          => 'Izinkan nomor sales menanyakan jangkauan ODP dan katalog paket',
            'admin_staf'     => 'Izinkan nomor admin kantor menanyakan data pelanggan dan kondisi jaringan',
            'tiket_supervisor' => 'Izinkan supervisor membuat tiket gangguan lewat chat',
            'putus_sesi'     => 'Izinkan bot memutus sesi PPPoE agar modem tersambung ulang',
            'owner'          => 'Izinkan nomor owner menanyakan ringkasan bisnis, tunggakan, dan analitik',
        ];
        foreach ($values as $name => $value) {
            if (!array_key_exists($name, self::SETTING_DEFAULTS)) continue;
            Setting::set('integrasi_' . $name, (string) $value, $labels[$name], 'text', 'integrasi');
        }
    }

    public static function isAllowed(string $name): bool
    {
        if ($name === 'putus_sesi_saya' && !self::sessionRestartEnabled()) return false;
        if (in_array($name, self::PUBLIC_TOOLS, true)) return self::signupAvailable();
        if ($name === self::CONTRACT_TOOL) return self::contractAvailable();
        return in_array($name, self::ALLOWED_TOOLS, true);
    }

    /** Alat ini milik calon pelanggan (boleh untuk nomor yang belum terverifikasi)? */
    public static function isPublicTool(string $name): bool
    {
        return in_array($name, self::PUBLIC_TOOLS, true) && self::signupAvailable();
    }

    /**
     * Nama alat jalur pelanggan yang SEDANG berlaku: ALLOWED_TOOLS ditambah
     * alat fitur opsional (pendaftaran, kontrak) yang terpasang dan aktif.
     * Dipakai halaman Pengaturan dan uji katalog.
     */
    public static function customerToolNames(): array
    {
        return array_values(array_filter(
            [...self::ALLOWED_TOOLS, ...self::PUBLIC_TOOLS, self::CONTRACT_TOOL],
            fn (string $n) => self::isAllowed($n)
        ));
    }

    /**
     * Fitur Pendaftaran Online terpasang? Dibangun terpisah; selama kelas atau
     * rutenya belum ada, alat calon pelanggan tidak ada sama sekali.
     */
    public static function signupAvailable(): bool
    {
        try {
            return class_exists(\App\Services\Signup\SignupService::class)
                && class_exists(\App\Models\InstallationRequest::class)
                && \Illuminate\Support\Facades\Route::has('signup.form');
        } catch (\Throwable) {
            return false;
        }
    }

    /** Fitur Kontrak Digital terpasang DAN diaktifkan di Pengaturan? */
    public static function contractAvailable(): bool
    {
        $cls = \App\Support\Features\Contract::class;
        if (!class_exists($cls) || !method_exists($cls, 'enabled')) return false;
        return (bool) self::featureCall($cls, 'enabled');
    }

    /**
     * Panggil satu method fitur opsional (statis atau lewat container) tanpa
     * bergantung pada bentuk persisnya. Argumen dipotong sebanyak parameter
     * yang dideklarasikan, jadi `statusLabel()` dan `statusLabel($kontrak)`
     * sama-sama terpanggil. Galat tipe (bentuk argumen tidak cocok) dibalas
     * null diam-diam supaya pemanggil bisa mencoba bentuk lain; galat lain
     * dilaporkan lalu juga dibalas null — fitur yang rusak tidak boleh
     * menjatuhkan jawaban bot.
     */
    private static function featureCall(string $class, string $method, array $args = []): mixed
    {
        if (!class_exists($class) || !method_exists($class, $method)) return null;
        try {
            $ref = new \ReflectionMethod($class, $method);
            if (!$ref->isPublic()) return null;
            if (!$ref->isVariadic()) {
                $args = array_slice($args, 0, $ref->getNumberOfParameters());
            }
            if (count($args) < $ref->getNumberOfRequiredParameters()) return null;
            if (!self::argsFit($ref, $args)) return null;
            return $ref->isStatic() ? $ref->invokeArgs(null, $args) : $ref->invokeArgs(app($class), $args);
        } catch (\TypeError) {
            return null;
        } catch (\Throwable $e) {
            report($e);
            return null;
        }
    }

    /**
     * Objek tidak dikirim ke parameter bertipe skalar. Tanpa strict_types,
     * model Eloquent (punya __toString) diam-diam berubah menjadi JSON saat
     * masuk ke `statusLabel(string $status)`, dan labelnya jadi sampah alih-
     * alih galat yang bisa ditangkap.
     */
    private static function argsFit(\ReflectionMethod $ref, array $args): bool
    {
        foreach ($ref->getParameters() as $i => $param) {
            if (!array_key_exists($i, $args)) break;
            $type = $param->getType();
            if ($type instanceof \ReflectionNamedType && $type->isBuiltin()
                && is_object($args[$i]) && !in_array($type->getName(), ['mixed', 'object'], true)) {
                return false;
            }
        }
        return true;
    }

    /** Panggil method instans pada objek fitur (mis. `$kontrak->signUrl()`), aman. */
    private static function objectCall(?object $obj, string $method, array $args = []): mixed
    {
        if (!$obj || !method_exists($obj, $method)) return null;
        try {
            $ref = new \ReflectionMethod($obj, $method);
            if (!$ref->isPublic() || $ref->isStatic()) return null;
            if (!$ref->isVariadic()) {
                $args = array_slice($args, 0, $ref->getNumberOfParameters());
            }
            if (count($args) < $ref->getNumberOfRequiredParameters()) return null;
            if (!self::argsFit($ref, $args)) return null;
            return $ref->invokeArgs($obj, $args);
        } catch (\TypeError) {
            return null;
        } catch (\Throwable $e) {
            report($e);
            return null;
        }
    }

    /**
     * Bot boleh memutus sesi PPPoE? Ini satu-satunya alat yang MENGUBAH sesuatu
     * di jaringan, jadi punya saklar sendiri. Default nyala: akibat terburuknya
     * modem pelanggan tersambung ulang sekali, dengan jeda minimal
     * SESSION_RESTART_COOLDOWN_MINUTES per pelanggan.
     */
    public static function sessionRestartEnabled(): bool { return self::setting('putus_sesi') === '1'; }

    /**
     * Alat ini boleh dijalankan untuk peran supervisor? Daftar DAN saklar
     * Pengaturan harus lolos — dengan saklar mati, peran supervisor tidak ada
     * sama sekali, seolah fiturnya belum dipasang.
     */
    public static function isAllowedForSupervisor(string $name): bool
    {
        // Alat tulis punya saklarnya sendiri DI ATAS saklar perannya. Peran
        // supervisor yang nyala memberi hak membaca kondisi jaringan; membuat
        // tiket adalah keputusan terpisah.
        if ($name === 'buat_tiket' && !self::ticketCreateEnabled()) return false;
        return self::supervisorEnabled() && in_array($name, self::SUPERVISOR_TOOLS, true);
    }

    /** Supervisor boleh membuat tiket lewat chat? Default mati. */
    public static function ticketCreateEnabled(): bool { return self::setting('tiket_supervisor') === '1'; }

    /** Definisi alat untuk peran supervisor (format sama dengan definitions()). */
    public function supervisorDefinitions(): array
    {
        if (!self::supervisorEnabled()) return [];
        $out = array_values(array_filter(
            $this->tools->definitions(),
            fn (array $d) => in_array((string) ($d['function']['name'] ?? ''), self::SUPERVISOR_TOOLS, true)
        ));
        // cek_coverage hidup di katalog lapangan, bukan di registry alat
        // umum, jadi saringan di atas tidak akan menemukannya.
        $out[] = $this->coverageToolDefinition();
        if (self::ticketCreateEnabled()) {
            $out[] = $this->ticketToolDefinition();
        }
        return $out;
    }


    /**
     * Definisi alat cek jangkauan.
     *
     * Dipakai peran lapangan DAN peran supervisor, jadi ia satu method, bukan
     * dua definisi yang kebetulan sama: dua salinan akan pelan-pelan berbeda,
     * dan yang berbeda diam-diam adalah deskripsi yang dibaca model.
     */
    private function coverageToolDefinition(): array
    {
        $def = fn (string $name, string $desc, array $props, array $req = []) => [
            'type' => 'function',
            'function' => ['name' => $name, 'description' => $desc,
                           'parameters' => ['type' => 'object', 'properties' => $props, 'required' => $req]],
        ];
        return $def('cek_coverage',
            'Cek jangkauan satu titik. Jawabannya berisi: ' . CoverageService::ODP_LIMIT . ' ODP terdekat '
                . '(nama, jarak meter, kapasitas, port terpakai dan sisa, rata-rata redaman pelanggan di ODP itu), '
                . CoverageService::CUSTOMER_LIMIT . ' pelanggan terdekat (nama tersensor, jarak, REDAMAN dBm dan levelnya, ODP, status), '
                . 'serta `rekomendasi` berisi kesimpulan tercover/perlu survei/penuh/belum tercover beserta buktinya. '
                . 'Sampaikan ketiganya: daftar ODP, daftar pelanggan terdekat dengan redamannya, lalu kesimpulannya. '
                . 'Pakai `rekomendasi` apa adanya sebagai kesimpulan — jangan menyimpulkan sendiri dari angka-angkanya. '
                . 'Beri koordinat (lat, lng) ATAU sebutkan pelanggan yang koordinatnya dipakai sebagai titik.',
                ['lat' => ['type' => 'number', 'description' => 'Lintang titik yang dicek'],
                 'lng' => ['type' => 'number', 'description' => 'Bujur titik yang dicek'],
                 'pelanggan' => ['type' => 'string', 'description' => 'Opsional. ID pelanggan atau nomor HP terdaftar; koordinat pelanggan ini dipakai bila lat/lng tidak diisi.']],
                []);
    }

    /**
     * Definisi alat pembuat tiket.
     *
     * Pelanggan WAJIB disebut dan dikonfirmasi: tiket yang menempel ke
     * pelanggan yang salah lebih buruk daripada tiket yang gagal dibuat,
     * karena ia mengirim teknisi ke rumah orang lain.
     */
    private function ticketToolDefinition(): array
    {
        return [
            'type' => 'function',
            'function' => [
                'name' => 'buat_tiket',
                'description' => 'BUAT tiket gangguan baru di billing untuk satu pelanggan. '
                    . 'Panggil hanya kalau supervisor memang memintanya dengan jelas. '
                    . 'Sebutkan pelanggan lewat ID pelanggan atau nomor HP terdaftar. '
                    . 'Tiket dibuat dengan status open; penjadwalan kunjungan ditulis di keterangan, '
                    . 'karena billing tidak punya kolom jadwal kunjungan tersendiri.',
                'parameters' => ['type' => 'object', 'properties' => [
                    'pelanggan'  => ['type' => 'string', 'description' => 'WAJIB. ID pelanggan atau nomor HP/WA terdaftar.'],
                    'judul'      => ['type' => 'string', 'description' => 'WAJIB. Ringkas, maksimal 200 karakter, mis. "Internet putus sejak pagi".'],
                    'keterangan' => ['type' => 'string', 'description' => 'Rincian gangguan dan permintaan supervisor, termasuk rencana kunjungan bila ada, mis. "Jadwalkan kunjungan besok pagi".'],
                    'prioritas'  => ['type' => 'string', 'description' => 'Opsional: low, medium, high, atau critical. Bawaan medium.'],
                ], 'required' => ['pelanggan', 'judul']],
            ],
        ];
    }

    public static function technicianEnabled(): bool { return self::setting('teknisi') === '1'; }

    public static function isAllowedForTechnician(string $name): bool
    {
        return self::isAllowedForRole(self::ROLE_TEKNISI, $name);
    }

    /**
     * Definisi alat peran teknisi. Semua alat pelanggan memakai satu parameter
     * `pelanggan`: ID pelanggan ATAU nomor HP/WA terdaftar. Model diberi tahu
     * di deskripsi bahwa ia harus menanyakan itu dulu, bukan menebak.
     */
    public function technicianDefinitions(): array
    {
        return $this->roleDefinitions(self::ROLE_TEKNISI);
    }

    /**
     * Definisi alat lapangan, TANPA memeriksa saklar peran mana pun.
     *
     * Dipisah dari technicianDefinitions() supaya peran lain bisa memakai
     * definisi yang sama persis. Kalau setiap peran menulis definisinya
     * sendiri, kata-kata parameternya akan menyimpang satu per satu dan model
     * di satu peran akan diberi tahu hal yang berbeda tentang alat yang sama.
     *
     * Penyaringan per peran dilakukan pemanggil.
     */
    private function fieldDefinitions(): array
    {
        $pelanggan = ['type' => 'string', 'description' => 'WAJIB. ID pelanggan (mis. PLG-0001) ATAU nomor HP/WA yang terdaftar di billing. Tanyakan ke teknisi bila belum disebut; jangan menebak.'];
        $def = fn (string $name, string $desc, array $props, array $required) => [
            'type' => 'function',
            'function' => ['name' => $name, 'description' => $desc,
                'parameters' => ['type' => 'object', 'properties' => $props, 'required' => $required]],
        ];
        return [
            $def('cek_pelanggan',
                'Data pelanggan untuk teknisi lapangan: identitas, status layanan, paket, zona/ODP/OLT, PPPoE username, port/ONT/SN di OLT, SN modem, IP. Panggil ini lebih dulu untuk memastikan pelanggan yang dimaksud ada dan benar.',
                ['pelanggan' => $pelanggan], ['pelanggan']),
            $def('status_koneksi_pelanggan',
                'Status koneksi pelanggan sekarang: sesi PPPoE di RADIUS (online/offline, IP, sejak kapan, terakhir terlihat, penyebab putus) dan kondisi ONU di OLT (online/LOS, redaman RX). Pakai untuk pertanyaan "online tidak?", "redaman berapa?".',
                ['pelanggan' => $pelanggan], ['pelanggan']),
            $def('lokasi_pelanggan',
                'Lokasi pelanggan: alamat pemasangan, koordinat GPS, tautan Google Maps, serta ODP (nama, alamat, koordinat, kapasitas terpakai) dan OLT yang melayaninya.',
                ['pelanggan' => $pelanggan], ['pelanggan']),
            $def('foto_pelanggan',
                'Foto rumah dan foto lapangan saat pemasangan (rumah, modem, ODP, hasil ukur redaman, speedtest) berupa tautan gambar. Tidak termasuk foto identitas.',
                ['pelanggan' => $pelanggan], ['pelanggan']),
            $this->coverageToolDefinition(),
            ...(self::sessionRestartEnabled() ? [$def('putus_sesi_pelanggan',
                'PUTUS sesi PPPoE aktif pelanggan di NAS/MikroTik supaya modemnya tersambung ulang dan mengambil profil RADIUS terbaru. '
                . 'Pakai bila sesi terlihat online dan ONU normal tetapi pelanggan tetap tidak bisa internet, atau setelah perubahan paket/isolir. '
                . 'Hanya dijalankan dengan konfirmasi=true; pastikan teknisi memang meminta. Jeda minimal ' . self::SESSION_RESTART_COOLDOWN_MINUTES . ' menit per pelanggan.',
                ['pelanggan' => $pelanggan,
                 'konfirmasi' => ['type' => 'boolean', 'description' => 'WAJIB true. Teknisi sudah meminta sesi pelanggan ini diputus.']],
                ['pelanggan', 'konfirmasi'])] : []),
            ...(self::contractAvailable() ? [$def(self::CONTRACT_STAFF_TOOL,
                'Kontrak berlangganan digital satu pelanggan: nomor kontrak, status (draf, menunggu tanda tangan, sudah ditandatangani, dibatalkan), '
                . 'tanggal tanda tangan, serta link tanda tangan (bila belum ditandatangani) atau link PDF (bila sudah). '
                . 'Kirim link apa adanya, JANGAN mengarang URL.',
                ['pelanggan' => $pelanggan], ['pelanggan'])] : []),
        ];
    }

    /**
     * Definisi alat tiket milik petugas sendiri.
     *
     * Parameternya sengaja TIDAK memuat identitas petugas sama sekali. Pemilik
     * tiket ditentukan dari header X-Pengirim, bukan dari argumen: model yang
     * sedang bicara dengan satu petugas bisa menuliskan nama atau nomor
     * petugas lain, dan kalau gerbang ini menurutinya, satu petugas bisa
     * membaca beban kerja seluruh tim hanya dengan menyebut nama orang.
     */
    private function staffTicketDefinition(): array
    {
        return [
            'type' => 'function',
            'function' => [
                'name' => self::STAFF_TICKET_TOOL,
                'description' => 'Tiket yang DITUGASKAN KE NOMOR PENGIRIM sendiri. Pakai untuk pertanyaan "tiket saya apa saja", "pekerjaan saya hari ini". Tidak bisa dipakai melihat tiket orang lain.',
                'parameters' => ['type' => 'object', 'properties' => [
                    'status' => ['type' => 'string', 'description' => 'Opsional. Saring status tiket, mis. open, in_progress, resolved, closed.'],
                    'limit'  => ['type' => 'integer', 'description' => 'Opsional. Jumlah maksimum tiket, bawaan 10, maksimum 25.'],
                ], 'required' => []],
            ],
        ];
    }

    /**
     * Daftar alat yang boleh dipanggil satu peran petugas. Nama peran yang
     * tidak dikenal mengembalikan daftar kosong, bukan daftar teknisi: di
     * tempat ini "tidak dikenal" datang dari header yang dikirim pihak lain,
     * jadi jawaban paling aman adalah tidak ada alat sama sekali.
     */
    public static function roleTools(string $role): array
    {
        $role  = strtolower(trim($role));
        $tools = match ($role) {
            self::ROLE_TEKNISI  => self::TECHNICIAN_TOOLS,
            self::ROLE_HELPDESK => self::HELPDESK_TOOLS,
            self::ROLE_SALES    => self::SALES_TOOLS,
            self::ROLE_ADMIN    => self::ADMIN_TOOLS,
            default             => [],
        };
        // Kontrak pelanggan hanya ada selama fitur Kontrak terpasang dan aktif;
        // dengan fitur mati, daftar peran persis seperti sebelumnya.
        if ($tools && in_array($role, self::CONTRACT_STAFF_ROLES, true) && self::contractAvailable()) {
            $tools[] = self::CONTRACT_STAFF_TOOL;
        }
        return $tools;
    }

    /** Nama saklar Pengaturan untuk satu peran petugas. */
    private static function roleSettingKey(string $role): ?string
    {
        return match (strtolower(trim($role))) {
            self::ROLE_TEKNISI  => 'teknisi',
            self::ROLE_HELPDESK => 'helpdesk',
            self::ROLE_SALES    => 'sales',
            self::ROLE_ADMIN    => 'admin_staf',
            default             => null,
        };
    }

    /**
     * Peran petugas ini aktif? Default setiap peran MATI, sama seperti
     * supervisor dan teknisi: menyalakannya memperlebar apa yang bisa dibaca
     * kunci layanan, jadi itu harus tindakan sadar seseorang.
     */
    public static function roleEnabled(string $role): bool
    {
        $key = self::roleSettingKey($role);
        return $key !== null && self::setting($key) === '1';
    }

    /**
     * Alat ini boleh dijalankan untuk peran ini? Daftar DAN saklar Pengaturan
     * harus lolos. Dengan saklar mati, peran itu tidak ada sama sekali, seolah
     * fiturnya belum dipasang.
     */
    public static function isAllowedForRole(string $role, string $name): bool
    {
        if ($name === 'putus_sesi_pelanggan' && !self::sessionRestartEnabled()) return false;
        return self::roleEnabled($role) && in_array($name, self::roleTools($role), true);
    }

    /**
     * Katalog alat untuk satu peran petugas: definisi lapangan, definisi dari
     * AiAssistantTools, dan alat tiket, semuanya disaring daftar peran itu.
     *
     * Disusun dari definisi yang sudah ada, bukan ditulis ulang, supaya kata
     * dan parameter satu alat tetap sama di semua peran.
     */
    public function roleDefinitions(string $role): array
    {
        $role = strtolower(trim($role));
        if (!self::roleEnabled($role)) return [];
        $allow = self::roleTools($role);
        if (!$allow) return [];

        $out = [];
        foreach ($this->fieldDefinitions() as $d) {
            if (in_array((string) ($d['function']['name'] ?? ''), $allow, true)) $out[] = $d;
        }
        foreach ($this->tools->definitions() as $d) {
            $name = (string) ($d['function']['name'] ?? '');
            // fieldDefinitions() sudah menang untuk nama yang sama: versinya
            // di sana yang sudah disesuaikan untuk percakapan WhatsApp.
            if (in_array($name, $allow, true) && !$this->hasDefinition($out, $name)) $out[] = $d;
        }
        if (in_array(self::STAFF_TICKET_TOOL, $allow, true)) $out[] = $this->staffTicketDefinition();
        return array_values($out);
    }

    private function hasDefinition(array $defs, string $name): bool
    {
        foreach ($defs as $d) {
            if ((string) ($d['function']['name'] ?? '') === $name) return true;
        }
        return false;
    }

    // ── Membuat tiket dari chat supervisor ──────────────────────────────────

    /**
     * Membuat satu tiket gangguan untuk pelanggan yang disebut.
     *
     * Tiga hal yang menentukan benar atau berbahayanya alat ini:
     *
     *  1. Pelanggan harus ditemukan DAN tunggal. Nomor yang terdaftar pada
     *     beberapa pelanggan dijawab dengan daftar pilihan, bukan ditebak:
     *     tiket yang menempel ke pelanggan salah mengirim teknisi ke rumah
     *     orang lain, dan itu lebih buruk daripada tiket yang gagal dibuat.
     *  2. Pembuatnya dicatat dari nomor pengirim, bukan dari argumen. Billing
     *     mencatat created_by, dan "supervisor mana yang meminta" adalah hal
     *     yang harus bisa ditelusuri setelahnya.
     *  3. Tidak ada penugasan teknisi otomatis dari sini. Menugaskan orang
     *     adalah keputusan yang pantas dibuat di dashboard, tempat beban
     *     kerja setiap teknisi terlihat.
     */
    private function createTicket(array $args, string $sender): array
    {
        $ref = trim((string) ($args['pelanggan'] ?? $args['customer_id'] ?? $args['nomor'] ?? ''));
        $judul = trim((string) ($args['judul'] ?? ''));
        if ($ref === '') {
            return ['error' => 'Sebutkan ID pelanggan atau nomor HP terdaftar pelanggan yang dimaksud.'];
        }
        if ($judul === '') {
            return ['error' => 'Sebutkan judul singkat gangguannya.'];
        }
        $found = $this->findCustomersByRef($ref);
        if (!$found) {
            return ['error' => "Pelanggan '{$ref}' tidak ditemukan. Tiket tidak dibuat."];
        }
        if (count($found) > 1) {
            return [
                'pilih_salah_satu' => array_map(fn ($f) => [
                    'customer_id' => $f['customer']->customer_id,
                    'name'        => $f['customer']->name,
                    'company'     => $f['company'],
                ], $found),
                'catatan' => 'Nomor ini terdaftar pada beberapa pelanggan. Minta supervisor menyebut ID pelanggan yang dimaksud. Tiket BELUM dibuat.',
            ];
        }
        ['customer' => $c, 'company' => $company, 'conn' => $conn] = $found[0];
        self::useCompany($company);

        $prioritas = strtolower(trim((string) ($args['prioritas'] ?? 'medium')));
        if (!in_array($prioritas, ['low', 'medium', 'high', 'critical'], true)) {
            $prioritas = 'medium';
        }
        $keterangan = trim((string) ($args['keterangan'] ?? ''));

        $pembuat = $this->staffByPhone($sender);
        $olehNama = $pembuat[$company]['name'] ?? ($pembuat['a']['name'] ?? $pembuat['b']['name'] ?? '');
        $jejak = 'Dibuat lewat chat MyAsistant oleh supervisor ' . ($olehNama !== '' ? $olehNama : $sender) . '.';
        $deskripsi = trim($keterangan . "\n\n" . $jejak);

        try {
            $t = new Ticket();
            $t->setConnection($conn);
            $t->ticket_number = Ticket::generateNumber();
            $t->type          = 'gangguan';
            $t->customer_id   = $c->id;
            $t->reseller_id   = $c->reseller_id ?? null;
            $t->title         = mb_substr($judul, 0, 200);
            $t->description   = $deskripsi;
            $t->priority      = $prioritas;
            $t->status        = 'open';
            if (isset($pembuat[$company]['id'])) {
                $t->created_by = $pembuat[$company]['id'];
            }
            $t->save();
        } catch (\Throwable $e) {
            report($e);
            return ['error' => 'Tiket gagal dibuat. Coba lagi lewat dashboard.'];
        }

        return [
            'ok'        => true,
            'tiket'     => $t->ticket_number,
            'status'    => $t->status,
            'prioritas' => $t->priority,
            'pelanggan' => ['customer_id' => $c->customer_id, 'nama' => $c->name],
            'catatan'   => 'Tiket dibuat dengan status open dan BELUM ditugaskan ke teknisi. '
                         . 'Penugasan dan penjadwalan kunjungan dilakukan dari dashboard billing.',
        ];
    }

    // ── Tiket milik petugas ─────────────────────────────────────────────────

    /**
     * Bentuk-bentuk satu nomor yang mungkin tersimpan di kolom phone.
     * Mengikuti pola yang sudah dipakai pencarian pelanggan.
     */
    private static function phoneVariants(string $sender): array
    {
        $phone = self::normalizeSender($sender);
        if ($phone === '' || preg_match('/^\d{9,15}$/', $phone) !== 1) return [];
        return array_values(array_unique(array_filter([
            $phone,
            '0' . substr($phone, 2),
            '+' . $phone,
            trim($sender),
        ])));
    }

    /**
     * Petugas internal di balik satu nomor WhatsApp, DI SETIAP PERUSAHAAN
     * tempat nomor itu terdaftar. Kuncinya huruf perusahaan ('a'/'b').
     *
     * Dicari per koneksi, bukan sekali lalu id-nya dipakai di mana-mana.
     * Setiap database perusahaan punya tabel users sendiri, dan di sana id
     * yang sama bisa milik ORANG YANG BERBEDA. Jadi yang membawa identitas
     * antar perusahaan adalah nomor teleponnya, bukan id barisnya. Memakai id
     * dari satu perusahaan untuk membaca penugasan di perusahaan lain akan
     * memunculkan tiket orang lain, tanpa galat apa pun yang menandainya.
     */
    private function staffByPhone(string $sender): array
    {
        $variants = self::phoneVariants($sender);
        if (!$variants) return [];
        $out = [];
        foreach (self::companies() as $conn => $company) {
            $u = User::on($conn)
                ->whereIn('phone', $variants)
                ->where('is_active', 1)
                ->select(['id', 'name', 'phone'])
                ->first();
            if ($u) {
                $out[$company] = ['id' => (int) $u->id, 'name' => (string) $u->name, 'phone' => (string) $u->phone];
            }
        }
        return $out;
    }

    /**
     * Tiket yang DITUGASKAN ke nomor pengirim sendiri, di KEDUA perusahaan.
     *
     * Petugas di sini memang melayani dua perusahaan, jadi daftarnya
     * digabung dan setiap tiket diberi label perusahaannya supaya petugas
     * tahu ia sedang melihat yang mana.
     *
     * Dua hal yang menentukan benar atau salahnya alat ini:
     *
     *  1. Pemiliknya dari $sender, bukan dari $args. Model tidak punya cara
     *     menyebut petugas lain, karena identitas petugas tidak ada di
     *     parameternya sama sekali.
     *  2. Identitas dicari ULANG di setiap perusahaan lewat nomor telepon.
     *     Setiap database perusahaan punya tabel users sendiri, dan id yang
     *     sama di sana bisa milik orang yang berbeda; memakai id perusahaan A
     *     untuk membaca penugasan di perusahaan B akan memunculkan tiket
     *     orang lain tanpa satu pun galat yang menandainya. Pivot juga dibaca
     *     dengan nama koneksi yang eksplisit, bukan lewat relasi Eloquent,
     *     yang pernah salah koneksi untuk alasan yang sama.
     */
    private function staffTickets(string $sender, array $args): array
    {
        $akun = $this->staffByPhone($sender);
        if (!$akun) {
            return ['error' => 'Nomor ini tidak terdaftar sebagai petugas di billing, atau akunnya tidak aktif.'];
        }

        $limit  = (int) ($args['limit'] ?? 10);
        $limit  = max(1, min(25, $limit ?: 10));
        $status = strtolower(trim((string) ($args['status'] ?? '')));

        $nama    = '';
        $nomor   = '';
        $tiket   = [];
        $gagal   = [];
        foreach (self::companies() as $conn => $company) {
            if (!isset($akun[$company])) continue;
            $me    = $akun[$company];
            $nama  = $nama ?: $me['name'];
            $nomor = $nomor ?: $me['phone'];
            try {
                self::useCompany($company);
                // user_id diambil dari baris users di koneksi INI, bukan dari
                // perusahaan lain. Inilah satu baris yang membedakan "tiket
                // saya di dua perusahaan" dari "tiket orang lain yang id-nya
                // kebetulan sama".
                $ids = DB::connection($conn)->table('ticket_technicians')
                    ->where('user_id', $me['id'])->pluck('ticket_id')->all();
                if (!$ids) continue;
                $q = Ticket::on($conn)->with(['customer:id,customer_id,name', 'complaintType:id,name'])
                    ->whereIn('id', $ids);
                if ($status !== '') $q->where('status', $status);
                $rows = $q->orderByRaw("FIELD(status,'open','in_progress','resolved','closed')")
                    ->orderByDesc('id')->limit($limit)->get();
                foreach ($rows as $t) {
                    $c = $t->customer;
                    $tiket[] = array_filter([
                        'id'         => $t->ticket_number ?: ('#' . $t->id),
                        'perusahaan' => strtoupper($company),
                        'status'     => $t->status,
                        'jenis'      => $t->complaintType->name ?? $t->type,
                        'judul'      => $t->title,
                        'pelanggan'  => $c ? ['customer_id' => $c->customer_id, 'nama' => $c->name] : null,
                        'dibuat'     => optional($t->created_at)->format('Y-m-d H:i'),
                        'selesai'    => optional($t->resolved_at)->format('Y-m-d H:i'),
                        // Catatan teknisi dipotong: daftar ini dibacakan
                        // sekaligus, dan catatan panjang akan menenggelamkan
                        // tiket lain di jawabannya.
                        'catatan_terakhir' => $t->technician_notes
                            ? mb_strimwidth((string) $t->technician_notes, 0, 160, '…') : null,
                    ], fn ($v) => $v !== null && $v !== '');
                }
            } catch (\Throwable $e) {
                // Satu perusahaan tidak terbaca tidak boleh menghapus daftar
                // dari perusahaan lain; yang gagal disebutkan apa adanya.
                report($e);
                $gagal[] = strtoupper($company);
            }
        }

        // Batas berlaku untuk daftar gabungan, bukan per perusahaan.
        $status_urut = ['open' => 0, 'in_progress' => 1, 'resolved' => 2, 'closed' => 3];
        usort($tiket, fn ($a, $b) => ($status_urut[$a['status']] ?? 9) <=> ($status_urut[$b['status']] ?? 9)
            ?: strcmp((string) ($b['dibuat'] ?? ''), (string) ($a['dibuat'] ?? '')));
        $tiket = array_slice($tiket, 0, $limit);

        $petugas = ['nama' => $nama, 'nomor' => $nomor,
                    'perusahaan' => array_map('strtoupper', array_keys($akun))];
        $catatan = 'Hanya tiket yang ditugaskan ke nomor pengirim, dari semua perusahaan tempat nomor ini terdaftar. '
                 . 'Alamat lengkap dan nomor HP pelanggan tidak disertakan; pakai lokasi_pelanggan dengan ID pelanggan di daftar ini bila perlu.';
        if ($gagal) {
            $catatan .= ' Data perusahaan ' . implode(', ', $gagal) . ' tidak bisa dibaca saat ini, jadi daftar ini mungkin belum lengkap.';
        }
        if (!$tiket) {
            $catatan = 'Tidak ada tiket yang ditugaskan ke nomor ini.' . ($gagal ? ' Data perusahaan ' . implode(', ', $gagal) . ' tidak bisa dibaca.' : '');
        }
        return ['petugas' => $petugas, 'jumlah' => count($tiket), 'tiket' => $tiket, 'catatan' => $catatan];
    }

    /** Batas layanan yang dikembalikan sekaligus bila pengirim punya beberapa layanan. */
    public const MAX_SERVICES = 5;

    /**
     * Definisi alat yang diizinkan, format identik dengan AiAssistantTools::definitions()
     * (OpenAI function calling). Deskripsi & parameter `get_customer` DITIMPA: lewat
     * integrasi pelanggan dikenali dari nomor pengirim, jadi model TIDAK boleh
     * meminta ID pelanggan — definisi asli menandai customer_id wajib sehingga
     * model selalu menanyakannya.
     */
    public function definitions(): array
    {
        return array_values(array_map(function (array $d) {
            if (($d['function']['name'] ?? '') === 'get_customer') {
                $d['function']['description'] = 'Ambil data pelanggan yang sedang chat (status layanan, paket, tagihan & 5 invoice terakhir). '
                    . 'Pelanggan dikenali OTOMATIS dari nomor WhatsApp pengirim — JANGAN minta ID pelanggan. '
                    . 'Panggil tanpa argumen. Jika pengirim punya beberapa layanan, semua dikembalikan di "layanan".';
                $d['function']['parameters'] = [
                    'type'       => 'object',
                    'properties' => [
                        'customer_id' => ['type' => 'string', 'description' => 'Opsional. Hanya untuk memilih SATU layanan bila pengirim punya beberapa; kosongkan bila tidak perlu.'],
                    ],
                    'required'   => [],
                ];
            }
            return $d;
        }, array_filter(
            [...$this->tools->definitions(), ...$this->ownDefinitions()],
            fn (array $d) => self::isAllowed((string) ($d['function']['name'] ?? ''))
        )));
    }

    /** Definisi alat milik gerbang (format OpenAI function calling, sama dengan AiAssistantTools). */
    private function ownDefinitions(): array
    {
        $cid = ['type' => 'string', 'description' => 'Opsional. Hanya untuk memilih SATU layanan bila pengirim punya beberapa; kosongkan bila tidak perlu.'];
        $fn = fn (string $name, string $desc, array $props = []) => ['type' => 'function', 'function' => [
            'name' => $name, 'description' => $desc,
            'parameters' => ['type' => 'object', 'properties' => (object) $props, 'required' => []],
        ]];
        return [
            $fn('tagihan_saya',
                'Tunggakan pelanggan yang sedang chat: total yang harus dibayar dan daftar invoice belum lunas '
                . '(periode, jatuh tempo, sisa) beserta link pembayaran tiap invoice. Pelanggan dikenali OTOMATIS dari '
                . 'nomor WhatsApp pengirim — JANGAN minta ID pelanggan. Panggil tanpa argumen.',
                ['customer_id' => $cid]),
            $fn('riwayat_pembayaran',
                'Invoice yang SUDAH DIBAYAR (lunas) milik pelanggan yang sedang chat: periode, jumlah, tanggal & metode '
                . 'bayar, link invoice/kuitansi. Terbaru dulu. Pelanggan dikenali OTOMATIS dari nomor pengirim — JANGAN minta ID.',
                ['customer_id' => $cid, 'limit' => ['type' => 'integer', 'description' => 'Jumlah invoice (default 6, maks 24)']]),
            $fn('link_pembayaran',
                'Link pembayaran online (DOKU: QRIS, VA, e-wallet) untuk invoice belum lunas milik pelanggan yang sedang chat. '
                . 'Tanpa nomor invoice → invoice belum lunas TERLAMA. Kirim link apa adanya ke pelanggan, JANGAN mengarang URL. '
                . 'Pelanggan dikenali OTOMATIS dari nomor pengirim — JANGAN minta ID.',
                ['customer_id' => $cid, 'invoice_number' => ['type' => 'string', 'description' => 'Opsional. Nomor invoice tertentu milik pelanggan.']]),
            $fn('tiket_saya',
                'Tiket gangguan/keluhan milik pelanggan yang sedang chat: nomor tiket, judul, jenis gangguan, status '
                . '(beserta penjelasan singkat), tanggal dibuat/selesai, dan perkembangan terakhir dari petugas. '
                . 'Terbaru dulu, maksimal 10. Pakai untuk pertanyaan seperti "laporan gangguan saya sudah diproses belum?". '
                . 'Pelanggan dikenali OTOMATIS dari nomor WhatsApp pengirim — JANGAN minta ID pelanggan. Panggil tanpa argumen.',
                ['customer_id' => $cid]),
            $fn('status_koneksi_saya',
                'Status koneksi internet pelanggan yang sedang chat SAAT INI: apakah sesi PPPoE-nya aktif di server '
                . 'RADIUS (sejak kapan, IP, kapan terakhir terlihat, penyebab putus terakhir) dan apakah perangkat '
                . 'ONU/modem fiber di rumahnya terpantau hidup di OLT (beserta redaman). Pakai untuk pertanyaan '
                . 'seperti "internet saya mati", "kenapa tidak bisa connect?", "sudah bayar tapi belum nyala". '
                . 'PENTING: "bisa_dicek": false berarti sistem BELUM BISA memeriksa (server tidak terjangkau, '
                . 'pemantauan belum aktif, atau data perangkat belum ditautkan) — itu BUKAN berarti koneksi mati. '
                . 'Pada keadaan itu katakan "belum bisa kami cek dari sistem", JANGAN katakan sambungan pelanggan '
                . 'sedang putus. Pelanggan dikenali OTOMATIS dari nomor WhatsApp pengirim — JANGAN minta ID '
                . 'pelanggan. Panggil tanpa argumen.',
                ['customer_id' => $cid]),
            $fn('putus_sesi_saya',
                'Putus sesi PPPoE pelanggan yang sedang chat supaya modemnya tersambung ulang ke jaringan (segarkan sesi). '
                . 'Pakai HANYA bila status_koneksi_saya menunjukkan sesi ONLINE dan ONU normal, tetapi pelanggan tetap '
                . 'tidak bisa internet, dan pelanggan SUDAH SETUJU sesi disegarkan (internet terputus sebentar, 1-2 menit). '
                . 'Panggil dengan konfirmasi=true hanya setelah pelanggan menyetujui; tanpa persetujuan jangan dipanggil. '
                . 'Setelah berhasil, minta pelanggan menunggu 1-2 menit; bila masih belum bisa, sarankan matikan modem '
                . '10 detik lalu nyalakan, dan bila tetap gagal buatkan laporan gangguan. Jeda minimal '
                . self::SESSION_RESTART_COOLDOWN_MINUTES . ' menit antar pemutusan. Pelanggan dikenali OTOMATIS dari nomor pengirim.',
                ['customer_id' => $cid,
                 'konfirmasi'  => ['type' => 'boolean', 'description' => 'WAJIB true. Pelanggan sudah menyetujui sesinya disegarkan.']]),
            // ── Fitur opsional; disaring isAllowed() di definitions(). ──
            $fn(self::CONTRACT_TOOL,
                'Kontrak berlangganan digital milik pelanggan yang sedang chat: nomor kontrak, status (draf, menunggu '
                . 'tanda tangan, sudah ditandatangani, dibatalkan), tanggal tanda tangan, serta link tanda tangan online '
                . '(bila belum ditandatangani) atau link unduh PDF (bila sudah). Pakai untuk pertanyaan seperti "kontrak saya '
                . 'mana?", "mau tanda tangan kontrak", "minta salinan kontrak". Kirim link apa adanya, JANGAN mengarang URL. '
                . 'Pelanggan dikenali OTOMATIS dari nomor WhatsApp pengirim — JANGAN minta ID pelanggan. Panggil tanpa argumen.',
                ['customer_id' => $cid]),
            $fn('link_pendaftaran',
                'Link formulir pendaftaran pemasangan baru (online, bisa diisi sendiri dari HP) beserta daftar paket aktif '
                . '(nama, kecepatan, harga per bulan). Pakai untuk CALON pelanggan yang ingin pasang / berlangganan / '
                . 'menanyakan cara daftar. Boleh dipanggil walau nomor pengirim belum terdaftar. Kirim link apa adanya, '
                . 'JANGAN mengarang URL. Panggil tanpa argumen.'),
            $fn('status_pendaftaran',
                'Status pendaftaran pemasangan baru yang diajukan dari nomor WhatsApp pengirim ini: tahap saat ini '
                . '(mis. diterima, survei, dijadwalkan, terpasang), urutan tahapnya, dan link untuk melacak sendiri. '
                . 'Pakai untuk pertanyaan seperti "pendaftaran saya sudah sampai mana?", "kapan dipasang?". Hanya membaca '
                . 'pendaftaran atas nomor pengirim sendiri; tidak bisa mengecek pendaftaran nomor lain. Boleh dipanggil walau '
                . 'nomor pengirim belum terdaftar sebagai pelanggan. Panggil tanpa argumen.'),
        ];
    }

    // ── Calon pelanggan: link & status pendaftaran ──────────────────────────

    /**
     * Jalankan alat calon pelanggan. Tidak ada pelanggan yang dicocokkan:
     * link_pendaftaran tidak menyentuh data siapa pun, dan status_pendaftaran
     * berlingkup NOMOR PENGIRIM — $args sengaja diabaikan seluruhnya, jadi
     * model tidak punya cara menyebut nomor orang lain.
     *
     * @return array{status:int, company:?string, customer_id:?string, result:array}
     */
    public function executePublic(string $name, array $args, string $sender): array
    {
        if (!self::isPublicTool($name)) {
            throw new \InvalidArgumentException("Alat '{$name}' tidak diizinkan.");
        }
        $result = match ($name) {
            'link_pendaftaran'   => $this->signupLink(),
            'status_pendaftaran' => $this->signupStatus($sender),
        };
        return ['status' => 200, 'company' => null, 'customer_id' => null, 'result' => $result];
    }

    /** URL formulir pendaftaran publik. */
    private function signupFormUrl(): string
    {
        return $this->safeUrl(fn () => route('signup.form')) ?? url('/daftar');
    }

    private function signupLink(): array
    {
        $paket = [];
        try {
            // Pendaftaran publik dipin ke perusahaan A (InstallationRequest
            // tinggal di koneksi `mysql`), jadi katalognya juga dari A. Paket
            // mitra (reseller) dan paket tersembunyi tidak ditawarkan ke umum.
            $q = \App\Models\Package::on(CompanyContext::CONNECTION_A)
                ->where('is_active', true)->where('is_hidden', false)->whereNull('reseller_id')
                ->orderBy('price')->limit(20);
            foreach ($q->get(['id', 'name', 'price', 'speed_limit', 'speed_download', 'billing_cycle']) as $p) {
                $paket[] = array_filter([
                    'nama'       => $p->name,
                    // speed_download tersimpan dalam Kbps (lihat Package::speed_label / MikrotikService).
                    'kecepatan'  => $p->speed_limit ?: ($p->speed_download
                        ? ((int) $p->speed_download >= 1024 ? round($p->speed_download / 1024, 1) . ' Mbps' : (int) $p->speed_download . ' Kbps')
                        : null),
                    'harga'      => (float) $p->price,
                    'harga_teks' => self::rupiah($p->price),
                    'siklus'     => $p->billing_cycle,
                ], fn ($v) => $v !== null && $v !== '');
            }
        } catch (\Throwable $e) {
            report($e);
        }
        return [
            'link_pendaftaran' => $this->signupFormUrl(),
            'jumlah_paket'     => count($paket),
            'paket'            => $paket,
            'catatan'          => 'Kirim link pendaftaran apa adanya. Calon pelanggan mengisi nama, alamat, titik lokasi, dan '
                                . 'paket di formulir itu; jangkauan lokasinya dicek otomatis di sana. '
                                . ($paket ? 'Harga paket dari data billing, jangan diubah.' : 'Daftar paket belum bisa dibaca; minta calon pelanggan melihatnya di formulir.'),
        ];
    }

    /**
     * Pendaftaran TERAKHIR atas nomor pengirim. Yang dikembalikan sengaja
     * sempit: tahap, urutan tahap, paket, dan link lacak — tanpa alamat,
     * NIK, foto, atau catatan internal, karena nomor WhatsApp bukan bukti
     * bahwa yang chat adalah orang yang mengisi formulir.
     */
    private function signupStatus(string $sender): array
    {
        $variants = self::phoneVariants($sender);
        if (!$variants) {
            return ['error' => 'Nomor pengirim tidak dikenali, status pendaftaran tidak bisa dicari.'];
        }
        // Nomor di formulir disimpan seperti diketik: 08…, +62…, kadang dengan
        // spasi/tanda hubung. Bentuk tanpa pemisah dibandingkan juga.
        $bare = array_values(array_unique(array_map(fn ($v) => ltrim($v, '+'), $variants)));
        try {
            $req = \App\Models\InstallationRequest::query()
                ->where(function ($w) use ($variants, $bare) {
                    $w->whereIn('whatsapp', $variants)
                      ->orWhereIn(DB::raw("REPLACE(REPLACE(REPLACE(REPLACE(whatsapp, ' ', ''), '-', ''), '.', ''), '+', '')"), $bare);
                })
                ->with('package:id,name')
                ->latest('id')
                ->first();
        } catch (\Throwable $e) {
            report($e);
            return ['error' => 'Data pendaftaran tidak bisa dibaca saat ini.'];
        }
        if (!$req) {
            return [
                'ditemukan'        => false,
                'catatan'          => 'Belum ada pendaftaran pemasangan atas nomor WhatsApp ini. Bila ia mendaftar dengan nomor lain, '
                                    . 'minta ia membuka link lacak yang dikirim saat mendaftar. Bila belum mendaftar, tawarkan link pendaftaran.',
                'link_pendaftaran' => $this->signupFormUrl(),
            ];
        }

        $svc = \App\Services\Signup\SignupService::class;
        $timeline = [];
        foreach ((array) (self::featureCall($svc, 'timeline', [$req]) ?? []) as $step) {
            if (!is_array($step)) continue;
            $timeline[] = [
                'kunci'   => (string) ($step['key'] ?? ''),
                'tahap'   => (string) ($step['label'] ?? $step['key'] ?? ''),
                'selesai' => (bool) ($step['done'] ?? false),
                'waktu'   => self::waktu($step['at'] ?? null),
            ];
        }
        $tahap = $this->signupStageLabel(self::featureCall($svc, 'currentStage', [$req]), $timeline);
        $track = self::featureCall($svc, 'trackUrl', [$req]);

        return array_filter([
            'ditemukan'     => true,
            'nama'          => $req->name,
            'paket'         => $req->package?->name,
            'tanggal_daftar' => self::waktu($req->created_at),
            'tahap'         => $tahap,
            'timeline'      => array_map(fn ($t) => array_diff_key($t, ['kunci' => 1]), $timeline),
            'link_lacak'    => is_string($track) && $track !== '' ? $track : null,
            'catatan'       => 'Sampaikan tahap saat ini dan langkah berikutnya dari timeline. Kirim link lacak apa adanya bila ada. '
                             . 'Jadwal pasti ditentukan tim kami; jangan menjanjikan tanggal yang tidak ada di data.',
        ], fn ($v) => $v !== null && $v !== '' && $v !== []);
    }

    /**
     * Label tahap dari SignupService::currentStage(), apa pun bentuknya:
     * array (label/key), string kunci tahap (dicocokkan ke timeline), atau
     * string label. Tanpa jawaban sama sekali: tahap terakhir yang selesai.
     */
    private function signupStageLabel(mixed $stage, array $timeline): ?string
    {
        if (is_array($stage)) {
            $stage = $stage['label'] ?? $stage['key'] ?? null;
        }
        if (is_string($stage) && $stage !== '') {
            foreach ($timeline as $t) {
                if ($t['kunci'] === $stage) return $t['tahap'];
            }
            return $stage;
        }
        $last = null;
        foreach ($timeline as $t) {
            if ($t['selesai']) $last = $t['tahap'];
        }
        return $last;
    }

    // ── Kontrak digital ─────────────────────────────────────────────────────

    /**
     * Ringkasan kontrak digital satu pelanggan. Pemanggil sudah memastikan
     * pelanggan itu milik pengirim (kontrak_saya) atau disebut petugas
     * (kontrak_pelanggan), dan sudah memanggil useCompany().
     *
     * Link tanda tangan untuk kontrak `draft` dan `sent`: isi kontrak sudah
     * dibekukan (body_snapshot) saat dibuat, dan draf = kontrak yang disiapkan
     * tanpa WA (mis. dari HP teknisi) yang tetap bisa ditandatangani
     * (Contract::isSignable). Kontrak `void` tidak berlaku lagi. Link PDF hanya
     * untuk kontrak `signed`.
     */
    private function contractInfo(Customer $c): array
    {
        $cls = \App\Support\Features\Contract::class;
        if (!self::contractAvailable()) {
            return ['error' => 'Fitur kontrak digital belum aktif.'];
        }
        $contract = self::featureCall($cls, 'forCustomer', [$c]);
        if (!is_object($contract)) {
            return [
                'ada_kontrak' => false,
                'catatan'     => 'Belum ada kontrak digital untuk layanan ini. Sampaikan bahwa tim kami akan mengirimkannya bila diperlukan; jangan mengarang link.',
            ];
        }

        $status = $contract->status ?? '';
        if ($status instanceof \BackedEnum) $status = $status->value;
        $status = is_scalar($status) ? strtolower((string) $status) : '';
        $label  = self::featureCall($cls, 'statusLabel', [$contract])
            ?? self::featureCall($cls, 'statusLabel', [$status])
            ?? self::objectCall($contract, 'statusLabel')
            ?? match ($status) {
                'draft'  => 'Draf (sedang disiapkan)',
                'sent'   => 'Menunggu tanda tangan',
                'signed' => 'Sudah ditandatangani',
                'void'   => 'Dibatalkan',
                default  => $status,
            };
        $url = function (string $method) use ($cls, $contract): ?string {
            $u = self::featureCall($cls, $method, [$contract]) ?? self::objectCall($contract, $method);
            return is_string($u) && $u !== '' ? $u : null;
        };

        $out = [
            'ada_kontrak'          => true,
            'nomor'                => $contract->number ?? null,
            'status'               => $status,
            'status_label'         => is_string($label) ? $label : $status,
            'tanggal_tanda_tangan' => self::waktu($contract->signed_at ?? null),
        ];
        switch ($status) {
            case 'signed':
                $out['link_pdf'] = $url('pdfUrl');
                $out['catatan']  = 'Kontrak sudah ditandatangani. Kirim link PDF bila pelanggan minta salinannya.';
                break;
            case 'sent':
            case 'draft':
                $out['link_tanda_tangan'] = $url('signUrl');
                $out['catatan'] = 'Kontrak menunggu tanda tangan. Kirim link tanda tangan apa adanya; pelanggan membaca lalu menandatangani dari HP.';
                break;
            case 'void':
                $out['catatan'] = 'Kontrak ini sudah dibatalkan dan tidak berlaku. Bila pelanggan butuh kontrak baru, sampaikan tim kami akan menindaklanjuti.';
                break;
        }
        return array_filter($out, fn ($v) => $v !== null && $v !== '');
    }

    /**
     * Normalkan nomor pengirim dari berbagai bentuk: 08…, 628…, +62 …, JID WhatsApp
     * "628…@s.whatsapp.net" atau dengan sufiks perangkat "628…:12@s.whatsapp.net".
     */
    public static function normalizeSender(?string $raw): string
    {
        $raw = (string) $raw;
        if (str_contains($raw, '@')) $raw = strstr($raw, '@', true);
        if (str_contains($raw, ':')) $raw = strstr($raw, ':', true);
        return Customer::normalizePhoneNumber($raw);
    }

    /**
     * Jalankan alat yang diizinkan atas nama pengirim. $owned = pelanggan milik
     * pengirim (senderCustomers(), tidak boleh kosong). Perusahaan diambil dari
     * pelanggan sasaran, BUKAN dari X-Company, agar tidak bisa salah perusahaan.
     *
     * @return array{status:int, company:?string, customer_id:?string, result:array}
     */
    /**
     * Alat peran teknisi. Berbeda dari supervisor, hampir semuanya berlingkup
     * SATU pelanggan yang disebut; pelanggan dicari lewat ID atau nomor HP
     * terdaftar di kedua perusahaan, dan bila tidak ketemu jawabannya adalah
     * error yang jelas, bukan data pelanggan lain yang mirip.
     */
    public function executeForTechnician(string $name, array $args = [], string $sender = ''): array
    {
        return $this->executeForRole(self::ROLE_TEKNISI, $name, $args, $sender);
    }

    /**
     * Jalankan satu alat untuk peran petugas.
     *
     * $sender adalah nomor WhatsApp pengirim, diisi controller dari header
     * X-Pengirim. Ia WAJIB untuk alat yang berlingkup pengirim sendiri
     * (tiket_petugas) dan diabaikan oleh alat lain, yang berlingkup pelanggan
     * yang disebut di $args.
     */
    public function executeForRole(string $role, string $name, array $args = [], string $sender = ''): array
    {
        $role = strtolower(trim($role));
        if (!self::isAllowedForRole($role, $name)) {
            throw new \InvalidArgumentException("Alat '{$name}' tidak diizinkan untuk peran {$role}.");
        }
        // Alat berlingkup pengirim sendiri: tidak ada pelanggan yang disebut.
        if ($name === self::STAFF_TICKET_TOOL) {
            if (trim($sender) === '') {
                return ['status' => 200, 'company' => null, 'customer_id' => null,
                        'result' => ['error' => 'Nomor pengirim tidak diketahui, tiket tidak bisa dicari.']];
            }
            return ['status' => 200, 'company' => null, 'customer_id' => null,
                    'result' => $this->staffTickets($sender, $args)];
        }
        // Jangkauan sudah membaca semua perusahaan di dalam CoverageService,
        // jadi ia TIDAK ikut sapuan per perusahaan di bawah.
        if ($name === 'cek_coverage') {
            return ['status' => 200, 'company' => null, 'customer_id' => null,
                    'result' => $this->technicianCoverage($args)];
        }
        // Alat yang membaca perangkat jaringan, bukan satu pelanggan. Jalurnya
        // sama dengan supervisor: dibaca per perusahaan.
        if (in_array($name, self::NETWORK_TOOLS, true)) {
            $per = [];
            foreach (self::companies() as $company) {
                try {
                    self::useCompany($company);
                    $per[$company] = $this->tools->execute($name, []);
                } catch (\Throwable $e) {
                    report($e);
                    $per[$company] = ['error' => 'Data perusahaan ' . strtoupper($company) . ' tidak bisa dibaca.'];
                }
            }
            return ['status' => 200, 'company' => null, 'customer_id' => null, 'result' => ['per_perusahaan' => $per]];
        }
        // Katalog umum, tidak menyentuh data pelanggan mana pun.
        if ($name === 'list_packages') {
            $out = [];
            foreach (self::companies() as $company) {
                try {
                    self::useCompany($company);
                    $out[$company] = $this->tools->execute($name, []);
                } catch (\Throwable $e) {
                    report($e);
                    $out[$company] = ['error' => 'Katalog perusahaan ' . strtoupper($company) . ' tidak bisa dibaca.'];
                }
            }
            return ['status' => 200, 'company' => null, 'customer_id' => null, 'result' => ['per_perusahaan' => $out]];
        }
        if ($name === 'cek_coverage') {
            return ['status' => 200, 'company' => null, 'customer_id' => null, 'result' => $this->technicianCoverage($args)];
        }
        $ref = trim((string) ($args['pelanggan'] ?? $args['customer_id'] ?? $args['nomor'] ?? ''));
        if ($ref === '') {
            return ['status' => 200, 'company' => null, 'customer_id' => null,
                    'result' => ['error' => 'Sebutkan ID pelanggan atau nomor HP terdaftar pelanggan yang dimaksud.']];
        }
        $found = $this->findCustomersByRef($ref);
        if (!$found) {
            return ['status' => 200, 'company' => null, 'customer_id' => null,
                    'result' => ['error' => "Pelanggan '{$ref}' tidak ditemukan. Pastikan ID pelanggan atau nomor HP terdaftar sudah benar."]];
        }
        if (count($found) > 1) {
            return ['status' => 200, 'company' => null, 'customer_id' => null, 'result' => [
                'pilih_salah_satu' => array_map(fn ($f) => ['customer_id' => $f['customer']->customer_id, 'name' => $f['customer']->name,
                    'address' => $f['customer']->installation_address ?: $f['customer']->address, 'company' => $f['company']], $found),
                'catatan' => 'Nomor ini terdaftar pada beberapa pelanggan. Minta petugas menyebut ID pelanggan yang dimaksud.',
            ]];
        }
        ['customer' => $c, 'company' => $company, 'conn' => $conn] = $found[0];
        self::useCompany($company);
        $result = match ($name) {
            'cek_pelanggan'            => $this->technicianProfile($c, $company),
            'status_koneksi_pelanggan' => ['pelanggan' => $this->technicianIdentity($c, $company)] + $this->connectionStatus($c),
            'lokasi_pelanggan'         => $this->technicianLocation($c, $company),
            'foto_pelanggan'           => $this->technicianPhotos($c, $company),
            'putus_sesi_pelanggan'     => ['pelanggan' => $this->technicianIdentity($c, $company)] + $this->restartSession($c, $args),
            self::CONTRACT_STAFF_TOOL  => ['pelanggan' => $this->technicianIdentity($c, $company)] + $this->contractInfo($c),
            default                    => ['error' => 'Alat tidak dikenal.'],
        };
        return ['status' => 200, 'company' => $company, 'customer_id' => $c->customer_id, 'result' => $result];
    }

    /**
     * Pelanggan menurut ID pelanggan (persis, tanpa peduli huruf besar) atau
     * nomor HP/WA terdaftar, di semua perusahaan.
     *
     * @return array<int, array{customer: Customer, company: string, conn: string}>
     */
    private function findCustomersByRef(string $ref): array
    {
        $out   = [];
        $phone = self::normalizeSender($ref);
        $looksLikePhone = $phone !== '' && preg_match('/^\d{9,15}$/', $phone) === 1 && preg_match('/[a-zA-Z]/', $ref) !== 1;
        foreach (self::companies() as $conn => $company) {
            try {
                $q = Customer::on($conn)->with(['package:id,name', 'zone:id,name', 'odp', 'oltDevice:id,name,host']);
                $q->where(function ($w) use ($ref, $phone, $looksLikePhone) {
                    $w->whereRaw('LOWER(customer_id) = ?', [mb_strtolower($ref)]);
                    if ($looksLikePhone) {
                        $w->orWhere('whatsapp', $phone)->orWhere('phone', $phone)
                          ->orWhere('whatsapp', '0' . substr($phone, 2))->orWhere('phone', '0' . substr($phone, 2));
                    }
                });
                foreach ($q->limit(self::MAX_SERVICES)->get() as $c) {
                    $out[] = ['customer' => $c, 'company' => $company, 'conn' => $conn];
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }
        return $out;
    }

    private function technicianIdentity(Customer $c, string $company): array
    {
        return [
            'company'        => $company,
            'customer_id'    => $c->customer_id,
            'name'           => $c->name,
            'status'         => $c->status,
            'service_status' => $c->service_status,
            'package'        => $c->package?->name,
            'zone'           => $c->zone?->name,
            'odp'            => $c->odp?->name,
            'olt'            => $c->oltDevice?->name,
        ];
    }

    private function technicianProfile(Customer $c, string $company): array
    {
        return $this->technicianIdentity($c, $company) + [
            'whatsapp'          => $c->whatsapp,
            'address'           => $c->address,
            'installation_address' => $c->installation_address,
            'join_date'         => $c->join_date,
            'connection_type'   => $c->connection_type,
            'pppoe_username'    => $c->pppoe_username,
            'ip_address'        => $c->ip_address,
            'use_radius'        => (bool) $c->use_radius,
            'olt_port'          => $c->olt_port,
            'olt_ont_id'        => $c->olt_ont_id,
            'olt_sn'            => $c->olt_sn,
            'modem_sn'          => $c->modem_sn,
            'vlan'              => $c->vlan,
            'catatan'           => $c->notes,
        ];
    }

    private function technicianLocation(Customer $c, string $company): array
    {
        $odp = $c->odp;
        return [
            'pelanggan'   => $this->technicianIdentity($c, $company),
            'alamat'      => $c->installation_address ?: $c->address,
            'latitude'    => $c->latitude,
            'longitude'   => $c->longitude,
            'maps_url'    => $c->maps_share_url,
            'odp'         => $odp ? [
                'name' => $odp->name, 'address' => $odp->address,
                'latitude' => $odp->latitude, 'longitude' => $odp->longitude,
                'maps_url' => ($odp->latitude && $odp->longitude) ? 'https://maps.google.com/?q=' . $odp->latitude . ',' . $odp->longitude : null,
                'capacity' => $odp->capacity, 'used' => $odp->used_capacity,
            ] : null,
            'olt'         => $c->oltDevice ? ['name' => $c->oltDevice->name, 'host' => $c->oltDevice->host] : null,
            'catatan'     => (!$c->latitude || !$c->longitude) ? 'Koordinat pelanggan belum tercatat di billing.' : null,
        ];
    }

    private function technicianPhotos(Customer $c, string $company): array
    {
        $jenis = ['photo_house' => 'rumah', 'photo_modem' => 'modem', 'photo_odp' => 'odp',
                  'photo_fo_power' => 'redaman', 'photo_speedtest' => 'speedtest'];
        $foto = [];
        foreach ($jenis as $col => $label) {
            if (!empty($c->{$col})) {
                $foto[] = ['jenis' => $label, 'url' => storage_url($c->{$col})];
            }
        }
        return [
            'pelanggan' => $this->technicianIdentity($c, $company),
            'jumlah'    => count($foto),
            'foto'      => $foto,
            'catatan'   => $foto ? null : 'Belum ada foto lapangan tersimpan untuk pelanggan ini.',
        ];
    }

    private function technicianCoverage(array $args): array
    {
        $lat = isset($args['lat']) && is_numeric($args['lat']) ? (float) $args['lat'] : null;
        $lng = isset($args['lng']) && is_numeric($args['lng']) ? (float) $args['lng'] : null;
        $asal = null;
        if (($lat === null || $lng === null) && trim((string) ($args['pelanggan'] ?? '')) !== '') {
            $found = $this->findCustomersByRef(trim((string) $args['pelanggan']));
            if (count($found) === 1 && $found[0]['customer']->latitude && $found[0]['customer']->longitude) {
                $lat = (float) $found[0]['customer']->latitude;
                $lng = (float) $found[0]['customer']->longitude;
                $asal = $found[0]['customer']->customer_id;
            } elseif (count($found) === 1) {
                return ['error' => 'Koordinat pelanggan ini belum tercatat di billing. Kirimkan koordinat (lat, lng) titiknya.'];
            } elseif (!$found) {
                return ['error' => 'Pelanggan tidak ditemukan. Sebutkan ID pelanggan atau nomor HP terdaftar yang benar, atau kirim koordinat.'];
            }
        }
        if ($lat === null || $lng === null) {
            return ['error' => 'Butuh koordinat titik yang dicek (lat, lng) atau ID pelanggan yang koordinatnya tercatat.'];
        }
        if ($lat < -11 || $lat > 6 || $lng < 95 || $lng > 141) {
            return ['error' => 'Koordinat di luar Indonesia; periksa kembali urutan lat, lng.'];
        }
        try {
            $hasil = app(CoverageService::class)->check($lat, $lng, array_keys(self::companies()));
        } catch (\Throwable $e) {
            report($e);
            return ['error' => 'Pengecekan jangkauan sedang tidak bisa dijalankan.'];
        }
        if ($asal) $hasil['titik_dari_pelanggan'] = $asal;
        return $hasil;
    }

    /**
     * Jalankan satu alat jaringan untuk peran supervisor.
     *
     * Dijalankan di SETIAP perusahaan lalu digabung, karena "kondisi jaringan"
     * bagi supervisor berarti seluruh jaringan, bukan separuhnya yang kebetulan
     * jadi koneksi aktif saat permintaan masuk. Kegagalan satu perusahaan tidak
     * membatalkan yang lain: kalau koneksi B memang tidak dipakai di instalasi
     * ini, hasilnya "tidak bisa dibaca" untuk B dan tetap utuh untuk A — jauh
     * lebih berguna daripada error yang menyembunyikan keduanya.
     *
     * Tidak ada pelanggan, tidak ada customer_id, dan tidak ada argumen yang
     * diteruskan: ketiga alat ini memang tidak menerima argumen, jadi apa pun
     * yang dikirim model diabaikan daripada diteruskan tanpa diperiksa.
     */
    public function executeForSupervisor(string $name, array $args = [], string $sender = ''): array
    {
        if (!self::isAllowedForSupervisor($name)) {
            throw new \InvalidArgumentException("Alat '{$name}' tidak diizinkan untuk peran supervisor.");
        }
        // Membuat tiket berlingkup SATU pelanggan di SATU perusahaan, jadi ia
        // tidak lewat sapuan per perusahaan seperti alat baca di bawah.
        if ($name === 'buat_tiket') {
            return ['status' => 200, 'company' => null, 'customer_id' => null,
                    'result' => $this->createTicket($args, $sender)];
        }
        // cek_coverage sudah membaca SEMUA perusahaan di dalam CoverageService
        // (ODP dipakai bersama, pelanggan digabung A+B), jadi menyapunya per
        // perusahaan akan menjalankannya dua kali dan mengembalikan dua
        // jawaban yang sama persis di bawah dua label berbeda.
        if ($name === 'cek_coverage') {
            return ['status' => 200, 'company' => null, 'customer_id' => null,
                    'result' => $this->technicianCoverage($args)];
        }
        if (!in_array($name, self::NETWORK_TOOLS, true)) {
            // Setiap alat supervisor yang bukan alat jaringan harus punya
            // cabangnya sendiri di atas. Jatuh ke sini berarti ada yang
            // ditambahkan ke SUPERVISOR_TOOLS tanpa memutuskan cara
            // menjalankannya — lebih baik berhenti terang-terangan daripada
            // menyapunya per perusahaan dan mengembalikan dua galat kembar.
            return ['status' => 200, 'company' => null, 'customer_id' => null,
                    'result' => ['error' => "Alat '{$name}' belum punya cara jalan untuk peran supervisor."]];
        }
        $per = [];
        foreach (self::companies() as $company) {
            try {
                self::useCompany($company);
                $per[$company] = $this->tools->execute($name, []);
            } catch (\Throwable $e) {
                report($e);
                $per[$company] = ['error' => 'Data perusahaan ' . strtoupper($company) . ' tidak bisa dibaca.'];
            }
        }
        return ['status' => 200, 'company' => null, 'customer_id' => null,
                'result' => ['per_perusahaan' => $per]];
    }

    // ── Peran owner (ringkasan bisnis lewat WhatsApp) ───────────────────────

    /** Peran owner aktif? Default mati: ini membuka angka keuangan perusahaan ke WhatsApp. */
    public static function ownerEnabled(): bool { return self::setting('owner') === '1'; }

    /** Alat ini boleh dijalankan untuk peran owner? Daftar DAN saklar Pengaturan harus lolos. */
    public static function isAllowedForOwner(string $name): bool
    {
        return self::ownerEnabled() && in_array($name, self::OWNER_TOOLS, true);
    }

    /** Definisi alat untuk peran owner (format OpenAI function calling, sama dengan definitions()). */
    public function ownerDefinitions(): array
    {
        if (!self::ownerEnabled()) return [];
        $fn = fn (string $name, string $desc, array $props = []) => [
            'type'     => 'function',
            'function' => [
                'name'        => $name,
                'description' => $desc,
                'parameters'  => ['type' => 'object', 'properties' => (object) $props, 'required' => []],
            ],
        ];
        return [
            $fn('ringkasan_bisnis',
                'Ringkasan bisnis untuk owner, per perusahaan dan total: pembayaran masuk, tagihan terbit, '
                . 'tunggakan (lewat jatuh tempo) dan piutang, pelanggan aktif/isolir/baru/berhenti, serta tiket terbuka. '
                . 'Pakai untuk pertanyaan "pendapatan hari ini", "pemasukan bulan ini", "berapa tunggakan", dsb.',
                ['periode' => [
                    'type'        => 'string',
                    'enum'        => self::OWNER_PERIODS,
                    'description' => 'Rentang waktu untuk pembayaran, tagihan terbit, pelanggan baru/berhenti, dan tiket baru. Default hari_ini. Tunggakan & piutang selalu posisi saat ini.',
                ]]),
            $fn('tunggakan_teratas',
                'Daftar pelanggan dengan tunggakan (lewat jatuh tempo) terbesar dari semua perusahaan: nama, ID pelanggan, '
                . 'nominal, jumlah tagihan, dan lama telat (hari).',
                ['limit' => [
                    'type'        => 'integer',
                    'minimum'     => 1,
                    'maximum'     => 20,
                    'description' => 'Jumlah pelanggan yang ditampilkan, 1–20. Default 10.',
                ]]),
            $fn('kondisi_jaringan',
                'Kondisi jaringan semua perusahaan: perangkat MikroTik & OLT (aktif/nonaktif, terakhir terhubung) '
                . 'dan jumlah tiket per status. Tanpa argumen.'),
            $fn('analitik_bisnis',
                'Analitik bisnis semua perusahaan: jumlah pelanggan per tingkat risiko churn beserta yang paling berisiko, '
                . 'MRR, proyeksi pendapatan bulan depan, piutang, dan tren singkat. Tanpa argumen.'),
        ];
    }

    /**
     * Jalankan satu alat owner. Semua alat membaca SETIAP perusahaan lalu
     * menjumlahkannya; kegagalan satu perusahaan tidak membatalkan yang lain
     * (pola yang sama dengan executeForSupervisor). Tidak ada pelanggan
     * pengirim, tidak ada customer_id, dan tidak ada yang ditulis.
     *
     * Bentuk hasil: ['per_perusahaan' => ['a' => [...], 'b' => [...]], 'total' => [...]]
     * plus kunci khusus alat (mis. `periode`, `daftar`).
     */
    public function executeForOwner(string $name, array $args = [], string $sender = ''): array
    {
        if (!self::isAllowedForOwner($name)) {
            throw new \InvalidArgumentException("Alat '{$name}' tidak diizinkan untuk peran owner.");
        }
        $result = match ($name) {
            'ringkasan_bisnis'  => $this->ownerSummary($args),
            'tunggakan_teratas' => $this->ownerTopArrears($args),
            'kondisi_jaringan'  => $this->ownerNetwork(),
            'analitik_bisnis'   => $this->ownerAnalytics(),
        };
        return ['status' => 200, 'company' => null, 'customer_id' => null, 'result' => $result];
    }

    /**
     * Perusahaan yang dibaca owner: koneksi => kode (a|b) beserta namanya.
     * Mode satu perusahaan hanya A — koneksi B di sana menunjuk database yang
     * sama, dan menjumlahkannya akan membuat semua total jadi dua kali lipat.
     */
    private static function ownerCompanies(): array
    {
        $out = [];
        foreach (self::companies() as $conn => $code) {
            if ($code === 'b' && CompanyContext::singleCompany()) continue;
            $out[$conn] = $code;
        }
        return $out;
    }

    private static function companyLabel(string $code): string
    {
        try {
            return (string) CompanyContext::nameFor($code === 'b' ? CompanyContext::COMPANY_B : CompanyContext::COMPANY_A);
        } catch (\Throwable) {
            return 'Perusahaan ' . strtoupper($code);
        }
    }

    /**
     * Jalankan $run untuk setiap perusahaan. Konteks perusahaan (koneksi
     * default) dikembalikan seperti semula sesudahnya supaya log & sisa
     * request tidak diam-diam pindah ke perusahaan terakhir yang dibaca.
     */
    private function perCompany(callable $run): array
    {
        $prevConn = DB::getDefaultConnection();
        $prevId   = app(CompanyContext::class)->id();
        $per = [];
        try {
            foreach (self::ownerCompanies() as $conn => $code) {
                try {
                    self::useCompany($code);
                    $per[$code] = ['perusahaan' => self::companyLabel($code)] + $run($conn, $code);
                } catch (\Throwable $e) {
                    report($e);
                    $per[$code] = ['perusahaan' => self::companyLabel($code),
                                   'error' => 'Data perusahaan ' . strtoupper($code) . ' tidak bisa dibaca.'];
                }
            }
        } finally {
            app(CompanyContext::class)->set($prevId);
            config(['database.default' => $prevConn]);
            DB::setDefaultConnection($prevConn);
        }
        return $per;
    }

    /** Rentang [mulai, akhir, label] untuk periode owner. */
    private static function ownerPeriod(string $periode): array
    {
        $now = now();
        return match ($periode) {
            'kemarin'    => [$now->copy()->subDay()->startOfDay(), $now->copy()->subDay()->endOfDay(), 'Kemarin'],
            'minggu_ini' => [$now->copy()->startOfWeek(Carbon::MONDAY), $now->copy()->endOfDay(), 'Minggu ini'],
            'bulan_ini'  => [$now->copy()->startOfMonth(), $now->copy()->endOfDay(), 'Bulan ini'],
            'bulan_lalu' => [$now->copy()->subMonthNoOverflow()->startOfMonth(), $now->copy()->subMonthNoOverflow()->endOfMonth(), 'Bulan lalu'],
            default      => [$now->copy()->startOfDay(), $now->copy()->endOfDay(), 'Hari ini'],
        };
    }

    /**
     * Ekspresi SQL "tagihan ini sudah lewat jatuh tempo": tenggat sementara
     * (pending_due_date, janji bayar) menggantikan jatuh tempo asli selama
     * ada — pelanggan yang sudah dijanjikan perpanjangan belum menunggak.
     */
    private const OVERDUE_DATE_SQL = 'COALESCE(%1$s.pending_due_date, %1$s.due_date)';

    /** ringkasan_bisnis: angka mentah per perusahaan + total. */
    private function ownerSummary(array $args): array
    {
        $periode = strtolower(trim((string) ($args['periode'] ?? 'hari_ini')));
        if (!in_array($periode, self::OWNER_PERIODS, true)) $periode = 'hari_ini';
        [$start, $end, $label] = self::ownerPeriod($periode);
        $today = today()->toDateString();
        $due   = sprintf(self::OVERDUE_DATE_SQL, 'invoices');

        $per = $this->perCompany(function (string $conn) use ($start, $end, $today, $due) {
            $db = DB::connection($conn);
            $pay = $db->table('payments')->whereBetween('paid_at', [$start, $end])
                ->selectRaw('COUNT(*) as n, COALESCE(SUM(amount), 0) as total')->first();
            $inv = $db->table('invoices')->whereBetween('invoice_date', [$start->toDateString(), $end->toDateString()])
                ->selectRaw('COUNT(*) as n, COALESCE(SUM(total_amount), 0) as total')->first();
            $unpaid = fn () => $db->table('invoices')->whereIn('status', self::UNPAID_STATUSES)
                ->whereRaw('total_amount > COALESCE(paid_amount, 0)');
            $tung = $unpaid()->whereRaw("{$due} < ?", [$today])
                ->selectRaw('COUNT(*) as n, COUNT(DISTINCT customer_id) as pelanggan, COALESCE(SUM(total_amount - COALESCE(paid_amount, 0)), 0) as total')->first();
            $piut = $unpaid()
                ->selectRaw('COUNT(*) as n, COUNT(DISTINCT customer_id) as pelanggan, COALESCE(SUM(total_amount - COALESCE(paid_amount, 0)), 0) as total')->first();
            $cust = fn () => $db->table('customers');
            $tik  = fn () => $db->table('tickets');

            return [
                'pembayaran_masuk' => ['nominal' => (float) $pay->total, 'jumlah' => (int) $pay->n],
                'tagihan_terbit'   => ['nominal' => (float) $inv->total, 'jumlah' => (int) $inv->n],
                // Posisi SAAT INI, bukan per periode: tunggakan tidak punya "hari ini".
                'tunggakan'        => ['nominal' => (float) $tung->total, 'jumlah_tagihan' => (int) $tung->n, 'jumlah_pelanggan' => (int) $tung->pelanggan],
                'piutang'          => ['nominal' => (float) $piut->total, 'jumlah_tagihan' => (int) $piut->n, 'jumlah_pelanggan' => (int) $piut->pelanggan],
                'pelanggan'        => [
                    'aktif'    => $cust()->where('status', 'active')->count(),
                    'isolir'   => $cust()->where('service_status', 'isolir')->count(),
                    'baru'     => $cust()->whereBetween('join_date', [$start->toDateString(), $end->toDateString()])->count(),
                    // Sama dengan dashboard: berhenti = status inactive yang
                    // berubah (updated_at) di dalam periode.
                    'berhenti' => $cust()->where('status', 'inactive')->whereBetween('updated_at', [$start, $end])->count(),
                ],
                'tiket'            => [
                    'terbuka' => $tik()->whereIn('status', ['open', 'in_progress'])->count(),
                    'baru'    => $tik()->whereBetween('created_at', [$start, $end])->count(),
                ],
            ];
        });

        return [
            'periode'        => $periode,
            'periode_label'  => $label,
            'dari'           => $start->format('d/m/Y'),
            'sampai'         => $end->format('d/m/Y'),
            'per_perusahaan' => $per,
            'total'          => self::sumCompanies($per),
            'catatan'        => 'Tunggakan = tagihan belum lunas yang lewat jatuh tempo (posisi saat ini); piutang = semua tagihan belum lunas. Nominal dalam Rupiah.',
        ];
    }

    /** tunggakan_teratas: pelanggan menunggak terbesar dari semua perusahaan. */
    private function ownerTopArrears(array $args): array
    {
        $limit = (int) ($args['limit'] ?? 10);
        $limit = $limit < 1 ? 10 : min(20, $limit);
        $today = today();
        $due   = sprintf(self::OVERDUE_DATE_SQL, 'i');

        $rows = [];
        $per = $this->perCompany(function (string $conn, string $code) use ($limit, $today, $due, &$rows) {
            $base = fn () => DB::connection($conn)->table('invoices as i')
                ->whereIn('i.status', self::UNPAID_STATUSES)
                ->whereRaw('i.total_amount > COALESCE(i.paid_amount, 0)')
                ->whereRaw("{$due} < ?", [$today->toDateString()]);
            $sum = $base()->selectRaw('COUNT(DISTINCT i.customer_id) as pelanggan, COALESCE(SUM(i.total_amount - COALESCE(i.paid_amount, 0)), 0) as total')->first();
            $top = $base()->join('customers as c', 'c.id', '=', 'i.customer_id')
                ->groupBy('c.id', 'c.customer_id', 'c.name', 'c.status', 'c.service_status')
                ->selectRaw("c.customer_id, c.name, c.status, c.service_status, COUNT(*) as jumlah_tagihan, "
                    . "SUM(i.total_amount - COALESCE(i.paid_amount, 0)) as nominal, MIN({$due}) as jatuh_tempo_tertua")
                ->orderByDesc('nominal')->limit($limit)->get();
            foreach ($top as $r) {
                $tertua = $r->jatuh_tempo_tertua ? Carbon::parse($r->jatuh_tempo_tertua) : null;
                $rows[] = [
                    'company'            => $code,
                    'perusahaan'         => self::companyLabel($code),
                    'customer_id'        => $r->customer_id,
                    'nama'               => $r->name,
                    'nominal'            => (float) $r->nominal,
                    'nominal_text'       => self::rupiah($r->nominal),
                    'jumlah_tagihan'     => (int) $r->jumlah_tagihan,
                    'telat_hari'         => $tertua ? (int) $tertua->startOfDay()->diffInDays($today, true) : null,
                    'jatuh_tempo_tertua' => $tertua?->format('d/m/Y'),
                    'status'             => $r->status,
                    'status_layanan'     => $r->service_status,
                ];
            }
            return ['jumlah_pelanggan' => (int) $sum->pelanggan, 'nominal' => (float) $sum->total];
        });

        usort($rows, fn ($x, $y) => $y['nominal'] <=> $x['nominal']);
        $rows = array_slice($rows, 0, $limit);
        foreach ($rows as $i => &$r) $r = ['peringkat' => $i + 1] + $r;
        unset($r);

        return [
            'limit'          => $limit,
            'daftar'         => $rows,
            'per_perusahaan' => $per,
            'total'          => self::sumCompanies($per),
            'catatan'        => $rows ? null : 'Tidak ada pelanggan yang menunggak (lewat jatuh tempo).',
        ];
    }

    /** kondisi_jaringan: mikrotik_status + list_olts + stats_tickets, diringkas per perusahaan. */
    private function ownerNetwork(): array
    {
        $device = fn (array $d) => [
            'nama'               => $d['name'] ?? null,
            'aktif'              => (bool) ($d['is_active'] ?? false),
            'terakhir_terhubung' => $d['last_connected'] ?? null,
        ];
        $group = function (array $res, string $key) use ($device): array {
            if (isset($res['error'])) return ['error' => (string) $res['error']];
            $list = array_map($device, array_values($res[$key] ?? []));
            $on   = count(array_filter($list, fn ($d) => $d['aktif']));
            return ['total' => count($list), 'aktif' => $on, 'nonaktif' => count($list) - $on, 'perangkat' => $list];
        };

        $per = $this->perCompany(function () use ($group) {
            $tk = $this->tools->execute('stats_tickets', []);
            $tiket = isset($tk['error']) ? ['error' => (string) $tk['error']] : [
                'open'        => (int) ($tk['open'] ?? 0),
                'in_progress' => (int) ($tk['in_progress'] ?? 0),
                'terbuka'     => (int) ($tk['open'] ?? 0) + (int) ($tk['in_progress'] ?? 0),
                'resolved'    => (int) ($tk['resolved'] ?? 0),
                'closed'      => (int) ($tk['closed'] ?? 0),
                // Hanya tiket yang belum selesai yang menarik bagi owner, tapi
                // stats_tickets menghitung semua; dikirim apa adanya.
                'per_jenis'   => collect($tk['by_type'] ?? [])->mapWithKeys(fn ($r) => [
                    (string) (data_get($r, 'type') ?? 'lainnya') => (int) data_get($r, 'count', 0),
                ])->all(),
            ];
            return [
                'mikrotik' => $group($this->tools->execute('mikrotik_status', []), 'devices'),
                'olt'      => $group($this->tools->execute('list_olts', []), 'olts'),
                'tiket'    => $tiket,
            ];
        });

        return ['per_perusahaan' => $per, 'total' => self::sumCompanies($per)];
    }

    /**
     * analitik_bisnis: ChurnService::summary() + RevenueForecastService::summary()
     * per perusahaan. Layanan analitik bisa belum terpasang (fitur terpisah),
     * jadi keberadaannya diperiksa dulu — tanpa itu owner tetap mendapat
     * jawaban "belum tersedia", bukan galat 500.
     */
    private function ownerAnalytics(): array
    {
        $churnClass   = 'App\\Services\\Analytics\\ChurnService';
        $revenueClass = 'App\\Services\\Analytics\\RevenueForecastService';
        $call = function (string $class): array {
            if (!class_exists($class) || !method_exists($class, 'summary')) {
                return ['tersedia' => false, 'catatan' => 'Modul analitik belum tersedia di billing ini.'];
            }
            $out = app($class)->summary();
            return is_array($out) ? $out : ['tersedia' => false, 'catatan' => 'Hasil analitik tidak terbaca.'];
        };

        $per = $this->perCompany(fn () => [
            'churn'    => $call($churnClass),
            'proyeksi' => $call($revenueClass),
        ]);

        return [
            'per_perusahaan' => $per,
            'total'          => self::sumCompanies($per),
            'catatan'        => 'Skor churn berbasis aturan (bukan kepastian). Total hanya menjumlah angka yang bisa dijumlah; persentase, skor, dan daftar tidak dijumlah.',
        ];
    }

    /**
     * Potongan nama kunci (dipisah `_`) yang menandai angka TIDAK boleh
     * dijumlah antarperusahaan: rasio, skor, rata-rata, id. Hanya berlaku
     * untuk angka; kunci berisi objek (mis. `tingkat` => jumlah per level)
     * tetap ditelusuri.
     */
    private const NON_ADDITIVE_KEYS = ['persen', 'pct', 'percent', 'rate', 'rasio', 'ratio', 'tingkat', 'skor', 'score',
        'rata', 'avg', 'average', 'id'];

    /**
     * Jumlahkan hasil per perusahaan menjadi `total`: angka dengan kunci yang
     * sama dijumlah secara rekursif; daftar (array berurutan), teks, dan kunci
     * non-aditif (lihat NON_ADDITIVE_KEYS) dilewati. Perusahaan yang gagal
     * dibaca (`error`) tidak ikut, dan namanya dicatat di `tidak_terbaca`.
     */
    private static function sumCompanies(array $per): array
    {
        $total = [];
        $gagal = [];
        foreach ($per as $code => $data) {
            if (isset($data['error'])) { $gagal[] = strtoupper((string) $code); continue; }
            $total = self::sumInto($total, $data);
        }
        if ($gagal) $total['tidak_terbaca'] = $gagal;
        return $total;
    }

    private static function sumInto(array $acc, array $data): array
    {
        foreach ($data as $k => $v) {
            if (!is_string($k)) continue;
            if (is_int($v) || is_float($v)) {
                if (array_intersect(explode('_', strtolower($k)), self::NON_ADDITIVE_KEYS)) continue;
                $acc[$k] = ($acc[$k] ?? 0) + $v;
            } elseif (is_array($v) && $v !== [] && !array_is_list($v)) {
                $sub = self::sumInto(is_array($acc[$k] ?? null) ? $acc[$k] : [], $v);
                if ($sub !== []) $acc[$k] = $sub;
            }
        }
        return $acc;
    }

    public function executeFor(string $name, array $args, array $owned): array
    {
        if (!self::isAllowed($name)) {
            throw new \InvalidArgumentException("Alat '{$name}' tidak diizinkan.");
        }
        if (!$owned) {
            throw new \InvalidArgumentException('Pengirim belum terverifikasi.');
        }

        if ($name === 'list_packages') {
            $company = $owned[0]['company'];
            self::useCompany($company);
            return ['status' => 200, 'company' => $company, 'customer_id' => null,
                    'result' => $this->tools->execute($name, [])];
        }

        // Pelanggan otomatis dari nomor pengirim. customer_id (opsional) wajib milik
        // pengirim; tanpa customer_id dan pengirim punya beberapa layanan → semuanya.
        $targets = $this->resolveTargets($args, $owned);
        if (is_string($targets)) {
            return ['status' => 403, 'company' => null, 'customer_id' => null, 'result' => ['error' => $targets]];
        }

        $run = fn (array $t) => $name === 'get_customer'
            ? $this->runGetCustomer($t)
            : $this->runOwnTool($name, $args, $t);

        if (count($targets) === 1) {
            return $run($targets[0]);
        }
        if ($name === 'putus_sesi_saya') {
            // Memutus sesi semua layanan sekaligus bukan yang diminta siapa pun.
            $ids = implode(', ', array_column($targets, 'customer_id'));
            return ['status' => 200, 'company' => $targets[0]['company'], 'customer_id' => null, 'result' => [
                'error' => "Pengirim punya beberapa layanan ({$ids}). Tanyakan layanan mana yang sesinya mau disegarkan, lalu panggil lagi dengan customer_id.",
                'layanan' => array_map(fn ($t) => ['customer_id' => $t['customer_id'], 'name' => $t['name']], $targets),
            ]];
        }

        $services = [];
        foreach (array_slice($targets, 0, self::MAX_SERVICES) as $t) {
            $one = $run($t);
            $services[] = ['customer_id' => $t['customer_id'], 'name' => $t['name'], 'company' => $t['company']] + $one['result'];
        }
        return ['status' => 200, 'company' => $targets[0]['company'], 'customer_id' => null, 'result' => [
            'jumlah_layanan' => count($targets),
            'layanan'        => $services,
            'catatan'        => count($targets) > self::MAX_SERVICES
                ? 'Hanya ' . self::MAX_SERVICES . ' layanan pertama yang ditampilkan.' : null,
        ]];
    }

    /** @return array<int, array>|string  daftar pelanggan sasaran, atau pesan error (bukan milik pengirim). */
    private function resolveTargets(array $args, array $owned): array|string
    {
        $wanted = trim((string) ($args['customer_id'] ?? ''));
        if ($wanted === '') return $owned;

        foreach ($owned as $o) {
            if ($o['customer_id'] === $wanted || mb_strtolower($o['name']) === mb_strtolower($wanted)) {
                return [$o];
            }
        }
        $ids = implode(', ', array_column($owned, 'customer_id'));
        return "ID pelanggan '{$wanted}' bukan milik nomor pengirim. Layanan milik pengirim: {$ids}.";
    }

    // ── Alat milik gerbang: tagihan, riwayat, link bayar ────────────────────

    private function runOwnTool(string $name, array $args, array $target): array
    {
        self::useCompany($target['company']);
        $conn     = $target['company'] === 'b' ? CompanyContext::CONNECTION_B : CompanyContext::CONNECTION_A;
        // Kolom OLT/PPPoE hanya dipakai status_koneksi_saya; tidak pernah dikirim
        // mentah ke bot (lihat connectionStatus()).
        $customer = Customer::on($conn)->where('customer_id', $target['customer_id'])
            ->first(['id', 'customer_id', 'name', 'status', 'service_status', 'pppoe_username', 'mikrotik_device_id',
                     'olt_device_id', 'olt_port', 'olt_ont_id', 'olt_sn']);
        if (!$customer) {
            return ['status' => 200, 'company' => $target['company'], 'customer_id' => $target['customer_id'],
                    'result' => ['error' => 'Data pelanggan tidak ditemukan.']];
        }
        $invoices = fn () => Invoice::on($conn)->where('customer_id', $customer->id);

        $result = match ($name) {
            'tagihan_saya'       => $this->unpaidSummary($invoices()),
            'riwayat_pembayaran' => $this->paidHistory($invoices(), (int) ($args['limit'] ?? 6)),
            'link_pembayaran'    => $this->paymentLink($invoices(), trim((string) ($args['invoice_number'] ?? ''))),
            'tiket_saya'         => $this->myTickets($conn, (int) $customer->id),
            'status_koneksi_saya' => $this->connectionStatus($customer),
            'putus_sesi_saya'     => $this->restartSession($customer, $args),
            // Baris pelanggan dimuat utuh: fitur kontrak boleh membaca kolom
            // apa pun untuk menemukan kontraknya.
            self::CONTRACT_TOOL   => $this->contractInfo(Customer::on($conn)->find($customer->id) ?? $customer),
            default               => ['error' => 'Alat tidak dikenal.'],
        };
        return ['status' => 200, 'company' => $target['company'], 'customer_id' => $target['customer_id'], 'result' => $result];
    }

    private function unpaidSummary($query): array
    {
        $rows = $query->whereIn('status', self::UNPAID_STATUSES)
            ->orderBy('period_start')->orderBy('id')->limit(24)->get();

        $total = (float) $rows->sum(fn ($i) => $this->remaining($i));
        return [
            'total_tunggakan'      => $total,
            'total_tunggakan_text' => self::rupiah($total),
            'jumlah_belum_lunas'   => $rows->count(),
            'jumlah_lewat_jatuh_tempo' => $rows->filter(fn ($i) => $i->due_date && $i->due_date->lt(today()))->count(),
            'invoices'             => $rows->map(fn ($i) => $this->invoiceRow($i) + [
                'link_pembayaran' => $this->safeUrl(fn () => $i->payUrl()),
            ])->values()->all(),
            'catatan' => $rows->isEmpty() ? 'Tidak ada tagihan yang belum dibayar.' : null,
        ];
    }

    private function paidHistory($query, int $limit): array
    {
        $limit = max(1, min(24, $limit ?: 6));
        $rows = $query->where('status', 'paid')
            ->orderByDesc('paid_at')->orderByDesc('id')->limit($limit)->get();

        return [
            'jumlah'   => $rows->count(),
            'invoices' => $rows->map(fn ($i) => $this->invoiceRow($i) + [
                'tanggal_bayar' => optional($i->paid_at)->format('d/m/Y H:i'),
                'metode_bayar'  => $i->payment_gateway ?: $i->payment_method,
            ])->values()->all(),
            'catatan'  => $rows->isEmpty() ? 'Belum ada invoice yang lunas.' : null,
        ];
    }

    private function paymentLink($query, string $invoiceNumber): array
    {
        $unpaid = (clone $query)->whereIn('status', self::UNPAID_STATUSES)->orderBy('period_start')->orderBy('id');

        if ($invoiceNumber !== '') {
            $inv = (clone $query)->where('invoice_number', $invoiceNumber)->first();
            if (!$inv) return ['error' => "Invoice {$invoiceNumber} tidak ditemukan untuk pelanggan ini."];
            if (!in_array($inv->status, self::UNPAID_STATUSES, true)) {
                return ['error' => "Invoice {$invoiceNumber} sudah " . ($inv->status === 'paid' ? 'lunas' : 'tidak aktif (' . $inv->status . ')') . '.'];
            }
        } else {
            $inv = $unpaid->first();
            if (!$inv) return ['ada_tagihan' => false, 'catatan' => 'Tidak ada tagihan yang belum dibayar.'];
        }

        $others = (clone $query)->whereIn('status', self::UNPAID_STATUSES)->where('id', '!=', $inv->id)->count();
        $url = $this->safeUrl(fn () => $inv->payUrl());
        return $this->invoiceRow($inv) + [
            'ada_tagihan'     => true,
            'link_pembayaran' => $url,
            'error'           => $url ? null : 'Link pembayaran gagal dibuat. Silakan hubungi admin.',
            'tagihan_lain_belum_lunas' => $others,
            'catatan' => 'Link membuka halaman pembayaran online (QRIS, Virtual Account, e-wallet). Status lunas otomatis setelah pembayaran berhasil.'
                . ($others ? " Masih ada {$others} tagihan lain yang belum lunas; gunakan tagihan_saya untuk link masing-masing." : ''),
        ];
    }

    private function invoiceRow(Invoice $i): array
    {
        $sisa = $this->remaining($i);
        return [
            'nomor_invoice' => $i->invoice_number,
            'periode'       => $i->period_start ? $i->periodLabel() : null,
            'jatuh_tempo'   => optional($i->due_date)->format('d/m/Y'),
            'total'         => (float) $i->total_amount,
            'total_text'    => self::rupiah($i->total_amount),
            'dibayar'       => (float) $i->paid_amount,
            'sisa'          => $sisa,
            'sisa_text'     => self::rupiah($sisa),
            'status'        => $i->status,
            'link_invoice'  => $this->safeUrl(fn () => $i->publicUrl()),
        ];
    }

    private function remaining(Invoice $i): float
    {
        return $i->status === 'paid' ? 0.0 : max(0, (float) $i->total_amount - (float) $i->paid_amount);
    }

    // ── Alat milik gerbang: tiket gangguan/keluhan ──────────────────────────

    /** Jumlah tiket yang ditampilkan sekaligus (hitungan tetap atas SEMUA tiket). */
    private const MAX_TICKETS = 10;

    /** Status tiket yang dianggap sudah selesai; sisanya dihitung masih terbuka. */
    private const TICKET_DONE_STATUSES = ['resolved', 'closed'];

    /**
     * Tiket gangguan/keluhan (model Ticket) milik SATU pelanggan, di koneksinya
     * sendiri. Kolom dipilih mengikuti portal pelanggan (CustomerPortalApiController::formatTicket):
     * tidak pernah memuat technician_notes, foto, redaman, atau id petugas.
     */
    private function myTickets(string $conn, int $customerId): array
    {
        $counts  = Ticket::on($conn)->where('customer_id', $customerId)
            ->selectRaw('status, COUNT(*) as jml')->groupBy('status')->pluck('jml', 'status');
        $selesai = 0;
        foreach (self::TICKET_DONE_STATUSES as $s) {
            $selesai += (int) ($counts[$s] ?? 0);
        }
        $total = (int) $counts->sum();

        $rows = Ticket::on($conn)->with('complaintType:id,name')
            ->where('customer_id', $customerId)
            ->orderByDesc('created_at')->orderByDesc('id')
            ->limit(self::MAX_TICKETS)
            ->get(['id', 'ticket_number', 'title', 'type', 'complaint_type_id', 'priority', 'status', 'closed_at', 'created_at']);

        $last = $this->lastProgresses($conn, $rows->pluck('id')->all());

        return [
            'jumlah_terbuka' => max(0, $total - $selesai),
            'jumlah_selesai' => $selesai,
            'tiket'          => $rows->map(fn (Ticket $t) => $this->ticketRow($t, $last[$t->id] ?? null))->values()->all(),
            'catatan'        => $rows->isEmpty()
                ? 'Belum ada tiket atau laporan gangguan atas nama pelanggan ini.' : null,
        ];
    }

    /**
     * Perkembangan TERAKHIR tiap tiket dalam SATU query (hindari N+1).
     *
     * @param  array<int, int>  $ticketIds
     * @return array<int, TicketProgress>  ticket_id => perkembangan terakhir
     */
    private function lastProgresses(string $conn, array $ticketIds): array
    {
        if (!$ticketIds) return [];

        $rows = TicketProgress::on($conn)->whereIn('ticket_id', $ticketIds)
            ->orderBy('ticket_id')->orderBy('created_at')->orderBy('id')
            ->get(['id', 'ticket_id', 'actor_type', 'actor_name', 'message', 'created_at']);

        $last = [];
        foreach ($rows as $p) {
            $last[(int) $p->ticket_id] = $p;   // urut naik → yang tersisa = paling baru
        }
        return $last;
    }

    private function ticketRow(Ticket $t, ?TicketProgress $last): array
    {
        return [
            'nomor_tiket' => $t->ticket_number,
            'judul'       => $t->title,
            'jenis'       => $t->complaintType?->name ?? self::ticketTypeText((string) $t->type),
            'prioritas'   => $t->priority,
            'status'      => $t->status,
            'status_text' => self::ticketStatusText((string) $t->status),
            'dibuat'      => optional($t->created_at)->format('d/m/Y'),
            'selesai'     => optional($t->closed_at)->format('d/m/Y'),
            'perkembangan_terakhir' => $last ? [
                'dari'  => $last->actor_name ?: $last->actorLabel(),
                'pesan' => $last->message,
                'waktu' => optional($last->created_at)->format('d/m/Y H:i'),
            ] : null,
        ];
    }

    /**
     * Jenis tiket bila tidak punya kategori keluhan. Tiket pemasangan dan
     * survei tidak memakai complaint_type, jadi tanpa ini pelanggan menerima
     * "jenis: null" dan bot tidak bisa menyebut tiket itu tiket apa.
     */
    private static function ticketTypeText(string $type): ?string
    {
        return match ($type) {
            'gangguan'   => 'Gangguan',
            'pemasangan' => 'Pemasangan baru',
            'survei'     => 'Survei lokasi',
            default      => $type !== '' ? $type : null,
        };
    }

    /** Penjelasan singkat status tiket; status tak dikenal dikembalikan apa adanya. */
    private static function ticketStatusText(string $status): string
    {
        return match ($status) {
            'open'        => 'Menunggu ditangani',
            'in_progress' => 'Sedang dikerjakan',
            'resolved'    => 'Selesai, menunggu konfirmasi',
            'closed'      => 'Ditutup',
            default       => $status,
        };
    }

    // ── Alat milik gerbang: status koneksi (RADIUS + ONU) ──────────────────

    /**
     * SATU-SATUNYA nilai `status` yang boleh keluar dari status_koneksi_saya.
     *
     * `tidak_diketahui` SELALU dipasangkan dengan `bisa_dicek: false` + `alasan`.
     * "Tidak bisa dicek" dan "offline" adalah dua jawaban BERBEDA: mengatakan
     * sambungan pelanggan putus padahal yang terjadi server RADIUS/OLT tak
     * terjangkau adalah kesalahan terburuk alat ini.
     */
    private const CONN_ONLINE  = 'online';
    private const CONN_OFFLINE = 'offline';
    private const CONN_UNKNOWN = 'tidak_diketahui';

    /**
     * Data ONU yang terakhir disinkronkan lebih lama dari ini dianggap belum
     * menggambarkan keadaan sekarang (sinkron ONU default tiap 60 menit, lihat
     * routes/console.php `fetch-onu-data`) → `bisa_dicek: false`, bukan "offline".
     */
    private const ONU_STALE_HOURS = 6;

    /**
     * Putus sesi PPPoE aktif pelanggan lewat API NAS/MikroTik (jalur yang sama
     * dengan tombol "Reconnect" di detail pelanggan), supaya modem tersambung
     * ulang dan mengambil profil RADIUS terbaru. Dipakai bot saat sistem
     * melihat semuanya normal tetapi pelanggan tetap tidak bisa internet.
     *
     * Pengaman: wajib `konfirmasi: true`, jeda SESSION_RESTART_COOLDOWN_MINUTES
     * per pelanggan, dan saklar `putus_sesi` di Pengaturan. Tidak pernah
     * melempar: kegagalan dikembalikan sebagai ok=false dengan pesannya.
     */
    private function restartSession(Customer $c, array $args): array
    {
        $out = ['ok' => false, 'sesi_diputus' => 0, 'pesan' => null, 'langkah_pelanggan' => null];
        try {
            if (!self::sessionRestartEnabled()) {
                return $out + ['error' => 'Pemutusan sesi lewat bot sedang dimatikan di Pengaturan › Integrasi.'];
            }
            $radius = app(RadiusService::class);
            $user   = trim((string) $c->pppoe_username);
            if (!$radius->enabled()) {
                return $out + ['error' => 'Pemantauan RADIUS belum aktif di sistem, sesi tidak bisa diputus dari sini.'];
            }
            if ($user === '') {
                return $out + ['error' => 'Layanan ini tidak memakai login PPPoE, tidak ada sesi yang bisa diputus.'];
            }
            if (filter_var($args['konfirmasi'] ?? false, FILTER_VALIDATE_BOOLEAN) !== true) {
                return $out + [
                    'perlu_konfirmasi' => true,
                    'pesan' => 'Belum dijalankan. Jelaskan dulu bahwa internet akan terputus sebentar (1-2 menit) lalu tersambung sendiri, '
                             . 'dan minta persetujuan. Setelah disetujui, panggil lagi dengan konfirmasi=true.',
                ];
            }
            $key  = 'integrasi:putus-sesi:' . $c->getConnectionName() . ':' . $c->id;
            $last = Cache::get($key);
            if ($last) {
                $sejak = Carbon::parse($last);
                $sisa  = max(1, self::SESSION_RESTART_COOLDOWN_MINUTES - (int) $sejak->diffInMinutes(now()));
                return $out + [
                    'error' => 'Sesi pelanggan ini baru diputus ' . $sejak->diffForHumans(null, true) . ' lalu. '
                             . "Tunggu sekitar {$sisa} menit lagi; kalau tetap tidak bisa, sarankan matikan-nyalakan modem atau buat laporan gangguan.",
                    'terakhir_diputus' => self::waktu($sejak),
                ];
            }
            $kicked = (int) $radius->disconnectUser($user, $c);
            Cache::put($key, now()->toIso8601String(), now()->addMinutes(self::SESSION_RESTART_COOLDOWN_MINUTES));
            $out['ok']           = true;
            $out['sesi_diputus'] = $kicked;
            $out['waktu']        = self::waktu(now());
            if ($kicked > 0) {
                $out['pesan'] = "Sesi PPPoE diputus ({$kicked}). Modem pelanggan akan tersambung ulang otomatis dalam 1-2 menit.";
                $out['langkah_pelanggan'] = 'Tunggu 1-2 menit tanpa mematikan modem. Bila setelah itu masih belum bisa, matikan modem 10 detik lalu nyalakan lagi. Bila tetap tidak bisa, laporkan gangguan.';
            } else {
                $out['pesan'] = 'Tidak ada sesi PPPoE aktif yang bisa diputus: pelanggan sedang tidak tersambung ke jaringan (offline), atau NAS tidak bisa dihubungi.';
                $out['langkah_pelanggan'] = 'Pastikan modem menyala dan lampu PON/LOS normal, matikan modem 10 detik lalu nyalakan lagi. Bila tetap tidak bisa, laporkan gangguan.';
            }
            return $out;
        } catch (\Throwable $e) {
            report($e);
            return $out + ['error' => 'Gagal memutus sesi: ' . $e->getMessage()];
        }
    }

    /**
     * Status koneksi SATU pelanggan: sesi PPPoE di RADIUS + perangkat ONU di OLT.
     *
     * Kedua sisi dibungkus sendiri-sendiri: satu server mati tidak menghilangkan
     * jawaban sisi lain, dan tidak pernah menggagalkan panggilan API (tetap 200).
     */
    private function connectionStatus(Customer $c): array
    {
        $radius = $this->radiusStatus($c);
        $onu    = $this->onuStatus($c);
        $isolir = $c->service_status === 'isolir';

        return [
            'ringkasan' => self::connectionSummary($radius, $onu, $isolir),
            'radius'    => $radius,
            'onu'       => $onu,
            'layanan'   => ['status' => $c->status, 'service_status' => $c->service_status],
            'catatan'   => $isolir
                ? 'Layanan pelanggan ini sedang berstatus isolir. Umumnya internet baru normal kembali setelah tagihan dibayar dan isolir dibuka.'
                : null,
        ];
    }

    /**
     * Sesi PPPoE dari RADIUS (lewat RadiusService::customerSnapshot — tidak ada
     * query radacct baru di sini).
     *
     * `bisa_dicek: false` (BUKAN offline) bila: integrasi RADIUS dimatikan admin,
     * pelanggan tidak punya `pppoe_username`, server RADIUS tak terjangkau
     * (koneksi punya timeout 3 detik), atau username itu sama sekali tidak ada
     * jejaknya di server RADIUS (belum pernah diprovisioning).
     */
    private function radiusStatus(Customer $c): array
    {
        $out = ['status' => self::CONN_UNKNOWN, 'bisa_dicek' => false, 'sejak' => null, 'ip' => null,
                'terakhir_terlihat' => null, 'penyebab_putus' => null, 'alasan' => null];

        try {
            $radius = app(RadiusService::class);
            $user   = trim((string) $c->pppoe_username);

            if (!$radius->enabled()) {
                $out['alasan'] = 'pemantauan sesi internet (RADIUS) belum diaktifkan di sistem';
                return $out;
            }
            if ($user === '') {
                $out['alasan'] = 'layanan ini tidak memakai login PPPoE, jadi sesi internetnya tidak terpantau di sistem';
                return $out;
            }

            $snap = $radius->customerSnapshot($user);
            if (empty($snap['ok'])) {
                $out['alasan'] = 'server RADIUS sedang tidak bisa dihubungi dari sistem billing';
                return $out;
            }

            $session = $snap['session'] ?? null;
            $history = array_values((array) ($snap['history'] ?? []));
            // Username tanpa jejak apa pun (tak ada sesi, tak ada riwayat, tak ada
            // atribut/gruop) = belum terdaftar di RADIUS — bukan bukti bahwa
            // pelanggan sedang offline.
            if (!$session && !$history && !($snap['check'] ?? []) && !($snap['groups'] ?? [])) {
                $out['alasan'] = 'username PPPoE pelanggan ini belum terdaftar di server RADIUS';
                return $out;
            }

            $out['bisa_dicek'] = true;
            if ($session) {
                $out['status'] = self::CONN_ONLINE;
                $out['sejak']  = self::waktu($session->acctstarttime ?? null);
                $out['ip']     = ($session->framedipaddress ?? '') ?: null;
                $out['terakhir_terlihat'] = self::waktu($session->acctupdatetime ?? null)
                    ?? self::waktu($session->acctstarttime ?? null);
                return $out;
            }

            $out['status'] = self::CONN_OFFLINE;
            $last = null;
            foreach ($history as $h) {
                if (!empty($h->acctstoptime)) { $last = $h; break; }   // riwayat sudah urut terbaru dulu
            }
            if ($last) {
                $out['terakhir_terlihat'] = self::waktu($last->acctstoptime);
                $out['penyebab_putus']    = self::disconnectText($last->acctterminatecause ?? null);
            }
        } catch (\Throwable $e) {
            report($e);
            return ['status' => self::CONN_UNKNOWN, 'bisa_dicek' => false, 'sejak' => null, 'ip' => null,
                    'terakhir_terlihat' => null, 'penyebab_putus' => null,
                    'alasan' => 'status sesi internet sedang tidak bisa dibaca dari sistem'];
        }
        return $out;
    }

    /**
     * Perangkat ONU pelanggan di OLT, lewat pencarian tahan data kotor
     * (OnuData::findForCustomer: serial number dulu, baru kombinasi port+ONU ID).
     *
     * `bisa_dicek: false` (BUKAN offline) bila: pelanggan tidak punya satu pun
     * penanda ONU, penandanya ada tapi tak ada baris ONU yang cocok, data ONU
     * sudah basi (> ONU_STALE_HOURS), atau pembacaan gagal.
     */
    /** Hasil pembacaan langsung disimpan sebentar: pelanggan yang bertanya dua kali tidak membuka dua sesi telnet ke OLT. */
    private const ONU_LIVE_CACHE_SECONDS = 60;

    /**
     * Baca redaman ONU langsung dari OLT sekarang juga, dan simpan hasilnya ke
     * onu_data supaya dashboard, laporan, dan pengecekan berikutnya ikut segar.
     *
     * ZTE: `show pon power attenuation` lewat telnet (dipaksa telnet seperti
     * di CustomerController::onuPower, karena SNMP tidak memberi perintah itu).
     * HSGQ: `show optical-diag` lewat jalur khususnya. Gagal apa pun (OLT tak
     * terjangkau, ONU offline, perintah tak didukung) dikembalikan sebagai
     * ok=false dengan alasannya; pemanggil lalu memakai data sinkronisasi.
     *
     * @return array{ok:bool, rx:?float, tx:?float, olt_rx:?float, att:?float, alasan:?string}
     */
    private function liveOnuPower(Customer $c): array
    {
        $none = ['ok' => false, 'rx' => null, 'tx' => null, 'olt_rx' => null, 'att' => null, 'alasan' => null];
        if (empty($c->olt_device_id) || trim((string) $c->olt_port) === '' || trim((string) $c->olt_ont_id) === '') {
            return ['alasan' => 'port/ID ONU pelanggan belum lengkap, tidak bisa dibaca langsung'] + $none;
        }
        $device = $c->oltDevice;
        if (!$device) {
            return ['alasan' => 'perangkat OLT pelanggan tidak ditemukan'] + $none;
        }
        $key = 'integrasi:onu-live:' . $c->getConnectionName() . ':' . $c->id;
        $cached = Cache::get($key);
        if (is_array($cached)) {
            return $cached;
        }
        $lock = Cache::lock($key . ':lock', 40);
        $held = false;
        try { $held = $lock->block(25); } catch (\Throwable) { $held = false; }
        try {
            $cached = Cache::get($key);
            if (is_array($cached)) return $cached;
            $res = $this->readOnuPowerFromOlt($device, (string) $c->olt_port, (string) $c->olt_ont_id);
            Cache::put($key, $res, self::ONU_LIVE_CACHE_SECONDS);
            return $res;
        } catch (\Throwable $e) {
            report($e);
            return ['alasan' => 'pembacaan langsung dari OLT gagal: ' . $e->getMessage()] + $none;
        } finally {
            if ($held) { try { $lock->release(); } catch (\Throwable) {} }
        }
    }

    private function readOnuPowerFromOlt(OltDevice $device, string $port, string $ontId): array
    {
        $none = ['ok' => false, 'rx' => null, 'tx' => null, 'olt_rx' => null, 'att' => null, 'alasan' => null];
        // Lewat container supaya tes bisa menyodorkan OLT palsu tanpa telnet sungguhan.
        $svc = app(\App\Services\OltService::class);
        if (strcasecmp((string) ($device->brand ?? ''), 'HSGQ') === 0) {
            $d = $svc->getHsgqOnuDetail($device, $port, $ontId);
            if (!($d['ok'] ?? false)) {
                return ['alasan' => (string) ($d['message'] ?? 'OLT HSGQ tidak menjawab')] + $none;
            }
            return ['ok' => $d['rx'] !== null, 'rx' => $d['rx'], 'tx' => $d['tx'], 'olt_rx' => null, 'att' => null,
                    'alasan' => $d['rx'] === null ? 'OLT tidak mengembalikan nilai redaman' : null];
        }
        // ZTE dan sejenisnya: perintah power hanya ada di CLI telnet.
        $telnetDev = $device->replicate(['id']);
        $telnetDev->id              = $device->id;
        $telnetDev->connection_type = 'telnet';
        if (!$svc->connect($telnetDev)) {
            return ['alasan' => 'gagal terhubung ke OLT: ' . ($svc->getLastError() ?: 'tidak diketahui')] + $none;
        }
        try {
            $p = $svc->getOnuPowerAttenuation($port, $ontId);
        } finally {
            $svc->disconnect();
        }
        if (!($p['success'] ?? false)) {
            return ['alasan' => (string) ($p['message'] ?? 'OLT tidak mengembalikan data power')] + $none;
        }
        return [
            'ok'     => isset($p['down']['onu_rx']),
            'rx'     => $p['down']['onu_rx'] ?? null,
            'tx'     => $p['up']['onu_tx'] ?? null,
            'olt_rx' => $p['up']['olt_rx'] ?? null,
            'att'    => $p['down']['attenuation'] ?? null,
            'alasan' => isset($p['down']['onu_rx']) ? null : 'OLT tidak mengembalikan nilai Rx ONU',
        ];
    }

    private function onuStatus(Customer $c): array
    {
        $out = ['status' => self::CONN_UNKNOWN, 'bisa_dicek' => false, 'redaman_rx' => null,
                'redaman_text' => null, 'terakhir_sinkron' => null, 'alasan' => null, 'sumber' => null];

        try {
            $punyaPenanda = trim((string) $c->olt_sn) !== ''
                || (!empty($c->olt_device_id) && trim((string) $c->olt_port) !== '' && trim((string) $c->olt_ont_id) !== '');
            if (!$punyaPenanda) {
                $out['alasan'] = 'perangkat ONU pelanggan ini belum ditautkan di sistem';
                return $out;
            }

            $onu = OnuData::findForCustomer($c->olt_device_id, $c->olt_port, $c->olt_ont_id, $c->olt_sn);

            // Dibaca langsung dari OLT dulu. Berhasil → nilai segar dipakai dan
            // ditulis ke onu_data; gagal → jatuh ke hasil sinkronisasi di bawah,
            // dengan alasannya disebutkan.
            $live = $this->liveOnuPower($c);
            if ($live['ok']) {
                $rx = round((float) $live['rx'], 2);
                if ($onu) {
                    $onu->forceFill(array_filter([
                        'rx_power'       => $rx,
                        'tx_power'       => $live['tx'] !== null ? round((float) $live['tx'], 2) : null,
                        'olt_rx'         => $live['olt_rx'] !== null ? round((float) $live['olt_rx'], 2) : null,
                        'status'         => 'online',
                        'last_synced_at' => now(),
                    ], fn ($v) => $v !== null))->save();
                }
                $quality = $rx >= -24 ? 'good' : ($rx >= -26 ? 'fair' : ($rx >= -28 ? 'poor' : 'critical'));
                $out['bisa_dicek']       = true;
                $out['status']           = self::CONN_ONLINE;
                $out['redaman_rx']       = $rx;
                $out['redaman_tx']       = $live['tx'] !== null ? round((float) $live['tx'], 2) : null;
                $out['redaman_text']     = $rx . ' dBm (' . self::redamanText($quality) . ')';
                $out['terakhir_sinkron'] = self::waktu(now());
                $out['sumber']           = 'olt_langsung';
                return $out;
            }
            $out['sumber'] = 'sinkronisasi';
            $alasanLive = $live['alasan'] ? 'pembacaan langsung dari OLT tidak berhasil (' . $live['alasan'] . '); ' : '';

            if (!$onu) {
                $out['alasan'] = $alasanLive . 'perangkat ONU pelanggan ini belum ditemukan di data OLT (serial number maupun port/ID ONU-nya tidak cocok dengan hasil sinkronisasi)';
                return $out;
            }

            $out['terakhir_sinkron'] = self::waktu($onu->last_synced_at);
            if ($onu->rx_power !== null) {
                $out['redaman_rx']   = round((float) $onu->rx_power, 2);
                $out['redaman_text'] = $out['redaman_rx'] . ' dBm (' . self::redamanText($onu->rx_quality) . ')';
            }

            // Data basi = keadaan lama, bukan keadaan sekarang.
            $sync = $onu->last_synced_at;
            if (!$sync || $sync->lt(now()->subHours(self::ONU_STALE_HOURS))) {
                $out['alasan'] = $alasanLive . 'data perangkat ONU terakhir disinkronkan dari OLT '
                    . ($out['terakhir_sinkron'] ? $out['terakhir_sinkron'] : 'entah kapan')
                    . ', belum tentu menggambarkan keadaan sekarang';
                return $out;
            }

            $out['bisa_dicek'] = true;
            $out['status'] = match ((string) $onu->status) {
                'online'  => self::CONN_ONLINE,
                'offline' => self::CONN_OFFLINE,
                default   => self::CONN_UNKNOWN,
            };
            if ($out['status'] === self::CONN_UNKNOWN) {
                $out['bisa_dicek'] = false;
                $out['alasan'] = 'status perangkat ONU tidak terbaca dari hasil sinkronisasi OLT';
            }
        } catch (\Throwable $e) {
            report($e);
            return ['status' => self::CONN_UNKNOWN, 'bisa_dicek' => false, 'redaman_rx' => null,
                    'redaman_text' => null, 'terakhir_sinkron' => null,
                    'alasan' => 'data perangkat ONU sedang tidak bisa dibaca dari sistem'];
        }
        return $out;
    }

    /**
     * Satu kalimat Indonesia biasa untuk diparafrase model. Wajib membedakan
     * "belum bisa kami cek dari sistem" (tidak tahu) dari "sedang tidak
     * tersambung" (tahu, dan memang putus).
     */
    private static function connectionSummary(array $radius, array $onu, bool $isolir): string
    {
        if ($radius['bisa_dicek']) {
            $kalimat = $radius['status'] === self::CONN_ONLINE
                ? 'Sambungan sedang aktif' . ($radius['sejak'] ? ' sejak ' . $radius['sejak'] : '') . '.'
                : 'Sambungan sedang tidak tersambung'
                    . ($radius['terakhir_terlihat'] ? ', terakhir terlihat ' . $radius['terakhir_terlihat'] : '') . '.';
        } else {
            $kalimat = 'Status sambungan belum bisa kami cek dari sistem (' . $radius['alasan'] . ').';
        }

        if ($onu['bisa_dicek']) {
            $kalimat .= $onu['status'] === self::CONN_ONLINE
                ? ' Perangkat ONU di lokasi pelanggan terpantau hidup'
                    . ($onu['redaman_text'] ? ', redaman ' . $onu['redaman_text'] : '') . '.'
                : ' Perangkat ONU di lokasi pelanggan terpantau mati atau putus dari OLT.';
        } else {
            $kalimat .= ' Kondisi perangkat ONU belum bisa kami cek (' . $onu['alasan'] . ').';
        }

        if ($isolir) {
            $kalimat .= ' Layanan pelanggan ini juga sedang berstatus isolir.';
        }
        return $kalimat;
    }

    /** Mutu redaman (OnuData::rx_quality) dalam bahasa pelanggan. */
    private static function redamanText(string $quality): string
    {
        return match ($quality) {
            'good'     => 'normal',
            'fair'     => 'masih wajar',
            'poor'     => 'lemah',
            'critical' => 'sangat lemah',
            default    => 'tidak diketahui',
        };
    }

    /** Penyebab putus RADIUS (acctterminatecause) dalam bahasa pelanggan; tak dikenal = apa adanya. */
    private static function disconnectText(?string $cause): ?string
    {
        $cause = trim((string) $cause);
        if ($cause === '') return null;
        return match ($cause) {
            'User-Request'     => 'perangkat pelanggan memutus sendiri (modem/router dimatikan atau di-restart)',
            'Lost-Carrier'     => 'jalur ke perangkat pelanggan terputus (kabel/sinyal hilang)',
            'Lost-Service'     => 'layanan di sisi jaringan terputus',
            'Idle-Timeout'     => 'sesi diputus karena tidak ada aktivitas',
            'Session-Timeout'  => 'sesi habis waktunya dan harus menyambung ulang',
            'Admin-Reset'      => 'sesi diputus dari sisi admin jaringan',
            'NAS-Request'      => 'sesi diputus oleh perangkat jaringan (router)',
            'NAS-Reboot'       => 'perangkat jaringan (router) melakukan restart',
            'Port-Error'       => 'terjadi gangguan pada port perangkat jaringan',
            'Ghost-Cleanup', 'Stale-Cleanup' => 'catatan sesi lama dirapikan sistem (bukan gangguan di sisi pelanggan)',
            default            => $cause,
        };
    }

    /** Waktu dari RADIUS/OLT → "d/m/Y H:i"; kosong / tak terbaca = null. */
    private static function waktu($value): ?string
    {
        if ($value === null || $value === '' || str_starts_with((string) $value, '0000')) return null;
        try {
            return Carbon::parse($value)->format('d/m/Y H:i');
        } catch (\Throwable) {
            return null;
        }
    }

    private function safeUrl(callable $make): ?string
    {
        try { return $make(); } catch (\Throwable $e) { report($e); return null; }
    }

    private static function rupiah($n): string
    {
        return 'Rp ' . number_format((float) $n, 0, ',', '.');
    }

    /** get_customer untuk satu pelanggan milik pengirim, di perusahaannya sendiri. */
    private function runGetCustomer(array $target): array
    {
        self::useCompany($target['company']);
        $result = $this->tools->execute('get_customer', ['customer_id' => $target['customer_id']]);
        $result = json_decode(json_encode($result), true) ?: [];

        // get_customer juga mencocokkan nama; pastikan yang kembali memang sasaran.
        if (!isset($result['error']) && ($result['customer_id'] ?? null) !== $target['customer_id']) {
            return ['status' => 500, 'company' => $target['company'], 'customer_id' => $target['customer_id'],
                    'result' => ['error' => 'Data pelanggan tidak dapat dipastikan.']];
        }
        return ['status' => 200, 'company' => $target['company'], 'customer_id' => $target['customer_id'], 'result' => $result];
    }

    /** Tetapkan konteks perusahaan (a|b) untuk sisa request: CompanyContext + koneksi default. */
    public static function useCompany(string $company): void
    {
        $id   = $company === 'b' ? CompanyContext::COMPANY_B : CompanyContext::COMPANY_A;
        $conn = $company === 'b' ? CompanyContext::CONNECTION_B : CompanyContext::CONNECTION_A;
        app(CompanyContext::class)->set($id);
        config(['database.default' => $conn]);
        DB::setDefaultConnection($conn);
    }

    // ── Pelanggan milik pengirim ────────────────────────────────────────────

    /**
     * Semua pelanggan milik nomor pengirim: yang nomor WhatsApp/HP-nya terdaftar
     * (langsung, tanpa verifikasi), ditambah yang sudah diverifikasi lewat ID
     * pelanggan atau nomor HP terdaftar (masih berlaku).
     *
     * $berlakuSampai diisi UNIX timestamp kedaluwarsa verifikasi yang paling
     * CEPAT habis (bot perlu memperingatkan pelanggan sebelum sesi putus), atau
     * null bila pengirim hanya dikenali lewat nomor terdaftar — pengenalan itu
     * tidak pernah kedaluwarsa. Entri cache lama yang belum menyimpan waktu
     * kedaluwarsa dianggap "tidak diketahui": tetap dipakai, tapi tidak
     * dilaporkan (null).
     */
    public function senderCustomers(string $normalized, ?int &$berlakuSampai = null): array
    {
        $berlakuSampai = null;
        $rows = array_map(fn ($r) => $r + ['verifikasi' => 'nomor_terdaftar'], $this->findCustomersByWhatsapp($normalized));
        $seen = array_flip(array_map(fn ($r) => $r['company'] . '|' . $r['id'], $rows));

        foreach ($this->activeVerifications($normalized) as $v) {
            $c = $this->customerRow($v['company'] ?? '', (string) ($v['customer_id'] ?? ''));
            if ($c && !isset($seen[$c['company'] . '|' . $c['id']])) {
                $rows[] = $c + ['verifikasi' => $v['via'] ?? 'id_pelanggan'];
                $seen[$c['company'] . '|' . $c['id']] = true;
                $until = self::entryUntil($v);
                if ($until !== null && ($berlakuSampai === null || $until < $berlakuSampai)) {
                    $berlakuSampai = $until;
                }
            }
        }
        return $rows;
    }

    /**
     * Entri verifikasi nomor pengirim yang MASIH berlaku. Tiap entri menyimpan
     * waktu kedaluwarsanya sendiri (`until`) sehingga verifikasi baru untuk
     * pelanggan lain tidak ikut memperpanjang yang lama. Entri lama (dibuat
     * sebelum `until` ada) tidak punya waktu kedaluwarsa sendiri → tetap dipakai
     * selama kunci cache-nya hidup.
     *
     * @return array<int, array>
     */
    private function activeVerifications(string $sender): array
    {
        $now = now()->getTimestamp();
        return array_values(array_filter(
            (array) Cache::get(self::verifyCacheKey($sender), []),
            function ($v) use ($now) {
                if (!is_array($v)) return false;
                $until = self::entryUntil($v);
                return $until === null || $until > $now;
            }
        ));
    }

    /** Waktu kedaluwarsa satu entri verifikasi (UNIX timestamp), null bila entri lama tanpa `until`. */
    private static function entryUntil(array $entry): ?int
    {
        $until = $entry['until'] ?? null;
        return is_numeric($until) ? (int) $until : null;
    }

    /**
     * Pasangan waktu kedaluwarsa untuk respons API: [format manusia, RFC3339
     * lengkap dengan offset zona waktu]. Null → [null, null] (tidak kedaluwarsa
     * / tidak diketahui).
     *
     * @return array{0:?string, 1:?string}
     */
    public static function expiryPair(?int $timestamp): array
    {
        if ($timestamp === null) return [null, null];
        $t = Carbon::createFromTimestamp($timestamp, config('app.timezone'));
        return [$t->toDateTimeString(), $t->toRfc3339String()];
    }

    /**
     * Pelanggan dengan nomor WhatsApp (atau No. HP) terdaftar tertentu, dari KEDUA
     * perusahaan (bot belum tahu pelanggan ada di A atau B). Kolom dipilih eksplisit — tidak pernah
     * memuat password portal, KTP, atau foto.
     */
    public function findCustomersByWhatsapp(string $normalized): array
    {
        $variants = Customer::phoneVariants($normalized);
        $rows = [];
        foreach (self::companies() as $conn => $company) {
            $q = $this->customerQuery($conn)
                ->where(fn ($w) => $w->whereIn('whatsapp', $variants)->orWhereIn('phone', $variants))
                ->orderBy('id');
            foreach ($q->get() as $c) {
                $rows[] = $this->toRow($c, $company);
            }
        }
        return $rows;
    }

    /**
     * Verifikasi pengirim yang nomornya TIDAK terdaftar. Nomor terdaftar tidak
     * pernah melewati ini (langsung dikenali di senderCustomers()).
     *
     *  - mode salah_satu (default): cukup SALAH SATU — ID pelanggan ATAU nomor
     *    HP/WhatsApp yang terdaftar. Nomor terdaftar bisa milik beberapa layanan
     *    → semuanya diberikan.
     *  - mode id_kode (ketat): ID pelanggan + 4 digit terakhir nomor terdaftar.
     *
     * Berhasil → nomor pengirim boleh mengakses pelanggan itu selama
     * `verifikasi_jam`. Pesan gagal sengaja sama untuk semua sebab agar data
     * pelanggan tidak bisa ditebak; percobaan salah dibatasi per nomor pengirim
     * dan per ID/nomor yang dicoba.
     *
     * @return array{status:string, retry_after?:int, sisa?:int, pelanggan?:array, berlaku_sampai?:string, berlaku_sampai_iso?:string}
     *   status: ok | gagal | terkunci
     */
    public function verifySender(string $sender, string $customerId, string $nomor, string $kode): array
    {
        $byCode    = self::verifyNeedsCode();
        $senderKey = 'integrasi-verif|wa|' . $sender;
        $idKeys    = [];
        if ($customerId !== '')          $idKeys[] = 'integrasi-verif|id|' . mb_strtolower($customerId);
        if ($nomor !== '' && !$byCode)   $idKeys[] = 'integrasi-verif|no|' . $nomor;

        $maxSender = self::maxPerSender();
        foreach ([[$senderKey, $maxSender], ...array_map(fn ($k) => [$k, self::maxPerCustomer()], $idKeys)] as [$k, $max]) {
            if (RateLimiter::tooManyAttempts($k, $max)) {
                return ['status' => 'terkunci', 'retry_after' => RateLimiter::availableIn($k)];
            }
        }

        $found = []; // [[row, via], ...]
        if ($customerId !== '') {
            foreach (self::companies() as $conn => $company) {
                $c = $this->customerQuery($conn)->where('customer_id', $customerId)->first();
                if (!$c) continue;
                if ($byCode && !self::kodeCocok($c, $kode)) break;
                $found[] = [$this->toRow($c, $company), 'id_pelanggan'];
                break;
            }
        }
        if (!$found && !$byCode && $nomor !== '') {
            foreach ($this->findCustomersByWhatsapp($nomor) as $row) {
                $found[] = [$row, 'nomor_hp'];
            }
        }

        if (!$found) {
            RateLimiter::hit($senderKey, 1800);
            foreach ($idKeys as $k) RateLimiter::hit($k, 3600);
            return ['status' => 'gagal', 'sisa' => max(0, $maxSender - RateLimiter::attempts($senderKey))];
        }

        RateLimiter::clear($senderKey);
        $until = now()->addHours(self::verifyHours());
        // Tiap entri membawa waktu kedaluwarsanya sendiri: verifikasi baru untuk
        // pelanggan lain TIDAK memperpanjang sesi pelanggan yang sudah ada.
        $list  = $this->activeVerifications($sender);
        foreach ($found as [$row, $via]) {
            $list = array_values(array_filter($list,
                fn ($v) => !(($v['company'] ?? '') === $row['company'] && ($v['customer_id'] ?? '') === $row['customer_id'])));
            $list[] = ['company' => $row['company'], 'customer_id' => $row['customer_id'], 'via' => $via,
                       'until'   => $until->getTimestamp()];
        }
        // TTL kunci cache = entri yang paling lama hidup, supaya menurunkan
        // `verifikasi_jam` tidak memotong sesi yang sudah berjalan.
        $ttlUntil = max([$until->getTimestamp(), ...array_filter(array_map([self::class, 'entryUntil'], $list), fn ($t) => $t !== null)]);
        Cache::put(self::verifyCacheKey($sender), $list, Carbon::createFromTimestamp($ttlUntil, config('app.timezone')));
        self::touchIndex($sender, $ttlUntil);

        [$sampai, $sampaiIso] = self::expiryPair($until->getTimestamp());
        return [
            'status'             => 'ok',
            'pelanggan'          => array_map(fn ($f) => $f[0] + ['verifikasi' => $f[1]], $found),
            'berlaku_sampai'     => $sampai,
            'berlaku_sampai_iso' => $sampaiIso,
        ];
    }

    /** Cabut semua verifikasi (ID/nomor) untuk nomor pengirim (mis. pelanggan minta "keluar"). */
    /**
     * Mode ketat: 4 digit terakhir nomor terdaftar. Nomor pelanggan bisa
     * tersimpan di kolom `whatsapp` ATAU `phone` — pencarian lewat nomor
     * memang menerima keduanya (findCustomersByWhatsapp), jadi verifikasi
     * harus menerima keduanya juga. Kalau hanya `whatsapp` yang dicek,
     * pelanggan yang nomornya cuma terisi di `phone` tidak akan pernah bisa
     * lolos mode ketat meski menyebut 4 digit yang benar.
     */
    private static function kodeCocok(Customer $c, string $kode): bool
    {
        if (!preg_match('/^\d{4}$/', $kode)) return false;

        $ok = false;
        foreach ([$c->whatsapp, $c->phone] as $raw) {
            $nomor = Customer::normalizePhoneNumber((string) $raw);
            // Tanpa short-circuit: waktu bandingnya tidak bergantung kolom mana
            // yang cocok.
            $ok = (strlen($nomor) >= 4 && hash_equals(substr($nomor, -4), $kode)) || $ok;
        }
        return $ok;
    }

    public function forgetVerification(string $sender): void
    {
        Cache::forget(self::verifyCacheKey($sender));
        self::touchIndex($sender, null);
    }

    /**
     * Daftar nomor yang sedang terverifikasi lewat ID pelanggan (untuk halaman
     * Pengaturan). Cache tidak bisa di-scan, jadi ada indeks kecil terpisah.
     *
     * @return array<int, array{whatsapp:string, berlaku_sampai:string, pelanggan:array}>
     */
    public function verifiedSenders(): array
    {
        $out = [];
        foreach ((array) Cache::get(self::INDEX_KEY, []) as $sender => $until) {
            if ($until <= now()->getTimestamp()) continue;
            $entries = $this->activeVerifications((string) $sender);
            $rows = array_values(array_filter(array_map(
                function ($v) {
                    $row = $this->customerRow($v['company'] ?? '', (string) ($v['customer_id'] ?? ''));
                    return $row ? $row + ['verifikasi' => $v['via'] ?? 'id_pelanggan'] : null;
                }, $entries)));
            if (!$rows) continue;
            // Yang ditampilkan = sesi yang paling cepat habis (entri lama tanpa
            // `until` jatuh ke masa berlaku kunci cache-nya).
            $habis = array_filter(array_map([self::class, 'entryUntil'], $entries), fn ($t) => $t !== null);
            $out[] = ['whatsapp' => (string) $sender, 'berlaku_sampai' => date('Y-m-d H:i:s', $habis ? min($habis) : $until), 'pelanggan' => $rows];
        }
        usort($out, fn ($a, $b) => strcmp($b['berlaku_sampai'], $a['berlaku_sampai']));
        return $out;
    }

    private const INDEX_KEY = 'integrasi:verifikasi:index';

    /** Perbarui indeks nomor terverifikasi; $until null = hapus. Entri kedaluwarsa ikut dibuang. */
    private static function touchIndex(string $sender, ?int $until): void
    {
        Cache::lock(self::INDEX_KEY . ':lock', 5)->block(5, function () use ($sender, $until) {
            $index = array_filter((array) Cache::get(self::INDEX_KEY, []), fn ($t) => $t > time());
            if ($until === null) unset($index[$sender]); else $index[$sender] = $until;
            $max = $index ? max($index) : time() + 60;
            Cache::put(self::INDEX_KEY, $index, max(60, $max - time()));
        });
    }

    private static function verifyCacheKey(string $sender): string
    {
        return 'integrasi:verifikasi:' . $sender;
    }

    private static function companies(): array
    {
        return [CompanyContext::CONNECTION_A => 'a', CompanyContext::CONNECTION_B => 'b'];
    }

    private function customerQuery(string $conn)
    {
        return Customer::on($conn)
            ->with(['package:id,name', 'zone:id,name', 'odp:id,name', 'oltDevice:id,name'])
            // `phone` ikut diambil hanya untuk pencocokan 4 digit mode ketat;
            // toRow() tidak pernah mengirimkannya keluar. Kolom zona/ODP/OLT
            // dikirim sebagai NAMA agar MyAsistant bisa mencocokkan pelanggan
            // dengan maintenance area tanpa tahu id internal billing.
            ->select(['id', 'customer_id', 'name', 'whatsapp', 'phone', 'status', 'service_status',
                      'package_id', 'installation_address', 'address', 'zone_id', 'odp_id', 'olt_device_id']);
    }

    private function customerRow(string $company, string $customerId): ?array
    {
        $conn = array_search($company, self::companies(), true);
        if ($conn === false || $customerId === '') return null;
        $c = $this->customerQuery($conn)->where('customer_id', $customerId)->first();
        return $c ? $this->toRow($c, $company) : null;
    }

    private function toRow(Customer $c, string $company): array
    {
        return [
            'company'        => $company,
            'id'             => $c->id,
            'customer_id'    => $c->customer_id,
            'name'           => $c->name,
            'whatsapp'       => $c->whatsapp,
            'status'         => $c->status,
            'service_status' => $c->service_status,
            'package'        => $c->package?->name,
            'address'        => Str::limit(trim((string) ($c->installation_address ?: $c->address)), 80),
            // Lokasi layanan, untuk pencocokan maintenance area di MyAsistant.
            'zone'           => $c->zone?->name,
            'zone_id'        => $c->zone_id,
            'odp'            => $c->odp?->name,
            'odp_id'         => $c->odp_id,
            'olt'            => $c->oltDevice?->name,
            'olt_id'         => $c->olt_device_id,
        ];
    }

    /**
     * Daftar area yang bisa dipakai MyAsistant untuk maintenance area: zona,
     * ODP, dan OLT aktif dari setiap perusahaan, beserta jumlah pelanggannya.
     * Nama yang dikirim di sini sama persis dengan `zone`/`odp`/`olt` di
     * toRow(), jadi pencocokan di sisi bot bisa persis, bukan tebak-tebakan.
     * Satu koneksi yang gagal (tabel belum ada, DB mati) tidak menggagalkan
     * jawaban: areanya saja yang kosong.
     */
    public function areas(): array
    {
        $out = [];
        foreach (self::companies() as $conn => $company) {
            try {
                foreach (Zone::on($conn)->where('is_active', true)->withCount('customers')->orderBy('name')->get(['id', 'name']) as $z) {
                    $out[] = ['kind' => 'zona', 'id' => $z->id, 'name' => $z->name, 'company' => $company,
                              'zone' => null, 'customers' => (int) $z->customers_count];
                }
            } catch (\Throwable $e) { report($e); }
            try {
                foreach (Odp::on($conn)->where('is_active', true)->with('zone:id,name')->withCount('customers')->orderBy('name')->get(['id', 'name', 'zone_id']) as $o) {
                    $out[] = ['kind' => 'odp', 'id' => $o->id, 'name' => $o->name, 'company' => $company,
                              'zone' => $o->zone?->name, 'customers' => (int) $o->customers_count];
                }
            } catch (\Throwable $e) { report($e); }
            try {
                foreach (OltDevice::on($conn)->where('is_active', true)->with('zone:id,name')->withCount('customers')->orderBy('name')->get(['id', 'name', 'zone_id']) as $d) {
                    $out[] = ['kind' => 'olt', 'id' => $d->id, 'name' => $d->name, 'company' => $company,
                              'zone' => $d->zone?->name, 'customers' => (int) $d->customers_count];
                }
            } catch (\Throwable $e) { report($e); }
        }
        return ['ok' => true, 'count' => count($out), 'areas' => $out];
    }

    // ── Kunci layanan ───────────────────────────────────────────────────────

    public static function currentKey(): ?string
    {
        $key = Setting::getSecret(self::KEY_SETTING);
        return ($key === null || $key === '') ? null : (string) $key;
    }

    /** Apakah $given sama dengan kunci aktif (hash_equals, tahan timing attack). */
    public static function keyMatches(?string $given): bool
    {
        $expected = self::currentKey();
        return $expected !== null && is_string($given) && $given !== '' && hash_equals($expected, $given);
    }

    /** Buat kunci baru (menggantikan yang lama). Mengembalikan kunci BARU — tampilkan sekali saja. */
    public static function rotateKey(): string
    {
        $key = 'msk_' . bin2hex(random_bytes(32));
        Setting::setSecret(self::KEY_SETTING, $key, 'Kunci layanan integrasi (MyAsistant)', 'integrasi');
        Setting::set(self::ROTATED_AT_SETTING, now()->toDateTimeString(), 'Kunci integrasi terakhir dirotasi', 'text', 'integrasi');
        return $key;
    }

    /** Status untuk kartu Pengaturan & perintah artisan. TIDAK memuat kunci. */
    public static function status(): array
    {
        $logs = fn () => DB::connection(CompanyContext::CONNECTION_A)->table('system_logs')
            ->where('type', self::LOG_TYPE);
        $since = now()->subDay();
        $lastOk = null; $ok24 = 0; $fail24 = 0;
        try {
            $lastOk = $logs()->where('level', 'info')->max('created_at');
            $ok24   = $logs()->where('level', 'info')->where('created_at', '>=', $since)->count();
            $fail24 = $logs()->where('level', 'warning')->where('created_at', '>=', $since)->count();
        } catch (\Throwable) {
            // tabel log tak tersedia → status tetap tampil tanpa statistik
        }

        return [
            'configured'   => self::currentKey() !== null,
            'rotated_at'   => Setting::get(self::ROTATED_AT_SETTING) ?: null,
            'last_used_at' => $lastOk,
            'calls_24h'    => $ok24,
            'failed_24h'   => $fail24,
        ];
    }
}
