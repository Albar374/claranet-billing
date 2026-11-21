<?php
namespace App\Services;

use App\Models\OltDevice;

class OltService
{
    private mixed  $connection  = null;
    private string $connType    = '';
    private mixed  $snmpSession = null;
    private string $lastError   = '';
    private ?OltDevice $device  = null;

    /**
     * Pakai socket telnet persisten (pfsockopen) supaya bisa di-reuse antar request
     * pada PHP worker yang sama → tidak login ulang tiap kirim perintah.
     */
    private bool $persistent = false;

    /** port → ifIndex map, built once per service instance from ifDescr walk */
    private array $ifIndexMap = [];

    public function getLastError(): string { return $this->lastError; }

    /** Aktifkan mode persisten (reuse sesi telnet antar request bila masih hidup). */
    public function setPersistent(bool $on = true): void { $this->persistent = $on; }

    /** Return the port→ifIndex map (filled after getPortList() or getOntsByPort() for SNMP). */
    public function getIfIndexMap(): array { return $this->ifIndexMap; }

    /** Inject a pre-built port→ifIndex map (from controller cache) to avoid a re-walk. */
    public function setIfIndexMap(array $map): void { $this->ifIndexMap = $map; }

    /**
     * Walk an SNMP OID and return human-readable text output (for debug terminal).
     */
    public function debugSnmpWalk(string $oid): string
    {
        if (!$this->snmpSession) return 'SNMP session tidak aktif.';
        ['host' => $host, 'community' => $community, 'version' => $version] = $this->snmpSession;

        $raw = $this->snmpWalk($host, $community, $version, $oid);
        if (empty($raw)) return "OID $oid tidak mengembalikan data (kosong atau tidak tersedia di perangkat ini).";

        $lines = ["Walk: $oid", "Baris: " . count($raw), str_repeat('-', 70)];
        foreach ($raw as $k => $v) {
            $lines[] = $k . '  =  ' . $v;
        }
        return implode("\n", $lines);
    }

    // ─── Public connect/disconnect ────────────────────────────────────────────

    public function connect(OltDevice $device): bool
    {
        $connType        = trim((string) ($device->connection_type ?? ''));
        $this->connType  = $connType;
        $this->lastError = '';
        $this->device    = $device;

        // OLT HSGQ (EPON, CLI berbeda dari ZTE) → pakai jalur khusus HSGQ yang
        // membuka koneksinya sendiri di getHsgqInterfaces(). Login ZTE-style di
        // connectTelnet (prompt "Username:") tidak cocok untuk HSGQ.
        if ($connType === 'telnet' && strcasecmp((string) ($device->brand ?? ''), 'HSGQ') === 0) {
            $this->connType = 'hsgq';
            return true; // koneksi nyata dibuka saat getOntList() → getHsgqInterfaces()
        }

        try {
            if ($connType === 'telnet') {
                $ok = $this->connectTelnet($device);
            } elseif ($connType === 'snmp') {
                $ok = $this->connectSnmp($device);
            } elseif ($connType === 'netconf') {
                $ok = $this->connectNetconf($device);
            } else {
                $this->lastError = 'Tipe koneksi tidak dikenali: [' . $connType . ']';
                $ok = false;
            }

            if ($ok) $device->update(['last_connected' => now()]);
            return $ok;
        } catch (\Throwable $e) {
            $this->lastError = $e->getMessage();
            return false;
        }
    }

    public function disconnect(): void
    {
        if ($this->connection) {
            if ($this->connType === 'telnet') {
                // Mode persisten: JANGAN exit/close — biarkan socket di pool agar
                // request berikutnya (worker sama) bisa reuse tanpa login lagi.
                if ($this->persistent) {
                    $this->drainTelnet($this->connection); // bersihkan sisa output
                    $this->connection = null;
                    return;
                }
                @fputs($this->connection, "exit\n");
                @fclose($this->connection);
            } elseif ($this->connType === 'netconf') {
                $this->sendNetconfRpc('<close-session/>');
                @fclose($this->connection);
            }
            $this->connection = null;
        }
    }

    // ─── Card / Board info ────────────────────────────────────────────────────

    public function getCards(): array
    {
        return match ($this->connType) {
            'telnet' => $this->getCardsTelnet(),
            'snmp'   => $this->getCardsSnmp(),
            default  => [],
        };
    }

    private function getCardsTelnet(): array
    {
        $output = $this->sendCommand('show card');
        $cards  = [];

        // ZTE format: SHELF  SLOT  CARDTYPE  HARDVER  SOFTVER  STATUS
        preg_match_all(
            '/^\s*(\d+)\s+(\d+)\s+([A-Z]{2,})\s+\S+\s+\S+\s+(\w+)/m',
            $output, $matches, PREG_SET_ORDER
        );
        foreach ($matches as $m) {
            $cards[] = [
                'shelf'  => (int) $m[1],
                'slot'   => (int) $m[2],
                'type'   => strtoupper($m[3]),
                'status' => strtoupper($m[4]),
                'ports'  => $this->cardPortCount($m[3]),
            ];
        }
        return $cards;
    }

    private function getCardsSnmp(): array
    {
        if (!$this->snmpSession) return [];

        ['host' => $host, 'community' => $community, 'version' => $version] = $this->snmpSession;

        // Primary: ZTE-AN-CHASSIS-MIB — zxAnCardTable
        // Base: 1.3.6.1.4.1.3902.8.1.1.2.4, indexed by {shelf}.{slot}
        $typeOid    = '1.3.6.1.4.1.3902.8.1.1.2.4.1.4'; // actual type string (e.g. "GTGO")
        $statusOid  = '1.3.6.1.4.1.3902.8.1.1.2.4.1.5'; // oper status
        $portOid    = '1.3.6.1.4.1.3902.8.1.1.2.4.1.7'; // port count
        $activeOid  = '1.3.6.1.4.1.3902.8.1.1.2.4.1.8'; // active port count

        $types      = $this->snmpWalkIndexed($host, $community, $version, $typeOid);
        $statuses   = $this->snmpWalkIndexed($host, $community, $version, $statusOid);
        $portCnts   = $this->snmpWalkIndexed($host, $community, $version, $portOid);
        $activeCnts = $this->snmpWalkIndexed($host, $community, $version, $activeOid);

        // Fallback to alternate OID family if primary empty
        if (empty($types)) {
            $types    = $this->snmpWalkIndexed($host, $community, $version, '1.3.6.1.4.1.3902.1015.1.2.1.1.1.2');
            $statuses = $this->snmpWalkIndexed($host, $community, $version, '1.3.6.1.4.1.3902.1015.1.2.1.1.1.5');
        }

        $cards = [];

        if (!empty($types)) {
            // OperStatus enum: 1=inService, 2=notInService, 3=hwOnline, 4=hwOffline,
            // 5=configuring, 6=configFailed, 7=typeMismatch, 8=deactived, 9=faulty, 11=noPower
            $statusLabels = [
                1 => 'INSERVICE', 2 => 'NOT IN SERVICE', 3 => 'HW ONLINE',
                4 => 'HW OFFLINE', 5 => 'CONFIGURING',   6 => 'CONFIG FAILED',
                7 => 'MISMATCH',  8 => 'DEACTIVATED',    9 => 'FAULTY',
                11 => 'NO POWER',
            ];

            foreach ($types as $idx => $type) {
                $type = trim($type);
                if ($type === '' || $type === '0') continue;

                // idx is "shelf.slot" for card table
                $parts = explode('.', $idx);
                $n     = count($parts);
                $slot  = (int) ($parts[$n - 1] ?? 0);
                $shelf = (int) ($parts[$n - 2] ?? 1);

                $statusVal   = (int) ($statuses[$idx]  ?? 0);
                $portCount   = (int) ($portCnts[$idx]  ?? 0);
                $activeCount = (int) ($activeCnts[$idx] ?? 0);

                $cards[] = [
                    'shelf'        => $shelf,
                    'slot'         => $slot,
                    'type'         => strtoupper($type),
                    'status'       => $statusLabels[$statusVal] ?? 'UNKNOWN',
                    'ports'        => $portCount ?: $this->cardPortCount($type),
                    'active_ports' => $activeCount,
                ];
            }
        } else {
            // Last fallback: ENTITY-MIB (RFC 4133)
            $cards = $this->getCardsEntityMib($host, $community, $version);
        }

        usort($cards, fn($a, $b) => $a['slot'] <=> $b['slot']);
        return $cards;
    }

    private function getCardsEntityMib(string $host, string $community, string $version): array
    {
        $descrOid = '1.3.6.1.2.1.47.1.1.1.1.2'; // entPhysicalDescr
        $classOid = '1.3.6.1.2.1.47.1.1.1.1.5'; // entPhysicalClass (9=module)
        $nameOid  = '1.3.6.1.2.1.47.1.1.1.1.7'; // entPhysicalName

        $descriptions = $this->snmpWalk($host, $community, $version, $descrOid);
        $classes      = $this->snmpWalk($host, $community, $version, $classOid);
        $names        = $this->snmpWalk($host, $community, $version, $nameOid);

        $cards = [];
        foreach ($classes as $oid => $class) {
            if ((int) $class !== 9) continue; // module only

            $descr = trim($descriptions[$oid] ?? '');
            $name  = trim($names[$oid] ?? '');

            // Only GPON / uplink card types
            if (!preg_match('/^(GT[A-Z]+|SCXN|SCXM|PRWG|HUVG|ETGO|ETGH)/i', $descr)) continue;

            preg_match('/slot[- _]?(\d+)/i', $name, $sm);
            $slot = isset($sm[1]) ? (int) $sm[1] : 0;

            $cards[] = [
                'shelf'  => 0,
                'slot'   => $slot,
                'type'   => strtoupper($descr),
                'status' => 'INSERVICE',
                'ports'  => $this->cardPortCount($descr),
            ];
        }
        return $cards;
    }

    /** Known GPON port count per ZTE card type */
    private function cardPortCount(string $type): int
    {
        return match (strtoupper(substr(trim($type), 0, 4))) {
            'GTGH' => 8,
            'GTGO' => 16,
            'GTHE' => 8,
            'GTXH' => 24,
            'ETGO' => 16,
            'ETGH' => 8,
            'HUVG' => 16,
            'GTXS' => 4,
            default => 0,
        };
    }

    // ─── ONT list (normalised output) ─────────────────────────────────────────

    public function getOntList(): array
    {
        return match ($this->connType) {
            'telnet'  => $this->getOntListTelnet(),
            'snmp'    => $this->getOntListSnmp(),
            'netconf' => $this->getOntListNetconf(),
            'hsgq'    => $this->getOntListHsgq(),
            default   => [],
        };
    }

    /**
     * Ambil daftar ONU + enrichment HANYA untuk satu port (cepat & ringan).
     * Dipakai fitur "Sync per port" — tak menyentuh port lain.
     */
    public function getOntListForPort(string $port): array
    {
        if ($this->connType === 'telnet') {
            $onts = $this->getOntsByPortTelnet($port);
            if (!empty($onts)) {
                // enrich loop pakai port unik dari $onts → hanya port ini (SN/RX/nama-port).
                // SNMP name walk SENGAJA DILEWATI: itu walk seluruh OLT (lambat ~20s)
                // dan tak sebanding utk 1 port. Nama pelanggan untuk ONU lama tetap
                // dipertahankan dari DB oleh job; ONU baru namanya terisi saat full sync.
                $onts = $this->enrichTelnetOntsWithSnAndSignal($onts);
            }
            return $onts;
        }
        // Non-telnet (snmp/hsgq): ambil semua lalu saring port (fallback).
        return array_values(array_filter($this->getOntList(), fn($o) => ($o['port'] ?? '') === $port));
    }

    /**
     * Peta MAC perangkat di belakang tiap ONU (READ-ONLY, 1 perintah bulk).
     * ZTE: `show mac dynamic` → baris "MAC vlan Dynamic gpon-onu_{port}:{id} vport".
     * Return ["{port}:{id}" => [MAC, ...]] (MAC dinormalisasi AA:BB:..). Telnet only.
     */
    public function getMacMap(): array
    {
        if ($this->connType !== 'telnet') return [];
        $out = $this->sendCommand('show mac dynamic', 60);
        $map = [];
        // ec0d.9ab5.ee40   1001  Dynamic   gpon-onu_1/3/7:68   vport 1
        if (preg_match_all('/([0-9a-fA-F]{4}\.[0-9a-fA-F]{4}\.[0-9a-fA-F]{4})\s+\S+\s+\S+\s+gpon-onu_([\d\/]+):(\d+)/i', $out, $rows, PREG_SET_ORDER)) {
            foreach ($rows as $r) {
                $mac = $this->normalizeMac($r[1]);
                $key = $r[2] . ':' . $r[3];
                if ($mac === '') continue;
                if (!isset($map[$key])) $map[$key] = [];
                if (!in_array($mac, $map[$key], true)) $map[$key][] = $mac;
            }
        }
        return $map;
    }

    /** Normalisasi MAC ke "AA:BB:CC:DD:EE:FF" dari format ZTE "xxxx.xxxx.xxxx" / lain. */
    private function normalizeMac(string $raw): string
    {
        $hex = strtoupper(preg_replace('/[^0-9a-fA-F]/', '', $raw));
        if (strlen($hex) !== 12) return '';
        return implode(':', str_split($hex, 2));
    }

    /**
     * Sinkronisasi RINGAN: hanya ambil RX power per ONU (untuk loop interval).
     * Jauh lebih cepat daripada getOntList (tak ambil SN/nama/deskripsi/state).
     * Return ["{port}:{id}" => rxDbm].
     */
    public function getOnuRxMap(): array
    {
        return match ($this->connType) {
            'telnet' => $this->getOnuRxMapTelnet(),
            'hsgq'   => $this->getOnuRxMapHsgq(),
            'snmp'   => $this->getOnuRxMapSnmp(),
            default  => [],
        };
    }

    private function getOnuRxMapTelnet(): array
    {
        $map = [];
        foreach ($this->getPortListTelnet() as $port) {
            $rxOut = $this->sendCommand("show pon power onu-rx gpon-olt_{$port}", 20);
            if (preg_match_all('/gpon-onu_[\d\/]+:(\d+)\s+(-?\d+(?:\.\d+)?)\s*\(?dbm/i', $rxOut, $m, PREG_SET_ORDER)) {
                foreach ($m as $r) {
                    $v = (float) $r[2];
                    if ($v <= 10 && $v >= -50) $map[$port . ':' . $r[1]] = round($v, 2);
                }
            }
        }
        return $map;
    }

    private function getOnuRxMapHsgq(): array
    {
        if (!$this->device) return [];
        // Sama seperti getOntListHsgq: telnet HSGQ transien → RX map kosong.
        // Retry singkat supaya sync RX interval tak melewatkan OLT ini.
        $attempts = 2;
        for ($i = 1; $i <= $attempts; $i++) {
            $res = $this->getHsgqInterfaces($this->device);
            $map = [];
            foreach ($this->parseHsgqOptical($res['optical_raw'] ?? '') as $key => $v) {
                // key "port/onu" → "port:onu"
                if ($v['rx'] !== null) $map[str_replace('/', ':', $key)] = $v['rx'];
            }
            if (!empty($map)) return $map;
            if (empty($res['ok']) && !empty($res['error'])) $this->lastError = $res['error'];
            if ($i < $attempts) {
                \Illuminate\Support\Facades\Log::warning("[OltService] HSGQ {$this->device->name}: RX map kosong, ulang ({$i}/{$attempts}) — " . ($this->lastError ?? ''));
                usleep(1200000);
            }
        }
        return [];
    }

    private function getOnuRxMapSnmp(): array
    {
        if (!$this->snmpSession) return [];
        ['host' => $host, 'community' => $community, 'version' => $version] = $this->snmpSession;
        $rx = $this->snmpWalkIndexed($host, $community, $version, '1.3.6.1.4.1.3902.1082.500.20.2.2.2.1.10');
        $map = [];
        foreach ($rx as $idx => $raw) {
            // idx = shelf.slot.port.ontId → port "shelf/slot/port"
            $p = explode('.', $idx);
            if (count($p) < 4) continue;
            $n = count($p);
            $ontId = $p[$n - 1];
            $port  = $p[$n - 4] . '/' . $p[$n - 3] . '/' . $p[$n - 2];
            $val = round((int) $raw * 0.002 - 30.0, 2);
            if ($val <= 10 && $val >= -50) $map[$port . ':' . $ontId] = $val;
        }
        return $map;
    }

    /**
     * Get unique GPON port list that actually have ONTs registered.
     * Much lighter than getOntList() — only returns port names, not full ONT data.
     */
    public function getPortList(): array
    {
        return match ($this->connType) {
            'telnet'  => $this->getPortListTelnet(),
            'snmp'    => $this->getPortListSnmp(),
            'netconf' => $this->getPortListFromOnts($this->getOntListNetconf()),
            default   => [],
        };
    }

    private function getPortListTelnet(): array
    {
        // Run global command — just parse port names, ignore ONT details
        $output = $this->sendCommand('show gpon onu state', 30);
        $ports  = [];

        // Format A: "gpon-onu_1/1/1:1  ..."
        preg_match_all('/gpon-onu_(\d+\/\d+\/\d+):\d+/i', $output, $m);
        foreach ($m[1] as $p) $ports[$p] = true;

        // Format B: "gpon-olt_1/1/1" (per-port header lines)
        preg_match_all('/gpon-olt_(\d+\/\d+\/\d+)/i', $output, $m2);
        foreach ($m2[1] as $p) $ports[$p] = true;

        // Fallback: if empty, derive from cards per-port command headers
        if (empty($ports)) {
            $cards = $this->getCardsTelnet();
            foreach ($cards as $card) {
                if (!preg_match('/^(GT|ET|HU)/i', $card['type'] ?? '')) continue;
                $portCount = $card['ports'] ?: 8;
                $shelf     = $card['shelf'] ?? 1;
                $slot      = $card['slot'];
                for ($p = 1; $p <= $portCount; $p++) {
                    $out = $this->sendCommand("show gpon onu state gpon-olt_{$shelf}/{$slot}/{$p}", 10);
                    // Only include port if it has at least one ONU line
                    if (preg_match('/gpon-onu_|working|offline|los/i', $out)) {
                        $ports["{$shelf}/{$slot}/{$p}"] = true;
                    }
                }
            }
        }

        return $this->sortPorts(array_keys($ports));
    }

    /**
     * Build and cache (in instance property) the port→ifIndex map from ifDescr walk.
     * Subsequent calls within same request are free (no network).
     */
    private function buildIfIndexMap(): array
    {
        if (!empty($this->ifIndexMap)) return $this->ifIndexMap;
        if (!$this->snmpSession) return [];
        ['host' => $host, 'community' => $community, 'version' => $version] = $this->snmpSession;

        $ifDescr = $this->snmpWalk($host, $community, $version, '1.3.6.1.2.1.2.2.1.2');
        $map = [];
        foreach ($ifDescr as $oid => $val) {
            $v = trim(preg_replace('/^\w+:\s*/', '', $val));
            if (preg_match('/gpon-olt[_\-](\d+\/\d+\/\d+)/i', $v, $m)) {
                // OID suffix is the ifIndex (last numeric component)
                $parts   = explode('.', ltrim($oid, '.'));
                $ifIndex = (int) end($parts);
                if ($ifIndex > 0) $map[$m[1]] = $ifIndex;
            }
        }
        $this->ifIndexMap = $map;
        return $map;
    }

    private function getPortListSnmp(): array
    {
        if (!$this->snmpSession) return [];
        ['host' => $host, 'community' => $community, 'version' => $version] = $this->snmpSession;

        // ── Source 1: ifDescr — also builds ifIndex map for later use ─────────
        $ifIndexMap = $this->buildIfIndexMap();
        $ports = array_fill_keys(array_keys($ifIndexMap), true);

        // ── Source 2: ZTE proprietary ONT name OID ────────────────────────────
        // Each entry is like "gpon-onu_1/2/5:3" — extract port part
        if (empty($ports)) {
            $ns    = '1.3.6.1.4.1.3902.1082.500.10.2.3.3.1';
            $names = $this->snmpWalkIndexed($host, $community, $version, "$ns.2");
            foreach ($names as $name) {
                $v = trim(preg_replace('/^\w+:\s*/', '', $name));
                if (preg_match('/gpon-onu[_\-](\d+\/\d+\/\d+):\d+/i', $v, $m)) {
                    $ports[$m[1]] = true;
                }
            }

            // ── Source 3: decode from SNMP index (shelf.slot.port.ontid) ──────
            if (empty($ports)) {
                foreach (array_keys($names) as $idx) {
                    $parts = explode('.', $idx);
                    $n     = count($parts);
                    if ($n >= 4) {
                        $shelf   = (int) $parts[$n - 4];
                        $slot    = (int) $parts[$n - 3];
                        $portNum = (int) $parts[$n - 2];
                        if ($slot > 0 && $portNum > 0) {
                            $ports["{$shelf}/{$slot}/{$portNum}"] = true;
                        }
                    } elseif ($n >= 2 && is_numeric($parts[$n - 2])) {
                        // Encoded ifIndex: bytes TT_SS_LL_PP
                        $ifIndex = (int) $parts[$n - 2];
                        $shelf   = ($ifIndex >> 16) & 0xFF;
                        $slot    = ($ifIndex >> 8)  & 0xFF;
                        $portNum = $ifIndex         & 0xFF;
                        if ($slot > 0 && $portNum > 0) {
                            $ports["{$shelf}/{$slot}/{$portNum}"] = true;
                        }
                    }
                }
            }
        }

        return $this->sortPorts(array_keys($ports));
    }

    private function getPortListFromOnts(array $onts): array
    {
        $ports = [];
        foreach ($onts as $o) {
            if (!empty($o['port'])) $ports[$o['port']] = true;
        }
        return $this->sortPorts(array_keys($ports));
    }

    private function sortPorts(array $ports): array
    {
        usort($ports, function ($a, $b) {
            $pa = array_map('intval', explode('/', $a));
            $pb = array_map('intval', explode('/', $b));
            for ($i = 0; $i < max(count($pa), count($pb)); $i++) {
                $diff = ($pa[$i] ?? 0) - ($pb[$i] ?? 0);
                if ($diff !== 0) return $diff;
            }
            return 0;
        });
        return $ports;
    }

    /**
     * Fetch ONTs for a specific GPON port (e.g. "1/1/1").
     * - Telnet : per-port CLI command → fast (always was)
     * - SNMP   : targeted sub-tree walk per port via ifIndex → much faster than full walk
     * - Netconf: fetches all then filters
     */
    public function getOntsByPort(string $port): array
    {
        return match ($this->connType) {
            'telnet'  => $this->getOntsByPortTelnet($port),
            'snmp'    => $this->getOntsByPortSnmp($port),
            'netconf' => array_values(array_filter($this->getOntListNetconf(), fn($o) => ($o['port'] ?? '') === $port)),
            default   => [],
        };
    }

    /**
     * SNMP per-port targeted walk.
     *
     * ZTE SNMP table for ONTs is indexed by {ifIndex}.{ontId}.
     * Walking the sub-tree "$oid.{ifIndex}" returns only that port's ONTs,
     * avoiding a full-table walk. Typically 4–7 walks instead of 8+ full walks.
     *
     * Signal (Rx/Tx) uses the optical table indexed by {shelf}.{slot}.{port}.{ontId};
     * similarly we walk the prefix "$signal_oid.{shelf}.{slot}.{port}" for targeted results.
     */
    private function getOntsByPortSnmp(string $port): array
    {
        if (!$this->snmpSession) return [];
        ['host' => $host, 'community' => $community, 'version' => $version] = $this->snmpSession;

        // Resolve ifIndex for this port (reuses cached map if already built)
        $ifIndexMap = $this->buildIfIndexMap();
        $ifIndex    = $ifIndexMap[$port] ?? null;

        if ($ifIndex === null) {
            // ifDescr walk produced no result for this port — fall back to full walk + filter
            $result = $this->buildOntList1082($host, $community, $version);
            return array_values(array_filter($result, fn($o) => ($o['port'] ?? '') === $port));
        }

        $ns = '1.3.6.1.4.1.3902.1082.500.10.2.3.3.1';
        $ps = '1.3.6.1.4.1.3902.1082.500.10.2.3.8.1';

        // ── Targeted per-port walks (very fast — only this port's ONTs) ───────
        $names = $this->snmpWalkIndexed($host, $community, $version, "$ns.2.$ifIndex");

        if (empty($names)) {
            // ZTE firmware didn't respond to sub-tree walk — try full walk fallback
            $result = $this->buildOntList1082($host, $community, $version);
            $filtered = array_values(array_filter($result, fn($o) => ($o['port'] ?? '') === $port));
            return $filtered ?: array_values(array_filter(
                $this->buildOntList1012($host, $community, $version),
                fn($o) => ($o['port'] ?? '') === $port
            ));
        }

        $types    = $this->snmpWalkIndexed($host, $community, $version, "$ns.1.$ifIndex");
        $descs    = $this->snmpWalkIndexed($host, $community, $version, "$ns.3.$ifIndex");
        $snValues = $this->snmpWalkIndexed($host, $community, $version, "$ns.9.$ifIndex");

        $phases = $this->snmpWalkIndexed($host, $community, $version, "$ps.4.$ifIndex");
        if (empty($phases)) $phases = $this->snmpWalkIndexed($host, $community, $version, "$ps.3.$ifIndex");
        if (empty($phases)) $phases = $this->snmpWalkIndexed($host, $community, $version, "$ns.5.$ifIndex");

        // ── Signal: optical table indexed by {shelf}.{slot}.{port}.{ontId} ────
        $portParts = array_map('intval', explode('/', $port));
        $optPfx    = implode('.', $portParts); // e.g. "1.1.1"
        $rxPowers    = $this->snmpWalkIndexed($host, $community, $version, "1.3.6.1.4.1.3902.1082.500.20.2.2.2.1.10.$optPfx");
        $txPowers    = $this->snmpWalkIndexed($host, $community, $version, "1.3.6.1.4.1.3902.1082.500.20.2.2.2.1.14.$optPfx");
        $oltRxPowers = $this->snmpWalkIndexed($host, $community, $version, "1.3.6.1.4.1.3902.1082.500.1.2.4.2.1.2.$optPfx");

        $phaseMap = [
            '0' => 'unknown', '1' => 'logging',    '2' => 'los',
            '3' => 'syncMib', '4' => 'working',    '5' => 'dyingGasp',
            '6' => 'authFailed', '7' => 'offline',
        ];

        $onts = [];
        foreach ($names as $idx => $rawName) {
            $name  = trim($rawName);
            // After stripping "$ns.2.$ifIndex" prefix, idx is the ontId (e.g. "1", "2")
            $ontId = (string) (int) explode('.', $idx)[0];

            $phaseRaw = $phases[$idx] ?? $phases[$ontId] ?? null;
            $phase    = $phaseMap[trim((string)($phaseRaw ?? '7'))] ?? 'offline';

            // Optical table stripped of shelf.slot.port prefix → idx is ontId
            $rxRaw    = $rxPowers[$idx]    ?? $rxPowers[$ontId]    ?? null;
            $txRaw    = $txPowers[$idx]    ?? $txPowers[$ontId]    ?? null;
            $oltRxRaw = $oltRxPowers[$idx] ?? $oltRxPowers[$ontId] ?? null;

            $rx    = $rxRaw    !== null ? round((int)$rxRaw    * 0.002 - 30.0, 2) : null;
            $tx    = $txRaw    !== null ? round((int)$txRaw    * 0.002 - 30.0, 2) : null;
            $oltRx = $oltRxRaw !== null ? round((int)$oltRxRaw * 0.002 - 30.0, 2) : null;

            if ($rx    !== null && ($rx    > 10 || $rx    < -50)) $rx    = null;
            if ($tx    !== null && ($tx    > 10 || $tx    < -50)) $tx    = null;
            if ($oltRx !== null && ($oltRx > 10 || $oltRx < -50)) $oltRx = null;

            $snRaw = trim($snValues[$idx] ?? $snValues[$ontId] ?? '');
            $snDec = $this->decodeSn($snRaw);
            $sn    = $this->isValidSn($snDec) ? strtoupper($snDec) : null;

            $onts[] = [
                'name'        => $name ?: "gpon-onu_{$port}:{$ontId}",
                'port'        => $port,
                'id'          => $ontId,
                'sn'          => $sn,
                'type'        => trim($types[$idx] ?? ''),
                'description' => trim($descs[$idx] ?? ''),
                'phase'       => $phase,
                'status'      => $phase === 'working' ? 'online' : 'offline',
                'auth_mode'   => 0,
                'rx_power'    => $rx,
                'tx_power'    => $tx,
                'olt_rx'      => $oltRx,
            ];
        }

        return $onts;
    }

    private function getOntsByPortTelnet(string $port): array
    {
        $out = $this->sendCommand("show gpon onu state gpon-olt_{$port}", 20);
        return $this->parseTelnetOntOutputForPort($out, $port);
    }

    /**
     * Daftar ONU-ID yang SUDAH terpakai di satu port (READ-ONLY) via Telnet,
     * untuk deteksi ONU-ID kosong saat register. Pakai `show gpon onu state
     * gpon-olt_{port}` (output index "1/2/2:1" atau "gpon-onu_..").
     * @return int[] ascending unique
     */
    public function getUsedOnuIds(string $port): array
    {
        if (!$this->isConnected()) return [];
        $out = $this->sendCommand("show gpon onu state gpon-olt_{$port}", 20);
        $ids = [];
        // Cocokkan "{port}:{id}" (dgn/atau tanpa prefix gpon-onu_).
        if (preg_match_all('/(?:gpon-onu_)?[\d\/]+:(\d+)/i', $out, $m)) {
            foreach ($m[1] as $id) $ids[(int) $id] = true;
        }
        $ids = array_keys($ids);
        sort($ids);
        return $ids;
    }

    /**
     * Register (provision) an unconfig ONU on ZTE OLT via Telnet.
     *
     * Urutan perintah lengkap ke OLT:
     *   configure t
     *   interface gpon-olt_{port}
     *   onu {id} type {type} sn {sn}
     *   exit
     *   interface gpon-onu_{port}:{id}
     *   tcont {tcont} profile {profile}
     *   gemport {gemport} tcont {tcont}
     *   service-port {sp} vport {vport} user-vlan {uVlan} vlan {vlan}
     *   name {name}
     *   description {name}
     *   exit
     *   pon-onu-mng gpon-onu_{port}:{id}
     *   service {service} gemport {gemport} vlan {vlan}
     *   wan-ip mode ppp user {pppoeUser} pass {pppoePass} vlan-profile vlan{vlan} host 1
     *   wan-ip ping-response enable traceroute-response enable
     *   exit
     *   wr
     *
     * @param string $pppoeUsername Username PPPoE — kalau kosong, baris wan-ip di-skip
     * @param string $pppoePassword Password PPPoE
     */
    public function registerOnt(
        string $port, string $ontId, string $sn, string $type,
        string $name = '',
        ?int $gemport = null, ?int $servicePort = null,
        ?int $vport = null, ?int $vlan = null, ?int $userVlan = null,
        ?int $tcont = null, string $profile = '', ?int $service = null,
        string $pppoeUsername = '', string $pppoePassword = ''
    ): array {
        $oltIface = "gpon-olt_{$port}";
        $onuIface = "gpon-onu_{$port}:{$ontId}";
        $log      = [];

        $tcontVal   = $tcont       ?? 1;
        $gemportVal = $gemport     ?? 1;
        $spVal      = $servicePort ?? 1;
        $vportVal   = $vport       ?? 1;
        $vlanVal    = $vlan        ?? 100;
        $uVlanVal   = $userVlan    ?? 100;
        $serviceVal = $service     ?? 1;
        $safeName   = $name !== '' ? preg_replace('/[^A-Za-z0-9\-_]/', '-', $name) : '';

        // configure t
        $this->sendCommand('configure t', 5);
        $log[] = 'configure t';

        // interface gpon-olt → daftarkan ONU → exit
        $this->sendCommand("interface {$oltIface}", 10);
        $log[] = "interface {$oltIface}";

        $regCmd = "onu {$ontId} type {$type} sn {$sn}";
        $out1   = $this->sendCommand($regCmd, 15);
        $log[]  = $regCmd . ' → ' . trim($out1);

        $lower1 = strtolower($out1);
        if (str_contains($lower1, 'error') || str_contains($lower1, 'invalid') || str_contains($lower1, 'fail')) {
            return ['success' => false, 'message' => 'Gagal register ONU: ' . trim($out1), 'output' => implode("\n", $log)];
        }

        $this->sendCommand('exit', 5);
        $log[] = 'exit';

        // interface gpon-onu → tcont, gemport, service-port, name → exit
        $this->sendCommand("interface {$onuIface}", 10);
        $log[] = "interface {$onuIface}";

        $cmd = "tcont {$tcontVal} profile {$profile}";
        $log[] = $cmd . ' → ' . trim($this->sendCommand($cmd, 10));

        $cmd = "gemport {$gemportVal} tcont {$tcontVal}";
        $log[] = $cmd . ' → ' . trim($this->sendCommand($cmd, 10));

        $cmd = "service-port {$spVal} vport {$vportVal} user-vlan {$uVlanVal} vlan {$vlanVal}";
        $log[] = $cmd . ' → ' . trim($this->sendCommand($cmd, 10));

        if ($safeName !== '') {
            $cmd = "name {$safeName}";
            $log[] = $cmd . ' → ' . trim($this->sendCommand($cmd, 10));

            $cmd = "description {$safeName}";
            $log[] = $cmd . ' → ' . trim($this->sendCommand($cmd, 10));
        }

        $this->sendCommand('exit', 5);
        $log[] = 'exit';

        // pon-onu-mng → service → wan-ip pppoe → ping/trace → exit
        $this->sendCommand("pon-onu-mng {$onuIface}", 10);
        $log[] = "pon-onu-mng {$onuIface}";

        $cmd = "service {$serviceVal} gemport {$gemportVal} vlan {$vlanVal}";
        $log[] = $cmd . ' → ' . trim($this->sendCommand($cmd, 10));

        // WAN PPPoE config — wajib PPPoE username & password supaya ONU otomatis dial.
        // Kalau kosong (mis. pelanggan static IP atau belum punya kredensial), di-skip.
        $pppoeUsername = trim($pppoeUsername);
        $pppoePassword = trim($pppoePassword);
        if ($pppoeUsername !== '' && $pppoePassword !== '') {
            // Sintaks ZTE ZXAN C320: "wan-ip mode ppp user ... pass ... vlan-profile vlanX host 1".
            // (BUKAN "mode pppoe username ... vlan X" — ditolak %Error 20202 Invalid parameter.)
            $cmd = "wan-ip mode ppp user {$pppoeUsername} pass {$pppoePassword} vlan-profile vlan{$vlanVal} host 1";
            $log[] = $cmd . ' → ' . trim($this->sendCommand($cmd, 15));

            $cmd = "wan-ip ping-response enable traceroute-response enable";
            $log[] = $cmd . ' → ' . trim($this->sendCommand($cmd, 10));
        } else {
            $log[] = '[skip wan-ip pppoe — pppoeUsername/pppoePassword kosong]';
        }

        $this->sendCommand('exit', 5);
        $log[] = 'exit';

        // simpan konfigurasi
        $this->sendCommand('wr', 10);
        $log[] = 'wr';

        return [
            'success' => true,
            'message' => "ONU {$sn} berhasil didaftarkan pada {$oltIface}:{$ontId}.",
            'output'  => implode("\n", $log),
        ];
    }

    /**
     * Get list of unconfig (uncfg) ONUs — connected but not yet provisioned.
     * Returns ['onts' => [...], 'raw' => '...'] so caller can use raw for JS fallback parsing.
     */
    /**
     * Ganti (replace) Serial Number sebuah ONU yang sudah terdaftar, dengan
     * MEMPERTAHANKAN seluruh service config (tcont/gemport/service-port/vlan +
     * OMCI pon-onu-mng: WAN/PPPoE/WLAN/TR069).
     *
     * BUG lama: hanya `no onu {id}` + `onu {id} type {type} sn {newSn}`. Asumsinya
     * service config di `interface gpon-onu_{port}:{id}` persist. Namun di sebagian
     * firmware ZTE, `no onu {id}` IKUT MENGHAPUS config gpon-onu → "banyak yang
     * terhapus". FIX: backup config dulu, lalu restore setelah SN di-rebind.
     *
     * Urutan:
     *   1. getOnuRunningConfig()  → simpan interface + OMCI config
     *   2. configure t → interface gpon-olt_{port} → no onu {id} → onu {id} type sn → end
     *   3. applyOnuConfigLines()  → pulihkan config (idempotent)
     */
    public function replaceOnuSn(string $port, string $ontId, string $newSn, string $type = 'ALL'): array
    {
        if (!$this->isConnected()) {
            return ['success' => false, 'message' => 'Belum terhubung ke OLT.', 'output' => ''];
        }

        $newSn    = strtoupper(trim($newSn));
        $type     = trim($type) !== '' ? trim($type) : 'ALL';
        $oltIface = "gpon-olt_{$port}";
        $log      = [];

        // 1) BACKUP dulu semua konfigurasi ONU (service config di interface gpon-onu:
        //    tcont/gemport/service-port/vlan + OMCI pon-onu-mng: WAN/PPPoE/WLAN/TR069)
        //    SEBELUM SN diganti. Di sebagian firmware ZTE, `no onu {id}` ikut menghapus
        //    service config gpon-onu → jadi kita pulihkan lagi setelah re-bind SN.
        $backup     = $this->getOnuRunningConfig($port, $ontId);
        $ifaceLines = !empty($backup['interface_config']) ? preg_split('/\r?\n/', $backup['interface_config']) : [];
        $omciLines  = !empty($backup['running_config'])   ? preg_split('/\r?\n/', $backup['running_config'])   : [];
        $log[] = 'backup config: ' . count($ifaceLines) . ' baris interface, ' . count($omciLines) . ' baris OMCI';

        // 2) Lepas binding SN lama & bind SN baru ke ONU-ID yang SAMA.
        $this->sendCommand('configure t', 5);                 $log[] = 'configure t';
        $this->sendCommand("interface {$oltIface}", 10);      $log[] = "interface {$oltIface}";

        $out1 = $this->sendCommand("no onu {$ontId}", 15);
        $log[] = "no onu {$ontId} → " . trim($out1);

        $cmd  = "onu {$ontId} type {$type} sn {$newSn}";
        $out2 = $this->sendCommand($cmd, 15);
        $log[] = "{$cmd} → " . trim($out2);

        $this->sendCommand('end', 5);                         $log[] = 'end';

        // Re-bind SN gagal → jangan lanjut restore.
        if (preg_match('/^\s*%|invalid input|unknown command|invalid command|command reject|\berror\b|\bfail/im', $out2)) {
            $this->sendCommand('wr', 10);
            return ['success' => false, 'message' => 'Gagal mengganti SN: ' . trim($out2 ?: $out1), 'output' => implode("\n", $log)];
        }

        // 3) PULIHKAN service config (idempotent — aman walau OLT sebenarnya sudah
        //    mempertahankannya). Ini yang menjamin "hanya SN berubah, konfig lain tetap".
        if ($ifaceLines || $omciLines) {
            $restore = $this->applyOnuConfigLines($port, $ontId, $ifaceLines, $omciLines);
            $log[]   = 'restore config → ' . ($restore['success'] ? 'OK' : 'sebagian ditolak OLT');
            if (!empty($restore['output'])) $log[] = $restore['output'];
        } else {
            // Tidak ada config yang ter-backup → cukup simpan perubahan SN.
            $this->sendCommand('wr', 10);                     $log[] = 'wr';
        }

        return [
            'success' => true,
            'message' => "SN ONU {$ontId} pada {$oltIface} berhasil diganti ke {$newSn}"
                        . (($ifaceLines || $omciLines) ? ' (konfigurasi lama dipulihkan).' : '.'),
            'output'  => implode("\n", $log),
        ];
    }

    /**
     * Konfigurasi ONU (HGU/router mode) via OMCI di context pon-onu-mng (ZTE C300).
     * Hanya mengirim perintah untuk section yang diaktifkan ($cfg). Mengembalikan
     * log perintah + output OLT apa adanya supaya bisa diverifikasi.
     *
     * CATATAN: perintah OMCI ZTE bervariasi antar model/firmware ONU. Anggap
     * best-effort & WAJIB diverifikasi pada perangkat nyata.
     *
     * $cfg key (semua opsional):
     *   pppoe   => ['username','password','vlan']
     *   wan     => ['mode'(dhcp|static),'vlan','ip','mask','gateway']
     *   wlan    => ['ssid','password']
     *   tr069   => ['url','username','password']
     *   remote  => bool (aktifkan akses web/telnet via WAN)
     */
    public function configureOnuOmci(string $port, string $ontId, array $cfg): array
    {
        if (!$this->isConnected()) {
            return ['success' => false, 'message' => 'Belum terhubung ke OLT.', 'commands' => [], 'output' => ''];
        }

        $iface = "gpon-onu_{$port}:{$ontId}";
        $cmds  = [];

        // Bangun daftar perintah sesuai section yang diisi.
        if (!empty($cfg['pppoe']['username'])) {
            $p = $cfg['pppoe'];
            $vlan = $p['vlan'] ?? '';
            // Sintaks ZTE ZXAN C320 (bukan "wan-ip ipv4 mode pppoe username ... password ..."):
            //   wan-ip mode ppp user {user} pass {pass} vlan-profile vlan{vlan} host 1
            $cmds[] = "wan-ip mode ppp user {$p['username']} pass " . ($p['password'] ?? '')
                    . ($vlan !== '' ? " vlan-profile vlan{$vlan}" : '') . " host 1";
            $cmds[] = "wan-ip ping-response enable traceroute-response enable";
        }
        if (!empty($cfg['wan']['mode'])) {
            $w = $cfg['wan'];
            $vlan = $w['vlan'] ?? '';
            if ($w['mode'] === 'dhcp') {
                $cmds[] = "wan-ip mode dhcp" . ($vlan !== '' ? " vlan-profile vlan{$vlan}" : '') . " host 1";
            } elseif ($w['mode'] === 'static') {
                $cmds[] = "wan-ip mode static ip {$w['ip']} mask {$w['mask']} gateway {$w['gateway']}"
                        . ($vlan !== '' ? " vlan-profile vlan{$vlan}" : '') . " host 1";
            }
        }
        if (!empty($cfg['wlan']['ssid'])) {
            $wl = $cfg['wlan'];
            // Bungkus SSID & passphrase dengan kutip — SSID/pass ber-spasi bikin OLT
            // menolak ("Invalid command key word", mis. "TES OMCI" → token "OMCI" tak dikenal).
            $ssid = '"' . str_replace('"', '', $wl['ssid']) . '"';
            $cmds[] = "wifi 1 switch enable";
            $cmds[] = "ssid ctrl 1 name {$ssid} state unlock";
            if (!empty($wl['password'])) {
                $pass = '"' . str_replace('"', '', $wl['password']) . '"';
                $cmds[] = "ssid auth 1 wpa2-psk passphrase {$pass} encrypt-type aes";
            }
        }
        if (!empty($cfg['tr069']['url'])) {
            $t = $cfg['tr069'];
            // Sintaks ZTE ZXAN C320: tr069-mgmt 1 acs {url} validate basic username {u} password {p}
            // (BUKAN acs-url/acs-username/acs-password — ditolak %Error 20201 Invalid command key word.)
            $cmds[] = "tr069-mgmt 1 acs {$t['url']}"
                    . (!empty($t['username']) ? " validate basic username {$t['username']} password " . ($t['password'] ?? '') : '');
            // Periodic inform (detik) — command terpisah supaya tak mengganggu baris di atas.
            if (!empty($t['periodic_inform'])) {
                $cmds[] = "tr069-mgmt 1 periodic-inform enable interval " . (int) $t['periodic_inform'];
            }
        }
        if (!empty($cfg['remote'])) {
            // Izinkan manajemen web/telnet dari sisi WAN.
            $cmds[] = "security-mgmt 1 state enable mode permit ingress-type wan application web";
            $cmds[] = "security-mgmt 2 state enable mode permit ingress-type wan application telnet";
        }

        if (empty($cmds)) {
            return ['success' => false, 'message' => 'Tidak ada konfigurasi untuk dikirim.', 'commands' => [], 'output' => ''];
        }

        $log = [];
        $rawAll = '';
        $hadError = false;

        $this->sendCommand('configure terminal', 5);          $log[] = 'configure terminal';
        $ctxOut = $this->sendCommand("pon-onu-mng {$iface}", 10);
        $log[] = "pon-onu-mng {$iface}";
        $rawAll .= $ctxOut;
        if (preg_match('/error|invalid|fail/i', $ctxOut)) {
            $hadError = true;
        } else {
            foreach ($cmds as $c) {
                $out = $this->sendCommand($c, 12);
                $rawAll .= "\n\$ {$c}\n" . trim($out);
                $log[] = $c;
                if (preg_match('/error|invalid|fail/i', $out)) $hadError = true;
            }
        }
        $this->sendCommand('exit', 5);  $log[] = 'exit';
        $this->sendCommand('wr', 10);   $log[] = 'wr';

        return [
            'success'  => !$hadError,
            'message'  => $hadError ? 'Sebagian/seluruh perintah ditolak OLT — periksa output.' : "Konfigurasi ONU {$iface} terkirim.",
            'commands' => $cmds,
            'output'   => trim($rawAll),
        ];
    }

    public function unregisterOnt(string $port, string $ontId): array
    {
        $oltIface = "gpon-olt_{$port}";
        $log      = [];

        $this->sendCommand('configure t', 5);
        $log[] = 'configure t';

        $this->sendCommand("interface {$oltIface}", 10);
        $log[] = "interface {$oltIface}";

        $cmd  = "no onu {$ontId}";
        $out  = $this->sendCommand($cmd, 15);
        $log[] = $cmd . ' → ' . trim($out);

        $this->sendCommand('exit', 5);
        $log[] = 'exit';

        $this->sendCommand('wr', 10);
        $log[] = 'wr';

        $lower = strtolower($out);
        if (str_contains($lower, 'error') || str_contains($lower, 'invalid') || str_contains($lower, 'fail')) {
            return ['success' => false, 'message' => 'Gagal menghapus ONU: ' . trim($out), 'output' => implode("\n", $log)];
        }

        return [
            'success' => true,
            'message' => "ONU {$ontId} pada {$oltIface} berhasil dihapus.",
            'output'  => implode("\n", $log),
        ];
    }

    /**
     * Cek power & attenuation ONU via Telnet.
     * Perintah: show pon power attenuation gpon-onu_{port}:{ontId}
     *
     * Format output ZTE C320 (tabel dengan baris up/down):
     *   OLT                  ONU              Attenuation
     *   --------------------------------------------------------------------------
     *    up      Rx :-30.686(dbm)      Tx:1.690(dbm)        32.376(dB)
     *    down    Tx :6.921(dbm)        Rx:-28.240(dbm)      35.161(dB)
     *
     * Catatan arah sinyal:
     *   • up   = uplink (ONU → OLT)
     *     - OLT Rx  : sinyal yang diterima OLT dari ONU (upstream)
     *     - ONU Tx  : sinyal yang dikirim ONU ke OLT
     *     - Att     : redaman uplink
     *   • down = downlink (OLT → ONU)
     *     - OLT Tx  : sinyal yang dikirim OLT ke ONU
     *     - ONU Rx  : sinyal yang diterima ONU dari OLT (downstream — INDIKATOR UTAMA kesehatan koneksi)
     *     - Att     : redaman downlink
     */
    public function getOnuPowerAttenuation(string $port, string $ontId): array
    {
        if (!$this->isConnected()) {
            return ['success' => false, 'up' => null, 'down' => null, 'raw' => '', 'message' => 'Belum terhubung ke OLT.'];
        }
        $cmd = "show pon power attenuation gpon-onu_{$port}:{$ontId}";
        $raw = $this->sendCommand($cmd, 15);

        // Pattern: up Rx :{X}(dbm) Tx:{Y}(dbm) {Z}(dB)
        $up = null;
        if (preg_match('/up\s+Rx\s*:?\s*(-?\d+\.?\d+)\s*\(?\s*dbm\s*\)?\s+Tx\s*:?\s*(-?\d+\.?\d+)\s*\(?\s*dbm\s*\)?\s+(\d+\.?\d+)\s*\(?\s*db\s*\)?/i', $raw, $m)) {
            $up = [
                'olt_rx'      => (float) $m[1],
                'onu_tx'      => (float) $m[2],
                'attenuation' => (float) $m[3],
            ];
        }

        // Pattern: down Tx :{X}(dbm) Rx:{Y}(dbm) {Z}(dB)
        $down = null;
        if (preg_match('/down\s+Tx\s*:?\s*(-?\d+\.?\d+)\s*\(?\s*dbm\s*\)?\s+Rx\s*:?\s*(-?\d+\.?\d+)\s*\(?\s*dbm\s*\)?\s+(\d+\.?\d+)\s*\(?\s*db\s*\)?/i', $raw, $m)) {
            $down = [
                'olt_tx'      => (float) $m[1],
                'onu_rx'      => (float) $m[2],
                'attenuation' => (float) $m[3],
            ];
        }

        // Fallback parser untuk format lama (single-row ZTE C300)
        $rxLegacy  = $this->parseDbmFromOutput($raw, ['/optical\s+signal\s+level\s*:\s*(-?\d+\.?\d*)/i']);
        $txLegacy  = $this->parseDbmFromOutput($raw, ['/transmit\s+optical\s+level\s*:\s*(-?\d+\.?\d*)/i']);
        $attLegacy = $this->parseDbmFromOutput($raw, ['/(?:optical\s+signal\s+)?attenuation\s*:?\s*(-?\d+\.?\d*)/i']);
        if (!$up && !$down && ($rxLegacy !== null || $txLegacy !== null)) {
            // Asumsikan format lama: ONU Rx (downstream) + ONU Tx (upstream)
            $down = ['olt_tx' => null, 'onu_rx' => $rxLegacy, 'attenuation' => $attLegacy];
            $up   = ['olt_rx' => null, 'onu_tx' => $txLegacy, 'attenuation' => $attLegacy];
        }

        $hasAny = $up !== null || $down !== null;

        return [
            'success' => $hasAny,
            'up'      => $up,
            'down'    => $down,
            'raw'     => trim($raw),
            'message' => $hasAny ? null : 'OLT tidak mengembalikan data power. ONU mungkin offline atau perintah tidak didukung.',
        ];
    }

    /**
     * Ambil MAC address yang dipelajari di belakang satu ONU via Telnet (READ-ONLY).
     * Perintah ZTE: show mac gpon onu gpon-onu_{port}:{ontId}
     * Output:
     *   Mac address      Vlan  Type      Port                Vc
     *   b053.650a.d34f   1003  Dynamic   gpon-onu_1/2/10:1   vport 1
     * Return array<int, array{mac,vlan,type}> (bisa lebih dari satu device).
     */
    public function getOnuMacAddresses(string $port, string $ontId): array
    {
        if (!$this->isConnected()) return [];
        $raw  = $this->sendCommand("show mac gpon onu gpon-onu_{$port}:{$ontId}", 15);
        $macs = [];
        // MAC format ZTE: xxxx.xxxx.xxxx
        if (preg_match_all('/([0-9a-f]{4}\.[0-9a-f]{4}\.[0-9a-f]{4})\s+(\d+)?\s*(\w+)?/i', $raw, $rows, PREG_SET_ORDER)) {
            foreach ($rows as $r) {
                // Normalisasi ke AA:BB:CC:DD:EE:FF
                $hex = strtolower(preg_replace('/[^0-9a-f]/i', '', $r[1]));
                $norm = strtoupper(implode(':', str_split($hex, 2)));
                $macs[] = [
                    'mac'  => $norm,
                    'vlan' => $r[2] ?? null,
                    'type' => $r[3] ?? null,
                ];
            }
        }
        return $macs;
    }

    /**
     * Ambil info detail satu ONU via Telnet (READ-ONLY).
     * Perintah ZTE: show gpon onu detail-info gpon-onu_{port}:{ontId}
     * Parse field utama: Serial number, Name, Description, ONU Distance, State,
     * Phase state, Online Duration.
     */
    public function getOnuDetailInfo(string $port, string $ontId): array
    {
        if (!$this->isConnected()) return [];
        $raw = $this->sendCommand("show gpon onu detail-info gpon-onu_{$port}:{$ontId}", 20);

        $grab = function (string $label) use ($raw): ?string {
            if (preg_match('/^\s*' . $label . '\s*:\s*(.+?)\s*$/im', $raw, $m)) {
                $v = trim($m[1]);
                return $v !== '' ? $v : null;
            }
            return null;
        };

        $distRaw = $grab('ONU Distance');           // mis. "2732m"
        $distance = null;
        if ($distRaw !== null && preg_match('/(\d+)/', $distRaw, $dm)) {
            $distance = (int) $dm[1];               // meter
        }

        return [
            'name'            => $grab('Name'),
            'serial'          => $grab('Serial number'),
            'type'            => $grab('Type'),
            'description'     => $grab('Description'),
            'state'           => $grab('State'),
            'phase'           => $grab('Phase state'),
            'distance'        => $distance,
            'online_duration' => $grab('Online Duration'),
        ];
    }

    /**
     * Ambil TX power OLT pada satu PON port (READ-ONLY) via Telnet.
     * Perintah ZTE: show interface optical-module-info gpon-olt_{port}
     * Contoh output:
     *   Diagnostic-info:
     *     RxPower        : N/A                      TxPower      : 9.759(dbm)
     *     TxBias-Current : 23.564    (mA)           Laser-Rate   : 25(100Mb/s)
     * Return nilai TxPower (dBm) atau null bila N/A / tak tersedia.
     * Hanya untuk OLT ZTE GPON (HSGQ belum didukung).
     */
    public function getOltPonTxPower(string $port): ?float
    {
        if (!$this->isConnected()) return null;
        $raw = $this->sendCommand("show interface optical-module-info gpon-olt_{$port}", 15);

        // TxPower ada di baris yang sama dgn RxPower; abaikan "TxBias-Current".
        // Cocokkan hanya "TxPower" (bukan "TxBias") lalu ambil angka (bisa "N/A").
        if (preg_match('/\bTxPower\b\s*:\s*(-?\d+(?:\.\d+)?)\s*\(?\s*dbm/i', $raw, $m)) {
            return (float) $m[1];
        }
        return null;
    }

    /**
     * Ambil konfigurasi ONU (READ-ONLY) via Telnet — tidak mengubah apa pun.
     * Perintah ZTE C300:
     *   configure terminal
     *   interface gpon-onu_{port}:{ontId}
     *   show this                                  → konfigurasi interface (tcont/gemport/service-port)
     *   show onu running config gpon-onu_{port}:{ontId}  → running config OMCI (pon-onu-mng)
     *   end
     *
     * Return: ['success', 'interface_config', 'running_config', 'output'(raw)].
     */
    public function getOnuRunningConfig(string $port, string $ontId): array
    {
        if (!$this->isConnected()) {
            return ['success' => false, 'message' => 'Belum terhubung ke OLT.', 'interface_config' => '', 'running_config' => '', 'output' => ''];
        }

        $iface = "gpon-onu_{$port}:{$ontId}";
        $raw   = '';

        $this->sendCommand('configure terminal', 5);
        $this->sendCommand("interface {$iface}", 8);

        $ifaceOut = $this->sendCommand('show this', 15);
        $raw .= $ifaceOut;

        $runOut = $this->sendCommand("show onu running config {$iface}", 20);
        $raw .= "\n" . $runOut;

        // Keluar dari context config (interface → config → enable).
        $this->sendCommand('end', 5);

        // Bersihkan echo perintah & prompt supaya yang tampil hanya isi konfigurasi.
        $clean = function (string $out): string {
            $lines = preg_split('/\r?\n/', $out);
            $keep  = [];
            foreach ($lines as $ln) {
                $t = rtrim($ln);
                if ($t === '') { $keep[] = ''; continue; }
                // Buang baris prompt (mengandung (config...)# ) dan echo perintah show.
                if (preg_match('/\(config[^)]*\)#/', $t)) continue;
                if (preg_match('/^\s*(show this|show onu running config|interface gpon-onu|configure terminal|end)\b/i', $t)) continue;
                $keep[] = $t;
            }
            return trim(implode("\n", $keep), "\n");
        };

        return [
            'success'          => true,
            'interface_config' => $clean($ifaceOut),
            'running_config'   => $clean($runOut),
            'output'           => trim($raw),
        ];
    }

    /**
     * Ambil parameter provisioning ONU (tcont/gemport/service-port/vlan/profile +
     * PPPoE) dari konfigurasi ONU yang SEDANG terpasang (READ-ONLY) — dipakai untuk
     * PRE-FILL form "Pindah PON" (default = data PON lama, admin boleh ubah).
     * Parsing dari `getOnuRunningConfig` (show this + show onu running config).
     * ZTE GPON saja.
     */
    public function getOnuProvisionInfo(string $port, string $ontId): array
    {
        $info = [
            'profile'        => null,
            'tcont'          => null,
            'gemport'        => null,
            'service_port'   => null,
            'vport'          => null,
            'user_vlan'      => null,
            'vlan'           => null,
            'service'        => null,
            'pppoe_username' => null,
            'pppoe_password' => null,
        ];
        if (!$this->isConnected()) return $info;

        $cfg   = $this->getOnuRunningConfig($port, $ontId);
        $iface = (string) ($cfg['interface_config'] ?? '');
        $omci  = (string) ($cfg['running_config'] ?? '');
        $all   = $iface . "\n" . $omci;

        // interface gpon-onu:
        //   tcont {t} profile {profile}
        if (preg_match('/^\s*tcont\s+(\d+)\s+profile\s+(\S+)/im', $iface, $m)) {
            $info['tcont']   = (int) $m[1];
            $info['profile'] = $m[2];
        }
        //   gemport {g} tcont {t}
        if (preg_match('/^\s*gemport\s+(\d+)\s+tcont\s+(\d+)/im', $iface, $m)) {
            $info['gemport'] = (int) $m[1];
            if ($info['tcont'] === null) $info['tcont'] = (int) $m[2];
        }
        //   service-port {sp} vport {vp} user-vlan {uv} vlan {v}
        if (preg_match('/^\s*service-port\s+(\d+)\s+vport\s+(\d+)\s+user-vlan\s+(\d+)\s+vlan\s+(\d+)/im', $iface, $m)) {
            $info['service_port'] = (int) $m[1];
            $info['vport']        = (int) $m[2];
            $info['user_vlan']    = (int) $m[3];
            $info['vlan']         = (int) $m[4];
        }

        // pon-onu-mng:
        //   service {s} gemport {g} vlan {v}
        if (preg_match('/^\s*service\s+(\d+)\s+gemport\s+(\d+)\s+vlan\s+(\d+)/im', $omci, $m)) {
            $info['service'] = (int) $m[1];
            if ($info['gemport'] === null) $info['gemport'] = (int) $m[2];
            if ($info['vlan'] === null)    $info['vlan']    = (int) $m[3];
        }
        //   wan-ip mode ppp user {u} pass {p} vlan-profile vlanX host 1
        if (preg_match('/wan-ip\s+mode\s+ppp\s+user\s+(\S+)\s+pass\s+(\S+)/i', $all, $m)) {
            $info['pppoe_username'] = $m[1];
            $info['pppoe_password'] = $m[2];
        }

        return $info;
    }

    /**
     * Kirim konfigurasi ONU yang sudah diedit ke OLT (CONFIG-CHANGING).
     * Baris interface dikirim di context `interface gpon-onu_{port}:{id}`,
     * baris OMCI dikirim di context `pon-onu-mng gpon-onu_{port}:{id}`, lalu `wr`.
     *
     * Catatan: ini menerapkan baris apa adanya. Menghapus baris di editor TIDAK
     * menghapus config di OLT (ZTE butuh perintah `no ...` eksplisit) — admin harus
     * menulis `no ...` sendiri bila ingin menghapus.
     *
     * @param string[] $ifaceLines Baris di dalam context interface (boleh termasuk header/!, akan dibersihkan)
     * @param string[] $omciLines  Baris di dalam context pon-onu-mng
     */
    public function applyOnuConfigLines(string $port, string $ontId, array $ifaceLines, array $omciLines): array
    {
        if (!$this->isConnected()) {
            return ['success' => false, 'message' => 'Belum terhubung ke OLT.', 'output' => ''];
        }

        $iface = "gpon-onu_{$port}:{$ontId}";

        // Bersihkan: buang header context, tanda "!", baris prompt, whitespace, DAN
        // baris kontrol-navigasi (end/exit/quit/return/configure/wr). Baris navigasi
        // yang ikut terbawa dari dump `show onu running config` BERBAHAYA: kalau ada
        // `end`/`exit` di tengah, context pon-onu-mng keluar lebih awal → sisa baris
        // jalan di context salah lalu `wr` menyimpan config PARSIAL (= "baris terhapus").
        $clean = function (array $lines): array {
            $out = [];
            foreach ($lines as $ln) {
                $t = trim((string) $ln);
                if ($t === '' || $t === '!') continue;
                if (preg_match('/^interface\s+gpon-onu/i', $t)) continue;
                if (preg_match('/^pon-onu-mng\s+gpon-onu/i', $t)) continue;
                if (preg_match('/\(config[^)]*\)#/', $t)) continue;
                // Perintah navigasi context — JANGAN dikirim (method ini atur sendiri
                // enter-context + end + wr). Cegah keluar context di tengah.
                if (preg_match('/^(end|exit|quit|return|wr|write|write\s+memory|configure(\s+terminal)?|conf\s+t)\s*$/i', $t)) continue;
                $out[] = $t;
            }
            return $out;
        };

        $ifaceCmds = $clean($ifaceLines);
        $omciCmds  = $clean($omciLines);

        if (empty($ifaceCmds) && empty($omciCmds)) {
            return ['success' => false, 'message' => 'Tidak ada baris konfigurasi untuk dikirim.', 'output' => ''];
        }

        // Deteksi error ZTE yang SEBENARNYA (baris respons OLT), bukan sekadar kata
        // "error/invalid/fail" yang kebetulan ada di echo perintah yang kita kirim.
        // ZTE membalas dgn "%Error", "% Invalid input", "Invalid command", dll.
        $isOltError = fn (string $out): bool =>
            (bool) preg_match('/^\s*%|invalid input|unknown command|invalid command|command reject|\berror:/im', $out);

        $raw = '';
        $hadError = false;
        $runCtx = function (string $enterCmd, array $cmds) use (&$raw, &$hadError, $isOltError) {
            $ctx = $this->sendCommand($enterCmd, 10);
            $raw .= "\n\$ {$enterCmd}\n" . trim($ctx);
            if ($isOltError($ctx)) { $hadError = true; return; }
            foreach ($cmds as $c) {
                $o = $this->sendCommand($c, 12);
                $raw .= "\n\$ {$c}\n" . trim($o);
                if ($isOltError($o)) $hadError = true;
            }
            $this->sendCommand('exit', 5);
        };

        $this->sendCommand('configure terminal', 5);
        if (!empty($ifaceCmds)) $runCtx("interface {$iface}", $ifaceCmds);
        if (!empty($omciCmds))  $runCtx("pon-onu-mng {$iface}", $omciCmds);
        $this->sendCommand('end', 5);
        $this->sendCommand('wr', 10);

        return [
            'success' => !$hadError,
            'message' => $hadError
                ? 'Sebagian/seluruh perintah ditolak OLT — periksa output.'
                : "Konfigurasi ONU {$iface} tersimpan & terkirim ke OLT.",
            'output'  => trim($raw),
        ];
    }

    /**
     * Reboot ONU via Telnet.
     * Perintah ZTE:
     *   configure t
     *   pon-onu-mng gpon-onu_{port}:{ontId}
     *   reboot
     *   exit
     *
     * Reboot tidak perlu `wr` — bukan perubahan konfigurasi.
     */
    public function rebootOnu(string $port, string $ontId): array
    {
        if (!$this->isConnected()) {
            return ['success' => false, 'message' => 'Belum terhubung ke OLT.', 'output' => ''];
        }

        $onuIface = "gpon-onu_{$port}:{$ontId}";
        $log      = [];

        $this->sendCommand('configure t', 5);
        $log[] = 'configure t';

        $this->sendCommand("pon-onu-mng {$onuIface}", 10);
        $log[] = "pon-onu-mng {$onuIface}";

        $out = $this->sendCommand('reboot', 15);
        $log[] = 'reboot → ' . trim($out);

        $this->sendCommand('exit', 5);
        $log[] = 'exit';

        // Cek error: ZTE biasanya minta konfirmasi atau langsung eksekusi
        $lower = strtolower($out);
        if (str_contains($lower, 'error') || str_contains($lower, 'invalid') || str_contains($lower, 'fail')) {
            return [
                'success' => false,
                'message' => 'Gagal reboot ONU: ' . trim($out),
                'output'  => implode("\n", $log),
            ];
        }

        // Beberapa firmware ZTE minta confirm "Are you sure to reboot? [Y/N]"
        if (preg_match('/are\s+you\s+sure|\[y\/n\]|confirm/i', $out)) {
            $confirmOut = $this->sendCommand('y', 10);
            $log[] = 'y (confirm) → ' . trim($confirmOut);
        }

        return [
            'success' => true,
            'message' => "ONU {$onuIface} sedang reboot. Tunggu 30–60 detik untuk online kembali.",
            'output'  => implode("\n", $log),
        ];
    }

    /**
     * Helper: cari angka dBm/dB di output berdasarkan beberapa pola regex.
     * Return null kalau tidak ditemukan.
     */
    private function parseDbmFromOutput(string $raw, array $patterns): ?float
    {
        foreach ($patterns as $pat) {
            if (preg_match($pat, $raw, $m)) {
                return (float) $m[1];
            }
        }
        return null;
    }

    /**
     * Check apakah sudah connect ke OLT (helper untuk method-method lain).
     */
    public function isConnected(): bool
    {
        return $this->connection !== null && $this->connType !== '';
    }

    public function getUnconfigOntList(): array
    {
        $raw  = $this->sendCommand('show gpon onu uncfg', 30);
        $onts = $this->parseUnconfigOutput($raw, null);

        return ['onts' => $onts, 'raw' => $raw];
    }

    /**
     * Parse output of "show gpon onu uncfg".
     *
     * Actual ZTE C300 format:
     *   OnuIndex                 Sn                  State
     *   -----------------------------------------------------------------
     *   gpon-onu_1/3/7:1         CDTCAFD37957        unknown
     *
     * Also handles per-port fallback:
     *   1                  ZTEGXXXXXXXX   unknown
     */
    private function parseUnconfigOutput(string $output, ?string $portIface): array
    {
        $onts  = [];
        $lines = explode("\n", $output);

        foreach ($lines as $line) {
            $line = trim(str_replace("\r", '', $line));
            if ($line === '') continue;

            // Skip header / separator / prompt lines
            if (preg_match('/^[-=]+$/', $line))                          continue;
            if (preg_match('/^\s*(OnuIndex|ONU|Onu|SN|Sn|Index|State)/i', $line)) continue;
            if (preg_match('/#/', $line))                                continue; // CLI prompt

            // Format: gpon-onu_1/3/7:1   CDTCAFD37957   unknown
            if (preg_match('/gpon-onu_([\d\/\\\\]+):(\d+)\s+([A-Za-z0-9]{6,})\s*(\S*)/i', $line, $m)) {
                $port  = str_replace('\\', '/', $m[1]);
                $state = strtolower(trim($m[4] ?? 'unknown'));
                $onts[] = [
                    'port'   => $port,
                    'id'     => $m[2],
                    'sn'     => strtoupper($m[3]),
                    'state'  => $state ?: 'unknown',
                    'name'   => "gpon-onu_{$port}:{$m[2]}",
                ];
                continue;
            }

            // Per-port fallback: "  1  CDTCAFD37957  unknown"
            if ($portIface && preg_match('/^\s*(\d+)\s+([A-Za-z0-9]{6,})\s*(\S*)/i', $line, $m)) {
                $state = strtolower(trim($m[3] ?? 'unknown'));
                $onts[] = [
                    'port'   => $portIface,
                    'id'     => $m[1],
                    'sn'     => strtoupper($m[2]),
                    'state'  => $state ?: 'unknown',
                    'name'   => "gpon-onu_{$portIface}:{$m[1]}",
                ];
            }
        }

        return $onts;
    }

    public function getOntDetail(string $port, string $ontId): array
    {
        if ($this->connType === 'telnet') {
            return $this->getOntDetailTelnet($port, $ontId);
        }
        if ($this->connType === 'snmp') {
            return $this->getOntDetailSnmp($port, $ontId);
        }
        return [];
    }

    private function getOntDetailTelnet(string $port, string $ontId): array
    {
        $iface = "gpon-onu_{$port}:{$ontId}";

        // Perintah utama — parse semua field dari output ini.
        $detail = $this->sendCommand("show gpon onu detail-info {$iface}");
        // Fallback signal (kalau detail-info tidak mengandung RX/TX power).
        $signal = $this->sendCommand("show pon power attenuation {$iface}");

        // Helper untuk grep nilai dari blok output "Key : Value"
        $grab = function (string $regex) use ($detail) {
            return preg_match($regex, $detail, $m) ? trim($m[1]) : null;
        };

        // Field umum dari detail-info (kompatibel ZTE/Huawei/Fiberhome)
        $sn          = $grab('/Serial\s+Number\s*:\s*(\S+)/i');
        $phase       = $grab('/Phase\s+state\s*:\s*([^\r\n]+)/i')
                    ?? $grab('/Online\s+state\s*:\s*([^\r\n]+)/i');
        $adminState  = $grab('/Admin\s+state\s*:\s*([^\r\n]+)/i');
        $description = $grab('/Description\s*:\s*([^\r\n]+)/i');
        $distance    = $grab('/(?:ONU\s+)?Distance(?:\(m\))?\s*:\s*([^\r\n]+)/i');
        $uptime      = $grab('/Online\s+duration\s*:\s*([^\r\n]+)/i');
        $authType    = $grab('/Authentic\s+type\s*:\s*([^\r\n]+)/i');
        $type        = $grab('/(?:Equipment\s+ID|Model|ONU\s+type)\s*:\s*([^\r\n]+)/i');
        $temperature = $grab('/Temperature(?:\(C\))?\s*:\s*([\-\d\.]+)/i');
        $voltage     = $grab('/Voltage(?:\(V\))?\s*:\s*([\-\d\.]+)/i');
        $biasCurrent = $grab('/Bias\s+current(?:\(mA\))?\s*:\s*([\-\d\.]+)/i');

        // RX/TX/OLT-RX kadang ada langsung di output detail-info
        $rxPower = null; $txPower = null; $oltRx = null;
        if (preg_match('/(?:ONU\s+)?RxPower(?:\(dBm\))?\s*:\s*([\-\d\.]+)/i', $detail, $m)) $rxPower = (float) $m[1];
        if (preg_match('/TxPower(?:\(dBm\))?\s*:\s*([\-\d\.]+)/i', $detail, $m))            $txPower = (float) $m[1];
        if (preg_match('/OLT\s*RxPower(?:\(dBm\))?\s*:\s*([\-\d\.]+)/i', $detail, $m))      $oltRx   = (float) $m[1];

        // Atenuasi & fallback RX/TX dari `show pon power attenuation`
        $atten = null;
        if (preg_match('/([-\d]+\.\d+)\s+([-\d]+\.\d+)\s+([\d]+\.\d+)\(dB\)/i', $signal, $sm)) {
            $rxPower = $rxPower ?? (float) $sm[1];
            $txPower = $txPower ?? (float) $sm[2];
            $atten   = (float) $sm[3];
        }

        // Tentukan status online/offline dari phase
        $phaseLower = strtolower((string) $phase);
        $status = null;
        if ($phaseLower) {
            $status = (str_contains($phaseLower, 'working') || str_contains($phaseLower, 'online'))
                ? 'online' : 'offline';
        }

        return [
            'raw'          => $detail,
            'port'         => $port,
            'id'           => $ontId,
            'sn'           => $sn,
            'type'         => $type,
            'admin_state'  => $adminState,
            'phase'        => $phase,
            'status'       => $status,
            'description'  => $description,
            'distance'     => $distance,
            'uptime'       => $uptime,
            'auth_type'    => $authType,
            'rx_power'     => $rxPower,
            'tx_power'     => $txPower,
            'olt_rx'       => $oltRx,
            'atten'        => $atten,
            'temperature'  => $temperature,
            'voltage'      => $voltage,
            'bias_current' => $biasCurrent,
        ];
    }

    private function getOntDetailSnmp(string $port, string $ontId): array
    {
        if (!$this->snmpSession) return [];
        ['host' => $host, 'community' => $community, 'version' => $version] = $this->snmpSession;

        $parts      = array_map('intval', explode('/', $port));
        $shelf      = $parts[0] ?? 1;
        $slot       = $parts[1] ?? 0;
        $portNum    = $parts[2] ?? 0;
        $ifIndex    = ($shelf << 16) | ($slot << 8) | $portNum;
        $encodedIdx = "$ifIndex.$ontId";
        // zxAnGponOnuOpticalTable uses plain shelf.slot.port.onu index
        $plainIdx   = "$shelf.$slot.$portNum.$ontId";

        // Try plain index first (correct for optical table), fallback to encoded
        $rxRaw = $this->snmpGet($host, $community, $version,
                     '1.3.6.1.4.1.3902.1082.500.20.2.2.2.1.10.' . $plainIdx)
              ?? $this->snmpGet($host, $community, $version,
                     '1.3.6.1.4.1.3902.1082.500.20.2.2.2.1.10.' . $encodedIdx);
        $txRaw = $this->snmpGet($host, $community, $version,
                     '1.3.6.1.4.1.3902.1082.500.20.2.2.2.1.14.' . $plainIdx)
              ?? $this->snmpGet($host, $community, $version,
                     '1.3.6.1.4.1.3902.1082.500.20.2.2.2.1.14.' . $encodedIdx);

        $rx = is_numeric($rxRaw) ? round((int) $rxRaw * 0.002 - 30.0, 2) : null;
        $tx = is_numeric($txRaw) ? round((int) $txRaw * 0.002 - 30.0, 2) : null;
        if ($rx !== null && ($rx > 10 || $rx < -50)) $rx = null;
        if ($tx !== null && ($tx > 10 || $tx < -50)) $tx = null;

        // Fetch name/sn from config table (uses encoded ifIndex)
        $ns  = '1.3.6.1.4.1.3902.1082.500.10.2.3.3.1';
        $ps  = '1.3.6.1.4.1.3902.1082.500.10.2.3.8.1';
        $sn  = trim($this->snmpGet($host, $community, $version, "$ns.2.$encodedIdx") ?? '');

        $phaseRaw = $this->snmpGet($host, $community, $version, "$ps.4.$encodedIdx")
                 ?? $this->snmpGet($host, $community, $version, "$ps.3.$encodedIdx")
                 ?? '7';
        $phaseMap = ['0'=>'unknown','1'=>'logging','2'=>'los','3'=>'syncMib',
                     '4'=>'working','5'=>'dyingGasp','6'=>'authFailed','7'=>'offline'];
        $phase    = $phaseMap[trim((string) $phaseRaw)] ?? 'offline';

        // Nothing found — let caller fall back to getOntList()
        if ($rx === null && $tx === null && $sn === '') return [];

        return [
            'port'     => $port,
            'id'       => $ontId,
            'sn'       => $sn ?: null,
            'rx_power' => $rx,
            'tx_power' => $tx,
            'olt_rx'   => null,
            'phase'    => $phase,
            'status'   => $phase === 'working' ? 'online' : 'offline',
        ];
    }

    // ─── Telnet ───────────────────────────────────────────────────────────────

    private function connectTelnet(OltDevice $device): bool
    {
        $host = $device->host;
        $port = (int) ($device->port ?: 23);

        if ($this->persistent) {
            // pfsockopen → socket disimpan di pool PHP (per worker) & bisa di-reuse
            // antar request. Key unik per host:port.
            $fp = @pfsockopen($host, $port, $errno, $errstr, 5);
        } else {
            $fp = @fsockopen($host, $port, $errno, $errstr, 5);
        }
        if (!$fp) {
            $this->lastError = "Tidak bisa terhubung ke $host port {$port}: $errstr ($errno)";
            return false;
        }

        $this->connection = $fp;
        stream_set_timeout($fp, 8);

        // ── Reuse sesi persisten yang masih login ───────────────────────────
        if ($this->persistent) {
            // Buang sisa output lama (cegah desync), lalu probe dgn enter.
            $this->drainTelnet($fp);
            // Tulis probe dgn error-suppress; cek apakah write GAGAL (socket mati).
            $writeOk = @fwrite($fp, "\n");
            $probe   = ($writeOk !== false && $writeOk > 0) ? $this->readUntil($fp, ['#', '>', 'Username:', 'Password:', 'login:'], 2) : '';

            // Socket persisten MATI (idle-closed OLT / VTY drop) bila: write gagal,
            // probe kosong, atau EOF. → tutup & buka FRESH supaya tak "broken pipe".
            if ($writeOk === false || $writeOk === 0 || $probe === '' || feof($fp)) {
                @fclose($fp);
                $fp = @fsockopen($host, $port, $errno, $errstr, 5);
                if (!$fp) {
                    $this->lastError = "Tidak bisa terhubung ke $host port {$port}: $errstr ($errno)";
                    return false;
                }
                $this->connection = $fp;
                stream_set_timeout($fp, 8);
                return $this->telnetLogin($fp, $device);
            }

            $atPrompt = (bool) preg_match('/[#>]\s*$/', rtrim($probe));
            $atLogin  = (bool) preg_match('/(Username:|Password:|login:)/i', $probe);
            if ($atPrompt && !$atLogin) {
                // Sesi masih hidup & sudah login → pakai ulang (tanpa login).
                @fwrite($fp, "terminal length 0\n");
                $this->readUntil($fp, ['#', '>'], 3);
                return true;
            }
            // Belum login → login, teruskan hasil probe (hindari tunggu ulang prompt).
            return $this->telnetLogin($fp, $device, $probe);
        }

        return $this->telnetLogin($fp, $device);
    }

    /** Sekuens login telnet ZTE (toleran: cocokkan Username/login & #/>). */
    private function telnetLogin(mixed $fp, OltDevice $device, string $probe = ''): bool
    {
        // Kalau probe sudah menampilkan prompt Username, jangan tunggu lagi.
        if (!preg_match('/(Username:|login:|User:)/i', $probe)) {
            $this->readUntil($fp, ['Username:', 'login:', 'User:']);
        }
        if (@fwrite($fp, $device->username . "\n") === false) {
            $this->lastError = 'Koneksi telnet terputus saat login (socket mati). Coba lagi.';
            return false;
        }
        $this->readUntil($fp, ['Password:', 'password:']);
        @fwrite($fp, $device->password . "\n");

        $resp = $this->readUntil($fp, ['#', '>'], 8);
        if (!preg_match('/[#>]/', $resp)) {
            $this->lastError = 'Login gagal: tidak ada respons prompt dari OLT setelah mengirim password. Periksa username/password.';
            return false;
        }

        if ($device->enable_password) {
            @fwrite($fp, "enable\n");
            $this->readUntil($fp, ['Password:', 'password:']);
            @fwrite($fp, $device->enable_password . "\n");
            $this->readUntil($fp, '#');
        }

        // Disable paging
        @fwrite($fp, "terminal length 0\n");
        $this->readUntil($fp, ['#', '>']);

        return true;
    }

    /** Baca & buang sisa data di socket (non-blocking) untuk cegah desync reuse. */
    private function drainTelnet(mixed $fp): void
    {
        stream_set_blocking($fp, false);
        $end = microtime(true) + 0.3;
        while (microtime(true) < $end) {
            $r = [$fp]; $w = null; $x = null;
            if (@stream_select($r, $w, $x, 0, 100000) > 0) {
                if (@fread($fp, 8192) === '') break;
            } else {
                break;
            }
        }
        stream_set_blocking($fp, true);
    }

    private function getOntListTelnet(): array
    {
        // Try global command first
        $output = $this->sendCommand('show gpon onu state', 30);
        $onts   = $this->parseTelnetOntOutput($output);

        // Fallback: per-port query when global returns nothing or isn't supported
        if (empty($onts)) {
            $onts = $this->getOntListTelnetPerPort();
        }

        // Enrich with SN and signal per-port (one command per port, not per ONU)
        if (!empty($onts)) {
            $onts = $this->enrichTelnetOntsWithSnAndSignal($onts);
            // Nama & deskripsi ONU tidak ada di output telnet (cuma index interface).
            // Ambil dari SNMP (1 walk, cepat) bila OLT punya community → kembalikan
            // nama ONU seperti sebelumnya.
            $onts = $this->enrichNameViaSnmp($onts);
        }

        return $onts;
    }

    /**
     * Lengkapi NAMA & DESKRIPSI ONU via SNMP (READ-ONLY) untuk OLT yang disinkron
     * via telnet — output telnet tak memuat nama ONU, hanya index interface.
     * OID ZTE C300: {ns}.2 = nama, {ns}.3 = deskripsi (index = {ifIndex}.{ontId}).
     */
    private function enrichNameViaSnmp(array $onts): array
    {
        if (empty($onts) || !$this->device) return $onts;
        if (!function_exists('snmpget')) return $onts;

        // Hanya jalan kalau ada yang belum punya nama/deskripsi & ada community.
        $needs = array_filter($onts, fn($o) => empty($o['name']) || empty($o['description']));
        if (empty($needs)) return $onts;
        $community = $this->device->snmp_community;
        if (empty($community)) return $onts;

        $host    = $this->device->host . ':' . ($this->device->snmp_port ?: 161);
        $version = match ($this->device->snmp_version ?? 'v2c') {
            'v1' => '1', 'v3' => '3', default => '2c',
        };
        if ($version === '3') return $onts; // v3 butuh auth params

        $ns    = '1.3.6.1.4.1.3902.1082.500.10.2.3.3.1';
        $names = $this->snmpWalkIndexed($host, $community, $version, "$ns.2");
        if (empty($names)) return $onts;
        $descs = $this->snmpWalkIndexed($host, $community, $version, "$ns.3");

        // Petakan idx SNMP → "shelf/slot/port:ontId".
        $map = [];
        foreach ($names as $idx => $nm) {
            $nm = trim($nm);
            $parts = explode('.', $idx);
            $n     = count($parts);
            if ($n < 2 || !is_numeric($parts[$n - 2])) continue;
            $ontId   = $parts[$n - 1];
            $ifIndex = (int) $parts[$n - 2];
            $port    = (($ifIndex >> 16) & 0xFF) . '/' . (($ifIndex >> 8) & 0xFF) . '/' . ($ifIndex & 0xFF);
            $map[$port . ':' . $ontId] = ['name' => $nm, 'desc' => trim($descs[$idx] ?? '')];
        }
        if (empty($map)) return $onts;

        foreach ($onts as &$o) {
            $key = $o['port'] . ':' . $o['id'];
            if (!isset($map[$key])) continue;
            if (empty($o['name']) && $map[$key]['name'] !== '')        $o['name'] = $map[$key]['name'];
            if (empty($o['description']) && $map[$key]['desc'] !== '')  $o['description'] = $map[$key]['desc'];
        }
        unset($o);

        return $onts;
    }

    /**
     * Fetch SN and RX/TX signal for all ONTs grouped by port.
     * Runs one command per port instead of per-ONU to keep it reasonably fast.
     */
    private function enrichTelnetOntsWithSnAndSignal(array $onts): array
    {
        // Build lookup: "port:id" => index in $onts array
        $lookup = [];
        foreach ($onts as $i => $ont) {
            $lookup[$ont['port'] . ':' . $ont['id']] = $i;
        }

        $ports = array_unique(array_column($onts, 'port'));

        foreach ($ports as $port) {
            // ── Nama PON port dari config OLT ───────────────────────────────────
            // `show running-config interface gpon-olt_{port}` → "name X" / "description X".
            $cfgOut = $this->sendCommand("show running-config interface gpon-olt_{$port}", 15);
            $portName = '';
            if (preg_match('/^\s*name\s+(.+?)\s*$/mi', $cfgOut, $nm)) {
                $portName = trim($nm[1]);
            } elseif (preg_match('/^\s*description\s+(.+?)\s*$/mi', $cfgOut, $dm0)) {
                $portName = trim($dm0[1]);
            }
            if ($portName !== '') {
                foreach ($lookup as $k => $i) {
                    if (str_starts_with($k, $port . ':')) $onts[$i]['port_name'] = $portName;
                }
            }

            // ── SN + Type via baseinfo (paling kompatibel ZTE C300) ─────────────
            // Format: "gpon-onu_1/2/10:1  ALL  sn  SN:CIOT030AD34F  ready"
            //          {index}          {Type} {Mode} {AuthInfo}    {State}
            $baseOut = $this->sendCommand("show gpon onu baseinfo gpon-olt_{$port}", 25);
            preg_match_all('/gpon-onu_[\d\/]+:(\d+)\s+(\S+)\s+\S+\s+SN:([A-Za-z0-9]{6,})/i', $baseOut, $bm, PREG_SET_ORDER);
            foreach ($bm as $row) {
                $key = $port . ':' . $row[1];
                if (isset($lookup[$key])) {
                    $sn = strtoupper(trim($row[3]));
                    if ($this->isValidSn($sn)) $onts[$lookup[$key]]['sn'] = $sn;
                    $type = trim($row[2]);
                    if ($type !== '') $onts[$lookup[$key]]['type'] = $type;
                }
            }

            // ── RX power via onu-rx (kompatibel) ────────────────────────────────
            // Format: "gpon-onu_1/2/10:1   -17.852(dbm)"
            $rxOut = $this->sendCommand("show pon power onu-rx gpon-olt_{$port}", 20);
            preg_match_all('/gpon-onu_[\d\/]+:(\d+)\s+(-?\d+(?:\.\d+)?)\s*\(?dbm/i', $rxOut, $rxm, PREG_SET_ORDER);
            foreach ($rxm as $row) {
                $key = $port . ':' . $row[1];
                if (isset($lookup[$key])) {
                    $rx = (float) $row[2];
                    if ($rx >= -50 && $rx <= 10) $onts[$lookup[$key]]['rx_power'] = round($rx, 2);
                }
            }

            // Cek apakah masih ada ONU di port ini yang SN-nya belum dapat.
            $missingSn = false;
            foreach ($lookup as $k => $i) {
                if (str_starts_with($k, $port . ':') && empty($onts[$i]['sn'])) { $missingSn = true; break; }
            }

            // Fallback SN HANYA bila baseinfo tak memberi SN (hemat round-trip:
            // di firmware yang baseinfo-nya jalan, blok ini dilewati).
            if ($missingSn) {
                $snOut = $this->sendCommand("show gpon onu sn-auth gpon-olt_{$port}", 20);
                preg_match_all('/gpon-onu_[\d\/]+:(\d+)\s+([A-Za-z0-9]{8,})/i', $snOut, $snm, PREG_SET_ORDER);
                foreach ($snm as $row) {
                    $key = $port . ':' . $row[1];
                    if (isset($lookup[$key]) && empty($onts[$lookup[$key]]['sn'])) {
                        $sn = strtoupper(trim($row[2]));
                        if ($this->isValidSn($sn)) $onts[$lookup[$key]]['sn'] = $sn;
                    }
                }
                // Masih kosong → detail-info (paling berat, terakhir).
                $still = false;
                foreach ($lookup as $k => $i) {
                    if (str_starts_with($k, $port . ':') && empty($onts[$i]['sn'])) { $still = true; break; }
                }
                if ($still) {
                    $detailOut = $this->sendCommand("show gpon onu detail-info gpon-olt_{$port}", 30);
                    preg_match_all('/gpon-onu_[\d\/]+:(\d+)\s+([A-Za-z0-9]{8,})/i', $detailOut, $dm, PREG_SET_ORDER);
                    foreach ($dm as $row) {
                        $key = $port . ':' . $row[1];
                        if (isset($lookup[$key]) && empty($onts[$lookup[$key]]['sn'])) {
                            $sn = strtoupper(trim($row[2]));
                            if ($this->isValidSn($sn)) $onts[$lookup[$key]]['sn'] = $sn;
                        }
                    }
                }
            }
            // CATATAN: perintah bulk "show pon power attenuation gpon-olt_{port}"
            // DITOLAK firmware ZTE C300 ini (Invalid input) → dihapus. TX tidak
            // tersedia bulk; ambil per-ONU via tombol Detail saja. RX cukup dari onu-rx.
        }

        return $onts;
    }

    /**
     * Fallback: walk each GPON port individually.
     * Used when "show gpon onu state" (global) is not supported or returns empty.
     */
    private function getOntListTelnetPerPort(): array
    {
        $cards = $this->getCardsTelnet();
        $onts  = [];

        foreach ($cards as $card) {
            // Only GPON line cards
            if (!preg_match('/^(GT|ET|HU)/i', $card['type'])) continue;

            $portCount = $card['ports'] ?: $this->cardPortCount($card['type']);
            if ($portCount === 0) continue;

            $slot  = $card['slot'];
            $shelf = $card['shelf'] ?? 1;

            for ($p = 1; $p <= $portCount; $p++) {
                $portIface = "{$shelf}/{$slot}/{$p}";
                $out       = $this->sendCommand("show gpon onu state gpon-olt_{$portIface}", 15);
                $portOnts  = $this->parseTelnetOntOutputForPort($out, $portIface);
                $onts      = array_merge($onts, $portOnts);
            }
        }

        return $onts;
    }

    /**
     * Parse per-port output where rows may only have ONU ID (not full gpon-onu_ prefix).
     * Handles both formats:
     *   Format A: "gpon-onu_1/1/1:1  enable  enable  working  ok  ok"
     *   Format B: "   1   enable  enable  working  ok  ok"
     */
    private function parseTelnetOntOutputForPort(string $output, string $port): array
    {
        // Pakai parser standar kalau ada prefix gpon-onu_ ATAU format index
        // "{shelf/slot/port}:{id}" (ZTE C300) — keduanya ditangani di sana.
        if (preg_match('/gpon-onu_/i', $output)
            || preg_match('/^\s*\d+\/\d+\/\d+\s*:\s*\d+\s+/m', $output)) {
            return $this->parseTelnetOntOutput($output);
        }

        $onts         = [];
        $phasePattern = 'working|los|logging|syncmib|dyinggasp|authfailed|offline|unknown';

        // Lines with leading whitespace + numeric ONU ID + state columns
        // e.g. "    1   enable   working   ok   noside"
        // e.g. "    1   working  enable    ok   noside"   (phase may be in any column)
        preg_match_all('/^\s+(\d+)\s+(.*)/m', $output, $matches, PREG_SET_ORDER);
        foreach ($matches as $m) {
            $id   = $m[1];
            $rest = strtolower($m[2]);
            // Skip header/separator lines
            if (preg_match('/^[-=\s]+$/', $rest) || preg_match('/id|state|admin/i', $rest)) continue;
            if (!preg_match('/\b(' . $phasePattern . ')\b/', $rest, $pm)) continue;
            $onts[] = $this->buildOntEntry($port, $id, $this->normalizePhase($pm[1]));
        }

        return $onts;
    }

    private function parseTelnetOntOutput(string $output): array
    {
        $onts         = [];
        $phasePattern = 'working|los|logging|syncmib|dyinggasp|authfailed|offline|unknown';

        // ── Format A0 ────────────────────────────────────────────────────────
        // `show gpon onu state` ZTE C300: index "{shelf/slot/port}:{id}" TANPA
        // prefix gpon-onu_, kolom phase di salah satu kolom:
        //   OnuIndex   Admin State  OMCC State  Phase State  Channel
        //   1/2/2:1     enable       enable      working      1(GPON)
        if (!preg_match('/gpon-onu_/i', $output)
            && preg_match('/^\s*\d+\/\d+\/\d+\s*:\s*\d+\s+/m', $output)) {
            preg_match_all('/^\s*(\d+\/\d+\/\d+)\s*:\s*(\d+)\s+(.*)$/im', $output, $lines, PREG_SET_ORDER);
            foreach ($lines as $l) {
                $rest = strtolower($l[3]);
                if (!preg_match('/\b(' . $phasePattern . ')\b/', $rest, $pm)) continue;
                $onts[] = $this->buildOntEntry($l[1], $l[2], $this->normalizePhase($pm[1]));
            }
            if (!empty($onts)) return $onts;
        }

        // ── Format A ─────────────────────────────────────────────────────────
        // "gpon-onu_1/1/1:1  enable  enable  working  ok  ok"
        // Most common on ZTE C300/C320/C600 newer firmware
        if (preg_match('/gpon-onu_\S+:\d+/i', $output)) {
            preg_match_all('/gpon-onu_(\S+):(\d+)(.*)/i', $output, $lines, PREG_SET_ORDER);
            foreach ($lines as $l) {
                $port  = $l[1];
                $id    = $l[2];
                $rest  = strtolower($l[3]);
                $phase = preg_match('/\b(' . $phasePattern . ')\b/', $rest, $pm)
                         ? $this->normalizePhase($pm[1]) : 'offline';
                $onts[] = $this->buildOntEntry($port, $id, $phase);
            }
            return $onts;
        }

        // ── Format B ─────────────────────────────────────────────────────────
        // Port as header line, ONU rows have only ID + state columns
        //   gpon-olt_1/1/1:
        //     1   working   enable   ok   ok
        //     2   los       enable   ok   ok
        //   gpon-olt_1/1/2:
        //     1   working   enable   ok   ok
        if (preg_match('/gpon-olt_[\d\/]+\s*:/i', $output)) {
            $lines   = explode("\n", $output);
            $curPort = null;
            foreach ($lines as $line) {
                // Detect port header: "gpon-olt_1/1/1:" or "gpon-olt_1/1/1: "
                if (preg_match('/gpon-olt_([\d\/]+)\s*:/i', $line, $pm)) {
                    $curPort = $pm[1];
                    continue;
                }
                if ($curPort === null) continue;
                // ONU row: starts with whitespace + digit
                if (!preg_match('/^\s+(\d+)\s+(.*)/m', $line, $m)) continue;
                $id   = $m[1];
                $rest = strtolower($m[2]);
                if (!preg_match('/\b(' . $phasePattern . ')\b/', $rest, $pm2)) continue;
                $onts[] = $this->buildOntEntry($curPort, $id, $this->normalizePhase($pm2[1]));
            }
            return $onts;
        }

        // ── Format C ─────────────────────────────────────────────────────────
        // Tabular format without port info in data lines; phase state in any column
        //   1/1/1  1  enable  working  ok  ok
        //   1/1/1  2  enable  los      ok  ok
        preg_match_all('/^\s*([\d\/]+)\s+(\d+)\s+(.*)/m', $output, $lines, PREG_SET_ORDER);
        foreach ($lines as $l) {
            $port = $l[1];
            $id   = $l[2];
            $rest = strtolower($l[3]);
            if (!preg_match('/\b(' . $phasePattern . ')\b/', $rest, $pm)) continue;
            $onts[] = $this->buildOntEntry($port, $id, $this->normalizePhase($pm[1]));
        }

        return $onts;
    }

    /** Normalize ZTE phase keyword to camelCase */
    private function normalizePhase(string $raw): string
    {
        return match (strtolower($raw)) {
            'dyinggasp'  => 'dyingGasp',
            'authfailed' => 'authFailed',
            'syncmib'    => 'syncMib',
            default      => strtolower($raw),
        };
    }

    /** Build a standard ONT entry array */
    private function buildOntEntry(string $port, string $id, string $phase): array
    {
        return [
            // Nama asli ONU diisi via SNMP (enrichNameViaSnmp); kosongkan dulu —
            // jangan pakai index interface sebagai nama.
            'name'        => '',
            'port'        => $port,
            'port_name'   => '',
            'id'          => $id,
            'sn'          => '',
            'type'        => '',
            'description' => '',
            'phase'       => $phase,
            'status'      => $phase === 'working' ? 'online' : 'offline',
            'auth_mode'   => 0,
            'rx_power'    => null,
            'tx_power'    => null,
            'olt_rx'      => null,
        ];
    }

    public function sendCommand(string $cmd, int $timeout = 15): string
    {
        if (!$this->connection || $this->connType !== 'telnet') return '';
        // @ + cek hasil: kalau write gagal (socket mati di tengah sesi), jangan
        // sampai memunculkan warning "broken pipe" — kembalikan kosong saja.
        if (@fwrite($this->connection, $cmd . "\n") === false) return '';

        $full  = '';
        // Progress-based: tiap kali ketemu --More-- = ada kemajuan, lanjut tanpa
        // dibatasi wall-clock tetap. Pengaman: maksimal banyak halaman.
        $maxPages = 2000;
        for ($i = 0; $i < $maxPages; $i++) {
            $chunk = $this->readUntil($this->connection, ['#', '--More--', '---- More ----'], $timeout);
            // Strip ANSI escape sequences and carriage returns
            $chunk = preg_replace('/\x1b\[[0-9;]*[A-Za-z]/', '', $chunk);
            if (preg_match('/[-]{2,}\s*[Mm]ore\s*[-]{2,}|--More--/i', $chunk)) {
                // Remove the --More-- marker and send space to continue pagination
                $full .= preg_replace('/\s*[-]{2,}\s*[Mm]ore\s*[-]{2,}\s*/i', '', $chunk);
                @fwrite($this->connection, ' ');
            } else {
                $full .= $chunk;
                break;
            }
        }
        return $full;
    }

    private function readUntil(mixed $fp, string|array $until, int $timeout = 10): string
    {
        $needles = (array) $until;
        $buffer  = '';
        // IDLE-BASED: $timeout = berapa detik boleh TANPA data baru sebelum
        // menyerah. Selama data masih mengalir, terus baca (penting untuk output
        // besar spt `show gpon onu state` ribuan ONU — cegah truncation di tengah).
        // $hardCap = batas keras anti-hang walau data terus mengalir.
        $idle     = max(2, $timeout);
        $hardCap  = 300; // detik
        $start    = microtime(true);
        $lastData = microtime(true);
        stream_set_blocking($fp, false);
        while (!feof($fp)) {
            $now = microtime(true);
            if ($now - $lastData >= $idle) break;     // tak ada data baru → selesai
            if ($now - $start    >= $hardCap) break;  // pengaman
            $read = [$fp]; $w = null; $x = null;
            if (@stream_select($read, $w, $x, 0, 300000) > 0) {
                $chunk = @fread($fp, 8192);
                if ($chunk === false) break;
                if ($chunk !== '') {
                    $buffer  .= $chunk;
                    $lastData = microtime(true);       // reset idle setiap ada data
                    foreach ($needles as $needle) {
                        if (str_contains($buffer, $needle)) {
                            stream_set_blocking($fp, true);
                            return $buffer;
                        }
                    }
                }
            }
        }
        stream_set_blocking($fp, true);
        return $buffer;
    }

    // ─── SNMP ─────────────────────────────────────────────────────────────────

    private function connectSnmp(OltDevice $device): bool
    {
        if (!function_exists('snmpget')) {
            $this->lastError = 'PHP SNMP extension tidak aktif. Aktifkan extension=php_snmp di php.ini.';
            return false;
        }

        $host      = $device->host . ':' . ($device->snmp_port ?: 161);
        $community = $device->snmp_community ?: 'public';
        $version   = match ($device->snmp_version ?? 'v2c') {
            'v1'  => '1',
            'v3'  => '3',
            default => '2c',
        };

        // Test connectivity with sysDescr OID
        $oid    = '1.3.6.1.2.1.1.1.0';
        snmp_set_quick_print(true);
        $result = match ($version) {
            '1'     => @snmpget($host, $community, $oid, 3000000, 1),
            '3'     => false, // v3 needs auth params — skip for now
            default => @snmp2_get($host, $community, $oid, 3000000, 1),
        };

        if ($result === false) {
            $this->lastError = "SNMP tidak merespons. Periksa: IP ($device->host), port ($host), community string ($community), dan pastikan SNMP diaktifkan di OLT.";
            return false;
        }

        // Store config for subsequent calls
        $this->snmpSession = compact('host', 'community', 'version');
        $this->connection  = true; // mark as connected
        return true;
    }

    private function getOntListSnmp(): array
    {
        if (!$this->snmpSession) return [];

        ['host' => $host, 'community' => $community, 'version' => $version] = $this->snmpSession;

        // Try primary .1082 family (verified from Check_MK & LibreNMS)
        $result = $this->buildOntList1082($host, $community, $version);
        if (empty($result)) {
            // Fallback: .1012 family (Zabbix LLD templates)
            $result = $this->buildOntList1012($host, $community, $version);
        }

        // Sebagian firmware ZTE C300 TIDAK mengekspos SN & power optik via SNMP →
        // lengkapi SN + RX power lewat Telnet (bulk per port), kalau kredensial
        // telnet tersedia & masih ada data yang kosong. Disimpan ke DB saat sync.
        $result = $this->enrichSnViaTelnet($result);

        return $result;
    }

    /**
     * Lengkapi Serial Number + RX power ONU via Telnet (READ-ONLY) untuk OLT yang
     * tak mengekspos data ini lewat SNMP. Perintah ZTE (bulk per port):
     *   show gpon onu baseinfo gpon-olt_{port}   → gpon-onu_X:id ALL sn SN:CIOT.. ready
     *   show pon power onu-rx gpon-olt_{port}     → gpon-onu_X:id   -17.852(dbm)
     * Memakai socket telnet sendiri (tidak mengganggu sesi SNMP).
     */
    private function enrichSnViaTelnet(array $onts): array
    {
        if (empty($onts) || !$this->device) return $onts;

        // Jalan kalau ada SN kosong ATAU rx_power kosong, & ada kredensial telnet.
        $needs = array_filter($onts, fn($o) => empty($o['sn']) || ($o['rx_power'] ?? null) === null);
        if (empty($needs)) return $onts;
        $host = $this->device->host ?? '';
        $user = $this->device->username ?? '';
        $pass = $this->device->password ?? '';
        if ($host === '' || $user === '' || $pass === '') return $onts;

        $ports = array_values(array_unique(array_column($needs, 'port')));

        $fp = @fsockopen($host, (int) ($this->device->port ?: 23), $errno, $errstr, 6);
        if (!$fp) return $onts;
        stream_set_timeout($fp, 8);

        $read = function (array $needles, int $max = 8) use ($fp): string {
            $buf = ''; $end = time() + $max;
            while (time() < $end) {
                $c = fread($fp, 2048);
                if ($c === '' || $c === false) { usleep(80000); continue; }
                $c = preg_replace('/\xff[\xfb-\xfe]./', '', $c);
                $c = preg_replace('/\x1b\[[0-9;]*[A-Za-z]/', '', $c);
                $buf .= $c;
                foreach ($needles as $n) if (stripos($buf, $n) !== false) return $buf;
            }
            return $buf;
        };
        $cmd = function (string $command, int $max = 20) use ($fp, $read): string {
            fputs($fp, $command . "\n");
            $out = ''; $end = time() + $max;
            while (time() < $end) {
                $chunk = $read(['#', '>', '--More--', '---- More ----'], 8);
                if (preg_match('/--More--|---- More ----/i', $chunk)) {
                    $out .= preg_replace('/--More--|---- More ----/i', '', $chunk);
                    fputs($fp, ' ');
                    continue;
                }
                $out .= $chunk;
                if (preg_match('/[#>]\s*$/', rtrim($chunk))) break;
            }
            return $out;
        };

        try {
            $read(['Username:', 'login:', 'User:'], 8);
            fputs($fp, $user . "\n");
            $read(['Password:', 'password:'], 8);
            fputs($fp, $pass . "\n");
            $prompt = $read(['#', '>'], 8);
            if (!preg_match('/[#>]/', $prompt)) { @fclose($fp); return $onts; }
            $cmd('terminal length 0', 6);

            // Map "{port}:{id}" → SN, Type & RX power dari semua port yang butuh.
            $snMap = [];
            $typeMap = [];
            $rxMap = [];
            foreach ($ports as $port) {
                // SN + Type via baseinfo: gpon-onu_1/2/10:1  ALL  sn  SN:CIOT030AD34F  ready
                $base = $cmd("show gpon onu baseinfo gpon-olt_{$port}", 25);
                if (preg_match_all('/gpon-onu_[\d\/]+:(\d+)\s+(\S+)\s+\S+\s+SN:([A-Za-z0-9]{6,})/i', $base, $rows, PREG_SET_ORDER)) {
                    foreach ($rows as $r) {
                        $snMap[$port . ':' . $r[1]] = strtoupper($r[3]);
                        if (trim($r[2]) !== '') $typeMap[$port . ':' . $r[1]] = trim($r[2]);
                    }
                }
                // RX power (downstream ONU Rx): gpon-onu_1/2/10:1   -17.852(dbm)
                $rxOut = $cmd("show pon power onu-rx gpon-olt_{$port}", 25);
                if (preg_match_all('/gpon-onu_[\d\/]+:(\d+)\s+(-?\d+(?:\.\d+)?)\s*\(?dbm/i', $rxOut, $rrows, PREG_SET_ORDER)) {
                    foreach ($rrows as $r) {
                        $val = (float) $r[2];
                        if ($val <= 10 && $val >= -50) $rxMap[$port . ':' . $r[1]] = round($val, 2);
                    }
                }
            }
            @fputs($fp, "exit\n");
            @fclose($fp);

            foreach ($onts as &$o) {
                $key = $o['port'] . ':' . $o['id'];
                if (empty($o['sn']) && !empty($snMap[$key]))        $o['sn'] = $snMap[$key];
                if (empty($o['type']) && !empty($typeMap[$key]))    $o['type'] = $typeMap[$key];
                if (($o['rx_power'] ?? null) === null && isset($rxMap[$key])) $o['rx_power'] = $rxMap[$key];
            }
            unset($o);
        } catch (\Throwable) {
            @fclose($fp);
        }

        return $onts;
    }

    private function buildOntList1082(string $host, string $community, string $version): array
    {
        // Use snmpWalkIndexed so all tables share the same index key (shelf.slot.port.ontid)
        // regardless of their different base OID prefixes
        $ns = '1.3.6.1.4.1.3902.1082.500.10.2.3.3.1';
        $ps = '1.3.6.1.4.1.3902.1082.500.10.2.3.8.1';

        $names = $this->snmpWalkIndexed($host, $community, $version, "$ns.2");
        if (empty($names)) return [];

        $types       = $this->snmpWalkIndexed($host, $community, $version, "$ns.1");
        $descs       = $this->snmpWalkIndexed($host, $community, $version, "$ns.3");
        $snValues    = $this->snmpWalkIndexed($host, $community, $version, "$ns.9");
        $rxPowers    = $this->snmpWalkIndexed($host, $community, $version, '1.3.6.1.4.1.3902.1082.500.20.2.2.2.1.10');
        $txPowers    = $this->snmpWalkIndexed($host, $community, $version, '1.3.6.1.4.1.3902.1082.500.20.2.2.2.1.14');
        $oltRxPowers = $this->snmpWalkIndexed($host, $community, $version, '1.3.6.1.4.1.3902.1082.500.1.2.4.2.1.2');
        $authModes   = $this->snmpWalkIndexed($host, $community, $version, "$ns.18");

        // Phase/run state — try multiple OIDs (varies by firmware)
        $phases   = $this->snmpWalkIndexed($host, $community, $version, "$ps.4");
        // Fallback 1: phase in different column
        if (empty($phases)) $phases = $this->snmpWalkIndexed($host, $community, $version, "$ps.3");
        // Fallback 2: admin/run state from config table (col 4 = admin state, col 5 = run state)
        if (empty($phases)) $phases = $this->snmpWalkIndexed($host, $community, $version, "$ns.5");

        $phaseMap = [
            '0' => 'unknown', '1' => 'logging', '2' => 'los',
            '3' => 'syncMib', '4' => 'working', '5' => 'dyingGasp',
            '6' => 'authFailed', '7' => 'offline',
        ];

        $onts = [];
        foreach ($names as $idx => $name) {
            $name = trim($name);

            // Flexible index lookup: try exact, then with/without leading segment
            // (ZTE firmware varies: some use 4-part index, others 5-part with leading 0)
            $phaseRaw = $phases[$idx]
                ?? $phases['0.' . $idx]
                ?? $phases[substr($idx, (int) strpos($idx, '.') + 1)]
                ?? null;
            $phase = $phaseMap[trim($phaseRaw ?? '7')] ?? 'offline';

            // Parse "gpon-onu_1/2/5:3" → port="1/2/5", id="3"
            if (preg_match('/gpon-onu_(.+):(\d+)/i', $name, $m)) {
                $port    = $m[1];
                $ontId   = $m[2];
                $pParts  = explode('/', $port);
                $shelf   = (int) ($pParts[0] ?? 0);
                $slot    = (int) ($pParts[1] ?? 0);
                $portNum = (int) ($pParts[2] ?? 0);
            } else {
                // Index format: {ifIndex}.{ontId}
                // ZTE C300 ifIndex encodes shelf/slot/port in bytes: 0xTT_SS_LL_PP
                $parts = explode('.', $idx);
                $n     = count($parts);
                $ontId = $parts[$n - 1] ?? '?';
                if ($n >= 2 && is_numeric($parts[$n - 2])) {
                    $ifIndex = (int) $parts[$n - 2];
                    $shelf   = ($ifIndex >> 16) & 0xFF;
                    $slot    = ($ifIndex >> 8)  & 0xFF;
                    $portNum = $ifIndex         & 0xFF;
                    $port    = "$shelf/$slot/$portNum";
                } else {
                    $port = '?';
                    $shelf = $slot = $portNum = 0;
                }
            }

            // zxAnGponOnuOpticalTable uses plain shelf.slot.port.onu index (e.g. "1.2.5.3")
            // while config table uses encoded {ifIndex}.{ontId} — must try both
            $optIdx = "$shelf.$slot.$portNum.$ontId";

            // Signal: dBm = (raw × 0.002) − 30.0  (verified ZTE formula)
            $rxRaw    = $rxPowers[$optIdx]    ?? $rxPowers[$idx]    ?? null;
            $txRaw    = $txPowers[$optIdx]    ?? $txPowers[$idx]    ?? null;
            $oltRxRaw = $oltRxPowers[$optIdx] ?? $oltRxPowers[$idx] ?? null;
            $rx    = $rxRaw    !== null ? round((int)$rxRaw    * 0.002 - 30.0, 2) : null;
            $tx    = $txRaw    !== null ? round((int)$txRaw    * 0.002 - 30.0, 2) : null;
            $oltRx = $oltRxRaw !== null ? round((int)$oltRxRaw * 0.002 - 30.0, 2) : null;

            // Ignore invalid signal values (65535 or very high = not measured)
            if ($rx !== null    && ($rx > 10 || $rx < -50))    $rx    = null;
            if ($tx !== null    && ($tx > 10 || $tx < -50))    $tx    = null;
            if ($oltRx !== null && ($oltRx > 10 || $oltRx < -50)) $oltRx = null;

            $snRaw = trim($snValues[$idx] ?? '');
            $snDec = $this->decodeSn($snRaw);
            $sn    = $this->isValidSn($snDec) ? strtoupper($snDec) : null;

            $onts[] = [
                'name'        => $name,
                'port'        => $port,
                'id'          => $ontId,
                'sn'          => $sn,
                'type'        => trim($types[$idx] ?? ''),
                'description' => trim($descs[$idx] ?? ''),
                'phase'       => $phase,
                'status'      => $phase === 'working' ? 'online' : 'offline',
                'auth_mode'   => (int) ($authModes[$idx] ?? 0),
                'rx_power'    => $rx,
                'tx_power'    => $tx,
                'olt_rx'      => $oltRx,
            ];
        }

        return $onts;
    }

    private function buildOntList1012(string $host, string $community, string $version): array
    {
        // Walk ONT indices from discovery table
        $indices = $this->snmpWalk($host, $community, $version, '1.3.6.1.4.1.3902.1012.3.28.1.1.2');
        if (empty($indices)) return [];

        $onts = [];
        foreach ($indices as $oid => $name) {
            $parts  = explode('.', trim($oid, '.'));
            $idx    = end($parts);

            $statusRaw = $this->snmpGet($host, $community, $version, "1.3.6.1.4.1.3902.1012.3.28.2.1.2.$idx");
            $status    = (int)$statusRaw === 1 ? 'online' : 'offline';

            // OLT RX: (raw − 10000) × 0.002 − 30
            $oltRxRaw = $this->snmpGet($host, $community, $version, "1.3.6.1.4.1.3902.1012.3.50.12.1.1.14.$idx.1");
            $oltRx    = $oltRxRaw !== null ? round(((int)$oltRxRaw - 10000) * 0.002 - 30.0, 2) : null;

            // OLT TX to ONU: raw × 0.002 − 30
            $oltTxRaw = $this->snmpGet($host, $community, $version, "1.3.6.1.4.1.3902.1012.3.50.12.1.1.10.$idx.1");
            $tx       = $oltTxRaw !== null ? round((int)$oltTxRaw * 0.002 - 30.0, 2) : null;

            $name = trim($name);
            if (preg_match('/gpon-onu_(.+):(\d+)/i', $name, $m)) {
                $port  = $m[1]; $ontId = $m[2];
            } else {
                $port = '?'; $ontId = $idx;
            }

            $onts[] = [
                'name'        => $name,
                'port'        => $port,
                'id'          => $ontId,
                'sn'          => null,
                'type'        => '',
                'description' => '',
                'phase'       => $status === 'online' ? 'working' : 'offline',
                'status'      => $status,
                'auth_mode'   => 0,
                'rx_power'    => null,
                'tx_power'    => $tx,
                'olt_rx'      => $oltRx,
            ];
        }

        return $onts;
    }

    /**
     * Returns true when a string looks like a real ONU serial number.
     * Rejects empty, interface names (contain "/" or ":"), and very short values.
     */
    private function isValidSn(string $value): bool
    {
        if ($value === '' || strlen($value) < 8) return false;
        if (str_contains($value, '/') || str_contains($value, ':')) return false;
        return (bool) preg_match('/^[A-Za-z0-9]{8,}$/', $value);
    }

    /**
     * Decode SN that may be returned as space-separated hex bytes (common in SNMP).
     * E.g. "5a 74 65 47 01 23 45 67" → "ZTEG01234567" (if printable) or hex string.
     */
    private function decodeSn(string $raw): string
    {
        $raw = trim($raw);
        // Hex bytes dari SNMP, mis. "5A 74 65 47 01 23 45 67"
        if (preg_match('/^([0-9a-f]{2}\s*){4,}$/i', $raw)) {
            $hex = preg_replace('/\s+/', '', $raw);

            // Format SN GPON ZTE standar = 8 byte: 4 byte vendor (ASCII, mis. "ZTEG")
            // + 4 byte serial (biner) → "ZTEG" + 8 hex. Byte serial sering non-printable,
            // jadi JANGAN pakai mb_detect_encoding ASCII (gagal & SN ke-drop).
            if (strlen($hex) === 16) {
                $vendor = @hex2bin(substr($hex, 0, 8));   // 4 byte pertama
                if ($vendor !== false && ctype_alnum($vendor)) {
                    return strtoupper($vendor . substr($hex, 8)); // mis. ZTEG01234567
                }
                return strtoupper($hex);
            }

            // Panjang lain: kalau seluruhnya ASCII printable, pakai itu; selain itu hex.
            $decoded = @hex2bin($hex);
            if ($decoded !== false) {
                $printable = preg_replace('/[^\x20-\x7e]/', '', $decoded);
                if (strlen($printable) === strlen($decoded) && strlen($printable) >= 8) {
                    return $printable;
                }
            }
            return strtoupper($hex);
        }
        return $raw;
    }

    private function snmpGet(string $host, string $community, string $version, string $oid): ?string
    {
        $raw = match ($version) {
            '1'     => @snmpget($host, $community, $oid, 2000000, 1),
            default => @snmp2_get($host, $community, $oid, 2000000, 1),
        };
        if ($raw === false) return null;
        return preg_replace('/^\w+:\s*/', '', $raw);
    }

    private function snmpWalk(string $host, string $community, string $version, string $oid): array
    {
        $raw = match ($version) {
            '1'     => @snmprealwalk($host, $community, $oid, 2000000, 1),
            default => @snmp2_real_walk($host, $community, $oid, 2000000, 1),
        };
        if (!$raw) return [];

        $result = [];
        foreach ($raw as $k => $v) {
            // Strip type prefix — termasuk yang ber-hyphen seperti "Hex-STRING:".
            // Regex lama `^\w+:` GAGAL pada "Hex-STRING:" (hyphen memutus \w+),
            // akibatnya SN hex tak terbaca & string biasa tersimpan dgn kutip.
            $v = preg_replace('/^[\w-]+:\s*/', '', $v);
            $v = trim($v);
            // net-snmp membungkus nilai STRING dengan kutip ganda → buang.
            if (strlen($v) >= 2 && $v[0] === '"' && substr($v, -1) === '"') {
                $v = substr($v, 1, -1);
            }
            $result[$k] = $v;
        }
        return $result;
    }

    /**
     * Walk an OID and return results keyed by the index suffix only
     * (strips the base OID prefix so different OID branches share the same index key).
     */
    private function snmpWalkIndexed(string $host, string $community, string $version, string $baseOid): array
    {
        $raw    = $this->snmpWalk($host, $community, $version, $baseOid);
        $base   = rtrim($baseOid, '.');
        $result = [];
        foreach ($raw as $fullOid => $val) {
            $clean = ltrim($fullOid, '.');
            // PHP SNMP may return OID with 'iso.' prefix instead of '1.'
            if (str_starts_with($clean, 'iso.')) {
                $clean = '1.' . substr($clean, 4);
            }
            if (str_starts_with($clean, $base . '.')) {
                $idx = substr($clean, strlen($base) + 1);
            } elseif (str_starts_with($clean, $base)) {
                $idx = ltrim(substr($clean, strlen($base)), '.');
            } else {
                $parts = explode('.', $clean);
                $idx   = implode('.', array_slice($parts, max(0, count($parts) - 2)));
            }
            if ($idx !== '') $result[$idx] = $val;
        }
        return $result;
    }

    // ─── NETCONF ──────────────────────────────────────────────────────────────

    private function connectNetconf(OltDevice $device): bool
    {
        // NETCONF uses SSH as transport (RFC 6242), port 830
        if (!function_exists('ssh2_connect')) {
            $this->lastError = 'PHP SSH2 extension tidak aktif. Install ext-ssh2 untuk NETCONF.';
            return false;
        }

        $port = (int) ($device->netconf_port ?: 830);
        $conn = @ssh2_connect($device->host, $port, [
            'hostkey' => 'ssh-rsa,ssh-dss',
        ]);
        if (!$conn) {
            $this->lastError = "Tidak bisa terhubung SSH ke $device->host:$port untuk NETCONF.";
            return false;
        }

        if (!@ssh2_auth_password($conn, $device->username, $device->password)) {
            $this->lastError = 'Autentikasi SSH gagal. Periksa username dan password.';
            return false;
        }

        // Open NETCONF subsystem
        $channel = @ssh2_exec($conn, 'netconf');
        if (!$channel) {
            $this->lastError = 'Gagal membuka NETCONF subsystem di perangkat.';
            return false;
        }

        stream_set_blocking($channel, true);
        stream_set_timeout($channel, 10);

        // Read hello from server
        $hello = $this->readNetconfMsg($channel);
        if (empty($hello)) {
            $this->lastError = 'Tidak menerima NETCONF hello dari perangkat.';
            return false;
        }

        // Send our hello
        $clientHello = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<hello xmlns="urn:ietf:params:xml:ns:netconf:base:1.0">'
            . '<capabilities><capability>urn:ietf:params:netconf:base:1.0</capability></capabilities>'
            . '</hello>]]>]]>';
        fwrite($channel, $clientHello);

        $this->connection = $channel;
        return true;
    }

    private function sendNetconfRpc(string $rpcBody, int $msgId = 1): string
    {
        if (!$this->connection) return '';
        $rpc = '<?xml version="1.0" encoding="UTF-8"?>'
             . '<rpc xmlns="urn:ietf:params:xml:ns:netconf:base:1.0" message-id="' . $msgId . '">'
             . $rpcBody
             . '</rpc>]]>]]>';
        fwrite($this->connection, $rpc);
        return $this->readNetconfMsg($this->connection);
    }

    private function readNetconfMsg(mixed $channel): string
    {
        $buf = '';
        $end = ']]>]]>';
        while (true) {
            $chunk = @fread($channel, 4096);
            if ($chunk === false || $chunk === '') break;
            $buf .= $chunk;
            if (str_contains($buf, $end)) break;
        }
        return str_replace($end, '', $buf);
    }

    private function getOntListNetconf(): array
    {
        // ZTE NETCONF filter for GPON ONT data
        $filter = '<filter type="subtree">'
                . '<zte-gpon xmlns="http://www.zte.com.cn/zte-vnfm">'
                . '<gpon-olt><olt-port><onu-list/></olt-port></gpon-olt>'
                . '</zte-gpon>'
                . '</filter>';

        $xml = $this->sendNetconfRpc('<get>' . $filter . '</get>');
        if (empty($xml)) return [];

        return $this->parseNetconfOntXml($xml);
    }

    private function parseNetconfOntXml(string $xml): array
    {
        $onts = [];
        try {
            libxml_use_internal_errors(true);
            $dom = new \SimpleXMLElement($xml);
            // Navigate ZTE-specific XML structure — best-effort
            $dom->registerXPathNamespace('nc', 'urn:ietf:params:xml:ns:netconf:base:1.0');

            foreach ($dom->xpath('//*[local-name()="onu"]') as $onu) {
                $onts[] = [
                    'port'        => (string) ($onu->{'olt-port'} ?? ($onu->port ?? '-')),
                    'id'          => (string) ($onu->{'onu-id'} ?? ($onu->id ?? '-')),
                    'sn'          => (string) ($onu->sn ?? ($onu->{'serial-number'} ?? '-')),
                    'description' => (string) ($onu->description ?? ''),
                    'status'      => strtolower((string) ($onu->{'admin-state'} ?? 'offline')) === 'enable' ? 'online' : 'offline',
                    'rx_power'    => isset($onu->{'rx-power'}) ? round((float) $onu->{'rx-power'}, 2) : null,
                ];
            }
        } catch (\Throwable) {}
        return $onts;
    }

    // ═══ HSGQ EPON (Telnet-only) ══════════════════════════════════════════════

    /**
     * ONU list untuk OLT HSGQ → dipakai Monitoring ONU (FetchOnuDataJob).
     * Reuse getHsgqInterfaces() (jalankan "show onu-info all" + parse tabel),
     * lalu petakan kolom tabel ke struktur ont standar.
     * Pencocokan kolom fleksibel (alias) karena header beda antar firmware.
     */
    private function getOntListHsgq(): array
    {
        if (!$this->device) return [];

        // OLT HSGQ hanya melayani SATU sesi telnet & sering lambat mengirim
        // banner/prompt login. Kalau sync lain (interval RX / manual) masih
        // memegang sesi, atau prompt lambat, getHsgqInterfaces bisa gagal /
        // menghasilkan output ter-truncate → 0 ONU. Tanpa retry, sync "diam-diam"
        // melewati OLT ini (tampak "tidak berjalan"). Coba beberapa kali dgn jeda
        // singkat agar sesi lama sempat menutup & prompt lengkap terbaca.
        $attempts = 3;
        for ($i = 1; $i <= $attempts; $i++) {
            $res = $this->getHsgqInterfaces($this->device);

            if (!empty($res['ok'])) {
                // Parse langsung dari raw output `show onu-info all` — lebih andal
                // daripada parser posisi-kolom (kolom data tak sejajar header).
                $onts = $this->parseHsgqOnuInfo($res['raw'] ?? '');
                if (empty($onts)) {
                    // Fallback: mapper berbasis tabel posisi (firmware lain).
                    $onts = $this->mapHsgqRowsToOnts($res['rows'] ?? []);
                }

                if (!empty($onts)) {
                    // Gabungkan RX/TX optik dari `show optical-diag` (key "port/onu").
                    $optical = $this->parseHsgqOptical($res['optical_raw'] ?? '');
                    if (!empty($optical)) {
                        foreach ($onts as &$o) {
                            $key = $o['port'] . '/' . $o['id'];
                            if (isset($optical[$key])) {
                                $o['rx_power'] = $optical[$key]['rx'];
                                $o['tx_power'] = $optical[$key]['tx'];
                            }
                        }
                        unset($o);
                    }
                    return $onts;
                }
                // Login sukses tapi 0 ONU terbaca → kemungkinan output ter-truncate.
                $this->lastError = 'HSGQ: 0 ONU terbaca (output kemungkinan terpotong).';
            } elseif (!empty($res['error'])) {
                $this->lastError = $res['error'];
            }

            if ($i < $attempts) {
                \Illuminate\Support\Facades\Log::warning("[OltService] HSGQ {$this->device->name}: getOntList kosong, ulang ({$i}/{$attempts}) — " . ($this->lastError ?? ''));
                usleep(1500000); // 1.5s: beri waktu sesi telnet lama menutup
            }
        }
        return [];
    }

    /**
     * Parse output `show onu-info all` HSGQ EPON via regex per-baris (READ-ONLY).
     * Format:
     *   PON/ONU  Mac-Address        Status   Auth  Cfg   Reg-time             ONU-Name  ONU-Desc
     *   1/1      00:11:41:12:00:ed  Online   TRUE  TRUE  2026/06/26 06:43:50  ONU01/01  NO-DESCRIPTION
     */
    private function parseHsgqOnuInfo(string $raw): array
    {
        $onts = [];
        foreach (preg_split('/\r?\n/', $raw) as $line) {
            // PON/ONU=port/id, MAC, status; sisanya opsional.
            if (!preg_match('/^\s*(\d+)\s*\/\s*(\d+)\s+([0-9a-fA-F:]{17})\s+(\S+)(.*)$/', $line, $m)) {
                continue;
            }
            $port  = $m[1];
            $onuId = $m[2];
            $mac   = strtoupper($m[3]);
            $online = stripos($m[4], 'online') !== false;
            $rest  = $m[5];

            // ONU-Name & ONU-Desc = dua token terakhir (kalau ada).
            $name = null; $desc = null;
            if (preg_match('/(\S+)\s+(\S+)\s*$/', trim($rest), $nm)) {
                $name = $nm[1];
                $desc = (stripos($nm[2], 'NO-DESCRIPTI') === 0) ? null : $nm[2];
            }

            $onts[] = [
                'name'        => $name ?: "epon-onu_{$port}:{$onuId}",
                'port'        => $port,
                'id'          => $onuId,
                'sn'          => $mac,                       // EPON: identitas = MAC
                'type'        => '',
                'description' => $desc,
                'phase'       => $online ? 'working' : 'offline',
                'status'      => $online ? 'online' : 'offline',
                'auth_mode'   => 0,
                'rx_power'    => null,
                'tx_power'    => null,
                'olt_rx'      => null,
            ];
        }
        return $onts;
    }

    /** Ambil nilai kolom pertama yang header-nya cocok salah satu alias (case-insensitive, contains). */
    private function hsgqCol(array $row, array $aliases): string
    {
        foreach ($row as $header => $value) {
            $h = strtolower(trim((string) $header));
            foreach ($aliases as $a) {
                if ($h !== '' && str_contains($h, strtolower($a))) {
                    return trim((string) $value);
                }
            }
        }
        return '';
    }

    /** Petakan baris tabel HSGQ (assoc header→nilai) ke struktur ont standar. */
    private function mapHsgqRowsToOnts(array $rows): array
    {
        $onts = [];
        foreach ($rows as $row) {
            if (!is_array($row)) continue;

            // Identifier ONU: kolom gabungan "PON/ONU"/"Interface" (mis. "1/3:5",
            // "EPON0/1:5") ATAU port + onu-id/llid terpisah.
            $iface = $this->hsgqCol($row, ['pon/onu', 'interface', 'onu index', 'onu-index', 'port/onu']);
            $port  = '';
            $onuId = '';
            if ($iface !== '' && preg_match('#([\dA-Za-z]+[\d/]*)\s*[:/]\s*(\d+)\s*$#', $iface, $m)) {
                $port  = preg_replace('#^[A-Za-z]+#', '', $m[1]); // buang prefix "EPON"
                $onuId = $m[2];
            } else {
                $port  = $this->hsgqCol($row, ['port', 'pon', 'slot/port', 'interface']);
                $onuId = $this->hsgqCol($row, ['onu-id', 'onu id', 'llid', 'onuid', 'onu']);
            }
            $port  = trim($port);
            $onuId = trim($onuId);
            if ($port === '' || $onuId === '' || !preg_match('/\d/', $onuId)) continue;

            // Status / phase
            $statusRaw = strtolower($this->hsgqCol($row, ['status', 'state', 'online', 'link', 'oper']));
            $online    = (bool) preg_match('/online|up|working|active|normal|ok/', $statusRaw)
                         && !preg_match('/offline|down|los|dying|fail/', $statusRaw);
            $phase     = $online ? 'working' : 'offline';

            // SN / MAC
            $sn = strtoupper($this->hsgqCol($row, ['serial', 'sn', 'mac-address', 'mac address', 'mac', 'vendor-sn']));
            $sn = preg_replace('/[^A-Za-z0-9]/', '', $sn);
            if (strlen($sn) < 8) $sn = null;

            // Optik (buang satuan "dBm" / kurung)
            $rx = $this->hsgqParseDbm($this->hsgqCol($row, ['rxpower', 'rx power', 'rx(dbm)', 'rx ', 'rx-power']));
            $tx = $this->hsgqParseDbm($this->hsgqCol($row, ['txpower', 'tx power', 'tx(dbm)', 'tx ', 'tx-power']));

            $desc = $this->hsgqCol($row, ['description', 'name', 'alias', 'desc']);
            $type = $this->hsgqCol($row, ['model', 'type', 'vendor']);

            $onts[] = [
                'name'        => "epon-onu_{$port}:{$onuId}",
                'port'        => $port,
                'id'          => $onuId,
                'sn'          => $sn,
                'type'        => $type,
                'description' => $desc,
                'phase'       => $phase,
                'status'      => $online ? 'online' : 'offline',
                'auth_mode'   => 0,
                'rx_power'    => $rx,
                'tx_power'    => $tx,
                'olt_rx'      => null,
            ];
        }
        return $onts;
    }

    /** Parse nilai dBm dari teks (mis. "-23.45 dBm", "(-23.45)") → float|null. */
    private function hsgqParseDbm(string $v): ?float
    {
        if ($v === '' || preg_match('/n\/?a|--|null|inf/i', $v)) return null;
        if (preg_match('/-?\d+(?:\.\d+)?/', $v, $m)) {
            $f = (float) $m[0];
            return ($f > 10 || $f < -50) ? null : round($f, 2);
        }
        return null;
    }

    /**
     * Ambil daftar interface dari OLT HSGQ via Telnet.
     * Alur perintah:
     *   en             → masuk enable mode
     *   configure      → masuk config mode
     *   show interface all
     *
     * Return: ['ok' => bool, 'rows' => array<int, array{name,status,vlan,duplex,speed,description}>, 'raw' => string, 'error' => ?string].
     */
    public function getHsgqInterfaces(OltDevice $device): array
    {
        // OLT HSGQ hanya melayani SATU sesi telnet pada satu waktu. Sync interval
        // (RX), sync manual/harian, dan diagnosa bisa jalan bersamaan → sesi kedua
        // menabrak sesi pertama → login gagal / output kacau → "sync tidak jalan".
        // Serialisasikan per host: tunggu sesi lain selesai dulu (best-effort;
        // kalau >45s tak dapat lock, lanjut saja — retry pemanggil menangani sisanya).
        $lock = \Illuminate\Support\Facades\Cache::lock('hsgq-telnet:' . $device->host, 120);
        $held = false;
        try { $held = $lock->block(45); } catch (\Throwable) { $held = false; }
        try {
            return $this->getHsgqInterfacesRaw($device);
        } finally {
            if ($held) { try { $lock->release(); } catch (\Throwable) {} }
        }
    }

    /** Implementasi telnet HSGQ murni (dibungkus lock per host di getHsgqInterfaces). */
    private function getHsgqInterfacesRaw(OltDevice $device): array
    {
        $fp = @fsockopen($device->host, (int) ($device->port ?: 23), $errno, $errstr, 10);
        if (!$fp) {
            return ['ok' => false, 'rows' => [], 'raw' => '', 'error' => "Tidak bisa terhubung ke {$device->host}:" . ($device->port ?: 23) . " — {$errstr} ({$errno})"];
        }
        stream_set_timeout($fp, 10);

        // HSGQ-XE08ID dst butuh CRLF (\r\n) sebagai line terminator, BUKAN \n saja.
        // Tanpa \r, device tidak menganggap input selesai dan input berikutnya akan
        // tersambung di belakang username (bug: "username:rootadmin").
        $EOL = "\r\n";
        $send = fn(string $s) => fputs($fp, $s . $EOL);

        $raw = '';
        try {
            // Banner awal (termasuk IAC Telnet negotiation)
            $banner = $this->readHsgqRaw($fp, 2);
            $raw   .= $this->cleanHsgq($banner);

            // Tunggu prompt login
            $loginPrompt = $this->readHsgqUntil($fp, [
                'login:', 'Login:', 'LOGIN:',
                'username:', 'Username:', 'User Name:', 'User name:', 'User:', 'user:',
                'Name:', 'Account:',
            ], 8);
            $raw .= $this->cleanHsgq($loginPrompt);

            // Kirim username + CRLF
            $send($device->username);

            // HSGQ-XE08ID langsung menampilkan "password:" (lowercase, satu baris dengan
            // username). Tunggu prompt password sampai 10 detik (banyak firmware lambat).
            $passPrompt = $this->readHsgqUntil($fp, [
                'password:', 'Password:', 'PASSWORD:', 'pass:', 'Pass:',
            ], 10);
            $raw .= $this->cleanHsgq($passPrompt);

            $cleanPass = $this->cleanHsgq($passPrompt);
            if (stripos($cleanPass, 'password') === false && stripos($cleanPass, 'pass:') === false) {
                fclose($fp);
                return ['ok' => false, 'rows' => [], 'raw' => $raw, 'error' => 'Prompt password tidak muncul setelah username. Cek koneksi/firmware OLT. Detail di "Raw Telnet Output" di bawah.'];
            }

            // Kirim password + CRLF
            $send($device->password);

            // Tunggu prompt setelah login
            $welcome = $this->readHsgqUntil($fp, ['#', '>', 'login:', 'username:', 'invalid', 'Failed', 'denied', 'incorrect'], 10);
            $raw    .= $this->cleanHsgq($welcome);
            $clean   = $this->cleanHsgq($welcome);

            // Prompt shell (`#`/`>`) = login SUKSES. Jangan menilai gagal dari kata
            // "fail"/"invalid" yang muncul di BANNER pasca-login: HSGQ menampilkan
            // "All user fail login information:" (riwayat gagal login user lain) tepat
            // setelah login berhasil — dulu ini keliru dianggap "Login ditolak" (bug:
            // sync berhenti setelah OLT mencatat 1 kegagalan login). Hanya anggap
            // ditolak bila TIDAK ada prompt DAN ada frasa kegagalan yang spesifik.
            $hasPrompt = str_contains($clean, '#') || str_contains($clean, '>');
            $rejected  = !$hasPrompt && (
                   preg_match('/(login|username)\s*:\s*$/i', trim($clean))
                || preg_match('/login\s+(incorrect|failed)|authentication\s+fail|access\s+denied|permission\s+denied|bad\s+password|password.*(incorrect|wrong)|invalid\s+(login|user(name)?|password)/i', $clean)
            );
            if ($rejected) {
                fclose($fp);
                return ['ok' => false, 'rows' => [], 'raw' => $raw, 'error' => 'Login ditolak OLT (user/password salah). Buka "Raw Telnet Output" di bawah untuk lihat respons asli.'];
            }
            if (!$hasPrompt) {
                fclose($fp);
                return ['ok' => false, 'rows' => [], 'raw' => $raw, 'error' => 'Prompt tidak muncul setelah login (timeout). Cek koneksi & kredensial. Detail di "Raw Telnet Output" di bawah.'];
            }

            // en → enable mode
            $send('en');
            $afterEn = $this->readHsgqUntil($fp, ['#', 'Password:', 'password:'], 6);
            $raw    .= $this->cleanHsgq($afterEn);
            if (preg_match('/[Pp]assword\s*:/', $this->cleanHsgq($afterEn))) {
                $send($device->enable_password ?: $device->password);
                $raw .= $this->cleanHsgq($this->readHsgqUntil($fp, ['#', '>'], 6));
            }

            // configure terminal
            $send('configure');
            $raw .= $this->cleanHsgq($this->readHsgqUntil($fp, ['(config)#', '(config)>', '#', '>'], 6));

            // terminal length 0 (disable paging)
            $send('terminal length 0');
            $raw .= $this->cleanHsgq($this->readHsgqUntil($fp, ['#', '>'], 4));

            // show onu-info all
            $send('show onu-info all');
            $output = '';
            $deadline = time() + 30;
            while (time() < $deadline) {
                $chunk = $this->readHsgqUntil($fp, ['#', '--More--', '---- More ----', 'Press SPACE', 'Press any key'], 10);
                $chunk = $this->cleanHsgq($chunk);
                if (preg_match('/--More--|---- More ----|Press SPACE|Press any key/i', $chunk)) {
                    $output .= preg_replace('/\s*(--More--|---- More ----|Press [^\n]*)\s*/i', '', $chunk);
                    fputs($fp, ' ');
                } else {
                    $output .= $chunk;
                    break;
                }
            }
            $raw .= $output;

            // ── Optik RX/TX EPON: `show optical-diag {port}` per PON port ────────
            // Tabel: PON/ONU Name Mac Temp Volt Bias "Tx power" "Rx power"
            //   1/1 ONU01/01 00:.. 1 °C 3.21 V 0 mA 2.6399 dBm -24.3180 dBm
            $opticalRaw = '';
            $ports = [];
            if (preg_match_all('/^\s*(\d+)\s*\/\s*\d+\s+/m', $output, $pm)) {
                $ports = array_values(array_unique($pm[1]));
            }
            foreach ($ports as $p) {
                $send("show optical-diag {$p}");
                $od = ''; $dl = time() + 20;
                while (time() < $dl) {
                    $chunk = $this->readHsgqUntil($fp, ['#', '--More--', '---- More ----', 'Press SPACE', 'Press any key'], 8);
                    $chunk = $this->cleanHsgq($chunk);
                    if (preg_match('/--More--|---- More ----|Press SPACE|Press any key/i', $chunk)) {
                        $od .= preg_replace('/\s*(--More--|---- More ----|Press [^\n]*)\s*/i', '', $chunk);
                        fputs($fp, ' ');
                    } else { $od .= $chunk; break; }
                }
                $opticalRaw .= "\n" . $od;
            }
            $raw .= $opticalRaw;

            @$send('exit');
            @$send('exit');
        } catch (\Throwable $e) {
            fclose($fp);
            return ['ok' => false, 'rows' => [], 'raw' => $raw, 'error' => 'Telnet error: ' . $e->getMessage()];
        }
        fclose($fp);

        $parsed = $this->parseHsgqTable($output);
        return ['ok' => true, 'rows' => $parsed['rows'], 'headers' => $parsed['headers'],
                'raw' => $raw, 'optical_raw' => $opticalRaw ?? '', 'error' => null];
    }

    /**
     * Detail SATU ONU EPON HSGQ (READ-ONLY) — ringan: login HSGQ lalu hanya
     * `show optical-diag {port}` (1 port), ambil baris ONU yang diminta.
     * Return ['ok'=>bool,'name','mac','rx','tx','status','message'].
     */
    public function getHsgqOnuDetail(OltDevice $device, string $port, string $onuId): array
    {
        // Serialisasikan dgn sync (kunci per host sama) supaya sesi telnet detail
        // tak menabrak sesi sync yang sedang jalan. Best-effort: block singkat
        // (halaman detail interaktif, jangan menggantung lama).
        $lock = \Illuminate\Support\Facades\Cache::lock('hsgq-telnet:' . $device->host, 120);
        $held = false;
        try { $held = $lock->block(20); } catch (\Throwable) { $held = false; }
        try {
            return $this->getHsgqOnuDetailRaw($device, $port, $onuId);
        } finally {
            if ($held) { try { $lock->release(); } catch (\Throwable) {} }
        }
    }

    private function getHsgqOnuDetailRaw(OltDevice $device, string $port, string $onuId): array
    {
        $fp = @fsockopen($device->host, (int) ($device->port ?: 23), $errno, $errstr, 10);
        if (!$fp) {
            return ['ok' => false, 'message' => "Tidak bisa terhubung ke {$device->host} — {$errstr}"];
        }
        stream_set_timeout($fp, 10);
        $EOL  = "\r\n";
        $send = fn(string $s) => fputs($fp, $s . $EOL);

        try {
            $this->readHsgqRaw($fp, 2);
            $this->readHsgqUntil($fp, ['login:', 'Login:', 'username:', 'Username:', 'User:', 'Name:'], 8);
            $send($device->username);
            $pass = $this->cleanHsgq($this->readHsgqUntil($fp, ['password:', 'Password:', 'pass:'], 10));
            if (stripos($pass, 'password') === false && stripos($pass, 'pass:') === false) {
                fclose($fp);
                return ['ok' => false, 'message' => 'Prompt password tidak muncul (cek koneksi/kredensial OLT).'];
            }
            $send($device->password);
            // JANGAN pakai 'fail'/'invalid' sebagai penanda berhenti baca: banner
            // "All user fail login information:" (muncul SETELAH login sukses) akan
            // menghentikan baca sebelum prompt & keliru dianggap login gagal. Baca
            // sampai prompt shell, lalu nilai gagal HANYA bila prompt tak ada.
            $welcome   = $this->cleanHsgq($this->readHsgqUntil($fp, ['#', '>', 'login:', 'username:'], 10));
            $hasPrompt = str_contains($welcome, '#') || str_contains($welcome, '>');
            $rejected  = !$hasPrompt && (
                   preg_match('/(login|username)\s*:\s*$/i', trim($welcome))
                || preg_match('/login\s+(incorrect|failed)|authentication\s+fail|access\s+denied|permission\s+denied|bad\s+password|password.*(incorrect|wrong)|invalid\s+(login|user(name)?|password)/i', $welcome)
            );
            if ($rejected || !$hasPrompt) {
                fclose($fp);
                return ['ok' => false, 'message' => 'Login OLT ditolak (cek user/password).'];
            }

            $send('en');
            $afterEn = $this->cleanHsgq($this->readHsgqUntil($fp, ['#', 'Password:', 'password:'], 6));
            if (preg_match('/[Pp]assword\s*:/', $afterEn)) {
                $send($device->enable_password ?: $device->password);
                $this->readHsgqUntil($fp, ['#', '>'], 6);
            }
            $send('configure');
            $this->readHsgqUntil($fp, ['(config)#', '#', '>'], 6);
            $send('terminal length 0');
            $this->readHsgqUntil($fp, ['#', '>'], 4);

            // PON port = segmen pertama dari "{port}" (HSGQ port = "1","2",..).
            $ponPort = explode('/', $port)[0];
            $send("show optical-diag {$ponPort}");
            $out = ''; $dl = time() + 20;
            while (time() < $dl) {
                $chunk = $this->cleanHsgq($this->readHsgqUntil($fp, ['#', '--More--', '---- More ----', 'Press SPACE', 'Press any key'], 8));
                if (preg_match('/--More--|---- More ----|Press SPACE|Press any key/i', $chunk)) {
                    $out .= preg_replace('/\s*(--More--|---- More ----|Press [^\n]*)\s*/i', '', $chunk);
                    fputs($fp, ' ');
                } else { $out .= $chunk; break; }
            }
            @$send('exit'); @$send('exit');
            fclose($fp);

            // Cari baris ONU: "1/2 ONU01/02 00:11:.. .. 2.6 dBm -24.3 dBm"
            foreach (preg_split('/\r?\n/', $out) as $line) {
                if (!preg_match('/^\s*(\d+)\s*\/\s*(\d+)\s+(\S+)\s+([0-9a-fA-F:]{17}).*?(-?\d+(?:\.\d+)?)\s*dBm\s+(-?\d+(?:\.\d+)?)\s*dBm/i', $line, $m)) {
                    continue;
                }
                if ($m[1] !== (string) $ponPort || $m[2] !== (string) $onuId) continue;
                $tx = (float) $m[5]; $rx = (float) $m[6];
                return [
                    'ok'     => true,
                    'name'   => $m[3],
                    'mac'    => strtoupper($m[4]),
                    'rx'     => ($rx >= -60 && $rx <= 10) ? round($rx, 2) : null,
                    'tx'     => ($tx >= -60 && $tx <= 20) ? round($tx, 2) : null,
                    'status' => null,
                ];
            }
            return ['ok' => false, 'message' => 'ONU tidak ditemukan di output optical-diag (mungkin offline).'];
        } catch (\Throwable $e) {
            @fclose($fp);
            return ['ok' => false, 'message' => 'Telnet error: ' . $e->getMessage()];
        }
    }

    /** Parse `show optical-diag {port}` HSGQ → ["{port}/{onu}" => ['rx'=>..,'tx'=>..]]. */
    private function parseHsgqOptical(string $raw): array
    {
        $map = [];
        foreach (preg_split('/\r?\n/', $raw) as $line) {
            // port/onu di awal, dua nilai dBm terakhir = Tx lalu Rx.
            if (preg_match('/^\s*(\d+)\s*\/\s*(\d+)\b.*?(-?\d+(?:\.\d+)?)\s*dBm\s+(-?\d+(?:\.\d+)?)\s*dBm\s*$/i', $line, $m)) {
                $tx = (float) $m[3];
                $rx = (float) $m[4];
                $map[$m[1] . '/' . $m[2]] = [
                    'rx' => ($rx >= -60 && $rx <= 10) ? round($rx, 2) : null,
                    'tx' => ($tx >= -60 && $tx <= 20) ? round($tx, 2) : null,
                ];
            }
        }
        return $map;
    }

    /** Baca raw bytes selama X detik (untuk banner awal yang sering ada IAC). */
    private function readHsgqRaw(mixed $fp, int $seconds): string
    {
        $buf = '';
        $end = time() + max(1, $seconds);
        while (time() < $end) {
            $chunk = @fread($fp, 1024);
            if ($chunk === '' || $chunk === false) { usleep(50000); continue; }
            $buf .= $chunk;
        }
        return $buf;
    }

    /**
     * readUntil khusus HSGQ: setelah membaca, strip IAC Telnet negotiation
     * (bytes 0xFF…) dan ANSI escape sebelum dipakai untuk match prompt.
     */
    private function readHsgqUntil(mixed $fp, array $until, int $timeout = 10): string
    {
        $buffer = '';
        $start  = time();
        while (!feof($fp) && (time() - $start) < $timeout) {
            $chunk = @fread($fp, 512);
            if ($chunk === '' || $chunk === false) { usleep(50000); continue; }
            $buffer .= $chunk;
            $clean   = $this->cleanHsgq($buffer);
            foreach ($until as $needle) {
                if (stripos($clean, $needle) !== false) return $buffer;
            }
        }
        return $buffer;
    }

    /** Bersihkan Telnet IAC + ANSI escape codes dari buffer. */
    private function cleanHsgq(string $buf): string
    {
        // Strip Telnet IAC sequences (0xFF + 2 bytes negotiation)
        $buf = preg_replace('/\xFF[\xFB-\xFE]./s', '', $buf);
        // Strip IAC SB ... IAC SE subnegotiation
        $buf = preg_replace('/\xFF\xFA.*?\xFF\xF0/s', '', $buf);
        // Strip ANSI escape sequences
        $buf = preg_replace('/\x1b\[[0-9;?]*[A-Za-z]/', '', $buf);
        $buf = preg_replace('/\x1b\][^\x07]*\x07/', '', $buf);
        // Drop other control chars except \r \n \t
        return preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $buf);
    }

    /**
     * Parser tabel teks HSGQ — position-based (character offset dari baris header).
     *
     * Output HSGQ kadang hanya 1 spasi antar kolom (mis. Mac-Address dan Status),
     * sehingga split ≥2-spasi salah. Solusi: baca posisi karakter tiap header token
     * dengan PREG_OFFSET_CAPTURE, lalu ekstrak nilai kolom via substr per baris data.
     */
    private function parseHsgqTable(string $output): array
    {
        $lines = preg_split('/\r?\n/', $output);

        // 1. rtrim saja (jaga leading spaces agar posisi karakter tetap sinkron);
        //    buang baris kosong, prompt, divider, dan echo perintah.
        $clean = [];
        foreach ($lines as $line) {
            $rline = rtrim($line);
            if ($rline === '') continue;
            $stripped = trim($rline);
            if ($stripped === '') continue;
            if (preg_match('/[>#]\s*$/', $stripped)) continue;
            if (preg_match('/^[\s\-=\*]+$/', $stripped)) continue;
            if (stripos($stripped, 'show onu-info') !== false) continue;
            $clean[] = $rline;
        }

        // 2. Cari baris header (mengandung kata kunci kolom ONU)
        $headerIdx = -1;
        foreach ($clean as $i => $line) {
            $stripped = trim($line);
            if (preg_match('/\b(Mac-Address|MAC|Status|PON\/ONU|ONU[\-\s]?ID|LLID|RxPower|TxPower|Distance|Vendor|Model|State|Online)\b/i', $stripped)) {
                if (preg_match_all('/\S+/', $line, $m) && count($m[0]) >= 2) {
                    $headerIdx = $i;
                    break;
                }
            }
        }
        if ($headerIdx < 0) return ['headers' => [], 'rows' => []];

        // 3. Ambil posisi karakter setiap token header (PREG_OFFSET_CAPTURE)
        $headerLine = $clean[$headerIdx];
        preg_match_all('/\S+/', $headerLine, $hm, PREG_OFFSET_CAPTURE);

        $cols  = [];
        $total = count($hm[0]);
        for ($j = 0; $j < $total; $j++) {
            [$name, $start] = $hm[0][$j];
            $end = isset($hm[0][$j + 1]) ? (int) $hm[0][$j + 1][1] : PHP_INT_MAX;
            $cols[] = ['name' => $name, 'start' => (int) $start, 'end' => $end];
        }

        $headers  = array_column($cols, 'name');

        // 4. Ekstrak nilai baris data berdasarkan posisi karakter
        $rows = [];
        for ($i = $headerIdx + 1; $i < count($clean); $i++) {
            $line    = $clean[$i];
            $stripped = trim($line);
            if ($stripped === '') continue;

            // Baris data harus diawali identifier valid (port/ONU/MAC)
            if (!preg_match('#^[A-Za-z0-9][\w/:\-\.]*#', $stripped)) continue;

            $lineLen = strlen($line);
            $tokens  = [];
            foreach ($cols as $col) {
                $start = $col['start'];
                $end   = $col['end'] === PHP_INT_MAX ? $lineLen : $col['end'];
                if ($start >= $lineLen) {
                    $tokens[] = '';
                    continue;
                }
                $end      = min($end, $lineLen);
                $tokens[] = trim(substr($line, $start, $end - $start));
            }

            if (count(array_filter($tokens)) < 2) continue;
            $rows[] = $tokens;
        }

        return ['headers' => $headers, 'rows' => $rows];
    }

    /**
     * Cek apakah nilai sel mengindikasikan status online/up/working.
     * Dipakai view untuk auto-warna sel berdasarkan VALUE (bukan column header).
     */
    public static function isHsgqOnlineValue(string $v): bool
    {
        $v = strtolower(trim($v));
        return in_array($v, ['online', 'up', 'working', 'normal', 'ok', 'enable', 'enabled', 'active'], true);
    }

    public static function isHsgqOfflineValue(string $v): bool
    {
        $v = strtolower(trim($v));
        return in_array($v, ['offline', 'down', 'los', 'dying-gasp', 'lost', 'disable', 'disabled', 'inactive', 'shutdown', 'fail'], true);
    }
}
