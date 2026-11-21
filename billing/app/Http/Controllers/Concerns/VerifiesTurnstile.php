<?php
namespace App\Http\Controllers\Concerns;

use Illuminate\Support\Facades\Http;

/**
 * Helper trait untuk Cloudflare Turnstile verification.
 *
 * Dipakai oleh controller login (admin, customer portal) supaya logic deteksi
 * & verifikasi token konsisten dan tidak duplikat.
 */
trait VerifiesTurnstile
{
    /**
     * Apakah Turnstile aktif untuk request sekarang?
     *
     * Logic:
     * - Disable di environment lokal/dev (localhost) supaya tidak ganggu test.
     * - Aktif kalau site_key & secret_key di setting sudah terisi.
     */
    protected function isTurnstileEnabled(): bool
    {
        if (app()->environment('local') ||
            in_array(request()->server('SERVER_NAME'), ['localhost', '127.0.0.1', '::1'])) {
            return false;
        }
        return !empty(setting('turnstile_site_key', ''))
            && !empty(setting('turnstile_secret_key', ''));
    }

    protected function turnstileSiteKey(): string
    {
        return (string) setting('turnstile_site_key', '');
    }

    /**
     * Verifikasi token Turnstile ke API Cloudflare. Return true kalau sukses.
     */
    protected function verifyTurnstile(string $token, string $ip): bool
    {
        try {
            $res = Http::asForm()->post('https://challenges.cloudflare.com/turnstile/v0/siteverify', [
                'secret'   => setting('turnstile_secret_key', ''),
                'response' => $token,
                'remoteip' => $ip,
            ]);
            return $res->ok() && ($res->json('success') === true);
        } catch (\Throwable) {
            return false;
        }
    }
}
