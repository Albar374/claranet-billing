<?php

namespace App\Imports\Operasional;

use App\Imports\Concerns\ImportHelpers;
use App\Support\Features\Poles\Pole;
use App\Support\Features\Poles\PolePermit;
use App\Support\Features\Poles\Poles;
use App\Support\Features\Poles\PolesException;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

/**
 * Import Izin Jaringan — ditulis lewat Poles::savePermit() (validasi tanggal berlaku & cakupan).
 * Kolom: jenis_izin*, nama_izin*, penerbit*, nomor_izin, berlaku_dari, berlaku_sampai, cakupan, zona, regional,
 *        keterangan_cakupan, kode_tiang, status, catatan.
 * - Kunci alami: nomor_izin (bila diisi), selain itu nama_izin + penerbit (tidak membedakan huruf besar/kecil).
 *   Sudah ada → DIPERBARUI, belum ada → dibuat.
 * - cakupan: semua | area (isi zona / regional / keterangan_cakupan) | tiang (isi kode_tiang dipisah koma; saat memperbarui
 *   kosong = daftar tiang tetap).
 * - Dokumen izin (berkas) tidak disentuh — unggah dari halaman izin. Tidak pernah menghapus data.
 */
class PolePermitImport implements ToCollection, WithHeadingRow
{
    use ImportHelpers, OperasionalLookups;

    public const HEADINGS = [
        'jenis_izin', 'nama_izin', 'penerbit', 'nomor_izin', 'berlaku_dari', 'berlaku_sampai', 'cakupan', 'zona', 'regional',
        'keterangan_cakupan', 'kode_tiang', 'status', 'catatan',
    ];

    /** Label cakupan untuk template/ekspor ↔ key Poles::PERMIT_SCOPES. */
    public const SCOPE_WORDS = ['all' => 'semua', 'area' => 'area', 'poles' => 'tiang'];

    public const MAX_ROWS = 2000;

    public array $errors   = [];
    public int   $imported = 0;
    public int   $updated  = 0;
    public int   $skipped  = 0;

    public function collection(Collection $rows): void
    {
        if (!Poles::ready()) {
            $this->errors[] = 'Tabel Sewa Tiang & Izin belum ada. Jalankan php artisan migrate.';
            $this->skipped += $rows->count();
            return;
        }
        if ($this->deniedFor(Poles::PERMISSION_EDIT, $rows->count())) return;
        $byNumber = [];
        $byTitle = [];
        foreach (PolePermit::query()->orderBy('id')->get() as $p) {
            if ($p->permit_number) $byNumber[mb_strtolower(trim($p->permit_number))] ??= $p;
            $byTitle[self::titleKey($p->title, $p->issuer)] ??= $p;
        }
        $poleIds = [];
        foreach (Pole::query()->get(['id', 'code']) as $p) $poleIds[strtoupper((string) $p->code)] = (int) $p->id;
        $zones = Poles::zoneOptions();
        $regionals = Poles::regionalOptions();
        $scopeAliases = array_flip(self::SCOPE_WORDS) + ['seluruh jaringan' => 'all', 'seluruh' => 'all', 'tiang tertentu' => 'poles'];
        $seen = [];
        $n = 0;

        foreach ($rows as $i => $row) {
            $row  = $row->toArray();
            $line = 'Baris ' . ($i + 2);
            if (!array_filter($row, fn ($v) => trim((string) $v) !== '')) continue;
            if (++$n > self::MAX_ROWS) {
                $this->fail('Maksimal ' . self::MAX_ROWS . ' baris per impor — sisa baris dilewati.');
                break;
            }

            $title = $this->str($row, 'nama_izin', 'title', 'nama');
            $issuer = $this->str($row, 'penerbit', 'issuer');
            if ($title === '' || mb_strlen($title) > 150) {
                $this->fail("{$line}: kolom 'nama_izin' wajib diisi (maks 150 karakter).");
                continue;
            }
            if ($issuer === '' || mb_strlen($issuer) > 150) {
                $this->fail("{$line}: kolom 'penerbit' wajib diisi (maks 150 karakter).");
                continue;
            }
            $number = $this->str($row, 'nomor_izin', 'permit_number', 'no_izin');
            $key = $number !== '' ? 'no:' . mb_strtolower($number) : 't:' . self::titleKey($title, $issuer);
            if (isset($seen[$key])) {
                $this->fail("{$line}: izin \"" . ($number ?: $title) . '" muncul lebih dari sekali di file, dilewati.');
                continue;
            }
            $permit = $number !== '' ? ($byNumber[mb_strtolower($number)] ?? null) : ($byTitle[self::titleKey($title, $issuer)] ?? null);

            $typeRaw = $this->str($row, 'jenis_izin', 'permit_type', 'jenis');
            $type = $typeRaw === '' ? ($permit?->permit_type ?? null) : $this->keyFromMap(Poles::PERMIT_TYPES, $typeRaw);
            if (!$type) {
                $this->fail("{$line}: jenis_izin " . ($typeRaw === '' ? 'wajib diisi' : "\"{$typeRaw}\" tidak dikenal") . ' (pilihan: ' . implode(', ', array_keys(Poles::PERMIT_TYPES)) . ').');
                continue;
            }

            $scopeRaw = $this->str($row, 'cakupan', 'scope_type', 'scope');
            $scope = $scopeRaw === '' ? ($permit?->scope_type ?? 'all') : $this->keyFromMap(Poles::PERMIT_SCOPES, $scopeRaw, $scopeAliases);
            if (!$scope) {
                $this->fail("{$line}: cakupan \"{$scopeRaw}\" tidak dikenal (pilihan: semua, area, tiang).");
                continue;
            }

            $statusRaw = $this->str($row, 'status');
            $status = $statusRaw === '' ? ($permit?->status ?? 'active')
                : $this->keyFromMap(['active' => 'Aktif', 'revoked' => 'Dicabut'], $statusRaw, ['berlaku' => 'active']);
            if (!$status) {
                $this->fail("{$line}: status \"{$statusRaw}\" tidak dikenal (pilihan: aktif, dicabut).");
                continue;
            }

            $from = $until = null;
            $fromRaw = $row['berlaku_dari'] ?? $row['valid_from'] ?? null;
            $untilRaw = $row['berlaku_sampai'] ?? $row['valid_until'] ?? null;
            if (trim((string) $fromRaw) !== '' && !($from = $this->date($fromRaw))) {
                $this->fail("{$line}: berlaku_dari tidak valid (pakai YYYY-MM-DD atau DD/MM/YYYY).");
                continue;
            }
            if (trim((string) $untilRaw) !== '' && !($until = $this->date($untilRaw))) {
                $this->fail("{$line}: berlaku_sampai tidak valid (pakai YYYY-MM-DD atau DD/MM/YYYY).");
                continue;
            }

            $zoneId = $regionalId = null;
            if ($scope === 'area') {
                $zoneRaw = $this->str($row, 'zona', 'zone');
                $regRaw = $this->str($row, 'regional');
                if ($zoneRaw !== '' && !($zoneId = $this->idFromOptions($zones, $zoneRaw))) {
                    $this->fail("{$line}: zona \"{$zoneRaw}\" tidak ditemukan.");
                    continue;
                }
                if ($regRaw !== '' && !($regionalId = $this->idFromOptions($regionals, $regRaw))) {
                    $this->fail("{$line}: regional \"{$regRaw}\" tidak ditemukan.");
                    continue;
                }
            }

            $ids = [];
            if ($scope === 'poles') {
                $codes = $this->splitList($this->str($row, 'kode_tiang', 'tiang', 'pole_codes'));
                $unknown = [];
                foreach ($codes as $c) {
                    $id = $poleIds[strtoupper($c)] ?? null;
                    if ($id) {
                        $ids[] = $id;
                    } else {
                        $unknown[] = $c;
                    }
                }
                if ($unknown) {
                    $this->fail("{$line}: kode tiang tidak ditemukan: " . implode(', ', array_slice($unknown, 0, 10)) . (count($unknown) > 10 ? ', …' : '') . '.');
                    continue;
                }
                if (!$codes && $permit) {
                    $ids = $permit->poles()->pluck('poles.id')->map(fn ($v) => (int) $v)->all(); // kosong = daftar tiang tetap
                }
            }

            $data = [
                'permit_type'   => $type,
                'title'         => $title,
                'issuer'        => $issuer,
                'permit_number' => $number,
                'valid_from'    => $from,
                'valid_until'   => $until,
                'scope_type'    => $scope,
                'zone_id'       => $zoneId,
                'regional_id'   => $regionalId,
                'scope_note'    => $this->str($row, 'keterangan_cakupan', 'scope_note'),
                'status'        => $status,
                'notes'         => $this->str($row, 'catatan', 'notes'),
                'pole_ids'      => $ids,
            ];

            try {
                $saved = Poles::savePermit($data, $permit, auth()->user());
            } catch (PolesException $e) {
                $this->fail("{$line}: " . $e->getMessage());
                continue;
            } catch (\Throwable $e) {
                $this->fail("{$line}: gagal disimpan — " . mb_substr($e->getMessage(), 0, 150));
                continue;
            }
            $permit ? $this->updated++ : $this->imported++;
            if ($saved->permit_number) $byNumber[mb_strtolower(trim($saved->permit_number))] = $saved;
            $byTitle[self::titleKey($saved->title, $saved->issuer)] ??= $saved;
            $seen[$key] = true;
        }
    }

    private function fail(string $msg): void
    {
        $this->errors[] = $msg;
        $this->skipped++;
    }

    private static function titleKey(?string $title, ?string $issuer): string
    {
        return mb_strtolower(trim((string) $title)) . '|' . mb_strtolower(trim((string) $issuer));
    }
}
