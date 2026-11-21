<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InfraUpdateRequest extends Model
{
    protected $fillable = [
        'type', 'record_id', 'action', 'old_data', 'new_data',
        'status', 'requested_by', 'reviewed_by', 'reviewed_at', 'review_notes',
    ];

    protected $casts = [
        'old_data'    => 'array',
        'new_data'    => 'array',
        'reviewed_at' => 'datetime',
    ];

    public function requester() { return $this->belongsTo(User::class, 'requested_by'); }
    public function reviewer()  { return $this->belongsTo(User::class, 'reviewed_by'); }

    public function getRecordAttribute(): ?Model
    {
        if (!$this->record_id) return null;
        return $this->type === 'odp'
            ? Odp::find($this->record_id)
            : Odc::find($this->record_id);
    }

    public function getTypeLabel(): string
    {
        return strtoupper($this->type);
    }

    public function getActionLabelAttribute(): string
    {
        return $this->action === 'create' ? 'Tambah Baru' : 'Perbarui Data';
    }

    public function getStatusColorAttribute(): string
    {
        return match($this->status) {
            'pending'  => 'bg-yellow-100 text-yellow-700',
            'approved' => 'bg-green-100 text-green-700',
            'rejected' => 'bg-red-100 text-red-700',
            default    => 'bg-gray-100 text-gray-500',
        };
    }

    public function getStatusLabelAttribute(): string
    {
        return match($this->status) {
            'pending'  => 'Menunggu',
            'approved' => 'Disetujui',
            'rejected' => 'Ditolak',
            default    => $this->status,
        };
    }

    /** Field labels for display comparison */
    public static function fieldLabels(): array
    {
        return [
            'name'         => 'Nama',
            'address'      => 'Alamat',
            'latitude'     => 'Latitude',
            'longitude'    => 'Longitude',
            'capacity'     => 'Kapasitas (port)',
            'odc_id'       => 'ODC Induk',
            'zone_id'      => 'Zona',
            'olt_device_id'=> 'OLT Device',
            'notes'        => 'Catatan',
            'is_active'    => 'Status Aktif',
        ];
    }
}
