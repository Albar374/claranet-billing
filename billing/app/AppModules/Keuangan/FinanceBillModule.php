<?php

namespace App\AppModules\Keuangan;

use App\AppModules\Action;
use App\AppModules\AppModule;
use App\AppModules\Field;
use App\Models\FinanceAccount;
use App\Models\FinanceBill;
use App\Models\FinanceCategory;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Finance → Hutang Vendor (FinanceBillController): daftar tagihan supplier, tambah/ubah, void,
 * Bayar (penuh/sebagian → pengeluaran kas) dan batalkan pembayaran terakhir. Semua tulis
 * diteruskan ke route web finance.bills.* lewat WebProxy (validasi & DB transaction identik web).
 */
class FinanceBillModule extends AppModule
{
    public const TONES = ['unpaid' => 'danger', 'partial' => 'warning', 'paid' => 'success', 'void' => 'neutral'];

    public function key(): string { return 'finance-bills'; }
    public function menuRoutes(): array { return ['finance.bills.index']; }
    public function title(): string { return 'Hutang Vendor'; }
    public function icon(): string { return 'fa-file-invoice-dollar'; }

    public function query(User $user, Request $request): Builder
    {
        return FinanceBill::with(['category', 'createdBy']);
    }

    public function defaultSort(): array { return ['due_date', 'asc']; }
    public function sortable(): array
    {
        return ['due_date' => 'Jatuh Tempo', 'bill_date' => 'Tgl Tagihan', 'amount' => 'Nominal', 'created_at' => 'Dibuat'];
    }
    public function searchable(): array { return ['supplier_name', 'bill_number', 'description']; }

    private static function accounts(): \Closure
    {
        return fn () => FinanceAccount::active()->orderBy('sort_order')->orderBy('name')->get()
            ->mapWithKeys(fn ($a) => [$a->id => $a->name . ' (' . $a->type_label . ')'])->all();
    }

    private static function categories(): \Closure
    {
        return fn () => FinanceCategory::expense()->active()->orderBy('name')->pluck('name', 'id')->all();
    }

    /** Filter sama dengan form filter web: status, jatuh tempo, kategori, periode tgl tagihan. */
    public function filters(): array
    {
        return [
            Field::make('status', 'Status')->type('select')->options(FinanceBill::STATUSES),
            Field::make('due', 'Jatuh Tempo')->type('select')
                ->options(['open' => 'Belum lunas', 'soon' => 'Jatuh tempo ≤ 7 hari', 'overdue' => 'Lewat jatuh tempo'])
                ->apply(fn ($q, $v) => match ($v) {
                    'overdue' => $q->overdue(),
                    'soon'    => $q->dueSoon(7),
                    'open'    => $q->open(),
                    default   => $q,
                }),
            Field::make('category_id', 'Kategori')->type('select')->options(self::categories()),
            Field::make('from', 'Dari Tanggal')->type('date')->apply(fn ($q, $v) => $q->whereDate('bill_date', '>=', $v)),
            Field::make('to', 'Sampai Tanggal')->type('date')->apply(fn ($q, $v) => $q->whereDate('bill_date', '<=', $v)),
        ];
    }

    /** Kartu ringkasan sama dengan halaman web (seluruh hutang terbuka, bukan hanya hasil filter). */
    public function listSummary(Builder $q, User $user): array
    {
        $s = FinanceBill::summary();

        return [
            ['label' => 'Total Hutang', 'value' => $s['open_total'], 'type' => 'money', 'tone' => 'info'],
            ['label' => 'Jatuh Tempo ≤ 7 Hari', 'value' => $s['due_soon_total'], 'type' => 'money', 'tone' => 'warning'],
            ['label' => 'Lewat Jatuh Tempo', 'value' => $s['overdue_total'], 'type' => 'money', 'tone' => 'danger'],
        ];
    }

    public function row(Model $m): array
    {
        $due = 'JT ' . $m->due_date?->format('d M Y') . ($m->is_overdue ? ' (lewat)' : '');

        return [
            'id'       => $m->id,
            'title'    => $m->supplier_name,
            'subtitle' => $m->bill_number . ' · ' . $due,
            'badge'    => ['label' => $m->status_label, 'tone' => $m->is_overdue ? 'danger' : (self::TONES[$m->status] ?? 'neutral')],
            'meta'     => $m->status === 'void' ? Field::formatMoney($m->amount) : 'Sisa ' . Field::formatMoney($m->remaining),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('bill_number', 'No. Tagihan'),
            Field::make('supplier_name', 'Supplier / Vendor'),
            Field::make('status', 'Status')->type('select')->options(FinanceBill::STATUSES)->badge(self::TONES),
            Field::make('category', 'Kategori')->value(fn ($m) => $m->category?->name),
            Field::make('bill_date', 'Tanggal Tagihan')->type('date'),
            Field::make('due_date', 'Jatuh Tempo')->type('date')
                ->display(fn ($v, $m) => Field::formatDate($v, 'date') . ($m && $m->is_overdue ? ' (lewat jatuh tempo)' : '')),
            Field::make('amount', 'Nominal Tagihan')->type('money'),
            Field::make('paid_amount', 'Sudah Dibayar')->type('money'),
            Field::make('remaining', 'Sisa Hutang')->type('money')->value(fn ($m) => $m->remaining),
            Field::make('description', 'Keterangan'),
            Field::make('attachment', 'Lampiran')->type('url')->value(fn ($m) => $m->attachment ? Storage::disk('public')->url($m->attachment) : null),
            Field::make('created_by', 'Dibuat oleh')->value(fn ($m) => $m->createdBy?->name),
            Field::make('created_at', 'Dibuat')->type('datetime'),
        ];
    }

    /** Detail + section "Riwayat Pembayaran" (sama dengan tabel di finance/bills/show). */
    public function detail(Model $m): array
    {
        $m->loadMissing(['payments.account', 'payments.transaction']);

        $pays = $m->payments->sortByDesc(fn ($p) => [$p->paid_at?->format('Y-m-d'), $p->id])->map(function ($p) {
            $info = collect([
                $p->paid_at ? Field::formatDate($p->paid_at, 'date') : null,
                $p->account?->name,
                $p->transaction?->trx_number,
                $p->notes,
            ])->filter()->implode(' · ');
            return ['label' => $info ?: 'Pembayaran', 'value' => (float) $p->amount, 'display' => Field::formatMoney($p->amount)];
        })->values()->all();

        $out = ['fields' => $this->resolveFields($this->detailFields(), $m)];
        if ($pays) $out['sections'] = [['title' => 'Riwayat Pembayaran', 'fields' => $pays]];

        return $out;
    }

    /** Input sama dengan finance/bills/form. */
    public function formFields(): array
    {
        return [
            Field::make('supplier_name', 'Nama Supplier / Vendor')->required()->max(150)->placeholder('mis. PT Upstream Net'),
            Field::make('category_id', 'Kategori Pengeluaran')->type('select')->options(self::categories())
                ->help('Dipakai sebagai kategori transaksi pengeluaran saat dibayar'),
            Field::make('amount', 'Nominal Tagihan')->type('money')->required()->min(0.01),
            Field::make('bill_date', 'Tanggal Tagihan')->type('date')->required()->default(now()->toDateString()),
            Field::make('due_date', 'Jatuh Tempo')->type('date')->required()->default(now()->addDays(30)->toDateString()),
            Field::make('description', 'Keterangan')->type('textarea')->max(1000),
            Field::make('attachment', 'Lampiran')->type('file')->help('jpg, png, pdf — maks 4 MB'),
        ];
    }

    public function routes(): array
    {
        return [
            'store'  => 'finance.bills.store',
            'update' => 'finance.bills.update',
            'show'   => 'finance.bills.show',
            'edit'   => 'finance.bills.edit',
        ];
    }

    /** Tagihan void tidak bisa diubah. */
    public function allows(string $ability, Model $model): bool
    {
        if ($ability === 'edit') return $model->status !== 'void';
        return true;
    }

    public function actions(): array
    {
        return [
            // Bayar penuh/sebagian → web membuat pengeluaran kas + catat pembayaran (atomik).
            Action::make('pay', 'Bayar')->route('finance.bills.payments.store')->icon('fa-money-bill-wave')->tone('success')
                ->visible(fn ($m) => $m && in_array($m->status, FinanceBill::OPEN_STATUSES, true))
                ->fields([
                    Field::make('account_id', 'Bayar dari Akun')->type('select')->required()->options(self::accounts()),
                    Field::make('amount', 'Jumlah Bayar')->type('money')->min(0.01)->help('Kosongkan = sisa hutang (lunas)'),
                    Field::make('paid_at', 'Tanggal Bayar')->type('date')->help('Kosongkan = hari ini'),
                    Field::make('notes', 'Catatan')->max(255)->placeholder('Opsional'),
                ])
                ->fieldValues(fn ($m) => ['amount' => $m->remaining, 'paid_at' => now()->toDateString()])
                ->input(function ($m, array $data) {
                    $in = [];
                    if (!isset($data['amount']) || $data['amount'] === '' || $data['amount'] === null) {
                        $in['amount'] = $m->remaining;
                    }
                    if (empty($data['paid_at'])) {
                        $in['paid_at'] = now()->toDateString();
                    }
                    return $in;
                })
                ->confirm('Catat pembayaran ini? Akan dibuat transaksi pengeluaran pada akun yang dipilih.'),

            // Batalkan pembayaran terakhir → web menghapus pembayaran + transaksi kasnya, hitung ulang status.
            Action::make('cancel-payment', 'Batalkan Pembayaran Terakhir')->route('finance.bills.payments.destroy')->method('DELETE')
                ->icon('fa-rotate-left')->tone('danger')
                ->visible(fn ($m) => $m && $m->payments()->exists())
                ->params(function ($m) {
                    $last = $m->payments()->orderByDesc('paid_at')->orderByDesc('id')->first();
                    return [$m->getRouteKey(), $last?->getRouteKey()];
                })
                ->confirm('Batalkan pembayaran terakhir? Transaksi pengeluaran kas terkait akan dihapus dan sisa hutang bertambah kembali.'),

            // Void hanya bila belum ada pembayaran (sama dengan tombol web).
            Action::make('void', 'Batalkan Tagihan (Void)')->route('finance.bills.void.update')->method('PATCH')
                ->icon('fa-ban')->tone('danger')
                ->visible(fn ($m) => $m && $m->status !== 'void' && !$m->payments()->exists())
                ->confirm('Batalkan (void) tagihan ini? Tagihan tidak lagi dihitung sebagai hutang.'),
        ];
    }
}
