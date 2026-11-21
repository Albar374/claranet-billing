<?php
namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\CustomerDismantle;
use App\Models\DismantleTicket;
use App\Models\InventoryCategory;
use App\Models\PointLog;
use App\Models\InventoryItem;
use App\Models\InventoryTransaction;
use App\Models\InventoryUnit;
use App\Models\ItemRequest;
use App\Models\StockOpname;
use App\Models\StockOpnameItem;
use App\Models\Ticket;
use App\Models\User;
use App\Models\UserItemHolding;
use App\Services\CompanyContext;
use App\Services\ItemFlowService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class GudangPortalController extends Controller
{
    public function dashboard()
    {
        // Model inventory di-pin ke DB A (mirror di DB B hanya untuk FK) —
        // jangan CompanyMerge dua koneksi, datanya jadi dobel/double-count.
        // Barang gudang admin = reseller_id NULL. Tanpa scope ini, barang milik
        // gudang reseller ikut terhitung → total & stok rendah menggelembung.
        $stats = [
            'total_items'      => InventoryItem::active()->whereNull('reseller_id')->count(),
            'low_stock'        => InventoryItem::active()->whereNull('reseller_id')->lowStock()->count(),
            'pending_requests' => ItemRequest::where('status', 'pending')->count(),
            'teknisi_holdings' => \App\Models\UserItemHolding::whereHas('item', fn ($i) => $i->whereNull('reseller_id'))->sum('qty'),
        ];

        $pendingRequests = ItemRequest::with(['requester', 'items.item'])
            ->where('status', 'pending')
            ->latest()->take(5)->get();

        $lowStock = InventoryItem::active()->whereNull('reseller_id')
            ->lowStock()->orderBy('stock_current')->take(5)->get();

        return view('gudang.dashboard', compact('stats', 'pendingRequests', 'lowStock'));
    }

    public function items(Request $request)
    {
        // WAJIB whereNull('reseller_id'): barang gudang reseller tak boleh muncul di
        // portal gudang admin. Tanpa ini barang reseller tampil & bisa dicentang,
        // tapi bulkItemDestroy memfilternya → terlihat "tidak terhapus" tanpa pesan.
        $q = InventoryItem::whereNull('reseller_id')->with('category');

        if ($search = $request->input('q')) {
            $q->where(function ($w) use ($search) {
                $w->where('name', 'like', "%{$search}%")
                  ->orWhere('code', 'like', "%{$search}%")
                  ->orWhere('location', 'like', "%{$search}%");
            });
        }
        if ($loc = $request->input('location')) {
            $q->where('location', $loc);
        }
        // Filter dari widget dashboard (opsional, hanya bila param ada).
        if ($request->input('status') === 'active') {
            $q->active();
        }
        if ($request->input('stock') === 'low') {
            $q->active()->lowStock();
        }

        $items     = $q->orderBy('name')->paginate(10)->withQueryString();
        $locations = InventoryItem::whereNull('reseller_id')->distinct()
                        ->whereNotNull('location')->pluck('location');
        $allItems  = InventoryItem::whereNull('reseller_id')->with('category:id,name')
                        ->where('is_active', true)
                        ->orderBy('name')
                        ->get(['id', 'inventory_category_id', 'code', 'name', 'stock_current', 'unit']);

        return view('gudang.items', compact('items', 'locations', 'allItems'));
    }

    public function damaged(Request $request)
    {
        $q = InventoryTransaction::with(['item.category', 'relatedCustomer', 'creator'])
            ->where('type', 'damaged')
            ->whereHas('item', fn ($i) => $i->whereNull('reseller_id'))
            ->whereNotNull('approved_at')
            ->whereNull('rejected_at')
            ->whereNull('returned_at');

        if ($search = $request->input('q')) {
            $q->whereHas('item', fn($w) => $w->where('name', 'like', "%{$search}%")->orWhere('code', 'like', "%{$search}%"));
        }

        $transactions = $q->latest()->paginate(10)->withQueryString();
        return view('gudang.damaged', compact('transactions'));
    }

    public function checks(Request $request)
    {
        $q = InventoryTransaction::with(['item.category', 'relatedCustomer', 'creator'])
            ->where('type', 'check')
            ->whereHas('item', fn ($i) => $i->whereNull('reseller_id'))
            ->whereNotNull('approved_at')
            ->whereNull('rejected_at')
            ->whereNull('returned_at');

        if ($search = $request->input('q')) {
            $q->whereHas('item', fn($w) => $w->where('name', 'like', "%{$search}%")->orWhere('code', 'like', "%{$search}%"));
        }

        $transactions = $q->latest()->paginate(10)->withQueryString();
        return view('gudang.checks', compact('transactions'));
    }

    public function pendingReports(Request $request)
    {
        // InventoryTransaction di-pin ke DB A (mirror di DB B hanya untuk FK) —
        // query satu koneksi saja; merge dua DB membuat laporan tampil dobel.
        $q = InventoryTransaction::with(['item.category', 'creator'])
            ->where(function ($w) {
                $w->whereIn('type', ['damaged', 'check'])
                  ->orWhere(function ($ww) {
                      $ww->where('type', 'in')->where('reason', 'like', '%teknisi%');
                  });
            })
            ->where('related_type', User::class)
            ->whereHas('item', fn ($i) => $i->whereNull('reseller_id'))
            ->whereNull('approved_at')
            ->whereNull('rejected_at');

        if ($search = $request->input('q')) {
            $q->where(function ($w) use ($search) {
                $w->whereHas('item', fn($i) => $i->where('name','like',"%{$search}%")->orWhere('code','like',"%{$search}%"))
                  ->orWhere('sn', 'like', "%{$search}%")
                  ->orWhere('reference_number', 'like', "%{$search}%");
            });
        }
        $pending = $q->latest()->paginate(10)->withQueryString();

        $customerByTicket = $this->resolveTicketCustomers(collect($pending->items()));

        return view('gudang.pending-reports', compact('pending', 'customerByTicket'));
    }

    private function resolveTicketCustomers(\Illuminate\Support\Collection $transactions): \Illuminate\Support\Collection
    {
        $nums = [];
        foreach ($transactions as $trx) {
            if (preg_match('/Ref tiket:\s*(TKT-[\w-]+)/i', (string) $trx->notes, $m)) {
                $nums[] = $m[1];
            }
        }
        $result = collect();
        if (empty($nums)) return $result;

        // Nomor tiket unik lintas perusahaan — cari di DB A dulu, sisanya di DB B.
        $nums = array_unique($nums);
        foreach ([CompanyContext::CONNECTION_A, CompanyContext::CONNECTION_B] as $conn) {
            $missing = array_diff($nums, $result->keys()->all());
            if (empty($missing)) break;
            $tickets = Ticket::on($conn)->with('customer')
                ->whereIn('ticket_number', array_values($missing))
                ->get();
            foreach ($tickets as $t) {
                $result[$t->ticket_number] = $t;
            }
        }
        return $result;
    }

    public function approveReport(InventoryTransaction $transaction)
    {
        $isReturnFromTech = $transaction->type === 'in'
            && str_contains((string) $transaction->reason, 'teknisi')
            && $transaction->related_type === User::class;

        abort_unless(
            (in_array($transaction->type, ['damaged','check']) || $isReturnFromTech)
            && $transaction->approved_at === null && $transaction->rejected_at === null,
            422
        );

        if ($this->isResellerItemId($transaction->inventory_item_id)) {
            return back()->with('error', 'Transaksi barang milik reseller tidak diproses dari portal gudang.');
        }

        try {
            DB::transaction(function () use ($transaction, $isReturnFromTech) {
                // Kunci baris transaksi & cek ulang statusnya. Cek di atas berada di
                // luar transaksi — tanpa ini klik "Setujui" dua kali pada pengembalian
                // teknisi menambah stok gudang dua kali.
                $this->lockPendingReport($transaction);

                if ($isReturnFromTech) {
                    // Kembalikan fisik ke stok gudang saat approve
                    $item   = InventoryItem::lockForUpdate()->findOrFail($transaction->inventory_item_id);
                    $before = $item->stock_current;
                    $after  = $before + (int) $transaction->quantity;

                    // Ambil lokasi tujuan dari notes (prefix "[Tujuan Gudang: X]")
                    $updates = ['stock_current' => $after];
                    if (preg_match('/\[Tujuan Gudang:\s*(.+?)\]/u', (string) $transaction->notes, $m)) {
                        $updates['location'] = trim($m[1]);
                    }
                    $item->update($updates);

                    $transaction->update([
                        'stock_before' => $before,
                        'stock_after'  => $after,
                        'approved_at'  => now(),
                        'approved_by'  => Auth::id(),
                    ]);
                } else {
                    $transaction->update([
                        'approved_at' => now(),
                        'approved_by' => Auth::id(),
                    ]);
                }
            });
        } catch (\Throwable $e) {
            return back()->with('error', 'Gagal: ' . $e->getMessage());
        }

        $label = $isReturnFromTech
            ? 'dikembalikan ke stok gudang'
            : ($transaction->type === 'damaged' ? 'masuk ke daftar barang rusak' : 'masuk ke daftar barang perlu dicek');
        return back()->with('success', "Penyerahan disetujui dan {$label}.");
    }

    public function rejectReport(Request $request, InventoryTransaction $transaction)
    {
        $isReturnFromTech = $transaction->type === 'in'
            && str_contains((string) $transaction->reason, 'teknisi')
            && $transaction->related_type === User::class;
        abort_unless(
            (in_array($transaction->type, ['damaged','check']) || $isReturnFromTech)
            && $transaction->approved_at === null && $transaction->rejected_at === null,
            422
        );
        $data = $request->validate(['rejected_reason' => 'required|string|max:500']);

        if ($this->isResellerItemId($transaction->inventory_item_id)) {
            return back()->with('error', 'Transaksi barang milik reseller tidak diproses dari portal gudang.');
        }

        try {
            DB::transaction(function () use ($transaction, $data) {
                // Kunci & cek ulang: tolak dua kali = qty dikembalikan dua kali ke
                // holding teknisi; tolak bersamaan dgn setujui = stok & holding dobel.
                $this->lockPendingReport($transaction);

                // Kembalikan qty ke holding teknisi
                if ($transaction->related_type === User::class && $transaction->related_id) {
                    $holding = UserItemHolding::firstOrNew(
                        ['user_id' => $transaction->related_id, 'inventory_item_id' => $transaction->inventory_item_id],
                        ['qty' => 0],
                    );
                    $holding->qty = (int) $holding->qty + (int) $transaction->quantity;
                    $holding->save();
                }

                $transaction->update([
                    'rejected_at'     => now(),
                    'approved_by'     => Auth::id(),
                    'rejected_reason' => $data['rejected_reason'],
                ]);
            });
        } catch (\Throwable $e) {
            return back()->with('error', 'Gagal: ' . $e->getMessage());
        }

        return back()->with('success', 'Laporan ditolak, qty dikembalikan ke stok teknisi.');
    }

    /**
     * Kunci baris transaksi laporan teknisi & pastikan masih pending. Dipanggil di
     * DALAM DB::transaction. Lempar exception bila sudah disetujui/ditolak.
     */
    private function lockPendingReport(InventoryTransaction $transaction): void
    {
        $row = InventoryTransaction::whereKey($transaction->id)->lockForUpdate()
            ->first(['id', 'approved_at', 'rejected_at']);
        if (!$row || $row->approved_at !== null || $row->rejected_at !== null) {
            throw new \RuntimeException('Laporan ini sudah diproses sebelumnya.');
        }
    }

    /** Apakah barang dgn id ini milik gudang reseller (bukan wewenang portal gudang admin). */
    private function isResellerItemId(?int $itemId): bool
    {
        return $itemId !== null
            && InventoryItem::whereKey($itemId)->whereNotNull('reseller_id')->exists();
    }

    public function returnToStock(InventoryTransaction $transaction)
    {
        // Guard anti double-proses (klik dobel / halaman basi): transaksi yang sudah
        // dikembalikan/rusak/dicek tak boleh diproses lagi — tanpa ini satu barang
        // rusak bisa menambah stok 2x dan SN-nya tercatat dobel.
        if ($transaction->returned_at) {
            return back()->with('error', 'Transaksi ini sudah diproses sebelumnya.');
        }
        if ($this->isResellerItemId($transaction->inventory_item_id)) {
            return back()->with('error', 'Transaksi barang milik reseller tidak diproses dari portal gudang.');
        }
        // Hanya transaksi yang sah (sudah disetujui & tidak ditolak). Laporan teknisi
        // yang masih pending diproses lewat menu Menunggu Persetujuan.
        if (!$transaction->countsForSnState()) {
            return back()->with('error', 'Transaksi ini belum disetujui atau sudah ditolak.');
        }
        // Hanya transaksi yang benar-benar mengeluarkan barang yang bisa dikembalikan.
        if (!in_array($transaction->type, ['out', 'damaged', 'check'], true)) {
            return back()->with('error', 'Transaksi ini bukan pengeluaran barang, tidak bisa dikembalikan ke stok.');
        }

        try {
            DB::transaction(function () use ($transaction) {
                $item   = InventoryItem::lockForUpdate()->findOrFail($transaction->inventory_item_id);
                // Re-cek di dalam lock (hindari race dua request bersamaan).
                // Baca ULANG dengan kunci baris (SELECT ... FOR UPDATE). fresh() biasa tidak
                // mengunci & di REPEATABLE READ bisa membaca snapshot lama, jadi dua klik
                // bersamaan sama-sama lolos. Kunci ini membuat klik kedua menunggu lalu
                // melihat returned_at yang sudah diisi klik pertama.
                if (InventoryTransaction::whereKey($transaction->id)->lockForUpdate()->value('returned_at')) {
                    throw new \RuntimeException('Transaksi ini sudah diproses sebelumnya.');
                }
                $before = $item->stock_current;
                $after  = $before + (int) $transaction->quantity;
                $item->update(['stock_current' => $after]);

                InventoryTransaction::create([
                    'reference_number'  => InventoryTransaction::generateRef(),
                    'inventory_item_id' => $item->id,
                    'type'              => 'in',
                    'quantity'          => $transaction->quantity,
                    'stock_before'      => $before,
                    'stock_after'       => $after,
                    'unit_price'        => $transaction->unit_price,
                    'reason'            => 'Dikembalikan ke stok',
                    'notes'             => 'Ref asal: ' . $transaction->reference_number,
                    'sn'                => $transaction->sn,
                    'created_by'        => auth()->id(),
                ]);

                $transaction->update(['returned_at' => now()]);
            });
        } catch (\Throwable $e) {
            return back()->with('error', 'Gagal: ' . $e->getMessage());
        }

        return back()->with('success', 'Barang berhasil dikembalikan ke stok.');
    }

    public function markDamaged(InventoryTransaction $transaction)
    {
        // Guard anti double-proses (lihat returnToStock).
        if ($transaction->returned_at) {
            return back()->with('error', 'Transaksi ini sudah diproses sebelumnya.');
        }
        if ($this->isResellerItemId($transaction->inventory_item_id)) {
            return back()->with('error', 'Transaksi barang milik reseller tidak diproses dari portal gudang.');
        }
        // Hanya transaksi yang sah (sudah disetujui & tidak ditolak). Laporan teknisi
        // yang masih pending diproses lewat menu Menunggu Persetujuan.
        if (!$transaction->countsForSnState()) {
            return back()->with('error', 'Transaksi ini belum disetujui atau sudah ditolak.');
        }

        try {
            DB::transaction(function () use ($transaction) {
                // Baca ULANG dengan kunci baris (SELECT ... FOR UPDATE). fresh() biasa tidak
                // mengunci & di REPEATABLE READ bisa membaca snapshot lama, jadi dua klik
                // bersamaan sama-sama lolos. Kunci ini membuat klik kedua menunggu lalu
                // melihat returned_at yang sudah diisi klik pertama.
                if (InventoryTransaction::whereKey($transaction->id)->lockForUpdate()->value('returned_at')) {
                    throw new \RuntimeException('Transaksi ini sudah diproses sebelumnya.');
                }
                InventoryTransaction::create([
                    'reference_number'  => InventoryTransaction::generateRef(),
                    'inventory_item_id' => $transaction->inventory_item_id,
                    'type'              => 'damaged',
                    'quantity'          => $transaction->quantity,
                    'stock_before'      => $transaction->stock_after,
                    'stock_after'       => $transaction->stock_after,
                    'unit_price'        => $transaction->unit_price,
                    'reason'            => 'Barang rusak',
                    'notes'             => 'Ref asal: ' . $transaction->reference_number,
                    'sn'                => $transaction->sn,
                    'created_by'        => auth()->id(),
                ]);
                $transaction->update(['returned_at' => now()]);
            });
        } catch (\Throwable $e) {
            return back()->with('error', 'Gagal: ' . $e->getMessage());
        }
        return back()->with('success', 'Barang ditandai rusak.');
    }

    public function markCheck(InventoryTransaction $transaction)
    {
        // Guard anti double-proses (lihat returnToStock).
        if ($transaction->returned_at) {
            return back()->with('error', 'Transaksi ini sudah diproses sebelumnya.');
        }
        if ($this->isResellerItemId($transaction->inventory_item_id)) {
            return back()->with('error', 'Transaksi barang milik reseller tidak diproses dari portal gudang.');
        }
        // Hanya transaksi yang sah (sudah disetujui & tidak ditolak). Laporan teknisi
        // yang masih pending diproses lewat menu Menunggu Persetujuan.
        if (!$transaction->countsForSnState()) {
            return back()->with('error', 'Transaksi ini belum disetujui atau sudah ditolak.');
        }

        try {
            DB::transaction(function () use ($transaction) {
                // Baca ULANG dengan kunci baris (SELECT ... FOR UPDATE). fresh() biasa tidak
                // mengunci & di REPEATABLE READ bisa membaca snapshot lama, jadi dua klik
                // bersamaan sama-sama lolos. Kunci ini membuat klik kedua menunggu lalu
                // melihat returned_at yang sudah diisi klik pertama.
                if (InventoryTransaction::whereKey($transaction->id)->lockForUpdate()->value('returned_at')) {
                    throw new \RuntimeException('Transaksi ini sudah diproses sebelumnya.');
                }
                InventoryTransaction::create([
                    'reference_number'  => InventoryTransaction::generateRef(),
                    'inventory_item_id' => $transaction->inventory_item_id,
                    'type'              => 'check',
                    'quantity'          => $transaction->quantity,
                    'stock_before'      => $transaction->stock_after,
                    'stock_after'       => $transaction->stock_after,
                    'unit_price'        => $transaction->unit_price,
                    'reason'            => 'Perlu pengecekan',
                    'notes'             => 'Ref asal: ' . $transaction->reference_number,
                    'sn'                => $transaction->sn,
                    'created_by'        => auth()->id(),
                ]);
                $transaction->update(['returned_at' => now()]);
            });
        } catch (\Throwable $e) {
            return back()->with('error', 'Gagal: ' . $e->getMessage());
        }
        return back()->with('success', 'Barang dimasukkan ke daftar pengecekan.');
    }

    public function categories(Request $request)
    {
        // Kategori & hitungan barang hanya milik gudang admin (reseller_id NULL).
        $q = InventoryCategory::whereNull('reseller_id')
            ->withCount(['items' => fn ($i) => $i->whereNull('reseller_id')]);

        if ($search = $request->input('q')) {
            $q->where(function ($w) use ($search) {
                $w->where('name', 'like', "%{$search}%")
                  ->orWhere('description', 'like', "%{$search}%");
            });
        }
        if ($status = $request->input('status')) {
            $q->where('is_active', $status === 'active');
        }

        $categories = $q->orderBy('name')->paginate(10)->withQueryString();
        return view('gudang.categories', compact('categories'));
    }

    public function storeCategory(Request $request)
    {
        $data = $request->validate([
            // Unik hanya di antara kategori gudang admin — nama yang dipakai reseller
            // tidak boleh memblokir admin. Koneksi eksplisit: model di-pin ke DB A.
            'name'        => ['required', 'string', 'max:100',
                \Illuminate\Validation\Rule::unique('mysql.inventory_categories', 'name')->whereNull('reseller_id')],
            'description' => 'nullable|string|max:500',
            'is_active'   => 'nullable|boolean',
        ]);
        $data['is_active'] = $request->boolean('is_active', true);
        InventoryCategory::create($data);

        return redirect()->route('gudang.categories')
            ->with('success', "Kategori '{$data['name']}' berhasil ditambahkan.");
    }

    public function updateCategory(Request $request, InventoryCategory $category)
    {
        abort_if($category->reseller_id, 404); // kategori gudang reseller bukan wewenang portal ini
        $data = $request->validate([
            'name'        => ['required', 'string', 'max:100',
                \Illuminate\Validation\Rule::unique('mysql.inventory_categories', 'name')->whereNull('reseller_id')->ignore($category->id)],
            'description' => 'nullable|string|max:500',
            'is_active'   => 'nullable|boolean',
        ]);
        $data['is_active'] = $request->boolean('is_active', true);
        $category->update($data);

        return redirect()->route('gudang.categories')
            ->with('success', "Kategori '{$category->name}' berhasil diperbarui.");
    }

    public function destroyCategory(InventoryCategory $category)
    {
        abort_if($category->reseller_id, 404);
        if ($category->items()->exists()) {
            return back()->with('error', "Kategori '{$category->name}' tidak bisa dihapus karena masih dipakai oleh barang.");
        }
        $category->delete();
        return redirect()->route('gudang.categories')->with('success', 'Kategori berhasil dihapus.');
    }

    public function itemDetail(InventoryItem $item, Request $request)
    {
        abort_if($item->reseller_id, 404); // barang gudang reseller bukan wewenang portal ini
        $item->load('category');
        $isOnt = strtoupper($item->category?->name ?? '') === 'ONT';

        // Compute SN ownership map from all transactions
        $allTrx = $item->transactions()
            ->with(['relatedCustomer', 'creator'])
            ->whereNotNull('sn')->where('sn', '!=', '')
            ->orderBy('created_at', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        $snState = [];
        foreach ($allTrx as $trx) {
            if (!$trx->countsForSnState()) continue; // abaikan pending/ditolak
            foreach (explode(',', $trx->sn) as $sn) {
                $sn = trim($sn);
                if ($sn === '') continue;
                if ($trx->type === 'in' || $trx->type === 'adjustment') {
                    $snState[$sn] = ['holder_type' => 'gudang', 'holder_name' => $item->location ?: '—', 'status' => 'in_stock', 'last_trx' => $trx];
                } elseif ($trx->type === 'out') {
                    if ($trx->related_type === User::class) {
                        $holder = User::find($trx->related_id);
                        $snState[$sn] = ['holder_type' => 'teknisi', 'holder_name' => $holder?->name ?? '—', 'status' => 'held_teknisi', 'last_trx' => $trx];
                    } elseif ($trx->related_type && str_contains($trx->related_type, 'Customer')) {
                        $snState[$sn] = ['holder_type' => 'customer', 'holder_name' => $trx->relatedCustomer?->name ?? '—', 'status' => 'at_customer', 'last_trx' => $trx];
                    } else {
                        $snState[$sn] = ['holder_type' => 'out', 'holder_name' => '—', 'status' => 'keluar', 'last_trx' => $trx];
                    }
                } elseif ($trx->type === 'damaged') {
                    $snState[$sn] = ['holder_type' => 'damaged', 'holder_name' => '—', 'status' => 'damaged', 'last_trx' => $trx];
                } elseif ($trx->type === 'check') {
                    $snState[$sn] = ['holder_type' => 'check', 'holder_name' => '—', 'status' => 'check', 'last_trx' => $trx];
                }
            }
        }

        // Filter + Paginate SN in-stock
        $snInStock = collect($snState)->filter(fn($s) => $s['status'] === 'in_stock');
        $snTotalRegistered = count($snState);
        $snTotalInStock    = $snInStock->count();

        if ($snSearch = $request->input('sn_q')) {
            $snInStock = $snInStock->filter(fn($s, $sn) => stripos($sn, $snSearch) !== false || stripos($s['holder_name'], $snSearch) !== false);
        }

        $snPerPage = 10;
        $snPage    = (int) $request->input('sn_page', 1);
        $snPaged   = new \Illuminate\Pagination\LengthAwarePaginator(
            $snInStock->slice(($snPage - 1) * $snPerPage, $snPerPage),
            $snInStock->count(),
            $snPerPage,
            $snPage,
            ['path' => $request->url(), 'pageName' => 'sn_page', 'query' => $request->except('sn_page')]
        );

        // Filter + Paginate transactions
        $trxQ = $item->transactions()->with('creator');

        if ($trxType = $request->input('trx_type')) {
            $trxQ->where('type', $trxType);
        }
        if ($trxSearch = $request->input('trx_q')) {
            $trxQ->where(function ($w) use ($trxSearch) {
                $w->where('reference_number', 'like', "%{$trxSearch}%")
                  ->orWhere('sn', 'like', "%{$trxSearch}%")
                  ->orWhere('reason', 'like', "%{$trxSearch}%")
                  ->orWhere('notes', 'like', "%{$trxSearch}%");
            });
        }
        if ($dateFrom = $request->input('trx_from')) {
            $trxQ->whereDate('created_at', '>=', $dateFrom);
        }
        if ($dateTo = $request->input('trx_to')) {
            $trxQ->whereDate('created_at', '<=', $dateTo);
        }

        $recentTrx = $trxQ->latest()->paginate(10, ['*'], 'trx_page')->withQueryString();

        return view('gudang.item-detail', compact('item', 'isOnt', 'snPaged', 'snTotalRegistered', 'snTotalInStock', 'recentTrx'));
    }

    public function holdingDetail(User $teknisi, InventoryItem $item, Request $request)
    {
        abort_unless($teknisi->isTeknisiRole(), 404);
        abort_if($item->reseller_id, 404); // konsisten dgn itemDetail
        $item->load('category');
        $isOnt = strtoupper($item->category?->name ?? '') === 'ONT';

        $holding = UserItemHolding::where('user_id', $teknisi->id)
            ->where('inventory_item_id', $item->id)
            ->first();

        // Find SNs currently held by this teknisi (latest trx state for each SN)
        $snsHeld = [];
        if ($isOnt) {
            $allTrx = $item->transactions()
                ->whereNotNull('sn')->where('sn', '!=', '')
                ->orderBy('created_at', 'asc')->orderBy('id', 'asc')
                ->get();

            // Transaksi penyerahan terakhir ke teknisi ini per SN (utk info tampilan).
            $lastOut = [];
            foreach ($allTrx as $trx) {
                if (!$trx->countsForSnState()) continue; // abaikan pending/ditolak
                if ($trx->type !== 'out' || $trx->related_type !== User::class || (int) $trx->related_id !== (int) $teknisi->id) continue;
                foreach (explode(',', (string) $trx->sn) as $sn) {
                    $sn = trim($sn);
                    if ($sn !== '') $lastOut[$sn] = $trx;
                }
            }
            // Daftar SN yang DIPEGANG dari sumber kebenaran tunggal (snStateMap) —
            // versi lama memutar ulang sendiri dan tak menangani tipe 'adjustment'.
            $snsHeld = collect($item->technicianHeldSns((int) $teknisi->id))
                ->map(fn ($sn) => ['sn' => $sn, 'trx' => $lastOut[$sn] ?? null])
                ->values();
        }

        // Paginasi koleksi SN (hasil komputasi) secara manual — default 10 per halaman.
        $snsHeld   = collect($snsHeld);
        $snPerPage = 10;
        $snPage    = max(1, (int) $request->input('sn_page', 1));
        $snsHeld   = new \Illuminate\Pagination\LengthAwarePaginator(
            $snsHeld->slice(($snPage - 1) * $snPerPage, $snPerPage)->values(),
            $snsHeld->count(),
            $snPerPage,
            $snPage,
            ['path' => $request->url(), 'pageName' => 'sn_page', 'query' => $request->except('sn_page')]
        );

        $history = InventoryTransaction::where('inventory_item_id', $item->id)
            ->where('related_type', User::class)
            ->where('related_id', $teknisi->id)
            ->latest()->paginate(10, ['*'], 'history_page')->withQueryString();

        return view('gudang.holding-detail', compact('teknisi', 'item', 'isOnt', 'holding', 'snsHeld', 'history'));
    }

    public function itemCreate()
    {
        $categories = InventoryCategory::active()->whereNull('reseller_id')->orderBy('name')->get();
        $units      = InventoryUnit::active()->orderBy('name')->pluck('name');
        $nextCode   = InventoryItem::generateCode();
        return view('gudang.item-form', [
            'item'       => new InventoryItem(['code' => $nextCode, 'stock_minimum' => 0, 'stock_current' => 0, 'is_active' => true]),
            'categories' => $categories,
            'units'      => $units,
            'mode'       => 'create',
        ]);
    }

    /** Export data barang (Excel) sesuai filter aktif. */
    public function itemsExport(Request $request)
    {
        $name = 'data-barang-' . now()->format('Ymd-His') . '.xlsx';
        return \Maatwebsite\Excel\Facades\Excel::download(
            new \App\Exports\InventoryItemExport(
                search: $request->input('q'),
                location: $request->input('location'),
            ),
            $name
        );
    }

    /** Download template Excel untuk import barang. */
    public function itemsTemplate()
    {
        return \Maatwebsite\Excel\Facades\Excel::download(
            new \App\Exports\InventoryItemTemplateExport(),
            'template-import-barang.xlsx'
        );
    }

    /** Import data barang dari file Excel. */
    public function itemsImport(Request $request)
    {
        $request->validate(['file' => 'required|file|mimes:xlsx,xls,csv|max:10240']);

        $importer = new \App\Imports\InventoryItemImport();
        \Maatwebsite\Excel\Facades\Excel::import($importer, $request->file('file'));

        $msg = "{$importer->created} barang berhasil ditambahkan.";
        if ($importer->categoriesCreated > 0) {
            $msg .= " {$importer->categoriesCreated} kategori baru dibuat otomatis.";
        }
        if ($importer->skipped > 0) {
            $msg .= " {$importer->skipped} dilewati: " . implode(' | ', array_slice($importer->errors, 0, 5));
        }
        return redirect()->route('gudang.items')
            ->with($importer->created > 0 ? 'success' : 'error', $msg);
    }

    public function itemStore(Request $request)
    {
        $data = $request->validate([
            'inventory_category_id' => 'nullable|exists:mysql.inventory_categories,id',
            'code'                  => 'required|string|max:50|unique:inventory_items,code',
            'name'                  => 'required|string|max:200',
            'description'           => 'nullable|string',
            'unit'                  => 'required|string|max:50',
            'cost_price'            => 'nullable|numeric|min:0',
            'sell_price'            => 'nullable|numeric|min:0',
            'stock_current'         => 'required|integer|min:0',
            'stock_minimum'         => 'required|integer|min:0',
            'location'              => 'nullable|string|max:100',
            'is_active'             => 'boolean',
            'sn'                    => 'nullable|string|max:2000',
        ]);
        $data['is_active'] = $request->boolean('is_active', true);
        // cost_price/sell_price boleh kosong di form (nullable) tapi kolomnya NOT NULL
        // dan unit_price transaksi awal diambil dari cost_price model (NULL sebelum
        // di-refresh) → 500 "Column cannot be null". Paksa 0 bila kosong.
        $data['cost_price'] = (float) ($data['cost_price'] ?? 0);
        $data['sell_price'] = (float) ($data['sell_price'] ?? 0);

        // Stok awal barang ONT wajib disertai SN sebanyak stoknya (lihat
        // InventoryController::store) — kalau tidak, barang lahir dengan stok tanpa SN.
        $snIn = !empty($data['sn']) ? array_values(array_filter(array_map('trim', explode(',', $data['sn'])))) : [];
        if (count($snIn) !== count(array_unique(array_map('strtoupper', $snIn)))) {
            return back()->withInput()->with('error', 'Ada SN duplikat pada input.');
        }
        $isOnt = strtoupper(InventoryCategory::find($data['inventory_category_id'] ?? 0)?->name ?? '') === 'ONT';
        if ($isOnt && ((int) $data['stock_current'] > 0 || $snIn) && count($snIn) !== (int) $data['stock_current']) {
            return back()->withInput()->with('error', 'Barang ONT: jumlah SN (' . count($snIn) . ') harus sama dengan stok awal (' . (int) $data['stock_current'] . ').');
        }

        DB::transaction(function () use ($data) {
            $item = InventoryItem::create($data);

            if ($item->stock_current > 0) {
                InventoryTransaction::create([
                    'reference_number'  => InventoryTransaction::generateRef(),
                    'inventory_item_id' => $item->id,
                    'type'              => 'in',
                    'quantity'          => $item->stock_current,
                    'stock_before'      => 0,
                    'stock_after'       => $item->stock_current,
                    'unit_price'        => $item->cost_price,
                    'reason'            => 'Stok awal',
                    'sn'                => $data['sn'] ?? null,
                    'created_by'        => auth()->id(),
                ]);
            }
        });

        return redirect()->route('gudang.items')
            ->with('success', "Barang '{$data['name']}' berhasil ditambahkan.");
    }

    // ── Stok Opname ───────────────────────────────────────────────────────────

    /** Form input opname (barang + stok sistem) + riwayat opname. */
    public function opname(Request $request)
    {
        // Hanya barang gudang admin — opname MENULIS stock_current, jangan sampai
        // menimpa stok milik gudang reseller.
        $q = InventoryItem::whereNull('reseller_id')->with('category:id,name')->where('is_active', true);

        if ($search = $request->input('q')) {
            $q->where(function ($w) use ($search) {
                $w->where('name', 'like', "%{$search}%")->orWhere('code', 'like', "%{$search}%");
            });
        }
        if ($loc = $request->input('location'))     $q->where('location', $loc);
        if ($cat = $request->input('category_id'))  $q->where('inventory_category_id', $cat);

        $items      = $q->orderBy('name')->get(['id', 'code', 'name', 'unit', 'location', 'stock_current', 'inventory_category_id']);
        $locations  = InventoryItem::whereNull('reseller_id')->whereNotNull('location')->where('location', '!=', '')->distinct()->orderBy('location')->pluck('location');
        $categories = InventoryCategory::whereNull('reseller_id')->orderBy('name')->get(['id', 'name']);
        $recent     = StockOpname::with('creator:id,name')->latest()->take(10)->get();

        return view('gudang.opname', compact('items', 'locations', 'categories', 'recent'));
    }

    /** Proses opname: catat sesi + item, sesuaikan stok yang selisih via transaksi 'adjustment'. */
    public function opnameStore(Request $request)
    {
        $data = $request->validate([
            'location'   => 'nullable|string|max:100',
            'note'       => 'nullable|string|max:500',
            'physical'   => 'required|array',
            'physical.*' => 'nullable|integer|min:0',
            'sn'         => 'nullable|array',           // sn[itemId] = "SN1,SN2" (khusus ONT)
            'sn.*'       => 'nullable|string|max:4000',
        ]);

        // Hanya baris yang stok fisiknya diisi yang ikut opname
        $physical = array_filter($data['physical'], fn($v) => $v !== null && $v !== '');
        if (empty($physical)) {
            return back()->with('error', 'Belum ada stok fisik yang diisi.')->withInput();
        }
        $snInput = $data['sn'] ?? [];

        $opname = null;
        DB::transaction(function () use ($physical, $snInput, $data, &$opname) {
            $opname = StockOpname::create([
                'code'       => StockOpname::generateCode(),
                'location'   => $data['location'] ?? null,
                'note'       => $data['note'] ?? null,
                'created_by' => auth()->id(),
            ]);

            $total = 0;
            $adjusted = 0;
            foreach ($physical as $itemId => $phys) {
                $item = InventoryItem::with('category:id,name')->lockForUpdate()->find($itemId);
                if (!$item) continue;
                if ($item->reseller_id) continue; // barang reseller: bukan wewenang portal gudang

                $before = (int) $item->stock_current;
                $isOnt  = strtoupper($item->category?->name ?? '') === 'ONT';

                if ($isOnt) {
                    // Rekonsiliasi berbasis SN: SN hilang → keluar, SN baru → masuk.
                    $present   = collect(explode(',', (string) ($snInput[$itemId] ?? '')))
                                    ->map(fn($s) => trim($s))->filter()->unique()->values();
                    $phys      = $present->count();
                    $systemSns = $this->computeInStockSns($item)->pluck('sn')->map(fn($s) => (string) $s);
                    $missing   = $systemSns->diff($present)->values();
                    $found     = $present->diff($systemSns)->values();

                    StockOpnameItem::create([
                        'stock_opname_id'   => $opname->id,
                        'inventory_item_id' => $item->id,
                        'system_stock'      => $before,
                        'physical_stock'    => $phys,
                        'physical_sn'       => $present->implode(','),
                        'difference'        => $phys - $before,
                    ]);
                    $total++;

                    $running = $before;
                    if ($missing->isNotEmpty()) {
                        $this->opnameTrx($item, 'out', $missing->count(), $running, $running - $missing->count(),
                            $missing->implode(','), 'Selisih opname (hilang) ' . $opname->code);
                        $running -= $missing->count();
                    }
                    if ($found->isNotEmpty()) {
                        $this->opnameTrx($item, 'in', $found->count(), $running, $running + $found->count(),
                            $found->implode(','), 'Selisih opname (ditemukan) ' . $opname->code);
                        $running += $found->count();
                    }
                    if ($phys !== $before || $missing->isNotEmpty() || $found->isNotEmpty()) {
                        $item->update(['stock_current' => $phys]);
                        if ($phys !== $before) $adjusted++;
                    }
                } else {
                    $phys = (int) $phys;
                    $diff = $phys - $before;

                    StockOpnameItem::create([
                        'stock_opname_id'   => $opname->id,
                        'inventory_item_id' => $item->id,
                        'system_stock'      => $before,
                        'physical_stock'    => $phys,
                        'difference'        => $diff,
                    ]);
                    $total++;

                    if ($diff !== 0) {
                        $item->update(['stock_current' => $phys]);
                        $this->opnameTrx($item, 'adjustment', $phys, $before, $phys, null, 'Stok Opname ' . $opname->code);
                        $adjusted++;
                    }
                }
            }

            $opname->update(['total_items' => $total, 'adjusted_items' => $adjusted]);
        });

        return redirect()->route('gudang.opname.show', $opname->id)
            ->with('success', "Opname {$opname->code} selesai — {$opname->adjusted_items} dari {$opname->total_items} barang disesuaikan.");
    }

    /** Buat transaksi inventory untuk penyesuaian opname. */
    private function opnameTrx(InventoryItem $item, string $type, int $qty, int $before, int $after, ?string $sn, string $reason): void
    {
        InventoryTransaction::create([
            'reference_number'  => InventoryTransaction::generateRef(),
            'inventory_item_id' => $item->id,
            'type'              => $type,
            'quantity'          => $qty,
            'stock_before'      => $before,
            'stock_after'       => $after,
            'unit_price'        => $item->cost_price,
            'reason'            => $reason,
            'sn'                => $sn,
            'created_by'        => auth()->id(),
        ]);
    }

    /** Detail hasil satu sesi opname. */
    public function opnameShow(StockOpname $opname)
    {
        $opname->load(['creator:id,name', 'items.item:id,code,name,unit,location']);
        return view('gudang.opname-show', compact('opname'));
    }

    /** Riwayat semua sesi opname (paginasi). */
    public function opnameHistory(Request $request)
    {
        $q = StockOpname::with('creator:id,name')->withCount('items');

        if ($search = $request->input('q')) {
            $q->where(function ($w) use ($search) {
                $w->where('code', 'like', "%{$search}%")->orWhere('location', 'like', "%{$search}%");
            });
        }

        $opnames = $q->latest()->paginate(10)->withQueryString();
        return view('gudang.opname-history', compact('opnames'));
    }

    public function itemEdit(InventoryItem $item)
    {
        abort_if($item->reseller_id, 404);
        $categories = InventoryCategory::active()->whereNull('reseller_id')->orderBy('name')->get();
        $units      = InventoryUnit::active()->orderBy('name')->pluck('name');
        return view('gudang.item-form', compact('item', 'categories', 'units'))
            ->with('mode', 'edit');
    }

    public function itemUpdate(Request $request, InventoryItem $item)
    {
        abort_if($item->reseller_id, 404);
        $data = $request->validate([
            'inventory_category_id' => 'nullable|exists:mysql.inventory_categories,id',
            'code'                  => 'required|string|max:50|unique:inventory_items,code,' . $item->id,
            'name'                  => 'required|string|max:200',
            'description'           => 'nullable|string',
            'unit'                  => 'required|string|max:50',
            'cost_price'            => 'nullable|numeric|min:0',
            'sell_price'            => 'nullable|numeric|min:0',
            'stock_minimum'         => 'required|integer|min:0',
            'location'              => 'nullable|string|max:100',
            'is_active'             => 'boolean',
        ]);
        $data['is_active'] = $request->boolean('is_active', true);
        $item->update($data);

        return redirect()->route('gudang.items')
            ->with('success', "Barang '{$item->name}' berhasil diperbarui.");
    }

    public function itemDestroy(InventoryItem $item)
    {
        abort_if($item->reseller_id, 404);
        $hasTx = $item->transactions()->exists();
        if ($hasTx) {
            return back()->with('error', "Barang '{$item->name}' tidak bisa dihapus karena sudah memiliki riwayat transaksi.");
        }
        $item->delete();
        return redirect()->route('gudang.items')->with('success', 'Barang berhasil dihapus.');
    }

    /** Hapus massal barang terpilih. Lewati yang sudah punya riwayat transaksi. */
    public function bulkItemDestroy(Request $request)
    {
        $ids = (array) $request->input('ids', []);
        // Barang gudang admin = whereNull('reseller_id'); jangan sentuh barang reseller.
        $items = InventoryItem::whereIn('id', $ids)->whereNull('reseller_id')->get();

        $deleted = 0; $skipped = 0;
        foreach ($items as $item) {
            if ($item->transactions()->exists()) { $skipped++; continue; }
            $item->delete();
            $deleted++;
        }

        $msg = "$deleted barang dihapus.";
        if ($skipped) $msg .= " $skipped barang dilewati karena sudah punya riwayat transaksi.";
        return redirect()->route('gudang.items')->with($skipped && !$deleted ? 'error' : 'success', $msg);
    }

    public function adjustStock(Request $request, InventoryItem $item)
    {
        $data = $request->validate([
            'type'       => 'required|in:in,out,adjustment',
            'quantity'   => 'required|integer|min:1',
            'unit_price' => 'nullable|numeric|min:0',
            'reason'     => 'nullable|string|max:200',
            'notes'      => 'nullable|string|max:500',
            // max:200 dulu hanya menampung ~11 SN → barang masuk ONT dalam jumlah
            // banyak gagal validasi. Disamakan dengan alur penyerahan (2000).
            'sn'         => 'nullable|string|max:2000',
        ]);

        // Barang reseller dikelola di portal reseller — jangan diubah dari portal gudang.
        if ($item->reseller_id) {
            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => 'Barang milik reseller tidak dapat diubah dari portal gudang.'])
                : back()->with('error', 'Barang milik reseller tidak dapat diubah dari portal gudang.');
        }

        // Validasi SN (aturan tunggal di InventoryItem::stockAdjustmentSnError —
        // sama persis dengan sisi admin): duplikat, SN aktif/ada di gudang, dan
        // konsistensi jumlah SN vs stok untuk barang ONT (in/out/adjustment).
        $snIn = !empty($data['sn']) ? array_values(array_filter(array_map('trim', explode(',', $data['sn'])))) : [];
        if ($err = $item->stockAdjustmentSnError($data['type'], (int) $data['quantity'], $snIn)) {
            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => $err])
                : back()->with('error', $err);
        }
        $snIn       = $item->canonicalSns($snIn); // simpan dgn casing yang sudah tercatat
        $data['sn'] = $snIn ? implode(',', $snIn) : null;

        try {
            DB::transaction(function () use ($data, $item) {
                $fresh = InventoryItem::lockForUpdate()->find($item->id);
                $before = $fresh->stock_current;
                $qty    = (int) $data['quantity'];

                $after = match ($data['type']) {
                    'in'         => $before + $qty,
                    'out'        => max(0, $before - $qty),
                    'adjustment' => $qty,
                };

                $fresh->update(['stock_current' => $after]);

                InventoryTransaction::create([
                    'reference_number'  => InventoryTransaction::generateRef(),
                    'inventory_item_id' => $fresh->id,
                    'type'              => $data['type'],
                    'quantity'          => $qty,
                    'stock_before'      => $before,
                    'stock_after'       => $after,
                    'unit_price'        => $data['unit_price'] ?? 0,
                    'reason'            => $data['reason'] ?? null,
                    'notes'             => $data['notes'] ?? null,
                    'sn'                => $data['sn'] ?? null,
                    'created_by'        => auth()->id(),
                ]);
            });
        } catch (\Throwable $e) {
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => $e->getMessage()]);
            }
            return back()->with('error', 'Gagal menyesuaikan stok: ' . $e->getMessage());
        }

        $msg = $data['type'] === 'in'
            ? "Stok '{$item->name}' bertambah {$data['quantity']}."
            : "Stok '{$item->name}' berkurang {$data['quantity']}.";

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'message' => $msg]);
        }
        return redirect()->route('gudang.items')->with('success', $msg);
    }

    public function requests(Request $request)
    {
        $status = $request->input('status') ?: 'pending';

        // ItemRequest di-pin ke DB A (mirror di DB B hanya untuk FK) —
        // query satu koneksi saja supaya daftar tidak dobel.
        $q = ItemRequest::with(['requester', 'items.item', 'approver'])
            ->where('status', $status)
            ->latest();

        $requests = $q->paginate(10)->withQueryString();
        return view('gudang.requests', compact('requests'));
    }

    public function showRequest(ItemRequest $itemRequest)
    {
        $itemRequest->load(['requester', 'approver', 'items.item.category']);
        return view('gudang.request-show', ['request' => $itemRequest]);
    }

    public function approveRequest(Request $request, ItemRequest $itemRequest)
    {
        abort_unless($itemRequest->status === 'pending', 422, 'Request sudah diproses.');

        $data = $request->validate([
            'approved'         => 'required|array|min:1',
            'approved.*'       => 'integer|min:0',
            'sns'              => 'nullable|array',
            'sns.*'            => 'nullable|string|max:2000',
            'notes'            => 'nullable|string|max:500',
        ]);

        $user = Auth::user();

        try {
            DB::transaction(function () use ($itemRequest, $data, $user) {
                // Kunci baris permintaan & cek ulang status. Cek di awal method ada di
                // luar transaksi — tanpa kunci ini dua klik "Setujui" (atau setujui
                // bersamaan dgn teknisi menekan Batal) menyerahkan barang dua kali:
                // stok gudang terpotong 2x & holding teknisi dobel.
                $lockedReq = ItemRequest::whereKey($itemRequest->id)->lockForUpdate()->first(['id', 'status']);
                if (!$lockedReq || $lockedReq->status !== 'pending') {
                    throw new \RuntimeException('Permintaan ini sudah diproses.');
                }
                $itemRequest->load('items.item.category', 'requester');

                foreach ($itemRequest->items as $line) {
                    $approvedQty = (int) ($data['approved'][$line->id] ?? 0);
                    if ($approvedQty < 1) continue;
                    if ($approvedQty > $line->qty_requested) {
                        throw new \RuntimeException("Qty approve melebihi permintaan untuk {$line->item->name}.");
                    }
                    // Kunci baris barang DULU, lalu cek stok dari data terkunci.
                    // Tanpa lock, dua approve bersamaan bisa lolos cek yg sama →
                    // stock_current minus (oversell).
                    $locked = InventoryItem::lockForUpdate()->find($line->inventory_item_id);
                    if (!$locked) {
                        throw new \RuntimeException("Barang untuk {$line->item->name} tidak ditemukan.");
                    }
                    if ($locked->reseller_id) {
                        throw new \RuntimeException("{$line->item->name} adalah barang milik reseller, tidak bisa diserahkan dari gudang.");
                    }
                    if ($approvedQty > $locked->stock_current) {
                        throw new \RuntimeException("Stok {$line->item->name} tidak cukup (tersedia {$locked->stock_current}).");
                    }

                    $isOnt = strtoupper($line->item->category?->name ?? '') === 'ONT';
                    $snRaw = $data['sns'][$line->id] ?? null;
                    $snList = $snRaw ? array_values(array_filter(array_map('trim', explode(',', $snRaw)))) : [];

                    // SN tidak boleh double — SN yang sama di-skip (hanya diproses sekali).
                    // Bandingkan case-insensitive agar "abc" & "ABC" dianggap sama.
                    $seen = [];
                    $snList = array_values(array_filter($snList, function ($sn) use (&$seen) {
                        $key = strtoupper($sn);
                        if (isset($seen[$key])) return false;
                        $seen[$key] = true;
                        return true;
                    }));

                    if ($isOnt) {
                        // Setelah SN duplikat di-skip, jumlah SN unik harus tepat sama
                        // dengan qty yang disetujui.
                        if (count($snList) !== $approvedQty) {
                            throw new \RuntimeException("SN untuk {$line->item->name} harus dipilih sebanyak {$approvedQty} unit tanpa duplikat (SN unik terpilih: " . count($snList) . ").");
                        }
                    }

                    // SN wajib benar-benar tersedia di gudang menurut peta state
                    // kanonik. Cegah menyerahkan SN yang sedang dipegang teknisi
                    // lain, sudah terpasang, atau yang pengembaliannya masih pending.
                    // Dicocokkan TANPA membedakan huruf besar/kecil (sama dgn dedup di
                    // atas), lalu disimpan persis seperti SN yang tercatat di gudang.
                    if ($snList) {
                        $canon = [];
                        foreach ($locked->gudangAvailableSns() as $avail) {
                            $canon[strtoupper($avail)] = $avail;
                        }
                        $invalid = [];
                        foreach ($snList as $i => $sn) {
                            $key = strtoupper($sn);
                            if (!isset($canon[$key])) { $invalid[] = $sn; continue; }
                            $snList[$i] = $canon[$key];
                        }
                        if ($invalid) {
                            throw new \RuntimeException("SN berikut tidak tersedia di gudang untuk {$line->item->name}: " . implode(', ', $invalid));
                        }
                    }

                    $line->update(['qty_approved' => $approvedQty]);

                    app(ItemFlowService::class)->handOverToTechnician(
                        $locked,
                        $itemRequest->requester,
                        $approvedQty,
                        $user,
                        "Approve request {$itemRequest->reference_number}",
                        $snList ? implode(',', $snList) : null
                    );
                }

                $itemRequest->update([
                    'status'      => 'approved',
                    'approver_id' => $user->id,
                    'approved_at' => now(),
                    'notes'       => $data['notes'] ?? $itemRequest->notes,
                ]);
            });
        } catch (\Throwable $e) {
            return back()->with('error', 'Gagal approve: ' . $e->getMessage());
        }

        try { app(ItemFlowService::class)->notifyRequestApproved($itemRequest->fresh(['items.item','requester','approver'])); } catch (\Throwable) {}

        // Notif in-app ke teknisi
        app(\App\Services\AppNotificationService::class)->notifyItemRequestApproved(
            $itemRequest->requester_id,
            $itemRequest->reference_number,
            route('teknisi.requests.index')
        );

        return redirect()->route('gudang.requests.index')
            ->with('success', 'Permintaan disetujui dan stok dipindahkan ke teknisi.');
    }

    public function rejectRequest(Request $request, ItemRequest $itemRequest)
    {
        abort_unless($itemRequest->status === 'pending', 422, 'Request sudah diproses.');

        $data = $request->validate([
            'rejected_reason' => 'required|string|max:500',
        ]);

        // Kunci & cek ulang di dalam transaksi (lihat approveRequest).
        $done = DB::transaction(function () use ($itemRequest, $data) {
            $lockedReq = ItemRequest::whereKey($itemRequest->id)->lockForUpdate()->first(['id', 'status']);
            if (!$lockedReq || $lockedReq->status !== 'pending') return false;
            $itemRequest->update([
                'status'          => 'rejected',
                'approver_id'     => Auth::id(),
                'rejected_at'     => now(),
                'rejected_reason' => $data['rejected_reason'],
            ]);
            return true;
        });
        if (!$done) {
            return redirect()->route('gudang.requests.index')->with('error', 'Permintaan ini sudah diproses.');
        }

        try { app(ItemFlowService::class)->notifyRequestRejected($itemRequest->fresh(['requester','approver'])); } catch (\Throwable) {}

        // Notif in-app ke teknisi
        app(\App\Services\AppNotificationService::class)->notifyItemRequestRejected(
            $itemRequest->requester_id,
            $itemRequest->reference_number,
            route('teknisi.requests.index'),
            $data['rejected_reason']
        );

        return redirect()->route('gudang.requests.index')
            ->with('success', 'Permintaan ditolak.');
    }

    public function availableSns(InventoryItem $item)
    {
        return response()->json($this->computeInStockSns($item));
    }

    /**
     * Daftar SN yang saat ini ada di stok gudang. Return: [['sn','gudang'], ...].
     *
     * Ketersediaan SN WAJIB diambil dari sumber kebenaran tunggal
     * InventoryItem::gudangAvailableSns() (replay deterministik created_at+id,
     * abaikan transaksi pending/ditolak). JANGAN hitung ulang di sini.
     *
     * Versi lama fungsi ini memakai ->latest() tanpa tiebreak `id` dan tidak
     * memeriksa approval, sehingga SN yang pengembaliannya dari teknisi masih
     * PENDING (atau sudah DITOLAK) ikut tampil "tersedia di gudang". Akibatnya SN
     * yang sama bisa diserahkan ke dua teknisi, dan stok opname menilainya hilang
     * lalu membuat transaksi `out` sehingga SN lenyap permanen dari gudang.
     */
    private function computeInStockSns(InventoryItem $item): \Illuminate\Support\Collection
    {
        $available = $item->gudangAvailableSns();
        if (empty($available)) return collect();

        // Label gudang tujuan per SN: dari notes "[Tujuan Gudang: X]" pada transaksi
        // masuk terakhir yang sah, fallback ke lokasi barang.
        $labels = [];
        $trxs = $item->transactions()
            ->whereNotNull('sn')->where('sn', '!=', '')
            ->orderBy('created_at', 'asc')->orderBy('id', 'asc')
            ->get();
        foreach ($trxs as $trx) {
            if (!$trx->countsForSnState()) continue;
            if (!in_array($trx->type, ['in', 'adjustment'], true)) continue;
            preg_match('/\[Tujuan Gudang:\s*([^\]]+)\]/i', (string) $trx->notes, $m);
            $gudang = trim($m[1] ?? '') ?: ($item->location ?: '-');
            foreach (explode(',', (string) $trx->sn) as $sn) {
                $sn = trim($sn);
                if ($sn !== '') $labels[$sn] = $gudang;
            }
        }

        return collect($available)->map(fn($sn) => [
            'sn'     => (string) $sn,
            'gudang' => $labels[$sn] ?? ($item->location ?: '-'),
        ])->values();
    }

    public function movements(Request $request)
    {
        $q = InventoryTransaction::with(['item:id,code,name', 'creator:id,name', 'relatedCustomer:id,name'])
            ->whereHas('item', fn ($i) => $i->whereNull('reseller_id'));

        if ($search = $request->input('q')) {
            $q->where(function ($w) use ($search) {
                $w->whereHas('item', fn($i) => $i->where('name','like',"%{$search}%")->orWhere('code','like',"%{$search}%"))
                  ->orWhere('sn', 'like', "%{$search}%")
                  ->orWhere('reference_number', 'like', "%{$search}%");
            });
        }
        if ($type = $request->input('type')) {
            $q->where('type', $type);
        }
        if ($from = $request->input('date_from')) {
            $q->whereDate('created_at', '>=', $from);
        }
        if ($to = $request->input('date_to')) {
            $q->whereDate('created_at', '<=', $to);
        }

        $movements = $q->latest()->paginate(10)->withQueryString();

        // Resolve User (teknisi) names for related_type=User
        $userIds = $movements->where('related_type', User::class)->pluck('related_id')->filter()->unique();
        $users   = $userIds->isEmpty() ? collect() : User::whereIn('id', $userIds)->get()->keyBy('id');

        // Resolve nama pelanggan lintas-DB (key: id transaksi → nama).
        // Inventory di-pin DB A, tapi daftar transaksi mencakup pelanggan A & B
        // sedangkan tabel customers terpisah per-perusahaan. Relasi relatedCustomer
        // (satu koneksi) tak bisa resolve keduanya → pakai company_id pembuat
        // transaksi utk pilih DB, dengan fallback ke DB satunya.
        $customerTx = $movements->where('related_type', Customer::class);
        $customerNames = collect();
        if ($customerTx->isNotEmpty()) {
            $custIds  = $customerTx->pluck('related_id')->filter()->unique()->values();
            $creators = User::whereIn('id', $customerTx->pluck('created_by')->filter()->unique())
                ->get(['id', 'company_id'])->keyBy('id');

            $mapByConn = [];
            foreach (['mysql', 'mysql_b'] as $conn) {
                try {
                    $mapByConn[$conn] = Customer::on($conn)->whereIn('id', $custIds)->pluck('name', 'id');
                } catch (\Throwable) {
                    $mapByConn[$conn] = collect();
                }
            }

            foreach ($customerTx as $t) {
                $company   = (int) optional($creators->get($t->created_by))->company_id;
                $primary   = $company === 2 ? 'mysql_b' : 'mysql';
                $secondary = $primary === 'mysql' ? 'mysql_b' : 'mysql';
                $name = $mapByConn[$primary][$t->related_id] ?? $mapByConn[$secondary][$t->related_id] ?? null;
                if ($name) {
                    $customerNames[$t->id] = $name;
                }
            }
        }

        // Resolve ItemRequest approvers when notes reference REQ-#
        $refs = $movements->map(fn($t) => preg_match('/REQ-[0-9\-]+/', (string) $t->notes, $m) ? $m[0] : null)->filter()->unique();
        $itemRequests = $refs->isEmpty() ? collect() : ItemRequest::with('approver:id,name')
            ->whereIn('reference_number', $refs)->get()->keyBy('reference_number');

        // Gudang default (lokasi terbanyak, biasanya 1) → fallback kolom Gudang, cegah "—".
        $defaultGudang = InventoryItem::whereNull('reseller_id')->whereNotNull('location')->where('location', '!=', '')
            ->groupBy('location')->orderByRaw('COUNT(*) DESC')->limit(1)
            ->pluck('location')->first() ?: 'Gudang Pusat';

        return view('gudang.movements', compact('movements', 'users', 'itemRequests', 'customerNames', 'defaultGudang'));
    }

    public function holdings(Request $request)
    {
        $search = $request->input('q');

        // Aggregate per teknisi: total qty + jumlah jenis barang.
        // user_item_holdings di-pin ke DB A (mirror di DB B hanya untuk FK) —
        // jangan tambahkan agregat DB B, totalnya jadi dobel.
        $baseQuery = User::roleInsensitive(User::TEKNISI_ROLE)
            ->select('users.id', 'users.name', 'users.phone', 'users.email')
            ->leftJoin('user_item_holdings', 'users.id', '=', 'user_item_holdings.user_id')
            // Join barang supaya holding barang gudang RESELLER tidak ikut dijumlahkan.
            ->leftJoin('inventory_items', 'inventory_items.id', '=', 'user_item_holdings.inventory_item_id')
            ->selectRaw('COALESCE(SUM(CASE WHEN inventory_items.reseller_id IS NULL THEN user_item_holdings.qty END), 0) as total_qty')
            ->selectRaw('COUNT(DISTINCT CASE WHEN user_item_holdings.qty > 0 AND inventory_items.reseller_id IS NULL THEN user_item_holdings.inventory_item_id END) as item_count')
            ->groupBy('users.id', 'users.name', 'users.phone', 'users.email');

        if ($search) {
            $baseQuery->where(function ($w) use ($search) {
                $w->where('users.name', 'like', "%{$search}%")
                  ->orWhere('users.phone', 'like', "%{$search}%");
            });
        }

        $teknisis = $baseQuery->orderBy('users.name')->paginate(10)->withQueryString();

        // Untuk modal "Tambah Stok ke Teknisi"
        $teknisiOptions = User::roleInsensitive(User::TEKNISI_ROLE)->orderBy('name')->get(['id', 'name']);
        $stockItems     = InventoryItem::whereNull('reseller_id')->with('category:id,name')
            ->where('stock_current', '>', 0)
            ->orderBy('name')->get(['id', 'code', 'name', 'unit', 'stock_current', 'inventory_category_id', 'location']);

        return view('gudang.holdings', compact('teknisis', 'teknisiOptions', 'stockItems'));
    }

    public function handOverToTeknisi(Request $request)
    {
        $data = $request->validate([
            'user_id'           => 'required|exists:users,id',
            'inventory_item_id' => 'required|exists:mysql.inventory_items,id',
            'qty'               => 'required|integer|min:1',
            'sn'                => 'nullable|string|max:2000',
            'notes'             => 'nullable|string|max:500',
        ]);

        $teknisi = User::findOrFail($data['user_id']);
        abort_unless($teknisi->isTeknisiRole(), 422, 'User yang dipilih bukan teknisi.');

        $item = InventoryItem::with('category')->findOrFail($data['inventory_item_id']);
        // Barang gudang reseller dikelola di portal reseller — jangan diserahkan
        // ke teknisi dari portal gudang admin (stok reseller akan terpotong).
        if ($item->reseller_id) {
            return back()->with('error', 'Barang milik reseller tidak dapat diserahkan dari portal gudang.');
        }
        $isOnt = strtoupper($item->category?->name ?? '') === 'ONT';
        $qty   = (int) $data['qty'];
        $snList = !empty($data['sn']) ? array_values(array_filter(array_map('trim', explode(',', $data['sn'])))) : [];

        if ($isOnt && count($snList) !== $qty) {
            return back()->with('error', 'Barang ONT: jumlah SN (' . count($snList) . ") harus sama dengan qty ({$qty}).");
        }
        if ($item->stock_current < $qty) {
            return back()->with('error', "Stok gudang tidak cukup. Tersedia: {$item->stock_current}.");
        }
        // Validasi SN: tak boleh duplikat & wajib benar-benar tersedia di gudang
        // (cegah serah SN yang sudah dipegang teknisi lain / tidak ada / belum
        // di-approve). Sama dengan InventoryController::technicianHandoverStore.
        if ($snList) {
            if (count($snList) !== count(array_unique($snList))) {
                return back()->with('error', 'Ada SN duplikat pada input.');
            }
            $invalid = array_values(array_diff($snList, $item->gudangAvailableSns()));
            if ($invalid) {
                return back()->with('error', 'SN berikut tidak tersedia di gudang: ' . implode(', ', $invalid));
            }
        }

        try {
            app(ItemFlowService::class)->handOverToTechnician(
                $item, $teknisi, $qty, Auth::user(), $data['notes'] ?? null, $snList ? implode(',', $snList) : null
            );
        } catch (\Throwable $e) {
            return back()->with('error', 'Gagal: ' . $e->getMessage());
        }

        return back()->with('success', "Berhasil menyerahkan {$qty}× {$item->name} ke {$teknisi->name}.");
    }

    public function teknisiItems(User $teknisi)
    {
        abort_unless($teknisi->isTeknisiRole(), 404);

        // UserItemHolding di-pin ke DB A (mirror di DB B hanya untuk FK) —
        // query satu koneksi saja supaya holding tidak dobel.
        $base = \App\Models\UserItemHolding::with(['item.category:id,name'])
            ->where('user_id', $teknisi->id)
            ->whereHas('item', fn ($i) => $i->whereNull('reseller_id'))
            ->where('qty', '>', 0);

        // Total ringkasan dihitung dari seluruh data (bukan hanya halaman aktif).
        $totalQty   = (clone $base)->sum('qty');
        $totalJenis = (clone $base)->count();

        $holdings = $base->orderByDesc('created_at')->paginate(10)->withQueryString();

        return view('gudang.teknisi-items', compact('teknisi', 'holdings', 'totalQty', 'totalJenis'));
    }

    // ── Dismantle ─────────────────────────────────────────────────────────────

    public function dismantle(Request $request)
    {
        $q = CustomerDismantle::with(['customer', 'tickets'])
            ->join('customers', 'customers.id', '=', 'customer_dismantles.customer_id')
            ->select('customer_dismantles.*', 'customers.name as customer_name');

        if ($status = $request->equipment_status) {
            $q->where('customer_dismantles.equipment_status', $status);
        } else {
            $q->whereIn('customer_dismantles.equipment_status', ['in_progress']);
        }

        if ($search = $request->search) {
            $q->where('customers.name', 'like', "%$search%");
        }

        $dismantles = $q->orderBy('customer_dismantles.requested_at', 'desc')
                        ->paginate(10)->withQueryString();

        $counts = [
            'in_progress'    => CustomerDismantle::where('equipment_status', 'in_progress')->count(),
            'taken'          => CustomerDismantle::where('equipment_status', 'taken')->count(),
            'pending_return' => DismantleTicket::where('status', 'pending_return')->count(),
        ];

        // Tickets waiting for gudang to accept equipment return
        $pendingReturnTickets = DismantleTicket::with(['dismantle.customer', 'technician'])
            ->where('status', 'pending_return')
            ->orderBy('pickup_at')
            ->get();

        return view('gudang.dismantle', compact('dismantles', 'counts', 'pendingReturnTickets'));
    }

    public function resolveDismantleAction(Request $request, DismantleTicket $ticket)
    {
        abort_unless($ticket->status === 'pending_return', 422, 'Tiket tidak dalam status pengembalian.');

        $data = $request->validate([
            'resolution'       => 'required|in:approved,rejected',
            'resolution_notes' => 'nullable|string|max:500',
        ]);

        $ticket->update([
            'action_resolution'       => $data['resolution'],
            'action_resolved_by'      => auth()->id(),
            'action_resolved_at'      => now(),
            'action_resolution_notes' => $data['resolution_notes'] ?? null,
        ]);

        if ($data['resolution'] === 'approved') {
            $ticket->update(['status' => 'done', 'completed_at' => now()]);

            // Award dismantle points
            $pts     = (int) setting('point_dismantle', 2);
            $techIds = $ticket->technician_ids ?? ($ticket->technician_id ? [$ticket->technician_id] : []);
            foreach ($techIds as $tid) {
                $tech = \App\Models\User::find($tid);
                if ($tech && $pts > 0) {
                    PointLog::award($tech, $ticket, 'dismantle', $pts, "Tiket dismantle #{$ticket->ticket_number}");
                }
            }

            $allDone = DismantleTicket::where('customer_dismantle_id', $ticket->customer_dismantle_id)
                ->where('id', '!=', $ticket->id)
                ->whereNotIn('status', ['done', 'cancelled'])
                ->doesntExist();

            if ($allDone) {
                $ticket->dismantle->update(['equipment_status' => 'taken', 'taken_at' => now()]);
            }

            return back()->with('success', 'Pengembalian alat diterima — tiket selesai.');
        }

        $ticket->update(['status' => 'taking']);
        return back()->with('success', 'Pengembalian ditolak. Teknisi perlu memilih tindakan ulang.');
    }

    // ── Laporan Barang ────────────────────────────────────────────────────────

    public function reportIn(Request $request)
    {
        return $this->trxReport($request, [
            'type' => 'in',  'mode' => 'in',
            'title' => 'Laporan Barang Masuk', 'icon' => 'fa-circle-down',
            'contextLabel' => 'Sumber / Alasan',
        ]);
    }

    public function reportOut(Request $request)
    {
        return $this->trxReport($request, [
            'type' => 'out', 'mode' => 'out',
            'title' => 'Laporan Barang Keluar', 'icon' => 'fa-circle-up',
            'contextLabel' => 'Tujuan',
        ]);
    }

    public function reportDamaged(Request $request)
    {
        return $this->trxReport($request, [
            'type' => 'damaged', 'mode' => 'damaged',
            'title' => 'Laporan Barang Rusak', 'icon' => 'fa-triangle-exclamation',
            'contextLabel' => 'Keterangan', 'activeOnly' => true,
        ]);
    }

    public function reportCheck(Request $request)
    {
        return $this->trxReport($request, [
            'type' => 'check', 'mode' => 'check',
            'title' => 'Laporan Barang Perlu Dicek', 'icon' => 'fa-magnifying-glass',
            'contextLabel' => 'Keterangan', 'activeOnly' => true,
        ]);
    }

    public function reportCustomer(Request $request)
    {
        return $this->trxReport($request, [
            'type' => 'out', 'mode' => 'customer',
            'title' => 'Laporan Barang di Pelanggan', 'icon' => 'fa-users',
            'contextLabel' => 'Pelanggan', 'customerOnly' => true,
        ]);
    }

    /**
     * Laporan Nilai Aset Barang (gudang): total stok & nilai nominal (modal & jual)
     * dari stok saat ini. Reuse filter & export admin (InventoryController) supaya konsisten.
     * Bisa difilter (search/kategori/status/stok) & export Excel/PDF via ?format=.
     */
    public function reportAsset(Request $request)
    {
        $filters = $request->only(['search', 'category', 'status', 'stock']);
        $base    = InventoryController::assetReportQuery($filters);

        // Export Excel / PDF (reuse Export class & view PDF admin)
        if ($request->filled('format')) {
            $stamp = now()->format('Ymd-His');
            if ($request->input('format') === 'excel') {
                return \Maatwebsite\Excel\Facades\Excel::download(
                    new \App\Exports\InventoryAssetReportExport($filters),
                    "laporan-aset-barang-{$stamp}.xlsx"
                );
            }
            $items       = (clone $base)->orderBy('name')->get();
            $totalTypes  = $items->count();
            $totalStock  = (int) $items->sum('stock_current');
            $totalCost   = (float) $items->sum(fn($it) => $it->stock_current * $it->cost_price);
            $totalSell   = (float) $items->sum(fn($it) => $it->stock_current * $it->sell_price);
            $perCategory = (clone $base)
                ->selectRaw('inventory_category_id, COUNT(*) as types, SUM(stock_current) as stock, '
                    . 'SUM(stock_current * cost_price) as cost_value, SUM(stock_current * sell_price) as sell_value')
                ->groupBy('inventory_category_id')->get();
            $catNames    = InventoryCategory::pluck('name', 'id');
            $filterLabel = InventoryController::assetReportFilterLabel($filters);

            $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('inventory.report-pdf', compact(
                'items', 'perCategory', 'catNames', 'totalTypes', 'totalStock', 'totalCost', 'totalSell', 'filterLabel'
            ))->setPaper('a4', 'portrait');

            return $pdf->download("laporan-aset-barang-{$stamp}.pdf");
        }

        // Halaman
        $totalTypes  = (clone $base)->count();
        $totalStock  = (int) (clone $base)->sum('stock_current');
        $totalCost   = (float) (clone $base)->sum(DB::raw('stock_current * cost_price'));
        $totalSell   = (float) (clone $base)->sum(DB::raw('stock_current * sell_price'));
        $perCategory = (clone $base)
            ->selectRaw('inventory_category_id, COUNT(*) as types, SUM(stock_current) as stock, '
                . 'SUM(stock_current * cost_price) as cost_value, SUM(stock_current * sell_price) as sell_value')
            ->groupBy('inventory_category_id')->get();
        $catNames    = InventoryCategory::pluck('name', 'id');

        $perPage    = in_array((int) $request->per_page, [20, 50, 100, 250, 500], true) ? (int) $request->per_page : 50;
        $items      = (clone $base)->orderBy('name')->paginate($perPage)->withQueryString();
        $categories = InventoryCategory::active()->whereNull('reseller_id')->orderBy('name')->get();

        return view('gudang.reports.asset', compact(
            'items', 'categories', 'perCategory', 'catNames',
            'totalTypes', 'totalStock', 'totalCost', 'totalSell'
        ));
    }

    /**
     * Laporan transaksi generik (read-only) untuk barang masuk/keluar/rusak/dicek/pelanggan.
     * Filter: pencarian barang/SN/ref + rentang tanggal. Menampilkan total entri & total qty.
     */
    private function trxReport(Request $request, array $cfg)
    {
        // InventoryTransaction di-pin ke DB A (canonical) — query satu koneksi saja.
        $q = InventoryTransaction::with([
                'item:id,code,name,inventory_category_id', 'item.category:id,name',
                'relatedCustomer:id,name', 'creator:id,name',
            ])
            ->where('type', $cfg['type'])
            ->whereHas('item', fn ($i) => $i->whereNull('reseller_id'))
            ->whereNotNull('approved_at')
            ->whereNull('rejected_at');

        if (!empty($cfg['activeOnly']))   $q->whereNull('returned_at');
        if (!empty($cfg['customerOnly'])) $q->where('related_type', Customer::class);

        if ($search = $request->input('q')) {
            $q->where(function ($w) use ($search) {
                $w->whereHas('item', fn($i) => $i->where('name', 'like', "%{$search}%")->orWhere('code', 'like', "%{$search}%"))
                  ->orWhere('sn', 'like', "%{$search}%")
                  ->orWhere('reference_number', 'like', "%{$search}%");
            });
        }
        if ($from = $request->input('date_from')) $q->whereDate('created_at', '>=', $from);
        if ($to   = $request->input('date_to'))   $q->whereDate('created_at', '<=', $to);

        $totalQty     = (clone $q)->sum('quantity');
        $transactions = $q->latest()->paginate(10)->withQueryString();

        // Resolve nama teknisi untuk related_type=User (dipakai kolom "Tujuan" pada barang keluar)
        $userIds = $transactions->where('related_type', User::class)->pluck('related_id')->filter()->unique();
        $users   = $userIds->isEmpty() ? collect() : User::whereIn('id', $userIds)->get(['id', 'name'])->keyBy('id');

        return view('gudang.reports.transactions', [
            'transactions' => $transactions,
            'users'        => $users,
            'totalQty'     => (int) $totalQty,
            'title'        => $cfg['title'],
            'icon'         => $cfg['icon'],
            'mode'         => $cfg['mode'],
            'contextLabel' => $cfg['contextLabel'],
        ]);
    }

    public function reportTeknisi(Request $request)
    {
        // user_item_holdings di-pin ke DB A — jangan agregat DB B (dobel).
        $q = UserItemHolding::with([
                'user:id,name,phone',
                'item:id,code,name,inventory_category_id', 'item.category:id,name',
            ])
            ->whereHas('item', fn ($i) => $i->whereNull('reseller_id'))
            ->where('qty', '>', 0);

        if ($teknisiId = $request->input('user_id')) $q->where('user_id', $teknisiId);
        if ($search = $request->input('q')) {
            $q->whereHas('item', fn($i) => $i->where('name', 'like', "%{$search}%")->orWhere('code', 'like', "%{$search}%"));
        }

        $totalQty = (clone $q)->sum('qty');
        $holdings = $q->join('users', 'users.id', '=', 'user_item_holdings.user_id')
            ->orderBy('users.name')
            ->select('user_item_holdings.*')
            ->paginate(10)->withQueryString();

        $teknisiOptions = User::roleInsensitive(User::TEKNISI_ROLE)->orderBy('name')->get(['id', 'name']);

        return view('gudang.reports.teknisi', compact('holdings', 'totalQty', 'teknisiOptions'));
    }

    /**
     * Rekap total pergerakan barang (semua barang) untuk satu periode.
     * Filter periode: per tanggal / bulan / tahun / rentang tanggal.
     */
    public function reportSummary(Request $request)
    {
        [$from, $to, $periodLabel] = $this->resolvePeriod($request);

        $base = fn() => InventoryTransaction::query()
            ->whereHas('item', fn ($i) => $i->whereNull('reseller_id'))
            ->whereNotNull('approved_at')->whereNull('rejected_at')
            ->when($from, fn($q) => $q->whereDate('created_at', '>=', $from))
            ->when($to,   fn($q) => $q->whereDate('created_at', '<=', $to));

        // Total qty per jenis transaksi pada periode
        $sumByType = $base()->selectRaw('type, SUM(quantity) as qty')->groupBy('type')->pluck('qty', 'type');
        $stats = [
            'in'      => (int) ($sumByType['in'] ?? 0),
            'out'     => (int) ($sumByType['out'] ?? 0),
            'damaged' => (int) ($sumByType['damaged'] ?? 0),
            'check'   => (int) ($sumByType['check'] ?? 0),
        ];
        $outCustomer = (int) $base()->where('type', 'out')->where('related_type', Customer::class)->sum('quantity');
        $outTeknisi  = (int) $base()->where('type', 'out')->where('related_type', User::class)->sum('quantity');

        // Rincian per barang — hanya barang yang ada pergerakan pada periode
        $agg = InventoryTransaction::query()
            ->whereHas('item', fn ($i) => $i->whereNull('reseller_id'))
            ->whereNotNull('approved_at')->whereNull('rejected_at')
            ->when($from, fn($q) => $q->whereDate('created_at', '>=', $from))
            ->when($to,   fn($q) => $q->whereDate('created_at', '<=', $to))
            ->groupBy('inventory_item_id')
            ->selectRaw('inventory_item_id,
                SUM(CASE WHEN type = "in"      THEN quantity ELSE 0 END) as masuk,
                SUM(CASE WHEN type = "out"     THEN quantity ELSE 0 END) as keluar,
                SUM(CASE WHEN type = "damaged" THEN quantity ELSE 0 END) as rusak,
                SUM(CASE WHEN type = "check"   THEN quantity ELSE 0 END) as dicek');

        $itemsQ = InventoryItem::query()
            ->whereNull('inventory_items.reseller_id')
            ->joinSub($agg, 't', 't.inventory_item_id', '=', 'inventory_items.id')
            ->with('category:id,name')
            ->select('inventory_items.*', 't.masuk', 't.keluar', 't.rusak', 't.dicek');

        if ($search = $request->input('q')) {
            $itemsQ->where(function ($w) use ($search) {
                $w->where('inventory_items.name', 'like', "%{$search}%")
                  ->orWhere('inventory_items.code', 'like', "%{$search}%");
            });
        }

        $items = $itemsQ->orderByDesc('t.masuk')->orderBy('inventory_items.name')
            ->paginate(10)->withQueryString();

        $years = range((int) date('Y'), (int) date('Y') - 5);

        return view('gudang.reports.summary', [
            'stats'       => $stats,
            'outCustomer' => $outCustomer,
            'outTeknisi'  => $outTeknisi,
            'items'       => $items,
            'periodLabel' => $periodLabel,
            'mode'        => $request->input('period', 'month'),
            'years'       => $years,
        ]);
    }

    /**
     * Terjemahkan input filter periode → [from, to, label].
     * Mode: date | month | year | range (default: bulan berjalan).
     */
    private function resolvePeriod(Request $request): array
    {
        $months = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
                   'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
        $mode = $request->input('period', 'month');
        $now  = now();

        if ($mode === 'date') {
            $d = $request->input('date') ?: $now->toDateString();
            $c = \Illuminate\Support\Carbon::parse($d);
            return [$d, $d, 'Tanggal ' . $c->format('d') . ' ' . $months[(int) $c->month] . ' ' . $c->format('Y')];
        }

        if ($mode === 'year') {
            $y = (int) ($request->input('year') ?: $now->year);
            return ["{$y}-01-01", "{$y}-12-31", "Tahun {$y}"];
        }

        if ($mode === 'range') {
            $f = $request->input('date_from');
            $t = $request->input('date_to');
            if (!$f && !$t) {
                $f = $now->copy()->startOfMonth()->toDateString();
                $t = $now->toDateString();
            }
            $fmt   = fn($v) => $v ? \Illuminate\Support\Carbon::parse($v)->format('d/m/Y') : '…';
            $label = 'Rentang ' . $fmt($f) . ' – ' . $fmt($t);
            return [$f ?: null, $t ?: null, $label];
        }

        // month (default)
        $y = (int) ($request->input('year') ?: $now->year);
        $m = max(1, min(12, (int) ($request->input('month') ?: $now->month)));
        $start = \Illuminate\Support\Carbon::create($y, $m, 1)->startOfMonth();
        $end   = $start->copy()->endOfMonth();
        return [$start->toDateString(), $end->toDateString(), $months[$m] . ' ' . $y];
    }
}
