<?php

namespace App\Http\Controllers\Features;

use App\Http\Controllers\Concerns\CompressesImageUpload;
use App\Support\Features\Maintenance\Maintenance;
use App\Support\Features\Maintenance\MaintenanceException;
use App\Support\Features\Maintenance\MaintenanceTask;
use App\Support\Features\Maintenance\MaintenanceTaskItem;
use Illuminate\Http\Request;

/**
 * Aksi isi checklist & selesaikan tugas perawatan — dipakai portal teknisi (MaintenanceTaskController) dan admin
 * (MaintenanceAdminController). Foto disimpan lewat CompressesImageUpload (disk public, nama acak, dikompres) —
 * pola yang sama dengan foto tiket/pemasangan. Pengecekan siapa yang boleh dilakukan controller pemanggil.
 */
trait MaintenanceChecklistActions
{
    use CompressesImageUpload;

    protected function fillChecklistItem(Request $request, MaintenanceTaskItem $item)
    {
        $data = $request->validate([
            'result'        => 'required|in:ok,not_ok',
            'value'         => 'nullable|numeric|between:-999999999,999999999',
            'note'          => 'nullable|string|max:255',
            'photo'         => 'nullable|image|max:5120',
            'create_ticket' => 'nullable|boolean',
        ], [
            'result.required' => 'Pilih hasil pemeriksaan (OK / Tidak OK).',
            'value.numeric'   => 'Nilai harus berupa angka.',
            'photo.image'     => 'Foto harus berupa gambar (JPG/PNG/WebP).',
            'photo.max'       => 'Ukuran foto maksimal 5 MB.',
        ]);

        $path = null;
        if ($request->hasFile('photo')) {
            try {
                $path = $this->storeUpload($request->file('photo'), Maintenance::PHOTO_FOLDER);
            } catch (\Throwable $e) {
                return back()->withInput()->with('error', 'Gagal menyimpan foto: ' . $e->getMessage());
            }
        }

        try {
            $item = Maintenance::fillItem(auth()->user(), $item, (string) $data['result'], $data['value'] ?? null,
                $data['note'] ?? null, $path, $request->boolean('create_ticket'));
        } catch (MaintenanceException $e) {
            if ($path) Maintenance::deletePhotos([$path]);
            return back()->withInput()->with('error', $e->getMessage());
        }

        $msg = '"' . $item->label . '" dicatat: ' . $item->resultLabel() . '.';
        if ($item->ticket_id && $request->boolean('create_ticket')) {
            $num = $item->ticket?->ticket_number;
            $msg .= ' Tiket perbaikan ' . ($num ?: '#' . $item->ticket_id) . ' dibuat.';
        } elseif ($item->result === 'not_ok' && $request->boolean('create_ticket') && !$item->ticket_id) {
            $msg .= ' Tiket perbaikan tidak dapat dibuat — buat manual dari menu Tiket Gangguan.';
        }
        return back()->with('success', $msg);
    }

    protected function completeChecklistTask(Request $request, MaintenanceTask $task)
    {
        $data = $request->validate(['notes' => 'nullable|string|max:2000']);
        try {
            $t = Maintenance::complete(auth()->user(), $task, $data['notes'] ?? null);
        } catch (MaintenanceException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
        $next = $t->plan_id ? $t->plan()->value('next_due_at') : null;
        return back()->with('success', 'Tugas perawatan "' . $t->title . '" selesai (' . $t->items_ok . ' OK, ' . $t->items_not_ok . ' tidak OK).'
            . ($next ? ' Jadwal berikutnya ' . \Carbon\Carbon::parse($next)->format('d/m/Y') . '.' : ''));
    }
}
