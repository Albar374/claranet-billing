<?php
namespace App\Http\Controllers;

use App\Exports\AddonTemplateExport;
use App\Exports\ComplaintTypeTemplateExport;
use App\Exports\RepairTypeTemplateExport;
use App\Exports\VlanTemplateExport;
use App\Exports\ZoneTemplateExport;
use App\Imports\VlanImport;
use App\Imports\ZoneImport;
use App\Imports\AddonImport;
use App\Imports\ComplaintTypeImport;
use App\Imports\RepairTypeImport;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

class ImportController extends Controller
{
    private const TYPES = [
        'vlan'           => ['label' => 'VLAN',            'class' => VlanImport::class],
        'zona'           => ['label' => 'Zona',             'class' => ZoneImport::class],
        'addon'          => ['label' => 'Addon',            'class' => AddonImport::class],
        'jenis-gangguan' => ['label' => 'Jenis Gangguan',   'class' => ComplaintTypeImport::class],
        'jenis-perbaikan'=> ['label' => 'Jenis Perbaikan',  'class' => RepairTypeImport::class],
    ];

    public function index()
    {
        return view('settings.import');
    }

    public function downloadTemplate(string $type)
    {
        // Tipe yang punya Excel template (bertabel, dengan instruction sheet)
        $excelTemplates = [
            'vlan'            => [new VlanTemplateExport(),           'template-vlan.xlsx'],
            'zona'            => [new ZoneTemplateExport(),           'template-zona.xlsx'],
            'jenis-gangguan'  => [new ComplaintTypeTemplateExport(),  'template-jenis-gangguan.xlsx'],
            'jenis-perbaikan' => [new RepairTypeTemplateExport(),     'template-jenis-perbaikan.xlsx'],
            'addon'           => [new AddonTemplateExport(),          'template-addon.xlsx'],
        ];
        abort_unless(isset($excelTemplates[$type]), 404);

        [$export, $filename] = $excelTemplates[$type];
        return Excel::download($export, $filename);
    }

    public function import(Request $request, string $type)
    {
        abort_unless(isset(self::TYPES[$type]), 404);

        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls,csv|max:10240',
        ], ['file.required' => 'Pilih file terlebih dahulu.']);

        $class    = self::TYPES[$type]['class'];
        $label    = self::TYPES[$type]['label'];
        $importer = new $class();
        Excel::import($importer, $request->file('file'));

        $msg = "{$label}: {$importer->imported} data berhasil diimport";
        if ($importer->skipped > 0) $msg .= ", {$importer->skipped} dilewati";

        return back()
            ->with('import_success', $msg)
            ->with('import_errors', $importer->errors);
    }

}
