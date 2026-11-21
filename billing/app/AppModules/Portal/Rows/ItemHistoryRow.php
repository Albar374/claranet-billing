<?php

namespace App\AppModules\Portal\Rows;

use App\Models\Customer;
use App\Models\InventoryItem;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Baris gabungan Riwayat Barang teknisi (permintaan disetujui + penyerahan disetujui + barang ke
 * pelanggan) — hanya dibaca dari subquery UNION (lihat TkItemHistoryModule), tidak pernah ditulis.
 * id = "r<id item_request_items>" | "t<id transaksi>" | "c<id transaksi>".
 */
class ItemHistoryRow extends Model
{
    protected $connection = 'mysql';
    protected $table = 'item_history';
    public $incrementing = false;
    protected $keyType = 'string';
    public $timestamps = false;
    protected $guarded = ['*'];
    protected $casts = ['date' => 'datetime', 'qty' => 'integer'];

    public function item() { return $this->belongsTo(InventoryItem::class, 'inventory_item_id'); }
    public function approver() { return $this->belongsTo(User::class, 'approver_id'); }
    public function customer() { return $this->belongsTo(Customer::class, 'customer_id'); }
}
