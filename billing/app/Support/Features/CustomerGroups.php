<?php

namespace App\Support\Features;

use App\Models\BankAccount;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\Invoice;
use App\Models\NotificationChannel;
use App\Services\InvoiceService;
use App\Services\WhatsappService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * AKUN INDUK (corporate / multi-lokasi).
 *
 * Satu akun induk (PIC) punya banyak akun layanan (pelanggan). Invoice bulanan TETAP dibuat per layanan
 * oleh generator yang sudah ada (tidak diubah). Fitur ini hanya:
 *  - statement(): rekap invoice semua anggota untuk satu periode (YYYY-MM) + total / lunas / sisa,
 *  - waMessage()/sendStatement(): satu pesan WA ke PIC berisi daftar layanan + total + rekening bank
 *    (gateway pembayaran bawaan hanya mendukung checkout per invoice, jadi tidak ada "satu link bayar"),
 *  - payPeriod(): catat pembayaran gabungan — tiap invoice anggota yang belum lunas dibayar lewat
 *    InvoiceService::pay() (jalur pembayaran per invoice yang sudah ada → status lunas, poin, buka isolir,
 *    konfirmasi WA, notifikasi aplikasi tetap jalan), semuanya dalam satu transaksi DB,
 *  - suppressInvoiceNotification(): dipanggil WhatsappService::sendInvoiceNotification — anggota akun induk
 *    mode gabungan dengan notify_members=0 tidak dikirimi WA invoice per layanan.
 *
 * Setting: customer_groups_enabled (default 1). Per perusahaan (koneksi default / koneksi model).
 */
class CustomerGroups
{
    public const SETTING = 'customer_groups_enabled';

    private static array $readyConns = [];

    public static function enabled(): bool
    {
        return in_array(strtolower(trim((string) setting(self::SETTING, '1'))), ['1', 'true', 'on', 'yes'], true);
    }

    public static function ready(?string $conn = null): bool
    {
        $conn ??= DB::getDefaultConnection();
        if (!empty(self::$readyConns[$conn])) return true;
        try {
            return self::$readyConns[$conn] = Schema::connection($conn)->hasTable('customer_groups')
                && Schema::connection($conn)->hasTable('customer_group_members');
        } catch (\Throwable) {
            return false;
        }
    }

    private static function connOf($model): string
    {
        return $model->getConnectionName() ?: DB::getDefaultConnection();
    }

    // ── Periode ──────────────────────────────────────────────────────────────

    /** Normalisasi 'YYYY-MM' (default: bulan berjalan). */
    public static function normalizePeriod(?string $period): string
    {
        $period = trim((string) $period);
        if (preg_match('/^(\d{4})-(\d{2})$/', $period, $m) && (int) $m[2] >= 1 && (int) $m[2] <= 12) {
            return $period;
        }
        return now()->format('Y-m');
    }

    /** @return array{0: Carbon, 1: Carbon} awal & akhir bulan periode. */
    public static function periodRange(string $period): array
    {
        $start = Carbon::createFromFormat('Y-m-d', self::normalizePeriod($period) . '-01')->startOfDay();
        return [$start, $start->copy()->endOfMonth()];
    }

    public static function periodLabel(string $period): string
    {
        return self::periodRange($period)[0]->locale('id')->isoFormat('MMMM YYYY');
    }

    // ── Keanggotaan ─────────────────────────────────────────────────────────

    /** Akun induk tempat pelanggan menjadi anggota (null bila tidak ada / fitur belum siap). */
    public static function groupFor(Customer $customer): ?CustomerGroup
    {
        try {
            $conn = self::connOf($customer);
            if (!self::ready($conn)) return null;
            $gid = DB::connection($conn)->table('customer_group_members')->where('customer_id', $customer->id)->value('group_id');
            return $gid ? CustomerGroup::on($conn)->find($gid) : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Tambah anggota. Pelanggan yang sudah menjadi anggota akun induk LAIN dilewati (customer_id unik).
     * @return array{added:int, skipped:array<int,string>}
     */
    public static function addMembers(CustomerGroup $group, array $customerIds): array
    {
        $conn = self::connOf($group);
        $ids = array_values(array_unique(array_filter(array_map('intval', $customerIds))));
        $added = 0; $skipped = [];
        if (!$ids) return ['added' => 0, 'skipped' => []];

        $existing = DB::connection($conn)->table('customer_group_members')->whereIn('customer_id', $ids)
            ->pluck('group_id', 'customer_id');
        $customers = Customer::on($conn)->whereIn('id', $ids)->get(['id', 'name'])->keyBy('id');

        foreach ($ids as $id) {
            $c = $customers->get($id);
            if (!$c) continue;
            if ($existing->has($id)) {
                if ((int) $existing[$id] !== (int) $group->id) $skipped[] = $c->name;
                continue;
            }
            try {
                DB::connection($conn)->table('customer_group_members')->insert([
                    'group_id' => $group->id, 'customer_id' => $id, 'created_at' => now(), 'updated_at' => now(),
                ]);
                $added++;
            } catch (\Throwable) {
                $skipped[] = $c->name; // balapan unik → anggota akun induk lain
            }
        }
        return ['added' => $added, 'skipped' => $skipped];
    }

    public static function removeMember(CustomerGroup $group, int $customerId): bool
    {
        return DB::connection(self::connOf($group))->table('customer_group_members')
            ->where('group_id', $group->id)->where('customer_id', $customerId)->delete() > 0;
    }

    /**
     * Hook WA invoice per layanan: true = jangan kirim (anggota akun induk mode gabungan, notify_members=0).
     * Tidak pernah melempar exception (gagal cek → false → perilaku lama).
     */
    public static function suppressInvoiceNotification(?Customer $customer): bool
    {
        try {
            if (!$customer || !self::enabled()) return false;
            $conn = self::connOf($customer);
            if (!self::ready($conn)) return false;
            return DB::connection($conn)->table('customer_group_members as m')
                ->join('customer_groups as g', 'g.id', '=', 'm.group_id')
                ->where('m.customer_id', $customer->id)
                ->where('g.billing_mode', 'consolidated')
                ->where('g.notify_members', false)
                ->exists();
        } catch (\Throwable) {
            return false;
        }
    }

    // ── Tagihan gabungan ────────────────────────────────────────────────────

    /**
     * Rekap invoice anggota untuk periode (invoice dengan period_start di bulan itu; invoice tanpa
     * period_start memakai invoice_date). Invoice 'cancelled' tidak dihitung.
     *
     * @return array{period:string, period_label:string, rows:array, totals:array}
     */
    public static function statement(CustomerGroup $group, string $period): array
    {
        $period = self::normalizePeriod($period);
        [$start, $end] = self::periodRange($period);
        $conn = self::connOf($group);

        $members = $group->members()->with('package')->orderBy('customers.name')->get();
        $ids = $members->pluck('id')->all();

        $invoices = $ids ? Invoice::on($conn)
            ->whereIn('customer_id', $ids)
            ->where('status', '!=', 'cancelled')
            ->where(function ($q) use ($start, $end) {
                $q->whereBetween('period_start', [$start->toDateString(), $end->toDateString()])
                  ->orWhere(function ($q) use ($start, $end) {
                      $q->whereNull('period_start')
                        ->whereBetween('invoice_date', [$start->toDateString(), $end->toDateString()]);
                  });
            })
            ->orderBy('period_start')->orderBy('id')
            ->get()->groupBy('customer_id') : collect();

        $rows = [];
        $t = ['members' => $members->count(), 'invoices' => 0, 'total' => 0.0, 'paid' => 0.0, 'remaining' => 0.0,
              'paid_count' => 0, 'unpaid_count' => 0, 'without_invoice' => 0];

        foreach ($members as $m) {
            $list = $invoices->get($m->id, collect());
            if ($list->isEmpty()) {
                $t['without_invoice']++;
                $rows[] = ['customer' => $m, 'invoice' => null, 'total' => 0.0, 'paid' => 0.0, 'remaining' => 0.0, 'is_paid' => false];
                continue;
            }
            foreach ($list as $inv) {
                $total = round((float) $inv->total_amount, 2);
                $paid = round(min((float) $inv->paid_amount, $total), 2);
                $isPaid = $inv->status === 'paid';
                $remaining = $isPaid ? 0.0 : max(0, round($total - (float) $inv->paid_amount, 2));
                $t['invoices']++;
                $t['total'] += $total;
                $t['paid'] += $isPaid ? $total : $paid;
                $t['remaining'] += $remaining;
                $isPaid ? $t['paid_count']++ : $t['unpaid_count']++;
                $rows[] = ['customer' => $m, 'invoice' => $inv, 'total' => $total, 'paid' => $isPaid ? $total : $paid,
                           'remaining' => $remaining, 'is_paid' => $isPaid];
            }
        }
        foreach (['total', 'paid', 'remaining'] as $k) $t[$k] = round($t[$k], 2);

        return ['period' => $period, 'period_label' => self::periodLabel($period), 'start' => $start, 'end' => $end,
                'rows' => $rows, 'totals' => $t];
    }

    /** ID invoice anggota periode ini yang belum lunas. */
    public static function unpaidInvoiceIds(CustomerGroup $group, string $period): array
    {
        $ids = [];
        foreach (self::statement($group, $period)['rows'] as $r) {
            if ($r['invoice'] && !$r['is_paid'] && $r['remaining'] > 0) $ids[] = (int) $r['invoice']->id;
        }
        return $ids;
    }

    /**
     * Catat pembayaran gabungan: semua invoice anggota periode ini yang belum lunas dibayar SISA-nya lewat
     * InvoiceService::pay() (jalur per invoice yang sudah ada) dalam SATU transaksi DB — gagal satu, batal semua.
     *
     * @return array{paid:int, amount:float, payments:array<int,string>, skipped:int}
     */
    public static function payPeriod(CustomerGroup $group, string $period, string $method = 'transfer', string $notes = '', ?Carbon $paidAt = null): array
    {
        if (!in_array($method, ['cash', 'transfer'], true)) {
            throw new \InvalidArgumentException('Metode pembayaran tidak valid.');
        }
        $conn = self::connOf($group);
        $period = self::normalizePeriod($period);
        $ids = self::unpaidInvoiceIds($group, $period);
        $result = ['paid' => 0, 'amount' => 0.0, 'payments' => [], 'skipped' => 0];
        if (!$ids) return $result;

        $lock = Cache::lock('customer-group-pay:' . $conn . ':' . $group->id, 60);
        if (!$lock->get()) throw new \RuntimeException('Pembayaran gabungan sedang diproses, coba lagi sebentar.');

        $note = trim('Pembayaran gabungan Akun Induk "' . $group->name . '" periode ' . self::periodLabel($period)
            . ($notes !== '' ? ' — ' . $notes : ''));
        $original = DB::getDefaultConnection();
        try {
            // InvoiceService::pay membuat Payment di koneksi DEFAULT → samakan dengan koneksi akun induk.
            DB::setDefaultConnection($conn);
            return DB::connection($conn)->transaction(function () use ($ids, $conn, $method, $note, $paidAt, $result) {
                $service = app(InvoiceService::class);
                foreach ($ids as $id) {
                    $inv = Invoice::on($conn)->lockForUpdate()->find($id);
                    if (!$inv || in_array($inv->status, ['paid', 'cancelled'], true)) { $result['skipped']++; continue; }
                    $amount = round((float) $inv->total_amount - (float) $inv->paid_amount, 2);
                    if ($amount <= 0) { $result['skipped']++; continue; }
                    $payment = $service->pay($inv, $amount, $method, $note, '', '', '', null, $paidAt);
                    $result['paid']++;
                    $result['amount'] = round($result['amount'] + $amount, 2);
                    $result['payments'][] = (string) $payment->payment_number;
                }
                return $result;
            });
        } finally {
            DB::setDefaultConnection($original);
            $lock->release();
        }
    }

    // ── WhatsApp ke PIC ─────────────────────────────────────────────────────

    private static function rp(float $v): string
    {
        return 'Rp ' . number_format($v, 0, ',', '.');
    }

    /** Rekening bank aktif dari Pengaturan → Rekening (koneksi akun induk). */
    public static function bankAccounts(?string $conn = null): array
    {
        try {
            return BankAccount::on($conn ?: DB::getDefaultConnection())->active()->orderBy('bank_type')->get()
                ->map(fn ($b) => trim(($b->bank_name ?: $b->bank_type) . ' ' . $b->account_number . ($b->account_name ? ' a.n. ' . $b->account_name : '')))
                ->filter()->values()->all();
        } catch (\Throwable) {
            return [];
        }
    }

    public static function waMessage(CustomerGroup $group, array $statement, ?string $statementUrl = null): string
    {
        $t = $statement['totals'];
        $company = (string) setting('company_name', config('app.name'));
        $lines = [];
        $lines[] = 'Halo ' . ($group->pic_name ?: $group->name) . ',';
        $lines[] = '';
        $lines[] = "Berikut *tagihan gabungan* {$group->name} periode *{$statement['period_label']}* dari {$company}:";
        $lines[] = '';
        $no = 0;
        foreach ($statement['rows'] as $r) {
            if (!$r['invoice']) continue;
            $no++;
            $c = $r['customer'];
            $status = $r['is_paid'] ? 'Lunas' : ($r['paid'] > 0 ? 'Sisa ' . self::rp($r['remaining']) : 'Belum dibayar');
            $lines[] = "{$no}. {$c->name} ({$c->customer_id}) — {$r['invoice']->invoice_number} — " . self::rp($r['total']) . " [{$status}]";
        }
        if ($no === 0) $lines[] = '(Belum ada invoice untuk periode ini.)';
        $lines[] = '';
        $lines[] = 'Total tagihan: *' . self::rp($t['total']) . '*';
        if ($t['paid'] > 0) $lines[] = 'Sudah dibayar: ' . self::rp($t['paid']);
        $lines[] = '*Total yang harus dibayar: ' . self::rp($t['remaining']) . '*';

        if ($t['remaining'] > 0) {
            $banks = self::bankAccounts(self::connOf($group));
            $lines[] = '';
            if ($banks) {
                $lines[] = 'Silakan bayar sekaligus (satu kali transfer) ke salah satu rekening berikut:';
                foreach ($banks as $b) $lines[] = '• ' . $b;
            } else {
                $lines[] = 'Silakan hubungi kami untuk informasi pembayaran.';
            }
            $payWa = preg_replace('/\D/', '', (string) setting('contact_payment_whatsapp', setting('contact_cs_whatsapp', setting('company_phone', ''))));
            if ($payWa !== '') {
                if (str_starts_with($payWa, '0')) $payWa = '62' . substr($payWa, 1);
                $lines[] = '';
                $lines[] = "Setelah transfer, mohon kirim bukti pembayaran ke WA {$payWa} dengan menyebut nama akun induk *{$group->name}*.";
            }
        }
        if ($statementUrl) {
            $lines[] = '';
            $lines[] = 'Rincian tagihan: ' . $statementUrl;
        }
        $lines[] = '';
        $lines[] = 'Terima kasih.';
        return implode("\n", $lines);
    }

    /** Kirim tagihan gabungan ke WA PIC. Return true bila terkirim. */
    public static function sendStatement(CustomerGroup $group, string $period, ?string $statementUrl = null): bool
    {
        $phone = $group->picWhatsapp();
        if ($phone === '') throw new \RuntimeException('Nomor WhatsApp PIC belum diisi.');
        $msg = self::waMessage($group, self::statement($group, $period), $statementUrl);
        try {
            $ok = (bool) app(WhatsappService::class)->send($phone, $msg, NotificationChannel::gatewayFor('invoice'));
        } catch (\Throwable $e) {
            Log::warning('[CustomerGroups] kirim tagihan gabungan gagal: ' . $e->getMessage());
            $ok = false;
        }
        if ($ok) $group->forceFill(['last_sent_at' => now()])->save();
        return $ok;
    }
}
