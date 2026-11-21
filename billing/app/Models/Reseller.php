<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Reseller extends Model
{
    // Mode reseller: bagi hasil (komisi → saldo → pencairan) atau setoran ke ISP.
    public const MODE_BAGI_HASIL = 'bagi_hasil';
    public const MODE_SETORAN    = 'setoran';
    public const MODES = [self::MODE_BAGI_HASIL, self::MODE_SETORAN];

    // Basis kewajiban setoran (mode setoran)
    public const BASIS_PERCENT     = 'percent';      // % dari pendapatan invoice lunas
    public const BASIS_PER_INVOICE = 'per_invoice';  // nominal tetap per invoice lunas

    protected $fillable = [
        'user_id', 'mikrotik_device_id',
        'payment_gateway_config', 'whatsapp_gateway_config', 'whatsapp_templates', 'qiscus_invoice_template',
        'telegram_bot_config', 'telegram_templates',
        'name', 'owner_name', 'nik', 'npwp', 'phone', 'whatsapp', 'email',
        'address', 'bank_name', 'bank_account', 'bank_account_name', 'pks_file', 'npwp_file', 'ktp_file',
        'logo', 'notes', 'is_active',
        'commission_percent',
        'revenue_mode', 'setoran_basis', 'setoran_percent', 'setoran_flat_amount', 'setoran_due_day',
        'revenue_mode_changed_at',
    ];
    protected $casts = [
        'is_active' => 'boolean',
        'payment_gateway_config'   => 'array',
        'whatsapp_gateway_config'  => 'array',
        'whatsapp_templates'       => 'array',
        'qiscus_invoice_template'  => 'array',
        'telegram_bot_config'      => 'array',
        'telegram_templates'       => 'array',
        'commission_percent'       => 'decimal:2',
        'setoran_percent'          => 'decimal:2',
        'setoran_flat_amount'      => 'decimal:2',
        'setoran_due_day'          => 'integer',
        'revenue_mode_changed_at'  => 'datetime',
    ];

    /** Mode aktif saat ini (null/kosong = bagi_hasil, kompatibel dengan data lama). */
    public function currentMode(): string
    {
        return $this->revenue_mode === self::MODE_SETORAN ? self::MODE_SETORAN : self::MODE_BAGI_HASIL;
    }

    public function isSetoran(): bool
    {
        return $this->currentMode() === self::MODE_SETORAN;
    }

    public function modeLabel(?string $mode = null): string
    {
        return ($mode ?? $this->currentMode()) === self::MODE_SETORAN ? 'Setoran ke ISP' : 'Bagi Hasil';
    }

    public function deposits(): HasMany
    {
        return $this->hasMany(ResellerDeposit::class);
    }

    public function modeHistories(): HasMany
    {
        return $this->hasMany(ResellerModeHistory::class);
    }

    public function user()
    {
        return $this->belongsTo(\App\Models\User::class, 'user_id');
    }

    public function mikrotikDevice()
    {
        return $this->belongsTo(\App\Models\MikrotikDevice::class, 'mikrotik_device_id');
    }

    public function mikrotikDevices(): HasMany
    {
        return $this->hasMany(\App\Models\MikrotikDevice::class);
    }

    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }

    public function packages(): BelongsToMany
    {
        return $this->belongsToMany(Package::class, 'reseller_packages')
                    ->withPivot('price')->withTimestamps();
    }

    public function deductions(): BelongsToMany
    {
        return $this->belongsToMany(CommissionDeduction::class, 'reseller_deduction');
    }

    public function teknisi(): BelongsToMany
    {
        $rel = $this->belongsToMany(\App\Models\User::class, 'reseller_teknisi');

        // User di-pin ke 'mysql', tapi pivot reseller_teknisi ada di koneksi yang
        // SAMA dengan Reseller (mysql atau mysql_b). Paksa builder pivot pakai
        // koneksi parent supaya reseller Perusahaan B menulis pivot ke DB B,
        // bukan DB A (cegah FK violation reseller_id tidak ada di billgate).
        if ($conn = $this->getConnectionName()) {
            $rel->getQuery()->getQuery()->connection = \Illuminate\Support\Facades\DB::connection($conn);
        }

        return $rel;
    }

    /** Attach teknisi ke pivot reseller_teknisi pakai koneksi parent (Reseller). */
    public function attachTeknisi(int $userId): void
    {
        $conn = $this->getConnectionName() ?: config('database.default');
        $exists = \Illuminate\Support\Facades\DB::connection($conn)
            ->table('reseller_teknisi')
            ->where('reseller_id', $this->id)->where('user_id', $userId)->exists();
        if ($exists) return;
        \Illuminate\Support\Facades\DB::connection($conn)
            ->table('reseller_teknisi')
            ->insert(['reseller_id' => $this->id, 'user_id' => $userId]);
    }

    /** Detach teknisi dari pivot pakai koneksi parent. */
    public function detachTeknisi(int $userId): void
    {
        $conn = $this->getConnectionName() ?: config('database.default');
        \Illuminate\Support\Facades\DB::connection($conn)
            ->table('reseller_teknisi')
            ->where('reseller_id', $this->id)->where('user_id', $userId)->delete();
    }

    /**
     * Chat Telegram pelanggan/teknisi yang tertaut ke bot reseller ini.
     * hasMany memakai koneksi parent (mysql / mysql_b) karena model link tidak di-pin.
     */
    public function telegramLinks(): HasMany
    {
        return $this->hasMany(ResellerTelegramLink::class);
    }

    public function prospects(): HasMany
    {
        return $this->hasMany(ProspectCustomer::class);
    }

    public function settingsRequests(): HasMany
    {
        return $this->hasMany(\App\Models\ResellerSettingsRequest::class);
    }

    public function importRequests(): HasMany
    {
        return $this->hasMany(\App\Models\ResellerImportRequest::class);
    }

    public function scopeActive($q) { return $q->where('is_active', true); }
    public function scopeSafeMode($q) {
        if (safe_reseller_ids() !== null) $q->whereIn('id', safe_reseller_ids());
        return $q;
    }
}
