<?php

namespace App\Support\Features\Iot\Drivers;

use App\Models\IotAccount;
use App\Models\IotDevice;
use Illuminate\Support\Collection;

/**
 * MODUL PERANGKAT IoT — kontrak driver (CONTRACT I). Satu driver = satu ekosistem (Tuya, eWeLink, Shelly,
 * MQTT, SNMP UPS, webhook). Driver memetakan field vendor ke metric standar (lihat Iot::METRICS).
 *
 * Aturan:
 *  - JANGAN pernah melempar exception dari testConnection/discover/poll/command — tangkap & kembalikan status.
 *  - JANGAN pernah mencatat (log) rahasia. Rahasia dibaca via Iot::secret($account, $key).
 *  - poll() dibatasi waktu (time-boxed) — pemanggil (iot:poll) memberi ±20 dtk per akun (Iot::POLL_TIMEBOX).
 *  - Untuk menandai error tanpa melempar: isi $account->last_error (TANPA save) — iot:poll membacanya sebagai
 *    kegagalan (backoff) lalu menyimpannya. Hasil poll kosong padahal akun punya perangkat juga dianggap gagal.
 *  - Perangkat yang tidak ada di hasil poll() dibiarkan (iot:offline-check yang menandai offline).
 */
interface IotDriver
{
    /** Kunci driver: tuya|ewelink|shelly|mqtt|snmp|webhook. */
    public static function key(): string;

    /** Nama tampilan (Indonesia). */
    public static function label(): string;

    /**
     * Skema form akun: [['key'=>'region','label'=>..,'type'=>'text|select|password|number','secret'=>bool,
     *                    'options'=>[value=>label,..],'required'=>bool,'help'=>..], ...].
     * Field secret=true disimpan terenkripsi di iot_accounts.secret (Iot::setSecrets), lainnya di config json.
     */
    public static function configFields(): array;

    public function __construct(IotAccount $account);

    /** @return array{ok:bool, message:string} */
    public function testConnection(): array;

    /** @return array<int, array{external_id:string, name:string, type:string, capabilities:array}> */
    public function discover(): array;

    /**
     * @param  Collection<int, IotDevice>  $devices  perangkat aktif milik akun ini
     * @return array<string, array{online:bool, values:array<string,float>}>  dikunci external_id
     */
    public function poll(Collection $devices): array;

    /**
     * @param  string  $action  on|off|toggle|reboot|custom
     * @return array{ok:bool, message:string}
     */
    public function command(IotDevice $device, string $action, array $payload = []): array;

    /** false untuk driver push (webhook / MQTT) yang menyerap data di tempat lain. */
    public function supportsPolling(): bool;
}
