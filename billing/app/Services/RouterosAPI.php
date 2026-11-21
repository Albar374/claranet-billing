<?php

/**
 * RouterosAPI - PHP client for Mikrotik RouterOS API
 * Supports both new (ROS >= 6.43 plaintext) and old (challenge-response) login
 */
class RouterosAPI
{
    public bool  $debug   = false;
    public bool  $connected = false;

    private mixed $socket  = null;
    private int   $timeout = 5;

    // ─── Public ──────────────────────────────────────────────────────────────

    public function connect(string $ip, string $login, string $password, int $port = 8728): bool
    {
        $this->socket = @fsockopen($ip, $port, $errno, $errstr, $this->timeout);
        if (!$this->socket) {
            if ($this->debug) error_log("RouterosAPI connect failed $ip:$port — $errstr ($errno)");
            return false;
        }
        stream_set_timeout($this->socket, $this->timeout);

        // ── Try new-style login (ROS >= 6.43): send credentials directly ──
        $this->sendSentence(['/login', '=name=' . $login, '=password=' . $password]);
        $resp = $this->readSentence();

        if (!empty($resp) && $resp[0] === '!done') {
            $this->connected = true;
            return true;
        }

        // ── Try old-style login: challenge-response ──
        $challenge = '';
        foreach ($resp as $word) {
            if (str_starts_with($word, '=ret=')) {
                $challenge = substr($word, 5);
                break;
            }
        }

        if ($challenge !== '') {
            $md5 = md5(chr(0) . $password . pack('H*', $challenge));
            $this->sendSentence(['/login', '=name=' . $login, '=response=00' . $md5]);
            $resp2 = $this->readSentence();
            if (!empty($resp2) && $resp2[0] === '!done') {
                $this->connected = true;
                return true;
            }
            if ($this->debug) error_log('RouterosAPI: old-style login failed. Response: ' . implode(', ', $resp2));
        } else {
            if ($this->debug) error_log('RouterosAPI: login failed. Response: ' . implode(', ', $resp));
        }

        @fclose($this->socket);
        $this->socket = null;
        return false;
    }

    public function disconnect(): void
    {
        if ($this->socket) {
            try { $this->sendSentence(['/quit']); } catch (\Throwable $e) {}
            @fclose($this->socket);
            $this->socket    = null;
            $this->connected = false;
        }
    }

    /**
     * Send a command and return parsed array of rows.
     *
     * @param  string $command  e.g. '/ppp/secret/print'
     * @param  array  $args     e.g. ['?name=foo'] or ['=name=foo', '=password=bar']
     * @return array
     */
    public function comm(string $command, array $args = []): array
    {
        $words = [$command];
        foreach ($args as $k => $v) {
            $words[] = is_int($k) ? $v : "=$k=$v";
        }
        $this->sendSentence($words);

        $result  = [];
        $current = [];

        while (true) {
            $sentence = $this->readSentence();
            if (empty($sentence)) break;

            $type = array_shift($sentence);

            if ($type === '!done')  break;
            if ($type === '!fatal') {
                $msg = '';
                foreach ($sentence as $w) { if (str_starts_with($w, '=message=')) $msg = substr($w, 9); }
                throw new \RuntimeException('RouterOS fatal: ' . ($msg ?: implode(', ', $sentence)));
            }
            if ($type === '!trap') {
                $msg = '';
                foreach ($sentence as $w) { if (str_starts_with($w, '=message=')) $msg = substr($w, 9); }
                throw new \RuntimeException('RouterOS error: ' . ($msg ?: implode(', ', $sentence)));
            }

            if ($type === '!re') {
                $current = [];
                foreach ($sentence as $word) {
                    if (str_starts_with($word, '=')) {
                        [$key, $val] = array_pad(explode('=', ltrim($word, '='), 2), 2, '');
                        $current[$key] = $val;
                    }
                }
                $result[] = $current;
            }
        }

        return $result;
    }

    // ─── Internal ─────────────────────────────────────────────────────────────

    private function sendSentence(array $words): void
    {
        foreach ($words as $word) {
            $this->sendWord((string) $word);
        }
        $this->sendWord(''); // end-of-sentence marker
    }

    /** Read words until the empty end-of-sentence word, return full sentence. */
    private function readSentence(): array
    {
        $sentence = [];
        while (true) {
            $word = $this->readWord();
            if ($word === null || $word === '') break;
            $sentence[] = $word;
        }
        return $sentence;
    }

    private function sendWord(string $word): void
    {
        $data = $this->encodeLength(strlen($word)) . $word;
        $sent = 0;
        $len  = strlen($data);
        while ($sent < $len) {
            $n = @fwrite($this->socket, substr($data, $sent));
            if ($n === false) throw new \RuntimeException('RouterosAPI: write failed');
            $sent += $n;
        }
    }

    private function readWord(): ?string
    {
        $len = $this->decodeLength();
        if ($len === null) return null;
        if ($len === 0)    return '';

        $word = '';
        while (strlen($word) < $len) {
            $chunk = @fread($this->socket, $len - strlen($word));
            if ($chunk === false || $chunk === '') {
                $info = stream_get_meta_data($this->socket);
                if ($info['timed_out']) return null;
                break;
            }
            $word .= $chunk;
        }
        return $word;
    }

    private function encodeLength(int $len): string
    {
        if ($len < 0x80) {
            return chr($len);
        }
        if ($len < 0x4000) {
            return pack('n', $len | 0x8000);
        }
        if ($len < 0x200000) {
            $len |= 0xC00000;
            return chr(($len >> 16) & 0xFF) . chr(($len >> 8) & 0xFF) . chr($len & 0xFF);
        }
        if ($len < 0x10000000) {
            return pack('N', $len | 0xE0000000);
        }
        return chr(0xF0) . pack('N', $len);
    }

    private function decodeLength(): ?int
    {
        $byte = @fread($this->socket, 1);
        if ($byte === false || $byte === '') return null;

        $b = ord($byte);

        if (($b & 0x80) === 0x00) {
            return $b;
        }
        if (($b & 0xC0) === 0x80) {
            $b2 = @fread($this->socket, 1);
            if ($b2 === false || $b2 === '') return null;
            return (($b & ~0x80) << 8) | ord($b2);
        }
        if (($b & 0xE0) === 0xC0) {
            $data = @fread($this->socket, 2);
            if (strlen($data) < 2) return null;
            return (($b & ~0xC0) << 16) | (ord($data[0]) << 8) | ord($data[1]);
        }
        if (($b & 0xF0) === 0xE0) {
            $data = @fread($this->socket, 3);
            if (strlen($data) < 3) return null;
            return (($b & ~0xE0) << 24) | (ord($data[0]) << 16) | (ord($data[1]) << 8) | ord($data[2]);
        }
        // 0xF0 — 4 byte length
        $data = @fread($this->socket, 4);
        if (strlen($data) < 4) return null;
        return unpack('N', $data)[1];
    }
}
