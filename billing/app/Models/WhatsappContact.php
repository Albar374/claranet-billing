<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class WhatsappContact extends Model
{
    protected $connection = 'mysql'; // shared A & B
    protected $table = 'whatsapp_contacts';

    protected $fillable = ['wa_number', 'name', 'profile_pic_url', 'customer_id', 'last_message_at'];

    protected $casts = [
        'last_message_at' => 'datetime',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function conversation(): HasOne
    {
        return $this->hasOne(WhatsappConversation::class, 'contact_id')->latestOfMany('last_message_at');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(WhatsappMessage::class, 'contact_id');
    }

    public function displayName(): string
    {
        return $this->name ?: ($this->customer?->name ?: $this->wa_number);
    }
}
