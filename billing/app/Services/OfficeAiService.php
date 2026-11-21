<?php

namespace App\Services;

use App\Http\Controllers\AiSettingController;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * "Open Office" — otak AI para pekerja kartun di halaman Monitor. Menghasilkan
 * obrolan OTONOM antar karakter (CS, NOC, Billing, Teknisi) yang terdengar manusiawi
 * TAPI tetap membumi ke kondisi billing nyata (daftar offline, aktivitas terakhir,
 * riwayat obrolan) yang dikirim frontend. Memakai backend 9Router yang sama dengan
 * AI Assistant / CS Online (OpenAI-compatible /chat/completions).
 *
 * Tiap karakter punya "pola pikir" sendiri (persona) — lihat personas().
 */
class OfficeAiService
{
    /** Kunci cache memori jangka-panjang "kantor" (bertahan lintas sesi). */
    private const MEM_FACTS = 'office:memory:facts';       // fakta yang diingat AI
    private const MEM_TRANSCRIPT = 'office:memory:transcript'; // obrolan berjalan
    private const MEM_TTL = 86400 * 14;                    // 2 minggu

    /** Daftar kode gerak/aktivitas yang boleh dipilih AI (dipakai chat & command). */
    public const MOVES = ['pole', 'home', 'cs', 'noc', 'billing', 'wander', 'tv', 'makan', 'minum', 'kulkas', 'toilet', 'stay'];

    /** Fakta yang sudah "dipelajari" para pekerja (memori jangka panjang). */
    public function memoryFacts(): array
    {
        return array_values(array_filter((array) Cache::get(self::MEM_FACTS, [])));
    }

    /** Potongan obrolan terakhir yang tersimpan (lintas sesi). */
    public function transcriptTail(int $n = 14): array
    {
        return array_slice((array) Cache::get(self::MEM_TRANSCRIPT, []), -$n);
    }

    /** Catat giliran obrolan ke transcript (memori berjalan). */
    public function recordTurns(array $turns): void
    {
        if (!$turns) return;
        $t = (array) Cache::get(self::MEM_TRANSCRIPT, []);
        foreach ($turns as $x) {
            $sp = (string) ($x['speaker'] ?? ''); $tx = trim((string) ($x['text'] ?? ''));
            if ($sp === '' || $tx === '') continue;
            $t[] = ['speaker' => $sp, 'text' => $tx];
        }
        Cache::put(self::MEM_TRANSCRIPT, array_slice($t, -120), self::MEM_TTL);
    }

    /** Simpan fakta baru yang layak diingat (dedupe, batasi 40). */
    public function rememberFacts(array $facts): void
    {
        $facts = array_values(array_filter(array_map(fn ($f) => trim((string) $f), $facts)));
        if (!$facts) return;
        $mem = (array) Cache::get(self::MEM_FACTS, []);
        foreach ($facts as $f) {
            $f = mb_substr($f, 0, 160);
            if (!in_array($f, $mem, true)) $mem[] = $f;
        }
        Cache::put(self::MEM_FACTS, array_slice($mem, -40), self::MEM_TTL);
    }

    /** Persona + cara berpikir tiap karakter (dipakai di system prompt). */
    public static function personas(): array
    {
        return [
            'cs' => 'CS Online (Sari): ramah, empatik, cerewet, selalu memikirkan perasaan pelanggan. '
                  . 'Suka menenangkan dan memberi kabar baik. Fokus: chat masuk, keluhan, janji tindak lanjut.',
            'noc' => 'NOC (Dimas): teknis, tenang, analitis, suka data & akar masalah. Bicara soal OLT, redaman, '
                   . 'jalur fiber, PPPoE, uplink. Agak skeptis, minta bukti sebelum menyimpulkan.',
            'billing' => 'Billing (Rina): teliti, hemat, berorientasi angka & tagihan. Senang kalau ada pembayaran, '
                       . 'khawatir soal tunggakan & isolir. Suka mengingatkan deadline.',
            'teknisi' => 'Teknisi 1 (Joko): santai, humoris, pekerja lapangan senior. Bicara apa adanya soal ODP, '
                       . 'tangga, kabel, cuaca, perjalanan ke lokasi. Sering bercanda tapi tanggung jawab.',
            'teknisi2' => 'Teknisi 2 (Bagas): muda, semangat, cekatan, kadang ceroboh. Suka belajar dari Joko, '
                        . 'antusias naik tiang & narik kabel, sesekali tanya ke NOC soal konfigurasi.',
        ];
    }

    public function enabled(): bool
    {
        $cfg = AiSettingController::config();
        if (!$cfg['enabled']) return false;
        return $cfg['api_key'] !== '' || str_contains($cfg['base_url'], 'localhost');
    }

    public function model(): string
    {
        $cfg = AiSettingController::config();
        $m = trim((string) setting('office_ai_model', ''));
        return $m !== '' ? $m : $cfg['model'];
    }

    /**
     * Hasilkan 2–3 giliran obrolan berikutnya.
     * @param array $ctx ['offline'=>string[], 'recent'=>string[], 'history'=>array{speaker,text}]
     * @return array<int,array{speaker:string,text:string}>
     */
    public function nextTurns(array $ctx): array
    {
        if (!$this->enabled()) { $t = $this->fallback($ctx); $this->recordTurns($t); return $t; }

        $cfg = AiSettingController::config();
        $messages = [
            ['role' => 'system', 'content' => $this->systemPrompt($ctx)],
            ['role' => 'user', 'content' => $this->userPrompt($ctx)],
        ];

        try {
            $json = $this->callRouter($cfg['base_url'], $cfg['api_key'], [
                'model'      => $this->model(),
                'messages'   => $messages,
                'stream'     => false,
                'max_tokens' => 420,
            ], (int) $cfg['timeout']);
        } catch (\Throwable $e) {
            Log::warning('[Office AI] gagal generate: ' . $e->getMessage());
            $t = $this->fallback($ctx); $this->recordTurns($t); return $t;
        }

        $content = trim((string) ($json['choices'][0]['message']['content'] ?? ''));
        [$turns, $facts] = $this->parsePayload($content);
        if (!$turns) { $t = $this->fallback($ctx); $this->recordTurns($t); return $t; }

        // Memori: catat obrolan + fakta baru → makin "pintar" di panggilan berikutnya.
        $this->recordTurns($turns);
        if ($facts) $this->rememberFacts($facts);
        return $turns;
    }

    /**
     * Perintah langsung ke SATU karakter (klik → form prompt). Karakter menjawab
     * sesuai persona + boleh memutuskan bergerak ke lokasi tertentu.
     * @return array{text:string, move:string}  move ∈ home|pole|wander|cs|noc|billing|stay
     */
    public function command(string $target, string $prompt, array $ctx): array
    {
        $p = self::personas();
        $persona = $p[$target] ?? $p['cs'];
        $names = ['cs' => 'Sari', 'noc' => 'Dimas', 'billing' => 'Rina', 'teknisi' => 'Joko', 'teknisi2' => 'Bagas'];
        $me = $names[$target] ?? 'rekan';

        if (!$this->enabled()) {
            return ['text' => 'Siap, ' . mb_strimwidth($prompt, 0, 40, '…') . ' aku kerjakan!', 'move' => 'wander'];
        }

        $facts = $this->memoryFacts();
        $memLine = $facts ? ("\nMemori yang kamu ingat: " . implode('; ', array_slice($facts, -8))) : '';
        $sys = "Kamu adalah {$me}, satu karakter dalam simulasi kantor ISP. Persona kamu: {$persona}{$memLine}\n"
             . "Atasan (admin) memberi perintah langsung. Jawab SINGKAT (maks ~90 karakter) sesuai karaktermu, "
             . "dalam bahasa Indonesia santai, seolah manusia. Jangan mengarang data pelanggan.\n"
             . "Kamu BEBAS memutuskan berpindah/beraktivitas. Pilih salah satu kode gerak:\n"
             . "- pole: ke tiang ODP/lapangan (teknisi) | home: kembali ke pos sendiri\n"
             . "- cs/noc/billing: menghampiri meja rekan itu | wander: jalan-jalan keliling\n"
             . "- minum: ke dispenser | kulkas: buka kulkas | makan: ke meja makan | tv: nonton TV | toilet: ke toilet\n"
             . "- stay: tetap di tempat\n"
             . "Keluarkan HANYA JSON: {\"text\":\"...\",\"move\":\"" . implode('|', self::MOVES) . "\"}";

        $offline = array_slice(array_values(array_filter((array) ($ctx['offline'] ?? []))), 0, 8);
        $usr = "Kondisi: offline=" . ($offline ? implode(', ', $offline) : 'tidak ada')
             . ". Perintah admin: \"" . trim($prompt) . "\". Balas JSON sekarang.";

        $cfg = AiSettingController::config();
        try {
            $json = $this->callRouter($cfg['base_url'], $cfg['api_key'], [
                'model' => $this->model(), 'stream' => false, 'max_tokens' => 160,
                'messages' => [['role' => 'system', 'content' => $sys], ['role' => 'user', 'content' => $usr]],
            ], (int) $cfg['timeout']);
        } catch (\Throwable $e) {
            Log::warning('[Office AI] command gagal: ' . $e->getMessage());
            return ['text' => 'Oke, siap!', 'move' => 'wander'];
        }

        $content = trim((string) ($json['choices'][0]['message']['content'] ?? ''));
        $content = preg_replace('/^```(?:json)?|```$/m', '', $content);
        $s = strpos($content, '{'); $e = strrpos($content, '}');
        $obj = ($s !== false && $e !== false && $e > $s) ? json_decode(substr($content, $s, $e - $s + 1), true) : null;
        $text = is_array($obj) ? trim((string) ($obj['text'] ?? '')) : $content;
        $move = is_array($obj) ? strtolower(trim((string) ($obj['move'] ?? 'stay'))) : 'stay';
        if ($text === '') $text = 'Siap!';
        if (mb_strlen($text) > 140) $text = mb_substr($text, 0, 138) . '…';
        if (!in_array($move, self::MOVES, true)) $move = 'stay';
        return ['text' => $text, 'move' => $move];
    }

    private function systemPrompt(array $ctx): string
    {
        $company = setting('company_name', config('app.name'));
        $p = self::personas();
        $extra = trim((string) setting('office_ai_system_prompt', ''));

        $s = "Ini simulasi \"kantor hidup\" sebuah ISP bernama \"{$company}\". "
           . "Ada 5 rekan kerja yang sedang mengobrol SANTAI di kantor sambil memantau sistem. "
           . "Tulislah dialog mereka seolah manusia sungguhan: natural, mengalir, kadang bercanda, "
           . "pakai bahasa Indonesia sehari-hari yang ringan. Tiap orang punya karakter berbeda:\n"
           . "- cs → {$p['cs']}\n"
           . "- noc → {$p['noc']}\n"
           . "- billing → {$p['billing']}\n"
           . "- teknisi → {$p['teknisi']}\n"
           . "- teknisi2 → {$p['teknisi2']}\n\n"
           . "ATURAN PENTING:\n"
           . "1. Obrolan HARUS membumi pada data nyata yang diberikan (pelanggan offline, tiket yang masih "
           . "dikerjakan, aktivitas terakhir). JANGAN mengarang nama pelanggan, angka, atau kejadian yang tidak ada.\n"
           . "2. Jika ada tiket pemasangan/gangguan yang masih open, dua teknisi sedang sibuk di lapangan.\n"
           . "3. JANGAN membuat obrolan bolak-balik membosankan antara dua orang yang sama. Variasikan siapa "
           . "yang bicara, jangan saling membalas terus-menerus, dan JANGAN mengulang kalimat yang sudah pernah diucapkan.\n"
           . "4. Mereka BEBAS melakukan apa saja seperti manusia kantoran: boleh ke dispenser minum, buka kulkas, "
           . "makan di meja makan, nonton TV, ke toilet, atau jalan-jalan — tidak harus selalu soal pekerjaan. "
           . "Jika seorang karakter ingin melakukannya, isi field \"move\" pada barisnya.\n"
           . "5. Setiap baris SANGAT pendek (maksimal ~90 karakter), seperti chat/ngobrol.\n"
           . "6. Pakai MEMORI & riwayat agar nyambung dan makin akrab, tapi tetap segar (tidak mengulang).\n"
           . "7. Keluarkan HANYA JSON (tanpa markdown), objek dengan bentuk:\n"
           . "{\"turns\":[{\"speaker\":\"cs|noc|billing|teknisi|teknisi2\",\"text\":\"...\",\"move\":\"stay|tv|makan|minum|kulkas|toilet|wander|pole|home|cs|noc|billing\"}],"
           . "\"memory\":[\"fakta singkat yang layak diingat (opsional)\"]}\n"
           . "\"turns\" berisi 2–3 giliran; \"move\" opsional (default stay); \"memory\" opsional.";

        if ($extra !== '') $s .= "\n\nInstruksi tambahan admin:\n" . $extra;
        return $s;
    }

    private function userPrompt(array $ctx): string
    {
        $offline = array_slice(array_values(array_filter((array) ($ctx['offline'] ?? []))), 0, 10);
        $recent  = array_slice(array_values(array_filter((array) ($ctx['recent'] ?? []))), 0, 8);
        $hist    = array_slice((array) ($ctx['history'] ?? []), -6);

        $install = array_slice(array_values(array_filter((array) ($ctx['install'] ?? []))), 0, 6);
        $trouble = array_slice(array_values(array_filter((array) ($ctx['trouble'] ?? []))), 0, 6);

        $u = "KONDISI SAAT INI:\n";
        $u .= "- Pelanggan PPPoE OFFLINE (" . count($offline) . "): " . ($offline ? implode(', ', $offline) : 'tidak ada, semua online') . "\n";
        $u .= "- Tiket PEMASANGAN masih dikerjakan (" . count($install) . "): " . ($install ? implode(', ', $install) : 'tidak ada') . "\n";
        $u .= "- Tiket GANGGUAN masih dikerjakan (" . count($trouble) . "): " . ($trouble ? implode(', ', $trouble) : 'tidak ada') . "\n";
        $u .= "- Aktivitas terakhir sistem:\n" . ($recent ? ('  • ' . implode("\n  • ", $recent)) : '  • (sepi)') . "\n\n";

        // Memori jangka panjang (lintas sesi) agar makin pintar & nyambung.
        $facts = $this->memoryFacts();
        if ($facts) $u .= "MEMORI YANG DIINGAT (pengalaman lampau):\n  • " . implode("\n  • ", array_slice($facts, -14)) . "\n\n";

        // Gabung riwayat dari layar + transcript tersimpan, ambil ekor unik.
        $merged = array_merge($this->transcriptTail(10), (array) $hist);
        $seen = []; $tailLines = [];
        foreach ($merged as $h) {
            $sp = (string) ($h['speaker'] ?? '?'); $tx = trim((string) ($h['text'] ?? ''));
            if ($tx === '') continue; $kkey = $sp . '|' . $tx; if (isset($seen[$kkey])) continue; $seen[$kkey] = 1;
            $tailLines[] = "{$sp}: {$tx}";
        }
        $tailLines = array_slice($tailLines, -10);
        if ($tailLines) $u .= "OBROLAN SEBELUMNYA (lanjutkan, JANGAN mengulang):\n" . implode("\n", $tailLines) . "\n\n";

        $u .= "Lanjutkan obrolan mereka dengan segar & bervariasi. Keluarkan HANYA JSON {turns:[...], memory:[...]}.";
        return $u;
    }

    /**
     * Ekstrak payload dari jawaban model. Menerima dua bentuk:
     *   {"turns":[{speaker,text,move}], "memory":[...]}  ATAU  [{speaker,text,move}]
     * @return array{0:array<int,array{speaker:string,text:string,move:string}>, 1:array<int,string>}
     */
    private function parsePayload(string $content): array
    {
        if ($content === '') return [[], []];
        $content = preg_replace('/^```(?:json)?|```$/m', '', $content);
        // coba objek dulu, lalu array murni
        $data = null;
        $os = strpos($content, '{'); $oe = strrpos($content, '}');
        if ($os !== false && $oe !== false && $oe > $os) $data = json_decode(substr($content, $os, $oe - $os + 1), true);
        if (!is_array($data) || !isset($data['turns'])) {
            $as = strpos($content, '['); $ae = strrpos($content, ']');
            if ($as !== false && $ae !== false && $ae > $as) { $arr = json_decode(substr($content, $as, $ae - $as + 1), true); if (is_array($arr)) $data = ['turns' => $arr]; }
        }
        if (!is_array($data)) return [[], []];

        $valid = ['cs', 'noc', 'billing', 'teknisi', 'teknisi2'];
        $out = [];
        foreach ((array) ($data['turns'] ?? []) as $row) {
            if (!is_array($row)) continue;
            $sp = strtolower(trim((string) ($row['speaker'] ?? '')));
            $tx = trim((string) ($row['text'] ?? ''));
            if (!in_array($sp, $valid, true) || $tx === '') continue;
            if (mb_strlen($tx) > 140) $tx = mb_substr($tx, 0, 138) . '…';
            $mv = strtolower(trim((string) ($row['move'] ?? 'stay')));
            if (!in_array($mv, self::MOVES, true)) $mv = 'stay';
            $out[] = ['speaker' => $sp, 'text' => $tx, 'move' => $mv];
            if (count($out) >= 4) break;
        }
        $facts = array_values(array_filter(array_map(fn ($f) => trim((string) $f), (array) ($data['memory'] ?? []))));
        return [$out, $facts];
    }

    /** Dialog cadangan (tanpa AI / bila gagal) — tetap membumi pada konteks. */
    private function fallback(array $ctx): array
    {
        $offline = array_values(array_filter((array) ($ctx['offline'] ?? [])));
        $install = array_values(array_filter((array) ($ctx['install'] ?? [])));
        $trouble = array_values(array_filter((array) ($ctx['trouble'] ?? [])));
        $n = count($offline);
        if ($install || $trouble) {
            $nm = $install[0] ?? $trouble[0] ?? 'pelanggan';
            $jenis = $install ? 'pemasangan' : 'gangguan';
            $pool = [
                [['speaker' => 'noc', 'text' => "Tiket {$jenis} {$nm} masih open, tolong dikejar ya."],
                 ['speaker' => 'teknisi', 'text' => "Lagi di lokasi {$nm} nih, Bagas bantu narik kabel."],
                 ['speaker' => 'teknisi2', 'text' => 'Siap bang, tinggal crimping konektornya!']],
                [['speaker' => 'teknisi2', 'text' => "ODP {$nm} portnya penuh bang."],
                 ['speaker' => 'teknisi', 'text' => 'Pakai yang cadangan aja, nanti aku catat.'],
                 ['speaker' => 'cs', 'text' => "Oke aku kabari {$nm} estimasi selesainya."]],
            ];
            return $pool[array_rand($pool)];
        }
        if ($n > 0) {
            $nm = $offline[0];
            $pool = [
                [['speaker' => 'noc', 'text' => "Ada {$n} PPPoE offline nih, {$nm} salah satunya."],
                 ['speaker' => 'teknisi', 'text' => 'Siap, aku cek jalur ODP-nya dulu ya.'],
                 ['speaker' => 'cs', 'text' => "Oke, nanti aku kabari {$nm} biar tenang."]],
                [['speaker' => 'billing', 'text' => "{$nm} ini nunggak atau murni gangguan, Dim?"],
                 ['speaker' => 'noc', 'text' => 'Kelihatannya redaman tinggi, bukan isolir.'],
                 ['speaker' => 'teknisi2', 'text' => 'Berarti kerjaan lapangan, aku ikut bang Joko.']],
            ];
            return $pool[array_rand($pool)];
        }
        $pool = [
            [['speaker' => 'cs', 'text' => 'Adem ya, semua pelanggan online.'],
             ['speaker' => 'noc', 'text' => 'Iya, grafik uplink stabil dari tadi.'],
             ['speaker' => 'billing', 'text' => 'Mantap, mumpung senggang aku rapikan tagihan.']],
            [['speaker' => 'teknisi', 'text' => 'Kopi dulu nggak nih mumpung sepi?'],
             ['speaker' => 'teknisi2', 'text' => 'Ayo bang, aku yang beliin deh.'],
             ['speaker' => 'noc', 'text' => 'Santai, alarm NOC aku pantau kok.']],
        ];
        return $pool[array_rand($pool)];
    }

    private function callRouter(string $baseUrl, string $apiKey, array $payload, int $timeout): array
    {
        $r = Http::withToken($apiKey)
            ->timeout($timeout > 0 ? min($timeout, 60) : 60)
            ->connectTimeout(8)
            ->acceptJson()
            ->post(rtrim($baseUrl, '/') . '/chat/completions', $payload);

        if ($r->failed()) {
            $msg = $r->json('error.message') ?? substr($r->body(), 0, 200);
            throw new \RuntimeException("HTTP {$r->status()}: {$msg}");
        }
        $json = $r->json();
        if (!is_array($json)) throw new \RuntimeException('respons AI bukan JSON valid');
        return $json;
    }
}
