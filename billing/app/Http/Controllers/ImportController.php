<?php
namespace App\Http\Controllers;

use App\Support\DataTransfer\Registry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Pengaturan → Import Data. Jenis data dari App\Support\DataTransfer\Registry (provider Types\*):
 * Template (xlsx berpetunjuk), Upload (import), Export (data saat ini, kolom = template).
 * Jenis lama (vlan, zona, addon, jenis-gangguan, jenis-perbaikan) tetap dengan key & importer yang sama.
 */
class ImportController extends Controller
{
    public function index()
    {
        $groups = Registry::grouped();
        $counts = [];
        foreach (Registry::all() as $key => $t) {
            $counts[$key] = Registry::count($t);
        }
        return view('settings.import', compact('groups', 'counts'));
    }

    public function downloadTemplate(string $type)
    {
        $t = Registry::get($type);
        abort_unless($t && isset($t['template']) && is_callable($t['template']), 404);

        return Excel::download(($t['template'])(), "template-{$type}.xlsx");
    }

    public function export(string $type)
    {
        $t = Registry::get($type);
        abort_unless($t && isset($t['export']) && is_callable($t['export']), 404);

        @ini_set('memory_limit', '512M');
        @set_time_limit(300);

        return Excel::download(($t['export'])(), "data-{$type}-" . now()->format('Ymd-His') . '.xlsx');
    }

    public function import(Request $request, string $type)
    {
        $t = Registry::get($type);
        abort_unless($t && !empty($t['import']) && class_exists($t['import']), 404);

        // Jenis data milik modul tertentu: wajib punya hak Edit modul itu (bukan hanya akses Import Data).
        if (!empty($t['permission'])) {
            $user = $request->user();
            if (!$user || !method_exists($user, 'canEditMenu') || !$user->canEditMenu($t['permission'])) {
                return back()->with('import_error', "{$t['label']}: Anda tidak punya hak Edit untuk modul ini.");
            }
        }

        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls,csv|max:10240',
        ], ['file.required' => 'Pilih file terlebih dahulu.']);

        @set_time_limit(300);

        $label    = $t['label'];
        $class    = $t['import'];
        $importer = new $class();

        try {
            // Hanya sheet PERTAMA yang diimport — sheet Petunjuk / referensi di template diabaikan.
            Excel::import(new class($importer) implements WithMultipleSheets {
                public function __construct(private object $importer) {}
                public function sheets(): array { return [0 => $this->importer]; }
            }, $request->file('file'));
        } catch (\Throwable $e) {
            Log::warning("Import {$type} gagal: " . $e->getMessage());
            return back()->with('import_error', "{$label}: file gagal diproses — " . \Illuminate\Support\Str::limit($e->getMessage(), 300));
        }

        $imported = (int) ($importer->imported ?? 0);
        $skipped  = (int) ($importer->skipped ?? 0);
        $updated  = (int) ($importer->updated ?? 0);

        $msg = "{$label}: {$imported} data berhasil diimport";
        if ($updated > 0) $msg .= ", {$updated} diperbarui";
        if ($skipped > 0) $msg .= ", {$skipped} dilewati";

        return back()
            ->with('import_success', $msg)
            ->with('import_errors', (array) ($importer->errors ?? []));
    }

}
