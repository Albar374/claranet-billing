<?php
namespace App\Http\Controllers;

use App\Models\RepairType;
use Illuminate\Http\Request;

class RepairTypeController extends Controller
{
    public function index()
    {
        $items = RepairType::orderBy('name')->get();
        return view('repair-types.index', compact('items'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name'           => 'required|string|max:100|unique:repair_types,name',
            'description'    => 'nullable|string|max:500',
            'is_device_swap' => 'nullable|boolean',
            'is_active'      => 'nullable|boolean',
            'points'         => 'nullable|integer|min:0|max:999',
        ]);
        $data['is_device_swap'] = $request->boolean('is_device_swap');
        $data['is_active']      = $request->boolean('is_active', true);
        $data['points']         = (int) ($data['points'] ?? 0);

        RepairType::create($data);
        return redirect()->route('repair-types.index')->with('success', "Jenis perbaikan '{$data['name']}' ditambahkan.");
    }

    public function update(Request $request, RepairType $repairType)
    {
        $data = $request->validate([
            'name'           => 'required|string|max:100|unique:repair_types,name,' . $repairType->id,
            'description'    => 'nullable|string|max:500',
            'is_device_swap' => 'nullable|boolean',
            'is_active'      => 'nullable|boolean',
            'points'         => 'nullable|integer|min:0|max:999',
        ]);
        $data['is_device_swap'] = $request->boolean('is_device_swap');
        $data['is_active']      = $request->boolean('is_active', true);
        $data['points']         = (int) ($data['points'] ?? 0);

        $repairType->update($data);
        return redirect()->route('repair-types.index')->with('success', 'Jenis perbaikan diperbarui.');
    }

    public function destroy(RepairType $repairType)
    {
        if (\App\Models\Ticket::where('repair_type_id', $repairType->id)->exists()) {
            return back()->with('error', 'Tidak bisa dihapus karena sudah dipakai di tiket.');
        }
        $repairType->delete();
        return redirect()->route('repair-types.index')->with('success', 'Jenis perbaikan dihapus.');
    }
}
