<?php
namespace App\Services;

use App\Models\SystemLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Request;

/**
 * Service untuk menulis ke system_logs.
 *
 * Pemakaian umum:
 *   ActivityLogger::log('custom_event', 'something_happened', 'description', [...]);
 *   ActivityLogger::logModelChange($customer, 'created', $newAttrs);
 *   ActivityLogger::logLogin($user);
 *   ActivityLogger::logError('Foo bar bug', ['context' => ...]);
 *
 * Semua method silently fail (try/catch) supaya logging tidak mematikan request utama.
 */
class ActivityLogger
{
    /** Field yang TIDAK pernah dicatat ke old/new_values (sensitif). */
    protected static array $hiddenFields = [
        'password', 'password_confirmation', 'remember_token', 'api_token',
        'portal_password', 'portal_password_plain',
        'secret_key', 'doku_secret_key', 'doku_secret_key_b',
        'turnstile_secret_key', 'whatsapp_token',
    ];

    public static function log(string $type, ?string $action = null, ?string $description = null, array $options = []): ?SystemLog
    {
        try {
            $user      = Auth::user();
            $request   = self::safeRequest();
            $userName  = $options['user_name']  ?? $user?->name ?? null;
            $userRole  = $options['user_role']  ?? optional($user?->roles?->first())->name ?? null;
            $ip        = $request?->ip();

            return SystemLog::create([
                'type'         => $type,
                'action'       => $action,
                'level'        => $options['level']        ?? 'info',
                'subject_type' => $options['subject_type'] ?? null,
                'subject_id'   => $options['subject_id']   ?? null,
                'user_id'      => $options['user_id'] ?? $user?->id,
                'user_name'    => $userName,
                'user_role'    => $userRole,
                'ip_address'   => $ip,
                'location'     => $options['location'] ?? ($ip ? \App\Services\GeoLocationService::lookup($ip) : null),
                'latitude'     => $options['latitude']  ?? null,
                'longitude'    => $options['longitude'] ?? null,
                'method'       => $request?->method(),
                'url'          => $request ? mb_substr((string) $request->fullUrl(), 0, 500) : null,
                'user_agent'   => $request ? mb_substr((string) ($request->userAgent() ?? ''), 0, 500) : null,
                'description'  => $description ? mb_substr($description, 0, 500) : null,
                'old_values'   => isset($options['old_values']) ? self::filter($options['old_values']) : null,
                'new_values'   => isset($options['new_values']) ? self::filter($options['new_values']) : null,
                'metadata'     => $options['metadata']     ?? null,
                'created_at'   => now(),
            ]);
        } catch (\Throwable $e) {
            // jangan throw — logging tidak boleh mematikan flow utama
            return null;
        }
    }

    /**
     * Log perubahan model. $action: created | updated | deleted | restored.
     * Untuk updated, kirim hanya field yang berubah (dirty).
     */
    public static function logModelChange(Model $model, string $action, ?array $oldValues = null, ?array $newValues = null): ?SystemLog
    {
        $shortName = class_basename($model);
        $label = $model->name
            ?? $model->title
            ?? $model->invoice_number
            ?? $model->customer_id
            ?? '#' . $model->getKey();

        $desc = match ($action) {
            'created' => "{$shortName} baru dibuat: {$label}",
            'updated' => "{$shortName} diperbarui: {$label}",
            'deleted' => "{$shortName} dihapus: {$label}",
            'restored' => "{$shortName} dikembalikan: {$label}",
            default   => "{$shortName} {$action}: {$label}",
        };

        // Setting rahasia (token/secret): jangan pernah simpan nilainya di log, walau terenkripsi.
        if ($model instanceof \App\Models\Setting && \App\Models\Setting::isSecretKey($model->key)) {
            foreach (['oldValues', 'newValues'] as $v) {
                if (is_array($$v) && array_key_exists('value', $$v)) ${$v}['value'] = '***';
            }
        }

        return self::log('model_changed', $action, $desc, [
            'subject_type' => get_class($model),
            'subject_id'   => $model->getKey(),
            'old_values'   => $oldValues,
            'new_values'   => $newValues,
        ]);
    }

    public static function logLogin(?Model $user = null, ?string $description = null, array $options = []): ?SystemLog
    {
        $user = $user ?? Auth::user();
        return self::log('login', 'login', $description ?? 'Berhasil login', array_merge([
            'subject_type' => $user ? get_class($user) : null,
            'subject_id'   => $user?->getKey(),
            'user_name'    => $user?->name,
        ], $options));
    }

    public static function logLoginFailed(string $login, string $reason = 'Kredensial salah'): ?SystemLog
    {
        return self::log('login_failed', 'login_failed', "Gagal login: {$login} — {$reason}", [
            'level'    => 'warn',
            'metadata' => ['login' => $login, 'reason' => $reason],
        ]);
    }

    public static function logLogout(?Model $user = null, array $options = []): ?SystemLog
    {
        $user = $user ?? Auth::user();
        return self::log('logout', 'logout', 'Logout', array_merge([
            'subject_type' => $user ? get_class($user) : null,
            'subject_id'   => $user?->getKey(),
            'user_name'    => $user?->name,
        ], $options));
    }

    public static function logError(string $message, array $context = []): ?SystemLog
    {
        return self::log('error', null, $message, ['level' => 'error', 'metadata' => $context]);
    }

    public static function logWarning(string $message, array $context = []): ?SystemLog
    {
        return self::log('warning', null, $message, ['level' => 'warn', 'metadata' => $context]);
    }

    /** Buang field sensitif sebelum disimpan ke log. */
    protected static function filter(?array $values): ?array
    {
        if ($values === null) return null;
        foreach (self::$hiddenFields as $k) {
            if (array_key_exists($k, $values)) $values[$k] = '***';
        }
        // truncate string value sangat panjang supaya log table tidak membengkak
        foreach ($values as $k => $v) {
            if (is_string($v) && mb_strlen($v) > 2000) {
                $values[$k] = mb_substr($v, 0, 2000) . '…';
            }
        }
        return $values;
    }

    /** Pakai Request facade hanya kalau dalam HTTP context, hindari error di queue/cli. */
    protected static function safeRequest()
    {
        try { return app('request'); } catch (\Throwable) { return null; }
    }
}
