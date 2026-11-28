<?php

namespace App\AppModules\Kolektor;

use App\AppModules\Action;
use App\AppModules\AppModule;
use App\AppModules\Field;
use App\Models\User;
use App\Support\Features\Collector\Collector;
use App\Support\Features\Collector\CollectorDeposit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Kolektor Lapangan (menu web collector.index) untuk kasir/admin di aplikasi: daftar setoran semua kolektor,
 * aksi "Terima" (jumlah aktual → selisih tercatat) & "Tolak" → route web collector.deposits.update /
 * collector.deposits.reject.update. Penugasan, rekap & pengaturan tetap di halaman web.
 */
class CollectorReviewModule extends AppModule
{
    public function key(): string { return 'kolektor-setoran'; }
    public function title(): string { return 'Setoran Kolektor'; }
    public function icon(): string { return 'fa-person-walking'; }
    public function menuRoutes(): array { return ['collector.index']; }
    public function permission(): string { return 'collector.index'; }

    public function canView(User $user): bool
    {
        return Collector::ready() && parent::canView($user);
    }

    public function query(User $user, Request $request): Builder
    {
        return CollectorDeposit::query()->with(['user:id,name', 'reviewer:id,name']);
    }

    public function defaultSort(): array { return ['id', 'desc']; }
    public function sortable(): array { return ['id' => 'Terbaru', 'deposit_date' => 'Tanggal', 'expected_amount' => 'Nominal']; }
    public function searchable(): array { return ['number']; }

    public function filters(): array
    {
        return [
            Field::make('status', 'Status')->type('select')->options(CollectorDeposit::STATUSES)->default('pending'),
            Field::make('user_id', 'Kolektor')->type('select')->options(fn () => User::whereIn('id',
                CollectorDeposit::query()->distinct()->pluck('user_id'))->orderBy('name')->pluck('name', 'id')->all()),
        ];
    }

    public function listSummary(Builder $q, User $user): array
    {
        $row = (clone $q)->setEagerLoads([])->reorder()
            ->selectRaw("SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_n,
                COALESCE(SUM(CASE WHEN status = 'pending' THEN declared_amount ELSE 0 END), 0) as pending_s,
                COALESCE(SUM(CASE WHEN status = 'approved' THEN variance ELSE 0 END), 0) as variance")->toBase()->first();
        return [
            ['label' => 'Menunggu', 'value' => (int) ($row->pending_n ?? 0), 'type' => 'number', 'tone' => 'warning'],
            ['label' => 'Nilai Menunggu', 'value' => (float) ($row->pending_s ?? 0), 'type' => 'money'],
            ['label' => 'Total Selisih', 'value' => (float) ($row->variance ?? 0), 'type' => 'money', 'tone' => (float) ($row->variance ?? 0) < 0 ? 'danger' : 'neutral'],
        ];
    }

    public function row(Model $m): array
    {
        return [
            'id'       => $m->id,
            'title'    => ($m->user?->name ?? ('User #' . $m->user_id)) . ' · ' . ($m->number ?? '#' . $m->id),
            'subtitle' => ($m->deposit_date?->format('d/m/Y') ?? '-') . ' · ' . $m->collections_count . ' tagihan · tertagih ' . Field::formatMoney($m->expected_amount),
            'badge'    => ['label' => $m->statusLabel(), 'tone' => CollectorDeposit::STATUS_TONE[$m->status] ?? 'neutral'],
            'meta'     => 'Diserahkan ' . Field::formatMoney($m->declared_amount)
                . ($m->status === 'approved' ? ' · selisih ' . Field::formatMoney($m->variance) : ''),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('number', 'No. Setoran'),
            Field::make('collector', 'Kolektor')->value(fn ($m) => $m->user?->name),
            Field::make('deposit_date', 'Tanggal')->type('date'),
            Field::make('status', 'Status')->type('select')->options(CollectorDeposit::STATUSES)->badge(CollectorDeposit::STATUS_TONE),
            Field::make('collections_count', 'Jumlah Tagihan')->type('number'),
            Field::make('expected_amount', 'Tertagih')->type('money'),
            Field::make('declared_amount', 'Diserahkan Kolektor')->type('money'),
            Field::make('received_amount', 'Diterima Kasir')->type('money'),
            Field::make('variance', 'Selisih (diterima − tertagih)')->type('money'),
            Field::make('note', 'Catatan Kolektor')->type('textarea'),
            Field::make('reviewer', 'Ditinjau oleh')->value(fn ($m) => $m->reviewer?->name),
            Field::make('reviewed_at', 'Ditinjau')->type('datetime'),
            Field::make('review_note', 'Catatan Kasir')->type('textarea'),
        ];
    }

    public function actions(): array
    {
        return [
            Action::make('terima', 'Terima Setoran')->route('collector.deposits.update')->method('PUT')->icon('fa-check')->tone('success')
                ->visible(fn ($m) => $m && $m->status === 'pending')
                ->fields([
                    Field::make('received_amount', 'Jumlah Diterima')->type('money')->required()->min(0)
                        ->help('Hitung uang fisik; selisih terhadap tertagih tercatat otomatis'),
                    Field::make('review_note', 'Catatan')->max(255)->placeholder('Opsional'),
                ])
                ->fieldValues(fn ($m) => ['received_amount' => (float) $m->declared_amount])
                ->confirm('Terima setoran dengan jumlah ini?'),
            Action::make('tolak', 'Tolak')->route('collector.deposits.reject.update')->method('PUT')->icon('fa-xmark')->tone('danger')
                ->visible(fn ($m) => $m && $m->status === 'pending')
                ->fields([Field::make('review_note', 'Alasan Penolakan')->required()->max(255)])
                ->confirm('Tolak setoran ini? Tagihan tunai dikembalikan ke kolektor untuk disetor ulang.'),
        ];
    }
}
