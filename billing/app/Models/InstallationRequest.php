<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InstallationRequest extends Model
{
    // Data Request Pemasangan (sales) DI-PIN ke DB A (mysql) sebagai sumber tunggal.
    // Dengan begitu portal sales & kedua admin (A/B) membaca daftar yang sama;
    // request muncul di daftar kedua perusahaan sebelum diproses. Perusahaan tujuan
    // ditentukan saat admin memproses (kolom `assigned_company`).
    protected $connection = 'mysql';

    protected $fillable = [
        'name', 'address', 'whatsapp', 'nik', 'email',
        'maps_pin', 'house_photo', 'id_card_photo',
        'package_id', 'notes', 'status', 'assigned_company', 'prospect_id', 'created_by',
        'track_token', 'coverage_status',
    ];

    /** Notifikasi Grup: request pemasangan baru masuk (landing page / portal sales / teknisi). */
    protected static function booted(): void
    {
        // PENDAFTARAN ONLINE: setiap request (landing, /daftar, sales, teknisi) dapat token lacak status publik.
        static::creating(function (self $r) {
            if (empty($r->track_token) && \App\Services\Signup\SignupService::trackingReady()) {
                $r->track_token = \App\Services\Signup\SignupService::newToken();
            }
        });
        static::created(function (self $r) {
            try {
                \Illuminate\Support\Facades\DB::connection($r->getConnectionName())
                    ->afterCommit(fn () => \App\Support\GroupNotifyEvents::installRequest($r));
            } catch (\Throwable) {
            }
        });
    }

    public function package()
    {
        return $this->belongsTo(Package::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
