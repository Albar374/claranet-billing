<?php
namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Vlan;
use Illuminate\Http\Request;

class VlanController extends Controller
{
    public function index(Request $request)
    {
        $query = Vlan::orderBy('vlan_id');

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('vlan_id', 'like', "%{$search}%")
                  ->orWhere('description', 'like', "%{$search}%");
            });
        }

        $vlans = $query->paginate(15)->withQueryString();

        // Jumlah pelanggan per VLAN (customers.vlan menyimpan angka 802.1q = vlans.vlan_id)
        $customerCounts = Customer::whereIn('vlan', $vlans->pluck('vlan_id'))
            ->selectRaw('vlan, COUNT(*) as total')
            ->groupBy('vlan')
            ->pluck('total', 'vlan');

        return view('vlans.index', [
            'vlans'          => $vlans,
            'search'         => $search,
            'customerCounts' => $customerCounts,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'vlan_id'     => 'required|integer|min:1|max:4094|unique:vlans,vlan_id',
            'name'        => 'required|string|max:100',
            'description' => 'nullable|string|max:255',
        ]);
        $data['is_active'] = true;
        Vlan::create($data);
        return redirect()->route('vlans.index')->with('success', 'VLAN berhasil ditambahkan.');
    }

    public function update(Request $request, Vlan $vlan)
    {
        $data = $request->validate([
            'vlan_id'     => 'required|integer|min:1|max:4094|unique:vlans,vlan_id,' . $vlan->id,
            'name'        => 'required|string|max:100',
            'description' => 'nullable|string|max:255',
        ]);
        $vlan->update($data);
        return redirect()->route('vlans.index')->with('success', 'VLAN berhasil diperbarui.');
    }

    public function destroy(Vlan $vlan)
    {
        $vlan->delete();
        return redirect()->route('vlans.index')->with('success', 'VLAN berhasil dihapus.');
    }

    public function bulkAction(Request $request)
    {
        $request->validate([
            'action' => 'required|in:delete,disable,enable',
            'ids'    => 'required|array',
            'ids.*'  => 'integer|exists:vlans,id',
        ]);

        $ids = $request->input('ids');

        match ($request->input('action')) {
            'delete'  => Vlan::whereIn('id', $ids)->delete(),
            'disable' => Vlan::whereIn('id', $ids)->update(['is_active' => false]),
            'enable'  => Vlan::whereIn('id', $ids)->update(['is_active' => true]),
        };

        $labels = ['delete' => 'dihapus', 'disable' => 'dinonaktifkan', 'enable' => 'diaktifkan'];
        return redirect()->route('vlans.index')->with('success', count($ids) . ' VLAN berhasil ' . $labels[$request->input('action')] . '.');
    }
}
