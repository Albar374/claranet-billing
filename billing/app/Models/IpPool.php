<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IpPool extends Model
{
    protected $fillable = ['reseller_id', 'name', 'ranges', 'comment', 'mikrotik_ids'];

    protected $casts = ['mikrotik_ids' => 'array'];

    public function reseller()
    {
        return $this->belongsTo(Reseller::class);
    }

    /**
     * Hard-block delete untuk pool sistem bernama "ISOLIR" — wajib ada di
     * semua MikroTik untuk skema isolir pelanggan.
     */
    protected static function booted(): void
    {
        static::deleting(function (self $pool) {
            if (\App\Services\IsolirSyncService::isIsolirName((string) $pool->name)) {
                throw new \RuntimeException("IP Pool \"{$pool->name}\" adalah pool sistem dan tidak boleh dihapus.");
            }
        });

        static::updating(function (self $pool) {
            // Jaga nama ISOLIR tetap "ISOLIR" — tidak boleh di-rename
            if ($pool->isDirty('name') && \App\Services\IsolirSyncService::isIsolirName((string) $pool->getOriginal('name'))) {
                $pool->name = $pool->getOriginal('name');
            }
        });
    }
}
