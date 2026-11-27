<?php

namespace App\Http\Controllers\Features;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\DeveloperRoleContextService;
use App\Support\Features\Inventory\LowStock;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Inventaris → Stok Menipis: daftar barang di bawah minimum, draft pembelian, tandai diterima, pengaturan.
 * Permission: inventory.low-stock (lihat, via menu.access), aksi tulis inventory.low-stock.edit.
 */
class LowStockController extends Controller
{
    private function canEdit(): bool
    {
        $u = auth()->user();
        if (!$u) return false;
        $ctx = app(DeveloperRoleContextService::class);
        if ($ctx->canUseDeveloperBypass($u) || $u->hasRole('Administrator')) return true;
        return $ctx->canAccessPermission($u, 'inventory.low-stock.edit');
    }

    private function authorizeEdit(): void
    {
        abort_unless($this->canEdit(), 403, 'Anda hanya memiliki akses lihat pada menu ini.');
    }

    private function guard()
    {
        if (!LowStock::enabled()) return redirect()->route('inventory.index')->with('error', 'Fitur Stok Menipis nonaktif (setting inventory_lowstock_enabled).');
        if (!LowStock::ready()) return redirect()->route('inventory.index')->with('error', 'Tabel draft pembelian belum ada. Jalankan php artisan migrate.');
        return null;
    }

    public function index()
    {
        $canEdit = $this->canEdit();
        $enabled = LowStock::enabled();
        $ready = LowStock::ready();
        $items = $enabled ? LowStock::items() : collect();
        $drafts = $ready
            ? DB::connection(LowStock::CONN)->table('purchase_drafts as d')
                ->leftJoin('purchase_draft_items as i', 'i.purchase_draft_id', '=', 'd.id')
                ->groupBy('d.id', 'd.number', 'd.status', 'd.supplier_name', 'd.created_at')
                ->orderByDesc('d.id')->limit(20)
                ->get(['d.id', 'd.number', 'd.status', 'd.supplier_name', 'd.created_at',
                    DB::raw('COUNT(i.id) as items_count'), DB::raw('COALESCE(SUM(i.qty * i.unit_price),0) as total')])
            : collect();
        $settings = [
            'enabled'    => $enabled,
            'multiplier' => LowStock::multiplier(),
            'wa'         => (string) setting('inventory_lowstock_wa', ''),
        ];
        return view('features.low-stock.index', compact('items', 'drafts', 'settings', 'canEdit', 'ready'));
    }

    public function storeDraft(Request $request)
    {
        $this->authorizeEdit();
        if ($r = $this->guard()) return $r;
        $data = $request->validate([
            'item_ids'      => 'required|array|min:1',
            'item_ids.*'    => 'integer',
            'qty'           => 'nullable|array',
            'qty.*'         => 'nullable|integer|min:0|max:1000000',
            'supplier_name' => 'nullable|string|max:255',
            'notes'         => 'nullable|string|max:2000',
        ], ['item_ids.required' => 'Pilih minimal satu barang.']);

        $id = LowStock::createDraft($data['item_ids'], $data['qty'] ?? [], auth()->id(), $data['supplier_name'] ?? null, $data['notes'] ?? null);
        if (!$id) return back()->with('error', 'Tidak ada barang valid yang dipilih.');
        return redirect()->route('inventory.low-stock.drafts.show', $id)->with('success', 'Draft pembelian dibuat.');
    }

    public function showDraft(int $draft)
    {
        if ($r = $this->guard()) return $r;
        $d = LowStock::draft($draft);
        abort_unless($d, 404);
        $rows = LowStock::draftItems($draft);
        $canEdit = $this->canEdit();
        $creator = $d->created_by ? \App\Models\User::find($d->created_by)?->name : null;
        $view = request()->boolean('print') ? 'features.low-stock.draft-print' : 'features.low-stock.draft';
        return view($view, compact('d', 'rows', 'canEdit', 'creator'));
    }

    /** status=ordered|cancelled|received (received → tambah stok bila aman). */
    public function updateDraft(Request $request, int $draft)
    {
        $this->authorizeEdit();
        if ($r = $this->guard()) return $r;
        $data = $request->validate([
            'status'     => 'required|in:ordered,cancelled,received',
            'received'   => 'nullable|array',
            'received.*' => 'nullable|integer|min:0|max:1000000',
        ]);

        if ($data['status'] === 'received') {
            $res = LowStock::receive($draft, $data['received'] ?? [], auth()->id());
            if ($res === null) return back()->with('error', 'Draft tidak bisa ditandai diterima.');
            $msg = "Draft ditandai diterima. Stok otomatis ditambah untuk {$res['added']} barang.";
            if ($res['manual']) $msg .= " {$res['manual']} barang perlu diinput manual lewat Barang Masuk (lihat catatan).";
            return back()->with('success', $msg);
        }
        if (!LowStock::setStatus($draft, $data['status'])) return back()->with('error', 'Status draft tidak bisa diubah.');
        return back()->with('success', $data['status'] === 'ordered' ? 'Draft ditandai sudah dipesan.' : 'Draft dibatalkan.');
    }

    public function updateSettings(Request $request)
    {
        $this->authorizeEdit();
        $data = $request->validate([
            'inventory_lowstock_enabled'   => 'nullable|boolean',
            'inventory_reorder_multiplier' => 'required|numeric|min:1|max:20',
            'inventory_lowstock_wa'        => 'nullable|string|max:500',
        ]);
        Setting::set('inventory_lowstock_enabled', $request->boolean('inventory_lowstock_enabled') ? '1' : '0', '', 'boolean', 'inventory');
        Setting::set('inventory_reorder_multiplier', (string) (float) $data['inventory_reorder_multiplier'], '', 'text', 'inventory');
        Setting::set('inventory_lowstock_wa', trim((string) ($data['inventory_lowstock_wa'] ?? '')), '', 'text', 'inventory');
        return back()->with('success', 'Pengaturan Stok Menipis disimpan.');
    }
}
