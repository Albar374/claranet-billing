<?php

namespace App\Http\Controllers;

use App\Models\NotificationChannel;
use App\Models\WhatsappGateway;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class QiscusController extends Controller
{
    public function index()
    {
        $gateway  = WhatsappGateway::where('provider', 'qiscus')->latest()->first();
        $channels = NotificationChannel::orderBy('id')->get();
        return view('qiscus.index', compact('gateway', 'channels'));
    }

    public function saveGateway(Request $request)
    {
        $request->validate([
            'name'              => 'required|string|max:100',
            'qiscus_app_id'     => 'required|string',
            'qiscus_channel_id' => 'required|integer',
            'api_key'           => 'required|string',
        ]);

        $extra = [
            'app_id'    => $request->qiscus_app_id,
            'channel_id'=> (int) $request->qiscus_channel_id,
        ];

        $gateway = WhatsappGateway::where('provider', 'qiscus')->first();

        if ($gateway) {
            if ($request->boolean('is_default')) {
                WhatsappGateway::where('id', '!=', $gateway->id)->update(['is_default' => false]);
            }
            $gateway->update([
                'name'       => $request->name,
                'api_key'    => $request->api_key,
                'is_active'  => $request->boolean('is_active', true),
                'is_default' => $request->boolean('is_default'),
                'extra'      => $extra,
            ]);
        } else {
            if ($request->boolean('is_default')) {
                WhatsappGateway::query()->update(['is_default' => false]);
            }
            WhatsappGateway::create([
                'name'       => $request->name,
                'provider'   => 'qiscus',
                'api_url'    => null,
                'api_key'    => $request->api_key,
                'sender_number' => null,
                'is_active'  => $request->boolean('is_active', true),
                'is_default' => $request->boolean('is_default'),
                'extra'      => $extra,
            ]);
        }

        return back()->with('success', 'Konfigurasi Qiscus berhasil disimpan.');
    }

    public function saveTemplates(Request $request)
    {
        $templates = $request->input('templates', []);

        foreach ($templates as $id => $data) {
            // Params: textarea "nama_pelanggan,nomor_invoice,total" → JSON array
            $paramsRaw = trim($data['params'] ?? '');
            $params    = null;
            if ($paramsRaw) {
                $params = json_encode(
                    array_values(array_filter(array_map('trim', explode(',', $paramsRaw))))
                );
            }

            NotificationChannel::where('id', $id)->update([
                'qiscus_template_name'      => $data['template_name'] ?? null,
                'qiscus_template_namespace' => $data['template_namespace'] ?? null,
                'qiscus_language_code'      => $data['language_code'] ?? 'id',
                'qiscus_template_params'    => $params,
            ]);
        }

        return back()->with('success', 'Template Qiscus berhasil disimpan.');
    }

    public function test(Request $request)
    {
        $gateway = WhatsappGateway::where('provider', 'qiscus')->first();
        if (!$gateway) {
            return response()->json(['success' => false, 'message' => 'Gateway Qiscus belum dikonfigurasi.']);
        }

        $extra     = $gateway->extra ?? [];
        $appId     = $extra['app_id']    ?? '';
        $channelId = $extra['channel_id'] ?? '';

        if (!$appId || !$channelId) {
            return response()->json(['success' => false, 'message' => 'App ID atau Channel ID belum diisi.']);
        }

        try {
            $r = Http::withHeaders([
                'Qiscus-App-Id'     => $appId,
                'Qiscus-Secret-Key' => $gateway->api_key,
                'Content-Type'      => 'application/json',
            ])->timeout(10)->get("https://omnichannel.qiscus.com/api/v1/auth/verify");

            $ok = $r->successful();
            return response()->json([
                'success' => $ok,
                'message' => $ok
                    ? 'Koneksi ke Qiscus berhasil (HTTP ' . $r->status() . ')'
                    : 'Qiscus merespons HTTP ' . $r->status() . ': ' . $r->body(),
            ]);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => 'Gagal: ' . $e->getMessage()]);
        }
    }
}
