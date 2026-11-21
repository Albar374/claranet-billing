<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class LicenseService
{
    private const DEFAULT_REPO = 'https://github.com/rglprnm/billgate.git';

    public function status(bool $forceRefresh = false): array
    {
        // Bypass di environment local / akses dari host lokal supaya developer
        // tidak ter-blok saat token lisensi belum dikonfigurasi atau token tidak
        // punya akses ke repo private. Production tetap divalidasi penuh.
        if ($this->shouldBypassLicense()) {
            return [
                'valid'       => true,
                'status'      => 'bypass-local',
                'message'     => 'Lisensi di-bypass (local/dev environment).',
                'github_user' => 'local-dev',
                'verified_at' => now()->toDateTimeString(),
                'repo'        => $this->config()['repo'],
            ];
        }

        $config = $this->config();

        if ($config['token'] === '') {
            return $this->invalid('Token GitHub lisensi belum dikonfigurasi.');
        }

        $cacheKey = $this->cacheKey($config);
        if (!$forceRefresh && Cache::has($cacheKey)) {
            return Cache::get($cacheKey);
        }

        $result = $this->verifyLive($config);

        Cache::put(
            $cacheKey,
            $result,
            now()->addMinutes($result['valid'] ? 60 : 5)
        );

        if ($result['valid']) {
            Cache::put($this->lastValidCacheKey($config), $result, now()->addDay());
        }

        return $result;
    }

    public function clearCache(): void
    {
        $config = $this->config();
        Cache::forget($this->cacheKey($config));
        Cache::forget($this->lastValidCacheKey($config));
    }

    /**
     * Tentukan apakah lisensi boleh di-bypass untuk request ini.
     * Bypass aktif jika salah satu kondisi berikut terpenuhi:
     *   - APP_ENV = local / development / testing
     *   - LICENSE_BYPASS=true di .env (override eksplisit)
     *   - Host request datang dari localhost (127.0.0.1, ::1, atau nama host *.localhost / *.test)
     */
    private function shouldBypassLicense(): bool
    {
        if (filter_var(env('LICENSE_BYPASS', false), FILTER_VALIDATE_BOOLEAN)) {
            return true;
        }

        if (in_array(app()->environment(), ['local', 'development', 'dev', 'testing'], true)) {
            return true;
        }

        try {
            $req  = request();
            $host = (string) ($req?->getHost() ?? '');
            $ip   = (string) ($req?->ip() ?? '');

            if (in_array($ip, ['127.0.0.1', '::1'], true)) return true;
            if (in_array($host, ['localhost', '127.0.0.1', '::1'], true)) return true;
            if (preg_match('/\.(test|localhost|local)$/i', $host)) return true;
        } catch (\Throwable) {
            // Jika dipanggil di luar request context (artisan, queue), abaikan.
        }

        return false;
    }

    public function config(): array
    {
        // Repo lisensi boleh berbeda dari repo update (license_github_repo). Dipakai bila
        // repo update privat milik akun lain yang tidak bisa dibuka token lisensi, mis.
        // instalasi yang update-nya lewat deploy key. Kosong = ikut repo update.
        $repoRaw = trim((string) Setting::get('license_github_repo', ''))
            ?: trim((string) Setting::get(
                'update_github_repo',
                env('UPDATE_GITHUB_REPO', self::DEFAULT_REPO)
            ));

        $repo = $this->normalizeRepo($repoRaw);

        return [
            'repo_raw' => $repoRaw,
            'repo'     => $repo,
            'branch'   => trim((string) Setting::get(
                'update_github_branch',
                env('UPDATE_GITHUB_BRANCH', 'main')
            )) ?: 'main',
            'token'    => trim((string) Setting::getSecret(
                'update_github_token',
                env('UPDATE_GITHUB_TOKEN', '')
            )),
        ];
    }

    private function verifyLive(array $config): array
    {
        try {
            $userResponse = Http::withHeaders([
                'Accept'     => 'application/vnd.github+json',
                'User-Agent' => 'billgate-license-check',
            ])->withToken($config['token'])->connectTimeout(5)->timeout(8)->get('https://api.github.com/user');

            if ($userResponse->status() === 401) {
                return $this->invalid('Token GitHub lisensi tidak valid atau sudah kedaluwarsa.');
            }

            if (!$userResponse->successful()) {
                return $this->transportFailure($userResponse->status(), $userResponse->json('message'));
            }

            $repoResponse = Http::withHeaders([
                'Accept'     => 'application/vnd.github+json',
                'User-Agent' => 'billgate-license-check',
            ])->withToken($config['token'])->connectTimeout(5)->timeout(8)->get("https://api.github.com/repos/{$config['repo']}");

            if ($repoResponse->status() === 401) {
                return $this->invalid('Token GitHub lisensi tidak valid atau sudah kedaluwarsa.');
            }

            if ($repoResponse->status() === 404) {
                return $this->invalid("Token GitHub tidak memiliki akses ke repo lisensi {$config['repo']}.");
            }

            if ($repoResponse->status() === 403) {
                $message = (string) ($repoResponse->json('message') ?? '');
                if (str_contains(strtolower($message), 'rate limit')) {
                    return $this->transportFailure(403, 'Batas akses GitHub API tercapai saat memverifikasi lisensi.');
                }

                return $this->invalid('GitHub menolak akses token ke repo lisensi. Pastikan izin repository sudah benar.');
            }

            if (!$repoResponse->successful()) {
                return $this->transportFailure($repoResponse->status(), $repoResponse->json('message'));
            }

            $user = $userResponse->json('login') ?: 'unknown';

            return [
                'valid'       => true,
                'status'      => 'valid',
                'message'     => "Lisensi aktif. Token GitHub terverifikasi untuk akun {$user}.",
                'github_user' => $user,
                'verified_at' => now()->toDateTimeString(),
                'repo'        => $config['repo'],
            ];
        } catch (\Throwable $e) {
            return $this->transportFailure(0, $e->getMessage());
        }
    }

    private function transportFailure(int $statusCode, ?string $message = null): array
    {
        $cachedValid = $this->lastValidStatus();
        if ($cachedValid) {
            $cachedValid['status'] = 'grace';
            $cachedValid['message'] = 'Verifikasi lisensi GitHub sementara gagal. Aplikasi memakai status lisensi valid terakhir.';
            $cachedValid['transport_error'] = $message ?: "HTTP {$statusCode}";
            return $cachedValid;
        }

        return $this->invalid(
            'Lisensi tidak dapat diverifikasi ke GitHub. '
            . ($message ? "Detail: {$message}" : ($statusCode > 0 ? "HTTP {$statusCode}" : ''))
        );
    }

    private function lastValidStatus(): ?array
    {
        $config = $this->config();
        $cached = Cache::get($this->lastValidCacheKey($config));

        if (is_array($cached) && ($cached['valid'] ?? false) === true) {
            return $cached;
        }

        return null;
    }

    private function invalid(string $message): array
    {
        return [
            'valid'       => false,
            'status'      => 'invalid',
            'message'     => $message,
            'github_user' => null,
            'verified_at' => now()->toDateTimeString(),
            'repo'        => $this->config()['repo'],
        ];
    }

    private function cacheKey(array $config): string
    {
        return 'license.github.' . sha1($config['repo'] . '|' . $config['branch'] . '|' . $config['token']);
    }

    private function lastValidCacheKey(array $config): string
    {
        return 'license.github.last-valid.' . sha1($config['repo'] . '|' . $config['branch'] . '|' . $config['token']);
    }

    private function normalizeRepo(string $repo): string
    {
        if (preg_match('~github\.com[:/]+([^/]+)/([^/]+?)(?:\.git)?/?$~i', $repo, $m)) {
            return "{$m[1]}/{$m[2]}";
        }

        return trim(preg_replace('~\.git$~i', '', $repo), '/');
    }
}
