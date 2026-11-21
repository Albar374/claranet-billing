<?php

namespace App\Http\Controllers;

use App\Models\Addon;
use Illuminate\Http\Request;

class AddonController extends Controller
{
    public function index()
    {
        $addons = Addon::orderBy('sort_order')->orderBy('name')->get();
        return view('settings.addons.index', compact('addons'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name'        => 'required|string|max:255',
            'description' => 'nullable|string|max:500',
            'price'       => 'required|numeric|min:0',
            'is_active'   => 'nullable|boolean',
            'sort_order'  => 'nullable|integer|min:0',
        ]);

        $data['is_active']  = !empty($data['is_active']);
        $data['sort_order'] = $data['sort_order'] ?? 0;

        Addon::create($data);

        return back()->with('success', 'Addon berhasil ditambahkan.');
    }

    public function update(Request $request, Addon $addon)
    {
        $data = $request->validate([
            'name'        => 'required|string|max:255',
            'description' => 'nullable|string|max:500',
            'price'       => 'required|numeric|min:0',
            'is_active'   => 'nullable|boolean',
            'sort_order'  => 'nullable|integer|min:0',
        ]);

        $data['is_active']  = !empty($data['is_active']);
        $data['sort_order'] = $data['sort_order'] ?? 0;

        $addon->update($data);

        return back()->with('success', 'Addon berhasil diperbarui.');
    }

    public function destroy(Addon $addon)
    {
        $addon->delete();
        return back()->with('success', 'Addon berhasil dihapus.');
    }
}
