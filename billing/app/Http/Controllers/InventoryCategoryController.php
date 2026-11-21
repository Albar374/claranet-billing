<?php
namespace App\Http\Controllers;

use App\Models\InventoryCategory;
use Illuminate\Http\Request;

class InventoryCategoryController extends Controller
{
    public function index(Request $request)
    {
        $q = InventoryCategory::withCount('items');
        if ($request->search) {
            $q->where('name', 'like', "%{$request->search}%");
        }
        $perPage     = in_array((int) $request->per_page, [10, 25, 50, 100]) ? (int) $request->per_page : 10;
        $categories  = $q->orderBy('name')->paginate($perPage)->withQueryString();
        return view('inventory.categories.index', compact('categories'));
    }

    public function bulkAction(Request $request)
    {
        $ids    = $request->input('ids', []);
        $action = $request->input('action');
        if (empty($ids)) return back()->with('error', 'Tidak ada data dipilih.');

        switch ($action) {
            case 'delete':
                $cats    = InventoryCategory::withCount('items')->whereIn('id', $ids)->get();
                $deleted = 0;
                $skipped = [];
                foreach ($cats as $cat) {
                    if ($cat->items_count > 0) {
                        $skipped[] = "\"{$cat->name}\" ({$cat->items_count} barang)";
                        continue;
                    }
                    $cat->delete();
                    $deleted++;
                }
                $msg = $deleted > 0 ? "{$deleted} kategori berhasil dihapus." : '';
                if ($skipped) {
                    $msg .= ($msg ? ' ' : '') . 'Dilewati: ' . implode(', ', $skipped) . ' — masih memiliki barang.';
                    return back()->with($deleted > 0 ? 'success' : 'error', trim($msg));
                }
                return back()->with('success', trim($msg));
            case 'disable':
                InventoryCategory::whereIn('id', $ids)->update(['is_active' => false]);
                return back()->with('success', count($ids) . ' kategori dinonaktifkan.');
            case 'enable':
                InventoryCategory::whereIn('id', $ids)->update(['is_active' => true]);
                return back()->with('success', count($ids) . ' kategori diaktifkan.');
        }
        return back()->with('error', 'Aksi tidak valid.');
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name'        => 'required|string|max:100',
            'description' => 'nullable|string|max:500',
            'color'       => 'nullable|string|regex:/^#[0-9A-Fa-f]{6}$/',
            'is_active'   => 'boolean',
        ]);
        $data['is_active'] = $request->boolean('is_active', true);
        InventoryCategory::create($data);
        return redirect()->route('inventory-categories.index')->with('success', 'Kategori berhasil ditambahkan.');
    }

    // Parameter route resource = {inventory_category}; nama param harus sama, kalau tidak
    // model tidak ter-bind (instance kosong) sehingga update tidak tersimpan.
    public function update(Request $request, $inventory_category)
    {
        $category = InventoryCategory::findOrFail($inventory_category);
        $data = $request->validate([
            'name'        => 'required|string|max:100',
            'description' => 'nullable|string|max:500',
            'color'       => 'nullable|string|regex:/^#[0-9A-Fa-f]{6}$/',
            'is_active'   => 'boolean',
        ]);
        $data['is_active'] = $request->boolean('is_active', true);
        $category->update($data);
        return redirect()->route('inventory-categories.index')->with('success', 'Kategori berhasil diperbarui.');
    }

    public function destroy(Request $request, $id)
    {
        $category  = InventoryCategory::findOrFail($id);
        $itemCount = $category->items()->count();

        if ($itemCount > 0) {
            return redirect()->route('inventory-categories.index')
                ->with('error', "Kategori \"{$category->name}\" tidak bisa dihapus karena masih memiliki {$itemCount} barang. Hapus atau pindahkan barang terlebih dahulu.");
        }

        $category->delete();
        return redirect()->route('inventory-categories.index')
            ->with('success', "Kategori \"{$category->name}\" berhasil dihapus.");
    }
}
