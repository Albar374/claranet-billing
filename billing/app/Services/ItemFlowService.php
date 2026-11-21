<?php
namespace App\Services;

use App\Models\Customer;
use App\Models\InventoryItem;
use App\Models\InventoryTransaction;
use App\Models\ItemRequest;
use App\Models\NotificationChannel;
use App\Models\User;
use App\Models\UserItemHolding;
use App\Models\WhatsappTemplate;
use Illuminate\Support\Facades\DB;
use App\Models\Role;

class ItemFlowService
{
    public function __construct(private WhatsappService $wa) {}

    /**
     * Serahkan barang dari gudang ke teknisi (approve request).
     * Mengurangi stock_current inventory_items dan menambah qty di user_item_holdings.
     */
    public function handOverToTechnician(InventoryItem $item, User $technician, int $qty, User $actor, ?string $notes = null, ?string $sn = null): void
    {
        DB::transaction(function () use ($item, $technician, $qty, $actor, $notes, $sn) {
            // Kunci baris barang lalu baca stok dari data terkunci. Pemanggil memang
            // sudah mengecek stok, tapi cek itu di LUAR transaksi — dua penyerahan
            // bersamaan bisa lolos berbarengan dan membuat stock_current minus.
            $locked = InventoryItem::lockForUpdate()->find($item->id);
            if (!$locked) {
                throw new \RuntimeException('Barang tidak ditemukan.');
            }
            $before = (int) $locked->stock_current;
            if ($before < $qty) {
                throw new \RuntimeException("Stok gudang tidak cukup. Tersedia: {$before}.");
            }
            $locked->update(['stock_current' => $before - $qty]);

            $holding = UserItemHolding::firstOrNew(
                ['user_id' => $technician->id, 'inventory_item_id' => $item->id],
                ['qty' => 0],
            );
            $holding->qty = (int) $holding->qty + (int) $qty;
            $holding->save();

            $gudangInfo = $locked->location ? '[Dari Gudang: ' . $locked->location . ']' : null;
            $fullNotes  = implode("\n", array_filter([$gudangInfo, $notes])) ?: null;

            InventoryTransaction::create([
                'reference_number' => InventoryTransaction::generateRef(),
                'inventory_item_id'=> $locked->id,
                'type'             => 'out',
                'quantity'         => $qty,
                'stock_before'     => $before,
                'stock_after'      => $before - $qty,
                'reason'           => 'Diserahkan ke teknisi',
                'related_type'     => User::class,
                'related_id'       => $technician->id,
                'created_by'       => $actor->id,
                'notes'            => $fullNotes,
                'sn'               => $sn,
            ]);
        });
    }

    /**
     * Serahkan barang dari stok teknisi ke pelanggan.
     */
    public function handOverToCustomer(InventoryItem $item, User $technician, Customer $customer, int $qty, ?string $notes = null, ?string $sn = null): void
    {
        $this->handOverToEntity($item, $technician, Customer::class, $customer->id, $qty, 'Dipasang ke pelanggan', $notes, $sn);
    }

    /**
     * Serahkan barang dari stok teknisi ke calon pelanggan (untuk tiket pemasangan
     * sebelum customer dibuat). Transaksi nantinya dirujuk ke customer setelah
     * prospek dikonversi.
     */
    public function handOverToProspect(InventoryItem $item, User $technician, \App\Models\ProspectCustomer $prospect, int $qty, ?string $notes = null, ?string $sn = null): void
    {
        $this->handOverToEntity($item, $technician, \App\Models\ProspectCustomer::class, $prospect->id, $qty, 'Dipasang ke calon pelanggan (pemasangan)', $notes, $sn);
    }

    /**
     * Pakai barang dari stok teknisi untuk sebuah project (Tiket Project).
     * Mengurangi holding teknisi & mencatat transaksi 'out' terhubung ke project.
     */
    public function useForProject(InventoryItem $item, User $technician, \App\Models\ProjectTicket $project, int $qty, ?string $notes = null, ?string $sn = null): void
    {
        $this->handOverToEntity($item, $technician, \App\Models\ProjectTicket::class, $project->id, $qty, 'Dipakai untuk project', $notes, $sn);
    }

    private function handOverToEntity(InventoryItem $item, User $technician, string $relatedType, int $relatedId, int $qty, string $reason, ?string $notes, ?string $sn = null): void
    {
        DB::transaction(function () use ($item, $technician, $relatedType, $relatedId, $qty, $reason, $notes, $sn) {
            $holding = UserItemHolding::where('user_id', $technician->id)
                ->where('inventory_item_id', $item->id)
                ->lockForUpdate()
                ->first();

            if (!$holding || $holding->qty < $qty) {
                throw new \RuntimeException('Stok teknisi tidak cukup.');
            }

            $holding->decrement('qty', $qty);
            if ($holding->qty <= 0) $holding->delete();

            InventoryTransaction::create([
                'reference_number' => InventoryTransaction::generateRef(),
                'inventory_item_id'=> $item->id,
                'type'             => 'out',
                'quantity'         => $qty,
                'stock_before'     => 0,
                'stock_after'      => 0,
                'reason'           => $reason,
                'related_type'     => $relatedType,
                'related_id'       => $relatedId,
                'created_by'       => $technician->id,
                'notes'            => $notes,
                'sn'               => $sn ?: null,
            ]);
        });
    }

    /**
     * Kirim notifikasi WA ke semua user role gudang saat teknisi membuat request.
     */
    public function notifyRequestCreated(ItemRequest $request): void
    {
        $request->loadMissing('items.item', 'requester');

        $gudangUsers = User::role('Gudang')->where('is_active', true)->get();
        if ($gudangUsers->isEmpty()) return;

        $template = WhatsappTemplate::getByType('item_request_created');
        if (!$template) return;

        $gateway = NotificationChannel::gatewayFor('item_request_created');
        if (!$gateway) return; // channel dimatikan oleh admin → skip

        $daftar = $request->items->map(fn($i) =>
            "- {$i->item->name} ({$i->item->code}) × {$i->qty_requested}"
        )->implode("\n");

        foreach ($gudangUsers as $u) {
            if (!$u->phone) continue;
            $vars = [
                'nama_gudang'    => $u->name,
                'nama_teknisi'   => $request->requester->name,
                'nomor_request'  => $request->reference_number,
                'catatan'        => $request->notes ?: '-',
                'daftar_barang'  => $daftar,
                'nama_isp'       => setting('company_name', config('app.name')),
            ];
            $message = $template->render($vars);
            $this->wa->send($u->phone, $message, $gateway, 'item_request_created', $vars);
        }
    }

    /**
     * Kirim notifikasi WA ke teknisi saat request disetujui.
     */
    public function notifyRequestApproved(ItemRequest $request): void
    {
        $request->loadMissing('items.item', 'requester', 'approver');
        $teknisi = $request->requester;
        if (!$teknisi || !$teknisi->phone) return;

        $template = WhatsappTemplate::getByType('item_request_approved');
        if (!$template) return;

        $gateway = NotificationChannel::gatewayFor('item_request_approved');
        if (!$gateway) return; // channel dimatikan → skip

        $daftar = $request->items->map(fn($i) =>
            "- {$i->item->name} ({$i->item->code}) × {$i->qty_approved}"
        )->implode("\n");

        $vars = [
            'nama_teknisi'  => $teknisi->name,
            'nama_gudang'   => $request->approver?->name ?? '-',
            'nomor_request' => $request->reference_number,
            'daftar_barang' => $daftar,
            'nama_isp'      => setting('company_name', config('app.name')),
        ];
        $this->wa->send($teknisi->phone, $template->render($vars), $gateway, 'item_request_approved', $vars);
    }

    /**
     * Kirim notifikasi WA ke teknisi saat request ditolak.
     */
    public function notifyRequestRejected(ItemRequest $request): void
    {
        $request->loadMissing('requester', 'approver');
        $teknisi = $request->requester;
        if (!$teknisi || !$teknisi->phone) return;

        $template = WhatsappTemplate::getByType('item_request_rejected');
        if (!$template) return;

        $gateway = NotificationChannel::gatewayFor('item_request_rejected');
        if (!$gateway) return; // channel dimatikan → skip

        $vars = [
            'nama_teknisi'  => $teknisi->name,
            'nama_gudang'   => $request->approver?->name ?? '-',
            'nomor_request' => $request->reference_number,
            'alasan'        => $request->rejected_reason ?: 'Tidak diberikan.',
            'nama_isp'      => setting('company_name', config('app.name')),
        ];
        $this->wa->send($teknisi->phone, $template->render($vars), $gateway, 'item_request_rejected', $vars);
    }
}
