<?php
namespace App\Http\Controllers;

use App\Models\InventoryCategory;
use App\Models\InventoryItem;
use App\Models\InventoryTransaction;
use App\Models\Reseller;
use App\Models\UserItemHolding;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class ResellerGudangController extends Controller
{
    private function reseller(): Reseller
    {
        $r = Reseller::where('user_id', Auth::id())->first();
        abort_unless($r, 403, 'Akun reseller tidak ditemukan.');
        return $r;
    }

    private function baseItems(int $resellerId)
    {
        return InventoryItem::where('reseller_id', $resellerId);
    }

    // ── Dashboard ──────────────────────────────────────────────────────────

    public function dashboard()
    {
        $r = $this->reseller();

        $itemIds = $this->baseItems($r->id)->pluck('id');

        $stats = [
            'total_items' => $this->baseItems($r->id)->count(),
            'low_stock'   => $this->baseItems($r->id)->active()->lowStock()->count(),
            'holdings'    => UserItemHolding::whereIn('inventory_item_id', $itemIds)->sum('qty'),
        ];

        $lowStock = $this->baseItems($r->id)->active()->lowStock()->with('category')->orderBy('stock_current')->take(5)->get();

        $recent = InventoryTransaction::with(['item', 'creator'])
            ->whereIn('inventory_item_id', $itemIds)
            ->latest()->take(8)->get();

        return view('reseller_portal.gudang.dashboard', compact('r', 'stats', 'lowStock', 'recent'));
    }

    // ── Kategori ──────────────────────────────────────────────────────────

    public function kategoriIndex()
    {
        $r          = $this->reseller();
        $categories = InventoryCategory::where('reseller_id', $r->id)
                        ->withCount('items')->orderBy('name')->get();
        return view('reseller_portal.gudang.kategori', compact('r', 'categories'));
    }

    public function kategoriStore(Request $request)
    {
        $r = $this->reseller();
        $data = $request->validate([
            'name'        => 'required|string|max:100',
            'description' => 'nullable|string|max:255',
            'color'       => 'nullable|string|max:7',
        ]);
        $data['reseller_id'] = $r->id;
        $data['is_active']   = true;
        InventoryCategory::create($data);
        return back()->with('success', 'Kategori berhasil ditambahkan.');
    }

    public function kategoriUpdate(Request $request, InventoryCategory $category)
    {
        $r = $this->reseller();
        abort_if($category->reseller_id !== $r->id, 403);
        $data = $request->validate([
            'name'        => 'required|string|max:100',
            'description' => 'nullable|string|max:255',
            'color'       => 'nullable|string|max:7',
            'is_active'   => 'boolean',
        ]);
        $category->update($data);
        return back()->with('success', 'Kategori berhasil diperbarui.');
    }

    public function kategoriDestroy(InventoryCategory $category)
    {
        $r = $this->reseller();
        abort_if($category->reseller_id !== $r->id, 403);
        if ($category->items()->count() > 0) {
            return back()->with('error', 'Kategori tidak bisa dihapus karena masih memiliki barang.');
        }
        $category->delete();
        return back()->with('success', 'Kategori berhasil dihapus.');
    }

    // ── Barang ────────────────────────────────────────────────────────────

    public function barangIndex(Request $request)
    {
        $r = $this->reseller();

        $q = $this->baseItems($r->id)->with('category');

        if ($search = $request->input('q')) {
            $q->where(function ($w) use ($search) {
                $w->where('name', 'like', "%{$search}%")
                  ->orWhere('code', 'like', "%{$search}%");
            });
        }
        if ($cat = $request->input('category_id')) {
            $q->where('inventory_category_id', $cat);
        }
        // Filter "Stok Menipis" (sama dengan widget dashboard gudang)
        if ($request->input('stock') === 'low') {
            $q->active()->lowStock();
        }

        $items      = $q->orderBy('name')->paginate(20)->withQueryString();
        $categories = InventoryCategory::where('reseller_id', $r->id)->orderBy('name')->get();

        return view('reseller_portal.gudang.barang', compact('r', 'items', 'categories'));
    }

    public function barangStore(Request $request)
    {
        $r = $this->reseller();
        $data = $request->validate([
            'inventory_category_id' => ['nullable', \Illuminate\Validation\Rule::exists('inventory_categories', 'id')->where('reseller_id', $r->id)],
            'name'          => 'required|string|max:150',
            'description'   => 'nullable|string|max:500',
            'unit'          => 'nullable|string|max:20',
            'cost_price'    => 'nullable|numeric|min:0',
            'sell_price'    => 'nullable|numeric|min:0',
            'stock_current' => 'required|integer|min:0',
            'stock_minimum' => 'required|integer|min:0',
            'location'      => 'nullable|string|max:100',
        ]);
        $data['reseller_id'] = $r->id;
        $data['code']        = InventoryItem::generateCode();
        $data['is_active']   = true;

        DB::beginTransaction();
        $item = InventoryItem::create($data);
        if ($item->stock_current > 0) {
            InventoryTransaction::create([
                'reference_number'  => InventoryTransaction::generateRef(),
                'inventory_item_id' => $item->id,
                'type'              => 'in',
                'quantity'          => $item->stock_current,
                'stock_before'      => 0,
                'stock_after'       => $item->stock_current,
                'reason'            => 'Stok awal saat barang ditambahkan',
                'created_by'        => Auth::id(),
            ]);
        }
        DB::commit();

        return back()->with('success', "Barang *{$item->name}* berhasil ditambahkan.");
    }

    public function barangUpdate(Request $request, InventoryItem $item)
    {
        $r = $this->reseller();
        abort_if($item->reseller_id !== $r->id, 403);

        $data = $request->validate([
            'inventory_category_id' => ['nullable', \Illuminate\Validation\Rule::exists('inventory_categories', 'id')->where('reseller_id', $r->id)],
            'name'          => 'required|string|max:150',
            'description'   => 'nullable|string|max:500',
            'unit'          => 'nullable|string|max:20',
            'cost_price'    => 'nullable|numeric|min:0',
            'sell_price'    => 'nullable|numeric|min:0',
            'stock_minimum' => 'required|integer|min:0',
            'location'      => 'nullable|string|max:100',
            'is_active'     => 'boolean',
        ]);
        $item->update($data);
        return back()->with('success', 'Data barang berhasil diperbarui.');
    }

    public function barangDestroy(InventoryItem $item)
    {
        $r = $this->reseller();
        abort_if($item->reseller_id !== $r->id, 403);
        if ($item->stock_current > 0) {
            return back()->with('error', 'Barang tidak bisa dihapus karena masih ada stok. Sesuaikan stok ke 0 terlebih dahulu.');
        }
        $item->delete();
        return back()->with('success', 'Barang berhasil dihapus.');
    }

    public function barangDetail(InventoryItem $item)
    {
        $r = $this->reseller();
        abort_if($item->reseller_id !== $r->id, 403);
        $item->load('category');
        $movements = InventoryTransaction::with(['creator'])
            ->where('inventory_item_id', $item->id)
            ->latest()->paginate(15);
        $holdings = UserItemHolding::with('user')
            ->where('inventory_item_id', $item->id)
            ->where('qty', '>', 0)->get();
        return view('reseller_portal.gudang.barang-detail', compact('r', 'item', 'movements', 'holdings'));
    }

    public function barangAdjust(Request $request, InventoryItem $item)
    {
        $r = $this->reseller();
        abort_if($item->reseller_id !== $r->id, 403);

        $data = $request->validate([
            'type'     => 'required|in:in,out,adjustment,damaged',
            'quantity' => 'required|integer|min:1',
            'reason'   => 'required|string|max:255',
            'sn'       => 'nullable|string|max:100',
        ]);

        $before = $item->stock_current;
        $after  = match($data['type']) {
            'in'         => $before + $data['quantity'],
            'out','damaged' => max(0, $before - $data['quantity']),
            'adjustment' => $data['quantity'],
        };
        $qty = $data['type'] === 'adjustment' ? abs($after - $before) : $data['quantity'];

        DB::beginTransaction();
        $item->update(['stock_current' => $after]);
        InventoryTransaction::create([
            'reference_number'  => InventoryTransaction::generateRef(),
            'inventory_item_id' => $item->id,
            'type'              => $data['type'],
            'quantity'          => $qty,
            'stock_before'      => $before,
            'stock_after'       => $after,
            'reason'            => $data['reason'],
            'sn'                => $data['sn'] ?? null,
            'created_by'        => Auth::id(),
        ]);
        DB::commit();

        return back()->with('success', 'Stok berhasil disesuaikan.');
    }

    // ── Stok Teknisi ──────────────────────────────────────────────────────

    public function stokTeknisi()
    {
        $r       = $this->reseller();
        $itemIds = $this->baseItems($r->id)->pluck('id');
        $teknisi = $r->teknisi()->orderBy('name')->get(['users.id', 'users.name']);

        $holdings = UserItemHolding::with(['item.category', 'user'])
            ->whereIn('inventory_item_id', $itemIds)
            ->whereIn('user_id', $teknisi->pluck('id'))
            ->where('qty', '>', 0)
            ->get()
            ->groupBy('user_id');

        return view('reseller_portal.gudang.stok-teknisi', compact('r', 'teknisi', 'holdings'));
    }

    // ── Riwayat ──────────────────────────────────────────────────────────

    public function riwayat(Request $request)
    {
        $r       = $this->reseller();
        $itemIds = $this->baseItems($r->id)->pluck('id');

        $q = InventoryTransaction::with(['item', 'creator'])
            ->whereIn('inventory_item_id', $itemIds);

        if ($search = $request->input('q')) {
            $q->whereHas('item', fn($w) => $w->where('name', 'like', "%{$search}%")
                ->orWhere('code', 'like', "%{$search}%"));
        }
        if ($type = $request->input('type')) {
            $q->where('type', $type);
        }

        $transactions = $q->latest()->paginate(20)->withQueryString();
        return view('reseller_portal.gudang.riwayat', compact('r', 'transactions'));
    }

    // ── Penugasan ke Teknisi ───────────────────────────────────────────────

    public function serahkanTeknisi(Request $request)
    {
        $r = $this->reseller();

        $data = $request->validate([
            'inventory_item_id' => ['required', \Illuminate\Validation\Rule::exists('inventory_items', 'id')->where('reseller_id', $r->id)],
            'user_id'           => ['required', \Illuminate\Validation\Rule::exists('reseller_teknisi', 'user_id')->where('reseller_id', $r->id)],
            'quantity'          => 'required|integer|min:1',
            'sn'                => 'nullable|string|max:100',
            'notes'             => 'nullable|string|max:255',
        ]);

        $qty = (int) $data['quantity'];

        // Kunci baris barang agar dua penyerahan bersamaan tidak membuat stok minus.
        $item = DB::transaction(function () use ($data, $r, $qty) {
            $item = InventoryItem::whereKey($data['inventory_item_id'])->lockForUpdate()->first();
            abort_if(!$item || (int) $item->reseller_id !== (int) $r->id, 403);

            if ($item->stock_current < $qty) {
                return null;
            }

            $before = $item->stock_current;
            $after  = $before - $qty;
            $item->update(['stock_current' => $after]);

            InventoryTransaction::create([
                'reference_number'  => InventoryTransaction::generateRef(),
                'inventory_item_id' => $item->id,
                'type'              => 'out',
                'quantity'          => $qty,
                'stock_before'      => $before,
                'stock_after'       => $after,
                'reason'            => 'Serah terima ke teknisi',
                'related_type'      => \App\Models\User::class,
                'related_id'        => $data['user_id'],
                'sn'                => $data['sn'] ?? null,
                'notes'             => $data['notes'] ?? null,
                'created_by'        => Auth::id(),
            ]);

            $holding = UserItemHolding::where('user_id', $data['user_id'])
                ->where('inventory_item_id', $item->id)->lockForUpdate()->first()
                ?? new UserItemHolding(['user_id' => $data['user_id'], 'inventory_item_id' => $item->id]);
            $holding->qty = ($holding->qty ?? 0) + $qty;
            $holding->save();

            return $item;
        });

        if (!$item) {
            return back()->with('error', 'Stok tidak mencukupi.');
        }

        $this->notifyTeknisiStock($r, (int) $data['user_id'], $item, $qty, true);

        return back()->with('success', 'Barang berhasil diserahkan ke teknisi.');
    }

    public function tarikDariTeknisi(Request $request)
    {
        $r = $this->reseller();

        $data = $request->validate([
            'inventory_item_id' => ['required', \Illuminate\Validation\Rule::exists('inventory_items', 'id')->where('reseller_id', $r->id)],
            'user_id'           => ['required', \Illuminate\Validation\Rule::exists('reseller_teknisi', 'user_id')->where('reseller_id', $r->id)],
            'quantity'          => 'required|integer|min:1',
            'notes'             => 'nullable|string|max:255',
        ]);

        $qty = (int) $data['quantity'];

        $item = DB::transaction(function () use ($data, $r, $qty) {
            $item = InventoryItem::whereKey($data['inventory_item_id'])->lockForUpdate()->first();
            abort_if(!$item || (int) $item->reseller_id !== (int) $r->id, 403);

            $holding = UserItemHolding::where('user_id', $data['user_id'])
                ->where('inventory_item_id', $item->id)->lockForUpdate()->first();

            if (!$holding || $holding->qty < $qty) {
                return null;
            }

            $before = $item->stock_current;
            $after  = $before + $qty;
            $item->update(['stock_current' => $after]);

            InventoryTransaction::create([
                'reference_number'  => InventoryTransaction::generateRef(),
                'inventory_item_id' => $item->id,
                'type'              => 'in',
                'quantity'          => $qty,
                'stock_before'      => $before,
                'stock_after'       => $after,
                'reason'            => 'Penarikan dari teknisi',
                'related_type'      => \App\Models\User::class,
                'related_id'        => $data['user_id'],
                'notes'             => $data['notes'] ?? null,
                'created_by'        => Auth::id(),
            ]);

            $holding->qty -= $qty;
            $holding->qty > 0 ? $holding->save() : $holding->delete();

            return $item;
        });

        if (!$item) {
            return back()->with('error', 'Jumlah melebihi stok yang dipegang teknisi.');
        }

        $this->notifyTeknisiStock($r, (int) $data['user_id'], $item, $qty, false);

        return back()->with('success', 'Barang berhasil ditarik dari teknisi.');
    }

    /** Kabari teknisi mitra (in-app + aplikasi staf) — kegagalan notif tidak membatalkan stok. */
    private function notifyTeknisiStock(Reseller $r, int $userId, InventoryItem $item, int $qty, bool $handover): void
    {
        try {
            $url = \Illuminate\Support\Facades\Route::has('teknisi.my-items') ? route('teknisi.my-items') : '#';
            app(\App\Services\AppNotificationService::class)
                ->notifyResellerTeknisiStock($r->id, $userId, $item->name, $qty, $handover, $url);
        } catch (\Throwable $e) {
            \Log::warning('Notif stok teknisi mitra gagal: ' . $e->getMessage(), ['reseller_id' => $r->id, 'user_id' => $userId]);
        }
    }
}
