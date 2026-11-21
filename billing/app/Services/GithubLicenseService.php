<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class GithubLicenseService
{
    private const STATUS_CACHE_KEY = 'license.github.status';
    private const LAST_VALID_CACHE_KEY = 'license.github.last_valid';

    public function clearCache(): void
    {
        Cache::forget(self::STATUS_CACHE_KEY);
        Cache::forget(self::LAST_VALID_CACHE_KEY);
    }

    public function repo(): string
    {
        return (string) $this->readEnvFallback(
            'UPDATE_GITHUB_REPO',
            config('license.github_repo', 'rglprnm/billing-isp')
        );
    }

    public function branch(): string
    {
        return (string) $this->readEnvFallback(
            'UPDATE_GITHUB_BRANCH',
            config('license.github_branch', 'main')
        );
    }

    public function token(): ?string
    {
        $token = $this->readEnvFallback(
            'UPDATE_GITHUB_TOKEN',
            config('license.github_token')
        );

        return filled($token) ? (string) $token : null;
    }

    public function hasToken(): bool
    {
        return filled($this->token());
    }

    public function saveToken(string $token): void
    {
        $this->writeEnvValue('UPDATE_GITHUB_TOKEN', $token);

        config(['license.github_token' => $token]);
        $_ENV['UPDATE_GITHUB_TOKEN'] = $token;
        $_SERVER['UPDATE_GITHUB_TOKEN'] = $token;
        putenv('UPDATE_GITHUB_TOKEN=' . $token);

        $this->clearCache();
    }

    public function githubHeaders(): array
    {
        $headers = [
            'Accept' => 'application/vnd.github+json',
            'User-Agent' => 'billing-isp-app',
        ];

        if ($token = $this->token()) {
            $headers['Authorization'] = 'Bearer ' . $token;
        }

        return $headers;
    }

    public function status(bool $forceRefresh = false): array
    {
        if (!$forceRefresh && Cache::has(self::STATUS_CACHE_KEY)) {
            return Cache::get(self::STATUS_CACHE_KEY);
        }

        if (!$this->hasToken()) {
            return $this->rememberStatus(
                $this->buildLockedStatus(
                    'missing',
                    'Token GitHub belum dikonfigurasi. Lisensi tidak aktif.'
                ),
                now()->addMinute()
            );
        }

        try {
            $response = Http::withHeaders($this->githubHeaders())
                ->timeout(10)
                ->get('https://api.github.com/user');

            if ($response->successful()) {
                $data = $response->json();

                $status = [
                    'valid' => true,
                    'locked' => false,
                    'status' => 'valid',
                    'message' => 'Lisensi aktif. Token GitHub valid.',
                    'checked_at' => now()->toDateTimeString(),
                    'github_login' => $data['login'] ?? null,
                    'github_name' => $data['name'] ?? null,
                    'repo' => $this->repo(),
                    'branch' => $this->branch(),
                    'http_status' => $response->status(),
                ];

                $this->rememberStatus($status, now()->addMinutes($this->cacheMinutes()));
                Cache::put(
                    self::LAST_VALID_CACHE_KEY,
                    $status,
                    now()->addDays($this->staleDays())
                );

                return $status;
            }

            if ($response->status() === 401) {
                return $this->rememberStatus(
                    $this->buildLockedStatus(
                        'invalid',
                        'Token GitHub tidak valid atau sudah expired.',
                        $response->status()
                    ),
                    now()->addMinute()
                );
            }

            if ($response->status() === 403 && (int) $response->header('X-RateLimit-Remaining', '1') > 0) {
                return $this->rememberStatus(
                    $this->buildLockedStatus(
                        'invalid',
                        'Token GitHub ditolak oleh GitHub. Periksa scope atau masa berlakunya.',
                        $response->status()
                    ),
                    now()->addMinute()
                );
            }

            return $this->buildFallbackStatus(
                'GitHub tidak bisa memverifikasi lisensi saat ini. Aplikasi tetap dibuka sementara.',
                $response->status()
            );
        } catch (\Throwable $e) {
            return $this->buildFallbackStatus(
                'GitHub tidak dapat dihubungi untuk verifikasi lisensi. Aplikasi tetap dibuka sementara.'
            );
        }
    }

    private function buildFallbackStatus(string $message, ?int $httpStatus = null): array
    {
        $lastValid = Cache::get(self::LAST_VALID_CACHE_KEY);

        if (is_array($lastValid)) {
            $status = $lastValid;
            $status['status'] = 'stale';
            $status['locked'] = false;
            $status['valid'] = true;
            $status['message'] = $message;
            $status['http_status'] = $httpStatus;

            return $this->rememberStatus($status, now()->addMinutes(5));
        }

        return $this->rememberStatus([
            'valid' => true,
            'locked' => false,
            'status' => 'unverified',
            'message' => $message,
            'checked_at' => now()->toDateTimeString(),
            'github_login' => null,
            'github_name' => null,
            'repo' => $this->repo(),
            'branch' => $this->branch(),
            'http_status' => $httpStatus,
        ], now()->addMinutes(5));
    }

    private function buildLockedStatus(string $status, string $message, ?int $httpStatus = null): array
    {
        return [
            'valid' => false,
            'locked' => true,
            'status' => $status,
            'message' => $message,
            'checked_at' => now()->toDateTimeString(),
            'github_login' => null,
            'github_name' => null,
            'repo' => $this->repo(),
            'branch' => $this->branch(),
            'http_status' => $httpStatus,
        ];
    }

    private function rememberStatus(array $status, $ttl = null): array
    {
        Cache::put(
            self::STATUS_CACHE_KEY,
            $status,
            $ttl ?? now()->addMinutes($this->cacheMinutes())
        );

        return $status;
    }

    private function cacheMinutes(): int
    {
        return max(1, (int) (
            config('license.cache_minutes')
            ?: $this->readEnvFallback('LICENSE_CACHE_MINUTES', 15)
        ));
    }

    private function staleDays(): int
    {
        return max(1, (int) (
            config('license.stale_days')
            ?: $this->readEnvFallback('LICENSE_STALE_DAYS', 7)
        ));
    }

    private function readEnvFallback(string $key, $default = null)
    {
        $direct = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);
        if ($direct !== false && $direct !== null && $direct !== '') {
            return $direct;
        }

        $envFile = base_path('.env');
        if (!is_file($envFile) || !is_readable($envFile)) {
            return $default;
        }

        foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
                continue;
            }

            [$envKey, $envValue] = explode('=', $line, 2);
            if (trim($envKey) !== $key) {
                continue;
            }

            $envValue = trim($envValue);

            if (
                (str_starts_with($envValue, '"') && str_ends_with($envValue, '"'))
                || (str_starts_with($envValue, "'") && str_ends_with($envValue, "'"))
            ) {
                $envValue = substr($envValue, 1, -1);
            }

            return $envValue;
        }

        return $default;
    }

    private function writeEnvValue(string $key, string $value): void
    {
        $envFile = base_path('.env');
        if (!is_file($envFile) || !is_readable($envFile) || !is_writable($envFile)) {
            throw new \RuntimeException('File .env tidak dapat ditulis.');
        }

        $contents = file_get_contents($envFile);
        if ($contents === false) {
            throw new \RuntimeException('Gagal membaca file .env.');
        }

        $quoted = $this->quoteEnvValue($value);
        $pattern = '/^' . preg_quote($key, '/') . '=.*$/m';

        if (preg_match($pattern, $contents)) {
            $contents = preg_replace($pattern, $key . '=' . $quoted, $contents, 1);
        } else {
            $contents = rtrim($contents) . PHP_EOL . $key . '=' . $quoted . PHP_EOL;
        }

        if (file_put_contents($envFile, $contents) === false) {
            throw new \RuntimeException('Gagal menyimpan perubahan ke file .env.');
        }
    }

    private function quoteEnvValue(string $value): string
    {
        $escaped = str_replace(['\\', '"'], ['\\\\', '\"'], $value);

        return '"' . $escaped . '"';
    }
}
