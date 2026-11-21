<?php

namespace App\AppModules\Kemitraan;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Models\CommissionDeduction;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Kemitraan → Pengaturan Bagi Hasil (KemitraanController::deduction*). Beban biaya reseller (persen
 * dari pendapatan setelah pajak atau nominal tetap). CRUD lewat kemitraan.deductions.*; aksi global
 * atur persentase PPh 21 (kemitraan.deductions.pph21).
 */
class DeductionModule extends KemitraanModule
{
    public const VALUE_TYPES = ['percent' => 'Persen (%)', 'nominal' => 'Nominal (Rp)'];

    public function key(): string { return 'kemitraan-deductions'; }
    public function menuRoutes(): array { return ['kemitraan.deductions']; }
    public function title(): string { return 'Pengaturan Bagi Hasil'; }
    public function icon(): string { return 'fa-sliders'; }

    public function query(User $user, Request $request): Builder
    {
        // Jumlah reseller pemakai (pivot reseller_deduction).
        return CommissionDeduction::query()->select('commission_deductions.*')
            ->selectSub(DB::table('reseller_deduction')->selectRaw('COUNT(*)')
                ->whereColumn('reseller_deduction.commission_deduction_id', 'commission_deductions.id'), 'resellers_count')
            ->orderBy('sort_order')->orderBy('id');
    }

    public function searchable(): array { return ['name']; }
    public function defaultSort(): array { return []; }
    public function sortable(): array { return ['name' => 'Nama', 'sort_order' => 'Urutan']; }

    public function filters(): array
    {
        return [$this->statusFilter()];
    }

    private static function valueLabel(Model $m): string
    {
        return $m->value_type === 'nominal' ? Field::formatMoney($m->nominal) : rtrim(rtrim((string) $m->percent, '0'), '.') . '%';
    }

    public function row(Model $m): array
    {
        return [
            'id'       => $m->id,
            'title'    => $m->name,
            'subtitle' => self::valueLabel($m) . ' · urutan ' . (int) $m->sort_order,
            'badge'    => self::activeBadge((bool) $m->is_active),
            'meta'     => (int) $m->resellers_count . ' reseller · PPh 21 ' . Field::formatNumber(setting('pph21_percent', 2.5)) . '%',
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('name', 'Nama Beban'),
            Field::make('value', 'Nilai')->value(fn ($m) => self::valueLabel($m)),
            Field::make('is_active', 'Aktif')->type('toggle'),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('name', 'Nama Beban'),
            Field::make('value_type', 'Jenis Nilai')->type('select')->options(self::VALUE_TYPES),
            Field::make('percent', 'Persen')->type('number')->display(fn ($v) => $v !== null ? Field::formatNumber($v) . '%' : '-'),
            Field::make('nominal', 'Nominal')->money(),
            Field::make('sort_order', 'Urutan')->type('number'),
            Field::make('is_active', 'Aktif')->type('toggle'),
            Field::make('resellers_count', 'Dipakai Reseller')->type('number'),
            Field::make('pph21', 'PPh 21 (global)')->value(fn () => (float) setting('pph21_percent', 2.5))
                ->display(fn ($v) => Field::formatNumber($v) . '%'),
        ];
    }

    /** Modal beban biaya (kemitraan/deductions.blade.php). */
    public function formFields(): array
    {
        return [
            Field::make('name', 'Nama Beban')->required()->max(100),
            Field::make('value_type', 'Jenis Nilai')->type('select')->required()->options(self::VALUE_TYPES)->default('percent'),
            Field::make('percent', 'Persen (%)')->type('number')->min(0)->max(100)->showIf('value_type', '=', 'percent'),
            Field::make('nominal', 'Nominal')->money()->min(0)->showIf('value_type', '=', 'nominal'),
            Field::make('sort_order', 'Urutan')->type('number')->min(0)->default(0),
            Field::make('is_active', 'Aktif')->type('toggle')->default(true),
        ];
    }

    public function routes(): array
    {
        return [
            'store'   => 'kemitraan.deductions.store',
            'update'  => 'kemitraan.deductions.update',
            'destroy' => 'kemitraan.deductions.destroy',
        ];
    }

    public function actions(): array
    {
        return [
            Action::make('pph21', 'Atur PPh 21')->route('kemitraan.deductions.pph21')->icon('fa-percent')->global()
                ->fields([Field::make('pph21_percent', 'PPh 21 (%)')->type('number')->required()->min(0)->max(100)
                    ->default((float) setting('pph21_percent', 2.5))->help('Saat ini ' . Field::formatNumber(setting('pph21_percent', 2.5)) . '%')]),
        ];
    }
}
