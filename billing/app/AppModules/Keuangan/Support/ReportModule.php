<?php

namespace App\AppModules\Keuangan\Support;

use App\AppModules\AppModule;
use App\AppModules\Field;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Basis modul laporan (baca saja). Angka dihitung dengan query yang SAMA dengan controller
 * laporan web (memanggil method controller-nya lalu membaca data view, atau menyalin query-nya),
 * lalu dijadikan baris lewat JSON_TABLE → Builder Eloquent biasa, jadi cari/urut/paging mesin tetap jalan.
 *
 * build() mengembalikan [baris ringkasan (array), ?QueryBuilder baris data].
 * Baris ringkasan (total, per metode, per kategori, …) tampil paling atas (sort_key kecil);
 * QueryBuilder (opsional) = daftar rincian dari tabel asli, wajib select kolom lewat selectCols().
 *
 * Filter laporan dibaca sendiri di build() (lewat f()) — Field filter diberi apply() kosong
 * karena periode harus masuk ke dalam agregat, bukan ke query luar.
 */
abstract class ReportModule extends AppModule
{
    /** Kolom baris laporan => tipe SQL JSON_TABLE. */
    public const COLS = [
        'id' => 'VARCHAR(100)', 'grp' => 'VARCHAR(60)', 'title' => 'VARCHAR(255)', 'subtitle' => 'VARCHAR(500)',
        'badge' => 'VARCHAR(60)', 'tone' => 'VARCHAR(20)', 'amount' => 'DECIMAL(20,2)', 'cnt' => 'BIGINT',
        'dt' => 'VARCHAR(30)', 'sort_key' => 'DOUBLE', 'ref_id' => 'BIGINT',
        'v1' => 'DECIMAL(20,2)', 'v2' => 'DECIMAL(20,2)', 'v3' => 'DECIMAL(20,2)', 'v4' => 'DECIMAL(20,2)',
        't1' => 'VARCHAR(500)', 't2' => 'VARCHAR(500)', 't3' => 'VARCHAR(500)', 't4' => 'VARCHAR(500)',
        // 1 = nominal baris disembunyikan (pemasukan mitra untuk non-Developer); amount/v1..v4 dikirim NULL.
        'hid' => 'BIGINT',
    ];

    /** Teks pengganti nominal pemasukan mitra (sama dengan web). */
    public const HIDDEN_REVENUE = 'Disembunyikan';

    /** sort_key baris data (dari tabel asli) dimulai di atas angka ini agar selalu di bawah ringkasan. */
    public const DATA_SORT = 1000000;

    /** @return array{0: array<int, array>, 1?: ?QueryBuilder} */
    abstract protected function build(User $user, Request $request): array;

    public function query(User $user, Request $request): Builder
    {
        $this->bind($user, $request);
        $built = $this->build($user, $request);
        $rows = $built[0] ?? [];
        $data = $built[1] ?? null;

        $json = json_encode(array_values(array_map([self::class, 'normRow'], $rows, array_keys($rows))), JSON_UNESCAPED_UNICODE);
        // Kolom teks JSON_TABLE diberi collation koneksi: tanpa ini UNION dengan baris tabel asli gagal
        // di MariaDB 11 ("Illegal mix of collations for operation 'UNION'").
        $coll = (string) (DB::connection()->getConfig('collation') ?: '');
        $coll = preg_match('/^[A-Za-z0-9_]+$/', $coll) ? " COLLATE {$coll}" : '';
        $defs = [];
        foreach (self::COLS as $c => $type) {
            $defs[] = "`{$c}` {$type}" . (str_starts_with($type, 'VARCHAR') ? $coll : '') . " PATH '$.{$c}'";
        }
        $jt = "JSON_TABLE(?, '$[*]' COLUMNS(" . implode(', ', $defs) . '))';

        if (!$data) {
            return ReportRow::query()->fromRaw("{$jt} AS r", [$json]);
        }
        $base = DB::query()->fromRaw("{$jt} AS j", [$json])->select(array_map(fn ($c) => "j.{$c}", array_keys(self::COLS)));

        return ReportRow::query()->fromSub($base->unionAll($data), 'r');
    }

    /** Baris ringkasan → nilai lengkap semua kolom (urutan default = urutan array). */
    public static function normRow(array $r, int $i): array
    {
        $out = [];
        foreach (self::COLS as $c => $type) {
            $v = $r[$c] ?? null;
            if ($v !== null && str_starts_with($type, 'DECIMAL')) $v = round((float) $v, 2);
            if ($v !== null && in_array($type, ['BIGINT', 'DOUBLE'], true)) $v = $v + 0;
            if ($v !== null && str_starts_with($type, 'VARCHAR')) $v = mb_substr((string) $v, 0, (int) filter_var($type, FILTER_SANITIZE_NUMBER_INT));
            $out[$c] = $v;
        }
        $out['id'] ??= 's' . $i;
        $out['sort_key'] ??= $i;

        return $out;
    }

    /** Ekspresi select baris data: [kolom => ekspresi SQL]; kolom lain NULL. */
    public static function selectCols(array $map): string
    {
        $parts = [];
        foreach (array_keys(self::COLS) as $c) {
            $parts[] = ($map[$c] ?? 'NULL') . " AS `{$c}`";
        }
        return implode(', ', $parts);
    }

    public function defaultSort(): array { return ['sort_key', 'asc']; }
    public function sortable(): array { return ['sort_key' => 'Default']; }
    public function searchable(): array { return ['title', 'subtitle', 'badge']; }

    public function row(Model $model): array
    {
        $meta = $model->hid ? self::HIDDEN_REVENUE
            : ($model->amount !== null ? Field::formatMoney($model->amount)
            : ($model->cnt !== null ? Field::formatNumber($model->cnt) : null));

        return [
            'id'       => (string) $model->id,
            'title'    => (string) $model->title,
            'subtitle' => $model->subtitle,
            'badge'    => $model->badge ? ['label' => $model->badge, 'tone' => $model->tone ?: 'neutral'] : null,
            'meta'     => $meta,
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('title', 'Keterangan'),
            Field::make('badge', 'Kelompok'),
            Field::make('subtitle', 'Rincian'),
            Field::make('amount', 'Jumlah')->type('money'),
            Field::make('cnt', 'Jumlah Data')->type('number'),
        ];
    }

    /** Baris ber-`hid`: field nominal (money / amount / v1..v4) → "Disembunyikan" tanpa nilai. */
    public function detail(Model $model): array
    {
        $fields = $this->resolveFields($this->detailFields(), $model);
        if ($model->hid) {
            foreach ($fields as $i => $f) {
                if (($f['type'] ?? null) === 'money' || in_array($f['key'] ?? '', ['amount', 'v1', 'v2', 'v3', 'v4'], true)) {
                    $fields[$i] = ['type' => 'text', 'value' => null, 'display' => self::HIDDEN_REVENUE] + $f;
                }
            }
        }
        return ['fields' => $fields];
    }

    /**
     * Boleh melihat pemasukan mitra (pembayaran pelanggan reseller)? Hanya Developer
     * (User::canSeeMitraRevenue) — user yang di-bind engine; fallback helper global.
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

    /** Sembunyikan nominal baris ringkasan/data (count tetap tampil). */
    protected static function hideAmount(array $row, ?string $sub = null): array
    {
        foreach (['amount', 'v1', 'v2', 'v3', 'v4'] as $k) $row[$k] = null;
        $row['hid'] = 1;
        if ($sub !== null) $row['subtitle'] = $sub;
        return $row;
    }

    // ── Helper ───────────────────────────────────────────────────────────────
    /** Nilai filter aplikasi (f[key]) — null bila kosong. */
    protected function f(string $key, mixed $default = null): mixed
    {
        $f = $this->request?->query('f', []);
        $v = is_array($f) ? ($f[$key] ?? null) : null;
        return $v === null || $v === '' ? $default : $v;
    }

    /** Filter select/date laporan: dibaca di build(), tidak diterapkan ke query luar. */
    protected static function filter(string $key, string $label, string $type = 'select'): Field
    {
        return Field::make($key, $label)->type($type)->apply(fn () => null);
    }

    /**
     * Jalankan method controller web (GET) dengan parameter filter, kembalikan data view-nya
     * (tanpa render) — angka laporan identik dengan halaman web.
     */
    protected function webData(string $controller, string $method, array $params): array
    {
        $req = $this->webRequest($params);
        $res = app()->call([app($controller), $method], ['request' => $req]);

        return $res instanceof View ? $res->getData() : [];
    }

    /** Panggil method privat penyusun data laporan web (mis. buildComplaintReport). */
    protected function webPrivate(string $controller, string $method, array $params): mixed
    {
        $c = app($controller);
        $m = new \ReflectionMethod($c, $method);
        $m->setAccessible(true);

        return $m->invoke($c, $this->webRequest($params));
    }

    private function webRequest(array $params): Request
    {
        $req = Request::create('/' . ltrim((string) $this->request?->path(), '/'), 'GET', array_filter($params, fn ($v) => $v !== null));
        $user = $this->user;
        $req->setUserResolver(fn () => $user);

        return $req;
    }

    /** Baris ringkasan cepat. */
    protected static function sum(string $id, string $title, mixed $amount, ?string $group = null, ?string $sub = null, string $tone = 'info', ?int $cnt = null): array
    {
        return ['id' => $id, 'title' => $title, 'amount' => $amount, 'badge' => $group, 'tone' => $tone, 'subtitle' => $sub, 'cnt' => $cnt, 'grp' => $group];
    }

    /** Baris hitungan (tanpa uang). */
    protected static function count(string $id, string $title, mixed $cnt, ?string $group = null, ?string $sub = null, string $tone = 'neutral'): array
    {
        return ['id' => $id, 'title' => $title, 'cnt' => (int) $cnt, 'badge' => $group, 'tone' => $tone, 'subtitle' => $sub, 'grp' => $group];
    }
}
