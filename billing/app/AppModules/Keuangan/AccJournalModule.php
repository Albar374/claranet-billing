<?php

namespace App\AppModules\Keuangan;

use App\AppModules\Action;
use App\AppModules\AppModule;
use App\AppModules\Field;
use App\Models\AccJournal;
use App\Models\User;
use App\Services\AccountingService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Finance → Akuntansi → Jurnal Umum (AccountingController::journals*): daftar & detail jurnal (otomatis dari
 * Transaksi Kas, saldo awal, manual), tambah jurnal manual (baris berulang, wajib seimbang), batalkan jurnal manual.
 */
class AccJournalModule extends AppModule
{
    public const STATUS_TONES = ['POSTED' => 'success', 'VOID' => 'neutral'];

    public function key(): string { return 'finance-acc-journals'; }
    public function menuRoutes(): array { return ['finance.accounting.journals.index']; }
    public function title(): string { return 'Jurnal Umum'; }
    public function icon(): string { return 'fa-book-open'; }

    public function query(User $user, Request $request): Builder
    {
        return AccJournal::query()->with(['lines.account', 'createdBy']);
    }

    public function defaultSort(): array { return ['journal_date', 'desc']; }
    public function sortable(): array { return ['journal_date' => 'Tanggal', 'total' => 'Nilai', 'created_at' => 'Dibuat']; }
    public function searchable(): array { return ['journal_number', 'description']; }

    public function filters(): array
    {
        return [
            Field::make('source_type', 'Sumber')->type('select')->options(AccJournal::SOURCES),
            Field::make('status', 'Status')->type('select')->options(AccJournal::STATUSES),
            Field::make('from', 'Dari Tanggal')->type('date')->apply(fn ($q, $v) => $q->whereDate('journal_date', '>=', $v)),
            Field::make('to', 'Sampai Tanggal')->type('date')->apply(fn ($q, $v) => $q->whereDate('journal_date', '<=', $v)),
        ];
    }

    public function listSummary(Builder $q, User $user): array
    {
        $q->where('status', 'POSTED');
        return [
            ['label' => 'Jurnal Diposting', 'value' => (clone $q)->count(), 'type' => 'number', 'tone' => 'info'],
            ['label' => 'Total Nilai', 'value' => (float) (clone $q)->sum('total'), 'type' => 'money', 'tone' => 'success'],
        ];
    }

    public function row(Model $m): array
    {
        $accounts = $m->lines->map(fn ($l) => $l->account?->code)->filter()->unique()->implode(', ');

        return [
            'id'       => $m->id,
            'title'    => $m->description,
            'subtitle' => $m->journal_number . ' · ' . $m->journal_date?->format('d M Y') . ' · ' . $m->source_label . ($accounts ? ' · ' . $accounts : ''),
            'badge'    => ['label' => $m->status_label, 'tone' => self::STATUS_TONES[$m->status] ?? 'neutral'],
            'meta'     => Field::formatMoney($m->total),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('journal_number', 'No. Jurnal'),
            Field::make('journal_date', 'Tanggal')->type('date'),
            Field::make('description', 'Keterangan'),
            Field::make('source_type', 'Sumber')->type('select')->options(AccJournal::SOURCES),
            Field::make('status', 'Status')->type('select')->options(AccJournal::STATUSES)->badge(self::STATUS_TONES),
            Field::make('total', 'Total')->type('money'),
            Field::make('created_by', 'Dibuat oleh')->value(fn ($m) => $m->createdBy?->name),
            Field::make('created_at', 'Dibuat')->type('datetime'),
        ];
    }

    /** Detail + section baris jurnal (Dr/Cr per akun, sama dengan finance/accounting/journals/show). */
    public function detail(Model $m): array
    {
        $lines = $m->lines->map(function ($l) {
            $d = (float) $l->debit;
            $c = (float) $l->credit;
            $label = ($d > 0 ? 'Dr ' : 'Cr ') . ($l->account ? $l->account->code . ' ' . $l->account->name : '-') . ($l->memo ? ' · ' . $l->memo : '');
            return ['label' => $label, 'value' => $d > 0 ? $d : $c, 'display' => Field::formatMoney($d > 0 ? $d : $c)];
        })->values()->all();

        $out = ['fields' => $this->resolveFields($this->detailFields(), $m)];
        if ($lines) $out['sections'] = [['title' => 'Baris Jurnal', 'fields' => $lines]];

        return $out;
    }

    /** Form jurnal manual (finance/accounting/journals/create): tanggal, keterangan, baris akun debit/kredit. */
    public function formFields(): array
    {
        $accounts = fn () => app(AccountingService::class)->postableAccounts()
            ->mapWithKeys(fn ($a) => [$a->id => $a->code . ' ' . $a->name . ' (' . $a->type_label . ')'])->all();

        return [
            Field::make('journal_date', 'Tanggal')->type('date')->required()->default(now()->toDateString())->on('create'),
            Field::make('description', 'Keterangan')->required()->max(255)->placeholder('mis. Setoran modal pemilik')->on('create'),
            Field::repeater('lines', 'Baris Jurnal')->min(2)->on('create')
                ->fields([
                    Field::make('account_id', 'Akun')->type('select')->required()->options($accounts),
                    Field::make('debit', 'Debit')->money()->min(0),
                    Field::make('credit', 'Kredit')->money()->min(0),
                    Field::make('memo', 'Memo')->max(255),
                ])
                ->help('Isi debit ATAU kredit per baris; total debit harus sama dengan total kredit. Akun kas diisi lewat Transaksi Kas.'),
        ];
    }

    public function routes(): array
    {
        return [
            'store' => 'finance.accounting.journals.store',
            'show'  => 'finance.accounting.journals.show',
        ];
    }

    /** Jurnal tidak bisa diubah/dihapus — hanya dibatalkan (VOID) bila manual. */
    public function allows(string $ability, Model $model): bool
    {
        return !in_array($ability, ['edit', 'delete'], true);
    }

    public function actions(): array
    {
        return [
            Action::make('void', 'Batalkan Jurnal')->route('finance.accounting.journals.void.update')
                ->icon('fa-ban')->tone('danger')
                ->visible(fn ($m) => $m && $m->source_type === AccJournal::SOURCE_MANUAL && $m->status === 'POSTED')
                ->fields([Field::make('reason', 'Alasan')->max(255)])
                ->confirm('Batalkan jurnal manual ini? Jurnal berstatus VOID dan tidak dihitung di laporan.'),
        ];
    }
}
