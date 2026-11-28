<?php

namespace App\Http\Controllers\Features;

use App\Http\Controllers\Controller;
use App\Support\Features\BankMutation\BankMutation;
use App\Support\Features\BankMutation\MutationParser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Webhook mutasi rekening gaya Moota: POST /webhook/mutasi-bank
 *   Body  : JSON array mutasi [{mutation_id, date, description, amount, type: CR|DB, account_number, ...}]
 *           (juga diterima {"mutations":[...]} / {"data":[...]} / satu objek).
 *   Header: Signature (atau X-Signature / X-Moota-Signature / X-Hub-Signature-256 "sha256=...")
 *           = hex HMAC-SHA256(body mentah, rahasia webhook di pengaturan Mutasi Bank). FAIL-CLOSED.
 * Debit tidak pernah diproses. Idempoten per mutation_id (kirim ulang = "duplicate").
 */
class BankMutationWebhookController extends Controller
{
    public function handle(Request $request)
    {
        if (!BankMutation::enabled()) {
            return response()->json(['success' => false, 'message' => 'Mutasi Bank nonaktif.'], 403);
        }
        if (!BankMutation::ready(BankMutation::CONN)) {
            return response()->json(['success' => false, 'message' => 'Tabel Mutasi Bank belum ada.'], 503);
        }

        $raw = (string) $request->getContent();
        $signature = $request->header('Signature')
            ?? $request->header('X-Signature')
            ?? $request->header('X-Moota-Signature')
            ?? $request->header('X-Hub-Signature-256');
        if (!BankMutation::verifySignature($raw, $signature)) {
            Log::warning('[BankMutationWebhook] signature tidak valid / rahasia belum diisi', ['ip' => $request->ip()]);
            return response()->json(['success' => false, 'message' => 'Signature tidak valid.'], 401);
        }

        $payload = json_decode($raw, true);
        if (!is_array($payload)) {
            return response()->json(['success' => false, 'message' => 'Body bukan JSON.'], 422);
        }

        try {
            $sum = BankMutation::ingest(MutationParser::webhookItems($payload), 'webhook');
        } catch (\Throwable $e) {
            Log::error('[BankMutationWebhook] gagal: ' . $e->getMessage(), ['file' => $e->getFile() . ':' . $e->getLine()]);
            return response()->json(['success' => false, 'message' => 'Gagal memproses mutasi.'], 500);
        }
        unset($sum['ids']);

        return response()->json(['success' => true] + $sum);
    }
}
