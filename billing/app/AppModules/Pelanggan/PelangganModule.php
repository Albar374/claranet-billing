<?php

namespace App\AppModules\Pelanggan;

use App\AppModules\AppModule;
use App\AppModules\Field;
use App\Models\Customer;
use App\Models\Package;
use App\Models\User;
use App\Models\Zone;
use App\Services\DeveloperRoleContextService;
use Illuminate\Http\Request;

/**
 * Basis modul grup Pelanggan/Lead/Tiket: helper opsi (teknisi, paket, zona), label status,
 * dan pencarian ala web (dipakai saat pencarian web lebih kaya dari `searchable()` engine).
 */
abstract class PelangganModule extends AppModule
{
    public const TICKET_STATUS = ['open' => 'Open', 'in_progress' => 'In Progress', 'resolved' => 'Resolved', 'closed' => 'Closed'];
    public const TICKET_STATUS_TONE = ['open' => 'warning', 'in_progress' => 'info', 'resolved' => 'success', 'closed' => 'neutral'];
    public const PRIORITY = ['low' => 'Low', 'medium' => 'Medium', 'high' => 'High', 'critical' => 'Critical'];
    public const PRIORITY_TONE = ['low' => 'neutral', 'medium' => 'info', 'high' => 'warning', 'critical' => 'danger'];

    /**
     * Ambil kata kunci `q` lalu hapus dari request supaya pencarian generik engine tidak ikut
     * (pencarian diterapkan sendiri di query() persis seperti controller web).
     * TODO engine: hook applySearch() di AppModule agar trik ini tidak perlu.
     */
    protected function takeSearch(Request $request): string
    {
        $term = trim((string) $request->query('q', ''));
        $request->query->remove('q');

        return $term;
    }

    /** Nilai filter mentah f[key] (untuk filter yang harus dibaca di query(), mis. scope dasar). */
    protected function filterValue(Request $request, string $key): mixed
    {
        $f = $request->query('f', []);
        return is_array($f) ? ($f[$key] ?? null) : null;
    }

    /**
     * Penyembunyian default daftar web (mis. status selesai/konversi) hanya untuk daftar, bukan
     * detail/form/aksi per id — agar item dari daftar yang difilter tetap bisa dibuka & diproses.
     */
    protected function hidesByDefault(Request $request, string $filterKey): bool
    {
        return $request->route('id') === null && !$this->filterValue($request, $filterKey);
    }

    protected function isTechnician(User $user): bool
    {
        return app(DeveloperRoleContextService::class)->hasRole($user, 'Teknisi');
    }

    /**
     * Teknisi aktif (sama dengan User::withRoleScoped('teknisi') di controller web).
     * Modul Pelanggan = tiket ISP: teknisi mitra (reseller_teknisi) tidak ikut — mereka hanya
     * mengerjakan tiket reseller-nya (ditugaskan dari portal reseller).
     */
    protected function technicianOptions(): \Closure
    {
        return fn () => \App\Support\Features\Branch\BranchStaff::arrangeOptions(User::withRoleScoped('teknisi', ['id', 'name']) // MULTI CABANG: teknisi cabang user di atas
            ->whereNotIn('id', User::teknisiMitraUserIds())->pluck('name', 'id')->all(), $this->user);
    }

    /** Teknisi aktif versi controller lama: User::roleInsensitive(User::TEKNISI_ROLE)->where('is_active', true). Tanpa teknisi mitra. */
    protected function activeTechnicianOptions(): \Closure
    {
        return fn () => \App\Support\Features\Branch\BranchStaff::arrangeOptions(User::roleInsensitive(User::TEKNISI_ROLE)->where('is_active', true) // MULTI CABANG
            ->whereNotIn('id', User::teknisiMitraUserIds())->orderBy('name')->pluck('name', 'id')->all(), $this->user);
    }

    protected function userOptions(): \Closure
    {
        return fn () => User::where('is_active', true)->orderBy('name')->pluck('name', 'id')->all();
    }

    /** Paket ISP aktif (reseller_id NULL) — sama dengan dropdown calon pelanggan/lead. */
    protected function ispPackageOptions(): \Closure
    {
        return fn () => Package::where('is_active', true)->whereNull('reseller_id')->orderBy('name')->get(['id', 'name', 'price'])
            ->mapWithKeys(fn ($p) => [$p->id => $p->name . ' · ' . Field::formatMoney($p->price)])->all();
    }

    protected function activeZoneOptions(): \Closure
    {
        return fn () => Zone::where('is_active', true)->safeMode()->orderBy('name')->pluck('name', 'id')->all();
    }

    /** Opsi pelanggan (remote) — dipakai select pelanggan di form tiket. */
    protected function customerOptions(string $q, array $statuses = ['active']): array
    {
        return Customer::whereIn('status', $statuses)
            ->when($q !== '', fn ($w) => $w->where(fn ($s) => $s->where('name', 'like', "%{$q}%")
                ->orWhere('customer_id', 'like', "%{$q}%")->orWhere('whatsapp', 'like', "%{$q}%")))
            ->orderBy('name')->limit(50)->get(['id', 'name', 'customer_id'])
            ->map(fn ($c) => ['value' => $c->id, 'label' => $c->name . ' (' . $c->customer_id . ')'])->all();
    }

    protected static function customerLabel(?Customer $c): ?string
    {
        return $c ? $c->name . ' (' . $c->customer_id . ')' : null;
    }

    /** Baris section detail. */
    protected static function line(string $label, mixed $value, ?string $display = null): array
    {
        return ['label' => $label, 'value' => $value, 'display' => $display ?? (($value === null || $value === '') ? '-' : (string) $value)];
    }

    protected static function names($collection): string
    {
        $n = collect($collection)->pluck('name')->filter()->implode(', ');
        return $n !== '' ? $n : '-';
    }
}
