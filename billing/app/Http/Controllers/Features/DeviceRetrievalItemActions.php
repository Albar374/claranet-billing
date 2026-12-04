<?php

namespace App\Http\Controllers\Features;

use App\Http\Controllers\Concerns\CompressesImageUpload;
use App\Support\Features\DeviceRetrieval\DeviceRetrieval;
use App\Support\Features\DeviceRetrieval\DeviceRetrievalException;
use App\Support\Features\DeviceRetrieval\DeviceRetrievalItem;
use Illuminate\Http\Request;

/**
 * Aksi "catat hasil perangkat" — dipakai admin (DeviceRetrievalAdminController) dan portal teknisi
 * (DeviceRetrievalTaskController, juga lewat modul aplikasi staf / WebProxy). Foto lewat CompressesImageUpload
 * (disk public, nama acak, dikompres). Pengecekan siapa yang boleh dilakukan controller pemanggil.
 */
trait DeviceRetrievalItemActions
{
    use CompressesImageUpload;

    protected function recordItemOutcome(Request $request, DeviceRetrievalItem $item, bool $allowInventoryPick)
    {
        $data = $request->validate([
            'outcome'           => 'required|in:' . implode(',', array_keys(DeviceRetrieval::OUTCOMES)),
            'notes'             => 'nullable|string|max:500',
            'photo'             => 'nullable|image|max:5120',
            'inventory_item_id' => 'nullable|integer|min:1',
        ], [
            'outcome.required' => 'Pilih hasil penarikan perangkat.',
            'outcome.in'       => 'Hasil penarikan tidak dikenal.',
            'photo.image'      => 'Foto harus berupa gambar (JPG/PNG/WebP).',
            'photo.max'        => 'Ukuran foto maksimal 5 MB.',
        ]);

        $path = null;
        if ($request->hasFile('photo')) {
            try {
                $path = $this->storeUpload($request->file('photo'), DeviceRetrieval::PHOTO_FOLDER);
            } catch (\Throwable $e) {
                return back()->withInput()->with('error', 'Gagal menyimpan foto: ' . $e->getMessage());
            }
        }

        $invItemId = $allowInventoryPick && !empty($data['inventory_item_id']) ? (int) $data['inventory_item_id'] : null;
        try {
            $item = DeviceRetrieval::recordOutcome($item, (string) $data['outcome'], auth()->user(), $data['notes'] ?? null, $path, $invItemId);
        } catch (DeviceRetrievalException $e) {
            DeviceRetrieval::deletePhoto($path);
            return back()->withInput()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            DeviceRetrieval::deletePhoto($path);
            report($e);
            return back()->withInput()->with('error', 'Gagal mencatat hasil perangkat: ' . $e->getMessage());
        }

        $msg = '"' . $item->name . '" dicatat: ' . $item->outcomeLabel() . '.';
        if ($item->stock_note) $msg .= ' ' . $item->stock_note;
        if ($item->ticket && $item->ticket->status === 'done') $msg .= ' Semua perangkat sudah dicatat — tugas selesai.';
        return back()->with('success', $msg);
    }
}
