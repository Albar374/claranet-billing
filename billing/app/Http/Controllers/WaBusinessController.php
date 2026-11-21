<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Services\WaMetaService;
use Illuminate\Http\Request;

class WaBusinessController extends Controller
{
    public function index()
    {
        $cfg = WaMetaService::config();
        return view('wa-business.index', [
            'phoneId'     => $cfg['phone_id'],
            'wabaId'      => $cfg['waba_id'],
            'version'     => $cfg['version'],
            'enabled'     => $cfg['enabled'],
            'hasToken'    => $cfg['token'] !== '',
            'configured'  => WaMetaService::isConfigured(),
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'wa_meta_phone_id' => 'required|string|max:60',
            'wa_meta_waba_id'  => 'nullable|string|max:60',
            'wa_meta_token'    => 'nullable|string|max:600',
            'wa_meta_version'  => 'nullable|string|max:10',
            'wa_meta_enabled'  => 'nullable|boolean',
        ]);

        Setting::set('wa_meta_phone_id', trim($data['wa_meta_phone_id']), 'WhatsApp Business Phone Number ID', 'text', 'wa_meta');
        Setting::set('wa_meta_waba_id',  trim((string) ($data['wa_meta_waba_id'] ?? '')), 'WhatsApp Business Account ID', 'text', 'wa_meta');
        Setting::set('wa_meta_version',  trim((string) ($data['wa_meta_version'] ?? WaMetaService::DEFAULT_VERSION)), 'Graph API Version', 'text', 'wa_meta');
        Setting::set('wa_meta_enabled',  $request->boolean('wa_meta_enabled') ? '1' : '0', 'WhatsApp Business Aktif', 'text', 'wa_meta');

        // Token hanya di-update kalau diisi (kosong = pertahankan).
        if (!empty($data['wa_meta_token'])) {
            Setting::set('wa_meta_token', trim($data['wa_meta_token']), 'WhatsApp Business Access Token', 'text', 'wa_meta');
        }

        return back()->with('success', 'Pengaturan WhatsApp Business berhasil disimpan.');
    }

    /** Cek konfigurasi dgn ping ke Meta Graph API. */
    public function test(Request $request)
    {
        // Pakai nilai dari form (kalau ada) sehingga bisa test sebelum save
        if ($request->filled('wa_meta_phone_id')) Setting::set('wa_meta_phone_id', trim($request->input('wa_meta_phone_id')), '', 'text', 'wa_meta');
        if ($request->filled('wa_meta_token'))    Setting::set('wa_meta_token',    trim($request->input('wa_meta_token')),    '', 'text', 'wa_meta');

        $svc  = new WaMetaService();
        $ping = $svc->ping();

        if (!$ping['ok']) {
            return response()->json(['ok' => false, 'message' => 'Ping gagal: ' . $ping['error']]);
        }
        $info = $ping['info'];
        return response()->json([
            'ok'      => true,
            'message' => 'Terhubung. ' . ($info['verified_name'] ?? '-')
                . ' (' . ($info['display_phone_number'] ?? '-') . ')'
                . ' · kualitas: ' . ($info['quality_rating'] ?? '-'),
            'info'    => $info,
        ]);
    }

    /** Kirim pesan tes ke nomor admin. */
    public function sendTest(Request $request)
    {
        $data = $request->validate([
            'to'      => 'required|string|max:20',
            'message' => 'nullable|string|max:500',
        ]);

        if (!WaMetaService::isConfigured()) {
            return response()->json(['ok' => false, 'message' => 'WhatsApp Business belum dikonfigurasi atau dinonaktifkan.']);
        }

        $svc = new WaMetaService();
        $msg = $data['message'] ?: ('🔔 Test WhatsApp Business dari ' . setting('company_name', 'aplikasi billing') . '. Konfigurasi berhasil.');
        $res = $svc->sendText($data['to'], $msg);

        if (!$res['ok']) {
            $extra = '';
            // Pesan ramah utk error umum 24-hour window.
            if (str_contains(strtolower($res['error'] ?? ''), 'template')
                || str_contains(strtolower($res['error'] ?? ''), '24')) {
                $extra = ' (Catatan: pesan teks bebas hanya jalan dalam 24 jam setelah customer kirim pesan ke nomor bisnis. Di luar itu pakai template.)';
            }
            return response()->json(['ok' => false, 'message' => 'Gagal: ' . $res['error'] . $extra]);
        }
        return response()->json(['ok' => true, 'message' => 'Pesan tes terkirim. ID: ' . ($res['message_id'] ?? '-')]);
    }
}
