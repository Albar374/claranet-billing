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
 * Tagih Lapangan → tab "Setoran": riwayat setoran milik kolektor yang login + aksi global "Ajukan Setoran"
 * (route web collector.tasks.deposit.store) untuk semua tunai yang belum disetor.
 */
class CollectorDepositModule extends AppModule
{
    public function key(): string { return 'setoran-kolektor'; }
    public function title(): string { return 'Setoran Saya'; }
    public function icon(): string { return 'fa-cash-register'; }
    public function tabLabel(): ?string { return 'Setoran'; }
    public function menuRoutes(): array { return ['collector.tasks']; }
    public function permission(): string { return 'collector.tasks'; }

    public function canView(User $user): bool
    {
        return Collector::enabled() && parent::canView($user);
    }

    public function query(User $user, Request $request): Builder
    {
        return CollectorDeposit::query()->with('reviewer:id,name')->where('user_id', $user->id);
    }

    public function defaultSort(): array { return ['id', 'desc']; }
    public function sortable(): array { return ['id' => 'Terbaru', 'deposit_date' => 'Tanggal']; }
    public function searchable(): array { return ['number']; }

    public function filters(): array
    {
        return [Field::make('status', 'Status')->type('select')->options(CollectorDeposit::STATUSES)];
    }

    public function listSummary(Builder $q, User $user): array
    {
        [$n, $held] = Collector::heldCash((int) $user->id);
        $pending = (float) CollectorDeposit::where('user_id', $user->id)->where('status', 'pending')->sum('expected_amount');
        return [
            ['label' => 'Belum Disetor', 'value' => $held, 'type' => 'money', 'tone' => 'success'],
            ['label' => 'Pembayaran', 'value' => $n, 'type' => 'number'],
            ['label' => 'Menunggu Kasir', 'value' => $pending, 'type' => 'money', 'tone' => 'warning'],
        ];
    }

    public function row(Model $m): array
    {
        return [
            'id'       => $m->id,
            'title'    => $m->number ?? ('Setoran #' . $m->id),
            'subtitle' => ($m->deposit_date?->format('d/m/Y') ?? '-') . ' · ' . $m->collections_count . ' tagihan',
            'badge'    => ['label' => $m->statusLabel(), 'tone' => CollectorDeposit::STATUS_TONE[$m->status] ?? 'neutral'],
            'meta'     => Field::formatMoney($m->declared_amount)
                . ($m->status === 'approved' ? ' · diterima ' . Field::formatMoney($m->received_amount)
                    . ((float) $m->variance != 0.0 ? ' (selisih ' . Field::formatMoney($m->variance) . ')' : '') : ''),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('number', 'No. Setoran'),
            Field::make('deposit_date', 'Tanggal')->type('date'),
            Field::make('status', 'Status')->type('select')->options(CollectorDeposit::STATUSES)->badge(CollectorDeposit::STATUS_TONE),
            Field::make('collections_count', 'Jumlah Tagihan')->type('number'),
            Field::make('expected_amount', 'Tertagih')->type('money'),
            Field::make('declared_amount', 'Diserahkan')->type('money'),
            Field::make('received_amount', 'Diterima Kasir')->type('money'),
            Field::make('variance', 'Selisih')->type('money'),
            Field::make('note', 'Catatan Saya')->type('textarea'),
            Field::make('reviewer', 'Ditinjau oleh')->value(fn ($m) => $m->reviewer?->name),
            Field::make('reviewed_at', 'Ditinjau')->type('datetime'),
            Field::make('review_note', 'Catatan Kasir')->type('textarea'),
        ];
    }

    public function actions(): array
    {
        $held = 0.0;
        $n = 0;
        if ($this->user && Collector::ready()) {
            [$n, $held] = Collector::heldCash((int) $this->user->id);
        }
        return [
            Action::make('setor', 'Ajukan Setoran')->route('collector.tasks.deposit.store')->global()->params(fn () => [])
                ->icon('fa-cash-register')->tone('success')
                ->fields([
                    Field::make('declared_amount', 'Jumlah Diserahkan')->type('money')->required()->min(0)->default($held)
                        ->help('Tunai belum disetor: ' . Field::formatMoney($held) . " ({$n} pembayaran)"),
                    Field::make('deposit_date', 'Tanggal Setoran')->type('date')->default(now()->toDateString())
                        ->help('Pembayaran sampai tanggal ini yang belum disetor ikut disetor'),
                    Field::make('note', 'Catatan')->max(255)->placeholder('Opsional'),
                ])
                ->confirm('Ajukan setoran semua tunai yang belum disetor ke kasir?'),
        ];
    }
}
