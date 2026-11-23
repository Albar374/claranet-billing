<?php

namespace App\Http\Controllers\Features;

use App\Http\Controllers\Controller;
use App\Support\Features\Contract;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

/**
 * Halaman PUBLIK tanda tangan Kontrak Digital (tanpa login, akses via token 40 karakter).
 * Dibuka pelanggan dari link WA, atau oleh teknisi di HP saat pemasangan.
 */
class ContractPublicController extends Controller
{
    private function notFound()
    {
        return response()->view('features.contract.public-not-found', [], 404);
    }

    public function show(string $token)
    {
        $contract = Contract::findByToken($token);
        if (!$contract) return $this->notFound();
        $contract->loadMissing('customer');

        return response()->view('features.contract.sign', [
            'contract'    => $contract,
            'companyName' => Contract::companyName($contract->getConnectionName()),
        ])->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function sign(Request $request, string $token)
    {
        $contract = Contract::findByToken($token);
        if (!$contract) return $this->notFound();

        // Validator manual: jangan mem-flash data URL tanda tangan (besar) ke session.
        $v = Validator::make($request->all(), [
            'agree'       => 'accepted',
            'signer_name' => 'required|string|max:150',
            'signature'   => 'required|string|max:' . ((int) ceil(Contract::MAX_SIGNATURE_BYTES * 4 / 3) + 64),
        ], [
            'agree.accepted'       => 'Centang persetujuan terlebih dahulu.',
            'signer_name.required' => 'Nama penanda tangan wajib diisi.',
            'signature.required'   => 'Tanda tangan wajib diisi.',
            'signature.max'        => 'Ukuran tanda tangan terlalu besar.',
        ]);
        if ($v->fails()) {
            return redirect()->route('contract.sign', $token)->withErrors($v)->withInput($request->except('signature'));
        }
        $data = $v->validated();

        try {
            Contract::sign($contract, $data['signer_name'], $data['signature'], $request->ip(), (string) $request->userAgent());
        } catch (\RuntimeException $e) {
            return redirect()->route('contract.sign', $token)->withInput($request->except('signature'))->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            Log::error('[Contract] sign gagal: ' . $e->getMessage());
            return redirect()->route('contract.sign', $token)->withInput($request->except('signature'))
                ->with('error', 'Terjadi kesalahan saat menyimpan tanda tangan. Silakan coba lagi.');
        }

        return redirect()->route('contract.sign', $token)->with('success', 'Terima kasih! Kontrak berhasil ditandatangani.');
    }

    public function pdf(string $token)
    {
        $contract = Contract::findByToken($token);
        if (!$contract || !$contract->isSigned()) return $this->notFound();

        try {
            $path = Contract::ensurePdf($contract);
        } catch (\Throwable $e) {
            Log::error('[Contract] PDF gagal: ' . $e->getMessage());
            abort(500, 'PDF kontrak gagal dibuat.');
        }
        return Storage::disk(Contract::DISK)->download($path, Contract::pdfFileName($contract), [
            'Content-Type' => 'application/pdf',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }
}
