<?php

namespace Tests\Feature\Integrasi;

use App\Models\OltDevice;
use App\Services\OltService;

/** OLT tiruan: mencatat apa yang diminta gateway dan menjawab sesuai program. */
class FakeOltService extends OltService
{
    public array $connected = [];
    public array $asked = [];
    public int $disconnects = 0;

    public function __construct(private ?array $zte, private ?array $hsgq) {}

    public function connect(OltDevice $device): bool
    {
        $this->connected[] = ['host' => $device->host, 'connection_type' => $device->connection_type, 'id' => $device->id];
        return $this->zte !== null;
    }

    public function disconnect(): void { $this->disconnects++; }

    public function getLastError(): string { return $this->zte === null ? 'tes: OLT sengaja tidak dihubungi' : ''; }

    public function getOnuPowerAttenuation(string $port, string $ontId): array
    {
        $this->asked[] = ['zte', $port, $ontId];
        return $this->zte ?? ['success' => false, 'message' => 'tes: tidak terhubung'];
    }

    public function getHsgqOnuDetail(OltDevice $device, string $port, string $onuId): array
    {
        $this->asked[] = ['hsgq', $port, $onuId];
        return $this->hsgq ?? ['ok' => false, 'message' => 'tes: HSGQ sengaja tidak dihubungi'];
    }
}
