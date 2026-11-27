<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WhatsappConversation extends Model
{
    protected $connection = 'mysql'; // shared A & B (satu gateway melayani dua perusahaan)
    protected $table = 'whatsapp_conversations';

    protected $fillable = ['contact_id', 'session_id', 'status', 'assigned_to', 'ai_enabled', 'ai_handoff_at', 'unread_count', 'last_message_at', 'resolved_at', 'channel', 'customer_id', 'company'];

    protected $casts = [
        'last_message_at' => 'datetime',
        'resolved_at'     => 'datetime',
        'ai_handoff_at'   => 'datetime',
        'ai_enabled'      => 'boolean',
    ];

    public function contact(): BelongsTo
    {
        return $this->belongsTo(WhatsappContact::class, 'contact_id');
    }

    public function assignedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(WhatsappMessage::class, 'conversation_id')->orderBy('created_at');
    }
}
