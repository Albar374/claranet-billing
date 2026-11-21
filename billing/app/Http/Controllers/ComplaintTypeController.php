<?php

namespace App\Http\Controllers;

use App\Models\ComplaintType;
use Illuminate\Http\Request;

class ComplaintTypeController extends Controller
{
    public function index()
    {
        $types = ComplaintType::orderBy('name')->get();
        return view('complaint_types.index', compact('types'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name'        => 'required|string|max:100|unique:complaint_types,name',
            'color'       => 'required|string|max:50',
            'description' => 'nullable|string',
        ]);
        $data['is_active']   = true;
        $data['show_in_app'] = $request->boolean('show_in_app', true);
        ComplaintType::create($data);
        return back()->with('success', "Jenis gangguan \"{$data['name']}\" berhasil ditambahkan.");
    }

    public function update(Request $request, ComplaintType $complaintType)
    {
        $data = $request->validate([
            'name'        => 'required|string|max:100|unique:complaint_types,name,' . $complaintType->id,
            'color'       => 'required|string|max:50',
            'description' => 'nullable|string',
        ]);
        $data['show_in_app'] = $request->boolean('show_in_app', true);
        $complaintType->update($data);
        return back()->with('success', "Jenis gangguan \"{$data['name']}\" berhasil diperbarui.");
    }

    public function toggle(ComplaintType $complaintType)
    {
        $complaintType->update(['is_active' => !$complaintType->is_active]);
        $state = $complaintType->is_active ? 'diaktifkan' : 'dinonaktifkan';
        return back()->with('success', "Jenis gangguan \"{$complaintType->name}\" {$state}.");
    }

    public function toggleApp(ComplaintType $complaintType)
    {
        $complaintType->update(['show_in_app' => !$complaintType->show_in_app]);
        $state = $complaintType->show_in_app ? 'ditampilkan di aplikasi' : 'disembunyikan dari aplikasi';
        return back()->with('success', "Jenis gangguan \"{$complaintType->name}\" {$state}.");
    }

    public function destroy(ComplaintType $complaintType)
    {
        $name = $complaintType->name;
        $complaintType->delete();
        return back()->with('success', "Jenis gangguan \"{$name}\" berhasil dihapus.");
    }
}
