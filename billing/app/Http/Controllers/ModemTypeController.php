<?php
namespace App\Http\Controllers;

use App\Models\ModemType;
use Illuminate\Http\Request;

class ModemTypeController extends Controller
{
    public function index()
    {
        $modemTypes = ModemType::orderBy('brand')->orderBy('model')->get();
        return view('modem_types.index', compact('modemTypes'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'brand'       => 'required|string|max:100',
            'model'       => 'required|string|max:100',
            'category'    => 'required|in:ONT,CPE,Router,CATV',
            'description' => 'nullable|string',
        ]);
        $data['is_active'] = true;
        ModemType::create($data);

        return redirect()->route('modem-types.index')->with('success', 'Jenis modem berhasil ditambahkan.');
    }

    public function update(Request $request, ModemType $modemType)
    {
        $data = $request->validate([
            'brand'       => 'required|string|max:100',
            'model'       => 'required|string|max:100',
            'category'    => 'required|in:ONT,CPE,Router,CATV',
            'description' => 'nullable|string',
            'is_active'   => 'boolean',
        ]);
        $data['is_active'] = $request->boolean('is_active');
        $modemType->update($data);

        return redirect()->route('modem-types.index')->with('success', 'Jenis modem berhasil diperbarui.');
    }

    public function destroy(ModemType $modemType)
    {
        if ($modemType->customers()->count() > 0) {
            return redirect()->route('modem-types.index')
                ->with('error', 'Tidak bisa menghapus: jenis modem ini digunakan oleh ' . $modemType->customers()->count() . ' pelanggan.');
        }
        $modemType->delete();
        return redirect()->route('modem-types.index')->with('success', 'Jenis modem dihapus.');
    }
}
