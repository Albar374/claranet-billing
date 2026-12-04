<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
class Setting extends Model {
    // Settings bersifat global app-wide — pin ke mysql (DB A canonical) supaya
    // admin Perusahaan B yang berjalan dengan default = mysql_b tetap baca config
    // yang sama (app_name, doku, whatsapp, schedule, dll.) tanpa duplikasi.
    protected $connection = 'mysql';
    protected $fillable = ['key','value','type','group','label'];
    public static function get(string $key, $default = null) {
        return Cache::remember("setting.$key", 3600, function () use ($key, $default) {
            $s = static::where('key', $key)->first();
            return $s ? $s->value : $default;
        });
    }
    public static function set(string $key, $value, string $label = '', string $type = 'text', string $group = 'general'): void {
        static::updateOrCreate(
            ['key' => $key],
            ['value' => $value, 'label' => $label ?: $key, 'type' => $type, 'group' => $group]
        );
        Cache::forget("setting.$key");
    }
    // ── Setting rahasia (terenkripsi) ────────────────────────────────────────
    // Nilai disimpan sebagai "enc:" + Crypt::encryptString (APP_KEY). Dipakai utk
    // kredensial yang tidak boleh terbaca di DB/log/run_sql, mis. update_github_token.
    public const SECRET_PREFIX = 'enc:';

    /** Daftar key yang wajib terenkripsi & disensor di audit log. */
    public const SECRET_KEYS = ['update_github_token', 'integrasi_service_key', 'myassistant_api_key', 'bank_mutation_webhook_secret',
        'backup_encrypt_passphrase', 'backup_s3_secret', 'backup_sftp_password', 'backup_sftp_private_key']; // BACKUP OTOMATIS

    public static function isSecretKey(?string $key): bool {
        return in_array($key, self::SECRET_KEYS, true);
    }

    /** Ambil nilai rahasia (sudah didekripsi). Nilai lama plaintext tetap dibaca apa adanya. */
    public static function getSecret(string $key, $default = null) {
        $raw = static::get($key, null);
        if ($raw === null || $raw === '') return $default;
        if (!str_starts_with((string) $raw, self::SECRET_PREFIX)) return $raw; // legacy plaintext
        try {
            return \Illuminate\Support\Facades\Crypt::decryptString(substr($raw, strlen(self::SECRET_PREFIX)));
        } catch (\Throwable $e) {
            // APP_KEY berubah / data rusak → anggap tidak ada (jangan bocorkan ciphertext ke pemakai)
            return $default;
        }
    }

    /** Simpan nilai rahasia terenkripsi. String kosong = hapus nilai. */
    public static function setSecret(string $key, ?string $value, string $label = '', string $group = 'general'): void {
        $value = trim((string) $value);
        $stored = $value === ''
            ? ''
            : self::SECRET_PREFIX . \Illuminate\Support\Facades\Crypt::encryptString($value);
        static::set($key, $stored, $label, 'text', $group);
    }

    public static function getGroup(string $group): \Illuminate\Support\Collection {
        return static::where('group', $group)->get()->keyBy('key');
    }
}
