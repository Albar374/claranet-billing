<?php

namespace App\AppModules\Reseller;

use App\AppModules\Action;
use App\AppModules\Field;
use App\AppModules\Kemitraan\ResellerModule as AdminReseller;
use App\AppModules\Kemitraan\SetoranModule as AdminSetoran;
use App\AppModules\Reseller\Support\ArrayRow;
use App\Models\ResellerDeposit;
use App\Models\User;
use App\Support\ResellerSetoran;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Portal Reseller → Setoran ke ISP, tab "Per Periode": kewajiban setor per bulan (ResellerSetoran::periods)
 * — wajib, disetor, menunggu, sisa, jatuh tempo, status. Read-only; aksi "Setor Periode Ini"
 * (reseller.setoran.store) dengan nominal awal = sisa periode.
 */
class SetoranPeriodModule extends ResellerModule
{
    public const TONE = ['lunas' => 'success', 'belum' => 'warning', 'terlambat' => 'danger', 'nihil' => 'neutral'];

    public function key(): string { return 'reseller-setoran-periode'; }
    public function menuRoutes(): array { return ['reseller.setoran']; }
    public function title(): string { return 'Setoran ke ISP'; }
    public function icon(): string { return 'fa-calendar-check'; }
    public function tabLabel(): ?string { return 'Per Periode'; }

    public function query(User $user, Request $request): Builder
    {
        $rows = array_map(fn ($p) => [
            'id'            => $p['period'],
            'title'         => $p['label'],
            'revenue'       => (float) $p['obligation']['revenue'],
            'invoice_count' => (int) $p['obligation']['invoice_count'],
            'obligation'    => (float) $p['obligation']['amount'],
            'approved'      => (float) $p['approved'],
            'pending'       => (float) $p['pending'],
            'outstanding'   => (float) $p['outstanding'],
            'due_date'      => $p['due_date']?->format('Y-m-d'),
            'status'        => $p['status'],
        ], ResellerSetoran::periods($this->reseller($user), 24));

        return ArrayRow::rows($rows, [
            'title' => 'VARCHAR(100)', 'revenue' => 'DECIMAL(18,2)', 'invoice_count' => 'INT', 'obligation' => 'DECIMAL(18,2)',
            'approved' => 'DECIMAL(18,2)', 'pending' => 'DECIMAL(18,2)', 'outstanding' => 'DECIMAL(18,2)',
            'due_date' => 'VARCHAR(10)', 'status' => 'VARCHAR(20)',
        ]);
    }

    public function filters(): array
    {
        return [Field::make('status', 'Status')->type('select')->options(AdminReseller::PERIOD_STATUS)
            ->apply(fn ($q, $v) => $q->where('v.status', $v))];
    }

    public function listSummary(Builder $q, User $user): array
    {
        return SetoranModule::summaryStats($this->reseller($user));
    }

    public function row(Model $m): array
    {
        return [
            'id'       => $m->id,
            'title'    => $m->title,
            'subtitle' => 'Wajib ' . Field::formatMoney($m->obligation) . ' · disetor ' . Field::formatMoney($m->approved),
            'badge'    => ['label' => AdminReseller::PERIOD_STATUS[$m->status] ?? $m->status, 'tone' => self::TONE[$m->status] ?? 'neutral'],
            'meta'     => 'Sisa ' . Field::formatMoney($m->outstanding) . ' · jatuh tempo ' . ($m->due_date ? Field::formatDate($m->due_date, 'date') : '-'),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('title', 'Periode'),
            Field::make('status', 'Status')->type('select')->options(AdminReseller::PERIOD_STATUS)->badge(self::TONE),
            Field::make('invoice_count', 'Invoice Lunas')->type('number'),
            Field::make('revenue', 'Pendapatan (tanpa biaya admin)')->money(),
            Field::make('obligation', 'Kewajiban Setor')->money(),
            Field::make('approved', 'Sudah Disetor (diterima)')->money(),
            Field::make('pending', 'Menunggu Verifikasi')->money(),
            Field::make('outstanding', 'Sisa')->money(),
            Field::make('due_date', 'Jatuh Tempo')->type('date'),
        ];
    }

    /** + aturan setoran & daftar setoran periode ini. */
    public function detail(Model $m): array
    {
        $r = $this->reseller();
        $deps = ResellerDeposit::where('reseller_id', $r->id)->where('period', $m->id)->latest()->get()
            ->map(fn ($d) => self::line(
                Field::formatDate($d->created_at) . ' · ' . (AdminSetoran::STATUS[$d->status] ?? $d->status)
                    . ($d->reject_reason ? ' · ' . $d->reject_reason : ''),
                (float) $d->amount, Field::formatMoney($d->amount)))->all();

        return [
            'fields'   => $this->resolveFields($this->detailFields(), $m),
            'sections' => [
                ['title' => 'Aturan Setoran', 'fields' => [self::line('Aturan', null, AdminReseller::setoranRule($r))]],
                ['title' => 'Setoran Periode Ini', 'fields' => $deps ?: [self::line('Belum ada setoran', null)]],
            ],
        ];
    }

    public function actions(): array
    {
        $fields = array_values(array_filter(AdminSetoran::depositFields(false, true), fn (Field $f) => $f->key() !== 'period'));
        return [
            Action::make('setor', 'Setor Periode Ini')->route('reseller.setoran.store')->icon('fa-hand-holding-dollar')->tone('success')
                ->params(fn () => [])
                ->visible(fn ($m) => $m && (float) $m->outstanding > 0)
                ->fields($fields)
                ->fieldValues(fn ($m) => ['amount' => (float) $m->outstanding])
                ->input(fn ($m, $data) => ['period' => $m?->id])
                ->confirm('Ajukan setoran periode ini ke admin?'),
        ];
    }
}
