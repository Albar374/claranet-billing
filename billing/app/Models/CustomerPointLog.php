<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CustomerPointLog extends Model
{
    protected $fillable = [
        'customer_id', 'points', 'type', 'description',
        'pointable_type', 'pointable_id', 'awarded_by',
    ];

    protected $casts = [
        'points' => 'integer',
    ];

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function pointable()
    {
        return $this->morphTo();
    }

    public function awardedBy()
    {
        return $this->belongsTo(User::class, 'awarded_by');
    }

    public static function totalForCustomer(int $customerId): int
    {
        return (int) static::where('customer_id', $customerId)->sum('points');
    }

    public static function award(Customer $customer, int $points, string $type = 'manual', string $desc = '', ?Model $source = null, ?int $awardedBy = null): void
    {
        if ($points === 0) return;
        static::create([
            'customer_id'    => $customer->id,
            'points'         => $points,
            'type'           => $type,
            'description'    => $desc,
            'pointable_type' => $source ? get_class($source) : null,
            'pointable_id'   => $source?->id,
            'awarded_by'     => $awardedBy,
        ]);
    }

    public function getTypeLabel(): string
    {
        return match ($this->type) {
            'invoice_paid' => 'Pembayaran Invoice',
            'referral'     => 'Referral',
            'bonus'        => 'Bonus',
            'manual'       => 'Manual',
            default        => ucfirst($this->type),
        };
    }

    public function getTypeBadgeClass(): string
    {
        return match ($this->type) {
            'invoice_paid' => 'bg-blue-100 text-blue-700',
            'referral'     => 'bg-purple-100 text-purple-700',
            'bonus'        => 'bg-yellow-100 text-yellow-700',
            default        => 'bg-gray-100 text-gray-600',
        };
    }
}
