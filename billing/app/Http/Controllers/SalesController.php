<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Sales;
use App\Models\SalesLead;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Http\Request;

/**
 * Master daftar Sales (portal admin). Menampilkan daftar sales, menambah sales
 * baru, dan mengambil nama sales yang sudah ada di sistem (user role sales,
 * sales_name di leads & pelanggan A/B). Sales di-pin ke DB A (shared).
 */
class SalesController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string) $request->input('q', ''));

        $sales = Sales::with('user')
            ->when($search, fn ($q) => $q->where(function ($w) use ($search) {
                $w->where('name', 'like', "%{$search}%")
                  ->orWhere('phone', 'like', "%{$search}%");
            }))
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        // Berapa nama sales yang SUDAH ada di sistem tapi BELUM masuk daftar ini
        // → dipakai untuk tombol "Ambil dari data yang ada".
        $existing   = $this->collectExistingSalesNames();
        $known      = Sales::pluck('name')->map(fn ($n) => mb_strtolower(trim($n)))->all();
        $importable = collect($existing)
            ->reject(fn ($row) => in_array(mb_strtolower(trim($row['name'])), $known, true))
            ->count();

        return view('sales.index', compact('sales', 'search', 'importable'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name'    => 'required|string|max:150',
            'phone'   => 'nullable|string|max:30',
            'user_id' => 'nullable|exists:users,id',
        ]);

        $name = trim($data['name']);

        // Cegah duplikat nama (case-insensitive).
        $exists = Sales::whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->exists();
        if ($exists) {
            return back()->with('error', "Sales \"{$name}\" sudah ada di daftar.");
        }

        Sales::create([
            'name'      => $name,
            'phone'     => $data['phone'] ?? null,
            'user_id'   => $data['user_id'] ?? null,
            'is_active' => true,
        ]);

        return back()->with('success', "Sales \"{$name}\" ditambahkan.");
    }

    public function destroy(Sales $sale)
    {
        $name = $sale->name;
        $sale->delete();
        return back()->with('success', "Sales \"{$name}\" dihapus.");
    }

    /** Ambil semua nama sales yang sudah ada di sistem lalu masukkan yang belum terdaftar. */
    public function import()
    {
        $existing = $this->collectExistingSalesNames();
        $known    = Sales::pluck('name')->map(fn ($n) => mb_strtolower(trim($n)))->all();

        $added = 0;
        foreach ($existing as $row) {
            $key = mb_strtolower(trim($row['name']));
            if ($key === '' || in_array($key, $known, true)) continue;
            Sales::create([
                'name'      => trim($row['name']),
                'user_id'   => $row['user_id'] ?? null,
                'is_active' => true,
            ]);
            $known[] = $key;
            $added++;
        }

        return back()->with('success', $added > 0
            ? "{$added} nama sales dari data yang ada ditambahkan ke daftar."
            : 'Tidak ada nama sales baru untuk ditambahkan (semua sudah terdaftar).');
    }

    /**
     * Kumpulkan nama sales dari data yang sudah ada:
     *  - user dengan role portal sales (sekaligus user_id-nya),
     *  - sales_name pada sales_leads (DB A / shared),
     *  - sales_name pada pelanggan di kedua perusahaan (A & B).
     * Return array unik ['name'=>.., 'user_id'=>..|null] (key = nama lowercase).
     */
    private function collectExistingSalesNames(): array
    {
        $out = [];
        $push = function (?string $name, ?int $userId = null) use (&$out) {
            $name = trim((string) $name);
            if ($name === '') return;
            $key = mb_strtolower($name);
            if (!isset($out[$key])) {
                $out[$key] = ['name' => $name, 'user_id' => $userId];
            } elseif ($userId && empty($out[$key]['user_id'])) {
                $out[$key]['user_id'] = $userId; // lengkapi user_id bila ketemu kemudian
            }
        };

        // 1) User role portal sales.
        User::whereHas('roles', fn ($q) => $q->where('portal', 'sales'))
            ->get(['id', 'name'])
            ->each(fn ($u) => $push($u->name, $u->id));

        // 2) sales_name di leads (SalesLead pin mysql).
        SalesLead::whereNotNull('sales_name')->where('sales_name', '!=', '')
            ->distinct()->pluck('sales_name')
            ->each(fn ($n) => $push($n));

        // 3) sales_name di pelanggan kedua perusahaan.
        foreach ([CompanyContext::CONNECTION_A, CompanyContext::CONNECTION_B] as $conn) {
            try {
                Customer::on($conn)->whereNotNull('sales_name')->where('sales_name', '!=', '')
                    ->distinct()->pluck('sales_name')
                    ->each(fn ($n) => $push($n));
            } catch (\Throwable) {
                // abaikan bila DB B belum tersedia / kolom beda.
            }
        }

        return array_values($out);
    }
}
