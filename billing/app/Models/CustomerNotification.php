<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerNotification extends Model
{
    protected $fillable = ['customer_id','type','title','body','url','read_at'];
    protected $casts    = ['read_at' => 'datetime'];

    public function customer(): BelongsTo { return $this->belongsTo(Customer::class); }

    public function isUnread(): bool { return is_null($this->read_at); }

    public static function unreadCount(int $customerId): int
    {
        return static::where('customer_id', $customerId)->whereNull('read_at')->count();
    }
}
