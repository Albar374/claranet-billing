<?php

namespace App\Services;

use App\Http\Controllers\AiSettingController;
use App\Models\WhatsappConversation;
use App\Models\WhatsappMessage;
use Illuminate\Support\Facades\Log;

/**
 * Customer Service Online — AI penjawab pesan pengaduan pelanggan (chat awal).
 * Memakai backend AI yang sama dengan AI Assistant (9Router, OpenAI-compatible)
 * sehingga BISA integrasi ke banyak model AI (daftar model di Pengaturan AI +
 * pilihan model khusus CS di halaman CS Online).
 */
class CsAiService
{
    /** Marker yang boleh dipakai AI untuk minta dialihkan ke agen manusia. */
    private const HANDOFF_MARKER = '[HANDOFF]';

    /** Apakah CS AI aktif (toggle CS + AI Assistant enabled + kredensial ada). */
    public function enabled(): bool
    {
        if ((string) setting('cs_ai_enabled', '0') !== '1') return false;
        $cfg = AiSettingController::config();
        if (!$cfg['enabled']) return false;
        return $cfg['api_key'] !== '' || str_contains($cfg['base_url'], 'localhost');
    }

    /**
     * Apakah CS AI menangani sesi/gateway lokal ini? Auto-reply HANYA berlaku
     * untuk gateway yang di-set (cs_wa_session). Kosong = semua sesi (Otomatis).
     */
    public function handlesSession(?string $sessionId): bool
    {
        $set = trim((string) setting('cs_wa_session', ''));
        if ($set === '') return true;                 // Otomatis → semua sesi
        return $sessionId !== null && (string) $sessionId === $set;
    }

    /** Model AI yang dipakai CS (setting cs_ai_model, fallback default AI). */
    public function model(): string
    {
        $cfg = AiSettingController::config();
        $m = trim((string) setting('cs_ai_model', ''));
        return $m !== '' ? $m : $cfg['model'];
    }

    /**
     * Hasilkan balasan AI untuk percakapan. Return:
     *   ['text' => string, 'handoff' => bool]  atau  null bila gagal / kosong.
     */
    public function generateReply(WhatsappConversation $conversation): ?array
    {
        $cfg = AiSettingController::config();
        if (!$this->enabled()) return null;

        $history = $this->buildHistory($conversation);
        if (empty($history)) return null;

        $messages = array_merge(
            [['role' => 'system', 'content' => $this->systemPrompt($conversation)]],
            $history
        );

        try {
            // Catatan: JANGAN kirim `temperature` — sebagian model (mis. claude-sonnet-5)
            // menolaknya dengan HTTP 400 "temperature is deprecated for this model".
            $json = $this->callRouter($cfg['base_url'], $cfg['api_key'], [
                'model'      => $this->model(),
                'messages'   => $messages,
                'stream'     => false,
                'max_tokens' => 600,
            ], (int) $cfg['timeout']);
        } catch (\Throwable $e) {
            Log::warning('[CS AI] gagal generate: ' . $e->getMessage());
            return null;
        }

        $content = trim((string) ($json['choices'][0]['message']['content'] ?? ''));
        if ($content === '') return null;

        $handoff = false;
        if (stripos($content, self::HANDOFF_MARKER) !== false) {
            $handoff = true;
            $content = trim(str_ireplace(self::HANDOFF_MARKER, '', $content));
        }

        return ['text' => $content, 'handoff' => $handoff];
    }

    /** Riwayat percakapan → format OpenAI (in=user, out=assistant). Batasi 20 pesan. */
    private function buildHistory(WhatsappConversation $conversation): array
    {
        $msgs = $conversation->messages()
            ->whereIn('type', ['text', 'image'])
            ->orderByDesc('id')->limit(20)->get()->reverse();

        $out = [];
        foreach ($msgs as $m) {
            /** @var WhatsappMessage $m */
            $text = trim((string) ($m->content ?: $m->media_caption ?: ($m->type === 'image' ? '[mengirim gambar]' : '')));
            if ($text === '') continue;
            $out[] = [
                'role'    => $m->direction === 'in' ? 'user' : 'assistant',
                'content' => $text,
            ];
        }
        // Pastikan pesan terakhir dari pelanggan (user) — kalau tidak, tak perlu jawab.
        if (empty($out) || end($out)['role'] !== 'user') return [];
        return $out;
    }

    /** System prompt persona CS + konteks perusahaan & pelanggan. */
    private function systemPrompt(WhatsappConversation $conversation): string
    {
        $company = setting('company_name', config('app.name'));
        $custom  = trim((string) setting('cs_ai_system_prompt', ''));

        $ctx = "Kamu adalah asisten Customer Service online untuk ISP \"{$company}\". "
             . "Tugasmu menjawab pertanyaan & menangani PENGADUAN pelanggan lewat WhatsApp dengan ramah, "
             . "sopan, ringkas, dan berbahasa Indonesia. Jangan mengarang informasi. "
             . "Bila pelanggan melaporkan gangguan, minta detail secukupnya (ID pelanggan, alamat, gejala) "
             . "lalu beri langkah bantuan awal. "
             . "Bila pelanggan meminta bicara dengan manusia/agen, atau masalah butuh tindakan teknis/administratif "
             . "yang tidak bisa kamu selesaikan, akhiri jawaban dengan menuliskan " . self::HANDOFF_MARKER
             . " (marker ini akan disembunyikan dari pelanggan dan percakapan dialihkan ke agen).";

        // Konteks pelanggan (bila kontak sudah ter-link ke pelanggan).
        $contact = $conversation->contact;
        if ($contact && $contact->customer_id && ($cust = $contact->customer)) {
            $cust->loadMissing(['package', 'zone']);
            $status = $cust->service_status === 'isolir' ? 'ISOLIR (kemungkinan karena tunggakan)' : ($cust->status ?? '-');
            $ctx .= "\n\nData pelanggan terkait nomor ini:"
                  . "\n- Nama: " . ($cust->name ?? '-')
                  . "\n- ID Pelanggan: " . ($cust->customer_id ?? '-')
                  . "\n- Paket: " . ($cust->package?->name ?? '-')
                  . "\n- Zona: " . ($cust->zone?->name ?? '-')
                  . "\n- Status layanan: " . $status;
        } else {
            $ctx .= "\n\nNomor ini belum terhubung ke data pelanggan. Tanyakan ID pelanggan / nama untuk verifikasi bila perlu.";
        }

        if ($custom !== '') {
            $ctx .= "\n\nInstruksi tambahan dari admin:\n" . $custom;
        }
        return $ctx;
    }

    /** Panggil 9Router /chat/completions (non-stream) via HTTP client Laravel. */
    private function callRouter(string $baseUrl, string $apiKey, array $payload, int $timeout): array
    {
        $r = \Illuminate\Support\Facades\Http::withToken($apiKey)
            ->timeout($timeout > 0 ? $timeout : 120)
            ->connectTimeout(10)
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
