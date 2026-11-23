<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Services\ActivityLogger;
use App\Services\CompanyContext;
use App\Services\IntegrasiGateway;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Pengaturan › Integrasi › MyAsistant (bot CS WhatsApp, /api/integrasi).
 *
 * - Status & rotasi kunci layanan (hanya Developer/Administrator). Kunci BARU
 *   ditampilkan sekali lewat flash session; kunci lama tidak pernah ditampilkan.
 * - Konfigurasi: aktif/nonaktif, batas permintaan, aturan verifikasi ID pelanggan
 *   (disimpan di tabel settings, grup `integrasi`).
 * - Daftar nomor yang terverifikasi lewat ID pelanggan + tombol cabut.
 * - Panggilan terakhir dari system_logs (DB A).
 * Dokumentasi endpoint: docs/integrasi-myasistant.md
 */
class IntegrasiSettingController extends Controller
{
    private const MENU = 'integrasi-myasistant.index';

    public function index(IntegrasiGateway $gateway): View
    {
        $settings = [];
        foreach (array_keys(IntegrasiGateway::SETTING_DEFAULTS) as $name) {
            $settings[$name] = IntegrasiGateway::setting($name);
        }

        $logs = collect();
        try {
            $logs = DB::connection(CompanyContext::CONNECTION_A)->table('system_logs')
                ->where('type', IntegrasiGateway::LOG_TYPE)
                ->latest('id')->limit(25)
                ->get(['id', 'action', 'description', 'level', 'user_name', 'metadata', 'created_at'])
                ->map(function ($l) {
                    $l->meta = json_decode((string) $l->metadata, true) ?: [];
                    return $l;
                });
        } catch (\Throwable) {
            // tabel log tak tersedia → halaman tetap tampil
        }

        return view('settings.integrasi-myasistant', [
            'status'    => IntegrasiGateway::status(),
            'settings'  => $settings,
            'verified'  => $gateway->verifiedSenders(),
            'logs'      => $logs,
            'canEdit'   => (bool) auth()->user()?->canEditMenu(self::MENU),
            'canRotate' => (bool) auth()->user()?->hasAnyRole(['Developer', 'Administrator']),
            'tools'     => IntegrasiGateway::customerToolNames(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        abort_unless(auth()->user()?->canEditMenu(self::MENU), 403, 'Anda tidak punya akses mengubah pengaturan integrasi.');

        $data = $request->validate([
            'enabled'        => 'nullable|boolean',
            'rate_limit'     => 'required|integer|min:10|max:5000',
            'verifikasi_jam' => 'required|integer|min:1|max:720',
            'verif_mode'     => 'required|in:' . implode(',', IntegrasiGateway::VERIFY_MODES),
            'verif_max_wa'   => 'required|integer|min:1|max:50',
            'verif_max_id'   => 'required|integer|min:1|max:100',
            'supervisor'     => 'nullable|boolean',
            'tiket_supervisor' => 'nullable|boolean',
            'teknisi'        => 'nullable|boolean',
            'helpdesk'       => 'nullable|boolean',
            'sales'          => 'nullable|boolean',
            'admin_staf'     => 'nullable|boolean',
            'putus_sesi'     => 'nullable|boolean',
            'owner'          => 'nullable|boolean',
        ], [], [
            'rate_limit'     => 'batas permintaan',
            'verifikasi_jam' => 'lama verifikasi',
            'verif_mode'     => 'syarat verifikasi',
            'verif_max_wa'   => 'maks. salah per nomor',
            'verif_max_id'   => 'maks. salah per ID pelanggan',
        ]);
        $data['enabled'] = $request->boolean('enabled') ? '1' : '0';
        // Checkbox: tidak dikirim browser saat tidak dicentang, jadi nilainya
        // ditentukan di sini agar mematikan saklar benar-benar tersimpan.
        $data['supervisor'] = $request->boolean('supervisor') ? '1' : '0';
        $data['tiket_supervisor'] = $request->boolean('tiket_supervisor') ? '1' : '0';
        $data['teknisi']    = $request->boolean('teknisi') ? '1' : '0';
        // Checkbox yang tidak dicentang tidak terkirim sama sekali, jadi setiap
        // peran harus ditulis eksplisit; tanpa ini mematikan satu peran tidak
        // pernah tersimpan.
        $data['helpdesk']   = $request->boolean('helpdesk') ? '1' : '0';
        $data['sales']      = $request->boolean('sales') ? '1' : '0';
        $data['admin_staf'] = $request->boolean('admin_staf') ? '1' : '0';
        $data['putus_sesi'] = $request->boolean('putus_sesi') ? '1' : '0';
        $data['owner']      = $request->boolean('owner') ? '1' : '0';

        $before = [];
        foreach (array_keys($data) as $k) $before[$k] = IntegrasiGateway::setting($k);
        IntegrasiGateway::saveSettings($data);

        $changed = array_keys(array_diff_assoc(array_map('strval', $data), $before));
        if ($changed) {
            ActivityLogger::log(IntegrasiGateway::LOG_TYPE, 'integrasi.settings.updated',
                'Pengaturan integrasi MyAsistant diubah: ' . implode(', ', $changed),
                ['level' => 'notice', 'metadata' => ['before' => array_intersect_key($before, array_flip($changed)),
                                                      'after'  => array_intersect_key($data, array_flip($changed))]]);
        }

        return redirect()->route(self::MENU)->with('success', $changed ? 'Pengaturan integrasi disimpan.' : 'Tidak ada perubahan.');
    }

    public function rotate(): RedirectResponse
    {
        abort_unless(auth()->user()?->hasAnyRole(['Developer', 'Administrator']), 403,
            'Hanya Developer/Administrator yang dapat merotasi kunci integrasi.');

        $existed = IntegrasiGateway::currentKey() !== null;
        $key = IntegrasiGateway::rotateKey();
        ActivityLogger::log(IntegrasiGateway::LOG_TYPE, $existed ? 'integrasi.key.rotated' : 'integrasi.key.created',
            ($existed ? 'Kunci layanan integrasi dirotasi' : 'Kunci layanan integrasi dibuat') . ' dari Pengaturan',
            ['level' => 'notice']);

        return redirect()->route(self::MENU)
            ->with('integrasi_new_key', $key)
            ->with('success', $existed
                ? 'Kunci integrasi dirotasi. Kunci lama sudah tidak berlaku.'
                : 'Kunci integrasi dibuat.');
    }

    /** Cabut verifikasi ID pelanggan untuk satu nomor pengirim. */
    public function destroyVerification(Request $request, IntegrasiGateway $gateway): RedirectResponse
    {
        abort_unless(auth()->user()?->canEditMenu(self::MENU), 403, 'Anda tidak punya akses mengubah pengaturan integrasi.');

        $wa = Customer::normalizePhoneNumber((string) $request->input('whatsapp'));
        abort_if(strlen($wa) < 10 || strlen($wa) > 15, 422, 'Nomor WhatsApp tidak valid.');

        $gateway->forgetVerification($wa);
        ActivityLogger::log(IntegrasiGateway::LOG_TYPE, 'integrasi.verifikasi.revoked',
            'Verifikasi ID pelanggan untuk nomor ' . substr($wa, 0, 4) . '****' . substr($wa, -4) . ' dicabut dari Pengaturan',
            ['level' => 'notice']);

        return redirect()->route(self::MENU)->with('success', 'Verifikasi nomor ' . $wa . ' dicabut.');
    }
}
