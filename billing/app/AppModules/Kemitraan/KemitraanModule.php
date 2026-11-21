<?php

namespace App\AppModules\Kemitraan;

use App\AppModules\Action;
use App\AppModules\AppModule;
use App\AppModules\Field;
use App\Models\Reseller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Basis modul grup Kemitraan (admin kelola reseller & pelanggan/tiket/request/paket/laporan reseller).
 * Helper: opsi & filter reseller (Reseller::safeMode seperti web), status request, periode bulan,
 * pencarian ala web, aksi "Ubah" berisi nilai baris (route simpan non-PUT), baris section.
 */
abstract class KemitraanModule extends AppModule
{
    public const REQ_STATUS = ['pending' => 'Menunggu', 'approved' => 'Disetujui', 'rejected' => 'Ditolak'];
    public const REQ_TONE = ['pending' => 'warning', 'approved' => 'success', 'rejected' => 'danger'];

    /** Teks pengganti nominal pemasukan mitra untuk role selain Developer (sama dengan web). */
    public const HIDDEN_REVENUE = 'Disembunyikan';

    /**
     * Boleh melihat total pemasukan mitra? Hanya Developer (User::canSeeMitraRevenue). Memakai user
     * yang di-bind engine (guard API staf); fallback helper global bila modul belum di-bind.
     */
    protected function seesMitraRevenue(): bool
    {
        $u = $this->user;
        if (!$u) return function_exists('can_see_mitra_revenue') ? can_see_mitra_revenue() : false;
        try {
            return method_exists($u, 'canSeeMitraRevenue') && $u->canSeeMitraRevenue();
        } catch (\Throwable) {
            return false;
        }
    }

    /** Field nominal pemasukan mitra: money bila boleh lihat, selain itu teks "Disembunyikan" (nilai tidak dikirim). */
    protected function revenueField(string $key, string $label, ?\Closure $value = null): Field
    {
        if (!$this->seesMitraRevenue()) {
            return Field::make($key, $label)->value(fn () => self::HIDDEN_REVENUE);
        }
        $f = Field::make($key, $label)->money();
        return $value ? $f->value($value) : $f;
    }

    /** Baris section nominal pemasukan mitra (disembunyikan untuk non-Developer). */
    protected function revenueLine(string $label, mixed $v): array
    {
        return $this->seesMitraRevenue() ? self::money($label, $v) : self::line($label, null, self::HIDDEN_REVENUE);
    }

    /** Opsi reseller (safeMode = reseller yang boleh dilihat user, sama dengan dropdown web). */
    protected function resellerOptions(): \Closure
    {
        return fn () => Reseller::safeMode()->orderBy('name')->pluck('name', 'id')->all();
    }

    /** Filter reseller_id kolom tabel modul. */
    protected function resellerFilter(string $column = 'reseller_id'): Field
    {
        return Field::make('reseller_id', 'Reseller')->type('select')->options($this->resellerOptions())
            ->apply(fn ($q, $v) => $q->where($q->qualifyColumn($column), (int) $v));
    }

    protected function requestStatusFilter(): Field
    {
        return Field::make('status', 'Status')->type('select')->options(self::REQ_STATUS);
    }

    protected static function reqBadge(?string $status): array
    {
        return ['label' => self::REQ_STATUS[$status] ?? ucfirst((string) $status), 'tone' => self::REQ_TONE[$status] ?? 'neutral'];
    }

    protected static function activeBadge(bool $active): array
    {
        return $active ? ['label' => 'Aktif', 'tone' => 'success'] : ['label' => 'Nonaktif', 'tone' => 'neutral'];
    }

    protected function statusFilter(string $column = 'is_active'): Field
    {
        return Field::make('status', 'Status')->type('select')->options(['active' => 'Aktif', 'inactive' => 'Nonaktif'])
            ->apply(fn ($q, $v) => $q->where($q->qualifyColumn($column), $v === 'active'));
    }

    /** safe_reseller_ids() web: null = semua reseller. */
    protected static function scopeSafeReseller(Builder $q, string $column = 'reseller_id'): Builder
    {
        $sr = safe_reseller_ids();
        return $sr !== null ? $q->whereIn($q->qualifyColumn($column), $sr) : $q;
    }

    /**
     * Ambil `q` lalu hapus dari request supaya pencarian generik engine tidak ikut
     * (pencarian diterapkan di query() persis controller web).
     * TODO engine: hook applySearch() di AppModule.
     */
    protected function takeSearch(Request $request): string
    {
        $term = trim((string) $request->query('q', ''));
        $request->query->remove('q');

        return $term;
    }

    protected function filterValue(Request $request, string $key): mixed
    {
        $f = $request->query('f', []);
        return is_array($f) ? ($f[$key] ?? null) : null;
    }

    /** Opsi bulan "Y-m" (24 bulan terakhir + 2 ke depan) untuk filter periode laporan. */
    protected static function monthOptions(): array
    {
        $out = [];
        $start = now(Field::TZ)->startOfMonth()->addMonths(2);
        for ($i = 0; $i < 26; $i++) {
            $m = $start->copy()->subMonths($i);
            $out[$m->format('Y-m')] = $m->locale('id')->translatedFormat('F Y');
        }
        return $out;
    }

    /**
     * Periode laporan dari filter month_from/month_to (default bulan ini), sama dengan web
     * (createFromFormat Y-m, ditukar bila terbalik).
     * @return array{0:\Carbon\Carbon,1:\Carbon\Carbon}
     */
    protected function period(): array
    {
        $def = now()->format('Y-m');
        $from = (string) ($this->request ? ($this->filterValue($this->request, 'month_from') ?: $def) : $def);
        $to = (string) ($this->request ? ($this->filterValue($this->request, 'month_to') ?: $def) : $def);
        try {
            $start = \Carbon\Carbon::createFromFormat('Y-m', $from)->startOfMonth();
            $end = \Carbon\Carbon::createFromFormat('Y-m', $to)->endOfMonth();
            if ($start->gt($end)) [$start, $end] = [$end->copy()->startOfMonth(), $start->copy()->endOfMonth()];
        } catch (\Throwable) {
            $start = now()->startOfMonth();
            $end = now()->endOfMonth();
        }
        return [$start, $end];
    }

    /** Filter periode (dibaca di query()/row() lewat period()). */
    protected function periodFilters(): array
    {
        return [
            Field::make('month_from', 'Dari Bulan')->type('select')->options(fn () => self::monthOptions())->default(now()->format('Y-m'))->apply(fn () => null),
            Field::make('month_to', 'Sampai Bulan')->type('select')->options(fn () => self::monthOptions())->default(now()->format('Y-m'))->apply(fn () => null),
        ];
    }

    /** Baris yang sedang dibuka (parameter {id} route API) — untuk nilai awal field aksi "Ubah". */
    protected function contextModel(): ?Model
    {
        $id = $this->request?->route('id');
        if ($id === null || $id === '_' || !$this->user) return null;
        try {
            return $this->query($this->user, $this->request)->whereKey($id)->first();
        } catch (\Throwable) {
            return null;
        }
    }

    /** Field aksi dengan nilai awal dari baris yang dibuka. */
    protected function prefill(array $fields, ?\Closure $values = null): array
    {
        $m = $this->contextModel();
        if (!$m) return $fields;
        $vals = $values ? $values($m) : [];
        return array_map(function (Field $f) use ($m, $vals) {
            $v = array_key_exists($f->key(), $vals) ? $vals[$f->key()] : $f->resolve($m);
            return (clone $f)->default($v ?? $f->getDefault());
        }, $fields);
    }

    /** Aksi catatan admin (approve/reject request reseller). */
    protected function reviewAction(string $key, string $label, string $route, string $tone, string $icon, ?string $confirm, bool $required = false): Action
    {
        return Action::make($key, $label)->route($route)->icon($icon)->tone($tone)->confirm($confirm)
            ->visible(fn ($m) => $m && $m->status === 'pending')
            ->fields([Field::make('admin_notes', 'Catatan Admin')->type('textarea')->required($required)->max(500)]);
    }

    protected static function line(string $label, mixed $value, ?string $display = null): array
    {
        return ['label' => $label, 'value' => $value, 'display' => $display ?? (($value === null || $value === '') ? '-' : (is_scalar($value) ? (string) $value : json_encode($value, JSON_UNESCAPED_UNICODE)))];
    }

    protected static function money(string $label, mixed $v): array
    {
        return ['label' => $label, 'value' => (float) $v, 'display' => Field::formatMoney($v)];
    }

    /** Data array (new_data/old_data) → baris section "key: nilai". */
    protected static function dataLines(?array $data, array $labels = []): array
    {
        $out = [];
        foreach ($data ?? [] as $k => $v) {
            if (is_array($v)) $v = json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if (is_bool($v)) $v = $v ? 'Ya' : 'Tidak';
            $out[] = self::line($labels[$k] ?? ucfirst(str_replace('_', ' ', (string) $k)), $v);
        }
        return $out;
    }
}
