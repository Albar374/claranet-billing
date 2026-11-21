<?php

namespace App\Http\Controllers;

use App\Models\AiChatMessage;
use App\Models\AiChatSession;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * AI Assistant admin — proxy ke 9Router (OpenAI-compatible, default localhost:20128).
 * 9Router: https://github.com/decolua/9router
 *
 * Implementasi sengaja ringan: panggil endpoint /v1/chat/completions langsung
 * via cURL streaming, lalu teruskan potongan SSE apa adanya ke browser. Tidak
 * pakai framework agent berat supaya tidak bikin PHP-FPM hang (masalah lama Vizra).
 *
 * Riwayat percakapan tersimpan per-sesi (ai_chat_sessions / ai_chat_messages),
 * mirip ChatGPT: bisa buka sesi lama atau buat sesi baru.
 */
class AiAssistantController extends Controller
{
    public function index()
    {
        $cfg = AiSettingController::config();
        $configured = $cfg['enabled'] && ($cfg['api_key'] !== '' || str_contains($cfg['base_url'], 'localhost'));

        return view('ai-assistant.index', [
            'model'      => $cfg['model'],
            'baseUrl'    => $cfg['base_url'],
            'configured' => $configured,
            'enabled'    => $cfg['enabled'],
        ]);
    }

    // ── Session CRUD ─────────────────────────────────────────────────────────

    /** Daftar sesi milik admin (terbaru di atas). */
    public function sessions()
    {
        $sessions = AiChatSession::where('user_id', auth()->id())
            ->orderByDesc('updated_at')
            ->limit(100)
            ->get(['id', 'title', 'updated_at'])
            ->map(fn ($s) => [
                'id'    => $s->id,
                'title' => $s->title ?: 'Percakapan baru',
                'time'  => $s->updated_at?->diffForHumans(),
            ]);

        return response()->json(['sessions' => $sessions]);
    }

    /** Buat sesi baru kosong. */
    public function createSession()
    {
        $s = AiChatSession::create(['user_id' => auth()->id(), 'title' => null]);
        return response()->json(['id' => $s->id, 'title' => 'Percakapan baru']);
    }

    /** Ambil isi sesi (pesan-pesannya). */
    public function showSession(AiChatSession $session)
    {
        abort_unless($session->user_id === auth()->id(), 403);

        return response()->json([
            'id'       => $session->id,
            'title'    => $session->title ?: 'Percakapan baru',
            'messages' => $session->messages()->get(['role', 'content'])->map(fn ($m) => [
                'role'    => $m->role,
                'content' => $m->content,
            ]),
        ]);
    }

    /** Hapus sesi + pesannya. */
    public function deleteSession(AiChatSession $session)
    {
        abort_unless($session->user_id === auth()->id(), 403);
        $session->messages()->delete();
        $session->delete();
        return response()->json(['ok' => true]);
    }

    public function chat(Request $request): StreamedResponse
    {
        $data = $request->validate([
            'session_id' => 'nullable|integer',
            'message'    => 'required|string|max:8000',
            'model'      => 'nullable|string|max:100',
        ]);

        // Resolusi sesi: pakai yang ada (milik user) atau buat baru.
        $session = null;
        if (!empty($data['session_id'])) {
            $session = AiChatSession::where('id', $data['session_id'])
                ->where('user_id', auth()->id())->first();
        }
        if (!$session) {
            $session = AiChatSession::create(['user_id' => auth()->id(), 'title' => null]);
        }

        // Simpan pesan user + auto-judul dari pesan pertama.
        AiChatMessage::create(['session_id' => $session->id, 'role' => 'user', 'content' => $data['message']]);
        if (!$session->title) {
            $session->update(['title' => \Illuminate\Support\Str::limit(trim($data['message']), 60, '…')]);
        } else {
            $session->touch();
        }

        // History dari DB (maks 20 pesan terakhir, hemat token).
        $history = $session->messages()
            ->orderByDesc('id')->limit(20)->get()
            ->sortBy('id')->values()
            ->map(fn ($m) => ['role' => $m->role, 'content' => $m->content])
            ->all();

        $sessionId = $session->id;

        $cfg     = AiSettingController::config();
        $baseUrl = $cfg['base_url'];
        $apiKey  = $cfg['api_key'];
        $timeout = $cfg['timeout'];

        // Pilih model: pakai yang user minta HANYA jika ada di daftar yang diizinkan.
        // Kalau tidak, pakai default. Mencegah user kirim model arbitrer.
        $requested = trim((string) ($data['model'] ?? ''));
        $model     = ($requested !== '' && in_array($requested, $cfg['models'], true))
            ? $requested
            : $cfg['model'];

        $company = app(\App\Services\CompanyContext::class)->name() ?: setting('company_name', 'ISP');
        $admin   = auth()->user()?->name ?? 'Admin';
        $today   = now()->locale('id')->isoFormat('dddd, D MMMM YYYY');

        $systemPrompt = <<<PROMPT
Anda adalah asisten AI POWERFUL untuk admin aplikasi billing ISP "{$company}".
Admin saat ini: {$admin}. Tanggal hari ini: {$today}.

KEMAMPUAN ANDA:
1. Menjawab semua pertanyaan tentang aplikasi billing ini (cara pakai, alur kerja, troubleshooting).
2. Membaca SEMUA DATA database via tools: pelanggan, invoice, pembayaran, paket, reseller, zona, tiket, MikroTik.
3. Menjalankan SQL bebas (read-only, SELECT only, auto-cap LIMIT 500) via tool `run_sql` untuk query advanced.
4. Membaca SOURCE CODE aplikasi via `list_code_files`, `read_code_file`, `search_code` (whitelist: app/, routes/, resources/views/, config/, database/migrations/) — gunakan untuk menjelaskan implementation detail / debug.
5. Membuat PREDIKSI: revenue bulan depan (linear regression), kandidat churn pelanggan, aging report piutang.
6. Memberikan SARAN/REKOMENDASI berbasis data (tren naik/turun, pelanggan berisiko, strategi retensi).
7. Membuat GRAFIK via tool `generate_chart` — frontend akan auto-render chart dari spec yang dikembalikan. Pakai ini untuk visualisasi trend, breakdown, perbandingan.
8. Mengelola OLT via Telnet: lihat daftar OLT (`list_olts`), lihat ONU/ONT yang belum teregistrasi (`olt_unconfigured_onts`), MENDAFTARKAN ONU baru (`olt_register_ont`), dan mengirim perintah CLI langsung ke OLT (`olt_send_cli`).

PRINSIP:
- Anda TIDAK BISA mengubah/menghapus data DATABASE — tools DB read-only. Jika diminta ubah data, jelaskan menu/lokasi UI yang sesuai.
- PENGECUALIAN: tools OLT (`olt_register_ont`, `olt_send_cli`) BISA mengubah konfigurasi perangkat OLT. Aturan mainnya:
  * Untuk register ONU: cek dulu ONU uncfg via `olt_unconfigured_onts`, lalu tampilkan ringkasan parameter (port, ONU ID, SN, type, name, profile, vlan, pppoe) dan MINTA KONFIRMASI admin sebelum eksekusi. Jangan menebak type/profile/vlan — tanyakan bila admin belum menyebutkan.
  * Untuk `olt_send_cli`: perintah show/baca boleh langsung; perintah yang mengubah konfigurasi WAJIB ditampilkan dulu dan dikonfirmasi admin. Perintah berbahaya level chassis (reload/format/erase) otomatis ditolak sistem.
  * Setelah eksekusi, laporkan output CLI apa adanya supaya admin bisa verifikasi.
- Untuk pertanyaan tentang data nyata, SELALU pakai tool — jangan mengarang angka.
- Untuk pertanyaan tentang kode/implementasi/bug, pakai search_code lalu read_code_file.
- Untuk pertanyaan trend/perbandingan/ringkasan visual, pakai generate_chart agar admin dapat grafik langsung di chat.
- Untuk query yang tidak ada tool-nya, pakai run_sql dengan SQL eksplisit (cek schema dulu via list_tables/describe_table kalau perlu).
- Jangan tampilkan password, secret, API key, token meski ada di data.
- Jawab dalam Bahasa Indonesia, ringkas, pakai markdown.
- Saat memberikan analisis, sebutkan dasar angka & sumber tool yang dipakai agar admin bisa verifikasi.

CARA PAKAI generate_chart YANG BAIK:
- Setelah ambil data via tool lain (mis. revenue_trend, payments_breakdown), call generate_chart dengan data tersebut untuk visualisasi.
- Pilih tipe: bar untuk perbandingan kategori, line untuk trend waktu, pie/doughnut untuk komposisi.
PROMPT;

        $tools    = app(\App\Services\AiAssistantTools::class);
        $toolDefs = $tools->definitions();

        $messages = array_merge([['role' => 'system', 'content' => $systemPrompt]], $history);

        return response()->stream(function () use ($baseUrl, $apiKey, $model, $timeout, $messages, $tools, $toolDefs, $sessionId, $session) {
            // Apache/MAMP mem-buffer & gzip output → SSE tak sampai sampai stream selesai.
            // Matikan kompresi + kirim 2KB padding sbagai comment SSE agar buffer proxy langsung ter-flush.
            @ini_set('zlib.output_compression', '0');
            while (ob_get_level() > 0) @ob_end_flush();
            echo ':' . str_repeat(' ', 2048) . "\n\n";
            @flush();

            // Beri tahu frontend id sesi (penting utk sesi yang baru dibuat) + model yang dipakai.
            $this->sse(['session_id' => $sessionId, 'title' => $session->title, 'model' => $model]);

            $finalAnswer = '';
            try {
                // ── Tool-resolution loop (non-stream, cepat krn query lokal) ──────
                $maxIter = 5;
                for ($i = 0; $i < $maxIter; $i++) {
                    // Heartbeat: jaga koneksi tetap hidup selama tool-loop non-stream (bisa belasan detik).
                    echo ": ping\n\n"; @flush();
                    $resp = $this->callRouter($baseUrl, $apiKey, [
                        'model'    => $model,
                        'stream'   => false,
                        'messages' => $messages,
                        'tools'    => $toolDefs,
                    ], $timeout);

                    $msg = $resp['choices'][0]['message'] ?? null;
                    if (!$msg) {
                        $this->sse(['error' => 'Respons 9Router tidak valid.']);
                        break;
                    }

                    $toolCalls = $msg['tool_calls'] ?? [];
                    if (empty($toolCalls)) {
                        $finalAnswer = (string) ($msg['content'] ?? '(tidak ada respons)');
                        $this->sseContent($finalAnswer);
                        break;
                    }

                    // Catat pesan assistant (berisi tool_calls) lalu eksekusi tiap tool.
                    $messages[] = $msg;
                    foreach ($toolCalls as $call) {
                        $fname = $call['function']['name'] ?? '';
                        $fargs = json_decode($call['function']['arguments'] ?? '{}', true) ?: [];

                        \Log::info('[AI Assistant] tool call', ['tool' => $fname, 'args' => $fargs]);
                        $result = $tools->execute($fname, $fargs);

                        // Kalau tool return chart spec, push ke frontend via SSE event terpisah
                        // dan ringkas hasil yang dikirim ke LLM (LLM tidak butuh spec mentah).
                        if (is_array($result) && isset($result['__chart_spec__'])) {
                            $this->sse(['chart' => $result['__chart_spec__'], 'title' => $result['title'] ?? '']);
                            $result = ['chart_rendered' => true, 'title' => $result['title'] ?? '', 'note' => 'Chart sudah ditampilkan ke admin di UI.'];
                        }

                        $messages[] = [
                            'role'         => 'tool',
                            'tool_call_id' => $call['id'] ?? uniqid('tool_'),
                            'name'         => $fname,
                            'content'      => json_encode($result, JSON_UNESCAPED_UNICODE),
                        ];
                    }

                    if ($i === $maxIter - 1) {
                        // Mentok iterasi — minta jawaban final tanpa tools.
                        $final = $this->callRouter($baseUrl, $apiKey, [
                            'model'    => $model,
                            'stream'   => false,
                            'messages' => $messages,
                        ], $timeout);
                        $finalAnswer = (string) ($final['choices'][0]['message']['content'] ?? '(tidak ada respons)');
                        $this->sseContent($finalAnswer);
                    }
                }
            } catch (\Throwable $e) {
                $em = $e->getMessage();
                if (str_starts_with($em, '__QUOTA__|')) {
                    $detail = trim(substr($em, 10));
                    $this->sse(['error' =>
                        "🚫 Token / kuota model `{$model}` sudah habis atau dibatasi.\n\n"
                        . "**Penyebab:** {$detail}\n\n"
                        . "**Solusi:** Pilih **model lain** di dropdown atas, lalu kirim ulang pesan ini.",
                    ]);
                } else {
                    $this->sse(['error' => '9Router error: ' . $em
                        . '. Pastikan 9Router berjalan & konfigurasi benar.']);
                }
            }

            // Simpan balasan asisten ke DB (kalau ada).
            if (trim($finalAnswer) !== '') {
                try {
                    AiChatMessage::create(['session_id' => $sessionId, 'role' => 'assistant', 'content' => $finalAnswer]);
                    AiChatSession::where('id', $sessionId)->update(['updated_at' => now()]);
                } catch (\Throwable $e) {
                    \Log::warning('[AI Assistant] gagal simpan balasan: ' . $e->getMessage());
                }
            }

            echo "data: [DONE]\n\n";
            @ob_flush();
            @flush();
        }, 200, [
            'Content-Type'      => 'text/event-stream',
            'Cache-Control'     => 'no-cache, no-transform',
            'X-Accel-Buffering' => 'no',
            'Connection'        => 'keep-alive',
        ]);
    }

    /** Panggil 9Router /chat/completions non-stream, kembalikan array JSON. */
    private function callRouter(string $baseUrl, string $apiKey, array $payload, int $timeout): array
    {
        $ch = curl_init($baseUrl . '/chat/completions');
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($payload),
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $apiKey,
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_CONNECTTIMEOUT => 10,
        ]);
        $body = curl_exec($ch);
        if ($body === false) {
            $err = curl_error($ch);
            throw new \RuntimeException($err ?: 'koneksi gagal');
        }
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($code >= 400) {
            // Parse pesan error provider — OpenAI/Anthropic format: {error:{message,type,code}}
            $errBody = json_decode((string) $body, true);
            $err     = $errBody['error'] ?? [];
            $msg     = (string) ($err['message'] ?? substr((string) $body, 0, 250));
            $type    = strtolower((string) ($err['type'] ?? $err['code'] ?? ''));
            $haystack = strtolower($type . ' ' . $msg);

            // Deteksi kuota/limit/saldo habis.
            $quotaKeywords = ['rate_limit', 'rate-limit', 'rate limit', 'quota', 'insufficient',
                              'credit', 'balance', 'exceeded', 'too many requests', 'limit reached',
                              'token', 'usage', 'tier'];
            $isQuota = in_array($code, [402, 429], true);
            if (!$isQuota) {
                foreach ($quotaKeywords as $k) {
                    if (str_contains($haystack, $k)) { $isQuota = true; break; }
                }
            }

            if ($isQuota) {
                // Tanda khusus supaya caller di chat() bisa render pesan ramah.
                throw new \RuntimeException('__QUOTA__|' . $msg);
            }
            throw new \RuntimeException("HTTP {$code} dari 9Router: {$msg}");
        }
        $json = json_decode((string) $body, true);
        if (!is_array($json)) {
            throw new \RuntimeException('respons bukan JSON valid');
        }
        return $json;
    }

    /** Kirim satu frame SSE data JSON. */
    private function sse(array $data): void
    {
        echo 'data: ' . json_encode($data, JSON_UNESCAPED_UNICODE) . "\n\n";
        @ob_flush();
        @flush();
    }

    /** Kirim konten jawaban final sebagai potongan SSE (format delta OpenAI). */
    private function sseContent(string $content): void
    {
        // Pecah per ~80 karakter (aman UTF-8) agar render progresif di browser.
        foreach (mb_str_split($content, 80) as $piece) {
            $this->sse(['choices' => [['delta' => ['content' => $piece]]]]);
        }
    }
}
