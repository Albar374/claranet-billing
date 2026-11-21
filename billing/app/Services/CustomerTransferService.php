<?php

namespace App\Services;

use App\Models\Customer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * CustomerTransferService — memindahkan pelanggan ISP beserta SELURUH riwayatnya
 * antar database perusahaan (mysql ⇄ mysql_b).
 *
 * Yang ikut pindah (tabel per-DB, di-scope customer): invoices, invoice_items,
 * payments, customer_points, customer_point_logs, customer_usages,
 * customer_notifications, customer_fcm_tokens, customer_change_requests,
 * tickets, relocation_tickets, customer_dismantles.
 *
 * Referensi ke config SHARED (package/mikrotik/odp/olt/zone/regional) tetap valid
 * karena tabel-tabel itu di-mirror dengan id identik di A & B. FK ke config per-DB
 * (mis. complaint_types/repair_types) atau users bisa berbeda → karena itu
 * FOREIGN_KEY_CHECKS dimatikan sementara saat insert/delete (pola migrasi lintas-DB);
 * customer_id & invoice_id DIPETAKAN ULANG ke id baru di DB tujuan.
 *
 * Catatan: pindah lintas-DB tidak bisa atomik dalam satu transaksi. Strategi:
 * insert ke tujuan dulu (transaksi tujuan) — jika gagal, batal & asal utuh; baru
 * hapus dari asal (transaksi asal). WhatsApp (tabel shared mysql) di-repoint hanya
 * saat asal = mysql (agar tidak salah cocok id lintas-DB).
 */
class CustomerTransferService
{
    /** Tabel anak dengan hanya kolom customer_id (di-remap ke id baru). */
    private const CHILD_CUSTOMER = [
        'customer_point_logs', 'customer_usages', 'customer_notifications',
        'customer_fcm_tokens', 'customer_change_requests',
        'tickets', 'relocation_tickets', 'customer_dismantles',
    ];

    public function isEnabled(): bool
    {
        return (string) setting('customer_transfer_enabled', '0') === '1';
    }

    /**
     * Kembalikan nilai unik untuk kolom UNIK di DB tujuan. Bila $value masih bebas
     * → dipakai apa adanya; bila sudah terpakai (mis. payment_number/invoice_number
     * yang dihasilkan per-DB dengan format sama) → tambahkan sufiks "-2", "-3", …
     * sampai bebas. Menjaga panjang ≤ 50 (batas kolom). $conn = koneksi DB tujuan.
     */
    private function uniqueValue($conn, string $table, string $column, ?string $value): ?string
    {
        if ($value === null || $value === '') return $value;
        $candidate = $value;
        $i = 1;
        while ($conn->table($table)->where($column, $candidate)->exists()) {
            $i++;
            $suffix    = '-' . $i;
            $base      = strlen($value . $suffix) > 50 ? substr($value, 0, 50 - strlen($suffix)) : $value;
            $candidate = $base . $suffix;
        }
        return $candidate;
    }

    /** Koneksi tujuan (lawan dari koneksi pelanggan saat ini). */
    public function targetConnection(Customer $customer): string
    {
        return $customer->getConnectionName() === CompanyContext::CONNECTION_B
            ? CompanyContext::CONNECTION_A
            : CompanyContext::CONNECTION_B;
    }

    /** Label perusahaan tujuan untuk UI ("Perusahaan A"/"Perusahaan B"). */
    public function targetLabel(Customer $customer): string
    {
        return $this->targetConnection($customer) === CompanyContext::CONNECTION_A
            ? 'Perusahaan A' : 'Perusahaan B';
    }

    /** Jumlah tagihan belum lunas (untuk peringatan konfirmasi). */
    public function unpaidCount(Customer $customer): int
    {
        return (int) DB::connection($customer->getConnectionName())
            ->table('invoices')
            ->where('customer_id', $customer->id)
            ->whereIn('status', ['unpaid', 'overdue', 'partial'])
            ->count();
    }

    /**
     * Pindahkan satu pelanggan ke perusahaan lawan.
     * @return array{target:string,label:string,new_id:int}
     * @throws \RuntimeException bila fitur mati / pelanggan reseller / gagal.
     */
    public function transfer(Customer $customer): array
    {
        if (!$this->isEnabled()) {
            throw new \RuntimeException('Fitur pindah pelanggan sedang dinonaktifkan.');
        }
        if ($customer->reseller_id) {
            throw new \RuntimeException('Hanya pelanggan ISP (bukan reseller) yang dapat dipindah.');
        }

        $source = $customer->getConnectionName();
        $target = $this->targetConnection($customer);
        $cid    = (int) $customer->id;

        $src = DB::connection($source);
        $dst = DB::connection($target);

        $custRow = $src->table('customers')->where('id', $cid)->first();
        if (!$custRow) {
            throw new \RuntimeException('Data pelanggan tidak ditemukan.');
        }

        $newCid     = 0;
        $invoiceMap = []; // old invoice id => new invoice id

        // ── 1. INSERT ke DB tujuan (FK checks off, id di-remap) ──────────────
        try {
            $dst->statement('SET FOREIGN_KEY_CHECKS=0');
            $dst->transaction(function () use ($src, $dst, $cid, $custRow, &$newCid, &$invoiceMap) {
                // customers
                $row = (array) $custRow;
                unset($row['id']);
                $newCid = (int) $dst->table('customers')->insertGetId($row);

                // invoices (remap customer_id) → bangun invoiceMap
                foreach ($src->table('invoices')->where('customer_id', $cid)->get() as $inv) {
                    $r   = (array) $inv;
                    $old = $r['id'];
                    unset($r['id']);
                    $r['customer_id'] = $newCid;
                    // Nomor invoice & public_token UNIK per-DB: bila bentrok di DB tujuan,
                    // pakai varian unik agar transfer tetap jalan tanpa hapus data.
                    if (array_key_exists('invoice_number', $r)) {
                        $r['invoice_number'] = $this->uniqueValue($dst, 'invoices', 'invoice_number', $r['invoice_number']);
                    }
                    if (array_key_exists('public_token', $r) && $r['public_token'] !== null) {
                        $r['public_token'] = bin2hex(random_bytes(16));
                    }
                    $invoiceMap[$old] = (int) $dst->table('invoices')->insertGetId($r);
                }

                // invoice_items (remap invoice_id)
                if ($invoiceMap) {
                    foreach ($src->table('invoice_items')->whereIn('invoice_id', array_keys($invoiceMap))->get() as $it) {
                        $r = (array) $it;
                        unset($r['id']);
                        $r['invoice_id'] = $invoiceMap[$r['invoice_id']] ?? null;
                        $dst->table('invoice_items')->insert($r);
                    }
                }

                // payments & customer_points (remap customer_id + invoice_id)
                foreach (['payments', 'customer_points'] as $t) {
                    foreach ($src->table($t)->where('customer_id', $cid)->get() as $obj) {
                        $r = (array) $obj;
                        unset($r['id']);
                        $r['customer_id'] = $newCid;
                        if (array_key_exists('invoice_id', $r) && $r['invoice_id'] !== null) {
                            $r['invoice_id'] = $invoiceMap[$r['invoice_id']] ?? null;
                        }
                        // payment_number UNIK per-DB: bila bentrok di DB tujuan, pakai
                        // varian unik supaya transfer jalan tanpa hapus pembayaran.
                        if ($t === 'payments' && array_key_exists('payment_number', $r)) {
                            $r['payment_number'] = $this->uniqueValue($dst, 'payments', 'payment_number', $r['payment_number']);
                        }
                        $dst->table($t)->insert($r);
                    }
                }

                // tabel anak customer_id saja
                foreach (self::CHILD_CUSTOMER as $t) {
                    foreach ($src->table($t)->where('customer_id', $cid)->get() as $obj) {
                        $r = (array) $obj;
                        unset($r['id']);
                        $r['customer_id'] = $newCid;
                        $dst->table($t)->insert($r);
                    }
                }
            });
        } catch (\Throwable $e) {
            Log::error('[CustomerTransfer] Insert ke tujuan gagal', ['customer' => $cid, 'error' => $e->getMessage()]);
            throw new \RuntimeException('Gagal menyalin data ke perusahaan tujuan: ' . $e->getMessage(), 0, $e);
        } finally {
            $dst->statement('SET FOREIGN_KEY_CHECKS=1');
        }

        // ── 2. HAPUS dari DB asal (FK checks off, anak dulu) ─────────────────
        try {
            $src->statement('SET FOREIGN_KEY_CHECKS=0');
            $src->transaction(function () use ($src, $source, $cid, $invoiceMap, $newCid) {
                if ($invoiceMap) {
                    $src->table('invoice_items')->whereIn('invoice_id', array_keys($invoiceMap))->delete();
                }
                $childTables = array_merge(
                    ['payments', 'customer_points'],
                    self::CHILD_CUSTOMER,
                    ['invoices']
                );
                foreach ($childTables as $t) {
                    $src->table($t)->where('customer_id', $cid)->delete();
                }

                // WhatsApp (tabel SHARED di mysql) — repoint hanya bila asal = mysql
                // supaya tidak salah cocok id lintas-DB. Chat tetap tertaut ke pelanggan.
                if ($source === CompanyContext::CONNECTION_A) {
                    foreach (['whatsapp_contacts', 'whatsapp_logs'] as $wt) {
                        try {
                            DB::connection(CompanyContext::CONNECTION_A)->table($wt)
                                ->where('customer_id', $cid)->update(['customer_id' => $newCid]);
                        } catch (\Throwable $e) { /* tabel/kolom opsional */ }
                    }
                }

                $src->table('customers')->where('id', $cid)->delete();
            });
        } catch (\Throwable $e) {
            // Data sudah tersalin ke tujuan; hapus asal gagal → duplikat (jarang).
            Log::critical('[CustomerTransfer] Hapus dari asal GAGAL — data mungkin terduplikasi', [
                'customer' => $cid, 'new_id' => $newCid, 'error' => $e->getMessage(),
            ]);
            throw new \RuntimeException('Data tersalin ke tujuan, tetapi gagal menghapus dari asal. Hubungi developer (data mungkin dobel).', 0, $e);
        } finally {
            $src->statement('SET FOREIGN_KEY_CHECKS=1');
        }

        Log::info('[CustomerTransfer] Sukses', ['from' => $source, 'to' => $target, 'old_id' => $cid, 'new_id' => $newCid]);

        return [
            'target'  => $target,
            'label'   => $target === CompanyContext::CONNECTION_A ? 'Perusahaan A' : 'Perusahaan B',
            'new_id'  => $newCid,
        ];
    }
}
