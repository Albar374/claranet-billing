<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AiChatSession extends Model
{
    // Riwayat chat AI bersifat global per-admin (User di-pin ke mysql) → pin ke mysql.
    protected $connection = 'mysql';
    protected $fillable = ['user_id', 'title'];

    public function messages(): HasMany
    {
        return $this->hasMany(AiChatMessage::class, 'session_id')->orderBy('id');
    }
}
