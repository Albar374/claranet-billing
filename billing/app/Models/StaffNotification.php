<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StaffNotification extends Model
{
    protected $fillable = ['user_id','reseller_id','type','title','body','url','read_at'];
    protected $casts    = ['read_at' => 'datetime'];

    public function user(): BelongsTo { return $this->belongsTo(User::class); }

    public function isUnread(): bool { return is_null($this->read_at); }

    public static function unreadCount(int $userId): int
    {
        return static::where('user_id', $userId)->whereNull('read_at')->count();
    }
}
