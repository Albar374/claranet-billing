<?php
namespace App\Services;

use App\Models\MikrotikDevice;

class MikrotikService
{
    /** Tag yang ditempel di setiap comment konfigurasi Mikrotik yang ditulis oleh sistem ini. */
    public const MGMT_TAG = 'MyPandawa';

    /** Nama address-list firewall untuk pelanggan IP statis. */
    public const LIST_ACTIVE = 'localnet';  // pelanggan aktif
    public const LIST_ISOLIR = 'ISOLIR';    // pelanggan isolir

    private $api = null;
    private MikrotikDevice $device;

    /** Pesan error terakhir dari operasi yang gagal — dipakai caller untuk surface ke user. */
    public ?string $lastError = null;

    public function getLastError(): ?string
    {
        return $this->lastError;
    }

    /**
     * Susun comment untuk write ke Mikrotik dengan prefix tag MyPandawa.
     * - $sanitizeSpaces=true → spasi jadi dash (untuk field RouterOS yang sensitif whitespace
     *   seperti /ppp/secret comment yang sebelumnya sudah disanitasi).
     */
    private function buildComment(string $userComment = '', bool $sanitizeSpaces = false): string
    {
        $comment = trim($userComment);
        $merged  = $comment === '' ? self::MGMT_TAG : self::MGMT_TAG . ' | ' . $comment;
        if ($sanitizeSpaces) {
            $merged = preg_replace('/\s+/', '-', $merged);
        }
        return $merged;
    }

    /** Versi publik buildComment — dipakai command resync utk bandingkan comment. */
    public function taggedComment(string $comment): string
    {
        return $this->buildComment($comment, true);
    }

    public function connect(MikrotikDevice $device): bool
    {
        $this->lastError = null;

        if (empty($device->host) || empty($device->username)) {
            $this->lastError = 'host/username kosong di konfigurasi device';
            return false;
        }

        $this->device = $device;
        require_once app_path('Services/RouterosAPI.php');

        $port = (int) ($device->port ?: 8728);

        // Pre-flight check pakai socket native — RouterosAPI->connect() return false
        // tanpa info kalau host unreachable, port salah, atau service API mati.
        // Dengan deteksi tahap ini, user tahu PERSIS kenapa gagal.
        $sock = @fsockopen($device->host, $port, $errno, $errstr, 5);
        if (!$sock) {
            $reason = match (true) {
                $errno === 110 || str_contains((string) $errstr, 'timed out') => 'host tidak merespon (timeout) — cek IP/firewall',
                $errno === 111 || str_contains((string) $errstr, 'refused')   => 'port ditolak — API service Mikrotik tidak aktif di port ' . $port,
                default => "tidak bisa connect TCP ke {$device->host}:{$port} — {$errstr} (errno {$errno})",
            };
            $this->lastError = $reason;
            \Log::warning("MikrotikService.connect: {$device->name} ({$device->host}:{$port}) — {$reason}");
            return false;
        }
        @fclose($sock);

        try {
            $this->api        = new \RouterosAPI();
            $this->api->debug = false;
            // Reduce default attempts dari 5 ke 2 supaya gagal cepat (UX sync lebih responsif)
            if (property_exists($this->api, 'attempts')) $this->api->attempts = 2;

            if ($this->api->connect($device->host, $device->username, $device->password, $port)) {
                $device->update(['last_connected' => now()]);
                return true;
            }

            // RouterosAPI->connect() return false → biasanya credential salah / API auth ditolak
            $this->lastError = 'login Mikrotik ditolak — cek username/password (atau API user-mode terbatas)';
            \Log::warning("MikrotikService.connect: {$device->name} ({$device->host}:{$port}) — {$this->lastError}");
        } catch (\Throwable $e) {
            $this->lastError = 'exception: ' . $e->getMessage();
            \Log::error("MikrotikService.connect exception: {$device->name} — " . $e->getMessage());
        }

        return false;
    }

    public function disconnect(): void
    {
        if ($this->api) $this->api->disconnect();
    }

    public function getPPPoEUsers(): array
    {
        if (!$this->api) return [];
        try {
            return $this->api->comm('/ppp/secret/print') ?? [];
        } catch (\Exception $e) {
            return [];
        }
    }

    public function getActiveSessions(): array
    {
        if (!$this->api) return [];
        try {
            return $this->api->comm('/ppp/active/print') ?? [];
        } catch (\Exception $e) {
            return [];
        }
    }

    /**
     * Perbarui HANYA comment pada /ppp/secret (tanpa sentuh password/profile/kick
     * sesi). Ringan — dipakai saat data pelanggan berubah (nama/zona) & untuk
     * command resync komentar. Return true bila secret ada & comment di-set.
     */
    public function updatePppoeSecretComment(string $username, string $comment): bool
    {
        if (!$this->api) return false;
        $this->lastError = null;
        try {
            $ids = $this->findSecretIds($username);
            if (!$ids) { $this->lastError = "secret '{$username}' tidak ditemukan"; return false; }
            $tagged = $this->buildComment($comment, true);
            foreach ($ids as $id) {
                $this->api->comm('/ppp/secret/set', ['.id' => $id, 'comment' => $tagged]);
            }
            return true;
        } catch (\Exception $e) {
            \Log::warning("updatePppoeSecretComment '{$username}' gagal — " . $e->getMessage());
            $this->lastError = $e->getMessage();
            return false;
        }
    }

    /** Baca comment mentah (ter-tag) secret by username, atau null bila tak ada. */
    public function getPppoeSecretComment(string $username): ?string
    {
        if (!$this->api) return null;
        try {
            $rows = $this->api->comm('/ppp/secret/print', ['?name' => $username]);
            if (!empty($rows) && is_array($rows)) {
                return $rows[0]['comment'] ?? '';
            }
        } catch (\Exception $e) {
            \Log::warning("getPppoeSecretComment '{$username}' gagal — " . $e->getMessage());
        }
        return null;
    }

    public function addPPPoEUser(
        string $username,
        string $password,
        string $profile = 'default',
        string $service = 'pppoe',
        string $comment = '',
        ?int $profileResellerScope = null
    ): bool {
        if (!$this->api) return false;

        $this->lastError = null;

        // Pastikan profile ada di MikroTik. Kalau belum ada, auto-create dari DB pppoe_profiles
        // (sama seperti SyncMikrotikAllJob::ensureProfileExists) supaya tombol "Sync MikroTik"
        // manual juga jalan tanpa harus sync profile lebih dulu. Lookup DISCOPE ke pemilik
        // ($profileResellerScope: null=ISP) supaya tidak salah ambil profile bernama sama milik
        // scope lain. Kalau profile tidak ada di DB, gagal dgn pesan jelas.
        $availableProfiles = array_column($this->getProfiles(), 'name');
        if (!empty($availableProfiles) && !in_array($profile, $availableProfiles)) {
            $dbProfile = \App\Models\PppoeProfile::resolveByName($profile, $profileResellerScope);
            if ($dbProfile && $this->addProfile($profile, $dbProfile->rate_limit ?: '')) {
                \Log::info("MikrotikService: auto-create profile '{$profile}' dari DB untuk secret '{$username}'.");
            } else {
                \Log::error("MikrotikService: profile '{$profile}' tidak ada di MikroTik untuk secret '{$username}' & gagal auto-create.");
                $this->lastError = $dbProfile
                    ? "profile '{$profile}' gagal dibuat di MikroTik — cek rate-limit/izin API"
                    : "profile '{$profile}' tidak ada di MikroTik & tidak terdaftar di DB — buat dulu lewat menu Profile PPPoE";
                return false;
            }
        }

        // Comment selalu di-tag MyPandawa. Spasi dijadikan dash karena RouterOS
        // /ppp/secret comment via API rentan parsing whitespace.
        $taggedComment = $this->buildComment($comment, true);

        try {
            $ids = $this->findSecretIds($username);
            if ($ids) {
                // Set secret pertama ke nilai final. service=pppoe menggantikan 'any' lama.
                $keep = array_shift($ids);
                $this->api->comm('/ppp/secret/set', [
                    '.id'      => $keep,
                    'password' => $password,
                    'profile'  => $profile,
                    'service'  => $service,
                    'disabled' => 'no',
                    'comment'  => $taggedComment,
                ]);

                // Hapus override local-address & remote-address di secret — biar profile yang berlaku.
                $this->clearSecretAddressOverrides($keep);

                // Dedupe: hapus SEMUA secret duplikat bernama sama yang tersisa (cegah dobel).
                foreach ($ids as $dupId) {
                    try { $this->api->comm('/ppp/secret/remove', ['.id' => $dupId]); }
                    catch (\Exception $e) { \Log::warning("addPPPoEUser dedupe '{$username}' — " . $e->getMessage()); }
                }
            } else {
                $this->api->comm('/ppp/secret/add', [
                    'name'     => $username,
                    'password' => $password,
                    'profile'  => $profile,
                    'service'  => $service,
                    'disabled' => 'no',
                    'comment'  => $taggedComment,
                ]);
            }

            // SELALU putus sesi aktif → CPE redial & pakai profile/secret baru (reload active connection).
            $this->kickActiveSession($username);
            return true;
        } catch (\Exception $e) {
            \Log::error("MikrotikService addPPPoEUser '{$username}' gagal — " . $e->getMessage());
            $this->lastError = 'tulis /ppp/secret ditolak: ' . $e->getMessage();
            return false;
        }
    }

    public function enableUser(string $username): bool
    {
        if (!$this->api) return false;
        try {
            $id = $this->findSecretId($username);
            if ($id) {
                $this->api->comm('/ppp/secret/set', ['.id' => $id, 'disabled' => 'no']);
                // Saat buka isolir / aktifkan kembali — pastikan secret tidak punya override
                // local-address/remote-address, agar value dari profile yang berlaku.
                $this->clearSecretAddressOverrides($id);
                // Kick session supaya reconnect dengan profile fresh
                $this->kickActiveSession($username);
                return true;
            }
        } catch (\Exception $e) {
        }
        return false;
    }

    public function disableUser(string $username): bool
    {
        if (!$this->api) return false;
        try {
            $id = $this->findSecretId($username);
            if ($id) {
                $this->api->comm('/ppp/secret/set', ['.id' => $id, 'disabled' => 'yes']);
                // Kick active session
                $sessions = $this->api->comm('/ppp/active/print', ['?name=' . $username]);
                foreach ($sessions as $s) {
                    if (($s['name'] ?? '') === $username) {
                        $this->api->comm('/ppp/active/remove', ['.id' => $s['.id']]);
                    }
                }
                return true;
            }
        } catch (\Exception $e) {
        }
        return false;
    }

    /**
     * Ganti profile PPPoE secret tanpa menghapus secret-nya.
     * Dipakai untuk skema isolir: ubah profile ke "ISOLIR" agar pelanggan
     * tetap bisa connect tapi terkena rate-limit/firewall yang membatasi akses.
     * Juga dipakai saat buka isolir → kembalikan ke profile paket.
     * Kick session aktif agar reconnect dengan profile baru.
     */
    public function setUserProfile(string $username, string $profile): bool
    {
        if (!$this->api) return false;
        try {
            $id = $this->findSecretId($username);
            if (!$id) return false;
            $this->api->comm('/ppp/secret/set', ['.id' => $id, 'profile' => $profile, 'disabled' => 'no']);
            // Hapus override local/remote address di secret — biar profile yang berlaku.
            $this->clearSecretAddressOverrides($id);
            $this->kickActiveSession($username);
            return true;
        } catch (\Exception $e) {
            \Log::error("MikrotikService setUserProfile '{$username}' → '{$profile}' gagal — " . $e->getMessage());
            return false;
        }
    }

    /**
     * Hapus override local-address & remote-address di /ppp/secret tertentu.
     * Tujuan: paksa pakai value dari profile (tidak override di secret level).
     * Dipanggil setelah setiap update secret yang berubah profile/status.
     */
    private function clearSecretAddressOverrides(string $secretId): void
    {
        foreach (['local-address', 'remote-address'] as $field) {
            try {
                $this->api->comm('/ppp/secret/unset', [
                    '.id'        => $secretId,
                    'value-name' => $field,
                ]);
            } catch (\Throwable) {
                // Silent — kalau memang tidak ada override, RouterOS bisa error, abaikan.
            }
        }
    }

    /**
     * Putus sesi PPPoE aktif (semua interface) untuk username ini.
     * Looping kalau ada lebih dari satu, dan sweep ulang setelah remove
     * untuk memastikan benar-benar bersih.
     */
    public function kickActiveSession(string $username): int
    {
        if (!$this->api) return 0;
        $kicked = 0;
        // Cocokkan nama secara longgar: persis, case-insensitive, dan dgn/tanpa realm (@domain).
        $want = strtolower(trim($username));
        $wantBare = strtolower(explode('@', $username, 2)[0]); // bagian sebelum '@'
        $matches = function (string $nm) use ($want, $wantBare) {
            $n = strtolower(trim($nm));
            return $n === $want || $n === $wantBare || explode('@', $n, 2)[0] === $wantBare;
        };
        try {
            for ($pass = 0; $pass < 3; $pass++) {
                // Ambil SEMUA sesi aktif lalu saring sendiri (hindari gagal filter ?name saat beda realm).
                $sessions = $this->api->comm('/ppp/active/print');
                if (!is_array($sessions) || empty($sessions)) break;
                $found = false;
                foreach ($sessions as $s) {
                    if (empty($s['.id']) || !$matches($s['name'] ?? '')) continue;
                    $found = true;
                    try {
                        $this->api->comm('/ppp/active/remove', ['.id' => $s['.id']]);
                        $kicked++;
                    } catch (\Exception $e) {
                        \Log::warning("kickActiveSession remove '{$username}' — " . $e->getMessage());
                    }
                }
                if (!$found) break; // tak ada sesi cocok tersisa
            }
        } catch (\Exception $e) {
            \Log::error("kickActiveSession '{$username}' — " . $e->getMessage());
        }
        return $kicked;
    }

    /**
     * Tambah/replace simple queue untuk pelanggan static IP.
     * Idempotent: kalau queue dengan name yang sama sudah ada, di-update.
     */
    public function upsertSimpleQueue(string $name, string $target, string $maxLimit, string $comment = '', array $opts = []): bool
    {
        if (!$this->api || !$target) return false;
        try {
            // Cek existing
            $existing = $this->api->comm('/queue/simple/print', ['?name=' . $name]);
            $payload = [
                'name'       => $name,
                'target'     => $target,
                'max-limit'  => $maxLimit, // format "upload/download" e.g. "5M/5M"
                'comment'    => $this->buildComment($comment, true),
            ];

            // Field opsional dari profile: burst, limit-at, priority
            // Format MikroTik: semua field "upload/download" kecuali priority (single number)
            foreach ([
                'burst-limit', 'burst-threshold', 'burst-time', 'limit-at', 'priority',
            ] as $k) {
                if (!empty($opts[$k])) {
                    $payload[$k] = $opts[$k];
                }
            }

            if (is_array($existing) && !empty($existing) && !empty($existing[0]['.id'])) {
                $payload['.id'] = $existing[0]['.id'];
                $this->api->comm('/queue/simple/set', $payload);
            } else {
                $this->api->comm('/queue/simple/add', $payload);
            }
            return true;
        } catch (\Exception $e) {
            \Log::error("upsertSimpleQueue '{$name}' — " . $e->getMessage());
            return false;
        }
    }

    /**
     * Build max-limit + opts simple queue dari Package.
     * Jika package punya mikrotik_profile dan profile ada di DB, ambil dari profile.
     * Kalau tidak, fallback ke speed_upload/download package.
     *
     * Return: ['max_limit' => '5M/5M', 'opts' => ['burst-limit' => '...', ...]]
     */
    public static function buildQueueDataForPackage(?\App\Models\Package $pkg): array
    {
        if (!$pkg) {
            return ['max_limit' => '0/0', 'opts' => []];
        }

        $profile = !empty($pkg->mikrotik_profile)
            ? \App\Models\PppoeProfile::resolveByName($pkg->mikrotik_profile, $pkg->reseller_id)
            : null;

        if ($profile && ($profile->rate_limit_up || $profile->rate_limit_down)) {
            $maxLimit = ($profile->rate_limit_up ?: '0') . '/' . ($profile->rate_limit_down ?: '0');
            $opts     = self::buildQueueOptsFromProfile($profile);
        } else {
            $fmt = fn(int $kbps) => $kbps >= 1024 ? round($kbps / 1024, 1) . 'M' : ($kbps > 0 ? $kbps . 'K' : '0');
            $maxLimit = $fmt((int) ($pkg->speed_upload ?? 0)) . '/' . $fmt((int) ($pkg->speed_download ?? 0));
            $opts     = [];
        }

        return ['max_limit' => $maxLimit, 'opts' => $opts];
    }

    /**
     * Build opsi simple queue dari PppoeProfile (burst, limit-at, priority).
     * Return array yang siap dikirim ke upsertSimpleQueue().
     */
    public static function buildQueueOptsFromProfile(\App\Models\PppoeProfile $profile): array
    {
        $opts = [];

        // burst-limit (format upload/download)
        if ($profile->burst_limit_up || $profile->burst_limit_down) {
            $opts['burst-limit'] = ($profile->burst_limit_up ?: '0') . '/' . ($profile->burst_limit_down ?: '0');
        }
        // burst-threshold
        if ($profile->burst_threshold_up || $profile->burst_threshold_down) {
            $opts['burst-threshold'] = ($profile->burst_threshold_up ?: '0') . '/' . ($profile->burst_threshold_down ?: '0');
        }
        // burst-time (sama untuk upload & download)
        if ($profile->burst_time) {
            $opts['burst-time'] = $profile->burst_time . '/' . $profile->burst_time;
        }
        // limit-at
        if ($profile->limit_at_up || $profile->limit_at_down) {
            $opts['limit-at'] = ($profile->limit_at_up ?: '0') . '/' . ($profile->limit_at_down ?: '0');
        }
        // priority (single number 1-8, MikroTik simple queue accept single value)
        if (!is_null($profile->priority)) {
            $opts['priority'] = (string) $profile->priority;
        }

        return $opts;
    }

    public function deleteSimpleQueue(string $name): bool
    {
        if (!$this->api) return false;
        try {
            $rows = $this->api->comm('/queue/simple/print', ['?name=' . $name]);
            if (!is_array($rows) || empty($rows)) return true;
            foreach ($rows as $r) {
                if (!empty($r['.id'])) $this->api->comm('/queue/simple/remove', ['.id' => $r['.id']]);
            }
            return true;
        } catch (\Exception $e) {
            \Log::error("deleteSimpleQueue '{$name}' — " . $e->getMessage());
            return false;
        }
    }

    /**
     * Tambahkan IP ke /ip firewall address-list.
     * Idempotent: tidak duplikasi jika sudah ada.
     */
    public function addToAddressList(string $list, string $address, string $comment = ''): bool
    {
        if (!$this->api || !$address) {
            $this->lastError = !$address ? 'address kosong' : 'tidak ada koneksi Mikrotik aktif';
            return false;
        }
        try {
            // Pakai print tanpa filter ?address → filter manual (lebih reliable di RouterOS 7.x)
            $rows = $this->api->comm('/ip/firewall/address-list/print', ['?list=' . $list]);
            if (is_array($rows)) {
                $target = trim($address);
                foreach ($rows as $r) {
                    if (trim((string) ($r['address'] ?? '')) === $target) {
                        \Log::info("addToAddressList: '{$address}' sudah ada di '{$list}' — skip add");
                        $this->lastError = null;
                        return true;
                    }
                }
            }

            $payload = [
                'list'    => $list,
                'address' => $address,
                'comment' => $this->buildComment($comment, true),
            ];
            $this->api->comm('/ip/firewall/address-list/add', $payload);
            \Log::info("addToAddressList: ADD '{$address}' → '{$list}' OK");
            $this->lastError = null;
            return true;
        } catch (\Throwable $e) {
            $this->lastError = $e->getMessage();
            \Log::error("addToAddressList '{$address}' → '{$list}' — " . $e->getMessage());
            return false;
        }
    }

    /**
     * Set disabled flag pada entry address-list. Entry tidak dihapus, hanya
     * di-disable supaya tidak match firewall rule. Bisa di-enable lagi nanti.
     */
    public function setAddressListEntryDisabled(string $list, string $address, bool $disabled): bool
    {
        if (!$this->api || !$address) {
            $this->lastError = !$address ? 'address kosong' : 'tidak ada koneksi Mikrotik aktif';
            return false;
        }
        try {
            $rows = $this->api->comm('/ip/firewall/address-list/print', ['?list=' . $list]);
            if (!is_array($rows)) {
                $this->lastError = 'response print bukan array';
                return false;
            }

            $target = trim($address);
            $hits = array_filter($rows, fn($r) => trim((string) ($r['address'] ?? '')) === $target);
            if (empty($hits)) {
                $this->lastError = "Entry '{$address}' tidak ditemukan di list '{$list}'";
                return false;
            }

            $changed = 0; $skippedDynamic = 0;
            foreach ($hits as $e) {
                if (($e['dynamic'] ?? 'false') === 'true') { $skippedDynamic++; continue; }
                if (!empty($e['.id'])) {
                    $this->api->comm('/ip/firewall/address-list/set', [
                        '.id'      => $e['.id'],
                        'disabled' => $disabled ? 'yes' : 'no',
                    ]);
                    $changed++;
                }
            }
            \Log::info("setAddressListEntryDisabled: '{$address}' → '{$list}' disabled=" . ($disabled?'yes':'no') . ", changed={$changed}, skip_dynamic={$skippedDynamic}");
            if ($changed === 0 && $skippedDynamic > 0) {
                $this->lastError = "Entry '{$address}' adalah dynamic (tidak bisa di-set via API)";
                return false;
            }
            $this->lastError = null;
            return $changed > 0;
        } catch (\Throwable $e) {
            $this->lastError = $e->getMessage();
            \Log::warning("setAddressListEntryDisabled '{$address}' → '{$list}' — " . $e->getMessage());
            return false;
        }
    }

    /**
     * Ambil semua entry dari /ip/firewall/address-list untuk list tertentu.
     * Return array of [address, comment, .id, dynamic, ...].
     */
    public function getAddressListEntries(string $list): array
    {
        if (!$this->api) return [];
        try {
            $rows = $this->api->comm('/ip/firewall/address-list/print', ['?list=' . $list]);
            return is_array($rows) ? $rows : [];
        } catch (\Throwable $e) {
            \Log::warning("getAddressListEntries '{$list}' gagal — " . $e->getMessage());
            return [];
        }
    }

    public function removeFromAddressList(string $list, string $address): bool
    {
        if (!$this->api || !$address) {
            $this->lastError = !$address ? 'address kosong' : 'tidak ada koneksi Mikrotik aktif';
            return false;
        }
        try {
            // Ambil semua entry yang match list+address (bisa lebih dari 1 kalau ada duplikat).
            // Gunakan print tanpa filter ?address kemudian filter manual — beberapa
            // RouterOS versi parsing-nya tidak konsisten dengan filter `?address=`.
            $rows = $this->api->comm('/ip/firewall/address-list/print', ['?list=' . $list]);
            if (!is_array($rows)) {
                $this->lastError = 'response print bukan array';
                return false;
            }

            $target = trim($address);
            $hits = array_filter($rows, fn($r) => trim((string) ($r['address'] ?? '')) === $target);
            if (empty($hits)) {
                // Entry sudah tidak ada — anggap sukses (idempotent)
                $this->lastError = null;
                return true;
            }

            $removed = 0; $skippedDynamic = 0;
            foreach ($hits as $e) {
                // Dynamic entries (dari mangle rule/blacklist) tidak bisa di-remove via API
                if (($e['dynamic'] ?? 'false') === 'true') {
                    $skippedDynamic++;
                    continue;
                }
                if (!empty($e['.id'])) {
                    $this->api->comm('/ip/firewall/address-list/remove', ['.id' => $e['.id']]);
                    $removed++;
                }
            }

            if ($removed === 0 && $skippedDynamic > 0) {
                $this->lastError = "Entry '{$address}' adalah dynamic (tidak bisa dihapus via API)";
                \Log::warning("removeFromAddressList: {$this->lastError}");
                return false;
            }

            \Log::info("removeFromAddressList: '{$address}' from '{$list}' — removed={$removed}, skipped_dynamic={$skippedDynamic}");
            $this->lastError = null;
            return $removed > 0;
        } catch (\Throwable $e) {
            $this->lastError = $e->getMessage();
            \Log::error("removeFromAddressList '{$address}' from '{$list}' — " . $e->getMessage());
            return false;
        }
    }

    /**
     * Push ranges/CIDR dari pool ke /ip firewall address-list.
     * - Multiple range support: comma-separated input dipecah ("10.99.0.2-10.99.0.50,10.99.1.0/24").
     * - Idempotent: kalau entry persis sudah ada, skip.
     * - Range MikroTik bisa diterima format apapun: single IP, CIDR, atau range.
     *
     * Dipakai untuk address-list ISOLIR — semua IP di pool ISOLIR otomatis masuk
     * address-list ISOLIR supaya firewall rule cocok.
     *
     * Return jumlah entry yang berhasil di-push (0 = gagal semua).
     */
    public function addPoolRangesToAddressList(string $list, string $ranges, string $comment = ''): int
    {
        if (!$this->api || trim($list) === '' || trim($ranges) === '') return 0;

        $parts = array_filter(array_map('trim', explode(',', $ranges)));
        $ok = 0;
        foreach ($parts as $entry) {
            if ($this->addToAddressList($list, $entry, $comment)) $ok++;
        }
        return $ok;
    }

    /**
     * Atur address-list firewall untuk pelanggan IP STATIS sesuai status layanan.
     * - $isActive = true  → masuk list 'localnet', keluar dari 'ISOLIR'
     * - $isActive = false → masuk list 'ISOLIR',  keluar dari 'localnet'
     *
     * Idempotent & mutually-exclusive: pelanggan tidak akan ada di dua list sekaligus.
     * Return true kalau operasi pada list TARGET berhasil.
     *
     * Detail flow saat ISOLIR ($isActive=false):
     *   1. Cari entry localnet dengan address ini → remove
     *   2. Add address ke list ISOLIR (kalau belum ada)
     * Log eksplisit per step untuk debugging.
     */
    public function applyStaticAddressList(string $address, bool $isActive, string $comment = ''): bool
    {
        if (!$this->api || !$address) {
            $this->lastError = !$address ? 'IP address kosong' : 'tidak ada koneksi Mikrotik aktif';
            return false;
        }

        $target = $isActive ? self::LIST_ACTIVE : self::LIST_ISOLIR;
        $remove = $isActive ? self::LIST_ISOLIR : self::LIST_ACTIVE;

        \Log::info("applyStaticAddressList: address={$address}, isActive=" . ($isActive ? 'true' : 'false') . ", target={$target}, remove={$remove}");

        // Keluarkan dari list lawan dulu (best-effort), lalu masukkan ke target.
        $this->removeFromAddressList($remove, $address);
        $ok = $this->addToAddressList($target, $address, $comment);
        if (!$ok) $this->lastError = "gagal menambahkan {$address} ke list {$target}";
        return $ok;
    }

    public function deleteUser(string $username): bool
    {
        if (!$this->api) return false;
        try {
            $id = $this->findSecretId($username);
            if ($id) {
                // Kick active session first
                $sessions = $this->api->comm('/ppp/active/print', ['?name=' . $username]);
                foreach ($sessions as $s) {
                    if (($s['name'] ?? '') === $username) {
                        $this->api->comm('/ppp/active/remove', ['.id' => $s['.id']]);
                    }
                }
                $this->api->comm('/ppp/secret/remove', ['.id' => $id]);
                return true;
            }
        } catch (\Exception $e) {
            \Log::error("MikrotikService deleteUser '{$username}' gagal — " . $e->getMessage());
        }
        return false;
    }

    /**
     * Find the .id of a PPPoE secret by username.
     * Uses query filter with correct RouterOS API syntax (?name=value),
     * then falls back to looping all secrets if filter returns empty/wrong results.
     */
    private function findSecretId(string $username): ?string
    {
        return $this->findSecretIds($username)[0] ?? null;
    }

    /**
     * Semua id /ppp/secret dgn nama sama. RouterOS MENGIZINKAN secret bernama
     * duplikat (mis. satu lama service=any, satu baru service=pppoe), jadi perlu
     * versi jamak utk dedupe. Scan penuh — filter ?name= tidak andal di sebagian ROS.
     */
    private function findSecretIds(string $username): array
    {
        if (!$this->api) return [];
        $ids = [];
        foreach (($this->api->comm('/ppp/secret/print') ?? []) as $u) {
            if (($u['name'] ?? '') === $username && !empty($u['.id'])) $ids[] = $u['.id'];
        }
        return $ids;
    }

    public function getProfiles(): array
    {
        if (!$this->api) return [];
        try {
            return $this->api->comm('/ppp/profile/print') ?? [];
        } catch (\Exception $e) {
            return [];
        }
    }

    public function addProfile(string $name, string $rateLimit, array $extra = []): bool
    {
        if (!$this->api) { $this->lastError = 'tidak ada koneksi Mikrotik aktif'; return false; }
        try {
            // Default `only-one=yes` (satu sesi per user). Bisa di-override lewat $extra.
            $params = array_merge(['name' => $name, 'rate-limit' => $rateLimit, 'only-one' => 'yes'], $extra);
            $params['comment'] = $this->buildComment($extra['comment'] ?? '');
            $this->api->comm('/ppp/profile/add', $params);
            $this->lastError = null;
            return true;
        } catch (\Throwable $e) {
            $this->lastError = $e->getMessage();
            \Log::warning("MikrotikService addProfile '{$name}' gagal — " . $e->getMessage(), [
                'device'      => $this->device->name ?? null,
                'host'        => $this->device->host ?? null,
                'rate_limit'  => $rateLimit,
                'extra'       => $extra,
            ]);
            return false;
        }
    }

    public function updateProfile(string $name, string $rateLimit, array $extra = []): bool
    {
        if (!$this->api) { $this->lastError = 'tidak ada koneksi Mikrotik aktif'; return false; }
        try {
            $id = $this->findProfileId($name);
            if (!$id) return $this->addProfile($name, $rateLimit, $extra);
            // Default `only-one=yes` (satu sesi per user). Bisa di-override lewat $extra.
            $params = array_merge(['.id' => $id, 'rate-limit' => $rateLimit, 'only-one' => 'yes'], $extra);
            $params['comment'] = $this->buildComment($extra['comment'] ?? '');
            $this->api->comm('/ppp/profile/set', $params);
            $this->lastError = null;
            return true;
        } catch (\Throwable $e) {
            $this->lastError = $e->getMessage();
            \Log::warning("MikrotikService updateProfile '{$name}' gagal — " . $e->getMessage(), [
                'device'      => $this->device->name ?? null,
                'host'        => $this->device->host ?? null,
                'rate_limit'  => $rateLimit,
                'extra'       => $extra,
            ]);
            return false;
        }
    }

    public function deleteProfile(string $name): bool
    {
        if (!$this->api) return false;
        try {
            $id = $this->findProfileId($name);
            // Profile tidak ada di Mikrotik = sudah dalam state yang diinginkan
            if (!$id) return true;
            $this->api->comm('/ppp/profile/remove', ['.id' => $id]);
            return true;
        } catch (\Exception $e) {
            \Log::warning("MikrotikService deleteProfile '{$name}' gagal — " . $e->getMessage());
            return false;
        }
    }

    /**
     * Baca profile by name. Return full attribute array (local-address, remote-address,
     * rate-limit, dll.) atau null kalau tidak ada.
     */
    public function getProfileByName(string $name): ?array
    {
        if (!$this->api) return null;
        try {
            $rows = $this->api->comm('/ppp/profile/print', ['?name=' . $name]);
            foreach ($rows as $r) {
                if (($r['name'] ?? '') === $name) return $r;
            }
            // Fallback: scan semua
            $all = $this->api->comm('/ppp/profile/print');
            foreach ($all as $r) {
                if (($r['name'] ?? '') === $name) return $r;
            }
            return null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Force recreate profile: hapus dulu (kalau ada), lalu /add fresh dengan
     * full config. Dipakai kalau /set tidak benar2 apply value yg dikirim
     * (kasus RouterOS 7.x silent-ignore atau profile in-use issue).
     *
     * Return true kalau add berhasil. Hati2: hapus profile kemungkinan gagal
     * kalau ada PPPoE session aktif yang refer ke profile ini.
     */
    public function recreateProfile(string $name, string $rateLimit, array $extra = []): bool
    {
        if (!$this->api) { $this->lastError = 'tidak ada koneksi Mikrotik aktif'; return false; }

        $id = $this->findProfileId($name);
        if ($id) {
            try {
                $this->api->comm('/ppp/profile/remove', ['.id' => $id]);
            } catch (\Throwable $e) {
                \Log::warning("recreateProfile: gagal delete profile '{$name}' — " . $e->getMessage());
                $this->lastError = 'gagal hapus profile lama: ' . $e->getMessage();
                return false;
            }
        }
        return $this->addProfile($name, $rateLimit, $extra);
    }

    private function findProfileId(string $name): ?string
    {
        $profiles = $this->api->comm('/ppp/profile/print', ['?name=' . $name]);
        foreach ($profiles as $p) {
            if (($p['name'] ?? '') === $name) return $p['.id'];
        }
        $all = $this->api->comm('/ppp/profile/print');
        foreach ($all as $p) {
            if (($p['name'] ?? '') === $name) return $p['.id'];
        }
        return null;
    }

    // ── IP Pool ──────────────────────────────────────────────────────────────

    public function getIpPools(): array
    {
        if (!$this->api) return [];
        try {
            return $this->api->comm('/ip/pool/print') ?? [];
        } catch (\Exception $e) {
            return [];
        }
    }

    public function addIpPool(string $name, string $ranges, string $comment = ''): bool
    {
        if (!$this->api) { $this->lastError = 'tidak ada koneksi Mikrotik aktif'; return false; }
        try {
            $params = [
                'name'    => $name,
                'ranges'  => $ranges,
                'comment' => $this->buildComment($comment),
            ];
            // If already exists, update instead
            $existing = $this->findIpPoolId($name);
            if ($existing) {
                $this->api->comm('/ip/pool/set', array_merge(['.id' => $existing], $params));
            } else {
                $this->api->comm('/ip/pool/add', $params);
            }
            $this->lastError = null;
            return true;
        } catch (\Throwable $e) {
            $this->lastError = $e->getMessage();
            \Log::warning("MikrotikService addIpPool '{$name}' gagal — " . $e->getMessage(), [
                'device' => $this->device->name ?? null,
                'host'   => $this->device->host ?? null,
                'ranges' => $ranges,
            ]);
            return false;
        }
    }

    public function deleteIpPool(string $name): bool
    {
        if (!$this->api) return false;
        try {
            $id = $this->findIpPoolId($name);
            if ($id) {
                $this->api->comm('/ip/pool/remove', ['.id' => $id]);
                return true;
            }
        } catch (\Exception $e) {
            \Log::error("MikrotikService deleteIpPool '{$name}' gagal — " . $e->getMessage());
        }
        return false;
    }

    private function findIpPoolId(string $name): ?string
    {
        $pools = $this->api->comm('/ip/pool/print', ['?name=' . $name]);
        foreach ($pools as $p) {
            if (($p['name'] ?? '') === $name) return $p['.id'];
        }
        $all = $this->api->comm('/ip/pool/print');
        foreach ($all as $p) {
            if (($p['name'] ?? '') === $name) return $p['.id'];
        }
        return null;
    }

    public function getInterfaces(): array
    {
        if (!$this->api) return [];
        try {
            $list = $this->api->comm('/interface/print') ?? [];
            return array_filter($list, fn($i) => ($i['disabled'] ?? 'false') === 'false');
        } catch (\Exception $e) {
            return [];
        }
    }

    public function getInterfaceTraffic(string $interface): array
    {
        if (!$this->api) return [];
        try {
            $result = $this->api->comm('/interface/monitor-traffic', [
                '=interface=' . $interface,
                '=once=',
            ]);
            return $result[0] ?? [];
        } catch (\Exception $e) {
            return [];
        }
    }

    /**
     * Cari nama interface PPPoE untuk username tertentu.
     * RouterOS umumnya membuat dynamic interface bernama "<pppoe-{user}>"
     * sesuai sesi yang sedang aktif. Public wrapper untuk getPppoeInterfaceBytes()
     * yang juga mengembalikan nama interface biar pemanggil bisa monitor traffic.
     *
     * @return ?string Nama interface jika ketemu, null kalau tidak.
     */
    public function findPppoeInterfaceName(string $username): ?string
    {
        if (!$this->api) return null;
        $candidates = ['<pppoe-' . $username . '>', '<l2tp-' . $username . '>', $username];
        try {
            foreach ($candidates as $name) {
                $rows = $this->api->comm('/interface/print', ['?name=' . $name]);
                if (!is_array($rows)) continue; // RouterosAPI bisa return false saat ada error
                foreach ($rows as $r) {
                    if (($r['name'] ?? '') === $name) return $name;
                }
            }
            // Fallback: scan semua interface pppoe-in, match by name pattern
            $all = $this->api->comm('/interface/print', ['?type=pppoe-in']);
            if (is_array($all)) {
                foreach ($all as $r) {
                    if (str_contains($r['name'] ?? '', $username)) return $r['name'];
                }
            }
        } catch (\Throwable $e) {
            \Log::warning("findPppoeInterfaceName '{$username}' — " . $e->getMessage());
        }
        return null;
    }

    /**
     * Get active PPPoE session data for a specific username.
     * Returns session fields including bytes-in, bytes-out, uptime, address.
     */
    /**
     * Ambil info PPP secret (comment + waktu/alasan disconnect terakhir) by username.
     * Data ini tersedia walau pelanggan sedang OFFLINE (beda dari /ppp/active).
     * Return: ['comment', 'last_logged_out', 'last_caller_id', 'last_disconnect_reason'] atau null.
     */
    public function getPppSecretInfo(string $username): ?array
    {
        if (!$this->api) return null;
        try {
            $rows = $this->api->comm('/ppp/secret/print', ['?name=' . $username]) ?? [];
            $secret = null;
            foreach ($rows as $r) {
                if (($r['name'] ?? '') === $username) { $secret = $r; break; }
            }
            if (!$secret) return null;

            // Bersihkan tag manajemen + separator sisa agar comment tampil UTUH & terbaca.
            // Saat ditulis, comment disanitasi (spasi → dash) sehingga tersimpan seperti
            // "MyPandawa-|-Rudi-Sunardi". Kita buang tag + separator "|" / "-" di ujung,
            // lalu kembalikan dash (bekas spasi) menjadi spasi → "Rudi Sunardi".
            $comment = str_ireplace(self::MGMT_TAG, '', $secret['comment'] ?? '');
            $comment = trim($comment, " |-");
            $comment = trim(preg_replace('/\s+/', ' ', str_replace('-', ' ', $comment)));

            return [
                'comment'                => $comment !== '' ? $comment : null,
                'last_logged_out'        => $secret['last-logged-out']        ?? null,
                'last_caller_id'         => $secret['last-caller-id']         ?? null,
                'last_disconnect_reason' => $secret['last-disconnect-reason'] ?? null,
            ];
        } catch (\Exception $e) {
            return null;
        }
    }

    public function getActivePppoeSession(string $username): ?array
    {
        if (!$this->api) return null;
        try {
            $session = null;
            $sessions = $this->api->comm('/ppp/active/print', ['?name=' . $username]);
            foreach ($sessions as $s) {
                if (($s['name'] ?? '') === $username) { $session = $s; break; }
            }
            if (!$session) {
                $all = $this->api->comm('/ppp/active/print');
                foreach ($all as $s) {
                    if (($s['name'] ?? '') === $username) { $session = $s; break; }
                }
            }
            if (!$session) return null;

            // Counter byte tidak tersedia di /ppp/active/print pada banyak versi RouterOS.
            // Cari interface PPPoE yang sesuai session (pattern: <pppoe-username>) → ambil rx-byte/tx-byte.
            $session['bytes-in']  = $session['bytes-in']  ?? null;
            $session['bytes-out'] = $session['bytes-out'] ?? null;
            if ($session['bytes-in'] === null || $session['bytes-out'] === null) {
                $bytes = $this->getPppoeInterfaceBytes($username);
                if ($bytes) {
                    // tx-byte di interface = bytes ke arah pelanggan = DOWNLOAD dari sisi pelanggan
                    // rx-byte di interface = bytes dari pelanggan ke MikroTik = UPLOAD dari sisi pelanggan
                    // Skema field session: bytes-out = download (ke pelanggan), bytes-in = upload (dari pelanggan)
                    $session['bytes-out'] = (int) $bytes['tx'];
                    $session['bytes-in']  = (int) $bytes['rx'];
                }
            }

            return $session;
        } catch (\Exception $e) {
            \Log::warning("MikrotikService getActivePppoeSession '{$username}' — " . $e->getMessage());
        }
        return null;
    }

    /**
     * Cari rx-byte / tx-byte interface PPPoE untuk username tertentu.
     * Mencoba beberapa nama umum: "<pppoe-username>", username, atau filter type ppp-in.
     */
    private function getPppoeInterfaceBytes(string $username): ?array
    {
        if (!$this->api) return null;
        $candidates = ['<pppoe-' . $username . '>', '<l2tp-' . $username . '>', $username];
        try {
            // Cari by exact name
            foreach ($candidates as $name) {
                $rows = $this->api->comm('/interface/print', ['?name=' . $name]);
                foreach ($rows as $r) {
                    if (($r['name'] ?? '') === $name && isset($r['rx-byte'], $r['tx-byte'])) {
                        return ['rx' => (int) $r['rx-byte'], 'tx' => (int) $r['tx-byte']];
                    }
                }
            }
            // Fallback: scan semua interface ppp-in, match by name pattern
            $all = $this->api->comm('/interface/print', ['?type=pppoe-in']);
            foreach ($all as $r) {
                if (str_contains($r['name'] ?? '', $username) && isset($r['rx-byte'], $r['tx-byte'])) {
                    return ['rx' => (int) $r['rx-byte'], 'tx' => (int) $r['tx-byte']];
                }
            }
        } catch (\Exception $e) {
            \Log::debug("getPppoeInterfaceBytes '{$username}' — " . $e->getMessage());
        }
        return null;
    }

    public function getSystemInfo(): array
    {
        if (!$this->api) return [];
        try {
            $identity = $this->api->comm('/system/identity/print');
            $resource = $this->api->comm('/system/resource/print');
            return ['identity' => $identity[0] ?? [], 'resource' => $resource[0] ?? []];
        } catch (\Exception $e) {
            return [];
        }
    }

    /**
     * Jalankan perintah API RouterOS arbitrer (untuk fitur terminal admin).
     * RouterOS API berbasis "sentence": path + argumen.
     *
     * @param string $command Path API, mis. '/system/resource/print', '/ip/address/print'
     * @param array  $args    Argumen RouterOS, mis. ['?list=ISOLIR'] atau ['=disabled=no']
     * @return array{ok:bool, rows:array, error:?string}
     */
    public function runCommand(string $command, array $args = []): array
    {
        if (!$this->api) {
            return ['ok' => false, 'rows' => [], 'error' => 'Tidak ada koneksi MikroTik aktif.'];
        }
        $command = trim($command);
        if ($command === '' || $command[0] !== '/') {
            return ['ok' => false, 'rows' => [], 'error' => 'Perintah harus diawali "/" (contoh: /system/resource/print).'];
        }
        try {
            $rows = $this->api->comm($command, $args);
            if (!is_array($rows)) $rows = $rows === null ? [] : [$rows];
            return ['ok' => true, 'rows' => $rows, 'error' => null];
        } catch (\Throwable $e) {
            return ['ok' => false, 'rows' => [], 'error' => $e->getMessage()];
        }
    }

    /**
     * Ping host dari MikroTik. Returns array per packet + summary.
     * Perintah RouterOS: /ping address={host} count={n}
     *
     * @return array{
     *   success: bool,
     *   host: string,
     *   sent: int, received: int, lost: int, packet_loss_pct: int,
     *   min: ?float, avg: ?float, max: ?float,
     *   packets: array<array{seq:int, time:?float, ttl:?int, status:string}>,
     *   error: ?string
     * }
     */
    public function ping(string $host, int $count = 4): array
    {
        $result = [
            'success'         => false,
            'host'            => $host,
            'sent'            => 0,
            'received'        => 0,
            'lost'            => 0,
            'packet_loss_pct' => 100,
            'min'             => null,
            'avg'             => null,
            'max'             => null,
            'packets'         => [],
            'error'           => null,
        ];

        if (!$this->api) {
            $result['error'] = 'Belum terhubung ke MikroTik.';
            return $result;
        }
        if (!$host) {
            $result['error'] = 'Host tidak valid.';
            return $result;
        }

        $count = max(1, min(10, $count));

        try {
            // RouterOS /ping returns one row per probe + final summary row
            $rows = $this->api->comm('/ping', [
                '=address=' . $host,
                '=count='   . $count,
            ]);
            if (!is_array($rows)) {
                $result['error'] = 'Respons MikroTik tidak valid.';
                return $result;
            }

            $times = [];
            foreach ($rows as $i => $row) {
                // Skip final summary row (biasanya tidak ada `time` tapi ada `received` field)
                if (isset($row['received']) && !isset($row['time'])) {
                    $result['sent']     = (int) ($row['sent']     ?? $count);
                    $result['received'] = (int) ($row['received'] ?? 0);
                    $result['lost']     = max(0, $result['sent'] - $result['received']);
                    $result['packet_loss_pct'] = $result['sent'] > 0
                        ? (int) round($result['lost'] / $result['sent'] * 100)
                        : 100;
                    if (isset($row['min-rtt'])) $result['min'] = $this->parseRttMs($row['min-rtt']);
                    if (isset($row['avg-rtt'])) $result['avg'] = $this->parseRttMs($row['avg-rtt']);
                    if (isset($row['max-rtt'])) $result['max'] = $this->parseRttMs($row['max-rtt']);
                    continue;
                }

                $timeMs = isset($row['time']) ? $this->parseRttMs($row['time']) : null;
                $status = ($row['status'] ?? '') ?: ($timeMs !== null ? 'ok' : 'timeout');

                if ($timeMs !== null) $times[] = $timeMs;

                $result['packets'][] = [
                    'seq'    => (int) ($row['seq'] ?? $i),
                    'time'   => $timeMs,
                    'ttl'    => isset($row['ttl']) ? (int) $row['ttl'] : null,
                    'status' => $status,
                ];
            }

            // Fallback: kalau summary row tidak ada, hitung sendiri dari $result['packets']
            if ($result['sent'] === 0) {
                $result['sent']     = count($result['packets']) ?: $count;
                $result['received'] = count($times);
                $result['lost']     = max(0, $result['sent'] - $result['received']);
                $result['packet_loss_pct'] = $result['sent'] > 0
                    ? (int) round($result['lost'] / $result['sent'] * 100)
                    : 100;
                if (!empty($times)) {
                    $result['min'] = min($times);
                    $result['avg'] = round(array_sum($times) / count($times), 2);
                    $result['max'] = max($times);
                }
            }

            $result['success'] = true;
        } catch (\Exception $e) {
            $result['error'] = $e->getMessage();
        }

        return $result;
    }

    /**
     * Traceroute dari MikroTik ke host (jalur internal ISP → pelanggan/upstream).
     * RouterOS /tool/traceroute mengirim baris per-hop berkali-kali; kita ambil
     * snapshot terakhir per hop (count kecil agar cepat).
     * @return array{success:bool, host:string, hops:array<int,array>, error:?string}
     */
    public function traceroute(string $host, int $count = 3): array
    {
        $result = ['success' => false, 'host' => $host, 'hops' => [], 'error' => null];
        if (!$this->api) { $result['error'] = 'Belum terhubung ke MikroTik.'; return $result; }
        if (!$host)      { $result['error'] = 'Host tidak valid.'; return $result; }
        $count = max(1, min(5, $count));

        try {
            // duration membatasi lama perintah; count membatasi probe per hop.
            $rows = $this->api->comm('/tool/traceroute', [
                '=address='  . $host,
                '=count='    . $count,
                '=duration=' . ($count + 2),
            ]);
            if (!is_array($rows)) { $result['error'] = 'Respons MikroTik tidak valid.'; return $result; }

            // Ambil snapshot terakhir per hop (RouterOS mengirim update bertahap).
            $byHop = [];
            foreach ($rows as $row) {
                $addr = $row['address'] ?? '';
                // Tentukan nomor hop: pakai field 'hop' bila ada, else urutan kemunculan unik.
                $hop = isset($row['hop']) ? (int) $row['hop'] : null;
                $key = $hop !== null ? $hop : ($addr ?: count($byHop) + 1);
                $byHop[$key] = [
                    'hop'     => $hop,
                    'address' => $addr ?: '*',
                    'loss'    => isset($row['loss']) ? (int) preg_replace('/\D/', '', (string) $row['loss']) : null,
                    'avg'     => isset($row['avg']) ? $this->parseRttMs((string) $row['avg']) : null,
                    'best'    => isset($row['best']) ? $this->parseRttMs((string) $row['best']) : null,
                    'last'    => isset($row['last']) ? $this->parseRttMs((string) $row['last']) : null,
                    'status'  => $row['status'] ?? null,
                ];
            }
            // Urutkan: kalau ada nomor hop pakai itu, else urutan insert.
            $hops = array_values($byHop);
            if (!empty($hops) && $hops[0]['hop'] !== null) {
                usort($hops, fn ($a, $b) => ($a['hop'] ?? 0) <=> ($b['hop'] ?? 0));
            }
            // Nomori ulang bila null.
            foreach ($hops as $i => &$h) { if ($h['hop'] === null) $h['hop'] = $i + 1; }
            unset($h);

            $result['hops']    = $hops;
            $result['success'] = true;
        } catch (\Exception $e) {
            $result['error'] = $e->getMessage();
        }
        return $result;
    }

    /**
     * Parse string RTT MikroTik ("12ms", "1.5ms", "12") jadi float milisecond.
     */
    private function parseRttMs(string $raw): ?float
    {
        if ($raw === '') return null;
        if (preg_match('/(\d+(?:\.\d+)?)/', $raw, $m)) {
            return (float) $m[1];
        }
        return null;
    }
}
