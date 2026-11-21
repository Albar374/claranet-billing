<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PointLog extends Model
{
    protected $fillable = ['user_id', 'pointable_type', 'pointable_id', 'ticket_type', 'points', 'description'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function pointable()
    {
        return $this->morphTo();
    }

    public static function award(User $user, Model $source, string $type, int $points, string $desc = ''): void
    {
        if ($points <= 0) return;
        static::create([
            'user_id'        => $user->id,
            'pointable_type' => get_class($source),
            'pointable_id'   => $source->id,
            'ticket_type'    => $type,
            'points'         => $points,
            'description'    => $desc,
        ]);
    }

    public static function totalForUser(int $userId): int
    {
        return (int) static::where('user_id', $userId)->sum('points');
    }
}
