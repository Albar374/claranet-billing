<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class ScheduleSettingController extends Controller
{
    /**
     * Default values for every schedule setting.
     * Keys here are persisted to the `settings` table and read by routes/console.php.
     */
    private const DEFAULTS = [
        // Auto generate invoice (bulanan)
        'sched_invoice_generate_enabled'   => '1',
        'sched_invoice_generate_day'       => '28',   // tanggal 1-28
        'sched_invoice_generate_time'      => '07:00',

        // Mark overdue + auto isolir (jalan tiap 30 detik, mulai setelah hari ke-N)
        'sched_overdue_enabled'            => '1',
        'sched_overdue_interval_seconds'   => '30',
        'invoice_due_days'                 => '5',
        'auto_suspend_days'                => '3',

        // Isolir invoice pelanggan baru (jam)
        'sched_new_customer_overdue_enabled' => '1',
        'new_customer_due_hours'             => '3',

        // WhatsApp reminder sebelum jatuh tempo
        'sched_wa_reminder_enabled'  => '1',
        'sched_wa_reminder_time'     => '09:00',
        'whatsapp_reminder_days'     => '3',

        // WhatsApp reminder setelah jatuh tempo (overdue)
        'sched_wa_overdue_enabled'   => '1',
        'sched_wa_overdue_time'      => '10:00',

        // FCM push notification untuk tagihan belum dibayar
        'sched_fcm_unpaid_enabled'   => '1',
        'sched_fcm_unpaid_time'      => '08:00',

        // DOKU auto-sync status pembayaran
        'sched_doku_sync_enabled'    => '1',
        'sched_doku_sync_seconds'    => '30',
        'doku_sync_recovery_days'    => '2',   // window scan recovery setelah downtime (hari)
        'doku_webhook_max_skew_seconds' => '600', // anti-replay window webhook (detik)

        // Fetch ONU data dari OLT
        'sched_onu_fetch_enabled'    => '1',
        'sched_onu_fetch_minutes'    => '5',

        // Proses pelanggan inactive terjadwal
        'sched_inactive_enabled'     => '1',
        'sched_inactive_time'        => '00:05',

        // Proses pelanggan off sementara → ISOLIR
        'sched_temp_off_enabled'     => '1',
        'sched_temp_off_time'        => '00:10',

        // Auto-generate invoice global flag (dipakai oleh InvoiceService juga)
        'auto_generate_invoice'      => '1',
        'default_billing_date'       => '1',
    ];

    public function index()
    {
        // Pastikan setiap key punya nilai default di DB
        foreach (self::DEFAULTS as $key => $val) {
            Setting::firstOrCreate(
                ['key' => $key],
                ['value' => $val, 'type' => 'text', 'group' => 'schedule', 'label' => $key]
            );
        }

        $s = [];
        foreach (array_keys(self::DEFAULTS) as $key) {
            $s[$key] = setting($key, self::DEFAULTS[$key]);
        }

        return view('settings.schedule', ['s' => $s]);
    }

    public function update(Request $request)
    {
        $request->validate([
            'sched_invoice_generate_day'     => 'nullable|integer|min:1|max:28',
            'sched_invoice_generate_time'    => 'nullable|date_format:H:i',
            'sched_overdue_interval_seconds' => 'nullable|integer|min:10|max:3600',
            'invoice_due_days'               => 'nullable|integer|min:0|max:60',
            'auto_suspend_days'              => 'nullable|integer|min:0|max:60',
            'new_customer_due_hours'         => 'nullable|integer|min:1|max:168',
            'sched_wa_reminder_time'         => 'nullable|date_format:H:i',
            'whatsapp_reminder_days'         => 'nullable|integer|min:0|max:30',
            'sched_wa_overdue_time'          => 'nullable|date_format:H:i',
            'sched_fcm_unpaid_time'          => 'nullable|date_format:H:i',
            'sched_doku_sync_seconds'        => 'nullable|integer|min:10|max:3600',
            'doku_sync_recovery_days'        => 'nullable|integer|min:1|max:14',
            'doku_webhook_max_skew_seconds'  => 'nullable|integer|min:60|max:3600',
            'sched_onu_fetch_minutes'        => 'nullable|integer|min:1|max:1440',
            'sched_inactive_time'            => 'nullable|date_format:H:i',
            'sched_temp_off_time'            => 'nullable|date_format:H:i',
            'default_billing_date'           => 'nullable|integer|min:1|max:28',
        ]);

        // Daftar key yang valid disimpan via halaman ini
        $allowedKeys = array_keys(self::DEFAULTS);

        // Toggle checkbox: kalau tidak dikirim, anggap "0"
        $toggleKeys = [
            'sched_invoice_generate_enabled',
            'sched_overdue_enabled',
            'sched_new_customer_overdue_enabled',
            'sched_wa_reminder_enabled',
            'sched_wa_overdue_enabled',
            'sched_fcm_unpaid_enabled',
            'sched_doku_sync_enabled',
            'sched_onu_fetch_enabled',
            'sched_inactive_enabled',
            'sched_temp_off_enabled',
            'auto_generate_invoice',
        ];

        foreach ($allowedKeys as $key) {
            if (in_array($key, $toggleKeys, true)) {
                $value = $request->has($key) ? '1' : '0';
            } else {
                $value = (string) $request->input($key, self::DEFAULTS[$key]);
                if ($value === '') $value = self::DEFAULTS[$key];
            }

            $updated = Setting::where('key', $key)->update(['value' => $value]);
            if (!$updated) {
                Setting::set($key, $value, $key, 'text', 'schedule');
            }
            Cache::forget("setting.$key");
        }

        return back()->with('success', 'Pengaturan jadwal berhasil disimpan.');
    }
}
