<?php

namespace App\AppModules\Jaringan;

use App\Models\User;
use App\Services\RadiusService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Basis modul RADIUS (Profile, Secret/User, NAS, IP Pool) — data dibaca dari server RADIUS
 * (koneksi "radius" dari Setting, sama dengan RadiusController). Sama dengan web (RadiusController::guard):
 * menu tetap bisa dibuka walau integrasi nonaktif / server tak terjangkau — daftar kosong + ringkasan
 * peringatan (listSummary), bukan 403/500. Simpan/hapus web memakai route POST/DELETE tanpa parameter
 * (kunci baris dikirim sebagai input), jadi ubah = aksi "edit".
 */
abstract class RadiusModule extends JaringanModule
{
    /** Hasil cek server per instance (instance baru per request — tanpa cache statis). */
    private bool $radiusChecked = false;
    private ?string $radiusProblem = null;

    protected function radius(): RadiusService
    {
        return app(RadiusService::class);
    }

    /**
     * Pesan bila data RADIUS tidak bisa dibaca (null = siap) — teks sama dengan RadiusController::guard.
     * Nonaktif → tanpa koneksi; aktif → uji koneksi + tabel utama modul.
     */
    public function radiusProblem(): ?string
    {
        if ($this->radiusChecked) return $this->radiusProblem;
        $this->radiusChecked = true;
        if (!$this->radius()->enabled()) {
            return $this->radiusProblem = 'Integrasi RADIUS belum diaktifkan. Aktifkan & atur di menu Koneksi Server.';
        }
        try {
            $test = $this->radius()->test();
            if (!($test['ok'] ?? false)) {
                return $this->radiusProblem = 'Gagal mengambil data dari server RADIUS: ' . ($test['message'] ?? 'tidak terhubung');
            }
            $table = $this->radiusTable();
            if ($table && !$this->radius()->connection()->getSchemaBuilder()->hasTable($table)) {
                return $this->radiusProblem = "Gagal mengambil data dari server RADIUS: tabel {$table} tidak ditemukan.";
            }
        } catch (\Throwable $e) {
            return $this->radiusProblem = 'Gagal mengambil data dari server RADIUS: ' . $e->getMessage();
        }
        return null;
    }

    /** Tabel utama modul di server RADIUS (dicek keberadaannya). */
    protected function radiusTable(): ?string
    {
        return null;
    }

    /** Builder model RADIUS (koneksi dikonfigurasi dari Setting seperti RadiusService::connection()). */
    protected function radiusQuery(string $model): Builder
    {
        $this->radius()->boot();
        return $model::query();
    }

    /**
     * Builder kosong (server RADIUS tidak tersedia): tabel turunan `SELECT NULL AS ... FROM DUAL WHERE 1=0`
     * beralias nama tabel model di koneksi default — cari/urut tetap valid, hasil 0 baris, tanpa koneksi RADIUS.
     */
    protected function offlineQuery(string $model): Builder
    {
        /** @var Model $m */
        $m = new $model();
        $m->setConnection(\Illuminate\Support\Facades\DB::getDefaultConnection());
        $cols = array_values(array_unique(array_filter(array_merge(
            [$m->getKeyName()], $this->searchable(), array_keys($this->sortable()), [$this->defaultSort()[0] ?? null]
        ), fn ($c) => is_string($c) && preg_match('/^[A-Za-z0-9_]+$/', $c))));
        $sub = $m->getConnection()->query()
            ->selectRaw(implode(', ', array_map(fn ($c) => "NULL AS `{$c}`", $cols)))
            ->from(\Illuminate\Support\Facades\DB::raw('DUAL'))
            ->whereRaw('1 = 0');

        return $m->newQuery()->fromSub($sub, $m->getTable());
    }

    /** Ringkasan peringatan di atas daftar (padanan blok error halaman web). */
    public function listSummary(Builder $q, User $u): array
    {
        $p = $this->radiusProblem();
        return $p ? [['label' => 'Server RADIUS', 'value' => $p, 'display' => $p, 'type' => 'text', 'tone' => 'warning']] : [];
    }

    /**
     * Input yang selalu dikirim form web (hidden/kosong). Controller RADIUS membaca sebagian key
     * tanpa `??`, jadi key yang tidak dikirim aplikasi diisi string kosong (→ null di web).
     */
    protected function webDefaults(): array
    {
        return [];
    }

    public function toWebInput(array $data, string $mode, ?Model $model = null): array
    {
        return parent::toWebInput($data, $mode, $model) + $this->webDefaults();
    }

    /** Aksi "Ubah" + input tetap baris + default form web untuk key yang tidak dikirim. */
    protected function radiusEditAction(string $route, \Closure $rowInput): \App\AppModules\Action
    {
        return $this->editAction($route, fn ($m, $data) => $rowInput($m) + array_diff_key($this->webDefaults(), $data));
    }

    /** Route web tanpa parameter — kunci baris dikirim lewat input. */
    public function routeParams(Model $model): array
    {
        return [];
    }

    protected function groupNames(): array
    {
        try {
            if (!$this->radius()->enabled()) return [];
            return $this->radius()->connection()->table('radgroupreply')->distinct()->orderBy('groupname')->pluck('groupname')->all();
        } catch (\Throwable) {
            return [];
        }
    }

    protected function poolNames(): array
    {
        try {
            if (!$this->radius()->enabled()) return [];
            return $this->radius()->connection()->table('radippool')->distinct()->orderBy('pool_name')->pluck('pool_name')->all();
        } catch (\Throwable) {
            return [];
        }
    }

    protected static function assoc(array $list): array
    {
        return $list ? array_combine($list, $list) : [];
    }
}
