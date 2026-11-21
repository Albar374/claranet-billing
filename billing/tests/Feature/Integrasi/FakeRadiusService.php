<?php

namespace Tests\Feature\Integrasi;

use App\Services\RadiusService;

/** RADIUS tiruan: selalu aktif, sesi online, dan mencatat username yang diputus. */
class FakeRadiusService extends RadiusService
{
    /** @var string[] */
    public array $kicked = [];

    public function __construct(private int $kickResult = 1, private bool $on = true) {}

    public function enabled(): bool { return $this->on; }

    public function customerSnapshot(?string $username): array
    {
        return ['ok' => true, 'enabled' => true, 'message' => '', 'check' => [], 'reply' => [], 'groups' => [],
                'groupreplies' => [], 'online' => true, 'history' => [], 'monthly' => [],
                'session' => (object) ['acctstarttime' => '2026-10-25 08:00:00', 'framedipaddress' => '10.20.30.40',
                                       'acctupdatetime' => '2026-10-25 09:00:00', 'acctstoptime' => null]];
    }

    public function disconnectUser(?string $username, ?\App\Models\Customer $customer = null): int
    {
        $this->kicked[] = (string) $username;
        return $this->kickResult;
    }
}
