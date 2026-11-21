<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OnuData extends Model
{
    // Data monitoring ONU/ONT = infrastruktur jaringan bersama lintas perusahaan.
    // Pin ke mysql (DB A canonical) supaya admin Perusahaan B (default = mysql_b)
    // melihat daftar ONU yang sama, dan job sync selalu menulis ke satu tempat.
    protected $connection = 'mysql';

    protected $table = 'onu_data';

    protected $fillable = [
        'olt_device_id', 'port', 'port_name', 'onu_id', 'onu_name', 'mac_address',
        'serial_number', 'onu_type', 'description',
        'phase', 'status',
        'rx_power', 'tx_power', 'olt_rx', 'tx_pon',
        'auth_mode', 'last_synced_at',
    ];

    protected $casts = [
        'rx_power'       => 'float',
        'tx_power'       => 'float',
        'olt_rx'         => 'float',
        'tx_pon'         => 'float',
        'auth_mode'      => 'integer',
        'last_synced_at' => 'datetime',
    ];

    public function oltDevice(): BelongsTo
    {
        return $this->belongsTo(OltDevice::class, 'olt_device_id');
    }

    public function customer(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Customer::class, 'olt_device_id', 'olt_device_id')
            ->whereColumn('customers.olt_port', 'onu_data.port')
            ->whereColumn('customers.olt_ont_id', 'onu_data.onu_id');
    }

    /**
     * Pemisah yang biasa ditulis orang di dalam serial number ONU ("ZTEG-CB14ABC1",
     * "00:11:41:22:5C:EB"). Dibuang di KEDUA sisi sebelum dibandingkan.
     */
    private const SN_SEPARATORS = ['-', ':', '.', ' ', '_'];

    /** Ekspresi SQL serial_number yang sudah dinormalkan (TRIM + buang pemisah + huruf besar). */
    private static function serialNormSql(): string
    {
        $expr = 'TRIM(serial_number)';
        foreach (self::SN_SEPARATORS as $sep) {
            $expr = "REPLACE({$expr}, '{$sep}', '')";
        }
        return "UPPER({$expr})";
    }

    /** Normalkan serial number ONU sama persis dengan serialNormSql(). */
    public static function normalizeSerial(?string $serial): string
    {
        return mb_strtoupper(str_replace(self::SN_SEPARATORS, '', trim((string) $serial)));
    }

    /**
     * Cari baris ONU milik SATU pelanggan dengan cara yang tahan data kotor.
     *
     * Relasi customer() mencocokkan TIGA kolom sekaligus (olt_device_id + port +
     * onu_id). Satu kolom kosong atau beda penulisan ("1/2/2" vs " 1/2/2") =
     * tidak ketemu, dan ONU-nya seolah "tidak terdeteksi". Padahal kedua tabel
     * menyimpan SERIAL NUMBER yang menunjuk satu ONU secara pasti.
     *
     * Urutan pencarian:
     *   1. serial number persis (pakai index onu_data_serial_number_index),
     *   2. serial number yang dinormalkan (buang pemisah, samakan huruf besar),
     *   3. kombinasi olt_device_id + port + onu_id, dinormalkan (trim + huruf besar),
     *      hanya bila KETIGANYA terisi.
     *
     * Serial kembar bisa terjadi (salah provisioning di OLT) → ambil yang PALING
     * BARU disinkronkan supaya hasilnya tetap deterministik. Null = tidak ketemu;
     * pemanggil WAJIB membedakan ini dari "ONU offline".
     */
    public static function findForCustomer($oltDeviceId, ?string $port, ?string $ontId, ?string $serial): ?self
    {
        $pick = fn ($q) => $q->orderByDesc('last_synced_at')->orderByDesc('id')->first();

        $raw  = trim((string) $serial);
        $norm = self::normalizeSerial($serial);
        if ($norm !== '') {
            $row = $pick(static::query()->where('serial_number', $raw));
            if ($row) return $row;

            $row = $pick(static::query()->whereRaw(self::serialNormSql() . ' = ?', [$norm]));
            if ($row) return $row;
        }

        $port  = trim((string) $port);
        $ontId = trim((string) $ontId);
        if (!empty($oltDeviceId) && $port !== '' && $ontId !== '') {
            return $pick(static::query()->where('olt_device_id', $oltDeviceId)
                ->whereRaw('UPPER(TRIM(port)) = ?', [mb_strtoupper($port)])
                ->whereRaw('UPPER(TRIM(onu_id)) = ?', [mb_strtoupper($ontId)]));
        }
        return null;
    }

    public function getRxQualityAttribute(): string
    {
        if ($this->rx_power === null) return 'unknown';
        if ($this->rx_power >= -24) return 'good';
        if ($this->rx_power >= -26) return 'fair';
        if ($this->rx_power >= -28) return 'poor';
        return 'critical';
    }

    /**
     * Deskripsi bersih untuk ditampilkan: sebagian OLT ZTE mengemas
     * "{vport}$${nama}$${deskripsi}" di satu field → buang penanda "$$" dan
     * segmen angka di depan, sambung sisanya dengan " — ".
     */
    public function getCleanDescriptionAttribute(): ?string
    {
        $d = $this->description;
        if ($d === null || $d === '' || !str_contains($d, '$$')) return $d;

        $parts = array_values(array_filter(array_map('trim', explode('$$', $d)), fn($p) => $p !== ''));
        while (count($parts) > 1 && ctype_digit($parts[0])) {
            array_shift($parts);
        }
        return implode(' — ', $parts);
    }

    public function scopeOnline($query)
    {
        return $query->where('status', 'online');
    }

    public function scopeOffline($query)
    {
        return $query->where('status', 'offline');
    }
}
