<?php

namespace App\AppModules\Jaringan;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Models\Customer;
use App\Models\Reseller;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Monitoring → Invoice (MonitoringController::missingInvoice): pelanggan aktif yang BELUM punya invoice
 * di bulan terpilih, dari DB perusahaan A & B (web selalu memindai keduanya). Buat invoice lewat route web
 * monitoring.missing-invoice.generate (InvoiceService yang sama, lewati yang sudah ada).
 */
class MissingInvoiceModule extends JaringanModule
{
    public function key(): string { return 'missing-invoices'; }
    public function menuRoutes(): array { return ['monitoring.missing-invoice']; }
    public function title(): string { return 'Invoice Belum Dibuat'; }
    public function icon(): string { return 'fa-file-circle-question'; }

    public function companies(User $user): array { return self::allConnections(); }

    /** [bulan, tahun] dari filter f[month]/f[year] (aturan sama dengan web; default bulan berjalan). */
    protected function period(?Request $request = null, array $data = []): array
    {
        $f = (array) ($request ?? $this->request)?->query('f', []);
        $month = (int) ($data['month'] ?? $f['month'] ?? now()->month);
        $year  = (int) ($data['year'] ?? $f['year'] ?? now()->year);
        if ($month < 1 || $month > 12) $month = now()->month;
        if ($year < 2020 || $year > now()->year + 1) $year = now()->year;

        return [$month, $year];
    }

    /** Pelanggan aktif tanpa invoice (bukan cancelled) yang periodenya bertampalan dgn bulan tsb — sama dengan web. */
    protected static function missingQuery(int $month, int $year, ?string $conn = null): Builder
    {
        $start = Carbon::create($year, $month, 1)->startOfMonth();
        $end   = Carbon::create($year, $month, 1)->endOfMonth();

        return ($conn ? Customer::on($conn) : Customer::query())
            ->where('status', 'active')
            ->whereDoesntHave('invoices', fn ($w) => $w->whereNotIn('status', ['cancelled'])
                ->where('period_start', '<=', $end)
                ->where('period_end', '>=', $start))
            ->with(['package:id,name,price', 'reseller:id,name']);
    }

    protected static function applyReseller(Builder $q, mixed $v): void
    {
        if ($v === null || $v === '') return;
        (int) $v === 0 ? $q->whereNull('reseller_id') : $q->where('reseller_id', (int) $v);
    }

    public function query(User $user, Request $request): Builder
    {
        // Aksi "Buat Invoice" membawa bulan/tahun di body → baris dicari di periode yang sama (bukan bulan berjalan).
        $body = $request->isMethod('GET') ? [] : (array) ($request->input('data') ?: $request->all());
        [$month, $year] = $this->period($request, array_intersect_key($body, ['month' => 1, 'year' => 1]));
        return self::missingQuery($month, $year);
    }

    public function defaultSort(): array { return ['name', 'asc']; }
    public function sortable(): array { return ['name' => 'Nama', 'customer_id' => 'ID Pelanggan']; }
    public function searchable(): array { return ['name', 'customer_id', 'whatsapp']; }

    public function filters(): array
    {
        $months = [];
        foreach (range(1, 12) as $m) {
            $months[$m] = Carbon::create(2000, $m, 1)->locale('id')->isoFormat('MMMM');
        }
        $years = [];
        foreach (range(now()->year - 2, now()->year + 1) as $y) $years[$y] = (string) $y;

        return [
            // Bulan & tahun dibaca query() (dipakai bersama dalam whereDoesntHave).
            Field::make('month', 'Bulan')->type('select')->options($months)->default(now()->month)->apply(fn () => null),
            Field::make('year', 'Tahun')->type('select')->options($years)->default(now()->year)->apply(fn () => null),
            Field::make('reseller_id', 'Reseller')->type('select')
                ->options([0 => 'Admin (tanpa reseller)'] + Reseller::orderBy('name')->pluck('name', 'id')->all())
                ->apply(fn ($q, $v) => self::applyReseller($q, $v)),
        ];
    }

    public function listSummary(Builder $q, User $user): array
    {
        [$month, $year] = $this->period();
        $period = Carbon::create($year, $month, 1)->locale('id')->isoFormat('MMMM YYYY');

        return [
            ['label' => 'Belum ada invoice · ' . $period, 'value' => (clone $q)->count(), 'type' => 'number', 'tone' => 'warning'],
        ];
    }

    protected static function companyLabel(Model $m): string
    {
        return ($m->getConnectionName() ?: DB::getDefaultConnection()) === 'mysql_b' ? 'Co. B' : 'Co. A';
    }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => $model->name,
            'subtitle' => $model->customer_id . ' · ' . ($model->package?->name ?? 'Tanpa paket'),
            'badge'    => $model->reseller
                ? ['label' => $model->reseller->name, 'tone' => 'info']
                : ['label' => 'Admin', 'tone' => 'neutral'],
            'meta'     => ($model->package ? 'Rp ' . number_format((float) $model->package->price, 0, ',', '.') . ' · ' : '')
                . self::companyLabel($model),
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('name', 'Nama'),
            Field::make('customer_id', 'ID Pelanggan'),
            Field::make('package', 'Paket')->value(fn ($m) => $m->package?->name),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('customer_id', 'ID Pelanggan'),
            Field::make('name', 'Nama'),
            Field::make('whatsapp', 'WhatsApp')->type('phone'),
            Field::make('package', 'Paket')->value(fn ($m) => $m->package?->name ?? 'Belum punya paket'),
            Field::make('price', 'Harga Paket')->type('money')->value(fn ($m) => $m->package?->price),
            Field::make('reseller', 'Reseller')->value(fn ($m) => $m->reseller?->name ?? 'Admin'),
            Field::make('company', 'Perusahaan')->value(fn ($m) => self::companyLabel($m)),
        ];
    }

    /** Field aksi buat invoice (nilai awal = periode filter yang sedang dibuka). */
    protected function generateFields(): array
    {
        [$month, $year] = $this->period();
        $filters = collect($this->filters())->keyBy(fn (Field $f) => $f->key());

        return [
            (clone $filters['month'])->apply(fn () => null)->default($month)->required(),
            (clone $filters['year'])->apply(fn () => null)->default($year)->required(),
            Field::make('invoice_date', 'Tanggal Invoice')->type('date')->help('Kosong = tanggal 1 bulan tsb'),
            Field::make('due_date', 'Jatuh Tempo')->type('date')->help('Kosong = tanggal invoice + hari jatuh tempo pengaturan'),
        ];
    }

    protected static function generateInput(array $customers, array $data, int $month, int $year): array
    {
        return [
            'customers'    => $customers,
            'year'         => $year,
            'month'        => $month,
            'invoice_date' => $data['invoice_date'] ?? null,
            'due_date'     => $data['due_date'] ?? null,
        ];
    }

    public function actions(): array
    {
        return [
            Action::make('generate', 'Buat Invoice')->route('monitoring.missing-invoice.generate')->icon('fa-file-invoice')
                ->params(fn () => [])
                ->fields($this->generateFields())
                ->input(function ($m, $data) {
                    [$month, $year] = $this->period(null, $data);
                    $conn = $m->getConnectionName() ?: DB::getDefaultConnection();
                    return self::generateInput([['id' => $m->id, '_db' => $conn]], $data, $month, $year);
                })
                ->confirm('Buat invoice untuk pelanggan ini?'),
            Action::make('generate-all', 'Buat Semua Invoice')->route('monitoring.missing-invoice.generate')->icon('fa-file-invoice-dollar')
                ->global()
                ->params(fn () => [])
                ->fields(array_merge($this->generateFields(), [
                    (clone collect($this->filters())->firstWhere(fn (Field $f) => $f->key() === 'reseller_id'))
                        ->help('Kosong = semua pelanggan'),
                ]))
                ->input(function ($m, $data) {
                    // Semua pelanggan tanpa invoice di periode tsb dari DB A & B (maks. 500, batas route web).
                    [$month, $year] = $this->period(null, $data);
                    $customers = [];
                    foreach (self::allConnections() as $conn) {
                        $q = self::missingQuery($month, $year, $conn);
                        self::applyReseller($q, $data['reseller_id'] ?? null);
                        foreach ($q->orderBy('name')->pluck('id') as $id) {
                            $customers[] = ['id' => (int) $id, '_db' => $conn];
                        }
                    }
                    return self::generateInput(array_slice($customers, 0, 500), $data, $month, $year);
                })
                ->confirm('Buat invoice untuk SEMUA pelanggan yang belum punya invoice di periode ini (maks. 500)?'),
        ];
    }
}
