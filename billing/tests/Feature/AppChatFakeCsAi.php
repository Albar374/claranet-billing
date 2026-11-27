<?php

namespace Tests\Feature;

use App\Models\WhatsappConversation;
use App\Services\CsAiService;

/** CsAiService tiruan untuk tes chat aplikasi (tanpa Mockery): dipasang lewat $this->instance(). */
class AppChatFakeCsAi extends CsAiService
{
    public int $calls = 0;
    public ?int $lastCustomerId = null;

    public function __construct(private ?array $reply = ['text' => 'Halo, ini jawaban AI billing.', 'handoff' => false], private bool $on = true)
    {
    }

    public function enabled(): bool
    {
        return $this->on;
    }

    public function generateReply(WhatsappConversation $conversation): ?array
    {
        $this->calls++;
        $contact = $conversation->contact;
        $this->lastCustomerId = $contact && $contact->relationLoaded('customer') ? $contact->getRelation('customer')?->id : null;
        return $this->reply;
    }
}
