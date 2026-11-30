<?php

namespace App\Http\Controllers\Features;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Support\Features\Booking\BookingNotifier;
use Illuminate\Http\Request;

/**
 * BOOKING JADWAL PEMASANGAN — pengaturan pesan WhatsApp ke calon pelanggan
 * (konfirmasi, ubah jadwal, batal, pengingat H-1). Izin menu: booking.index (+ .edit untuk simpan).
 */
class BookingPublicAdminController extends Controller
{
    public function edit()
    {
        $templates = [];
        foreach (BookingNotifier::EVENTS as $e) {
            $templates[$e] = [
                'label'   => BookingNotifier::EVENT_LABELS[$e] ?? $e,
                'value'   => (string) setting('booking_wa_' . $e, ''),
                'default' => BookingNotifier::DEFAULT_TEMPLATES[$e] ?? '',
            ];
        }

        return view('features.booking.public.wa-templates', [
            'templates'  => $templates,
            'waEnabled'  => (string) setting('booking_wa_enabled', '1') === '1',
            'remindHour' => BookingNotifier::remindHour(),
            'variables'  => BookingNotifier::VARIABLES,
            'waGlobal'   => (bool) setting('whatsapp_enabled'),
        ]);
    }

    public function update(Request $request)
    {
        $rules = [
            'booking_wa_enabled'  => 'nullable|in:0,1',
            'booking_remind_hour' => 'required|integer|between:0,23',
        ];
        foreach (BookingNotifier::EVENTS as $e) $rules['booking_wa_' . $e] = 'nullable|string|max:2000';
        $data = $request->validate($rules);

        Setting::set('booking_wa_enabled', ($data['booking_wa_enabled'] ?? '0') === '1' ? '1' : '0', 'Booking: kirim WA ke calon pelanggan', 'text', 'booking');
        Setting::set('booking_remind_hour', (string) (int) $data['booking_remind_hour'], 'Booking: jam pengingat H-1', 'text', 'booking');
        foreach (BookingNotifier::EVENTS as $e) {
            $v = trim((string) ($data['booking_wa_' . $e] ?? ''));
            // Sama dengan bawaan → simpan kosong agar perbaikan template bawaan tetap terpakai.
            if ($v === trim(BookingNotifier::DEFAULT_TEMPLATES[$e] ?? '')) $v = '';
            Setting::set('booking_wa_' . $e, $v, 'Booking: template WA ' . (BookingNotifier::EVENT_LABELS[$e] ?? $e), 'textarea', 'booking');
        }

        return back()->with('success', 'Pengaturan WhatsApp jadwal pemasangan disimpan.');
    }
}
