<?php

namespace App\Logging;

use Illuminate\Log\Logger as IlluminateLogger;
use Monolog\Logger as MonologLogger;
use Monolog\LogRecord;

/**
 * Mask data sensitif (nomor HP, OTP, password, token) di log.
 * Apply lewat tap di config/logging.php.
 */
class RedactSensitiveData
{
    private const SENSITIVE_KEYS = [
        'password', 'password_confirmation', 'current_password', 'new_password',
        'portal_password', 'pppoe_password',
        'otp', 'kode_otp', 'kode',
        'token', 'plain_text_token', 'access_token', 'refresh_token',
        'api_key', 'secret_key', 'client_secret', 'shared_key',
        'midtrans_server_key', 'doku_secret_key', 'xendit_api_key',
        'signature_key', 'sign_key',
    ];

    public function __invoke($logger): void
    {
        // Laravel's tap() passes Illuminate\Log\Logger (wrapper); unwrap ke Monolog.
        $monolog = $logger instanceof IlluminateLogger ? $logger->getLogger() : $logger;
        if (!$monolog instanceof MonologLogger) {
            return;
        }

        $monolog->pushProcessor(function (LogRecord $record): LogRecord {
            $message = $this->redactString((string) $record->message);
            $context = $this->redactArray($record->context);
            $extra   = $this->redactArray($record->extra);

            return $record->with(message: $message, context: $context, extra: $extra);
        });
    }

    private function redactArray(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_string($key) && $this->isSensitiveKey($key)) {
                $data[$key] = '***REDACTED***';
                continue;
            }
            if (is_array($value)) {
                $data[$key] = $this->redactArray($value);
            } elseif (is_string($value)) {
                $data[$key] = $this->redactString($value);
            }
        }
        return $data;
    }

    private function redactString(string $s): string
    {
        // Mask 6-digit OTP yang berdiri sendiri (jaga supaya tidak match invoice number, dll.)
        $s = preg_replace('/\b(?:OTP|kode)[\s:=]*([0-9]{6})\b/i', 'OTP ******', $s);

        // Mask nomor HP Indonesia: 62xxxxxxxxxxx atau 08xxxxxxxxxx
        $s = preg_replace_callback(
            '/\b(?:62|0)8[0-9]{8,12}\b/',
            fn($m) => substr($m[0], 0, 4) . str_repeat('*', max(0, strlen($m[0]) - 6)) . substr($m[0], -2),
            $s
        );

        return $s;
    }

    private function isSensitiveKey(string $key): bool
    {
        $lower = strtolower($key);
        foreach (self::SENSITIVE_KEYS as $needle) {
            if (str_contains($lower, $needle)) return true;
        }
        return false;
    }
}
