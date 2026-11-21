<?php
namespace App\Http\Controllers;

use App\Models\NetworkRouter;
use App\Models\Pop;
use Illuminate\Http\Request;

class NetworkRouterController extends Controller
{
    public function index()
    {
        $routers = NetworkRouter::with('pop')->withCount('oltDevices')->orderBy('name')->get();
        $pops = Pop::orderBy('name')->get();
        return view('network_routers.index', compact('routers', 'pops'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name'      => 'required|string|max:100',
            'host'      => 'nullable|string|max:100',
            'latitude'  => 'nullable|numeric',
            'longitude' => 'nullable|numeric',
            'pop_id'    => 'nullable|exists:pops,id',
            'notes'     => 'nullable|string',
            'is_active' => 'nullable|boolean',
        ]);
        $data['is_active'] = $request->boolean('is_active', true);
        NetworkRouter::create($data);
        return back()->with('success', 'Router berhasil ditambahkan.');
    }

    public function update(Request $request, NetworkRouter $networkRouter)
    {
        $data = $request->validate([
            'name'      => 'required|string|max:100',
            'host'      => 'nullable|string|max:100',
            'latitude'  => 'nullable|numeric',
            'longitude' => 'nullable|numeric',
            'pop_id'    => 'nullable|exists:pops,id',
            'notes'     => 'nullable|string',
            'is_active' => 'nullable|boolean',
        ]);
        $data['is_active'] = $request->boolean('is_active', true);
        $networkRouter->update($data);
        return back()->with('success', 'Router berhasil diperbarui.');
    }

    public function destroy(NetworkRouter $networkRouter)
    {
        if ($networkRouter->oltDevices()->exists()) {
            return back()->with('error', 'Router masih terhubung ke OLT. Putuskan koneksi terlebih dahulu.');
        }
        $networkRouter->delete();
        return back()->with('success', 'Router dihapus.');
    }
}
