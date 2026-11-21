<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Diagnose webhook DOKU setup. Verify:
 * 1. Credentials A & B di setting
 * 2. URL webhook reachable dari internet (hit health endpoint via curl)
 * 3. Webhook terakhir kali diterima
 * 4. Print URL yang harus didaftarkan di Dashboard DOKU
 */
class DokuWebhookDiagnose extends Command
{
    protected $signature   = 'doku:webhook-diagnose';
    protected $description = 'Diagnose setup webhook DOKU & tampilkan URL yang harus didaftar di Dashboard';

    public function handle(): int
    {
        $this->info('═══ DIAGNOSE WEBHOOK DOKU ═══');
        $this->newLine();

        // 1. Credentials
        $this->info('1. Credential Setup');
        $rows = [];
        foreach (['' => 'Company A', '_b' => 'Company B'] as $suffix => $label) {
            $cid = (string) setting('doku_client_id' . $suffix, '');
            $sk  = (string) setting('doku_secret_key' . $suffix, '');
            $mode = (string) setting('doku_mode' . $suffix, '');
            $rows[] = [
                $label,
                $cid !== '' ? '✓ ' . substr($cid, 0, 10) . '...' : '✗ KOSONG',
                $sk !== ''  ? '✓ (panjang=' . strlen($sk) . ')' : '✗ KOSONG',
                $mode ?: ($suffix === '_b' ? '(ikut A)' : 'sandbox'),
            ];
        }
        $this->table(['Company', 'Client ID', 'Secret Key', 'Mode'], $rows);

        // 2. Webhook URL
        $this->newLine();
        $this->info('2. URL Webhook');
        $url = route('webhook.doku');
        $health = route('webhook.doku.health');
        $this->line("  Notification URL (untuk DOKU Dashboard): <fg=cyan>{$url}</>");
        $this->line("  Health check URL:                        <fg=cyan>{$health}</>");
        $this->line('');
        $this->line('  Daftarkan URL di atas di:');
        $this->line('    Dashboard DOKU (A) → Settings → Notification URL');
        $this->line('    Dashboard DOKU (B) → Settings → Notification URL (akun terpisah)');

        // 3. Last received
        $this->newLine();
        $this->info('3. Webhook Terakhir Diterima');
        $last = Cache::get('doku_webhook_last_received');
        if (!$last) {
            $this->warn('  Belum ada webhook diterima. Test dengan bayar invoice di DOKU.');
        } else {
            $this->line("  Waktu       : <fg=green>{$last['at']}</>");
            $this->line("  Company     : <fg=green>{$last['company']}</>");
            $this->line("  Invoice     : <fg=green>{$last['invoice_number']}</>");
        }

        // 4. Health endpoint internal call
        $this->newLine();
        $this->info('4. Test Health Endpoint (internal)');
        try {
            $ctx = stream_context_create([
                'http' => ['timeout' => 5, 'ignore_errors' => true],
            ]);
            $body = @file_get_contents($health, false, $ctx);
            if ($body === false) {
                $this->warn("  Tidak bisa hit {$health} dari server lokal. Cek nginx/firewall.");
            } else {
                $data = json_decode($body, true);
                if ($data) {
                    $this->info('  ✓ Endpoint reachable. Response:');
                    $this->line('    ' . str_replace("\n", "\n    ", json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)));
                } else {
                    $this->warn('  Response bukan JSON valid:');
                    $this->line('    ' . substr($body, 0, 200));
                }
            }
        } catch (\Throwable $e) {
            $this->warn('  Gagal test: ' . $e->getMessage());
        }

        // 5. Reminder log monitoring
        $this->newLine();
        $this->info('5. Monitor Webhook Realtime');
        $this->line('  tail -f storage/logs/laravel.log | grep DokuWebhook');
        $this->newLine();
        $this->info('Catatan: setelah pelanggan bayar di DOKU, log [DokuWebhook] akan muncul dalam beberapa detik.');
        $this->info('Jika tidak muncul: cek (a) URL terdaftar di dashboard DOKU, (b) endpoint reachable dari internet, (c) SSL cert valid.');

        return Command::SUCCESS;
    }
}
