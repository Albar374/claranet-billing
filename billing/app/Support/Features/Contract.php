<?php

namespace App\Support\Features;

use App\Models\ContractTemplate;
use App\Models\Customer;
use App\Models\CustomerContract;
use App\Models\WhatsappTemplate;
use App\Services\CompanyContext;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * KONTRAK DIGITAL — perjanjian berlangganan + tanda tangan elektronik pelanggan.
 * Saklar: setting contract_enabled (default '0'), contract_auto_send (default '1').
 *
 * API publik (dipakai admin, portal, teknisi & fitur lain):
 *   Contract::enabled(): bool
 *   Contract::ready(?string $conn = null): bool
 *   Contract::forCustomer(Customer $c): ?CustomerContract          — kontrak terbaru non-void
 *   Contract::signUrl(CustomerContract $k): string                  — route contract.sign
 *   Contract::pdfUrl(CustomerContract $k): ?string                  — route contract.pdf (hanya bila signed)
 *   Contract::createAndSend(Customer $c, ?int $userId = null, bool $sendWa = true): CustomerContract
 *   Contract::statusLabel(string $status): string
 *   Contract::render(string $body, array $vars): string             — HTML aman (XSS-safe)
 *   Contract::sign(CustomerContract $k, string $name, string $dataUrl, ?string $ip, ?string $ua): CustomerContract
 *   Contract::void(CustomerContract $k, string $reason): void
 *
 * File (tanda tangan PNG & PDF) disimpan di disk PRIVAT 'local' (contracts/{conn}/{id}/...) dan hanya
 * dilayani lewat controller (token publik / admin).
 */
final class Contract
{
    public const DISK = 'local';
    public const MAX_SIGNATURE_BYTES = 512 * 1024;

    /** Placeholder yang didukung template → keterangan. */
    public const PLACEHOLDERS = [
        'nama_pelanggan' => 'Nama pelanggan',
        'id_pelanggan'   => 'ID pelanggan',
        'alamat'         => 'Alamat pemasangan',
        'no_hp'          => 'No. HP / WhatsApp',
        'nik'            => 'NIK / No. KTP',
        'paket'          => 'Nama paket',
        'kecepatan'      => 'Kecepatan paket',
        'harga'          => 'Harga paket per bulan',
        'tanggal_mulai'  => 'Tanggal mulai berlangganan',
        'jatuh_tempo'    => 'Jatuh tempo pembayaran',
        'nama_isp'       => 'Nama perusahaan (ISP)',
        'alamat_isp'     => 'Alamat perusahaan',
        'nomor_kontrak'  => 'Nomor kontrak',
        'tanggal'        => 'Tanggal kontrak dibuat',
    ];

    public const WA_SIGN_KEY   = 'contract_sign_request';
    public const WA_SIGNED_KEY = 'contract_signed';

    public const DEFAULT_WA_SIGN = "Halo {nama_pelanggan},\n\nTerima kasih telah berlangganan internet di {nama_isp}. "
        . "Mohon baca dan tanda tangani Perjanjian Berlangganan nomor {nomor_kontrak} melalui tautan berikut:\n\n{link_kontrak}\n\n"
        . "Tanda tangan cukup dilakukan dari HP Anda. Terima kasih.";

    public const DEFAULT_WA_SIGNED = "Halo {nama_pelanggan},\n\nPerjanjian Berlangganan nomor {nomor_kontrak} telah berhasil ditandatangani "
        . "pada {tanggal_tanda_tangan}. Salinan kontrak (PDF) dapat diunduh di:\n\n{link_pdf}\n\nTerima kasih — {nama_isp}";

    // ── Status & saklar ──────────────────────────────────────────────────────

    public static function enabled(): bool
    {
        return (string) setting('contract_enabled', '0') === '1';
    }

    public static function autoSend(): bool
    {
        return (string) setting('contract_auto_send', '1') === '1';
    }

    /** @var array<string,bool> koneksi yang tabelnya sudah terbukti ada (hanya hasil true di-cache). */
    private static array $readyConns = [];

    public static function ready(?string $conn = null): bool
    {
        $conn ??= DB::getDefaultConnection();
        if (!empty(self::$readyConns[$conn])) return true;
        try {
            $s = Schema::connection($conn);
            return self::$readyConns[$conn] = $s->hasTable('contract_templates') && $s->hasTable('customer_contracts');
        } catch (\Throwable) {
            return false;
        }
    }

    public static function statusLabel(string $status): string
    {
        return CustomerContract::STATUSES[$status] ?? ucfirst($status);
    }

    private static function conn($model): string
    {
        return $model->getConnectionName() ?: DB::getDefaultConnection();
    }

    // ── Baca ─────────────────────────────────────────────────────────────────

    /** Kontrak terbaru pelanggan yang tidak dibatalkan. */
    public static function forCustomer(Customer $c): ?CustomerContract
    {
        $conn = self::conn($c);
        if (!self::ready($conn)) return null;
        return CustomerContract::on($conn)->where('customer_id', $c->id)
            ->where('status', '!=', 'void')->latest('id')->first();
    }

    public static function signUrl(CustomerContract $k): string
    {
        return route('contract.sign', ['token' => $k->token]);
    }

    public static function pdfUrl(CustomerContract $k): ?string
    {
        if (!$k->isSigned()) return null;
        return route('contract.pdf', ['token' => $k->token]);
    }

    public static function defaultTemplate(?string $conn = null): ?ContractTemplate
    {
        $conn ??= DB::getDefaultConnection();
        if (!self::ready($conn)) return null;
        return ContractTemplate::on($conn)->active()->orderByDesc('is_default')->orderBy('id')->first();
    }

    /**
     * Cari kontrak berdasarkan token di semua DB perusahaan (pola PublicInvoiceController::findByToken).
     * Saat ketemu di mysql_b, default connection di-switch supaya relasi & tulisan konsisten.
     */
    public static function findByToken(string $token): ?CustomerContract
    {
        if (!preg_match('/^[A-Za-z0-9]{40}$/', $token)) return null;
        foreach (app(CompanyContext::class)->allConnections() as $conn) {
            try {
                if (!self::ready($conn)) continue;
                $k = CustomerContract::on($conn)->where('token', $token)->first();
                if ($k) {
                    // Samakan konteks request dengan DB tempat kontrak ditemukan (dua arah: admin yang
                    // sedang di perusahaan B membuka link kontrak perusahaan A tidak boleh tetap di B).
                    if ($conn !== DB::getDefaultConnection()) {
                        DB::setDefaultConnection($conn);
                        config(['database.default' => $conn]);
                        app(CompanyContext::class)->set($conn === CompanyContext::CONNECTION_B ? CompanyContext::COMPANY_B : CompanyContext::COMPANY_A);
                    }
                    return $k;
                }
            } catch (\Throwable) {
                // koneksi tidak tersedia → coba berikutnya
            }
        }
        return null;
    }

    // ── Data & render ────────────────────────────────────────────────────────

    public static function companyName(?string $conn = null): string
    {
        $conn ??= DB::getDefaultConnection();
        if ($conn === CompanyContext::CONNECTION_B && !CompanyContext::singleCompany()) {
            $b = trim((string) setting('company_b_name', ''));
            if ($b !== '') return $b;
        }
        return (string) setting('company_name', config('app.name'));
    }

    public static function companyAddress(): string
    {
        return (string) setting('company_address', '');
    }

    public static function date($value): string
    {
        if (!$value) return '-';
        try {
            return Carbon::parse($value)->locale('id')->isoFormat('D MMMM YYYY');
        } catch (\Throwable) {
            return (string) $value;
        }
    }

    public static function rp($amount): string
    {
        return 'Rp ' . number_format((float) $amount, 0, ',', '.');
    }

    public static function speedLabel($kbps): string
    {
        $kbps = (int) $kbps;
        if ($kbps <= 0) return '-';
        if ($kbps >= 1024) {
            $m = $kbps / 1024;
            return (fmod($m, 1.0) == 0.0 ? (string) (int) $m : rtrim(rtrim(number_format($m, 1, ',', ''), '0'), ',')) . ' Mbps';
        }
        return $kbps . ' Kbps';
    }

    /** Nilai placeholder (teks biasa — di-escape oleh render()). */
    public static function variables(Customer $c, ?CustomerContract $k = null): array
    {
        $c->loadMissing('package');
        $pkg = $c->package;
        $conn = self::conn($c);

        $due = '-';
        if ($c->billing_date) {
            $due = 'tanggal ' . (int) $c->billing_date . ' setiap bulan';
            if ((int) $c->invoice_due_days > 0) $due .= ' (paling lambat ' . (int) $c->invoice_due_days . ' hari setelah tagihan terbit)';
        } elseif ((int) $c->invoice_due_days > 0) {
            $due = (int) $c->invoice_due_days . ' hari setelah tagihan terbit';
        }

        $kecepatan = '-';
        if ($pkg) {
            $kecepatan = self::speedLabel($pkg->speed_download);
            if ($kecepatan === '-' && $pkg->speed_limit) $kecepatan = (string) $pkg->speed_limit;
        }

        return [
            'nama_pelanggan' => (string) $c->name,
            'id_pelanggan'   => (string) ($c->customer_id ?: '-'),
            'alamat'         => (string) ($c->installation_address ?: ($c->address ?: '-')),
            'no_hp'          => (string) ($c->whatsapp ?: '-'),
            'nik'            => (string) ($c->id_card ?: '-'),
            'paket'          => (string) ($pkg?->name ?: '-'),
            'kecepatan'      => $kecepatan,
            'harga'          => $pkg ? self::rp($pkg->price) : '-',
            'tanggal_mulai'  => self::date($c->join_date ?: now()),
            'jatuh_tempo'    => $due,
            'nama_isp'       => self::companyName($conn),
            'alamat_isp'     => self::companyAddress() ?: '-',
            'nomor_kontrak'  => (string) ($k?->number ?: '-'),
            'tanggal'        => self::date($k?->created_at ?: now()),
        ];
    }

    /** Data contoh untuk pratinjau template. */
    public static function sampleVars(): array
    {
        return [
            'nama_pelanggan' => 'Budi Santoso',
            'id_pelanggan'   => 'PLG000123',
            'alamat'         => 'Jl. Merdeka No. 10, RT 01/RW 02',
            'no_hp'          => '6281234567890',
            'nik'            => '3201010101010001',
            'paket'          => 'Home 20 Mbps',
            'kecepatan'      => '20 Mbps',
            'harga'          => 'Rp 200.000',
            'tanggal_mulai'  => self::date(now()),
            'jatuh_tempo'    => 'tanggal 10 setiap bulan',
            'nama_isp'       => self::companyName(),
            'alamat_isp'     => self::companyAddress() ?: '-',
            'nomor_kontrak'  => 'KTR/' . now()->format('Y/m') . '/000123',
            'tanggal'        => self::date(now()),
        ];
    }

    /**
     * Render body template → HTML aman. Seluruh teks template DAN nilai placeholder di-escape;
     * format yang didukung (dari teks template saja, bukan dari nilai):
     *   "# Judul" / "## Sub judul" di awal baris, **tebal**, baris kosong = paragraf baru, enter = baris baru.
     */
    public static function render(string $body, array $vars): string
    {
        $body = str_replace(["\r\n", "\r"], "\n", $body);
        $blocks = preg_split("/\n{2,}/", trim($body)) ?: [];

        $inline = function (string $text) use ($vars): string {
            $html = e($text);
            $html = preg_replace('/\*\*(.+?)\*\*/s', '<strong>$1</strong>', $html);
            // Placeholder TERAKHIR agar nilai (mis. nama berisi "**") tidak ikut diformat.
            return preg_replace_callback('/\{([a-z_]+)\}/', function ($m) use ($vars) {
                return array_key_exists($m[1], $vars) ? e((string) $vars[$m[1]]) : $m[0];
            }, $html);
        };

        $out = [];
        foreach ($blocks as $block) {
            $lines = explode("\n", $block);
            $buf = [];
            $flush = function () use (&$buf, &$out) {
                if ($buf) $out[] = '<p>' . implode('<br>', $buf) . '</p>';
                $buf = [];
            };
            foreach ($lines as $line) {
                $line = rtrim($line);
                if (preg_match('/^##\s+(.+)$/', $line, $m)) {
                    $flush();
                    $out[] = '<h3>' . $inline($m[1]) . '</h3>';
                } elseif (preg_match('/^#\s+(.+)$/', $line, $m)) {
                    $flush();
                    $out[] = '<h2>' . $inline($m[1]) . '</h2>';
                } else {
                    $buf[] = $inline($line);
                }
            }
            $flush();
        }
        return implode("\n", $out);
    }

    // ── Buat & kirim ─────────────────────────────────────────────────────────

    /**
     * Buat kontrak dari template default lalu (opsional) kirim WA link tanda tangan.
     * Idempoten: bila sudah ada kontrak draft/sent → kirim ulang saja; bila sudah signed → dikembalikan apa adanya.
     * Melempar RuntimeException bila tabel/template belum siap.
     */
    public static function createAndSend(Customer $c, ?int $userId = null, bool $sendWa = true, ?ContractTemplate $template = null): CustomerContract
    {
        $conn = self::conn($c);
        if (!self::ready($conn)) throw new \RuntimeException('Fitur Kontrak Digital belum siap (migration belum dijalankan).');

        $existing = self::forCustomer($c);
        if ($existing) {
            if ($existing->isSignable()) {
                if ($existing->status === 'draft') $existing->update(['status' => 'sent', 'sent_at' => now()]);
                if ($sendWa) self::sendSignRequest($existing);
            }
            return $existing;
        }

        $template ??= self::defaultTemplate($conn);
        if (!$template) throw new \RuntimeException('Belum ada template kontrak aktif. Buat template terlebih dahulu.');

        $k = DB::connection($conn)->transaction(function () use ($conn, $c, $userId, $template, $sendWa) {
            $k = CustomerContract::on($conn)->create([
                'customer_id'   => $c->id,
                'customer_name' => Str::limit((string) $c->name, 250, ''),
                'customer_code' => Str::limit((string) $c->customer_id, 30, ''),
                'template_id' => $template->id,
                'number'      => 'TMP-' . Str::random(30),
                'token'       => self::newToken($conn),
                'status'      => $sendWa ? 'sent' : 'draft', // draft tetap bisa ditandatangani (mis. di HP teknisi)
                'sent_at'     => $sendWa ? now() : null,
                'created_by'  => $userId,
            ]);
            $k->number = 'KTR/' . now()->format('Y/m') . '/' . str_pad((string) $k->id, 6, '0', STR_PAD_LEFT);
            $k->body_snapshot = self::render((string) $template->body, self::variables($c, $k));
            $k->save();
            return $k;
        });

        if ($sendWa) self::sendSignRequest($k);
        return $k;
    }

    private static function newToken(string $conn): string
    {
        do {
            $token = Str::random(40);
        } while (CustomerContract::on($conn)->where('token', $token)->exists());
        return $token;
    }

    /** Batalkan kontrak (tidak bisa untuk kontrak yang sudah ditandatangani? — boleh, dengan alasan). */
    public static function void(CustomerContract $k, string $reason): void
    {
        if ($k->isVoid()) throw new \RuntimeException('Kontrak sudah dibatalkan.');
        $k->update(['status' => 'void', 'voided_reason' => Str::limit(trim($reason), 490, '')]);
    }

    // ── Tanda tangan ─────────────────────────────────────────────────────────

    /** Validasi data URL PNG tanda tangan → biner PNG. Melempar RuntimeException bila tidak valid. */
    public static function decodeSignature(string $dataUrl): string
    {
        if (!preg_match('#^data:image/png;base64,([A-Za-z0-9+/]+={0,2})$#', trim($dataUrl), $m)) {
            throw new \RuntimeException('Format tanda tangan tidak valid.');
        }
        if (strlen($m[1]) > (int) ceil(self::MAX_SIGNATURE_BYTES * 4 / 3) + 4) {
            throw new \RuntimeException('Ukuran tanda tangan terlalu besar.');
        }
        $bin = base64_decode($m[1], true);
        if ($bin === false || strlen($bin) < 67 || strlen($bin) > self::MAX_SIGNATURE_BYTES) {
            throw new \RuntimeException('Tanda tangan tidak valid.');
        }
        if (!str_starts_with($bin, "\x89PNG\r\n\x1a\n")) {
            throw new \RuntimeException('Tanda tangan harus berupa gambar PNG.');
        }
        $size = @getimagesizefromstring($bin);
        if (!$size || ($size[2] ?? null) !== IMAGETYPE_PNG || $size[0] < 10 || $size[1] < 10 || $size[0] > 4000 || $size[1] > 4000) {
            throw new \RuntimeException('Gambar tanda tangan tidak valid.');
        }
        return $bin;
    }

    /** sha256 atas isi final kontrak + identitas penanda tangan + sha256 gambar tanda tangan. */
    public static function computeHash(CustomerContract $k, string $signatureBinary): string
    {
        return hash('sha256', implode("\n", [
            (string) $k->number,
            (string) $k->body_snapshot,
            (string) $k->signer_name,
            $k->signed_at ? $k->signed_at->copy()->utc()->format('Y-m-d\TH:i:s\Z') : '',
            (string) $k->signed_ip,
            hash('sha256', $signatureBinary),
        ]));
    }

    /** Cek integritas: hash tersimpan cocok dengan isi + tanda tangan saat ini. */
    public static function verify(CustomerContract $k): bool
    {
        if (!$k->isSigned() || !$k->document_hash || !$k->signature_path) return false;
        $disk = Storage::disk(self::DISK);
        if (!$disk->exists($k->signature_path)) return false;
        return hash_equals($k->document_hash, self::computeHash($k, (string) $disk->get($k->signature_path)));
    }

    /**
     * Tanda tangani kontrak. Melempar RuntimeException (pesan Indonesia) bila tidak bisa.
     * PDF dibuat setelah status signed; kegagalan PDF tidak membatalkan tanda tangan (dibuat ulang saat diunduh).
     */
    public static function sign(CustomerContract $k, string $signerName, string $dataUrl, ?string $ip = null, ?string $userAgent = null): CustomerContract
    {
        $conn = self::conn($k);
        $signerName = trim(preg_replace('/\s+/', ' ', strip_tags($signerName)));
        if ($signerName === '' || mb_strlen($signerName) > 150) throw new \RuntimeException('Nama penanda tangan wajib diisi (maks. 150 karakter).');
        $png = self::decodeSignature($dataUrl);

        $dir = "contracts/{$conn}/{$k->id}";
        $sigPath = "{$dir}/signature-" . Str::random(8) . '.png';

        $signed = DB::connection($conn)->transaction(function () use ($conn, $k, $signerName, $png, $ip, $userAgent, $sigPath) {
            $row = CustomerContract::on($conn)->whereKey($k->id)->lockForUpdate()->first();
            if (!$row) throw new \RuntimeException('Kontrak tidak ditemukan.');
            if ($row->isSigned()) throw new \RuntimeException('Kontrak ini sudah ditandatangani.');
            if ($row->isVoid()) throw new \RuntimeException('Kontrak ini sudah dibatalkan dan tidak dapat ditandatangani.');

            Storage::disk(self::DISK)->put($sigPath, $png);

            $row->signer_name       = $signerName;
            $row->signature_path    = $sigPath;
            $row->signed_at         = now()->startOfSecond();
            $row->signed_ip         = $ip ? Str::limit($ip, 45, '') : null;
            $row->signed_user_agent = $userAgent ? Str::limit($userAgent, 490, '') : null;
            $row->status            = 'signed';
            $row->document_hash     = self::computeHash($row, $png);
            $row->save();
            return $row;
        });

        try {
            self::generatePdf($signed);
        } catch (\Throwable $e) {
            Log::warning("[Contract] PDF #{$signed->id} gagal: " . $e->getMessage());
        }

        try {
            self::sendSignedConfirmation($signed);
        } catch (\Throwable $e) {
            Log::warning("[Contract] WA konfirmasi #{$signed->id} gagal: " . $e->getMessage());
        }

        return $signed;
    }

    // ── PDF ──────────────────────────────────────────────────────────────────

    /** Data gambar (data URI) untuk PDF: logo perusahaan & tanda tangan. */
    public static function logoDataUri(): ?string
    {
        try {
            $path = brand_logo_path();
            $file = str_starts_with($path, 'img/') ? public_path($path) : Storage::disk('public')->path($path);
            if (!$file || !is_file($file)) return null;
            $mime = mime_content_type($file) ?: 'image/png';
            if (!str_starts_with($mime, 'image/') || $mime === 'image/svg+xml') return null;
            return 'data:' . $mime . ';base64,' . base64_encode((string) file_get_contents($file));
        } catch (\Throwable) {
            return null;
        }
    }

    public static function signatureDataUri(CustomerContract $k): ?string
    {
        if (!$k->signature_path) return null;
        $disk = Storage::disk(self::DISK);
        if (!$disk->exists($k->signature_path)) return null;
        return 'data:image/png;base64,' . base64_encode((string) $disk->get($k->signature_path));
    }

    public static function pdfFileName(CustomerContract $k): string
    {
        return 'Kontrak-' . str_replace(['/', '\\', ' '], '-', (string) $k->number) . '.pdf';
    }

    /** Render PDF kontrak bertanda tangan & simpan di disk privat. Mengembalikan path. */
    public static function generatePdf(CustomerContract $k): string
    {
        $conn = self::conn($k);
        $k->loadMissing('customer');
        $pdf = Pdf::loadView('features.contract.pdf', [
            'contract'     => $k,
            'companyName'  => self::companyName($conn),
            'companyAddr'  => self::companyAddress(),
            'logoSrc'      => self::logoDataUri(),
            'signatureSrc' => self::signatureDataUri($k),
        ])->setPaper('a4', 'portrait');

        $path = "contracts/{$conn}/{$k->id}/" . self::pdfFileName($k);
        Storage::disk(self::DISK)->put($path, $pdf->output());
        if ($k->pdf_path !== $path) {
            $k->pdf_path = $path;
            $k->save();
        }
        return $path;
    }

    /** Path PDF yang pasti ada (dibuat ulang bila hilang). null bila belum ditandatangani. */
    public static function ensurePdf(CustomerContract $k): ?string
    {
        if (!$k->isSigned()) return null;
        if ($k->pdf_path && Storage::disk(self::DISK)->exists($k->pdf_path)) return $k->pdf_path;
        return self::generatePdf($k);
    }

    // ── Trigger otomatis ─────────────────────────────────────────────────────

    /** >0 selama withoutAutoSend() berjalan (impor massal → jangan kirim kontrak/WA ke tiap baris). */
    private static int $autoSuspended = 0;

    public static function withoutAutoSend(callable $fn): mixed
    {
        self::$autoSuspended++;
        try {
            return $fn();
        } finally {
            self::$autoSuspended--;
        }
    }

    /**
     * Hook Customer::created (FeatureContractServiceProvider). Dijalankan SETELAH commit dan
     * dibungkus try/catch — tidak boleh menggagalkan pembuatan pelanggan.
     */
    public static function onCustomerCreated(Customer $c): void
    {
        if (self::$autoSuspended > 0) return;
        // Seeder / artisan / tinker: jangan kirim kontrak otomatis (bukan alur pendaftaran pelanggan nyata).
        if (app()->runningInConsole() && !app()->runningUnitTests()) return;
        if (!self::enabled() || !self::autoSend()) return;
        $conn = self::conn($c);
        if (!self::ready($conn)) return;

        DB::connection($conn)->afterCommit(function () use ($c) {
            try {
                self::createAndSend($c, (($__u = auth()->user()) instanceof \App\Models\User ? $__u->id : null), true);
            } catch (\Throwable $e) {
                Log::warning("[Contract] auto-create pelanggan #{$c->id} gagal: " . $e->getMessage());
            }
        });
    }

    // ── WhatsApp ─────────────────────────────────────────────────────────────

    /** Template pesan: WhatsappTemplate (bila admin menambahkan type ini) → setting → default. */
    private static function messageTemplate(string $key): string
    {
        try {
            $tpl = WhatsappTemplate::getByType($key);
            if ($tpl && trim((string) $tpl->body) !== '') return (string) $tpl->body;
        } catch (\Throwable) {}
        $settingKey = $key === self::WA_SIGNED_KEY ? 'contract_wa_signed_message' : 'contract_wa_sign_message';
        $custom = trim((string) setting($settingKey, ''));
        if ($custom !== '') return $custom;
        return $key === self::WA_SIGNED_KEY ? self::DEFAULT_WA_SIGNED : self::DEFAULT_WA_SIGN;
    }

    public static function renderMessage(string $key, array $vars): string
    {
        $msg = self::messageTemplate($key);
        foreach ($vars as $k => $v) $msg = str_replace('{' . $k . '}', (string) $v, $msg);
        return $msg;
    }

    public static function waVars(CustomerContract $k): array
    {
        $k->loadMissing('customer');
        $c = $k->customer;
        return [
            'nama_pelanggan'       => (string) ($c?->name ?? $k->customer_name ?? ''),
            'id_pelanggan'         => (string) ($c?->customer_id ?? $k->customer_code ?? ''),
            'nomor_kontrak'        => (string) $k->number,
            'link_kontrak'         => self::signUrl($k),
            'link_pdf'             => self::pdfUrl($k) ?? self::signUrl($k),
            'nama_isp'             => self::companyName(self::conn($k)),
            'tanggal_tanda_tangan' => $k->signed_at ? $k->signed_at->format('d/m/Y H:i') : '',
        ];
    }

    private static function sendWa(CustomerContract $k, string $key): bool
    {
        if (!setting('whatsapp_enabled') || app()->runningUnitTests()) return false;
        $k->loadMissing('customer');
        $phone = (string) ($k->customer?->whatsapp ?? '');
        if ($phone === '') return false;
        try {
            return app(\App\Services\WhatsappService::class)->send($phone, self::renderMessage($key, self::waVars($k)), null, $key);
        } catch (\Throwable $e) {
            Log::warning("[Contract] WA {$key} #{$k->id} gagal: " . $e->getMessage());
            return false;
        }
    }

    /** Kirim (ulang) link tanda tangan via WA. Mengembalikan true bila terkirim. */
    public static function sendSignRequest(CustomerContract $k): bool
    {
        if (!$k->isSignable()) return false;
        $ok = self::sendWa($k, self::WA_SIGN_KEY);
        try {
            $k->forceFill(['sent_at' => now()])->save();
        } catch (\Throwable) {}
        self::notifyApp($k);
        return $ok;
    }

    /** Notifikasi lonceng/aplikasi "kontrak menunggu tanda tangan" (duplikat 10 menit dilewati oleh CustomerNotifier). */
    private static function notifyApp(CustomerContract $k): void
    {
        try {
            $url = null;
            try { $url = self::signUrl($k); } catch (\Throwable) {}
            CustomerNotifier::send((int) $k->customer_id, 'contract_sent', 'Kontrak Berlangganan',
                'Kontrak ' . ($k->number ?: 'berlangganan') . ' menunggu tanda tangan Anda. Ketuk untuk membaca & menandatangani.',
                $url, ['screen' => 'contract', 'id' => (int) $k->id], true, self::conn($k));
        } catch (\Throwable $e) {
            Log::info("[Contract] notifikasi aplikasi #{$k->id} gagal: " . $e->getMessage());
        }
    }

    public static function sendSignedConfirmation(CustomerContract $k): bool
    {
        if (!$k->isSigned()) return false;
        return self::sendWa($k, self::WA_SIGNED_KEY);
    }
}
