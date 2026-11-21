<?php

namespace App\AppModules\Keuangan;

use App\AppModules\AppModule;
use App\AppModules\Field;
use App\Models\AccAccount;
use App\Models\User;
use App\Services\AccountingService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Finance → Akuntansi → Bagan Akun (AccountingController::accounts*): daftar COA + saldo, tambah/ubah/hapus
 * akun manual. Akun kas mengikuti Akun Kas & Bank (web hanya mengizinkan ubah kode).
 */
class AccAccountModule extends AppModule
{
    /** Saldo per akun (cache per request). */
    private ?array $bal = null;

    public function key(): string { return 'finance-acc-accounts'; }
    public function menuRoutes(): array { return ['finance.accounting.accounts.index']; }
    public function title(): string { return 'Bagan Akun (COA)'; }
    public function icon(): string { return 'fa-sitemap'; }

    public function query(User $user, Request $request): Builder
    {
        return AccAccount::query()->with(['parent', 'financeCategory'])->withCount(['lines', 'children']);
    }

    public function defaultSort(): array { return ['code', 'asc']; }
    public function sortable(): array { return ['code' => 'Kode', 'name' => 'Nama']; }
    public function searchable(): array { return ['code', 'name', 'description']; }

    public function filters(): array
    {
        return [
            Field::make('type', 'Tipe')->type('select')->options(AccAccount::TYPES),
            Field::make('status', 'Status')->type('select')->options(['active' => 'Aktif', 'inactive' => 'Nonaktif'])
                ->apply(fn ($q, $v) => $q->where('is_active', $v === 'active')),
        ];
    }

    private function balance(AccAccount $a): float
    {
        $this->bal ??= app(AccountingService::class)->sums(null, null, true);
        $s = $this->bal[$a->id] ?? ['d' => 0.0, 'c' => 0.0];
        return round($a->signed($s['d'], $s['c']), 2);
    }

    private static function source(AccAccount $a): string
    {
        return $a->finance_account_id ? 'Akun Kas & Bank'
            : ($a->finance_category_id ? 'Kategori: ' . ($a->financeCategory->name ?? '-') : ($a->system_key ? 'Sistem' : 'Manual'));
    }

    public function row(Model $m): array
    {
        return [
            'id'       => $m->id,
            'title'    => $m->code . ' ' . $m->name,
            'subtitle' => $m->type_label . ' · ' . self::source($m) . ($m->parent ? ' · induk ' . $m->parent->code : ''),
            'badge'    => $m->is_active
                ? ['label' => $m->type_label, 'tone' => AccAccount::TYPE_TONES[$m->type] ?? 'neutral']
                : ['label' => 'Nonaktif', 'tone' => 'neutral'],
            'meta'     => (int) $m->children_count > 0 ? 'Akun induk' : Field::formatMoney($this->balance($m)),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('code', 'Kode'),
            Field::make('name', 'Nama Akun'),
            Field::make('type', 'Tipe')->type('select')->options(AccAccount::TYPES)->badge(AccAccount::TYPE_TONES),
            Field::make('normal_balance', 'Saldo Normal')->display(fn ($v) => $v === 'DEBIT' ? 'Debit' : 'Kredit'),
            Field::make('parent', 'Akun Induk')->value(fn ($m) => $m->parent ? $m->parent->code . ' ' . $m->parent->name : null),
            Field::make('source', 'Sumber')->value(fn ($m) => self::source($m)),
            Field::make('opening_balance', 'Saldo Awal')->type('money'),
            Field::make('balance', 'Saldo Saat Ini')->type('money')->value(fn ($m) => (int) $m->children_count > 0
                ? app(AccountingService::class)->accountBalance($m) : $this->balance($m)),
            Field::make('description', 'Keterangan'),
            Field::make('is_active', 'Aktif')->type('toggle'),
            Field::make('lines_count', 'Jumlah Baris Jurnal')->type('number'),
        ];
    }

    /** Input modal web finance/accounting/accounts. */
    public function formFields(): array
    {
        return [
            Field::make('code', 'Kode Akun')->required()->max(20)->placeholder('mis. 1-1400'),
            Field::make('name', 'Nama Akun')->required()->max(150)->help('Akun kas: nama mengikuti Akun Kas & Bank (diabaikan)'),
            Field::make('type', 'Tipe')->type('select')->required()->options(AccAccount::TYPES)->default('ASSET')
                ->help('Tipe akun sistem & akun kas tidak bisa diubah'),
            Field::make('parent_id', 'Akun Induk')->type('select')->options(fn () => AccAccount::whereNull('finance_account_id')
                ->whereNull('finance_category_id')->orderBy('code')->get()
                ->mapWithKeys(fn ($a) => [$a->id => $a->code . ' ' . $a->name . ' (' . $a->type_label . ')'])->all())
                ->help('Harus bertipe sama'),
            Field::make('opening_balance', 'Saldo Awal')->type('money')->default(0)
                ->help('Hanya aset/kewajiban/ekuitas; dijurnal lawan 3-9000 Saldo Awal'),
            Field::make('description', 'Keterangan')->max(255),
            Field::make('is_active', 'Aktif')->type('toggle')->default(true),
        ];
    }

    public function routes(): array
    {
        return [
            'store'   => 'finance.accounting.accounts.store',
            'update'  => 'finance.accounting.accounts.update',
            'destroy' => 'finance.accounting.accounts.destroy',
        ];
    }

    /** Sama dengan tombol web: akun sistem/kas/induk/terpakai tidak bisa dihapus. */
    public function allows(string $ability, Model $m): bool
    {
        if ($ability === 'delete') {
            return !$m->system_key && !$m->finance_account_id && (int) $m->children_count === 0 && (int) $m->lines_count === 0;
        }
        return true;
    }
}
