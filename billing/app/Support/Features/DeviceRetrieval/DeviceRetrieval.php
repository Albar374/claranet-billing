<?php

namespace App\Support\Features\DeviceRetrieval;

use App\Models\Customer;
use App\Models\CustomerDismantle;
use App\Models\DismantleTicket;
use App\Models\InventoryItem;
use App\Models\InventoryTransaction;
use App\Models\Invoice;
use App\Models\PointLog;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * PENARIKAN PERANGKAT PELANGGAN BERHENTI.
 *
 * Dibangun di atas sistem dismantle existing (customer_dismantles + dismantle_tickets, portal teknisi
 * "Tiket Dismantle", portal gudang): tugas tarik = tiket dismantle, fitur ini menambah
 *  - pembuatan tugas otomatis saat status pelanggan berubah menjadi 'inactive' (berhenti) + tombol manual
 *    "Buat Tugas Tarik" di detail pelanggan,
 *  - daftar perangkat per tugas (device_retrieval_items): dari transaksi inventaris "keluar ke pelanggan" yang belum
 *    kembali (sumber kebenaran SN), atau bila tidak ada, teks bebas ONT/modem dari data pelanggan (olt_sn/modem_sn),
 *  - hasil per perangkat: kembali baik (→ stok gudang lewat transaksi 'in', sama dengan "Kembalikan ke stok" di
 *    Inventaris), kembali rusak (→ transaksi 'damaged', sama dengan "Tandai rusak"), hilang (tanda perlu ditagih,
 *    tagihan dibuat manual lewat Invoice Manual), pelanggan menolak; foto opsional,
 *  - laporan perangkat belum kembali (umur), nilai perangkat hilang, ekspor Excel, pengingat WA opsional.
 *
 * Saklar: device_retrieval_enabled (default '0'). Saat mati: observer tidak membuat apa pun, kartu di detail pelanggan
 * & menu teknisi disembunyikan, aksi tulis ditolak, pengingat tidak dikirim. Alur dismantle lama tidak berubah.
 * Tabel per perusahaan (koneksi pelanggan / default request); inventaris di-pin ke DB A (InventoryTransaction).
 */
class DeviceRetrieval
{
    public const OUTCOMES = [
        'returned_good' => 'Kembali Baik',
        'damaged'       => 'Kembali Rusak',
        'lost'          => 'Hilang',
        'refused'       => 'Pelanggan Menolak',
    ];

    public const OUTCOME_BADGES = [
        'pending'       => 'bg-yellow-50 text-yellow-700',
        'returned_good' => 'bg-green-50 text-green-700',
        'damaged'       => 'bg-orange-50 text-orange-700',
        'lost'          => 'bg-red-50 text-red-700',
        'refused'       => 'bg-gray-100 text-gray-700',
    ];

    public const OUTCOME_TONE = [
        'returned_good' => 'success',
        'damaged'       => 'warning',
        'lost'          => 'danger',
        'refused'       => 'neutral',
    ];

    public const SOURCES = [
        'inventory' => 'Inventaris',
        'customer'  => 'Data pelanggan',
        'manual'    => 'Manual',
    ];

    /** Status tiket dismantle yang masih berjalan. */
    public const OPEN_TICKET = ['pending', 'in_progress', 'taking', 'pending_return'];

    /** Kelompok umur perangkat belum kembali (hari sejak tugas dibuat): key => [min, max|null]. */
    public const AGING = [
        '0-7'   => [0, 7],
        '8-30'  => [8, 30],
        '31-60' => [31, 60],
        '>60'   => [61, null],
    ];

    public const PERMISSION = 'device-retrieval.index';
    public const PERMISSION_EDIT = 'device-retrieval.index.edit';
    public const PHOTO_FOLDER = 'device-retrieval/photos';
    public const TABLE = 'device_retrieval_items';
    /** Koneksi inventaris (di-pin ke DB A, lihat InventoryTransaction). */
    public const INV_CONN = 'mysql';

    /** @var array<string, bool> */
    private static array $ready = [];

    // ── Saklar & pengaturan ──────────────────────────────────────────────────
    public static function enabled(?string $conn = null): bool
    {
        try {
            return (string) setting('device_retrieval_enabled', '0') === '1' && self::ready($conn);
        } catch (\Throwable) {
            return false;
        }
    }

    public static function ready(?string $conn = null): bool
    {
        $conn ??= DB::getDefaultConnection();
        if (!empty(self::$ready[$conn])) return true;
        try {
            $s = Schema::connection($conn);
            $ok = $s->hasTable(self::TABLE) && $s->hasTable('dismantle_tickets') && $s->hasTable('customer_dismantles');
        } catch (\Throwable) {
            return false;
        }
        if ($ok) self::$ready[$conn] = true;
        return $ok;
    }

    /** Buat tugas otomatis saat pelanggan berhenti (status → inactive). Default '1' (berlaku hanya bila fitur aktif). */
    public static function autoCreate(): bool
    {
        return (string) setting('device_retrieval_auto_create', '1') === '1';
    }

    public static function defaultTechnicianId(): ?int
    {
        $id = (int) setting('device_retrieval_default_technician_id', '0');
        return $id > 0 ? $id : null;
    }

    /** Nilai default per unit perangkat tanpa data inventaris (laporan nilai hilang). */
    public static function defaultDeviceValue(): float
    {
        return max(0, (float) setting('device_retrieval_default_value', '0'));
    }

    /** Perangkat hilang ditandai "perlu ditagih". */
    public static function lostChargeFlag(): bool
    {
        return (string) setting('device_retrieval_lost_charge', '1') === '1';
    }

    public static function reminderEnabled(): bool
    {
        return (string) setting('device_retrieval_wa_reminder', '0') === '1';
    }

    public static function reminderAfterDays(): int
    {
        return max(0, min(365, (int) setting('device_retrieval_reminder_after_days', '3')));
    }

    public static function reminderIntervalDays(): int
    {
        return max(1, min(365, (int) setting('device_retrieval_reminder_interval_days', '7')));
    }

    public static function reminderMax(): int
    {
        return max(1, min(20, (int) setting('device_retrieval_reminder_max', '3')));
    }

    /** Nilai pengaturan untuk form. */
    public static function settings(): array
    {
        return [
            'device_retrieval_enabled'                => (string) setting('device_retrieval_enabled', '0') === '1',
            'device_retrieval_auto_create'            => self::autoCreate(),
            'device_retrieval_default_technician_id'  => self::defaultTechnicianId(),
            'device_retrieval_default_value'          => self::defaultDeviceValue(),
            'device_retrieval_lost_charge'            => self::lostChargeFlag(),
            'device_retrieval_wa_reminder'            => self::reminderEnabled(),
            'device_retrieval_reminder_after_days'    => self::reminderAfterDays(),
            'device_retrieval_reminder_interval_days' => self::reminderIntervalDays(),
            'device_retrieval_reminder_max'           => self::reminderMax(),
        ];
    }

    public static function connOf(?\Illuminate\Database\Eloquent\Model $m = null): string
    {
        return ($m?->getConnectionName()) ?: DB::getDefaultConnection();
    }

    // ── Daftar perangkat pelanggan ──────────────────────────────────────────
    /**
     * Perangkat milik ISP yang masih tercatat di pelanggan.
     * 1) Transaksi inventaris type 'out' ke pelanggan (related_type Customer) yang disetujui, tidak ditolak dan belum
     *    dikembalikan (returned_at NULL) — sama dengan tab barang di detail pelanggan (InventoryController::customerItems).
     * 2) Bila tidak ada: teks bebas dari data pelanggan (SN ONT dari OLT / SN modem).
     *
     * @return array<int, array{source:string, inventory_transaction_id:?int, inventory_item_id:?int, name:string, sn:?string, qty:int, unit_value:float}>
     */
    public static function customerDevices(Customer $customer): array
    {
        $rows = [];
        try {
            $trxs = InventoryTransaction::with('item:id,name,cost_price,sell_price')
                ->where('related_type', Customer::class)
                ->where('related_id', $customer->id)
                ->where('type', 'out')
                ->whereNull('returned_at')
                ->whereNotNull('approved_at')
                ->whereNull('rejected_at')
                ->orderBy('id')
                ->get();
            foreach ($trxs as $trx) {
                $value = (float) ($trx->unit_price ?? 0);
                if ($value <= 0) $value = (float) ($trx->item?->cost_price ?? 0);
                $rows[] = [
                    'source'                   => 'inventory',
                    'inventory_transaction_id' => (int) $trx->id,
                    'inventory_item_id'        => (int) $trx->inventory_item_id,
                    'name'                     => mb_substr((string) ($trx->item?->name ?? 'Barang #' . $trx->inventory_item_id), 0, 150),
                    'sn'                       => $trx->sn ? mb_substr((string) $trx->sn, 0, 500) : null,
                    'qty'                      => max(1, (int) $trx->quantity),
                    'unit_value'               => round($value, 2),
                ];
            }
        } catch (\Throwable $e) {
            Log::warning('[DeviceRetrieval] gagal membaca inventaris pelanggan ' . $customer->id . ': ' . $e->getMessage());
        }

        if ($rows) return $rows;

        $sn = trim((string) ($customer->olt_sn ?: $customer->modem_sn ?: ''));
        $rows[] = [
            'source'                   => 'customer',
            'inventory_transaction_id' => null,
            'inventory_item_id'        => null,
            'name'                     => 'ONT / Modem',
            'sn'                       => $sn !== '' ? mb_substr($sn, 0, 500) : null,
            'qty'                      => 1,
            'unit_value'               => self::defaultDeviceValue(),
        ];
        $modem = trim((string) ($customer->modem_sn ?? ''));
        if ($modem !== '' && $customer->olt_sn && strcasecmp($modem, (string) $customer->olt_sn) !== 0) {
            $rows[] = [
                'source' => 'customer', 'inventory_transaction_id' => null, 'inventory_item_id' => null,
                'name' => 'Router / Modem', 'sn' => mb_substr($modem, 0, 500), 'qty' => 1, 'unit_value' => self::defaultDeviceValue(),
            ];
        }
        return $rows;
    }

    // ── Tugas tarik ─────────────────────────────────────────────────────────
    /** Tiket dismantle yang masih berjalan untuk pelanggan ini (null bila tidak ada). */
    public static function openTicketFor(Customer $customer): ?DismantleTicket
    {
        $conn = self::connOf($customer);
        $dismantleId = CustomerDismantle::on($conn)->where('customer_id', $customer->id)->value('id');
        if (!$dismantleId) return null;
        return DismantleTicket::on($conn)->where('customer_dismantle_id', $dismantleId)
            ->whereIn('status', self::OPEN_TICKET)->latest('id')->first();
    }

    /**
     * Buat tugas tarik perangkat (tiket dismantle + daftar perangkat). Idempoten: bila sudah ada tiket berjalan untuk
     * pelanggan ini, tiket itu yang dipakai (daftar perangkat dilengkapi bila belum ada).
     *
     * @param int[] $technicianIds kosong → teknisi default pengaturan (bila ada)
     */
    public static function createTask(Customer $customer, ?User $by = null, string $source = 'manual', array $technicianIds = [], ?string $notes = null): DismantleTicket
    {
        $conn = self::connOf($customer);
        if (!self::ready($conn)) throw new DeviceRetrievalException('Tabel Penarikan Perangkat belum ada. Jalankan php artisan migrate.');

        if ($existing = self::openTicketFor($customer)) {
            self::ensureItems($existing, $customer, $by);
            return $existing;
        }

        $techIds = array_values(array_unique(array_filter(array_map('intval', $technicianIds))));
        if (!$techIds && ($def = self::defaultTechnicianId())) $techIds = [$def];
        $devices = self::customerDevices($customer);
        $note = $notes !== null && trim($notes) !== '' ? mb_substr(trim($notes), 0, 500)
            : ($source === 'auto' ? 'Penarikan perangkat otomatis — pelanggan berhenti berlangganan.' : 'Penarikan perangkat pelanggan berhenti.');

        return DB::connection($conn)->transaction(function () use ($conn, $customer, $by, $techIds, $devices, $note) {
            $dismantle = CustomerDismantle::on($conn)->where('customer_id', $customer->id)->lockForUpdate()->first();
            if (!$dismantle) {
                $dismantle = new CustomerDismantle([
                    'customer_id'   => $customer->id,
                    'reason'        => 'permanently_off',
                    'total_arrears' => self::arrears($conn, (int) $customer->id),
                ]);
                $dismantle->setConnection($conn);
                $dismantle->save();
            }

            $ticket = new DismantleTicket([
                'customer_dismantle_id' => $dismantle->id,
                'ticket_number'         => self::nextTicketNumber($conn),
                'technician_id'         => $techIds[0] ?? null,
                'technician_ids'        => $techIds ?: null,
                'status'                => 'in_progress',
                'notes'                 => $note,
                'equipment_list'        => array_map(fn ($d) => ['name' => $d['name'], 'qty' => $d['qty'], 'sn' => (string) ($d['sn'] ?? '')], $devices) ?: null,
            ]);
            $ticket->setConnection($conn);
            $ticket->save();

            $dismantle->forceFill([
                'equipment_status' => 'in_progress',
                'requested_by'     => $by?->id,
                'requested_at'     => now(),
                'notes'            => $note,
            ])->save();

            self::insertItems($conn, $ticket, (int) $customer->id, $devices, $by);
            return $ticket;
        });
    }

    /** Lengkapi daftar perangkat tiket yang belum punya baris (mis. tiket dibuat dari halaman Pelanggan Dismantle). */
    public static function ensureItems(DismantleTicket $ticket, ?Customer $customer = null, ?User $by = null): int
    {
        $conn = self::connOf($ticket);
        if (DeviceRetrievalItem::on($conn)->where('dismantle_ticket_id', $ticket->id)->exists()) return 0;
        $customer ??= $ticket->dismantle?->customer;
        if (!$customer) return 0;

        // Tiket lama punya equipment_list teks bebas → pakai itu bila inventaris tidak mencatat apa pun.
        $devices = self::customerDevices($customer);
        if (($devices[0]['source'] ?? '') !== 'inventory' && !empty($ticket->equipment_list)) {
            $devices = [];
            foreach ((array) $ticket->equipment_list as $e) {
                $name = trim((string) (is_array($e) ? ($e['name'] ?? '') : $e));
                if ($name === '') continue;
                $devices[] = [
                    'source' => 'manual', 'inventory_transaction_id' => null, 'inventory_item_id' => null,
                    'name' => mb_substr($name, 0, 150), 'sn' => is_array($e) && !empty($e['sn']) ? mb_substr((string) $e['sn'], 0, 500) : null,
                    'qty' => max(1, (int) (is_array($e) ? ($e['qty'] ?? 1) : 1)), 'unit_value' => self::defaultDeviceValue(),
                ];
            }
            if (!$devices) $devices = self::customerDevices($customer);
        }
        return self::insertItems($conn, $ticket, (int) $customer->id, $devices, $by);
    }

    private static function insertItems(string $conn, DismantleTicket $ticket, int $customerId, array $devices, ?User $by): int
    {
        $n = 0;
        foreach ($devices as $d) {
            $it = new DeviceRetrievalItem([
                'dismantle_ticket_id'      => $ticket->id,
                'customer_id'              => $customerId,
                'source'                   => $d['source'],
                'inventory_transaction_id' => $d['inventory_transaction_id'],
                'inventory_item_id'        => $d['inventory_item_id'],
                'name'                     => $d['name'],
                'sn'                       => $d['sn'],
                'qty'                      => $d['qty'],
                'unit_value'               => $d['unit_value'],
                'created_by'               => $by?->id,
            ]);
            $it->setConnection($conn);
            $it->save();
            $n++;
        }
        return $n;
    }

    /** Tambah perangkat teks bebas ke tugas (mis. router milik ISP yang tidak tercatat di inventaris). */
    public static function addManualItem(DismantleTicket $ticket, array $data, ?User $by = null): DeviceRetrievalItem
    {
        $conn = self::connOf($ticket);
        if (in_array($ticket->status, ['cancelled'], true)) throw new DeviceRetrievalException('Tugas sudah dibatalkan.');
        $customerId = (int) ($ticket->dismantle?->customer_id ?? 0);
        if ($customerId <= 0) throw new DeviceRetrievalException('Pelanggan tugas ini tidak ditemukan.');
        $name = trim((string) ($data['name'] ?? ''));
        if ($name === '') throw new DeviceRetrievalException('Nama perangkat wajib diisi.');
        $value = isset($data['unit_value']) && $data['unit_value'] !== '' && $data['unit_value'] !== null
            ? max(0, (float) $data['unit_value']) : self::defaultDeviceValue();

        $it = new DeviceRetrievalItem([
            'dismantle_ticket_id' => $ticket->id,
            'customer_id'         => $customerId,
            'source'              => 'manual',
            'name'                => mb_substr($name, 0, 150),
            'sn'                  => trim((string) ($data['sn'] ?? '')) !== '' ? mb_substr(trim((string) $data['sn']), 0, 500) : null,
            'qty'                 => max(1, min(1000, (int) ($data['qty'] ?? 1))),
            'unit_value'          => round($value, 2),
            'created_by'          => $by?->id,
        ]);
        $it->setConnection($conn);
        $it->save();
        return $it;
    }

    /** Ganti teknisi tugas (sama dengan "Tugaskan" di Tiket Dismantle). */
    public static function assign(DismantleTicket $ticket, array $technicianIds, ?string $notes = null): DismantleTicket
    {
        if (!in_array($ticket->status, self::OPEN_TICKET, true)) throw new DeviceRetrievalException('Tugas sudah selesai/dibatalkan.');
        $ids = array_values(array_unique(array_filter(array_map('intval', $technicianIds))));
        $ticket->update([
            'technician_id'  => $ids[0] ?? null,
            'technician_ids' => $ids ?: null,
            'notes'          => $notes !== null && trim($notes) !== '' ? mb_substr(trim($notes), 0, 500) : $ticket->notes,
        ]);
        return $ticket;
    }

    /** Teknisi ditugaskan pada tiket ini (technician_id atau technician_ids). */
    public static function isAssigned(User $user, DismantleTicket $ticket): bool
    {
        $ids = array_map('intval', (array) ($ticket->technician_ids ?? []));
        return in_array((int) $user->id, $ids, true) || (int) $ticket->technician_id === (int) $user->id;
    }

    /** Batasi query tiket ke milik teknisi. */
    public static function scopeAssigned(Builder $q, User $user): Builder
    {
        return $q->where(fn ($w) => $w->where('technician_id', $user->id)->orWhereJsonContains('technician_ids', $user->id));
    }

    // ── Hasil per perangkat ──────────────────────────────────────────────────
    /**
     * Catat hasil satu perangkat. Sekali catat (stok tidak dibalik otomatis).
     *  - returned_good : transaksi inventaris 'out' → dibuat transaksi 'in' (stok gudang bertambah) + returned_at diisi.
     *                    Perangkat tanpa transaksi boleh dimasukkan ke barang inventaris pilihan ($inventoryItemId).
     *  - damaged       : transaksi 'damaged' (stok tidak berubah) + returned_at diisi — masuk laporan Barang Rusak.
     *  - lost          : inventaris tidak diubah; ditandai perlu ditagih (bila pengaturan aktif).
     *  - refused       : inventaris tidak diubah.
     * Bila semua perangkat tugas sudah dicatat, tiket dismantle diselesaikan (status done) seperti alur lama.
     */
    public static function recordOutcome(DeviceRetrievalItem $item, string $outcome, ?User $by = null, ?string $notes = null, ?string $photo = null, ?int $inventoryItemId = null): DeviceRetrievalItem
    {
        if (!array_key_exists($outcome, self::OUTCOMES)) throw new DeviceRetrievalException('Hasil tidak dikenal.');
        $conn = self::connOf($item);

        return DB::connection($conn)->transaction(function () use ($conn, $item, $outcome, $by, $notes, $photo, $inventoryItemId) {
            /** @var DeviceRetrievalItem $fresh */
            $fresh = DeviceRetrievalItem::on($conn)->lockForUpdate()->find($item->id);
            if (!$fresh) throw new DeviceRetrievalException('Perangkat tidak ditemukan.');
            if ($fresh->outcome !== null) throw new DeviceRetrievalException('Hasil perangkat "' . $fresh->name . '" sudah dicatat sebelumnya.');
            $ticket = DismantleTicket::on($conn)->find($fresh->dismantle_ticket_id);
            if (!$ticket || $ticket->status === 'cancelled') throw new DeviceRetrievalException('Tugas tarik sudah dibatalkan.');

            [$stockTrxId, $stockNote] = self::moveStock($fresh, $ticket, $outcome, $by, $inventoryItemId);

            $fresh->forceFill([
                'outcome'              => $outcome,
                'notes'                => $notes !== null && trim($notes) !== '' ? mb_substr(trim($notes), 0, 500) : null,
                'photo'                => $photo,
                'processed_by'         => $by?->id,
                'processed_at'         => now(),
                'stock_transaction_id' => $stockTrxId,
                'stock_note'           => $stockNote ? mb_substr($stockNote, 0, 255) : null,
                'charge_flag'          => $outcome === 'lost' && self::lostChargeFlag(),
            ])->save();

            self::completeIfDone($ticket, $by);
            return $fresh;
        });
    }

    /** @return array{0:?int, 1:?string} [id transaksi stok, catatan] */
    private static function moveStock(DeviceRetrievalItem $it, DismantleTicket $ticket, string $outcome, ?User $by, ?int $inventoryItemId): array
    {
        if (!in_array($outcome, ['returned_good', 'damaged'], true)) return [null, null];
        $ref = '[Penarikan ' . $ticket->ticket_number . ']';

        // Perangkat dari transaksi inventaris → logika sama dengan InventoryController::returnToStock / markDamaged.
        if ($it->inventory_transaction_id) {
            return DB::connection(self::INV_CONN)->transaction(function () use ($it, $outcome, $by, $ref) {
                $orig = InventoryTransaction::whereKey($it->inventory_transaction_id)->lockForUpdate()->first();
                if (!$orig) return [null, 'Transaksi inventaris asal tidak ditemukan — stok tidak diubah.'];
                if ($orig->returned_at) return [null, 'Transaksi inventaris ' . $orig->reference_number . ' sudah diproses sebelumnya — stok tidak diubah.'];
                if ($orig->type !== 'out' || $orig->related_type !== Customer::class || (int) $orig->related_id !== (int) $it->customer_id) {
                    return [null, 'Transaksi inventaris tidak cocok dengan pelanggan — stok tidak diubah.'];
                }
                $invItem = InventoryItem::lockForUpdate()->find($orig->inventory_item_id);
                if (!$invItem) return [null, 'Barang inventaris tidak ditemukan — stok tidak diubah.'];

                if ($outcome === 'returned_good') {
                    $before = (int) $invItem->stock_current;
                    $after  = $before + (int) $orig->quantity;
                    $invItem->update(['stock_current' => $after]);
                    $new = InventoryTransaction::create([
                        'reference_number'  => InventoryTransaction::generateRef(),
                        'inventory_item_id' => $invItem->id,
                        'type'              => 'in',
                        'quantity'          => $orig->quantity,
                        'stock_before'      => $before,
                        'stock_after'       => $after,
                        'unit_price'        => $orig->unit_price,
                        'reason'            => 'Penarikan perangkat pelanggan berhenti',
                        'related_type'      => $orig->related_type,
                        'related_id'        => $orig->related_id,
                        'notes'             => $ref . ' [Kembali dari pelanggan] ref: ' . $orig->reference_number,
                        'sn'                => $orig->sn,
                        'created_by'        => $by?->id,
                    ]);
                    $note = 'Masuk stok gudang (' . $new->reference_number . ').';
                } else {
                    $new = InventoryTransaction::create([
                        'reference_number'  => InventoryTransaction::generateRef(),
                        'inventory_item_id' => $orig->inventory_item_id,
                        'type'              => 'damaged',
                        'quantity'          => $orig->quantity,
                        'stock_before'      => $orig->stock_after,
                        'stock_after'       => $orig->stock_after,
                        'unit_price'        => $orig->unit_price,
                        'reason'            => 'Barang rusak (penarikan perangkat)',
                        'related_type'      => $orig->related_type,
                        'related_id'        => $orig->related_id,
                        'notes'             => $ref . ' [Rusak] ref: ' . $orig->reference_number,
                        'sn'                => $orig->sn,
                        'created_by'        => $by?->id,
                    ]);
                    $note = 'Tercatat di Barang Rusak (' . $new->reference_number . ').';
                }
                $orig->update(['returned_at' => now()]);
                return [(int) $new->id, $note];
            });
        }

        // Perangkat teks bebas: hanya masuk inventaris bila barang inventaris dipilih.
        if (!$inventoryItemId) {
            return [null, 'Tidak terhubung inventaris — serahkan fisik perangkat ke gudang secara manual.'];
        }

        return DB::connection(self::INV_CONN)->transaction(function () use ($it, $outcome, $by, $ref, $inventoryItemId) {
            $invItem = InventoryItem::lockForUpdate()->find($inventoryItemId);
            if (!$invItem || !$invItem->is_active || $invItem->reseller_id) throw new DeviceRetrievalException('Barang inventaris tidak valid.');
            $qty = max(1, (int) $it->qty);
            $sns = array_values(array_filter(array_map('trim', explode(',', (string) $it->sn)), fn ($s) => $s !== ''));
            $type = $outcome === 'returned_good' ? 'in' : 'damaged';
            if ($type === 'in' && ($err = $invItem->stockAdjustmentSnError('in', $qty, $sns))) {
                throw new DeviceRetrievalException($err);
            }
            $sns = $sns ? $invItem->canonicalSns($sns) : [];
            $before = (int) $invItem->stock_current;
            $after  = $type === 'in' ? $before + $qty : $before;
            if ($type === 'in') $invItem->update(['stock_current' => $after]);
            $new = InventoryTransaction::create([
                'reference_number'  => InventoryTransaction::generateRef(),
                'inventory_item_id' => $invItem->id,
                'type'              => $type,
                'quantity'          => $qty,
                'stock_before'      => $before,
                'stock_after'       => $after,
                'unit_price'        => (float) $invItem->cost_price,
                'reason'            => $type === 'in' ? 'Penarikan perangkat pelanggan berhenti' : 'Barang rusak (penarikan perangkat)',
                'related_type'      => Customer::class,
                'related_id'        => $it->customer_id,
                'notes'             => $ref . ' ' . $it->name,
                'sn'                => $sns ? implode(',', $sns) : null,
                'created_by'        => $by?->id,
            ]);
            $it->inventory_item_id = $invItem->id;
            return [(int) $new->id, ($type === 'in' ? 'Masuk stok gudang (' : 'Tercatat di Barang Rusak (') . $new->reference_number . ').'];
        });
    }

    /** Semua perangkat sudah dicatat → tiket selesai + poin dismantle + status dismantle 'taken' (sama dengan alur lama). */
    private static function completeIfDone(DismantleTicket $ticket, ?User $by): void
    {
        $conn = self::connOf($ticket);
        $items = DeviceRetrievalItem::on($conn)->where('dismantle_ticket_id', $ticket->id)->get(['outcome']);
        if ($items->isEmpty() || $items->contains(fn ($i) => $i->outcome === null)) return;
        if (!in_array($ticket->status, self::OPEN_TICKET, true)) return;

        $summary = $items->groupBy('outcome')->map->count()
            ->map(fn ($n, $o) => $n . ' ' . mb_strtolower(self::OUTCOMES[$o] ?? $o))->implode(', ');
        $ticket->update([
            'status'       => 'done',
            'completed_at' => now(),
            'pickup_at'    => $ticket->pickup_at ?? now(),
            'pickup_notes' => mb_substr('Hasil per perangkat: ' . $summary . '.', 0, 500),
        ]);

        try {
            $pts = (int) setting('point_dismantle', 2);
            $techIds = $ticket->technician_ids ?: ($ticket->technician_id ? [$ticket->technician_id] : []);
            foreach ($techIds as $tid) {
                $tech = User::find($tid);
                if ($tech && $pts > 0) PointLog::award($tech, $ticket, 'dismantle', $pts, "Tiket dismantle #{$ticket->ticket_number}");
            }
        } catch (\Throwable $e) {
            Log::warning('[DeviceRetrieval] poin dismantle gagal: ' . $e->getMessage());
        }

        $allDone = DismantleTicket::on($conn)->where('customer_dismantle_id', $ticket->customer_dismantle_id)
            ->where('id', '!=', $ticket->id)->whereNotIn('status', ['done', 'cancelled'])->doesntExist();
        if ($allDone) {
            CustomerDismantle::on($conn)->whereKey($ticket->customer_dismantle_id)
                ->update(['equipment_status' => 'taken', 'taken_at' => now(), 'updated_at' => now()]);
        }
    }

    /** Tandai perangkat hilang sudah ditagih (tagihan dibuat lewat Invoice Manual). */
    public static function markCharged(DeviceRetrievalItem $item, ?string $note = null): DeviceRetrievalItem
    {
        if ($item->outcome !== 'lost') throw new DeviceRetrievalException('Hanya perangkat hilang yang bisa ditandai sudah ditagih.');
        $item->forceFill([
            'charge_flag' => true,
            'charged_at'  => now(),
            'charge_note' => $note !== null && trim($note) !== '' ? mb_substr(trim($note), 0, 255) : null,
        ])->save();
        return $item;
    }

    // ── Laporan ─────────────────────────────────────────────────────────────
    /** Perangkat belum kembali (tugas tidak dibatalkan). */
    public static function outstandingQuery(?string $conn = null): Builder
    {
        $conn ??= DB::getDefaultConnection();
        return DeviceRetrievalItem::on($conn)->whereNull('outcome')
            ->whereIn('dismantle_ticket_id', DismantleTicket::on($conn)->where('status', '!=', 'cancelled')->select('id'));
    }

    /** Terapkan filter kelompok umur (AGING key) ke query item. */
    public static function applyAging(Builder $q, string $bucket): Builder
    {
        if (!isset(self::AGING[$bucket])) return $q;
        [$min, $max] = self::AGING[$bucket];
        $q->where('created_at', '<=', now()->startOfDay()->subDays($min)->endOfDay());
        if ($max !== null) $q->where('created_at', '>=', now()->startOfDay()->subDays($max));
        return $q;
    }

    /** Ringkasan untuk kartu & laporan. */
    public static function summary(?string $conn = null): array
    {
        $conn ??= DB::getDefaultConnection();
        $out = [
            'open_tasks' => 0, 'outstanding' => 0, 'outstanding_value' => 0.0, 'lost' => 0, 'lost_value' => 0.0,
            'to_charge' => 0, 'to_charge_value' => 0.0, 'refused' => 0, 'returned_good' => 0, 'damaged' => 0, 'aging' => [],
        ];
        foreach (array_keys(self::AGING) as $k) $out['aging'][$k] = 0;
        if (!self::ready($conn)) return $out;

        $out['open_tasks'] = DismantleTicket::on($conn)->whereIn('status', self::OPEN_TICKET)->count();
        foreach (self::outstandingQuery($conn)->get(['id', 'qty', 'unit_value', 'created_at']) as $it) {
            $out['outstanding']++;
            $out['outstanding_value'] += $it->totalValue();
            $age = $it->ageDays();
            foreach (self::AGING as $k => [$min, $max]) {
                if ($age >= $min && ($max === null || $age <= $max)) { $out['aging'][$k]++; break; }
            }
        }
        $rows = DeviceRetrievalItem::on($conn)->whereNotNull('outcome')
            ->selectRaw('outcome, COUNT(*) as n, COALESCE(SUM(qty * unit_value), 0) as v')
            ->groupBy('outcome')->get();
        foreach ($rows as $r) {
            if (array_key_exists($r->outcome, self::OUTCOMES)) $out[$r->outcome] = (int) $r->n;
            if ($r->outcome === 'lost') $out['lost_value'] = (float) $r->v;
        }
        $charge = DeviceRetrievalItem::on($conn)->where('outcome', 'lost')->where('charge_flag', true)->whereNull('charged_at')
            ->selectRaw('COUNT(*) as n, COALESCE(SUM(qty * unit_value), 0) as v')->first();
        $out['to_charge'] = (int) ($charge->n ?? 0);
        $out['to_charge_value'] = (float) ($charge->v ?? 0);
        $out['outstanding_value'] = round($out['outstanding_value'], 2);
        return $out;
    }

    /** Hasil per bulan (dicatat) untuk N bulan terakhir: [['label','returned_good','damaged','lost','refused','lost_value']]. */
    public static function monthly(int $months = 6, ?string $conn = null): array
    {
        $conn ??= DB::getDefaultConnection();
        $from = now()->startOfMonth()->subMonths(max(1, $months) - 1);
        $out = [];
        for ($i = 0; $i < $months; $i++) {
            $m = $from->copy()->addMonths($i);
            $out[$m->format('Y-m')] = ['label' => $m->locale('id')->isoFormat('MMM YYYY'), 'returned_good' => 0, 'damaged' => 0, 'lost' => 0, 'refused' => 0, 'lost_value' => 0.0];
        }
        if (!self::ready($conn)) return array_values($out);
        $rows = DeviceRetrievalItem::on($conn)->whereNotNull('outcome')->where('processed_at', '>=', $from)
            ->get(['outcome', 'qty', 'unit_value', 'processed_at']);
        foreach ($rows as $r) {
            $k = $r->processed_at?->format('Y-m');
            if (!isset($out[$k]) || !isset($out[$k][$r->outcome])) continue;
            $out[$k][$r->outcome]++;
            if ($r->outcome === 'lost') $out[$k]['lost_value'] += $r->totalValue();
        }
        return array_values($out);
    }

    // ── Pengingat WA ─────────────────────────────────────────────────────────
    /**
     * Ingatkan pelanggan yang perangkatnya belum kembali (≥ N hari sejak tugas dibuat, jeda antar pengingat,
     * maksimum kali). Semua perusahaan. Satu pesan per pelanggan per putaran.
     *
     * @return array{customers:int, sent:int, skipped:int, failed:int}
     */
    public static function remind(bool $dryRun = false, ?callable $log = null): array
    {
        $stats = ['customers' => 0, 'sent' => 0, 'skipped' => 0, 'failed' => 0];
        $after = self::reminderAfterDays();
        $interval = self::reminderIntervalDays();
        $max = self::reminderMax();
        $company = trim((string) setting('company_name', '')) ?: config('app.name');

        foreach (self::connections() as $conn) {
            $items = self::outstandingQuery($conn)
                ->where('created_at', '<=', now()->subDays($after))
                ->where('reminder_count', '<', $max)
                ->where(fn ($w) => $w->whereNull('reminded_at')->orWhere('reminded_at', '<=', now()->subDays($interval)))
                ->orderBy('customer_id')->orderBy('id')->limit(2000)->get();

            foreach ($items->groupBy('customer_id') as $customerId => $group) {
                $stats['customers']++;
                $customer = Customer::on($conn)->find($customerId);
                $phone = $customer ? trim((string) $customer->whatsapp) : '';
                if (!$customer || $phone === '' || $customer->status !== 'inactive') {
                    $stats['skipped']++;
                    continue;
                }
                $list = $group->map(fn ($i) => '- ' . $i->name . ($i->qty > 1 ? ' x' . $i->qty : '') . ($i->sn ? ' (SN ' . $i->sn . ')' : ''))->implode("\n");
                $msg = "Halo {$customer->name},\n\nTerima kasih telah menggunakan layanan {$company}. Karena langganan Anda telah berhenti, "
                    . "mohon kesediaannya mengembalikan perangkat milik {$company} berikut:\n{$list}\n\n"
                    . 'Teknisi kami akan menghubungi Anda untuk penjemputan, atau perangkat dapat diantar ke kantor kami. Terima kasih.';

                if ($dryRun) {
                    $stats['sent']++;
                    $log && $log("[{$conn}] DRY {$customer->name} — {$group->count()} perangkat");
                    continue;
                }
                $ok = false;
                try {
                    if (setting('whatsapp_enabled')) {
                        $ok = app(\App\Services\WhatsappService::class)->send($phone, $msg, null, 'device_retrieval');
                    }
                } catch (\Throwable $e) {
                    Log::warning('[DeviceRetrieval] WA gagal cust=' . $customerId . ': ' . $e->getMessage());
                }
                if (!$ok) {
                    $stats['failed']++;
                    $log && $log("[{$conn}] GAGAL {$customer->name}");
                    continue;
                }
                DeviceRetrievalItem::on($conn)->whereIn('id', $group->pluck('id'))->update([
                    'reminded_at'    => now(),
                    'reminder_count' => DB::raw('reminder_count + 1'),
                    'updated_at'     => now(),
                ]);
                $stats['sent']++;
                $log && $log("[{$conn}] SENT {$customer->name} — {$group->count()} perangkat");
            }
        }
        return $stats;
    }

    /** Koneksi perusahaan yang hidup & sudah dimigrasi. */
    public static function connections(): array
    {
        $out = [];
        $conns = CompanyContext::singleCompany() ? [CompanyContext::CONNECTION_A] : [CompanyContext::CONNECTION_A, CompanyContext::CONNECTION_B];
        foreach (array_unique($conns) as $conn) {
            try {
                if (!config("database.connections.{$conn}")) continue;
                DB::connection($conn)->getPdo();
                if (!self::ready($conn)) continue;
            } catch (\Throwable) {
                continue;
            }
            $out[] = $conn;
        }
        return $out;
    }

    // ── Util ────────────────────────────────────────────────────────────────
    /** Nomor tiket DMT-YYYYMMDD-#### (format sama dengan DismantleTicket::generateNumber) pada koneksi tertentu. */
    public static function nextTicketNumber(string $conn): string
    {
        $prefix = 'DMT-' . date('Ymd') . '-';
        $last = DismantleTicket::on($conn)->where('ticket_number', 'like', $prefix . '%')->orderByDesc('ticket_number')->value('ticket_number');
        $seq = $last ? ((int) substr($last, -4)) + 1 : 1;
        return $prefix . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }

    private static function arrears(string $conn, int $customerId): float
    {
        try {
            return (float) Invoice::on($conn)->where('customer_id', $customerId)
                ->whereIn('status', ['overdue', 'unpaid', 'partial'])
                ->selectRaw('COALESCE(SUM(total_amount - paid_amount), 0) as total')
                ->value('total');
        } catch (\Throwable) {
            return 0.0;
        }
    }

    public static function deletePhoto(?string $path): void
    {
        if (!$path || str_starts_with($path, 'http')) return;
        try {
            Storage::disk('public')->delete($path);
        } catch (\Throwable) {
            // abaikan
        }
    }

    public static function rp(float|int|string|null $v): string
    {
        return 'Rp ' . number_format((float) $v, 0, ',', '.');
    }
}
