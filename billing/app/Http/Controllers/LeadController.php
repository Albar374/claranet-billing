<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\DetectsCustomerDuplicates;
use App\Models\InstallationRequest;
use App\Models\Package;
use App\Models\SalesLead;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Lead Management sisi ADMIN — melihat SEMUA lead dari semua sales
 * (default: yang belum jadi request pemasangan) dan menambah lead sendiri.
 * SalesLead di-pin ke DB A (shared) → satu sumber untuk kedua perusahaan.
 */
class LeadController extends Controller
{
    use DetectsCustomerDuplicates;

    public function index(Request $request)
    {
        $search  = $request->input('q');
        $status  = $request->input('status');
        $salesId = $request->input('sales_id');

        $q = SalesLead::with(['package', 'creator'])->latest();
        if ($search) {
            $q->where(function ($w) use ($search) {
                $w->where('name', 'like', "%{$search}%")
                  ->orWhere('whatsapp', 'like', "%{$search}%")
                  ->orWhere('nik', 'like', "%{$search}%")
                  ->orWhere('address', 'like', "%{$search}%");
            });
        }
        if ($salesId) $q->where('created_by', $salesId);

        // Default: hanya lead yang BELUM jadi request pemasangan (belum konversi).
        if ($status === 'all') {
            // tampilkan semua
        } elseif ($status) {
            $q->where('status', $status);
        } else {
            $q->where('status', '!=', 'konversi');
        }

        $leads      = $q->paginate(10)->withQueryString();
        $salesUsers = $this->salesUsers();
        return view('leads.index', compact('leads', 'salesUsers'));
    }

    public function create()
    {
        return view('leads.form', [
            'lead'       => new SalesLead(['status' => 'baru', 'lead_type' => 'home']),
            'packages'   => $this->packages(),
            'salesUsers' => $this->salesUsers(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validateLead($request);
        if ($issues = $this->duplicateIssues($data['whatsapp'], $data['nik'] ?? null)) {
            return back()->withInput()->with('dup_errors', $issues);
        }
        $data = $this->applySalesOwner($this->normalizeLeadType($this->applyLeadMaps($data)));
        $data['whatsapp']   = $this->normalizeWa($data['whatsapp']);
        $data['status']     = $data['status'] ?? 'baru';
        SalesLead::create($data);

        return redirect()->route('leads.index')->with('success', "Lead {$data['name']} berhasil ditambahkan.");
    }

    public function show(SalesLead $lead)
    {
        $lead->load('package', 'creator', 'progress.creator');
        $convReq = $lead->converted_request_id ? InstallationRequest::find($lead->converted_request_id) : null;
        return view('leads.show', compact('lead', 'convReq'));
    }

    /** Admin: tambah catatan progres follow-up ke lead (opsional ubah status). */
    public function progressStore(Request $request, SalesLead $lead)
    {
        $data = $request->validate([
            'note'   => 'required|string|max:1000',
            'status' => 'nullable|in:baru,dihubungi,tertarik,batal',
        ]);

        \App\Models\SalesLeadProgress::create([
            'sales_lead_id' => $lead->id,
            'status'        => $data['status'] ?? $lead->status,
            'note'          => $data['note'],
            'created_by'    => Auth::id(),
        ]);

        if (!empty($data['status']) && $data['status'] !== $lead->status && !$lead->isConverted()) {
            $lead->update(['status' => $data['status']]);
        }

        return back()->with('success', 'Progres lead berhasil dicatat.');
    }

    public function edit(SalesLead $lead)
    {
        abort_if($lead->isConverted(), 422, 'Lead sudah dikonversi jadi request pemasangan — tidak bisa diedit.');
        return view('leads.form', [
            'lead'       => $lead,
            'packages'   => $this->packages(),
            'salesUsers' => $this->salesUsers(),
        ]);
    }

    public function update(Request $request, SalesLead $lead)
    {
        abort_if($lead->isConverted(), 422, 'Lead sudah dikonversi — tidak bisa diedit.');
        $data = $this->validateLead($request);
        if ($issues = $this->duplicateIssues($data['whatsapp'], $data['nik'] ?? null, exceptLeadId: $lead->id)) {
            return back()->withInput()->with('dup_errors', $issues);
        }
        $data = $this->applySalesOwner($this->normalizeLeadType($this->applyLeadMaps($data)));
        $data['whatsapp'] = $this->normalizeWa($data['whatsapp']);
        $lead->update($data);

        return redirect()->route('leads.index')->with('success', "Lead {$data['name']} berhasil diperbarui.");
    }

    public function destroy(SalesLead $lead)
    {
        $lead->delete();
        return back()->with('success', 'Lead berhasil dihapus.');
    }

    // ── Helpers ────────────────────────────────────────────
    private function packages()
    {
        return Package::where('is_active', true)->whereNull('reseller_id')->orderBy('name')->get();
    }

    /** User dengan role portal sales (untuk filter & pemilik lead). */
    private function salesUsers()
    {
        return User::whereHas('roles', fn($q) => $q->where('portal', 'sales'))
            ->orderBy('name')->get(['id', 'name']);
    }

    private function validateLead(Request $request): array
    {
        return $request->validate([
            'name'         => 'required|string|max:150',
            'whatsapp'     => 'required|string|max:30',
            'address'      => 'nullable|string|max:500',
            'email'        => 'nullable|email|max:150',
            'nik'          => 'nullable|string|max:30',
            'lead_type'    => 'nullable|in:home,dedicated',
            'package_id'   => 'nullable|exists:packages,id',
            'service'      => 'nullable|string|max:200',
            'existing_isp' => 'nullable|string|max:150',
            'existing_fee' => 'nullable|integer|min:0|max:1000000000',
            'latitude'     => 'nullable|numeric|between:-90,90',
            'longitude'    => 'nullable|numeric|between:-180,180',
            'maps_pin'     => 'nullable|string|max:500',
            'notes'        => 'nullable|string|max:500',
            'status'       => 'nullable|in:baru,dihubungi,tertarik,batal',
            'sales_id'     => 'nullable|exists:users,id',
            'sales_name'   => 'nullable|string|max:150',
        ]);
    }

    /**
     * Tentukan pemilik/atribusi sales: pilih user terdaftar → created_by=user (sales_name null);
     * ketik manual → created_by=null (lead admin) + sales_name=teks; kosong → created_by=admin.
     */
    private function applySalesOwner(array $data): array
    {
        $salesId   = $data['sales_id'] ?? null;
        $salesName = trim((string) ($data['sales_name'] ?? '')) ?: null;
        if ($salesId) {
            $data['created_by'] = $salesId;
            $data['sales_name'] = null;
        } elseif ($salesName) {
            $data['created_by'] = null;
            $data['sales_name'] = $salesName;
        } else {
            $data['created_by'] = Auth::id();
            $data['sales_name'] = null;
        }
        unset($data['sales_id']);
        return $data;
    }

    private function normalizeLeadType(array $data): array
    {
        $type = $data['lead_type'] ?? 'home';
        if ($type === 'dedicated') {
            $data['package_id'] = null;
        } else {
            $data['service'] = null;
        }
        return $data;
    }

    private function applyLeadMaps(array $data): array
    {
        $lat = $data['latitude'] ?? null;
        $lng = $data['longitude'] ?? null;
        if ($lat !== null && $lat !== '' && $lng !== null && $lng !== '') {
            $data['maps_pin'] = $lat . ',' . $lng;
        }
        unset($data['latitude'], $data['longitude']);
        return $data;
    }
}
