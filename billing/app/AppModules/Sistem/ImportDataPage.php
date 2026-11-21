<?php

namespace App\AppModules\Sistem;

use App\AppModules\Action;
use App\AppModules\AppPage;
use App\AppModules\Field;
use App\Http\Controllers\Api\StaffApiController;
use App\Models\Customer;
use App\Models\User;
use App\Support\DataTransfer\Registry as DataRegistry;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;

/**
 * Pengaturan → Import Data (ImportController index/downloadTemplate/export/import + kartu Import Pelanggan
 * CustomerController::import/downloadTemplate/export). Jenis data dari App\Support\DataTransfer\Registry
 * (sama dengan halaman web). Unggah file → route import web (field `file`); template & export = unduhan
 * route web. Hasil import web di-flash ke sesi (`import_success`/`import_errors`/`import_error`) —
 * ditangkap dari sub-request (event RequestHandled) dan ditampilkan di blok "Hasil Import Terakhir"
 * (cache per user, 30 menit) + jumlah data per jenis.
 * Kartu tautan (tanpa 'import', mis. paket/IP pool) hanya ditampilkan sebagai info "diimport di halaman lain".
 */
class ImportDataPage extends AppPage
{
    public const CUSTOMER_COLS = 'nama*, alamat*, whatsapp, zona, paket, reseller, mikrotik, status (active/inactive/off_sementara), pppoe_username, olt_port, olt_sn, ...';

    public function key(): string { return 'data-import'; }
    public function menuRoutes(): array { return ['settings.import']; }
    public function title(): string { return 'Import Data'; }
    public function icon(): string { return 'fa-file-import'; }

    public static function cacheKey(int $userId): string
    {
        return 'native-import-result:' . $userId;
    }

    /** Jenis yang punya kemampuan $cap ('import' | 'template' | 'export'). */
    private static function typesWith(string $cap): array
    {
        return array_filter(DataRegistry::all(), fn ($t) => $cap === 'import'
            ? (!empty($t['import']) && class_exists($t['import']))
            : (!empty($t['import']) && isset($t[$cap]) && is_callable($t[$cap])));
    }

    private function canCustomers(User $u): bool
    {
        return StaffApiController::canEdit($u, 'customers.index');
    }

    public function blocks(User $user, Request $request): array
    {
        $blocks = [];
        $last = Cache::get(self::cacheKey($user->id));
        if (is_array($last)) {
            $errors = (array) ($last['errors'] ?? []);
            $text = $last['message'] . "\n" . 'Waktu: ' . Field::formatDate($last['at'] ?? now(), 'datetime');
            $blocks[] = ['type' => 'text', 'title' => 'Hasil Import Terakhir', 'text' => $text, 'tone' => ($errors || !empty($last['failed'])) ? 'warning' : 'success'];
            if ($errors) {
                $blocks[] = ['type' => 'console', 'title' => 'Catatan / baris dilewati (' . count($errors) . ')', 'lines' => array_values(array_slice($errors, 0, 100)), 'height' => 220];
            }
        }

        $rows = [];
        $items = [];
        foreach (DataRegistry::grouped() as $group) {
            foreach ($group['types'] as $t) {
                if (empty($t['import'])) {
                    // Kartu tautan — import ada di halaman lain (web).
                    $items[] = ['title' => $t['title'], 'subtitle' => ($t['desc'] ?? '') . ' (diimport dari halaman terkait di versi web)',
                        'meta' => $group['label'], 'icon' => 'fa-link'];
                    continue;
                }
                $total = DataRegistry::count($t);
                $rows[] = ['jenis' => $t['label'], 'bagian' => $group['label'], 'total' => $total === null ? '-' : self::num($total)];
                $items[] = ['title' => $t['title'], 'subtitle' => $t['desc'] ?? '',
                    'meta' => $group['label'] . ' · Kolom: ' . ($t['cols'] ?? '-') . '  (* wajib)', 'icon' => 'fa-file-excel'];
            }
        }
        if ($this->canCustomers($user)) {
            $rows[] = ['jenis' => 'Pelanggan', 'bagian' => 'Pelanggan', 'total' => self::num(Customer::count())];
            $items[] = ['title' => 'Import Pelanggan', 'subtitle' => 'Import data pelanggan massal. Template berisi petunjuk lengkap dan referensi zona, paket, reseller.',
                'meta' => 'Kolom: ' . self::CUSTOMER_COLS, 'icon' => 'fa-users'];
        }
        $blocks[] = ['type' => 'table', 'title' => 'Data Saat Ini', 'columns' => [
            ['key' => 'jenis', 'label' => 'Jenis'], ['key' => 'bagian', 'label' => 'Bagian'], ['key' => 'total', 'label' => 'Total', 'align' => 'end'],
        ], 'rows' => $rows];

        $blocks[] = ['type' => 'list', 'title' => 'Jenis Import', 'items' => $items];
        $blocks[] = ['type' => 'text', 'text' => 'Format file: .xlsx, .xls, atau .csv (maks. 10 MB). Unduh template contoh dulu, isi, lalu unggah. Export Data mengunduh data yang ada dengan kolom yang sama dengan template (bisa diedit lalu diimport ulang). Import tidak pernah menghapus data.', 'tone' => 'info'];
        $can = $this->canCustomers($user);
        $blocks[] = ['type' => 'actions', 'items' => array_values(array_filter([
            'import', 'template', 'export',
            $can ? 'import-customers' : null, $can ? 'template-customers' : null,
            $can && \Illuminate\Support\Facades\Route::has('customers.export') ? 'export-customers' : null,
        ]))];

        return $blocks;
    }

    /** Jenis dari isian aksi (root JSON/multipart, `data.type`, atau query unduhan) — harus punya kemampuan $cap. */
    private function requestedType(string $cap = 'import'): string
    {
        $r = $this->request;
        $t = $r?->input('type') ?? $r?->input('data.type') ?? $r?->query('type');
        return is_string($t) && isset(self::typesWith($cap)[$t]) ? $t : '-';
    }

    /**
     * Tangkap flash hasil import dari sub-request web (WebProxy tidak membaca `import_success`/`import_errors`)
     * → cache per user. Listener sekali pakai (flag) dan hanya membaca request yang punya sesi web.
     */
    private function captureResult(string $label): void
    {
        $uid = $this->user?->id;
        if (!$uid) return;
        $done = false;
        Event::listen(RequestHandled::class, function (RequestHandled $e) use ($uid, $label, &$done) {
            if ($done || !$e->request->hasSession()) return;
            $s = $e->request->session();
            $failed = $s->get('import_error');
            $msg = $s->get('import_success') ?? $s->get('success') ?? $failed;
            if (!is_string($msg) || $msg === '') return;
            $done = true;
            $errors = array_values(array_filter(array_map(fn ($x) => is_scalar($x) ? (string) $x : null, (array) $s->get('import_errors', []))));
            $updated = (array) $s->get('import_updated', []);
            if ($updated) $errors[] = count($updated) . ' data diperbarui.';
            Cache::put(self::cacheKey($uid), ['message' => $msg, 'errors' => $errors, 'label' => $label, 'failed' => is_string($failed) && $failed !== '',
                'at' => now()->toIso8601String()], now()->addMinutes(30));
        });
    }

    private function typeField(string $cap): Field
    {
        $groups = DataRegistry::GROUPS;
        return Field::make('type', 'Jenis Data')->type('select')->required()
            ->options(collect(self::typesWith($cap))->map(fn ($t) => $t['label'] . ' — ' . ($groups[$t['group']] ?? ''))->all());
    }

    public function actions(): array
    {
        return [
            Action::make('import', 'Import Data')->route('settings.import.do')->icon('fa-file-import')->global()
                ->params(fn () => [$this->requestedType('import')])
                ->fields([$this->typeField('import'), Field::make('file', 'File (xlsx/xls/csv)')->type('file')->required()->help('Maks. 10 MB')])
                ->input(function ($m, $data) {
                    $this->captureResult(DataRegistry::get($this->requestedType('import'))['label'] ?? 'Import');
                    return [];
                }),
            Action::make('template', 'Unduh Template')->route('settings.import.template')->method('GET')->download()->icon('fa-download')->tone('neutral')->global()
                ->params(fn () => [$this->requestedType('template')])
                ->fields([$this->typeField('template')]),
            Action::make('export', 'Export Data')->route('settings.import.export')->method('GET')->download()->icon('fa-file-export')->tone('neutral')->global()
                ->params(fn () => [$this->requestedType('export')])
                ->fields([$this->typeField('export')]),
            Action::make('import-customers', 'Import Pelanggan')->route('customers.import')->icon('fa-users')->global()
                ->params(fn () => [])
                ->fields([Field::make('file', 'File (xlsx/xls/csv)')->type('file')->required()->help('Maks. 10 MB')])
                ->visible(fn ($m, $usr) => $this->canCustomers($usr))
                ->input(function () {
                    $this->captureResult('Pelanggan');
                    return [];
                }),
            Action::make('template-customers', 'Template Pelanggan')->route('customers.import-template')->method('GET')->download()->icon('fa-download')->tone('neutral')->global()
                ->params(fn () => [])
                ->visible(fn ($m, $usr) => $this->canCustomers($usr)),
            Action::make('export-customers', 'Export Pelanggan')->route('customers.export')->method('GET')->download()->icon('fa-file-export')->tone('neutral')->global()
                ->params(fn () => [])
                ->visible(fn ($m, $usr) => $this->canCustomers($usr) && \Illuminate\Support\Facades\Route::has('customers.export')),
        ];
    }
}
