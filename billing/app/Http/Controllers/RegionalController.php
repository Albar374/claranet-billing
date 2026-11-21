<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Package;
use App\Models\Regional;
use Illuminate\Http\Request;

class RegionalController extends Controller
{
    /** Daftar Regional: tabel regional + jumlah paket & pelanggan. */
    public function index(Request $request)
    {
        $q = Regional::withCount(['packages', 'customers']);

        if ($search = trim((string) $request->input('q', ''))) {
            $q->where(function ($w) use ($search) {
                $w->where('name', 'like', "%{$search}%")
                  ->orWhere('code', 'like', "%{$search}%")
                  ->orWhere('description', 'like', "%{$search}%");
            });
        }
        if (($status = $request->input('status')) !== null && $status !== '') {
            $q->where('is_active', $status === 'active' ? 1 : 0);
        }

        $perPage   = in_array((int) $request->input('per_page'), [10, 15, 25, 50, 100]) ? (int) $request->input('per_page') : 15;
        $regionals = $q->orderBy('name')->paginate($perPage)->withQueryString();

        return view('regional.index', compact('regionals', 'search', 'perPage'));
    }

    public function store(Request $request)
    {
        $data = $this->validateData($request);
        $data['is_active'] = $request->boolean('is_active', true);
        $regional = Regional::create($data);

        return redirect()->route('regionals.index')
            ->with('success', "Regional {$regional->name} berhasil ditambahkan.");
    }

    public function update(Request $request, Regional $regional)
    {
        $data = $this->validateData($request, $regional->id);
        $data['is_active'] = $request->boolean('is_active', true);
        $regional->update($data);

        return redirect()->route('regionals.index')
            ->with('success', "Regional {$regional->name} berhasil diperbarui.");
    }

    public function destroy(Regional $regional)
    {
        // Lepas paket & pelanggan dari regional sebelum hapus (regional_id jadi null).
        Package::where('regional_id', $regional->id)->update(['regional_id' => null]);
        Customer::where('regional_id', $regional->id)->update(['regional_id' => null]);
        $name = $regional->name;
        $regional->delete();

        return redirect()->route('regionals.index')
            ->with('success', "Regional {$name} berhasil dihapus.");
    }

    private function validateData(Request $request, ?int $ignoreId = null): array
    {
        return $request->validate([
            'name'        => 'required|string|max:150',
            'code'        => 'nullable|string|max:50',
            'description' => 'nullable|string|max:500',
        ], [
            'name.required' => 'Nama regional wajib diisi.',
        ]);
    }
}
