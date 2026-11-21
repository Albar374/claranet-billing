<?php
namespace App\Http\Controllers;

use App\Models\Pop;
use Illuminate\Http\Request;

class PopController extends Controller
{
    public function index()
    {
        $pops = Pop::withCount('routers')->orderBy('name')->get();
        return view('pops.index', compact('pops'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name'      => 'required|string|max:100',
            'address'   => 'nullable|string|max:255',
            'latitude'  => 'nullable|numeric',
            'longitude' => 'nullable|numeric',
            'notes'     => 'nullable|string',
            'is_active' => 'nullable|boolean',
        ]);
        $data['is_active'] = $request->boolean('is_active', true);
        Pop::create($data);
        return back()->with('success', 'POP berhasil ditambahkan.');
    }

    public function update(Request $request, Pop $pop)
    {
        $data = $request->validate([
            'name'      => 'required|string|max:100',
            'address'   => 'nullable|string|max:255',
            'latitude'  => 'nullable|numeric',
            'longitude' => 'nullable|numeric',
            'notes'     => 'nullable|string',
            'is_active' => 'nullable|boolean',
        ]);
        $data['is_active'] = $request->boolean('is_active', true);
        $pop->update($data);
        return back()->with('success', 'POP berhasil diperbarui.');
    }

    public function destroy(Pop $pop)
    {
        if ($pop->routers()->exists()) {
            return back()->with('error', 'POP masih memiliki router. Hapus router terlebih dahulu.');
        }
        $pop->delete();
        return back()->with('success', 'POP dihapus.');
    }
}
