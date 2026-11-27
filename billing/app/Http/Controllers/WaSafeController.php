<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\WaBroadcast;
use App\Models\WaBroadcastItem;
use App\Support\Features\WaSafe\WaSafe;
use App\Support\Features\WaSafe\WaSafeBroadcast;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Mode Aman Broadcast WA: tombol satu klik, form detail, halaman Antrian Broadcast,
 * jeda/lanjut/batal, dan unduh kontak (.vcf). Route bernama whatsapp.safe.* →
 * permission whatsapp.index (CheckMenuAccess).
 */
class WaSafeController extends Controller
{
    public function enable()
    {
        WaSafe::enable();
        return back()->with('success', 'Mode Aman Broadcast aktif: simpan kontak, jeda acak 20–60 detik, teks acak, batch 10 menunggu 6 balasan, maks 256 pesan/hari.');
    }

    public function disable()
    {
        WaSafe::disable();
        return back()->with('success', 'Mode Aman Broadcast dimatikan. Broadcast berikutnya dikirim langsung seperti biasa (antrian yang sudah ada tetap diproses).');
    }

    public function saveSettings(Request $request)
    {
        $data = $request->validate([
            'wa_safe_delay_min'         => 'required|integer|min:0|max:3600',
            'wa_safe_delay_max'         => 'required|integer|min:0|max:3600|gte:wa_safe_delay_min',
            'wa_safe_batch_size'        => 'required|integer|min:1|max:500',
            'wa_safe_min_replies'       => 'required|integer|min:0|lte:wa_safe_batch_size',
            'wa_safe_reply_timeout_min' => 'required|integer|min:0|max:10080',
            'wa_safe_daily_cap'         => 'required|integer|min:1|max:100000',
            'wa_safe_reply_cta'         => 'nullable|string|max:300',
            'wa_safe_save_contact'      => 'nullable|in:0,1',
        ], [
            'wa_safe_delay_max.gte'    => 'Jeda maksimum harus ≥ jeda minimum.',
            'wa_safe_min_replies.lte'  => 'Minimal balasan tidak boleh melebihi jumlah pesan per batch.',
        ]);
        $data['wa_safe_reply_cta']    = (string) ($data['wa_safe_reply_cta'] ?? '');
        $data['wa_safe_save_contact'] = $request->input('wa_safe_save_contact') === '1' ? '1' : '0';
        WaSafe::saveDetail($data);
        return back()->with('success', 'Detail Mode Aman disimpan.');
    }

    public function queue()
    {
        $ready = WaSafe::ready();
        $cfg = WaSafe::config();
        $sentToday = WaSafeBroadcast::sentToday();
        $broadcasts = $ready
            ? WaBroadcast::orderByRaw("CASE WHEN status IN ('running','queued') THEN 0 WHEN status='paused' THEN 1 ELSE 2 END")
                ->orderByDesc('id')->paginate(20)
            : null;
        $states = [];
        if ($broadcasts) {
            foreach ($broadcasts as $b) $states[$b->id] = WaSafeBroadcast::stateText($b, $cfg, $sentToday);
        }
        return view('whatsapp.safe-queue', compact('ready', 'cfg', 'sentToday', 'broadcasts', 'states'));
    }

    public function show(Request $request, int $broadcast)
    {
        abort_unless(WaSafe::ready(), 404);
        $b = WaBroadcast::findOrFail($broadcast);
        $cfg = WaSafe::config();
        $status = $request->input('status');
        $items = WaBroadcastItem::where('broadcast_id', $b->id)
            ->when(in_array($status, ['pending', 'sent', 'failed', 'skipped', 'replied'], true), function ($q) use ($status) {
                $status === 'replied' ? $q->whereNotNull('replied_at') : $q->where('status', $status);
            })
            ->orderBy('id')->paginate(50)->withQueryString();
        $state = WaSafeBroadcast::stateText($b, $cfg);
        return view('whatsapp.safe-show', compact('b', 'cfg', 'items', 'state', 'status'));
    }

    public function pause(int $broadcast)
    {
        $b = $this->find($broadcast);
        if ($b->isActive()) $b->update(['status' => 'paused']);
        return back()->with('success', 'Broadcast dijeda.');
    }

    public function resume(int $broadcast)
    {
        $b = $this->find($broadcast);
        if ($b->status === 'paused') $b->update(['status' => 'running', 'last_error' => null]);
        return back()->with('success', 'Broadcast dilanjutkan — dikirim otomatis oleh antrian.');
    }

    public function cancel(int $broadcast)
    {
        $b = $this->find($broadcast);
        if (in_array($b->status, ['queued', 'running', 'paused'], true)) {
            WaBroadcastItem::where('broadcast_id', $b->id)->where('status', 'pending')
                ->update(['status' => 'skipped', 'error' => 'Dibatalkan admin', 'updated_at' => now()]);
            $b->update(['status' => 'cancelled', 'finished_at' => now(), 'next_send_at' => null]);
        }
        return back()->with('success', 'Broadcast dibatalkan. Pesan yang belum terkirim tidak akan dikirim.');
    }

    /** Unduh kontak vCard 3.0: penerima broadcast tertentu, atau semua pelanggan ber-nomor WA. */
    public function vcf(Request $request)
    {
        $conn = DB::getDefaultConnection();
        $contacts = [];
        if ($request->filled('broadcast') && WaSafe::ready()) {
            $b = WaBroadcast::findOrFail((int) $request->input('broadcast'));
            $items = WaBroadcastItem::where('broadcast_id', $b->id)->orderBy('id')->get(['customer_id', 'phone', 'name']);
            $codes = WaSafeBroadcast::customerCodes($conn, $items->pluck('customer_id')->filter()->all());
            foreach ($items as $i) {
                $contacts[] = ['phone' => $i->phone, 'name' => WaSafeBroadcast::contactName($i->name, $codes[$i->customer_id] ?? null, $i->phone)];
            }
            $file = 'kontak-broadcast-' . $b->id . '.vcf';
        } else {
            $seen = [];
            Customer::query()->whereNotNull('whatsapp')->where('whatsapp', '!=', '')
                ->select(['id', 'customer_id', 'name', 'whatsapp'])
                ->chunkById(1000, function ($rows) use (&$contacts, &$seen) {
                    foreach ($rows as $c) {
                        $phone = Customer::normalizePhoneNumber($c->whatsapp);
                        if ($phone === '' || isset($seen[$phone])) continue;
                        $seen[$phone] = true;
                        $contacts[] = ['phone' => $phone, 'name' => WaSafeBroadcast::contactName($c->name, $c->customer_id, $phone)];
                    }
                });
            $file = 'kontak-pelanggan-wa.vcf';
        }

        return response(WaSafeBroadcast::vcard($contacts), 200, [
            'Content-Type'        => 'text/vcard; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="' . $file . '"',
        ]);
    }

    private function find(int $id): WaBroadcast
    {
        abort_unless(WaSafe::ready(), 404);
        return WaBroadcast::findOrFail($id);
    }
}
