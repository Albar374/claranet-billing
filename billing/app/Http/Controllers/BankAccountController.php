<?php

namespace App\Http\Controllers;

use App\Models\BankAccount;
use Illuminate\Http\Request;

class BankAccountController extends Controller
{
    public function index()
    {
        $accounts = BankAccount::latest()->get();
        return view('bank-accounts.index', compact('accounts'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'bank_name'      => 'required|string|max:100',
            'account_number' => 'required|string|max:50',
            'account_name'   => 'required|string|max:100',
            'notes'          => 'nullable|string|max:255',
        ]);

        BankAccount::create($data + ['bank_type' => $data['bank_name'], 'is_active' => $request->boolean('is_active', true)]);
        return back()->with('success', 'Rekening berhasil ditambahkan.');
    }

    public function update(Request $request, BankAccount $bankAccount)
    {
        $data = $request->validate([
            'bank_name'      => 'required|string|max:100',
            'account_number' => 'required|string|max:50',
            'account_name'   => 'required|string|max:100',
            'notes'          => 'nullable|string|max:255',
        ]);

        $bankAccount->update($data + ['bank_type' => $data['bank_name'], 'is_active' => $request->boolean('is_active', true)]);
        return back()->with('success', 'Rekening berhasil diperbarui.');
    }

    public function destroy(BankAccount $bankAccount)
    {
        $bankAccount->delete();
        return back()->with('success', 'Rekening berhasil dihapus.');
    }
}
