<?php

namespace App\AppModules\Pengaturan;

use App\AppModules\Field;
use App\AppModules\Pengaturan\Support\SettingsPage;
use App\Http\Controllers\ScheduleSettingController;

/**
 * Pengaturan → Schedule (ScheduleSettingController). Web membaca saklar dengan has() — saklar
 * mati TIDAK dikirim (persis checkbox tak dicentang). auto_generate_invoice selalu dikirim
 * (hidden input web), jadi web selalu menyimpannya "1".
 */
class ScheduleSettingsModule extends SettingsPage
{
    public function key(): string { return 'schedule-settings'; }
    public function menuRoutes(): array { return ['settings.schedule']; }
    public function title(): string { return 'Schedule'; }
    public function icon(): string { return 'fa-clock'; }

    protected function saveRoute(): string { return 'settings.schedule.update'; }

    private static function defaults(): array
    {
        return (new \ReflectionClassConstant(ScheduleSettingController::class, 'DEFAULTS'))->getValue();
    }

    /** Label & urutan sama dengan settings/schedule.blade.php. */
    protected function pageFields(): array
    {
        $on = fn (string $k, string $group) => Field::make($k, $group . ' — Aktif')->type('toggle');
        $num = fn (string $k, string $l, int $min, int $max) => Field::make($k, $l)->type('number')->min($min)->max($max);
        $time = fn (string $k, string $l) => Field::make($k, $l)->type('time');

        return [
            $on('sched_invoice_generate_enabled', 'Auto Generate Invoice Bulanan'),
            $num('sched_invoice_generate_day', 'Generate Invoice: Tanggal Eksekusi (1-28)', 1, 28),
            $time('sched_invoice_generate_time', 'Generate Invoice: Jam Eksekusi'),
            $num('default_billing_date', 'Tanggal Invoice Default (1-28)', 1, 28),
            $on('sched_overdue_enabled', 'Jatuh Tempo & Isolir Otomatis'),
            $num('invoice_due_days', 'Hari Jatuh Tempo Invoice', 0, 60),
            $num('auto_suspend_days', 'Hari Toleransi Sebelum Isolir', 0, 60),
            $num('sched_overdue_interval_seconds', 'Isolir: Interval Cek (detik)', 10, 3600),
            $on('sched_new_customer_overdue_enabled', 'Isolir Pelanggan Baru (per Jam)'),
            $num('new_customer_due_hours', 'Jam Toleransi Setelah Invoice Terbit', 1, 168),
            $on('sched_wa_reminder_enabled', 'WA Reminder (Sebelum Jatuh Tempo)'),
            $time('sched_wa_reminder_time', 'WA Reminder: Jam Kirim'),
            $num('whatsapp_reminder_days', 'WA Reminder: H- Sebelum Jatuh Tempo (hari)', 0, 30),
            $on('sched_wa_overdue_enabled', 'WA Reminder Overdue (Setelah Jatuh Tempo)'),
            $time('sched_wa_overdue_time', 'WA Overdue: Jam Kirim'),
            $on('sched_fcm_unpaid_enabled', 'FCM Push — Tagihan Belum Dibayar'),
            $time('sched_fcm_unpaid_time', 'FCM Push: Jam Kirim Notifikasi'),
            $on('sched_doku_sync_enabled', 'DOKU — Sync Status Pembayaran'),
            $num('sched_doku_sync_seconds', 'DOKU Sync: Interval (detik)', 10, 3600),
            $num('doku_sync_recovery_days', 'DOKU Sync: Window Recovery (hari)', 1, 14),
            $num('doku_webhook_max_skew_seconds', 'DOKU: Anti-Replay Webhook (detik)', 60, 3600),
            $on('sched_onu_fetch_enabled', 'Fetch ONU Data dari OLT'),
            $num('sched_onu_fetch_minutes', 'Fetch ONU: Interval (menit)', 1, 1440),
            $on('sched_inactive_enabled', 'Proses Pelanggan Inactive Terjadwal'),
            $time('sched_inactive_time', 'Pelanggan Inactive: Jam Eksekusi'),
            $on('sched_temp_off_enabled', 'Proses Pelanggan Off Sementara → Isolir'),
            $time('sched_temp_off_time', 'Off Sementara: Jam Eksekusi'),
        ];
    }

    /** Sama dengan ScheduleSettingController::index: setting(key, DEFAULTS[key]). */
    protected function current(): array
    {
        $out = [];
        foreach (self::defaults() as $k => $v) {
            $out[$k] = (string) setting($k, $v);
        }
        return $out;
    }

    protected function webInput(array $data): array
    {
        $input = parent::webInput($data);
        foreach ($this->pageFields() as $f) {
            if ($f->getType() === 'toggle' && ($input[$f->key()] ?? '0') !== '1') {
                unset($input[$f->key()]);   // checkbox tak dicentang = tidak dikirim (web memakai has())
            }
        }
        // Hidden input web: value = status generate invoice (has() → selalu "1" di web).
        $input['auto_generate_invoice'] = $input['sched_invoice_generate_enabled'] ?? '0';

        return $input;
    }

    protected function summary(): ?string
    {
        $c = $this->values();
        return 'Generate invoice tgl ' . $c['sched_invoice_generate_day'] . ' jam ' . $c['sched_invoice_generate_time']
            . ' · reminder WA ' . ((string) $c['sched_wa_reminder_enabled'] === '1' ? $c['sched_wa_reminder_time'] : 'mati');
    }
}
