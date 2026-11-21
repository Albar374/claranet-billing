<?php
namespace App\Http\Controllers;

use App\Models\InventoryCategory;
use App\Models\InventoryItem;
use App\Models\InventoryTransaction;
use App\Models\InventoryUnit;
use App\Models\Customer;
use App\Exports\InventoryAssetReportExport;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;

class InventoryController extends Controller
{
    public function index(Request $request)
    {
        // Hanya barang ADMIN (reseller_id NULL). Tanpa scope ini, barang milik
        // reseller ikut tampil padahal bulkDestroy hanya menghapus barang admin →
        // seleksi barang reseller "tidak bisa dihapus". Lihat memori inventory reseller scope.
        // Kolom di-qualify dgn nama tabel karena sort "category" menambah join ke
        // inventory_categories yang JUGA punya kolom reseller_id & name (cegah ambigu).
        $query = InventoryItem::whereNull('inventory_items.reseller_id')->with('category');

        if ($request->filled('search')) {
            $s = $request->search;
            $query->where(function ($q) use ($s) {
                $q->where('inventory_items.name', 'like', "%$s%")
                  ->orWhere('inventory_items.code', 'like', "%$s%");
            });
        }
        if ($request->filled('category')) {
            $query->where('inventory_category_id', $request->category);
        }
        if ($request->filter === 'low_stock') {
            $query->lowStock();
        }

        // Sorting via klik header kolom. Kolom di-whitelist supaya aman (cegah SQL injection).
        $sortable = [
            'code'     => 'inventory_items.code',
            'name'     => 'inventory_items.name',
            'category' => 'inventory_categories.name',
            'unit'     => 'inventory_items.unit',
            'stock'    => 'inventory_items.stock_current',
            'price'    => 'inventory_items.sell_price',
            'status'   => 'inventory_items.is_active',
        ];
        $sort = $request->input('sort');
        $dir  = strtolower($request->input('dir')) === 'desc' ? 'desc' : 'asc';
        if (isset($sortable[$sort])) {
            if ($sort === 'category') {
                // Sort by nama kategori butuh join; qualify kolom agar tak ambigu.
                $query->leftJoin('inventory_categories', 'inventory_categories.id', '=', 'inventory_items.inventory_category_id')
                      ->select('inventory_items.*');
            }
            $query->orderBy($sortable[$sort], $dir);
        } else {
            // Default: terbaru dulu.
            $query->latest();
        }

        // Jumlah data per halaman (bisa dipilih user, maksimal 500).
        $perPage    = in_array((int) $request->per_page, [20, 50, 100, 250, 500], true) ? (int) $request->per_page : 20;
        $items      = $query->paginate($perPage)->withQueryString();
        $categories = InventoryCategory::active()->whereNull('reseller_id')->orderBy('name')->get();
        $allItems   = InventoryItem::whereNull('reseller_id')->with('category:id,name')->where('is_active', true)->orderBy('name')->get(['id', 'inventory_category_id', 'code', 'name', 'stock_current', 'unit']);
        return view('inventory.index', compact('items', 'categories', 'allItems'));
    }

    /**
     * Permintaan Teknisi (ItemRequest) — daftar untuk admin: search + filter status + pagination.
     * Admin bisa menghapus permintaan (single & bulk). ItemRequest di-pin ke DB A.
     */
    public function technicianRequests(Request $request)
    {
        $q = \App\Models\ItemRequest::with(['requester', 'items.item', 'approver'])->latest();

        if ($s = trim((string) $request->search)) {
            $q->where(function ($w) use ($s) {
                $w->where('reference_number', 'like', "%{$s}%")
                  ->orWhereHas('requester', fn ($r) => $r->where('name', 'like', "%{$s}%"));
            });
        }
        if (in_array($request->status, ['pending', 'approved', 'rejected', 'delivered'], true)) {
            $q->where('status', $request->status);
        }

        $perPage  = in_array((int) $request->per_page, [10, 25, 50, 100], true) ? (int) $request->per_page : 15;
        $requests = $q->paginate($perPage)->withQueryString();

        return view('inventory.teknisi-requests', compact('requests'));
    }

    /** Hapus satu permintaan teknisi (cascade item via FK + mirror hapus ke DB B via observer). */
    public function technicianRequestDestroy(\App\Models\ItemRequest $itemRequest)
    {
        $ref = $itemRequest->reference_number;
        $itemRequest->delete();
        return back()->with('success', "Permintaan {$ref} berhasil dihapus.");
    }

    /** Hapus massal permintaan teknisi terpilih. */
    public function technicianRequestsBulkDestroy(Request $request)
    {
        $ids = array_values(array_filter(array_map('intval', (array) $request->input('ids', []))));
        if (!$ids) {
            return back()->with('error', 'Tidak ada permintaan yang dipilih.');
        }
        // Loop per-record (bukan mass delete) supaya observer mirror ke DB B ikut jalan.
        $count = 0;
        foreach (\App\Models\ItemRequest::whereIn('id', $ids)->get() as $req) {
            $req->delete();
            $count++;
        }
        return back()->with('success', "{$count} permintaan teknisi berhasil dihapus.");
    }

    /**
     * Stok Teknisi (UserItemHolding) — daftar barang yang dipegang tiap teknisi:
     * search (nama teknisi / barang / kode) + pagination.
     */
    public function technicianStock(Request $request)
    {
        $q = \App\Models\UserItemHolding::with(['item.category:id,name', 'user:id,name,phone'])
            ->where('qty', '>', 0);

        if ($s = trim((string) $request->search)) {
            $q->where(function ($w) use ($s) {
                $w->whereHas('user', fn ($u) => $u->where('name', 'like', "%{$s}%"))
                  ->orWhereHas('item', fn ($i) => $i->where('name', 'like', "%{$s}%")->orWhere('code', 'like', "%{$s}%"));
            });
        }

        $perPage  = in_array((int) $request->per_page, [10, 25, 50, 100], true) ? (int) $request->per_page : 15;
        $holdings = $q->orderByDesc('updated_at')->paginate($perPage)->withQueryString();

        return view('inventory.teknisi-stock', compact('holdings'));
    }

    /**
     * Penyerahan barang gudang ke teknisi (serah terima) — form + riwayat.
     * Riwayat = transaksi 'out' ke User (teknisi) dengan reason "Diserahkan ke teknisi".
     */
    public function technicianHandover(Request $request)
    {
        $teknisiOptions = \App\Models\User::roleInsensitive(\App\Models\User::TEKNISI_ROLE)->orderBy('name')->get(['id', 'name']);
        $stockItems = InventoryItem::with('category:id,name')
            ->where('is_active', true)->whereNull('reseller_id')->where('stock_current', '>', 0)
            ->orderBy('name')->get(['id', 'code', 'name', 'unit', 'stock_current', 'inventory_category_id', 'location']);

        // Riwayat penyerahan
        $hq = InventoryTransaction::with(['item:id,code,name', 'creator:id,name'])
            ->where('type', 'out')
            ->where('related_type', \App\Models\User::class)
            ->where('reason', 'Diserahkan ke teknisi')
            ->latest();

        if ($s = trim((string) $request->search)) {
            $teknisiIds = \App\Models\User::where('name', 'like', "%{$s}%")->pluck('id')->all();
            $hq->where(function ($w) use ($s, $teknisiIds) {
                $w->whereHas('item', fn ($i) => $i->where('name', 'like', "%{$s}%")->orWhere('code', 'like', "%{$s}%"))
                  ->orWhere('sn', 'like', "%{$s}%")
                  ->orWhereIn('related_id', $teknisiIds ?: [0]);
            });
        }

        $perPage   = in_array((int) $request->per_page, [10, 25, 50, 100], true) ? (int) $request->per_page : 15;
        $handovers = $hq->paginate($perPage)->withQueryString();
        // Nama teknisi penerima (related_id → User) — dipetakan manual (tak ada relasi User di trx).
        $teknisiNames = \App\Models\User::whereIn('id', $handovers->pluck('related_id')->filter()->unique())
            ->pluck('name', 'id');

        return view('inventory.teknisi-handover', compact('teknisiOptions', 'stockItems', 'handovers', 'teknisiNames'));
    }

    /** Proses penyerahan barang ke teknisi (potong stok gudang → holding teknisi). */
    public function technicianHandoverStore(Request $request)
    {
        $data = $request->validate([
            'user_id'           => 'required|exists:users,id',
            'inventory_item_id' => 'required|exists:mysql.inventory_items,id',
            'qty'               => 'required|integer|min:1',
            'sn'                => 'nullable|string|max:2000',
            'notes'             => 'nullable|string|max:500',
        ]);

        $teknisi = \App\Models\User::findOrFail($data['user_id']);
        abort_unless($teknisi->isTeknisiRole(), 422, 'User yang dipilih bukan teknisi.');

        $item   = InventoryItem::with('category')->findOrFail($data['inventory_item_id']);
        $isOnt  = strtoupper($item->category?->name ?? '') === 'ONT';
        $qty    = (int) $data['qty'];
        $snList = !empty($data['sn']) ? array_values(array_filter(array_map('trim', explode(',', $data['sn'])))) : [];

        if ($isOnt && count($snList) !== $qty) {
            return back()->with('error', 'Barang ONT: jumlah SN (' . count($snList) . ") harus sama dengan qty ({$qty}).");
        }
        if ($item->stock_current < $qty) {
            return back()->with('error', "Stok gudang tidak cukup. Tersedia: {$item->stock_current}.");
        }
        // Validasi SN: tak boleh duplikat & wajib benar-benar tersedia di gudang
        // (cegah serah SN yang sudah dipegang teknisi lain / tidak ada / belum di-approve).
        if ($snList) {
            if (count($snList) !== count(array_unique($snList))) {
                return back()->with('error', 'Ada SN duplikat pada input.');
            }
            $available = $item->gudangAvailableSns();
            $invalid   = array_values(array_diff($snList, $available));
            if ($invalid) {
                return back()->with('error', 'SN berikut tidak tersedia di gudang: ' . implode(', ', $invalid));
            }
        }

        try {
            app(\App\Services\ItemFlowService::class)->handOverToTechnician(
                $item, $teknisi, $qty, auth()->user(), $data['notes'] ?? null, $snList ? implode(',', $snList) : null
            );
        } catch (\Throwable $e) {
            return back()->with('error', 'Gagal: ' . $e->getMessage());
        }

        return back()->with('success', "Berhasil menyerahkan {$qty}× {$item->name} ke {$teknisi->name}.");
    }

    public function create()
    {
        $categories = InventoryCategory::active()->whereNull('reseller_id')->orderBy('name')->get();
        $units      = InventoryUnit::active()->orderBy('name')->pluck('name');
        $nextCode   = InventoryItem::generateCode();
        return view('inventory.create', compact('categories', 'units', 'nextCode'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'inventory_category_id' => 'nullable|exists:mysql.inventory_categories,id',
            'code'                  => 'required|string|max:50|unique:inventory_items,code',
            'name'                  => 'required|string|max:200',
            'description'           => 'nullable|string',
            'unit'                  => 'required|string|max:50|exists:mysql.inventory_units,name',
            'cost_price'            => 'nullable|numeric|min:0',
            'sell_price'            => 'nullable|numeric|min:0',
            'stock_current'         => 'required|integer|min:0',
            'stock_minimum'         => 'required|integer|min:0',
            'location'              => 'nullable|string|max:100',
            'is_active'             => 'boolean',
            'sn'                    => 'nullable|string|max:2000',
        ]);

        // cost_price/sell_price boleh kosong di form (nullable) tapi kolomnya NOT NULL
        // dan unit_price transaksi awal diambil dari cost_price model (NULL sebelum
        // di-refresh) → 500 "Column cannot be null". Paksa 0 bila kosong.
        $data['cost_price'] = (float) ($data['cost_price'] ?? 0);
        $data['sell_price'] = (float) ($data['sell_price'] ?? 0);

        // Stok awal barang ONT wajib disertai SN sebanyak stoknya — kalau tidak,
        // barang lahir dengan stok tanpa SN dan validasi penyerahan tak berarti.
        $snIn = !empty($data['sn']) ? array_values(array_filter(array_map('trim', explode(',', $data['sn'])))) : [];
        if (count($snIn) !== count(array_unique(array_map('strtoupper', $snIn)))) {
            return back()->withInput()->with('error', 'Ada SN duplikat pada input.');
        }
        $isOnt = strtoupper(InventoryCategory::find($data['inventory_category_id'] ?? 0)?->name ?? '') === 'ONT';
        // Berlaku juga bila stok 0 tapi SN diisi: transaksi awal hanya dibuat saat
        // stok > 0, jadi SN itu akan hilang tanpa pesan.
        if ($isOnt && ((int) $data['stock_current'] > 0 || $snIn) && count($snIn) !== (int) $data['stock_current']) {
            return back()->withInput()->with('error', 'Barang ONT: jumlah SN (' . count($snIn) . ') harus sama dengan stok awal (' . (int) $data['stock_current'] . ').');
        }
        $data['is_active'] = $request->boolean('is_active', true);

        // Default gudang: bila dikosongkan, ikut gudang utama (lokasi terbanyak) supaya
        // barang selalu punya lokasi → cegah "Gudang: —" di Perpindahan & serah-terima teknisi.
        if (empty($data['location'])) {
            $data['location'] = InventoryItem::whereNotNull('location')->where('location', '!=', '')
                ->groupBy('location')->orderByRaw('COUNT(*) DESC')->limit(1)
                ->pluck('location')->first();
        }

        DB::transaction(function () use ($data, $request) {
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
                    'sn'                => $request->sn,
                    'created_by'        => auth()->id(),
                ]);
            }
        });

        return redirect()->route('inventory.index')->with('success', 'Barang berhasil ditambahkan.');
    }

    public function show(InventoryItem $inventory)
    {
        abort_if($inventory->reseller_id, 404); // barang gudang reseller dikelola di portal reseller
        $item      = $inventory->load('category');
        $trxSearch = request('trx_search', '');

        $trxQuery = $inventory->transactions()->with('creator')->latest();
        if ($trxSearch !== '') {
            $trxQuery->where(function ($q) use ($trxSearch) {
                $q->where('reference_number', 'like', "%$trxSearch%")
                  ->orWhere('reason',           'like', "%$trxSearch%")
                  ->orWhere('notes',            'like', "%$trxSearch%")
                  ->orWhere('sn',               'like', "%$trxSearch%");
            });
        }
        $transactions = $trxQuery->paginate(20)->withQueryString();

        // Build flat SN list for ONT items — only show SNs whose last transaction is in/adjustment
        $snSearch = request('sn_search', '');
        $snList   = collect();
        if (strtoupper($item->category?->name ?? '') === 'ONT') {
            // Replay deterministik (asc + id) + abaikan pending/ditolak: catat
            // transaksi in/adjustment terakhir per-SN, lalu tampilkan hanya SN yang
            // state akhirnya = 'gudang' (masih di stok).
            $allTrx = $inventory->transactions()
                ->whereNotNull('sn')->where('sn', '!=', '')
                ->orderBy('created_at', 'asc')->orderBy('id', 'asc')->get();

            $lastInBySn = [];
            foreach ($allTrx as $trx) {
                if (!$trx->countsForSnState()) continue;
                foreach (explode(',', (string) $trx->sn) as $sn) {
                    $sn = trim($sn);
                    if ($sn !== '' && in_array($trx->type, ['in', 'adjustment'], true)) {
                        $lastInBySn[$sn] = $trx;
                    }
                }
            }

            $stateMap = $inventory->snStateMap();
            foreach ($lastInBySn as $sn => $trx) {
                if (($stateMap[$sn] ?? null) !== 'gudang') continue; // sudah keluar/dipegang
                $snList->push([
                    'key'            => $trx->id . ':' . $sn,
                    'sn'             => $sn,
                    'type'           => $trx->type,
                    'date'           => $trx->created_at,
                    'ref'            => $trx->reference_number,
                    'note'           => $trx->notes ?? $trx->reason,
                    'transaction_id' => $trx->id,
                ]);
            }

            // Apply SN search filter
            if ($snSearch !== '') {
                $snList = $snList->filter(fn($s) =>
                    stripos($s['sn'],  $snSearch) !== false ||
                    stripos($s['ref'], $snSearch) !== false
                )->values();
            }
        }

        $snPage = new \Illuminate\Pagination\LengthAwarePaginator(
            $snList->forPage(request('sn_page', 1), 10),
            $snList->count(),
            10,
            request('sn_page', 1),
            ['pageName' => 'sn_page', 'path' => request()->url(), 'query' => request()->query()]
        );

        return view('inventory.show', compact('item', 'transactions', 'snList', 'snPage', 'snSearch', 'trxSearch'));
    }

    public function edit(InventoryItem $inventory)
    {
        abort_if($inventory->reseller_id, 404); // barang gudang reseller dikelola di portal reseller
        $item       = $inventory;
        $categories = InventoryCategory::active()->whereNull('reseller_id')->orderBy('name')->get();
        $units      = InventoryUnit::active()->orderBy('name')->pluck('name');
        return view('inventory.edit', compact('item', 'categories', 'units'));
    }

    public function update(Request $request, InventoryItem $inventory)
    {
        abort_if($inventory->reseller_id, 404); // barang gudang reseller dikelola di portal reseller
        $data = $request->validate([
            'inventory_category_id' => 'nullable|exists:mysql.inventory_categories,id',
            'code'                  => 'required|string|max:50|unique:inventory_items,code,' . $inventory->id,
            'name'                  => 'required|string|max:200',
            'description'           => 'nullable|string',
            'unit'                  => 'required|string|max:50|exists:mysql.inventory_units,name',
            'cost_price'            => 'nullable|numeric|min:0',
            'sell_price'            => 'nullable|numeric|min:0',
            'stock_minimum'         => 'required|integer|min:0',
            'location'              => 'nullable|string|max:100',
            'is_active'             => 'boolean',
        ]);
        $data['is_active'] = $request->boolean('is_active', true);
        $inventory->update($data);
        return redirect()->route('inventory.show', $inventory)->with('success', 'Barang berhasil diperbarui.');
    }

    public function destroy(InventoryItem $inventory)
    {
        abort_if($inventory->reseller_id, 404); // barang gudang reseller dikelola di portal reseller
        $inventory->delete();
        return redirect()->route('inventory.index')->with('success', 'Barang berhasil dihapus.');
    }

    /** Hapus massal barang terpilih (admin, scope non-reseller). */
    public function bulkDestroy(Request $request)
    {
        $ids = array_values(array_filter(array_map('intval', (array) $request->input('ids', []))));
        if (!$ids) {
            return redirect()->route('inventory.index')->with('error', 'Tidak ada barang yang dipilih.');
        }

        // Hanya barang admin (reseller_id NULL) — jangan sentuh barang milik reseller.
        $items = InventoryItem::whereIn('id', $ids)->whereNull('reseller_id')->get();
        if ($items->isEmpty()) {
            return redirect()->route('inventory.index')->with('error', 'Barang terpilih tidak dapat dihapus (bukan barang admin / sudah terhapus).');
        }

        $deleted = 0;
        $errors  = [];
        foreach ($items as $item) {
            try {
                // Per-item delete (Eloquent) → memicu InventoryMirrorObserver (mirror
                // hapus ke DB B) & cascade FK (transaksi/holding/request) di DB.
                $item->delete();
                $deleted++;
            } catch (\Throwable $e) {
                // Tampilkan ALASAN gagal per barang (mis. FK constraint) supaya jelas.
                $errors[] = "\"{$item->name}\": " . \App\Models\Customer::friendlyWriteError($e);
                \Log::warning('[InventoryBulkDestroy] gagal hapus item #' . $item->id . ': ' . $e->getMessage());
            }
        }

        // Barang yang dipilih tapi tak ikut (milik reseller / tak ditemukan).
        $skipped = count($ids) - $items->count();

        if ($errors) {
            $msg = "$deleted barang dihapus. " . count($errors) . ' gagal: ' . implode('; ', array_slice($errors, 0, 5));
            if (count($errors) > 5) $msg .= ' …';
            return redirect()->route('inventory.index')
                ->with($deleted > 0 ? 'warning' : 'error', $msg);
        }

        $note = $skipped > 0 ? " ($skipped dilewati — bukan barang admin)" : '';
        return redirect()->route('inventory.index')->with('success', "$deleted barang berhasil dihapus.$note");
    }

    public function adjustStock(Request $request, InventoryItem $inventory)
    {
        abort_if($inventory->reseller_id, 404); // barang gudang reseller dikelola di portal reseller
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

        // Validasi SN (aturan tunggal di InventoryItem::stockAdjustmentSnError —
        // dipakai juga oleh portal gudang): duplikat, SN aktif/ada di gudang, dan
        // konsistensi jumlah SN vs stok untuk barang ONT (in/out/adjustment).
        $snIn = !empty($data['sn']) ? array_values(array_filter(array_map('trim', explode(',', $data['sn'])))) : [];
        if ($err = $inventory->stockAdjustmentSnError($data['type'], (int) $data['quantity'], $snIn)) {
            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => $err])
                : back()->with('error', $err);
        }
        $snIn       = $inventory->canonicalSns($snIn); // simpan dgn casing yang sudah tercatat
        $data['sn'] = $snIn ? implode(',', $snIn) : null;

        try {
            DB::transaction(function () use ($data, $inventory) {
                $item = InventoryItem::lockForUpdate()->find($inventory->id);

                $stockBefore = $item->stock_current;
                $qty         = (int) $data['quantity'];

                if ($data['type'] === 'in') {
                    $stockAfter = $stockBefore + $qty;
                } elseif ($data['type'] === 'out') {
                    $stockAfter = max(0, $stockBefore - $qty);
                } else {
                    $stockAfter = $qty; // adjustment = set to exact value
                }

                $item->update(['stock_current' => $stockAfter]);

                InventoryTransaction::create([
                    'reference_number'  => InventoryTransaction::generateRef(),
                    'inventory_item_id' => $item->id,
                    'type'              => $data['type'],
                    'quantity'          => $qty,
                    'stock_before'      => $stockBefore,
                    'stock_after'       => $stockAfter,
                    'unit_price'        => $data['unit_price'] ?? 0,
                    'reason'            => $data['reason'] ?? null,
                    'notes'             => $data['notes'] ?? null,
                    'sn'                => $data['sn'] ?? null,
                    'created_by'        => auth()->id(),
                ]);
            });
        } catch (\Exception $e) {
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => $e->getMessage()]);
            }
            return back()->with('error', $e->getMessage());
        }

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'message' => 'Stok berhasil diperbarui.']);
        }

        return back()->with('success', 'Stok berhasil diperbarui.');
    }

    /** Assign item to a customer (out transaction linked to customer) */
    public function availableSns(InventoryItem $inventory, Request $request)
    {
        abort_if($inventory->reseller_id, 404); // barang gudang reseller dikelola di portal reseller
        $techId = (int) $request->input('technician_id', 0);

        // Sumber STOK TEKNISI: SN yang saat ini DIPEGANG teknisi ini.
        // Sumber GUDANG (default): SN yang tersedia di stok gudang.
        // Keduanya pakai peta state kanonik (deterministik + hormati approval).
        return response()->json(
            $techId
                ? $inventory->technicianHeldSns($techId)
                : $inventory->gudangAvailableSns()
        );
    }

    public function assignToCustomer(Request $request)
    {
        $data = $request->validate([
            'inventory_item_id' => 'required|exists:mysql.inventory_items,id',
            'customer_id'       => 'required|exists:customers,id',
            'quantity'          => 'required|integer|min:1',
            'unit_price'        => 'nullable|numeric|min:0',
            'notes'             => 'nullable|string|max:500',
            'sn'                => 'nullable|string|max:500',
            'source'            => 'nullable|in:gudang,teknisi',
            'technician_id'     => 'nullable|integer|exists:mysql.users,id',
        ]);

        $source = $data['source'] ?? 'gudang';
        if ($source === 'teknisi' && empty($data['technician_id'])) {
            return response()->json(['success' => false, 'message' => 'Pilih teknisi sumber barang terlebih dahulu.']);
        }

        try {
            DB::transaction(function () use ($data, $source) {
                $item     = InventoryItem::lockForUpdate()->findOrFail($data['inventory_item_id']);
                $customer = Customer::findOrFail($data['customer_id']);
                $qty      = (int) $data['quantity'];
                $noteRef  = trim(($data['notes'] ? $data['notes'] . ' ' : '') . '[Pelanggan: ' . $customer->name . ']');

                if ($source === 'teknisi') {
                    // Ambil dari STOK TEKNISI → potong UserItemHolding + catat transaksi out
                    // via ItemFlowService (konsisten dgn input barang di tiket).
                    $tech = \App\Models\User::findOrFail($data['technician_id']);
                    app(\App\Services\ItemFlowService::class)->handOverToCustomer($item, $tech, $customer, $qty,
                        $noteRef . ' [Dari stok teknisi: ' . $tech->name . ']', $data['sn'] ?? null);
                    return;
                }

                // Sumber GUDANG (default) — potong stock_current.
                if ($item->stock_current < $qty) {
                    throw new \Exception('Stok gudang tidak mencukupi. Stok tersedia: ' . $item->stock_current . ' ' . $item->unit);
                }
                $stockBefore = $item->stock_current;
                $stockAfter  = $stockBefore - $qty;
                $item->update(['stock_current' => $stockAfter]);

                InventoryTransaction::create([
                    'reference_number'  => InventoryTransaction::generateRef(),
                    'inventory_item_id' => $item->id,
                    'type'              => 'out',
                    'quantity'          => $qty,
                    'stock_before'      => $stockBefore,
                    'stock_after'       => $stockAfter,
                    'unit_price'        => $data['unit_price'] ?? $item->sell_price,
                    'reason'            => 'Pasang ke pelanggan',
                    'related_type'      => Customer::class,
                    'related_id'        => $customer->id,
                    'notes'             => $noteRef,
                    'sn'                => $data['sn'] ?? null,
                    'created_by'        => auth()->id(),
                ]);
            });

            return response()->json(['success' => true]);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()]);
        }
    }

    /** Items belonging to a customer (for the customer show tab) */
    public function customerItems(Customer $customer)
    {
        $transactions = InventoryTransaction::with('item.category')
            ->where('related_type', Customer::class)
            ->where('related_id', $customer->id)
            ->where('type', 'out')
            ->whereNull('returned_at')
            ->latest()
            ->get();

        return response()->json($transactions);
    }

    /** Return item from customer back to stock */
    public function returnToStock(Request $request, InventoryTransaction $transaction)
    {
        // Guard anti double-proses (double-klik / UI basi): transaksi yang sudah
        // dikembalikan/rusak/dicek tak boleh diproses lagi (cegah stok & SN dobel).
        if ($transaction->returned_at) {
            return response()->json(['success' => false, 'message' => 'Transaksi ini sudah diproses sebelumnya.'], 422);
        }
        if ($deny = $this->transactionActionDenied($transaction)) {
            return response()->json(['success' => false, 'message' => $deny], 422);
        }
        try {
            DB::transaction(function () use ($transaction) {
                $item        = InventoryItem::lockForUpdate()->findOrFail($transaction->inventory_item_id);
                // Re-cek di dalam lock (hindari race): batalkan bila sudah diproses.
                // Baca ULANG dengan kunci baris (SELECT ... FOR UPDATE). fresh() biasa tidak
                // mengunci & di REPEATABLE READ bisa membaca snapshot lama, jadi dua klik
                // bersamaan sama-sama lolos. Kunci ini membuat klik kedua menunggu lalu
                // melihat returned_at yang sudah diisi klik pertama.
                if (InventoryTransaction::whereKey($transaction->id)->lockForUpdate()->value('returned_at')) {
                    throw new \RuntimeException('Transaksi ini sudah diproses sebelumnya.');
                }
                $stockBefore = $item->stock_current;
                $stockAfter  = $stockBefore + $transaction->quantity;
                $item->update(['stock_current' => $stockAfter]);

                InventoryTransaction::create([
                    'reference_number'  => InventoryTransaction::generateRef(),
                    'inventory_item_id' => $item->id,
                    'type'              => 'in',
                    'quantity'          => $transaction->quantity,
                    'stock_before'      => $stockBefore,
                    'stock_after'       => $stockAfter,
                    'unit_price'        => $transaction->unit_price,
                    'reason'            => 'Dikembalikan ke stok',
                    'related_type'      => $transaction->related_type,
                    'related_id'        => $transaction->related_id,
                    'notes'             => '[Kembali dari pelanggan] ref: ' . $transaction->reference_number,
                    'sn'                => $transaction->sn,
                    'created_by'        => auth()->id(),
                ]);

                $transaction->update(['returned_at' => now()]);
            });

            return response()->json(['success' => true, 'message' => 'Barang berhasil dikembalikan ke stok.']);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()]);
        }
    }

    /** Mark item as damaged */
    public function markDamaged(Request $request, InventoryTransaction $transaction)
    {
        if ($transaction->returned_at) {
            return response()->json(['success' => false, 'message' => 'Transaksi ini sudah diproses sebelumnya.'], 422);
        }
        if ($deny = $this->transactionActionDenied($transaction)) {
            return response()->json(['success' => false, 'message' => $deny], 422);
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
                    'related_type'      => $transaction->related_type,
                    'related_id'        => $transaction->related_id,
                    'notes'             => '[Rusak] ref: ' . $transaction->reference_number,
                    'sn'                => $transaction->sn,
                    'created_by'        => auth()->id(),
                ]);

                $transaction->update(['returned_at' => now()]);
            });

            return response()->json(['success' => true, 'message' => 'Barang ditandai rusak.']);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()]);
        }
    }

    /** Mark item as needs checking */
    public function markCheck(Request $request, InventoryTransaction $transaction)
    {
        if ($transaction->returned_at) {
            return response()->json(['success' => false, 'message' => 'Transaksi ini sudah diproses sebelumnya.'], 422);
        }
        if ($deny = $this->transactionActionDenied($transaction)) {
            return response()->json(['success' => false, 'message' => $deny], 422);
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
                    'related_type'      => $transaction->related_type,
                    'related_id'        => $transaction->related_id,
                    'notes'             => '[Cek] ref: ' . $transaction->reference_number,
                    'sn'                => $transaction->sn,
                    'created_by'        => auth()->id(),
                ]);

                $transaction->update(['returned_at' => now()]);
            });

            return response()->json(['success' => true, 'message' => 'Barang dimasukkan ke data pengecekan.']);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()]);
        }
    }

    /**
     * Alasan sebuah transaksi tak boleh dikembalikan/ditandai rusak/dicek dari sisi
     * admin (null = boleh). Sama dengan aturan portal gudang: hanya transaksi yang
     * sah (disetujui & tidak ditolak) dan bukan barang gudang reseller.
     */
    private function transactionActionDenied(InventoryTransaction $transaction): ?string
    {
        if (!$transaction->countsForSnState()) {
            return 'Transaksi ini belum disetujui atau sudah ditolak.';
        }
        if (InventoryItem::whereKey($transaction->inventory_item_id)->whereNotNull('reseller_id')->exists()) {
            return 'Transaksi barang milik reseller tidak diproses dari sini.';
        }
        return null;
    }

    /** List damaged items */
    public function damaged(Request $request)
    {
        $query = InventoryTransaction::with(['item.category', 'relatedCustomer'])
            ->where('type', 'damaged')
            ->whereNotNull('approved_at')
            ->whereNull('rejected_at')
            ->whereNull('returned_at');

        if ($request->filled('search')) {
            $s = $request->search;
            $query->whereHas('item', fn($q) => $q->where('name', 'like', "%$s%")->orWhere('code', 'like', "%$s%"));
        }

        $transactions = $query->latest()->paginate(20)->withQueryString();
        return view('inventory.damaged', compact('transactions'));
    }

    /** List items needing inspection */
    public function checks(Request $request)
    {
        $query = InventoryTransaction::with(['item.category', 'relatedCustomer'])
            ->where('type', 'check')
            ->whereNotNull('approved_at')
            ->whereNull('rejected_at')
            ->whereNull('returned_at');

        if ($request->filled('search')) {
            $s = $request->search;
            $query->whereHas('item', fn($q) => $q->where('name', 'like', "%$s%")->orWhere('code', 'like', "%$s%"));
        }

        $transactions = $query->latest()->paginate(20)->withQueryString();
        return view('inventory.checks', compact('transactions'));
    }

    /**
     * Laporan Aset Barang: jumlah jenis, total stok, dan nilai nominal (modal & jual)
     * dari stok saat ini. Bisa difilter (search, kategori, status aktif, kondisi stok).
     * Ringkasan & rekap per-kategori dihitung dari SELURUH hasil filter (bukan per halaman).
     * Barang ADMIN saja (reseller_id NULL) — konsisten dgn scope reseller.
     */
    /**
     * Filter yang dipakai halaman & export Laporan Aset Barang.
     * Dipusatkan agar report(), export Excel, dan PDF memakai kondisi IDENTIK.
     */
    public static function assetReportQuery(array $f)
    {
        $q = InventoryItem::whereNull('reseller_id')->with('category:id,name');

        if (!empty($f['search'])) {
            $s = $f['search'];
            $q->where(fn($w) => $w->where('name', 'like', "%$s%")->orWhere('code', 'like', "%$s%"));
        }
        if (!empty($f['category'])) {
            $q->where('inventory_category_id', $f['category']);
        }
        if (($f['status'] ?? '') === 'active')   $q->where('is_active', true);
        if (($f['status'] ?? '') === 'inactive') $q->where('is_active', false);
        if (($f['stock'] ?? '') === 'low') $q->lowStock();
        if (($f['stock'] ?? '') === 'out') $q->where('stock_current', '<=', 0);
        if (($f['stock'] ?? '') === 'in')  $q->where('stock_current', '>', 0);

        return $q;
    }

    public function report(Request $request)
    {
        $base = self::assetReportQuery($request->only(['search', 'category', 'status', 'stock']));

        // Ringkasan total (seluruh hasil filter)
        $totalTypes = (clone $base)->count();
        $totalStock = (int) (clone $base)->sum('stock_current');
        $totalCost  = (float) (clone $base)->sum(DB::raw('stock_current * cost_price'));
        $totalSell  = (float) (clone $base)->sum(DB::raw('stock_current * sell_price'));

        // Rekap per kategori
        $perCategory = (clone $base)
            ->selectRaw('inventory_category_id, COUNT(*) as types, SUM(stock_current) as stock, '
                . 'SUM(stock_current * cost_price) as cost_value, SUM(stock_current * sell_price) as sell_value')
            ->groupBy('inventory_category_id')
            ->get();
        $catNames = InventoryCategory::pluck('name', 'id');

        $perPage    = in_array((int) $request->per_page, [20, 50, 100, 250, 500], true) ? (int) $request->per_page : 50;
        $items      = (clone $base)->orderBy('name')->paginate($perPage)->withQueryString();
        $categories = InventoryCategory::active()->whereNull('reseller_id')->orderBy('name')->get();

        return view('inventory.report', compact(
            'items', 'categories', 'perCategory', 'catNames',
            'totalTypes', 'totalStock', 'totalCost', 'totalSell'
        ));
    }

    /**
     * Export Laporan Aset Barang ke Excel / PDF — mengikuti filter aktif
     * (search, category, status, stock) via ?format=excel|pdf.
     */
    /** Batas baris PDF — DomPDF render semua baris di memori (Excel streaming, tak dibatasi). */
    private const ASSET_REPORT_PDF_MAX_ROWS = 1500;

    public function reportExport(Request $request)
    {
        // DomPDF menahan seluruh dokumen di memori → naikkan batas (default 128M bikin
        // 500 OOM saat barang banyak). Excel streaming tetap aman.
        @ini_set('memory_limit', '512M');
        @set_time_limit(120);

        $filters = $request->only(['search', 'category', 'status', 'stock']);
        $format  = $request->input('format') === 'pdf' ? 'pdf' : 'excel';
        $stamp   = now()->format('Ymd-His');

        if ($format === 'excel') {
            return Excel::download(new InventoryAssetReportExport($filters), "laporan-aset-barang-{$stamp}.xlsx");
        }

        // PDF: bangun data (item + total + rekap kategori) dari filter yang sama.
        $base       = self::assetReportQuery($filters);

        // Jaga-jaga: data sangat besar → arahkan pakai Excel, jangan OOM diam-diam.
        $rowCount = (clone $base)->count();
        if ($rowCount > self::ASSET_REPORT_PDF_MAX_ROWS) {
            return back()->with('error', 'Data terlalu banyak untuk PDF ('
                . number_format($rowCount, 0, ',', '.') . ' jenis barang, maks '
                . number_format(self::ASSET_REPORT_PDF_MAX_ROWS, 0, ',', '.')
                . '). Gunakan export Excel, atau persempit filter.');
        }

        $items      = (clone $base)->orderBy('name')->get();
        $totalTypes = $items->count();
        $totalStock = (int) $items->sum('stock_current');
        $totalCost  = (float) $items->sum(fn($it) => $it->stock_current * $it->cost_price);
        $totalSell  = (float) $items->sum(fn($it) => $it->stock_current * $it->sell_price);
        $perCategory = (clone $base)
            ->selectRaw('inventory_category_id, COUNT(*) as types, SUM(stock_current) as stock, '
                . 'SUM(stock_current * cost_price) as cost_value, SUM(stock_current * sell_price) as sell_value')
            ->groupBy('inventory_category_id')->get();
        $catNames = InventoryCategory::pluck('name', 'id');

        // Label filter untuk header laporan
        $filterLabel = self::assetReportFilterLabel($filters);

        $pdf = Pdf::loadView('inventory.report-pdf', compact(
            'items', 'perCategory', 'catNames', 'totalTypes', 'totalStock', 'totalCost', 'totalSell', 'filterLabel'
        ))->setPaper('a4', 'portrait');

        return $pdf->download("laporan-aset-barang-{$stamp}.pdf");
    }

    /** Ringkas filter aktif jadi teks untuk header PDF. */
    public static function assetReportFilterLabel(array $f): string
    {
        $parts = [];
        if (!empty($f['search']))   $parts[] = 'Cari: "' . $f['search'] . '"';
        if (!empty($f['category'])) $parts[] = 'Kategori: ' . (InventoryCategory::whereKey($f['category'])->value('name') ?? $f['category']);
        if (!empty($f['status']))   $parts[] = 'Status: ' . ($f['status'] === 'active' ? 'Aktif' : 'Nonaktif');
        if (!empty($f['stock']))    $parts[] = 'Stok: ' . ['in' => 'Ada Stok', 'low' => 'Menipis', 'out' => 'Habis'][$f['stock']];
        return $parts ? implode(' · ', $parts) : 'Semua barang';
    }

    /** Update a single SN within a transaction */
    public function updateSn(Request $request, InventoryItem $inventory)
    {
        abort_if($inventory->reseller_id, 404); // barang gudang reseller dikelola di portal reseller
        $data = $request->validate([
            'transaction_id' => 'required|integer|exists:mysql.inventory_transactions,id',
            'old_sn'         => 'required|string',
            'new_sn'         => 'required|string|max:200',
        ]);

        $newSn = trim($data['new_sn']);
        $oldSn = trim($data['old_sn']);
        // Cegah rename ke SN yang sudah aktif di barang ini (hindari duplikat).
        if ($newSn !== $oldSn && in_array($newSn, $inventory->activeSnSet(), true)) {
            return back()->with('error', "SN \"{$newSn}\" sudah terdaftar/aktif pada barang ini.");
        }

        $trx = InventoryTransaction::where('inventory_item_id', $inventory->id)->findOrFail($data['transaction_id']);
        $sns = array_map(fn ($s) => trim($s) === $oldSn ? $newSn : trim($s), explode(',', $trx->sn));
        $trx->update(['sn' => implode(',', array_filter($sns, fn($s) => $s !== ''))]);

        return back()->with('success', 'SN berhasil diperbarui.');
    }

    /** Delete a single SN from a transaction */
    public function deleteSn(Request $request, InventoryItem $inventory)
    {
        $data = $request->validate([
            // Form lama masih mengirim transaction_id; tidak lagi dipakai (penghapusan
            // kini berdasarkan state SN pada barang ini, bukan pada satu transaksi).
            'transaction_id' => 'nullable|integer',
            'sn'             => 'required|string',
        ]);

        return $this->removeSnsFromStock($inventory, [trim($data['sn'])]);
    }

    /** Bulk delete SNs */
    public function bulkDeleteSn(Request $request, InventoryItem $inventory)
    {
        $data = $request->validate([
            'keys'   => 'required|array|min:1',
            'keys.*' => ['required', 'string', 'regex:/^\d+:.+$/'], // "{transaction_id}:{sn}"
        ]);

        // keys format: "{transaction_id}:{sn}" — hanya bagian SN yang dipakai
        $sns = collect($data['keys'])
            ->map(fn ($k) => trim(explode(':', $k, 2)[1] ?? ''))
            ->filter()->unique()->values()->all();

        return $this->removeSnsFromStock($inventory, $sns);
    }

    /**
     * Keluarkan SN dari stok gudang sebagai KOREKSI (SN salah input / unit hilang).
     *
     * Dulu penghapusan SN hanya memotong string `sn` pada transaksi lama dan TIDAK
     * menyesuaikan stock_current, sehingga jumlah SN terdaftar tak lagi cocok
     * dengan stok (mis. stok 10, SN tinggal 7) — padahal validasi penyerahan ONT
     * mengandalkan kecocokan itu. Riwayat transaksi juga jadi ditulis ulang.
     *
     * Sekarang: catat satu transaksi `out` bertipe koreksi + turunkan stok sebanyak
     * SN yang benar-benar berstatus 'gudang'. Riwayat lama tetap utuh, dan SN
     * otomatis hilang dari daftar stok karena peta state-nya berubah jadi 'out'.
     */
    private function removeSnsFromStock(InventoryItem $inventory, array $sns)
    {
        abort_if($inventory->reseller_id, 404); // barang gudang reseller dikelola di portal reseller
        $sns = array_values(array_unique(array_filter(array_map('trim', $sns), fn ($s) => $s !== '')));
        if (!$sns) {
            return back()->with('error', 'Tidak ada SN yang dipilih.');
        }

        try {
            $removed = 0;
            DB::transaction(function () use ($inventory, $sns, &$removed) {
                $item = InventoryItem::lockForUpdate()->findOrFail($inventory->id);

                // Hanya SN yang memang sedang tercatat di gudang yang boleh dikeluarkan.
                $state   = $item->snStateMap();
                $inStock = array_values(array_filter($sns, fn ($sn) => ($state[$sn] ?? null) === 'gudang'));
                if (!$inStock) return;

                $before  = (int) $item->stock_current;
                $after   = max(0, $before - count($inStock));
                $delta   = $before - $after; // bisa < jumlah SN bila stok sudah lebih rendah dari SN (drift lama)
                $item->update(['stock_current' => $after]);

                InventoryTransaction::create([
                    'reference_number'  => InventoryTransaction::generateRef(),
                    'inventory_item_id' => $item->id,
                    'type'              => 'out',
                    // quantity = selisih stok yang BENAR-BENAR terjadi, supaya
                    // stock_before - quantity == stock_after selalu berlaku di buku besar.
                    'quantity'          => $delta,
                    'stock_before'      => $before,
                    'stock_after'       => $after,
                    'unit_price'        => $item->cost_price,
                    'reason'            => 'Koreksi: SN dihapus dari stok',
                    'sn'                => implode(',', $inStock),
                    'notes'             => 'Dihapus manual dari daftar SN oleh ' . (auth()->user()?->name ?? 'sistem')
                        . ($delta !== count($inStock) ? ' — ' . count($inStock) . ' SN dihapus, stok hanya dipotong ' . $delta . ' (stok sistem sudah lebih rendah dari jumlah SN)' : ''),
                    'created_by'        => auth()->id(),
                ]);

                $removed = count($inStock);
            });
        } catch (\Throwable $e) {
            return back()->with('error', 'Gagal menghapus SN: ' . $e->getMessage());
        }

        if ($removed === 0) {
            return back()->with('error', 'SN tersebut tidak berada di stok gudang (mungkin sudah keluar/dipegang teknisi).');
        }

        $skipped = count($sns) - $removed;
        return back()->with('success', $removed . ' SN dihapus dari stok, stok disesuaikan.'
            . ($skipped > 0 ? " {$skipped} SN dilewati karena tidak ada di stok gudang." : ''));
    }

    /**
     * (JSON) Stok yang dipegang 1 teknisi — untuk picker "Tambah Barang (dari stok
     * teknisi)" di detail pelanggan. Return jenis/barang/qty HANYA dari holding teknisi.
     */
    public function technicianStockJson(Request $request)
    {
        $techId = (int) $request->input('technician_id', 0);
        if (!$techId) return response()->json([]);

        $items = \App\Models\UserItemHolding::with('item.category')
            ->where('user_id', $techId)->where('qty', '>', 0)->get()
            ->filter(fn ($h) => $h->item)
            ->map(fn ($h) => [
                'id'          => $h->item->id,
                'name'        => $h->item->name,
                'code'        => $h->item->code,
                'unit'        => $h->item->unit,
                'qty'         => (int) $h->qty,
                'category_id' => $h->item->inventory_category_id,
                'category'    => $h->item->category?->name,
                'is_ont'      => strtoupper($h->item->category?->name ?? '') === 'ONT',
            ])
            ->sortBy('name')->values();

        return response()->json($items);
    }

    /** Search items — used by AJAX picker in customer show */
    public function search(Request $request)
    {
        $q      = $request->input('q', '');
        $techId = (int) $request->input('technician_id', 0);

        $base = InventoryItem::active()
            ->whereNull('reseller_id') // barang gudang reseller jangan muncul di picker admin
            ->with('category')
            ->where(function ($query) use ($q) {
                $query->where('name', 'like', "%$q%")
                      ->orWhere('code', 'like', "%$q%");
            })
            ->when($request->filled('category'), fn($query) => $query->where('inventory_category_id', $request->category));

        // Sumber STOK TEKNISI: hanya barang yang dipegang teknisi ini (qty>0);
        // stock_current diganti qty milik teknisi utk ditampilkan.
        if ($techId) {
            $heldQty = \App\Models\UserItemHolding::where('user_id', $techId)->where('qty', '>', 0)
                ->pluck('qty', 'inventory_item_id');
            if ($heldQty->isEmpty()) return response()->json([]);
            $items = $base->whereIn('id', $heldQty->keys())
                ->orderBy('name')->limit(50)
                ->get(['id', 'code', 'name', 'unit', 'stock_current', 'sell_price', 'inventory_category_id']);
            $items->each(fn ($it) => $it->stock_current = (int) ($heldQty[$it->id] ?? 0));
            return response()->json($items);
        }

        // Sumber GUDANG (default).
        $items = $base->where('stock_current', '>', 0)
            ->orderBy('name')->limit(30)
            ->get(['id', 'code', 'name', 'unit', 'stock_current', 'sell_price', 'inventory_category_id']);

        return response()->json($items);
    }

    /**
     * Riwayat Perpindahan Barang (admin) — sama seperti gudang portal, tapi layout admin.
     * Resolve nama pelanggan lintas-DB (inventory pin DB A, customers per-perusahaan).
     */
    public function movements(Request $request)
    {
        $q = InventoryTransaction::with(['item:id,code,name', 'creator:id,name', 'relatedCustomer:id,name']);

        if ($search = $request->input('q')) {
            $q->where(function ($w) use ($search) {
                $w->whereHas('item', fn($i) => $i->where('name', 'like', "%{$search}%")->orWhere('code', 'like', "%{$search}%"))
                  ->orWhere('sn', 'like', "%{$search}%")
                  ->orWhere('reference_number', 'like', "%{$search}%");
            });
        }
        if ($type = $request->input('type'))      $q->where('type', $type);
        if ($from = $request->input('date_from')) $q->whereDate('created_at', '>=', $from);
        if ($to = $request->input('date_to'))     $q->whereDate('created_at', '<=', $to);

        $movements = $q->latest()->paginate(15)->withQueryString();

        // Nama teknisi (related_type = User)
        $userIds = $movements->where('related_type', \App\Models\User::class)->pluck('related_id')->filter()->unique();
        $users   = $userIds->isEmpty() ? collect() : \App\Models\User::whereIn('id', $userIds)->get()->keyBy('id');

        // Nama pelanggan lintas-DB (pilih DB via company_id pembuat, fallback DB satunya).
        $customerTx    = $movements->where('related_type', Customer::class);
        $customerNames = collect();
        if ($customerTx->isNotEmpty()) {
            $custIds  = $customerTx->pluck('related_id')->filter()->unique()->values();
            $creators = \App\Models\User::whereIn('id', $customerTx->pluck('created_by')->filter()->unique())
                ->get(['id', 'company_id'])->keyBy('id');
            $mapByConn = [];
            foreach (['mysql', 'mysql_b'] as $conn) {
                try { $mapByConn[$conn] = Customer::on($conn)->whereIn('id', $custIds)->pluck('name', 'id'); }
                catch (\Throwable) { $mapByConn[$conn] = collect(); }
            }
            foreach ($customerTx as $t) {
                $company   = (int) optional($creators->get($t->created_by))->company_id;
                $primary   = $company === 2 ? 'mysql_b' : 'mysql';
                $secondary = $primary === 'mysql' ? 'mysql_b' : 'mysql';
                $name = $mapByConn[$primary][$t->related_id] ?? $mapByConn[$secondary][$t->related_id] ?? null;
                if ($name) $customerNames[$t->id] = $name;
            }
        }

        // Approver dari ItemRequest (REQ-#)
        $refs = $movements->map(fn($t) => preg_match('/REQ-[0-9\-]+/', (string) $t->notes, $m) ? $m[0] : null)->filter()->unique();
        $itemRequests = $refs->isEmpty() ? collect() : \App\Models\ItemRequest::with('approver:id,name')
            ->whereIn('reference_number', $refs)->get()->keyBy('reference_number');

        // Gudang default: lokasi paling banyak dipakai (biasanya cuma 1, mis. "Gudang Pusat").
        // Dipakai sebagai fallback tampilan kolom Gudang supaya tidak muncul "—".
        $defaultGudang = \App\Models\InventoryItem::whereNotNull('location')->where('location', '!=', '')
            ->groupBy('location')->orderByRaw('COUNT(*) DESC')->limit(1)
            ->pluck('location')->first() ?: 'Gudang Pusat';

        return view('inventory.movements', compact('movements', 'users', 'itemRequests', 'customerNames', 'defaultGudang'));
    }
}
