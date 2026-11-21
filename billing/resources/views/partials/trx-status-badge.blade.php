{{--
    Badge status persetujuan sebuah InventoryTransaction.

    Dipakai di halaman riwayat perpindahan (admin & portal gudang). Halaman itu
    menampilkan SEMUA transaksi, termasuk pengembalian teknisi yang masih menunggu
    konfirmasi dan yang sudah DITOLAK — tanpa penanda ini keduanya terbaca sebagai
    pergerakan barang yang benar-benar terjadi.

    Param: $trx (InventoryTransaction)
--}}
@if ($trx->rejected_at)
    <span class="inline-block px-2 py-0.5 text-xs rounded bg-red-100 text-red-700 whitespace-nowrap"
          @if($trx->rejected_reason) title="Alasan: {{ $trx->rejected_reason }}" @endif>
        <i class="fas fa-xmark mr-0.5"></i> Ditolak
    </span>
@elseif ($trx->approved_at === null)
    <span class="inline-block px-2 py-0.5 text-xs rounded bg-amber-100 text-amber-700 whitespace-nowrap"
          title="Belum dikonfirmasi gudang — belum memengaruhi stok">
        <i class="fas fa-clock mr-0.5"></i> Menunggu
    </span>
@else
    <span class="inline-block px-2 py-0.5 text-xs rounded bg-emerald-50 text-emerald-700 whitespace-nowrap">
        <i class="fas fa-check mr-0.5"></i> Sah
    </span>
@endif
