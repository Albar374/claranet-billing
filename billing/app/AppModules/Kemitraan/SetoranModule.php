<?php

namespace App\AppModules\Kemitraan;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Models\Reseller;
use App\Models\ResellerDeposit;
use App\Models\User;
use App\Support\ResellerSetoran;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

/**
 * Kemitraan → Request → Setoran Mitra (KemitraanSetoranController::index). Setoran reseller mode
 * "Setoran ke ISP": filter status/reseller/periode, cari nama reseller. Tambah = catat setoran langsung
 * diterima (kemitraan.setoran.store); aksi Setujui / Tolak (alasan) untuk setoran menunggu.
 */
class SetoranModule extends KemitraanModule
{
    public const STATUS = ['pending' => 'Menunggu', 'approved' => 'Diterima', 'rejected' => 'Ditolak'];
    public const TONE = ['pending' => 'warning', 'approved' => 'success', 'rejected' => 'danger'];
    public const METHODS = ['transfer' => 'Transfer Bank', 'cash' => 'Tunai', 'gateway' => 'Payment Gateway'];

    public function key(): string { return 'kemitraan-setoran'; }
    public function menuRoutes(): array { return ['kemitraan.setoran.index']; }
    public function title(): string { return 'Setoran Mitra'; }
    public function icon(): string { return 'fa-hand-holding-dollar'; }

    public function query(User $user, Request $request): Builder
    {
        $q = self::scopeSafeReseller(ResellerDeposit::with(['reseller', 'submitter', 'approver']));
        if (($s = $this->takeSearch($request)) !== '') {
            $q->whereHas('reseller', fn ($r) => $r->where('name', 'like', "%{$s}%")->orWhere('owner_name', 'like', "%{$s}%"));
        }
        return $q;
    }

    public function searchable(): array { return ['reseller.name']; }
    public function sortable(): array { return ['created_at' => 'Terbaru', 'period' => 'Periode', 'amount' => 'Jumlah']; }

    public function filters(): array
    {
        return [
            Field::make('status', 'Status')->type('select')->options(self::STATUS),
            $this->resellerFilter(),
            Field::make('period', 'Periode')->type('select')->options(fn () => self::pastMonths()),
        ];
    }

    public function listSummary(Builder $q, User $user): array
    {
        return [
            ['label' => 'Menunggu verifikasi', 'value' => (float) (clone $q)->where('status', ResellerDeposit::STATUS_PENDING)->sum('amount'), 'type' => 'money', 'tone' => 'warning'],
            ['label' => 'Diterima', 'value' => (float) (clone $q)->where('status', ResellerDeposit::STATUS_APPROVED)->sum('amount'), 'type' => 'money', 'tone' => 'success'],
        ];
    }

    public static function periodLabel(?string $ym): string
    {
        try {
            return \Carbon\Carbon::createFromFormat('Y-m', (string) $ym)->startOfMonth()->locale('id')->translatedFormat('F Y');
        } catch (\Throwable) {
            return (string) $ym;
        }
    }

    public function row(Model $m): array
    {
        return [
            'id'       => $m->id,
            'title'    => $m->reseller?->name ?? 'Reseller #' . $m->reseller_id,
            'subtitle' => Field::formatMoney($m->amount) . ' · periode ' . self::periodLabel($m->period),
            'badge'    => ['label' => self::STATUS[$m->status] ?? $m->status, 'tone' => self::TONE[$m->status] ?? 'neutral'],
            'meta'     => (self::METHODS[$m->method] ?? $m->method) . ' · ' . Field::formatDate($m->created_at)
                . ($m->reference ? ' · Ref ' . $m->reference : ''),
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('reseller', 'Reseller')->value(fn ($m) => $m->reseller?->name),
            Field::make('period', 'Periode')->display(fn ($v) => self::periodLabel($v)),
            Field::make('amount', 'Jumlah')->money(),
            Field::make('status', 'Status')->type('select')->options(self::STATUS)->badge(self::TONE),
            Field::make('created_at', 'Diajukan')->type('datetime'),
        ];
    }

    /** URL bukti: file publik (storage/) bila ada, selain itu route stream bukti. */
    public static function proofUrl(Model $m, string $route): ?string
    {
        if (!$m->proof_path) return null;
        try {
            if (Storage::disk('public')->exists($m->proof_path)) return asset('storage/' . $m->proof_path);
        } catch (\Throwable) {
            // disk publik tidak tersedia — pakai route
        }
        return Route::has($route) ? route($route, $m) : null;
    }

    public function detailFields(): array
    {
        return [
            Field::make('reseller', 'Reseller')->value(fn ($m) => $m->reseller?->name),
            Field::make('owner', 'Pemilik')->value(fn ($m) => $m->reseller?->owner_name),
            Field::make('period', 'Periode')->display(fn ($v) => self::periodLabel($v)),
            Field::make('amount', 'Jumlah Setoran')->money(),
            Field::make('status', 'Status')->type('select')->options(self::STATUS)->badge(self::TONE),
            Field::make('method', 'Metode')->type('select')->options(self::METHODS),
            Field::make('bank_name', 'Bank Asal'),
            Field::make('reference', 'No. Referensi'),
            Field::make('notes', 'Catatan')->type('textarea'),
            Field::make('proof', 'Bukti Setoran')->type('url')->value(fn ($m) => self::proofUrl($m, 'kemitraan.setoran.proof')),
            Field::make('submitter', 'Diajukan oleh')->value(fn ($m) => $m->submitter?->name),
            Field::make('created_at', 'Diajukan')->type('datetime'),
            Field::make('approver', 'Diverifikasi oleh')->value(fn ($m) => $m->approver?->name),
            Field::make('approved_at', 'Tanggal Verifikasi')->type('datetime'),
            Field::make('reject_reason', 'Alasan Ditolak')->type('textarea'),
        ];
    }

    /** Detail + ringkasan kewajiban periode setoran tsb. */
    public function detail(Model $m): array
    {
        $out = ['fields' => $this->resolveFields($this->detailFields(), $m)];
        if ($m->reseller && $m->period) {
            try {
                $p = ResellerSetoran::periodSummary($m->reseller, (string) $m->period);
                $out['sections'] = [['title' => 'Kewajiban ' . $p['label'], 'fields' => [
                    $this->revenueLine('Pendapatan', $p['obligation']['revenue']),
                    self::line('Invoice lunas', $p['obligation']['invoice_count']),
                    self::money('Kewajiban setor', $p['obligation']['amount']),
                    self::money('Sudah diterima', $p['approved']),
                    self::money('Menunggu verifikasi', $p['pending']),
                    self::money('Sisa', $p['outstanding']),
                    self::line('Jatuh tempo', null, Field::formatDate($p['due_date'], 'date')),
                    self::line('Status', $p['status'], ResellerModule::PERIOD_STATUS[$p['status']] ?? $p['status']),
                ]]];
            } catch (\Throwable) {
                // periode tidak valid — tampilkan detail saja
            }
        }
        return $out;
    }

    /**
     * Field setoran (dipakai form tambah di sini, aksi "Catat Setoran" di Reseller, dan portal reseller).
     * $withReseller = sertakan pilihan reseller (pernah mode setoran). $portal = form reseller
     * (ResellerSetoranController::store: tanpa gateway, bukti wajib, catatan maks 500).
     */
    public static function depositFields(bool $withReseller = true, bool $portal = false): array
    {
        $withGateway = !$portal;
        $fields = [];
        if ($withReseller) {
            $fields[] = Field::make('reseller_id', 'Reseller')->type('select')->required()
                ->options(fn () => Reseller::safeMode()
                    ->where(fn ($q) => $q->where('revenue_mode', Reseller::MODE_SETORAN)
                        ->orWhereHas('modeHistories', fn ($h) => $h->where('to_mode', Reseller::MODE_SETORAN)))
                    ->orderBy('name')->pluck('name', 'id')->all());
        }
        $methods = $withGateway ? self::METHODS : array_diff_key(self::METHODS, ['gateway' => 1]);
        return array_merge($fields, [
            $portal
                ? Field::make('period', 'Periode')->type('select')->options(fn () => self::pastMonths())
                    ->help('Kosongkan = periode tertua yang belum lunas')
                : Field::make('period', 'Periode')->type('select')->required()->options(fn () => self::pastMonths())->default(now()->format('Y-m')),
            Field::make('amount', 'Jumlah Setoran')->money()->required()->min(1),
            Field::make('method', 'Metode')->type('select')->required()->options($methods)->default('transfer'),
            Field::make('bank_name', 'Bank Asal')->max(100)->showIf('method', '=', 'transfer'),
            Field::make('reference', 'No. Referensi')->max(100),
            Field::make('proof', 'Bukti Setoran')->type('file')->required($portal)->help('JPG / PNG / PDF maks 5 MB'),
            Field::make('notes', 'Catatan')->type('textarea')->max($portal ? 500 : 1000),
        ]);
    }

    /** Opsi periode setoran "Y-m": bulan ini mundur 23 bulan. */
    public static function pastMonths(int $back = 23): array
    {
        $out = [];
        $start = now(Field::TZ)->startOfMonth();
        for ($i = 0; $i <= $back; $i++) {
            $m = $start->copy()->subMonths($i);
            $out[$m->format('Y-m')] = $m->locale('id')->translatedFormat('F Y');
        }
        return $out;
    }

    public function formFields(): array
    {
        return array_map(fn (Field $f) => $f->on('create'), self::depositFields());
    }

    public function routes(): array
    {
        return ['store' => 'kemitraan.setoran.store'];
    }

    public function allows(string $ability, Model $m): bool
    {
        return !in_array($ability, ['edit', 'delete'], true);
    }

    public function actions(): array
    {
        return [
            Action::make('approve', 'Setujui')->route('kemitraan.setoran.approve')->icon('fa-check')->tone('success')
                ->visible(fn ($m) => $m && $m->status === ResellerDeposit::STATUS_PENDING)
                ->confirm('Setujui setoran ini? Nominal akan mengurangi kewajiban periode tersebut.'),
            Action::make('reject', 'Tolak')->route('kemitraan.setoran.reject')->icon('fa-xmark')->tone('danger')
                ->visible(fn ($m) => $m && $m->status === ResellerDeposit::STATUS_PENDING)
                ->fields([Field::make('reason', 'Alasan Penolakan')->type('textarea')->required()->max(255)])
                ->confirm('Tolak setoran ini?'),
        ];
    }
}
