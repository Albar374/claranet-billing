<?php

namespace App\Imports;

use App\Imports\Concerns\ImportHelpers;
use App\Support\Features\SalesTarget\SalesPerformance;
use App\Support\Features\SalesTarget\SalesTarget;
use App\Support\Features\SalesTarget\SalesTargetException;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

/**
 * Import Target Sales (perusahaan aktif) — ditulis lewat SalesPerformance::saveTarget() (idempoten per periode + sales/area:
 * sudah ada → DIPERBARUI). Tidak pernah menghapus target.
 * Kolom: periode* (YYYY-MM), jenis (sales | area; bawaan sales), sales (nama di menu Sales, wajib bila jenis sales),
 *        area (nama zona, wajib bila jenis area), target_pelanggan, target_mrc, target_lead, catatan.
 * Butuh izin sales-targets.index.edit (halaman Import Data hanya dijaga settings.import).
 */
class SalesTargetImport implements ToCollection, WithHeadingRow
{
    use ImportHelpers;

    public const HEADINGS = ['periode', 'jenis', 'sales', 'area', 'target_pelanggan', 'target_mrc', 'target_lead', 'catatan'];

    public const MAX_ROWS = 2000;

    public array $errors   = [];
    public int   $imported = 0;
    public int   $updated  = 0;
    public int   $skipped  = 0;

    public function collection(Collection $rows): void
    {
        if (!SalesPerformance::ready()) {
            $this->errors[] = 'Tabel Target Sales belum ada. Jalankan php artisan migrate.';
            $this->skipped += $rows->count();
            return;
        }
        if ($this->denied($rows->count())) return;

        $sales = [];
        foreach (SalesPerformance::salesPeople() as $s) {
            $sales[mb_strtolower(trim((string) $s->name))][] = (int) $s->id;
        }
        $areas = [];
        foreach (SalesPerformance::areas() as $id => $name) {
            $areas[mb_strtolower(trim($name))][] = (int) $id;
        }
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

            $periodRaw = $row['periode'] ?? $row['period'] ?? $row['bulan'] ?? null;
            $period = $this->period($periodRaw);
            if (!$period) {
                $this->fail("{$line}: periode wajib diisi dengan format YYYY-MM (mis. " . now()->format('Y-m') . ').');
                continue;
            }

            $jenis = mb_strtolower($this->str($row, 'jenis', 'scope', 'tipe'));
            $scope = in_array($jenis, ['', 'sales', 'per sales', 'sale'], true) ? 'sales'
                : (in_array($jenis, ['area', 'per area', 'zona', 'zone', 'tim', 'team'], true) ? 'area' : null);
            if (!$scope) {
                $this->fail("{$line}: jenis harus sales atau area.");
                continue;
            }

            if ($scope === 'sales') {
                $name = $this->str($row, 'sales', 'nama_sales', 'nama');
                $ids = $sales[mb_strtolower($name)] ?? [];
                if ($name === '' || !$ids) {
                    $this->fail("{$line}: sales \"{$name}\" tidak ditemukan di menu Sales.");
                    continue;
                }
                if (count($ids) > 1) {
                    $this->fail("{$line}: ada lebih dari satu sales bernama \"{$name}\".");
                    continue;
                }
                $data = ['sales_id' => $ids[0]];
            } else {
                $name = $this->str($row, 'area', 'zona', 'zone');
                $ids = $areas[mb_strtolower($name)] ?? [];
                if ($name === '' || !$ids) {
                    $this->fail("{$line}: area \"{$name}\" tidak ditemukan.");
                    continue;
                }
                if (count($ids) > 1) {
                    $this->fail("{$line}: ada lebih dari satu area bernama \"{$name}\".");
                    continue;
                }
                $data = ['zone_id' => $ids[0]];
            }

            $key = $period . '|' . SalesTarget::keyFor($scope, (int) reset($data));
            if (isset($seen[$key])) {
                $this->fail("{$line}: target {$name} periode {$period} muncul lebih dari sekali di file, dilewati.");
                continue;
            }
            $seen[$key] = true;

            $customers = $this->num($row['target_pelanggan'] ?? $row['pelanggan_baru'] ?? null);
            $mrc = $this->num($row['target_mrc'] ?? $row['mrc'] ?? null);
            $leads = $this->num($row['target_lead'] ?? $row['lead'] ?? null);

            try {
                $existed = SalesTarget::query()->where('period', $period)->where('scope_key', SalesTarget::keyFor($scope, (int) reset($data)))->exists();
                SalesPerformance::saveTarget($data + [
                    'period'           => $period,
                    'scope'            => $scope,
                    'target_customers' => $customers !== null ? (int) round($customers) : 0,
                    'target_mrc'       => $mrc ?? 0,
                    'target_leads'     => $leads !== null ? (int) round($leads) : null,
                    'notes'            => $this->str($row, 'catatan', 'notes', 'keterangan'),
                ], auth()->id());
                $existed ? $this->updated++ : $this->imported++;
            } catch (SalesTargetException $e) {
                $this->fail("{$line}: " . $e->getMessage());
            }
        }
    }

    /** "2026-12", "12/2026", "12-2026", tanggal apa pun (→ bulannya), serial Excel. */
    private function period(mixed $v): ?string
    {
        if ($v === null || $v === '') return null;
        $s = is_string($v) ? trim($v) : $v;
        if (is_string($s)) {
            if (preg_match('/^(\d{4})[-\/.](\d{1,2})$/', $s, $m)) return $this->ym((int) $m[1], (int) $m[2]);
            if (preg_match('/^(\d{1,2})[-\/.](\d{4})$/', $s, $m)) return $this->ym((int) $m[2], (int) $m[1]);
        }
        $d = $this->date($s);
        return $d ? substr($d, 0, 7) : null;
    }

    private function ym(int $y, int $m): ?string
    {
        return ($m >= 1 && $m <= 12 && $y >= 2000 && $y <= 2100) ? sprintf('%04d-%02d', $y, $m) : null;
    }

    /** Sama dengan OperasionalLookups::deniedFor — izin edit modul (CLI/tes tanpa user → diizinkan). */
    private function denied(int $rows): bool
    {
        $u = auth()->user();
        if (!$u) return false;
        try {
            $ctx = app(\App\Services\DeveloperRoleContextService::class);
            if ($ctx->canUseDeveloperBypass($u) || $u->hasRole('Administrator') || $ctx->canAccessPermission($u, SalesPerformance::PERMISSION_EDIT)) {
                return false;
            }
        } catch (\Throwable) {
            // gagal cek izin → tolak (aman)
        }
        $this->errors[] = 'Anda tidak memiliki akses ubah (' . SalesPerformance::PERMISSION_EDIT . ') untuk data ini — import dibatalkan.';
        $this->skipped += $rows;
        return true;
    }

    private function fail(string $msg): void
    {
        $this->errors[] = $msg;
        $this->skipped++;
    }
}
