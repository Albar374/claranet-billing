<?php
namespace App\Http\Controllers;

use App\Models\InventoryUnit;
use Illuminate\Http\Request;

class InventoryUnitController extends Controller
{
    public function index(Request $request)
    {
        $perPage = in_array((int) $request->per_page, [10, 20, 50, 100]) ? (int) $request->per_page : 10;
        $query   = InventoryUnit::orderBy('name');
        if ($request->filled('search')) {
            $s = $request->search;
            $query->where(function ($q) use ($s) {
                $q->where('name', 'like', "%$s%")
                  ->orWhere('description', 'like', "%$s%");
            });
        }
        $units = $query->paginate($perPage)->withQueryString();
        return view('inventory.units.index', compact('units', 'perPage'));
    }

    public function bulkAction(Request $request)
    {
        $data   = $request->validate([
            'action' => 'required|in:enable,disable,delete',
            'ids'    => 'required|array',
            'ids.*'  => 'integer',
        ]);
        $ids    = $data['ids'];
        $count  = count($ids);

        match ($data['action']) {
            'enable'  => InventoryUnit::whereIn('id', $ids)->update(['is_active' => true]),
            'disable' => InventoryUnit::whereIn('id', $ids)->update(['is_active' => false]),
            'delete'  => InventoryUnit::whereIn('id', $ids)->delete(),
        };

        $label = match ($data['action']) {
            'enable'  => "$count satuan berhasil diaktifkan.",
            'disable' => "$count satuan berhasil dinonaktifkan.",
            'delete'  => "$count satuan berhasil dihapus.",
        };

        return redirect()->route('inventory-units.index')->with('success', $label);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name'        => 'required|string|max:50|unique:inventory_units,name',
            'description' => 'nullable|string|max:200',
            'is_active'   => 'boolean',
        ]);
        $data['is_active'] = $request->boolean('is_active', true);
        InventoryUnit::create($data);
        return redirect()->route('inventory-units.index')->with('success', 'Satuan berhasil ditambahkan.');
    }

    public function update(Request $request, InventoryUnit $inventoryUnit)
    {
        $data = $request->validate([
            'name'        => 'required|string|max:50|unique:inventory_units,name,' . $inventoryUnit->id,
            'description' => 'nullable|string|max:200',
            'is_active'   => 'boolean',
        ]);
        $data['is_active'] = $request->boolean('is_active', true);
        $inventoryUnit->update($data);
        return redirect()->route('inventory-units.index')->with('success', 'Satuan berhasil diperbarui.');
    }

    public function destroy(InventoryUnit $inventoryUnit)
    {
        $inventoryUnit->delete();
        return redirect()->route('inventory-units.index')->with('success', 'Satuan berhasil dihapus.');
    }
}
