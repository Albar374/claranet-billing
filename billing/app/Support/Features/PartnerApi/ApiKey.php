<?php

namespace App\Support\Features\PartnerApi;

use Illuminate\Database\Eloquent\Model;
use Symfony\Component\HttpFoundation\IpUtils;

/** Kunci API mitra (per perusahaan / koneksi). Kunci asli TIDAK disimpan — hanya sha256-nya. */
class ApiKey extends Model
{
    protected $table = 'partner_api_keys';

    protected $fillable = [
        'name', 'key_prefix', 'key_hash', 'scopes', 'ip_allowlist', 'rate_limit', 'expires_at', 'is_active',
        'last_used_at', 'last_used_ip', 'created_by', 'note',
    ];

    protected $hidden = ['key_hash'];

    protected $casts = [
        'scopes'       => 'array',
        'rate_limit'   => 'integer',
        'expires_at'   => 'datetime',
        'last_used_at' => 'datetime',
        'is_active'    => 'boolean',
    ];

    public function hasScope(string $scope): bool
    {
        return in_array($scope, (array) ($this->scopes ?? []), true);
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    /** IP / CIDR per baris (atau dipisah koma/spasi). */
    public function allowlist(): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/[\s,;]+/', (string) $this->ip_allowlist) ?: [])));
    }

    public function ipAllowed(?string $ip): bool
    {
        $list = $this->allowlist();
        if (!$list) return true;
        if (!$ip) return false;
        try {
            return IpUtils::checkIp($ip, $list);
        } catch (\Throwable) {
            return false;
        }
    }

    public function effectiveRateLimit(): int
    {
        $n = (int) $this->rate_limit;
        return $n > 0 ? $n : PartnerApi::defaultRateLimit();
    }

    /** aktif | nonaktif | kedaluwarsa */
    public function state(): string
    {
        if (!$this->is_active) return 'nonaktif';
        return $this->isExpired() ? 'kedaluwarsa' : 'aktif';
    }
}
