<?php

namespace App\AppModules\Operasional;

use App\AppModules\Field;
use App\AppModules\Operasional\Hr\CommissionRule;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Absensi → Komisi, tab "Aturan": aturan komisi (pelanggan baru / tiket selesai, nominal tetap / % paket).
 * Tulis = absensi.commissions.rules.store/update/destroy. Kontrak: docs/hr-finance-v2-contract.md §5 & §11.
 */
class AbsensiCommissionRuleModule extends OperasionalModule
{
    public function key(): string { return 'hr-commission-rules'; }
    public function menuRoutes(): array { return ['absensi.commissions.index']; }
    public function title(): string { return 'Aturan Komisi'; }
    public function tabLabel(): ?string { return 'Aturan'; }
    public function icon(): string { return 'fa-sliders'; }

    public function query(User $user, Request $request): Builder
    {
        return CommissionRule::query();
    }

    public function defaultSort(): array { return ['name', 'asc']; }
    public function sortable(): array { return ['name' => 'Nama', 'amount' => 'Nominal']; }
    public function searchable(): array { return ['name']; }

    public function filters(): array
    {
        return [
            Field::make('source', 'Sumber')->type('select')->options(CommissionRule::SOURCES),
            $this->statusFilter(),
        ];
    }

    private static function amountLabel(Model $m): string
    {
        return $m->amount_type === 'PERCENT_PACKAGE'
            ? rtrim(rtrim(number_format((float) $m->amount, 2, ',', '.'), '0'), ',') . '% harga paket'
            : self::rupiah($m->amount);
    }

    public function row(Model $m): array
    {
        return [
            'id'       => $m->id,
            'title'    => $m->name,
            'subtitle' => (CommissionRule::SOURCES[$m->source] ?? $m->source) . ($m->ticket_type ? ' · tiket ' . $m->ticket_type : ''),
            'badge'    => self::activeBadge((bool) $m->is_active),
            'meta'     => self::amountLabel($m),
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('name', 'Nama'),
            Field::make('source', 'Sumber')->type('select')->options(CommissionRule::SOURCES),
            Field::make('amount', 'Nominal')->display(fn ($v, $m) => $m ? self::amountLabel($m) : (string) $v),
            Field::make('is_active', 'Aktif')->type('toggle'),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('name', 'Nama Aturan'),
            Field::make('source', 'Sumber')->type('select')->options(CommissionRule::SOURCES),
            Field::make('ticket_type', 'Jenis Tiket')->display(fn ($v) => $v ?: 'Semua jenis'),
            Field::make('amount_type', 'Jenis Nominal')->type('select')->options(CommissionRule::AMOUNT_TYPES),
            Field::make('amount', 'Nominal')->display(fn ($v, $m) => $m ? self::amountLabel($m) : (string) $v),
            Field::make('is_active', 'Aktif')->type('toggle'),
        ];
    }

    private static function ticketTypes(): array
    {
        try {
            return DB::table('tickets')->whereNotNull('type')->where('type', '!=', '')->distinct()->orderBy('type')->pluck('type', 'type')->all();
        } catch (\Throwable) {
            return [];
        }
    }

    public function formFields(): array
    {
        return [
            Field::make('name', 'Nama Aturan')->required()->max(100),
            Field::make('source', 'Sumber')->type('select')->options(CommissionRule::SOURCES)->required()->default('NEW_CUSTOMER'),
            Field::make('ticket_type', 'Jenis Tiket')->type('select')->options(fn () => self::ticketTypes())
                ->showIf('source', '=', 'TICKET_RESOLVED')->help('Kosongkan = semua jenis tiket'),
            Field::make('amount_type', 'Jenis Nominal')->type('select')->options(CommissionRule::AMOUNT_TYPES)->required()->default('FIXED'),
            Field::make('amount', 'Nominal (Rp)')->money()->min(0)->showIf('amount_type', '=', 'FIXED'),
            Field::make('amount_percent', 'Persentase Harga Paket (%)')->type('number')->min(0)->max(100)
                ->value(fn ($m) => $m->amount)->showIf('amount_type', '=', 'PERCENT_PACKAGE'),
            Field::make('is_active', 'Aktif')->type('toggle')->default(true),
        ];
    }

    /** Rupiah & persen sama-sama input web `amount` — pakai yang sesuai jenis nominal. */
    public function toWebInput(array $data, string $mode, ?Model $model = null): array
    {
        $input = parent::toWebInput($data, $mode, $model);
        unset($input['amount_percent']);
        $type = $data['amount_type'] ?? $model?->amount_type ?? 'FIXED';
        $src = $type === 'PERCENT_PACKAGE' ? ($data['amount_percent'] ?? null) : ($data['amount'] ?? null);
        if ($src !== null && $src !== '') $input['amount'] = $src;
        return $input;
    }

    public function routes(): array
    {
        return [
            'store'   => 'absensi.commissions.rules.store',
            'update'  => 'absensi.commissions.rules.update',
            'destroy' => 'absensi.commissions.rules.destroy',
        ];
    }
}
