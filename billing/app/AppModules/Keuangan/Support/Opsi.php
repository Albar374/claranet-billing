<?php

namespace App\AppModules\Keuangan\Support;

use App\Models\BankAccount;
use App\Models\Customer;
use Illuminate\Support\Carbon;

/** Opsi & label bersama modul Keuangan (disalin dari blade/controller web). */
class Opsi
{
    /** Status invoice (filter Invoice Bulanan web). */
    public const INVOICE_STATUS = [
        'unpaid' => 'Unpaid', 'partial' => 'Partial', 'paid' => 'Paid', 'overdue' => 'Overdue',
        'pending_due' => 'Dipending', 'cancelled' => 'Cancelled', 'temporarily_off' => 'Temporarily Off',
    ];

    /**
     * Opsi filter status daftar invoice: status asli + grup kartu dashboard
     * ('open' = Belum Lunas unpaid/overdue/partial, 'past_due' = Jatuh Tempo tanpa pending).
     */
    public const INVOICE_STATUS_FILTER = self::INVOICE_STATUS + [
        'open' => 'Belum Lunas (Unpaid/Overdue/Partial)', 'past_due' => 'Lewat Jatuh Tempo',
    ];

    /** Terapkan filter status invoice (sama dengan kartu DashboardController untuk 'open'/'past_due'). */
    public static function applyInvoiceStatus($q, mixed $v): void
    {
        match ((string) $v) {
            'pending_due' => $q->pendingDue(),
            'open'        => $q->whereIn('invoices.status', ['unpaid', 'overdue', 'partial']),
            'past_due'    => $q->whereIn('invoices.status', ['unpaid', 'overdue', 'partial'])
                ->where('invoices.due_date', '<', today())->whereNull('invoices.pending_due_date'),
            default       => $q->where('invoices.status', $v),
        };
    }

    public const STATUS_TONE = [
        'paid' => 'success', 'verified' => 'success', 'unpaid' => 'warning', 'partial' => 'info',
        'overdue' => 'danger', 'cancelled' => 'neutral', 'temporarily_off' => 'neutral',
    ];

    public const MANUAL_TYPES = ['pemasangan_baru' => 'Pemasangan Baru', 'aktivasi_ulang' => 'Aktivasi Ulang', 'lainnya' => 'Lainnya'];

    public const PAY_METHODS = [
        'cash' => 'Cash', 'transfer' => 'Transfer Bank', 'doku' => 'DOKU Checkout', 'qris' => 'QRIS',
        'va_bca' => 'VA BCA', 'va_bni' => 'VA BNI', 'va_bri' => 'VA BRI', 'va_mandiri' => 'VA Mandiri',
        'va_cimb' => 'VA CIMB', 'va_permata' => 'VA Permata', 'va_bsi' => 'VA BSI', 'checkout' => 'Checkout',
        'midtrans' => 'Midtrans', 'xendit' => 'Xendit',
    ];

    public const BULAN = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

    public static function statusLabel(?string $s): string
    {
        return $s === 'temporarily_off' ? 'Temporarily Off' : ucfirst((string) $s);
    }

    public static function badge(?string $status): array
    {
        return ['label' => self::statusLabel($status), 'tone' => self::STATUS_TONE[$status] ?? 'neutral'];
    }

    public static function methodLabel(?string $m): string
    {
        return $m ? (self::PAY_METHODS[$m] ?? ucfirst(str_replace('_', ' ', $m))) : '-';
    }

    /** Opsi bulan "Y-m" => "November 2026" (bulan ini mundur $back bulan, maju $ahead bulan). */
    public static function months(int $back = 24, int $ahead = 1): array
    {
        $out = [];
        $start = now()->startOfMonth()->addMonths($ahead);
        for ($i = 0; $i <= $back + $ahead; $i++) {
            $m = $start->copy()->subMonths($i);
            $out[$m->format('Y-m')] = self::BULAN[$m->month] . ' ' . $m->year;
        }
        return $out;
    }

    /** "Y-m" → [tahun, bulan] atau null. */
    public static function ym(?string $v): ?array
    {
        return is_string($v) && preg_match('/^(\d{4})-(\d{2})$/', $v, $m) ? [(int) $m[1], (int) $m[2]] : null;
    }

    public static function monthLabel(?\DateTimeInterface $d): string
    {
        if (!$d) return '-';
        $c = Carbon::instance($d);
        return self::BULAN[$c->month] . ' ' . $c->year;
    }

    /** Rentang tanggal f[from]/f[to] → parameter from/to web (default bulan berjalan di controller). */
    public static function dateOrNull(mixed $v): ?string
    {
        return is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}/', $v) ? substr($v, 0, 10) : null;
    }

    /**
     * Pilihan "Metode Pembayaran" seperti select web: cash + tiap rekening aktif
     * (option value=transfer + data-bank → hidden bank_account_info). Value app: "cash" / "bank:{id}".
     */
    public static function payMethodOptions(): array
    {
        $out = ['cash' => 'Cash / Tunai'];
        foreach (BankAccount::active()->orderBy('bank_type')->get() as $ba) {
            $out['bank:' . $ba->id] = "{$ba->bank_type} — {$ba->account_number} ({$ba->account_name})";
        }
        return $out;
    }

    /** Value app "cash"/"bank:{id}" → [method, info rekening] seperti JS onPayMethodChange web. */
    public static function payMethodInput(?string $v): array
    {
        if ($v && str_starts_with($v, 'bank:') && ($ba = BankAccount::find((int) substr($v, 5)))) {
            return ['transfer', "{$ba->bank_type} — {$ba->account_number} a/n {$ba->account_name}"];
        }
        return [$v === 'transfer' ? 'transfer' : 'cash', null];
    }

    /** Opsi remote pelanggan (salinan InvoiceController::searchCustomers, mode ISP). */
    public static function customers(string $q, bool $reseller = false): array
    {
        return Customer::active()->with('package')
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('name', 'like', "%{$q}%")->orWhere('customer_id', 'like', "%{$q}%")))
            ->when($reseller, fn ($w) => $w->whereNotNull('reseller_id'), fn ($w) => $w->whereNull('reseller_id'))
            ->orderBy('name')->limit(30)->get()
            ->map(fn ($c) => ['value' => $c->id, 'label' => $c->name . ' (' . $c->customer_id . ') — ' . ($c->package->name ?? 'No Package')])
            ->all();
    }
}
