<?php

namespace App\Http\Controllers\Features;

use App\Http\Controllers\Controller;
use App\Models\IotAccount;
use App\Support\Features\Iot\Iot;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * MODUL PERANGKAT IoT — webhook publik POST /api/iot/hook/{token} (token unik per perangkat, dicari di koneksi A & B).
 * Body JSON {"values": {metric: angka}, "online": true} atau datar {metric: angka}. GET dengan query string juga
 * diterima (Shelly "actions" / perangkat sederhana yang hanya bisa memanggil URL). Saklar iot_enabled → 503.
 */
class IotHookController extends Controller
{
    public function __invoke(Request $request, string $token): JsonResponse
    {
        if (!Iot::enabled()) {
            return response()->json(['ok' => false, 'message' => 'Fitur perangkat IoT nonaktif.'], 503);
        }

        $found = Iot::findByHookToken($token);
        if (!$found) {
            return response()->json(['ok' => false, 'message' => 'Token tidak dikenal.'], 404);
        }
        [$conn, $device] = $found;

        if (!$device->is_active) {
            return response()->json(['ok' => false, 'message' => 'Perangkat nonaktif.'], 403);
        }

        $payload = $request->isMethod('get') ? $request->query() : $request->json()->all();
        if (!$payload && !$request->isMethod('get')) $payload = $request->all();
        [$values, $online] = Iot::parsePayload(is_array($payload) ? $payload : []);
        if (!$values && $online === null) {
            return response()->json(['ok' => false, 'message' => 'Tidak ada nilai yang valid.'], 422);
        }

        return Iot::onConnection($conn, function () use ($device, $values, $online) {
            $account = IotAccount::query()->find($device->account_id);
            if (!$account || !$account->is_active) {
                return response()->json(['ok' => false, 'message' => 'Akun perangkat nonaktif.'], 403);
            }
            // Webhook = tanda hidup: tanpa "online" eksplisit dianggap online.
            Iot::ingest($device, $values, $online ?? true);
            return response()->json(['ok' => true, 'accepted' => count($values)]);
        });
    }
}
