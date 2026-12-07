<?php

namespace App\Support\Features\Iot\Mqtt;

/**
 * Klien MQTT 3.1.1 minimal (tanpa paket composer): CONNECT (user/pass, clean session, keep-alive), TLS opsional
 * (tls://), SUBSCRIBE QoS0, PUBLISH QoS0, PINGREQ, DISCONNECT. Pesan masuk QoS1 dibalas PUBACK.
 *
 * Fungsi encode/decode bersifat statis & murni (diuji unit). Bagian jaringan memakai stream_socket_client
 * dengan batas waktu; tidak pernah mencatat password.
 */
class MqttClient
{
    public const CONNECT     = 1;
    public const CONNACK     = 2;
    public const PUBLISH     = 3;
    public const PUBACK      = 4;
    public const SUBSCRIBE   = 8;
    public const SUBACK      = 9;
    public const PINGREQ     = 12;
    public const PINGRESP    = 13;
    public const DISCONNECT  = 14;

    /** @var resource|null */
    protected $socket = null;
    protected string $buffer = '';
    protected int $packetId = 0;
    protected float $lastSent = 0.0;
    protected ?string $lastError = null;

    public function __construct(
        protected string $host,
        protected int $port = 1883,
        protected bool $tls = false,
        protected ?string $username = null,
        protected ?string $password = null,
        protected string $clientId = '',
        protected int $keepAlive = 60,
        protected float $timeout = 5.0,
    ) {
        if ($this->clientId === '') $this->clientId = 'billing-' . bin2hex(random_bytes(5));
    }

    /* ======================================================================= encode/decode (murni) */

    public static function encodeRemainingLength(int $len): string
    {
        if ($len < 0 || $len > 268435455) throw new \InvalidArgumentException('Panjang paket MQTT di luar batas.');
        $out = '';
        do {
            $byte = $len % 128;
            $len = intdiv($len, 128);
            if ($len > 0) $byte |= 0x80;
            $out .= chr($byte);
        } while ($len > 0);
        return $out;
    }

    /**
     * Baca remaining length mulai $offset. Kembalikan [panjang, jumlah byte dipakai] atau null bila buffer belum lengkap.
     * @return array{0:int,1:int}|null
     */
    public static function decodeRemainingLength(string $buf, int $offset = 1): ?array
    {
        $mult = 1; $value = 0; $used = 0;
        while (true) {
            if (!isset($buf[$offset + $used])) return null;
            $byte = ord($buf[$offset + $used]);
            $used++;
            $value += ($byte & 0x7F) * $mult;
            if (($byte & 0x80) === 0) break;
            $mult *= 128;
            if ($used >= 4) throw new \UnexpectedValueException('Remaining length MQTT tidak valid.');
        }
        return [$value, $used];
    }

    public static function encodeString(string $s): string
    {
        return pack('n', strlen($s)) . $s;
    }

    public static function packet(int $type, int $flags, string $body): string
    {
        return chr(($type << 4) | ($flags & 0x0F)) . self::encodeRemainingLength(strlen($body)) . $body;
    }

    public static function buildConnect(string $clientId, ?string $user = null, ?string $pass = null, int $keepAlive = 60,
                                        bool $clean = true, ?string $willTopic = null, ?string $willPayload = null): string
    {
        $flags = $clean ? 0x02 : 0;
        $payload = self::encodeString($clientId);
        if ($willTopic !== null) {
            $flags |= 0x04;
            $payload .= self::encodeString($willTopic) . self::encodeString((string) $willPayload);
        }
        if ($user !== null && $user !== '') {
            $flags |= 0x80;
            $payload .= self::encodeString($user);
            if ($pass !== null && $pass !== '') {
                $flags |= 0x40;
                $payload .= self::encodeString($pass);
            }
        }
        $var = self::encodeString('MQTT') . chr(4) . chr($flags) . pack('n', $keepAlive);
        return self::packet(self::CONNECT, 0, $var . $payload);
    }

    /** @param string[] $filters  semua QoS 0 */
    public static function buildSubscribe(int $packetId, array $filters): string
    {
        $body = pack('n', $packetId);
        foreach ($filters as $f) $body .= self::encodeString((string) $f) . chr(0);
        return self::packet(self::SUBSCRIBE, 0x02, $body);
    }

    public static function buildPublish(string $topic, string $payload, bool $retain = false): string
    {
        return self::packet(self::PUBLISH, $retain ? 0x01 : 0, self::encodeString($topic) . $payload);
    }

    public static function buildPuback(int $packetId): string
    {
        return self::packet(self::PUBACK, 0, pack('n', $packetId));
    }

    public static function buildPingreq(): string { return chr(self::PINGREQ << 4) . chr(0); }

    public static function buildDisconnect(): string { return chr(self::DISCONNECT << 4) . chr(0); }

    /**
     * Ambil satu paket utuh dari awal buffer.
     * @return array{type:int, flags:int, body:string, size:int}|null  null bila belum lengkap
     */
    public static function parsePacket(string $buf): ?array
    {
        if (strlen($buf) < 2) return null;
        $rl = self::decodeRemainingLength($buf, 1);
        if ($rl === null) return null;
        [$len, $used] = $rl;
        $size = 1 + $used + $len;
        if (strlen($buf) < $size) return null;
        $first = ord($buf[0]);
        return ['type' => $first >> 4, 'flags' => $first & 0x0F, 'body' => substr($buf, 1 + $used, $len), 'size' => $size];
    }

    /** @return array{topic:string, payload:string, qos:int, retain:bool, packet_id:?int} */
    public static function parsePublish(int $flags, string $body): array
    {
        $qos = ($flags >> 1) & 0x03;
        $tlen = unpack('n', substr($body, 0, 2))[1] ?? 0;
        $topic = substr($body, 2, $tlen);
        $pos = 2 + $tlen;
        $pid = null;
        if ($qos > 0) {
            $pid = unpack('n', substr($body, $pos, 2))[1] ?? null;
            $pos += 2;
        }
        return ['topic' => $topic, 'payload' => (string) substr($body, $pos), 'qos' => $qos, 'retain' => (bool) ($flags & 0x01), 'packet_id' => $pid];
    }

    /** Cocokkan topik dengan filter MQTT (+ satu level, # sisa level). */
    public static function topicMatches(string $filter, string $topic): bool
    {
        if ($filter === $topic) return true;
        $f = explode('/', $filter);
        $t = explode('/', $topic);
        foreach ($f as $i => $part) {
            if ($part === '#') return true;
            if (!array_key_exists($i, $t)) return false;
            if ($part !== '+' && $part !== $t[$i]) return false;
        }
        return count($f) === count($t);
    }

    /* ======================================================================= jaringan */

    public function lastError(): ?string { return $this->lastError; }

    /** @return resource|null */
    public function socket() { return $this->socket; }

    public function isConnected(): bool { return is_resource($this->socket); }

    /** Sambung + CONNECT, tunggu CONNACK (return code 0). */
    public function connect(): bool
    {
        $this->lastError = null;
        $scheme = $this->tls ? 'tls' : 'tcp';
        $ctx = stream_context_create($this->tls ? ['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'SNI_enabled' => true]] : []);
        $errno = 0; $errstr = '';
        $sock = @stream_socket_client("{$scheme}://{$this->host}:{$this->port}", $errno, $errstr, $this->timeout, STREAM_CLIENT_CONNECT, $ctx);
        if (!$sock) {
            $this->lastError = "Tidak bisa terhubung ke broker {$this->host}:{$this->port} ({$errstr})";
            return false;
        }
        $this->socket = $sock;
        stream_set_timeout($sock, (int) ceil($this->timeout));
        // non-blocking: data TLS yang sudah terdekripsi di buffer tidak selalu terlihat oleh stream_select,
        // jadi setiap putaran selalu mencoba fread.
        stream_set_blocking($sock, false);
        $this->buffer = '';
        if (!$this->write(self::buildConnect($this->clientId, $this->username, $this->password, $this->keepAlive))) {
            $this->close();
            return false;
        }
        $p = $this->waitFor(self::CONNACK, $this->timeout);
        if ($p === null) {
            $this->lastError ??= 'Broker tidak membalas CONNACK.';
            $this->close();
            return false;
        }
        $rc = isset($p['body'][1]) ? ord($p['body'][1]) : 255;
        if ($rc !== 0) {
            $this->lastError = match ($rc) {
                1 => 'Broker menolak: versi protokol tidak didukung.',
                2 => 'Broker menolak: client id ditolak.',
                3 => 'Broker tidak tersedia.',
                4 => 'Broker menolak: username/password salah.',
                5 => 'Broker menolak: tidak berwenang.',
                default => "Broker menolak koneksi (kode {$rc}).",
            };
            $this->close();
            return false;
        }
        return true;
    }

    /** @param string[] $filters */
    public function subscribe(array $filters): bool
    {
        $filters = array_values(array_unique(array_filter($filters, 'strlen')));
        if (!$filters) return true;
        foreach (array_chunk($filters, 20) as $chunk) {
            $pid = $this->nextPacketId();
            if (!$this->write(self::buildSubscribe($pid, $chunk))) return false;
            if ($this->waitFor(self::SUBACK, $this->timeout) === null) {
                $this->lastError ??= 'Broker tidak membalas SUBACK.';
                return false;
            }
        }
        return true;
    }

    public function publish(string $topic, string $payload, bool $retain = false): bool
    {
        return $this->write(self::buildPublish($topic, $payload, $retain));
    }

    /**
     * Baca paket yang tersedia (tunggu maksimal $wait detik) lalu panggil $onMessage(topic, payload, retain)
     * untuk setiap PUBLISH. Mengirim PINGREQ bila mendekati keep-alive. false bila koneksi putus.
     */
    public function loopOnce(float $wait, callable $onMessage): bool
    {
        if (!$this->isConnected()) return false;
        if ($this->keepAlive > 0 && microtime(true) - $this->lastSent > $this->keepAlive * 0.7) {
            if (!$this->write(self::buildPingreq())) return false;
        }
        $r = [$this->socket]; $w = null; $e = null;
        $sec = (int) floor($wait);
        $usec = (int) (($wait - $sec) * 1_000_000);
        $n = @stream_select($r, $w, $e, $sec, $usec);
        if ($n === false) { $this->lastError = 'stream_select gagal.'; $this->close(); return false; }
        if (!$this->readAvailable()) return false;
        $this->drain($onMessage);
        return true;
    }

    /** Baca semua byte yang tersedia (non-blocking). false bila koneksi putus. */
    protected function readAvailable(): bool
    {
        if (!$this->isConnected()) return false;
        for ($i = 0; $i < 64; $i++) {
            $chunk = @fread($this->socket, 65536);
            if ($chunk === false || $chunk === '') {
                if (feof($this->socket)) { $this->lastError = 'Koneksi broker terputus.'; $this->close(); return false; }
                return true;
            }
            $this->buffer .= $chunk;
        }
        return true;
    }

    /** Proses semua paket utuh di buffer. */
    protected function drain(?callable $onMessage, ?int $wantType = null): ?array
    {
        while (($p = self::parsePacket($this->buffer)) !== null) {
            $this->buffer = (string) substr($this->buffer, $p['size']);
            if ($p['type'] === self::PUBLISH) {
                $m = self::parsePublish($p['flags'], $p['body']);
                if ($m['qos'] === 1 && $m['packet_id'] !== null) $this->write(self::buildPuback($m['packet_id']));
                if ($onMessage) {
                    try { $onMessage($m['topic'], $m['payload'], $m['retain']); } catch (\Throwable) { /* abaikan pesan rusak */ }
                }
                continue;
            }
            if ($wantType !== null && $p['type'] === $wantType) return $p;
        }
        return null;
    }

    /** Tunggu paket bertipe tertentu (pesan PUBLISH yang datang di sela-sela diabaikan). */
    protected function waitFor(int $type, float $seconds): ?array
    {
        $deadline = microtime(true) + $seconds;
        while (microtime(true) < $deadline) {
            if (($p = $this->drain(null, $type)) !== null) return $p;
            if (!$this->isConnected()) return null;
            $r = [$this->socket]; $w = null; $e = null;
            $left = max(0.05, $deadline - microtime(true));
            $left = min($left, 0.5);
            $n = @stream_select($r, $w, $e, (int) floor($left), (int) (($left - floor($left)) * 1_000_000));
            if ($n === false) return null;
            if (!$this->readAvailable()) return null;
        }
        return null;
    }

    protected function write(string $data): bool
    {
        if (!$this->isConnected()) return false;
        $len = strlen($data);
        $done = 0;
        $deadline = microtime(true) + $this->timeout;
        while ($done < $len) {
            $n = @fwrite($this->socket, substr($data, $done));
            if ($n === false) {
                $this->lastError = 'Gagal mengirim ke broker.';
                $this->close();
                return false;
            }
            if ($n === 0) {
                // buffer kirim penuh (non-blocking) — tunggu sampai bisa ditulis
                $r = null; $w = [$this->socket]; $e = null;
                if (microtime(true) > $deadline || !@stream_select($r, $w, $e, 0, 200_000)) {
                    if (microtime(true) > $deadline || feof($this->socket)) {
                        $this->lastError = 'Gagal mengirim ke broker (timeout).';
                        $this->close();
                        return false;
                    }
                }
                continue;
            }
            $done += $n;
        }
        $this->lastSent = microtime(true);
        return true;
    }

    protected function nextPacketId(): int
    {
        $this->packetId = ($this->packetId % 65535) + 1;
        return $this->packetId;
    }

    public function disconnect(): void
    {
        if ($this->isConnected()) @fwrite($this->socket, self::buildDisconnect());
        $this->close();
    }

    protected function close(): void
    {
        if (is_resource($this->socket)) @fclose($this->socket);
        $this->socket = null;
    }

    public function __destruct()
    {
        $this->close();
    }
}
