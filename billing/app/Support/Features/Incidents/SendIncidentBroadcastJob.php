<?php

namespace App\Support\Features\Incidents;

use App\Models\Customer;
use App\Models\IncidentUpdate;
use App\Services\WhatsappService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Notifikasi pelanggan terdampak untuk satu update insiden:
 *  - notifikasi portal (lonceng) — selalu,
 *  - broadcast WA — hanya bila update.notify_wa, throttled (setting incident_wa_delay_ms, default 1500ms),
 *    nomor ganda dikirim sekali, batas setting incident_wa_max (default 3000).
 * Queue-safe: hanya membawa ID + nama koneksi; progres disimpan di incident_updates (wa_sent / wa_failed);
 * job yang sudah done/running tidak diulang.
 */
class SendIncidentBroadcastJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 0;
    public int $tries   = 1;

    public function __construct(
        public readonly int $updateId,
        public readonly ?string $dbConnection = null,
    ) {}

    public function handle(): void
    {
        $prev = DB::getDefaultConnection();
        $conn = $this->dbConnection ?: $prev;
        DB::setDefaultConnection($conn);
        config(['database.default' => $conn]);

        try {
            $this->run(app(IncidentService::class));
        } finally {
            DB::setDefaultConnection($prev);
            config(['database.default' => $prev]);
        }
    }

    private function run(IncidentService $svc): void
    {
        $update = IncidentUpdate::with('incident')->find($this->updateId);
        if (!$update || !$update->incident) return;
        $incident = $update->incident;

        // Notifikasi portal (sekali per update — gunakan wa_state sebagai penanda selesai).
        if (in_array($update->wa_state, ['running', 'done', 'safe_queue'], true)) return;

        try {
            $svc->portalNotify($incident, $update);
        } catch (\Throwable $e) {
            Log::warning("Insiden #{$incident->id}: notifikasi portal gagal — " . $e->getMessage());
        }

        if (!$update->notify_wa) {
            $update->update(['wa_state' => null]);
            return;
        }

        $max   = max(1, (int) setting('incident_wa_max', 3000));
        $delay = max(0, (int) setting('incident_wa_delay_ms', 1500));

        $ids = DB::table('incident_customers')->where('incident_id', $incident->id)->pluck('customer_id');

        // Mode Aman Broadcast (gateway default tidak resmi): masuk antrian wa:broadcast-run.
        if ($this->queueSafe($svc, $incident, $update, $ids, $max)) return;

        $update->update(['wa_state' => 'running', 'wa_total' => 0, 'wa_sent' => 0, 'wa_failed' => 0]);

        $wa    = app(WhatsappService::class);
        $seen  = [];
        $sent  = 0;
        $fail  = 0;
        $total = 0;

        try {
            foreach ($ids->chunk(200) as $chunk) {
                $customers = Customer::whereIn('id', $chunk->all())->whereNotNull('whatsapp')->where('whatsapp', '!=', '')
                    ->get(['id', 'customer_id', 'name', 'whatsapp']);
                foreach ($customers as $c) {
                    $phone = $c->whatsapp_number;
                    if ($phone === '' || isset($seen[$phone])) continue;
                    if ($total >= $max) break 2;
                    $seen[$phone] = true;
                    $total++;
                    try {
                        $ok = $wa->send($phone, $svc->waMessage($incident, $update, $c), null, 'incident_broadcast');
                        $ok ? $sent++ : $fail++;
                    } catch (\Throwable) {
                        $fail++;
                    }
                    if ($total % 10 === 0) {
                        $update->update(['wa_total' => $total, 'wa_sent' => $sent, 'wa_failed' => $fail]);
                    }
                    if ($delay > 0) usleep($delay * 1000);
                }
            }
            $update->update(['wa_state' => 'done', 'wa_total' => $total, 'wa_sent' => $sent, 'wa_failed' => $fail]);
        } catch (\Throwable $e) {
            $update->update(['wa_state' => 'failed', 'wa_total' => $total, 'wa_sent' => $sent, 'wa_failed' => $fail]);
            Log::error("Insiden #{$incident->id}: broadcast WA gagal — " . $e->getMessage());
        }
    }

    /**
     * Mode Aman Broadcast: bila aktif & gateway default tidak resmi (dan saluran incident_broadcast
     * tidak dimatikan), penerima dimasukkan ke antrian wa:broadcast-run. true = sudah diantrekan.
     */
    private function queueSafe(IncidentService $svc, $incident, IncidentUpdate $update, $ids, int $max): bool
    {
        try {
            if (!\App\Support\Features\WaSafe\WaSafe::appliesTo()) return false;
            $channel = \App\Models\NotificationChannel::where('notification_type', 'incident_broadcast')->first();
            if ($channel && !$channel->is_active) return false;

            $recipients = [];
            $seen = [];
            foreach ($ids->chunk(200) as $chunk) {
                $customers = Customer::whereIn('id', $chunk->all())->whereNotNull('whatsapp')->where('whatsapp', '!=', '')
                    ->get(['id', 'customer_id', 'name', 'whatsapp']);
                foreach ($customers as $c) {
                    $phone = $c->whatsapp_number;
                    if ($phone === '' || isset($seen[$phone])) continue;
                    if (count($recipients) >= $max) break 2;
                    $seen[$phone] = true;
                    $recipients[] = ['customer_id' => $c->id, 'phone' => $phone, 'name' => $c->name,
                        'message' => $svc->waMessage($incident, $update, $c)];
                }
            }
            $title = 'Insiden — ' . ($incident->title ?? ('#' . $incident->id));
            $b = \App\Support\Features\WaSafe\WaSafeBroadcast::queue('incident', $title, (string) ($update->message ?? ''),
                $recipients, null, 'incident_broadcast');
            $update->update(['wa_state' => 'safe_queue', 'wa_total' => $b->total, 'wa_sent' => 0, 'wa_failed' => 0]);
            return true;
        } catch (\Throwable $e) {
            Log::warning("Insiden #{$incident->id}: antrian Mode Aman gagal, kirim langsung — " . $e->getMessage());
            return false;
        }
    }
}
