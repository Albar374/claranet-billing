<?php

namespace App\Support\Features\FixedAsset;

use App\Models\HrOfficeLocation;
use App\Models\InventoryItem;
use App\Models\Pop;
use App\Models\Setting;
use App\Models\User;
use App\Models\Zone;
use App\Services\ActivityLogger;
use Carbon\Carbon;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ASET TETAP & PENYUSUTAN — register aset (OLT, router, switch, kabel & jaringan, kendaraan, server, peralatan kantor,
 * lainnya) dengan harga perolehan, nilai residu, umur ekonomis (bulan) dan metode penyusutan:
 *  - straight_line    : (harga − residu) ÷ umur per bulan; selisih pembulatan diambil di bulan terakhir.
 *  - double_declining : nilai buku awal bulan × 2 ÷ umur, beralih ke garis lurus atas sisa umur bila lebih besar,
 *                       tidak pernah di bawah nilai residu; bulan terakhir menghabiskan sisa.
 * Penyusutan dimulai pada BULAN PEROLEHAN (bulan penuh). Aset yang dilepas disusutkan sampai bulan pelepasan.
 *
 * Jadwal (schedule) dihitung deterministik dari data aset; penyusutan yang sudah DIBUKUKAN disimpan di
 * fixed_asset_depreciations (unik aset+periode) oleh `assets:depreciate` (idempoten, menyusul bulan yang terlewat).
 * Setelah ada penyusutan dibukukan, data keuangan aset (harga, residu, umur, metode, tanggal perolehan) dikunci.
 *
 * Jurnal Akuntansi (opsional, FixedAssetJournal): setting fixed_assets_journal_enabled + pemetaan akun.
 *
 * Saklar: fixed_assets_enabled (default '0'). Saat mati: penjadwalan bulanan berhenti, bagian penyusutan di
 * Laba per POP disembunyikan. Halaman admin tetap bisa dibuka untuk menyiapkan register. Tabel per perusahaan.
 */
class FixedAsset
{
    public const PERMISSION      = 'fixed-assets.index';
    public const PERMISSION_EDIT = 'fixed-assets.index.edit';

    public const CATEGORIES = [
        'olt'              => 'OLT',
        'router'           => 'Router',
        'switch'           => 'Switch',
        'kabel_jaringan'   => 'Kabel & Jaringan',
        'kendaraan'        => 'Kendaraan',
        'server'           => 'Server',
        'peralatan_kantor' => 'Peralatan Kantor',
        'lainnya'          => 'Lainnya',
    ];

    public const METHODS = [
        'straight_line'    => 'Garis Lurus',
        'double_declining' => 'Saldo Menurun Ganda',
    ];

    public const LOCATION_TYPES = [
        'pop'    => 'POP',
        'zone'   => 'Area',
        'office' => 'Kantor',
        'other'  => 'Lainnya',
    ];

    public const DISPOSAL_TYPES = [
        'sold'        => 'Dijual',
        'written_off' => 'Dihapus',
    ];

    /** Dimensi Laba per POP/Area → tipe lokasi aset. */
    public const PROFIT_DIMENSIONS = ['pop' => 'pop', 'zone' => 'zone'];

    public const MAX_LIFE_MONTHS = 600;
    public const IMPORT_MAX_ROWS = 2000;

    private static array $ready = [];
    private static array $locationCache = [];

    // ── Saklar & kesiapan ────────────────────────────────────────────────────

    public static function enabled(): bool
    {
        try {
            return (string) setting('fixed_assets_enabled', '0') === '1' && self::ready();
        } catch (\Throwable) {
            return false;
        }
    }

    public static function ready(?string $conn = null): bool
    {
        $conn ??= DB::getDefaultConnection();
        if (!empty(self::$ready[$conn])) return true;
        try {
            $s = Schema::connection($conn);
            $ok = $s->hasTable('fixed_assets') && $s->hasTable('fixed_asset_depreciations');
        } catch (\Throwable) {
            return false;
        }
        if ($ok) self::$ready[$conn] = true;
        return $ok;
    }

    public static function flush(): void
    {
        self::$ready = [];
        self::$locationCache = [];
    }

    public static function rp(float|int|string|null $v): string
    {
        $v = (float) $v;
        return ($v < 0 ? '-' : '') . 'Rp ' . number_format(abs($v), 0, ',', '.');
    }

    // ── Periode ──────────────────────────────────────────────────────────────

    public static function normalizePeriod(?string $period): string
    {
        $period = trim((string) $period);
        if (!preg_match('/^(\d{4})-(\d{2})$/', $period, $m) || (int) $m[2] < 1 || (int) $m[2] > 12 || (int) $m[1] < 1990 || (int) $m[1] > 2200) {
            throw new FixedAssetException('Periode harus berformat YYYY-MM.');
        }
        return $period;
    }

    public static function previousPeriod(?Carbon $now = null): string
    {
        return ($now ?? now())->copy()->startOfMonth()->subMonthNoOverflow()->format('Y-m');
    }

    public static function periodOrDefault(?string $period, ?string $default = null): string
    {
        try {
            return self::normalizePeriod($period);
        } catch (FixedAssetException) {
            return $default ?? self::previousPeriod();
        }
    }

    /** Tanggal akhir bulan periode (Y-m-d). */
    public static function periodEnd(string $period): string
    {
        return Carbon::createFromFormat('Y-m-d', $period . '-01')->endOfMonth()->toDateString();
    }

    public static function periodLabel(string $period): string
    {
        try {
            return Carbon::createFromFormat('Y-m-d', $period . '-01')->locale('id')->isoFormat('MMMM YYYY');
        } catch (\Throwable) {
            return $period;
        }
    }

    /** [Y-m => label] 12 bulan terakhir (bulan ini dulu). */
    public static function periodOptions(int $months = 12): array
    {
        $out = [];
        $m = now()->startOfMonth();
        for ($i = 0; $i < $months; $i++) {
            $p = $m->copy()->subMonthsNoOverflow($i)->format('Y-m');
            $out[$p] = self::periodLabel($p);
        }
        return $out;
    }

    // ── Jadwal penyusutan ────────────────────────────────────────────────────

    /**
     * Jadwal penyusutan lengkap aset (atau sampai bulan pelepasan bila dilepas).
     * @return array<string, array{period:string, amount:float, accumulated:float, book_value:float}>
     */
    public static function schedule(Asset $a): array
    {
        $cost = round(max(0.0, (float) $a->cost), 2);
        $res  = round(min(max(0.0, (float) $a->residual_value), $cost), 2);
        $n    = max(1, min(self::MAX_LIFE_MONTHS, (int) $a->useful_life_months));
        $base = round($cost - $res, 2);
        if ($base <= 0 || !$a->acquisition_date) return [];

        $start = Carbon::parse($a->acquisition_date)->startOfMonth();
        $stop  = $a->isDisposed() && $a->disposed_at ? Carbon::parse($a->disposed_at)->format('Y-m') : null;
        $out = [];
        $acc = 0.0;
        $bv  = $cost;
        for ($i = 0; $i < $n; $i++) {
            $period = $start->copy()->addMonthsNoOverflow($i)->format('Y-m');
            if ($stop !== null && $period > $stop) break;
            $remaining = round($bv - $res, 2);
            if ($remaining <= 0) break;
            if ($i === $n - 1) {
                $amt = $remaining;
            } elseif ($a->method === 'double_declining') {
                $ddb = $bv * 2 / $n;
                $sl  = $remaining / ($n - $i);
                $amt = round(max($ddb, $sl), 2);
            } else {
                $amt = round($base / $n, 2);
            }
            $amt = round(min($amt, $remaining), 2);
            $acc = round($acc + $amt, 2);
            $bv  = round($cost - $acc, 2);
            $out[$period] = ['period' => $period, 'amount' => $amt, 'accumulated' => $acc, 'book_value' => $bv];
        }
        return $out;
    }

    /**
     * Posisi aset per tanggal: penyusutan bulan yang SUDAH BERAKHIR pada/before $asOf.
     * @return array{acquired:bool, disposed:bool, accumulated:float, book_value:float, depreciation_ytd:float}
     */
    public static function positionAt(Asset $a, Carbon|string $asOf, ?array $schedule = null): array
    {
        $asOf = $asOf instanceof Carbon ? $asOf->copy()->startOfDay() : Carbon::parse($asOf)->startOfDay();
        $acquired = $a->acquisition_date && Carbon::parse($a->acquisition_date)->startOfDay()->lte($asOf);
        $disposed = $a->isDisposed() && $a->disposed_at && Carbon::parse($a->disposed_at)->startOfDay()->lte($asOf);
        $acc = 0.0;
        $ytd = 0.0;
        $year = $asOf->format('Y');
        foreach ($schedule ?? self::schedule($a) as $p => $row) {
            if (Carbon::parse(self::periodEnd($p))->gt($asOf)) break;
            $acc = $row['accumulated'];
            if (str_starts_with($p, $year . '-')) $ytd = round($ytd + $row['amount'], 2);
        }
        $cost = round((float) $a->cost, 2);
        return [
            'acquired'         => (bool) $acquired,
            'disposed'         => (bool) $disposed,
            'accumulated'      => $acquired ? $acc : 0.0,
            'book_value'       => !$acquired || $disposed ? 0.0 : round($cost - $acc, 2),
            'depreciation_ytd' => $acquired ? $ytd : 0.0,
        ];
    }

    /** Penyusutan aset di satu periode (0 bila tidak ada). */
    public static function amountFor(Asset $a, string $period, ?array $schedule = null): float
    {
        $s = $schedule ?? self::schedule($a);
        return (float) ($s[$period]['amount'] ?? 0);
    }

    // ── Pembukuan penyusutan ─────────────────────────────────────────────────

    /**
     * Bukukan penyusutan semua aset sampai $period (menyusul bulan terlewat). Idempoten per aset per bulan.
     * @return array{assets:int, created:int, journaled:int, failed:int, amount:float}
     */
    public static function depreciateUpTo(string $period, ?callable $log = null): array
    {
        $period = self::normalizePeriod($period);
        $stats = ['assets' => 0, 'created' => 0, 'journaled' => 0, 'failed' => 0, 'amount' => 0.0];
        Asset::query()->whereDate('acquisition_date', '<=', self::periodEnd($period))
            ->chunkById(200, function ($assets) use ($period, &$stats, $log) {
                foreach ($assets as $a) {
                    try {
                        $r = self::depreciateAsset($a, $period);
                        $stats['assets']++;
                        $stats['created'] += $r['created'];
                        $stats['journaled'] += $r['journaled'];
                        $stats['amount'] = round($stats['amount'] + $r['amount'], 2);
                    } catch (\Throwable $e) {
                        $stats['failed']++;
                        if ($log) $log("Aset {$a->code}: gagal — {$e->getMessage()}");
                    }
                }
            });
        $stats['journaled'] += FixedAssetJournal::postPending();
        return $stats;
    }

    /**
     * Bukukan penyusutan satu aset untuk semua bulan jadwal ≤ $period yang belum tercatat.
     * @return array{created:int, journaled:int, amount:float}
     */
    public static function depreciateAsset(Asset $a, string $period): array
    {
        $out = ['created' => 0, 'journaled' => 0, 'amount' => 0.0];
        $have = Depreciation::query()->where('fixed_asset_id', $a->id)->pluck('period')->flip();
        foreach (self::schedule($a) as $p => $row) {
            if ($p > $period) break;
            if (isset($have[$p])) continue;
            try {
                $d = DB::transaction(function () use ($a, $row) {
                    $d = Depreciation::create([
                        'fixed_asset_id' => $a->id, 'period' => $row['period'], 'amount' => $row['amount'],
                        'accumulated' => $row['accumulated'], 'book_value' => $row['book_value'],
                    ]);
                    FixedAssetJournal::postDepreciation($d, $a);
                    return $d;
                });
            } catch (UniqueConstraintViolationException) {
                continue; // dibukukan proses paralel
            }
            $out['created']++;
            $out['amount'] = round($out['amount'] + $row['amount'], 2);
            if ($d->journal_id) $out['journaled']++;
        }
        return $out;
    }

    // ── Simpan / hapus / pelepasan ───────────────────────────────────────────

    private const LOCKED_FIELDS = ['acquisition_date', 'cost', 'residual_value', 'useful_life_months', 'method'];

    /** Buat / ubah aset. $data mengikuti kolom form. */
    public static function save(array $data, ?Asset $asset = null, ?User $by = null): Asset
    {
        $str = fn ($k, $max) => mb_substr(trim((string) ($data[$k] ?? '')), 0, $max);

        $code = mb_strtoupper($str('code', 60));
        if ($code === '') $code = $asset?->code ?? self::nextCode();
        $dup = Asset::query()->where('code', $code)->when($asset, fn ($q) => $q->where('id', '<>', $asset->id))->exists();
        if ($dup) throw new FixedAssetException("Kode aset {$code} sudah dipakai.");

        $name = $str('name', 150);
        if ($name === '') throw new FixedAssetException('Nama aset wajib diisi.');

        $category = (string) ($data['category'] ?? 'lainnya');
        if (!isset(self::CATEGORIES[$category])) throw new FixedAssetException('Kategori aset tidak dikenal.');

        $method = (string) ($data['method'] ?? 'straight_line');
        if (!isset(self::METHODS[$method])) throw new FixedAssetException('Metode penyusutan tidak dikenal.');

        if (empty($data['acquisition_date'])) throw new FixedAssetException('Tanggal perolehan wajib diisi.');
        try {
            $acq = Carbon::parse((string) $data['acquisition_date'])->toDateString();
        } catch (\Throwable) {
            throw new FixedAssetException('Tanggal perolehan tidak valid.');
        }
        if ($acq < '1990-01-01' || $acq > now()->addYear()->toDateString()) throw new FixedAssetException('Tanggal perolehan di luar rentang wajar.');

        $cost = round((float) ($data['cost'] ?? 0), 2);
        $res  = round((float) ($data['residual_value'] ?? 0), 2);
        if ($cost <= 0 || $cost > 999999999999) throw new FixedAssetException('Harga perolehan harus lebih dari 0.');
        if ($res < 0 || $res > $cost) throw new FixedAssetException('Nilai residu harus antara 0 dan harga perolehan.');

        $life = (int) ($data['useful_life_months'] ?? 0);
        if ($life < 1 || $life > self::MAX_LIFE_MONTHS) throw new FixedAssetException('Umur ekonomis harus 1–' . self::MAX_LIFE_MONTHS . ' bulan.');

        $locType = trim((string) ($data['location_type'] ?? ''));
        $locType = $locType === '' ? null : $locType;
        if ($locType !== null && !isset(self::LOCATION_TYPES[$locType])) throw new FixedAssetException('Jenis lokasi tidak dikenal.');
        $locId = (int) ($data['location_id'] ?? 0) ?: null;
        if (in_array($locType, ['pop', 'zone', 'office'], true)) {
            if (!$locId || !isset(self::locationOptions()[$locType][$locId])) {
                throw new FixedAssetException(self::LOCATION_TYPES[$locType] . ' lokasi aset wajib dipilih.');
            }
        } else {
            $locId = null;
        }

        $invId = (int) ($data['inventory_item_id'] ?? 0) ?: null;
        if ($invId) {
            try {
                if (!InventoryItem::query()->whereKey($invId)->exists()) throw new FixedAssetException('Item inventaris tidak ditemukan.');
            } catch (FixedAssetException $e) {
                throw $e;
            } catch (\Throwable) {
                $invId = null;
            }
        }

        $attrs = [
            'code' => $code, 'name' => $name, 'category' => $category, 'acquisition_date' => $acq,
            'cost' => $cost, 'residual_value' => $res, 'useful_life_months' => $life, 'method' => $method,
            'location_type' => $locType, 'location_id' => $locId, 'location_note' => $str('location_note', 150) ?: null,
            'serial_number' => $str('serial_number', 100) ?: null, 'inventory_item_id' => $invId,
            'notes' => trim((string) ($data['notes'] ?? '')) ?: null,
        ];

        if ($asset) {
            if ($asset->depreciations()->exists()) {
                foreach (self::LOCKED_FIELDS as $f) {
                    $old = $f === 'acquisition_date' ? $asset->acquisition_date?->toDateString() : $asset->{$f};
                    $changed = in_array($f, ['cost', 'residual_value'], true) ? abs((float) $old - (float) $attrs[$f]) >= 0.005 : (string) $old !== (string) $attrs[$f];
                    if ($changed) {
                        throw new FixedAssetException('Aset sudah punya penyusutan dibukukan — harga perolehan, residu, umur, metode & tanggal perolehan tidak bisa diubah.');
                    }
                }
            }
            $asset->update($attrs + ['updated_by' => $by?->id]);
            self::log('update', "Aset tetap {$asset->code} diperbarui", $asset);
            return $asset->refresh();
        }

        $asset = Asset::create($attrs + ['status' => 'active', 'created_by' => $by?->id, 'updated_by' => $by?->id]);
        self::log('create', "Aset tetap {$asset->code} ({$asset->name}) ditambahkan — " . self::rp($cost), $asset);
        return $asset;
    }

    /** Hapus aset — hanya bila belum ada penyusutan dibukukan & belum dilepas. */
    public static function delete(Asset $a): void
    {
        if ($a->isDisposed() || $a->depreciations()->exists()) {
            throw new FixedAssetException('Aset yang sudah disusutkan / dilepas tidak bisa dihapus — gunakan Pelepasan (jual/hapus).');
        }
        $code = $a->code;
        $a->delete();
        self::log('delete', "Aset tetap {$code} dihapus");
    }

    /**
     * Pelepasan aset (jual / hapus buku). Penyusutan dibukukan sampai bulan pelepasan dulu, lalu
     * laba/rugi = harga jual − nilai buku. Jurnal pelepasan dibuat bila jurnal aktif & akun lengkap.
     */
    public static function dispose(Asset $a, array $data, ?User $by = null): Asset
    {
        if ($a->isDisposed()) throw new FixedAssetException('Aset sudah dilepas.');
        $type = (string) ($data['disposal_type'] ?? '');
        if (!isset(self::DISPOSAL_TYPES[$type])) throw new FixedAssetException('Jenis pelepasan tidak dikenal.');
        if (empty($data['disposed_at'])) throw new FixedAssetException('Tanggal pelepasan wajib diisi.');
        try {
            $date = Carbon::parse((string) $data['disposed_at'])->startOfDay();
        } catch (\Throwable) {
            throw new FixedAssetException('Tanggal pelepasan tidak valid.');
        }
        if ($date->lt(Carbon::parse($a->acquisition_date)->startOfDay())) throw new FixedAssetException('Tanggal pelepasan tidak boleh sebelum tanggal perolehan.');
        if ($date->gt(now()->endOfDay())) throw new FixedAssetException('Tanggal pelepasan tidak boleh di masa depan.');
        $period = $date->format('Y-m');
        $last = $a->depreciations()->max('period');
        if ($last && $last > $period) {
            throw new FixedAssetException('Penyusutan sudah dibukukan sampai ' . self::periodLabel($last) . ' — tanggal pelepasan minimal bulan tersebut.');
        }
        $price = $type === 'sold' ? round((float) ($data['disposal_price'] ?? 0), 2) : 0.0;
        if ($price < 0) throw new FixedAssetException('Harga jual tidak boleh negatif.');
        $note = mb_substr(trim((string) ($data['disposal_note'] ?? '')), 0, 255) ?: null;

        return DB::transaction(function () use ($a, $type, $date, $period, $price, $note, $by) {
            $a = Asset::query()->lockForUpdate()->findOrFail($a->id);
            if ($a->isDisposed()) throw new FixedAssetException('Aset sudah dilepas.');

            // Bukukan sisa penyusutan s.d. bulan pelepasan (jadwal normal, belum memperhitungkan pelepasan).
            self::depreciateAsset($a, $period);
            FixedAssetJournal::postPending($a->id);

            $acc  = round((float) Depreciation::query()->where('fixed_asset_id', $a->id)->sum('amount'), 2);
            $book = round((float) $a->cost - $acc, 2);
            $gain = round($price - $book, 2);
            $a->update([
                'status' => 'disposed', 'disposed_at' => $date->toDateString(), 'disposal_type' => $type,
                'disposal_price' => $price, 'disposal_book_value' => $book, 'disposal_gain' => $gain,
                'disposal_note' => $note, 'updated_by' => $by?->id,
            ]);
            $journalId = FixedAssetJournal::postDisposal($a->refresh(), $acc);
            if ($journalId) $a->update(['disposal_journal_id' => $journalId]);

            self::log('dispose', "Aset tetap {$a->code} dilepas ({$a->disposalLabel()}) — nilai buku " . self::rp($book)
                . ', ' . ($gain >= 0 ? 'laba ' : 'rugi ') . self::rp(abs($gain)), $a);
            return $a->refresh();
        });
    }

    /** Kode berikutnya: AT-YYYY-#### */
    public static function nextCode(): string
    {
        $prefix = 'AT-' . now()->format('Y') . '-';
        $max = 0;
        foreach (Asset::query()->where('code', 'like', $prefix . '%')->pluck('code') as $c) {
            $s = substr((string) $c, strlen($prefix));
            if (ctype_digit($s)) $max = max($max, (int) $s);
        }
        do {
            $code = $prefix . str_pad((string) ++$max, 4, '0', STR_PAD_LEFT);
        } while (Asset::query()->where('code', $code)->exists());
        return $code;
    }

    // ── Lokasi & referensi ───────────────────────────────────────────────────

    /** ['pop' => [id => nama], 'zone' => [...], 'office' => [...]] */
    public static function locationOptions(): array
    {
        if (isset(self::$locationCache['__all'])) return self::$locationCache['__all'];
        $get = function (string $cls) {
            try {
                return $cls::query()->orderBy('name')->orderBy('id')->pluck('name', 'id')->map(fn ($v) => (string) $v)->all();
            } catch (\Throwable) {
                return [];
            }
        };
        return self::$locationCache['__all'] = [
            'pop'    => $get(Pop::class),
            'zone'   => $get(Zone::class),
            'office' => $get(HrOfficeLocation::class),
        ];
    }

    public static function locationName(?string $type, ?int $id, ?string $note = null): string
    {
        $name = '';
        if ($type && $id) {
            $name = self::locationOptions()[$type][$id] ?? ('#' . $id);
        }
        $parts = array_filter([$type ? (self::LOCATION_TYPES[$type] ?? $type) . ($name !== '' ? ' ' . $name : '') : '', (string) $note]);
        return $parts ? implode(' · ', $parts) : 'Tanpa lokasi';
    }

    /** [id => "KODE — Nama (SN)"] item inventaris aktif (maks 1000). */
    public static function inventoryOptions(): array
    {
        try {
            return InventoryItem::query()->where('is_active', true)->orderBy('name')->limit(1000)->get(['id', 'code', 'name', 'sn'])
                ->mapWithKeys(fn ($i) => [(int) $i->id => trim(($i->code ? $i->code . ' — ' : '') . $i->name . ($i->sn ? ' (' . $i->sn . ')' : ''))])
                ->all();
        } catch (\Throwable) {
            return [];
        }
    }

    public static function inventoryLabel(?int $id): ?string
    {
        if (!$id) return null;
        try {
            $i = InventoryItem::query()->find($id, ['id', 'code', 'name', 'sn']);
            return $i ? trim(($i->code ? $i->code . ' — ' : '') . $i->name . ($i->sn ? ' (' . $i->sn . ')' : '')) : null;
        } catch (\Throwable) {
            return null;
        }
    }

    // ── Laporan ──────────────────────────────────────────────────────────────

    /** Query aset terfilter: q (kode/nama/SN), category, status, location_type, location_id. */
    public static function filtered(array $f)
    {
        return Asset::query()
            ->when(trim((string) ($f['q'] ?? '')) !== '', function ($q) use ($f) {
                $s = '%' . trim((string) $f['q']) . '%';
                $q->where(fn ($w) => $w->where('code', 'like', $s)->orWhere('name', 'like', $s)->orWhere('serial_number', 'like', $s));
            })
            ->when(isset(self::CATEGORIES[$f['category'] ?? '']), fn ($q) => $q->where('category', $f['category']))
            ->when(in_array($f['status'] ?? '', ['active', 'disposed'], true), fn ($q) => $q->where('status', $f['status']))
            ->when(isset(self::LOCATION_TYPES[$f['location_type'] ?? '']), fn ($q) => $q->where('location_type', $f['location_type']))
            ->when(($f['location_type'] ?? '') === 'none', fn ($q) => $q->whereNull('location_type'))
            ->when((int) ($f['location_id'] ?? 0) > 0, fn ($q) => $q->where('location_id', (int) $f['location_id']));
    }

    /**
     * Daftar aset + nilai buku per tanggal (aset diperoleh ≤ tanggal).
     * @return array{rows: array, totals: array}
     */
    public static function register(Carbon|string $asOf, array $filters = []): array
    {
        $asOf = $asOf instanceof Carbon ? $asOf : Carbon::parse($asOf);
        $rows = [];
        $tot = ['count' => 0, 'cost' => 0.0, 'accumulated' => 0.0, 'book_value' => 0.0, 'depreciation_ytd' => 0.0];
        foreach (self::filtered($filters)->whereDate('acquisition_date', '<=', $asOf->toDateString())->orderBy('code')->get() as $a) {
            $pos = self::positionAt($a, $asOf);
            $rows[] = ['asset' => $a] + $pos;
            $tot['count']++;
            if (!$pos['disposed']) {
                $tot['cost'] = round($tot['cost'] + (float) $a->cost, 2);
                $tot['accumulated'] = round($tot['accumulated'] + $pos['accumulated'], 2);
                $tot['book_value'] = round($tot['book_value'] + $pos['book_value'], 2);
            }
            $tot['depreciation_ytd'] = round($tot['depreciation_ytd'] + $pos['depreciation_ytd'], 2);
        }
        return ['rows' => $rows, 'totals' => $tot];
    }

    /**
     * Penyusutan per bulan setahun per kategori (dari jadwal).
     * @return array{months: string[], rows: array<string, array{label:string, months: array<string,float>, total: float}>, totals: array<string,float>, total: float}
     */
    public static function monthly(int $year, array $filters = []): array
    {
        $months = [];
        for ($m = 1; $m <= 12; $m++) $months[] = sprintf('%04d-%02d', $year, $m);
        $rows = [];
        $totals = array_fill_keys($months, 0.0);
        $end = sprintf('%04d-12-31', $year);
        foreach (self::filtered($filters)->whereDate('acquisition_date', '<=', $end)->get() as $a) {
            $s = self::schedule($a);
            foreach ($months as $p) {
                $amt = (float) ($s[$p]['amount'] ?? 0);
                if ($amt == 0.0) continue;
                $rows[$a->category] ??= ['label' => $a->categoryLabel(), 'months' => array_fill_keys($months, 0.0), 'total' => 0.0];
                $rows[$a->category]['months'][$p] = round($rows[$a->category]['months'][$p] + $amt, 2);
                $rows[$a->category]['total'] = round($rows[$a->category]['total'] + $amt, 2);
                $totals[$p] = round($totals[$p] + $amt, 2);
            }
        }
        uasort($rows, fn ($x, $y) => strcmp($x['label'], $y['label']));
        return ['months' => $months, 'rows' => $rows, 'totals' => $totals, 'total' => round(array_sum($totals), 2)];
    }

    /**
     * Per lokasi (POP/area/kantor/lainnya) untuk satu periode: jumlah aset, harga perolehan, penyusutan bulan itu,
     * akumulasi & nilai buku per akhir bulan. Aset yang sudah dilepas sebelum periode tidak dihitung.
     * @return array{rows: array, totals: array}
     */
    public static function byLocation(string $period, ?string $locationType = null): array
    {
        $end = Carbon::parse(self::periodEnd($period));
        $startOfPeriod = $period . '-01';
        $rows = [];
        $tot = ['count' => 0, 'cost' => 0.0, 'depreciation' => 0.0, 'accumulated' => 0.0, 'book_value' => 0.0];
        $q = Asset::query()->whereDate('acquisition_date', '<=', $end->toDateString())
            ->where(fn ($w) => $w->whereNull('disposed_at')->orWhereDate('disposed_at', '>=', $startOfPeriod))
            ->when($locationType === 'none', fn ($w) => $w->whereNull('location_type'))
            ->when($locationType && $locationType !== 'none', fn ($w) => $w->where('location_type', $locationType));
        foreach ($q->get() as $a) {
            $s = self::schedule($a);
            $pos = self::positionAt($a, $end, $s);
            $dep = (float) ($s[$period]['amount'] ?? 0);
            $key = ($a->location_type ?? 'none') . ':' . ($a->location_id ?? 0);
            $rows[$key] ??= [
                'type' => $a->location_type, 'id' => $a->location_id,
                'name' => $a->location_type ? self::locationName($a->location_type, $a->location_id) : 'Tanpa lokasi',
                'count' => 0, 'cost' => 0.0, 'depreciation' => 0.0, 'accumulated' => 0.0, 'book_value' => 0.0,
            ];
            $r = &$rows[$key];
            $r['count']++;
            $r['depreciation'] = round($r['depreciation'] + $dep, 2);
            $tot['count']++;
            $tot['depreciation'] = round($tot['depreciation'] + $dep, 2);
            if (!$pos['disposed']) {
                $r['cost'] = round($r['cost'] + (float) $a->cost, 2);
                $r['accumulated'] = round($r['accumulated'] + $pos['accumulated'], 2);
                $r['book_value'] = round($r['book_value'] + $pos['book_value'], 2);
                $tot['cost'] = round($tot['cost'] + (float) $a->cost, 2);
                $tot['accumulated'] = round($tot['accumulated'] + $pos['accumulated'], 2);
                $tot['book_value'] = round($tot['book_value'] + $pos['book_value'], 2);
            }
            unset($r);
        }
        uasort($rows, fn ($x, $y) => [$x['type'] === null, $x['type'], $x['name']] <=> [$y['type'] === null, $y['type'], $y['name']]);
        return ['rows' => array_values($rows), 'totals' => $tot];
    }

    /**
     * Penyusutan aset di satu POP/area (dimensi Laba per POP/Area) untuk periode — dipakai partial drill-down Laba.
     * @return array{total: float, book_value: float, assets: array<int, array{asset: Asset, amount: float, book_value: float}>}
     */
    public static function forProfitEntity(string $dimension, int $entityId, string $period): array
    {
        $out = ['total' => 0.0, 'book_value' => 0.0, 'assets' => []];
        $type = self::PROFIT_DIMENSIONS[$dimension] ?? null;
        if (!$type || $entityId <= 0 || !self::ready()) return $out;
        $end = Carbon::parse(self::periodEnd($period));
        $assets = Asset::query()->where('location_type', $type)->where('location_id', $entityId)
            ->whereDate('acquisition_date', '<=', $end->toDateString())
            ->where(fn ($w) => $w->whereNull('disposed_at')->orWhereDate('disposed_at', '>=', $period . '-01'))
            ->orderBy('code')->get();
        foreach ($assets as $a) {
            $s = self::schedule($a);
            $amt = (float) ($s[$period]['amount'] ?? 0);
            $pos = self::positionAt($a, $end, $s);
            $out['assets'][] = ['asset' => $a, 'amount' => $amt, 'book_value' => $pos['book_value']];
            $out['total'] = round($out['total'] + $amt, 2);
            $out['book_value'] = round($out['book_value'] + $pos['book_value'], 2);
        }
        return $out;
    }

    /** Ringkasan kartu halaman utama (per hari ini). */
    public static function summary(): array
    {
        $today = now();
        $reg = self::register($today, ['status' => 'active']);
        $period = $today->format('Y-m');
        $monthDep = 0.0;
        foreach ($reg['rows'] as $r) $monthDep = round($monthDep + self::amountFor($r['asset'], $period), 2);
        return [
            'active'       => $reg['totals']['count'],
            'disposed'     => Asset::query()->where('status', 'disposed')->count(),
            'cost'         => $reg['totals']['cost'],
            'accumulated'  => $reg['totals']['accumulated'],
            'book_value'   => $reg['totals']['book_value'],
            'month_dep'    => $monthDep,
            'last_period'  => Depreciation::query()->max('period'),
        ];
    }

    // ── Pengaturan ───────────────────────────────────────────────────────────

    public static function settings(): array
    {
        $out = [
            'fixed_assets_enabled'         => (string) setting('fixed_assets_enabled', '0') === '1',
            'fixed_assets_journal_enabled' => (string) setting('fixed_assets_journal_enabled', '0') === '1',
            'fixed_assets_journal_start'   => (string) setting('fixed_assets_journal_start', ''),
        ];
        foreach (array_keys(FixedAssetJournal::ACCOUNT_SETTINGS) as $k) $out[$k] = (int) setting($k, '0');
        return $out;
    }

    public static function saveSettings(array $in): void
    {
        $g = 'fixed_assets';
        $start = trim((string) ($in['fixed_assets_journal_start'] ?? ''));
        if ($start !== '') $start = self::normalizePeriod($start);
        $accounts = [];
        foreach (FixedAssetJournal::ACCOUNT_SETTINGS as $k => $label) {
            $id = (int) ($in[$k] ?? 0);
            if ($id && !FixedAssetJournal::accountUsable($id)) {
                throw new FixedAssetException("Akun {$label} tidak valid (harus akun aktif, bukan akun kas/bank, bukan akun induk).");
            }
            $accounts[$k] = [$id, $label];
        }
        Setting::set('fixed_assets_enabled', !empty($in['fixed_assets_enabled']) ? '1' : '0', 'Aset Tetap & Penyusutan aktif', 'boolean', $g);
        Setting::set('fixed_assets_journal_enabled', !empty($in['fixed_assets_journal_enabled']) ? '1' : '0', 'Aset Tetap: posting jurnal Akuntansi', 'boolean', $g);
        Setting::set('fixed_assets_journal_start', $start, 'Aset Tetap: jurnal mulai periode (YYYY-MM)', 'text', $g);
        foreach ($accounts as $k => [$id, $label]) {
            Setting::set($k, (string) $id, 'Aset Tetap: akun ' . $label, 'number', $g);
        }
    }

    public static function log(string $action, string $description, ?Asset $subject = null): void
    {
        try {
            ActivityLogger::log('fixed_assets', $action, $description, [
                'subject_type' => $subject ? Asset::class : null,
                'subject_id'   => $subject?->id,
            ]);
        } catch (\Throwable) {
            // log tidak boleh menggagalkan proses
        }
    }
}
