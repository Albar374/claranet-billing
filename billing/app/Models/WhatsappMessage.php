<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WhatsappMessage extends Model
{
    protected $connection = 'mysql'; // shared A & B
    protected $table = 'whatsapp_messages';

    protected $fillable = [
        'conversation_id', 'contact_id', 'wa_message_id', 'direction', 'type',
        'content', 'media_url', 'media_mime_type', 'media_caption',
        'status', 'error_message', 'raw_payload', 'sent_by', 'sent_at',
    ];

    protected $casts = [
        'raw_payload' => 'array',
        'sent_at'     => 'datetime',
    ];

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(WhatsappConversation::class, 'conversation_id');
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(WhatsappContact::class, 'contact_id');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }
}
