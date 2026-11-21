<?php

namespace App\AppModules\Sistem;

use App\AppModules\Action;
use App\AppModules\AppPage;
use App\AppModules\Field;
use App\Http\Controllers\Api\StaffApiController;
use App\Models\Addon;
use App\Models\ComplaintType;
use App\Models\Customer;
use App\Models\RepairType;
use App\Models\User;
use App\Models\Vlan;
use App\Models\Zone;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;

/**
 * Pengaturan → Import Data (ImportController index/downloadTemplate/import + kartu Import Pelanggan
 * CustomerController::import/downloadTemplate). Unggah file → route import web (field `file`); template
 * contoh = unduhan route web. Hasil import web di-flash ke sesi (`import_success`/`import_errors`) —
 * ditangkap dari sub-request (event RequestHandled) dan ditampilkan di blok "Hasil Import Terakhir"
 * (cache per user, 30 menit) + jumlah data per jenis.
 */
class ImportDataPage extends AppPage
{
    /** Sama dengan $sections di settings/import.blade.php (+ ImportController::TYPES). */
    public const TYPES = [
        'vlan'            => ['VLAN', 'Import data VLAN jaringan.', 'vlan_id*, nama*, deskripsi, aktif'],
        'zona'            => ['Zona', 'Import zona layanan/coverage area.', 'nama*, deskripsi, aktif'],
        'addon'           => ['Addon', 'Import layanan tambahan/add-on paket.', 'nama*, deskripsi, harga, urutan, aktif'],
        'jenis-gangguan'  => ['Jenis Gangguan', 'Import kategori jenis tiket gangguan.', 'nama*, deskripsi, warna, aktif, tampil_di_app'],
        'jenis-perbaikan' => ['Jenis Perbaikan', 'Import jenis perbaikan untuk tiket teknisi.', 'nama*, deskripsi, poin, ganti_perangkat, aktif'],
    ];
    public const CUSTOMER_COLS = 'nama*, alamat*, whatsapp, zona, paket, reseller, mikrotik, status (active/inactive/off_sementara), pppoe_username, olt_port, olt_sn, ...';

    public function key(): string { return 'data-import'; }
    public function menuRoutes(): array { return ['settings.import']; }
    public function title(): string { return 'Import Data'; }
    public function icon(): string { return 'fa-file-import'; }

    public static function cacheKey(int $userId): string
    {
        return 'native-import-result:' . $userId;
    }

    /** Model & scope jumlah data per jenis (import admin = reseller_id NULL untuk VLAN/Zona/Addon/Jenis Gangguan). */
    private function counts(): array
    {
        $since = now()->subDay();
        $out = [];
        foreach ([
            'vlan'            => fn () => Vlan::query()->whereNull('reseller_id'),
            'zona'            => fn () => Zone::query()->whereNull('reseller_id'),
            'addon'           => fn () => Addon::query()->whereNull('reseller_id'),
            'jenis-gangguan'  => fn () => ComplaintType::query()->whereNull('reseller_id'),
            'jenis-perbaikan' => fn () => RepairType::query(),
        ] as $type => $q) {
            try {
                $out[$type] = [$q()->count(), $q()->where('created_at', '>=', $since)->count()];
            } catch (\Throwable) {
                // tabel tanpa kolom reseller_id → tanpa scope
                try {
                    $m = $q()->getModel();
                    $out[$type] = [$m->newQuery()->count(), $m->newQuery()->where('created_at', '>=', $since)->count()];
                } catch (\Throwable) {
                    $out[$type] = [null, null];
                }
            }
        }
        return $out;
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
            $blocks[] = ['type' => 'text', 'title' => 'Hasil Import Terakhir', 'text' => $text, 'tone' => $errors ? 'warning' : 'success'];
            if ($errors) {
                $blocks[] = ['type' => 'console', 'title' => 'Catatan / baris dilewati (' . count($errors) . ')', 'lines' => array_values(array_slice($errors, 0, 100)), 'height' => 220];
            }
        }

        $counts = $this->counts();
        $rows = [];
        foreach (self::TYPES as $type => [$label, $desc, $cols]) {
            [$total, $new] = $counts[$type] ?? [null, null];
            $rows[] = ['jenis' => $label, 'total' => $total === null ? '-' : self::num($total), 'baru' => $new === null ? '-' : self::num($new)];
        }
        if ($this->canCustomers($user)) {
            $rows[] = ['jenis' => 'Pelanggan', 'total' => self::num(Customer::count()), 'baru' => self::num(Customer::where('created_at', '>=', now()->subDay())->count())];
        }
        $blocks[] = ['type' => 'table', 'title' => 'Data Saat Ini', 'columns' => [
            ['key' => 'jenis', 'label' => 'Jenis'], ['key' => 'total', 'label' => 'Total', 'align' => 'end'], ['key' => 'baru', 'label' => 'Baru 24 jam', 'align' => 'end'],
        ], 'rows' => $rows];

        $items = [];
        foreach (self::TYPES as $type => [$label, $desc, $cols]) {
            $items[] = ['title' => 'Import ' . $label, 'subtitle' => $desc, 'meta' => 'Kolom: ' . $cols . '  (* wajib)', 'icon' => 'fa-file-excel'];
        }
        if ($this->canCustomers($user)) {
            $items[] = ['title' => 'Import Pelanggan', 'subtitle' => 'Import data pelanggan massal. Template berisi petunjuk lengkap dan referensi zona, paket, reseller.',
                'meta' => 'Kolom: ' . self::CUSTOMER_COLS, 'icon' => 'fa-users'];
        }
        $blocks[] = ['type' => 'list', 'title' => 'Jenis Import', 'items' => $items];
        $blocks[] = ['type' => 'text', 'text' => 'Format file: .xlsx, .xls, atau .csv (maks. 10 MB). Unduh template contoh dulu, isi, lalu unggah.', 'tone' => 'info'];
        $blocks[] = ['type' => 'actions', 'items' => array_values(array_filter(['import', 'template', $this->canCustomers($user) ? 'import-customers' : null, $this->canCustomers($user) ? 'template-customers' : null]))];

        return $blocks;
    }

    /** Jenis dari isian aksi (root JSON/multipart, `data.type`, atau query unduhan). */
    private function requestedType(): string
    {
        $r = $this->request;
        $t = $r?->input('type') ?? $r?->input('data.type') ?? $r?->query('type');
        return is_string($t) && isset(self::TYPES[$t]) ? $t : '-';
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
            $msg = $s->get('import_success') ?? $s->get('success');
            if (!is_string($msg) || $msg === '') return;
            $done = true;
            $errors = array_values(array_filter(array_map(fn ($x) => is_scalar($x) ? (string) $x : null, (array) $s->get('import_errors', []))));
            $updated = (array) $s->get('import_updated', []);
            if ($updated) $errors[] = count($updated) . ' data diperbarui.';
            Cache::put(self::cacheKey($uid), ['message' => $msg, 'errors' => $errors, 'label' => $label, 'at' => now()->toIso8601String()], now()->addMinutes(30));
        });
    }

    private function typeField(): Field
    {
        return Field::make('type', 'Jenis Data')->type('select')->required()
            ->options(collect(self::TYPES)->map(fn ($t) => $t[0])->all());
    }

    public function actions(): array
    {
        $u = $this->user;
        return [
            Action::make('import', 'Import Data')->route('settings.import.do')->icon('fa-file-import')->global()
                ->params(fn () => [$this->requestedType()])
                ->fields([$this->typeField(), Field::make('file', 'File (xlsx/xls/csv)')->type('file')->required()->help('Maks. 10 MB')])
                ->input(function ($m, $data) {
                    $this->captureResult(self::TYPES[$this->requestedType()][0] ?? 'Import');
                    return [];
                }),
            Action::make('template', 'Unduh Template')->route('settings.import.template')->method('GET')->download()->icon('fa-download')->tone('neutral')->global()
                ->params(fn () => [$this->requestedType()])
                ->fields([$this->typeField()]),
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
        ];
    }
}
