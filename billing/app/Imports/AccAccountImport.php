<?php

namespace App\Imports;

use App\Imports\Concerns\ImportHelpers;
use App\Models\AccAccount;
use App\Services\AccountingService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

/**
 * Import Bagan Akun akuntansi (acc_accounts).
 * Kolom: kode*, nama*, tipe* (aset/kewajiban/ekuitas/pendapatan/beban), induk (kode akun induk),
 *        saldo_awal, deskripsi, aktif.
 * - Kode akun unik (case-insensitive) → akun yang sudah ada (termasuk akun sistem & akun kas) DILEWATI.
 * - Induk dicocokkan by KODE, boleh akun yang ada di sistem atau baris lain di file yang sama (urutan bebas).
 *   Aturan sama dengan form Bagan Akun: tipe induk harus sama, akun kas/kategori tidak bisa jadi induk.
 * - Saldo awal hanya untuk Aset/Kewajiban/Ekuitas (Pendapatan/Beban → 0); jurnal saldo awal dibuat lewat
 *   AccountingService::syncOpening seperti AccountingController::accountsStore.
 * - Akun kas & akun kategori TIDAK dibuat dari sini — otomatis dari Akun Kas & Bank / Kategori Keuangan.
 */
class AccAccountImport implements ToCollection, WithHeadingRow
{
    use ImportHelpers;

    public array $errors   = [];
    public int   $imported = 0;
    public int   $skipped  = 0;

    public const TYPE_ALIASES = [
        'asset' => 'ASSET', 'aset' => 'ASSET', 'aktiva' => 'ASSET', 'harta' => 'ASSET',
        'liability' => 'LIABILITY', 'kewajiban' => 'LIABILITY', 'hutang' => 'LIABILITY', 'utang' => 'LIABILITY', 'liabilitas' => 'LIABILITY',
        'equity' => 'EQUITY', 'ekuitas' => 'EQUITY', 'modal' => 'EQUITY',
        'revenue' => 'REVENUE', 'pendapatan' => 'REVENUE', 'income' => 'REVENUE',
        'expense' => 'EXPENSE', 'beban' => 'EXPENSE', 'biaya' => 'EXPENSE',
    ];

    public const TYPE_TEXT = [
        'ASSET' => 'aset', 'LIABILITY' => 'kewajiban', 'EQUITY' => 'ekuitas', 'REVENUE' => 'pendapatan', 'EXPENSE' => 'beban',
    ];

    public function collection(Collection $rows): void
    {
        $svc = app(AccountingService::class);

        // kode (lowercase) → ['id','type','leaf'] ; leaf = akun kas/kategori (tidak boleh jadi induk).
        $known = [];
        foreach (AccAccount::get(['id', 'code', 'type', 'finance_account_id', 'finance_category_id']) as $a) {
            $known[mb_strtolower(trim((string) $a->code))] = [
                'id' => (int) $a->id, 'type' => $a->type,
                'leaf' => (bool) ($a->finance_account_id || $a->finance_category_id),
            ];
        }

        // Tahap 1: validasi kolom per baris.
        $pending = [];
        $inFile  = [];
        foreach ($rows as $i => $row) {
            $row  = $row->toArray();
            $line = $i + 2;

            if ($this->blank($row)) continue;

            $code = $this->str($row, 'kode', 'kode_akun', 'code');
            $name = $this->str($row, 'nama', 'nama_akun', 'name');
            if ($code === '' || $name === '') {
                $this->fail($line, $code === '' ? "kolom 'kode' wajib diisi." : "kolom 'nama' wajib diisi.");
                continue;
            }
            if (mb_strlen($code) > 20) {
                $this->fail($line, 'kode akun maksimal 20 karakter.');
                continue;
            }
            if (mb_strlen($name) > 150) {
                $this->fail($line, 'nama akun maksimal 150 karakter.');
                continue;
            }

            $ckey = mb_strtolower($code);
            if (isset($known[$ckey])) {
                $this->fail($line, "Akun {$code} sudah ada, dilewati.");
                continue;
            }
            if (isset($inFile[$ckey])) {
                $this->fail($line, "kode {$code} ganda di file (sudah ada di baris {$inFile[$ckey]}), dilewati.");
                continue;
            }

            $typeRaw = $this->str($row, 'tipe', 'jenis', 'type');
            $type    = self::TYPE_ALIASES[mb_strtolower($typeRaw)] ?? null;
            if (!$type) {
                $this->fail($line, $typeRaw === ''
                    ? "kolom 'tipe' wajib diisi (aset / kewajiban / ekuitas / pendapatan / beban)."
                    : "tipe '{$typeRaw}' tidak dikenal (pakai: aset, kewajiban, ekuitas, pendapatan, beban).");
                continue;
            }

            $openingRaw = $this->raw($row, 'saldo_awal', 'opening_balance');
            $opening    = $openingRaw === null ? 0.0 : $this->num($openingRaw);
            if ($opening === null || abs($opening) > 999999999999) {
                $this->fail($line, "saldo_awal '{$openingRaw}' tidak valid.");
                continue;
            }
            if (!in_array($type, ['ASSET', 'LIABILITY', 'EQUITY'], true)) {
                $opening = 0.0; // akun pendapatan/beban tidak punya saldo awal
            }

            $inFile[$ckey] = $line;
            $pending[] = [
                'line'    => $line,
                'key'     => $ckey,
                'parent'  => $this->str($row, 'induk', 'kode_induk', 'parent', 'akun_induk'),
                'data'    => [
                    'code'            => $code,
                    'name'            => $name,
                    'type'            => $type,
                    'normal_balance'  => AccAccount::normalFor($type),
                    'opening_balance' => round($opening, 2),
                    'description'     => mb_substr($this->str($row, 'deskripsi', 'keterangan', 'description'), 0, 255) ?: null,
                    'is_active'       => $this->bool($row['aktif'] ?? $row['is_active'] ?? null, true),
                ],
            ];
        }

        // Tahap 2: buat akun; baris yang induknya baris lain di file diproses setelah induknya dibuat.
        do {
            $progress = false;
            foreach ($pending as $idx => $p) {
                $parentId = null;
                if ($p['parent'] !== '') {
                    $parent = $known[mb_strtolower($p['parent'])] ?? null;
                    if (!$parent) {
                        continue; // mungkin induknya baris lain yang belum dibuat → coba di putaran berikut
                    }
                    if ($parent['type'] !== $p['data']['type']) {
                        $this->fail($p['line'], "akun induk {$p['parent']} harus bertipe sama ("
                            . self::TYPE_TEXT[$p['data']['type']] . ').');
                        unset($pending[$idx]);
                        continue;
                    }
                    if ($parent['leaf']) {
                        $this->fail($p['line'], "akun {$p['parent']} adalah akun kas/kategori — tidak bisa menjadi akun induk.");
                        unset($pending[$idx]);
                        continue;
                    }
                    $parentId = $parent['id'];
                }

                unset($pending[$idx]);
                $progress = true;
                try {
                    $acc = DB::transaction(function () use ($p, $parentId, $svc) {
                        $acc = AccAccount::create($p['data'] + ['parent_id' => $parentId]);
                        $svc->syncOpening($acc);
                        return $acc;
                    });
                } catch (\Throwable $e) {
                    $this->fail($p['line'], "akun {$p['data']['code']} gagal disimpan: " . $e->getMessage());
                    continue;
                }
                $svc->logAccount('create', $acc, "Akun {$acc->code} {$acc->name} dibuat (import)");
                $known[$p['key']] = ['id' => (int) $acc->id, 'type' => $acc->type, 'leaf' => false];
                $this->imported++;
            }
        } while ($progress && $pending);

        foreach ($pending as $p) {
            $this->fail($p['line'], "akun induk '{$p['parent']}' tidak ditemukan (isi dengan kode akun yang ada).");
        }
        usort($this->errors, fn ($a, $b) => $this->lineOf($a) <=> $this->lineOf($b));
    }

    private function lineOf(string $msg): int
    {
        return preg_match('/^Baris (\d+)/', $msg, $m) ? (int) $m[1] : 0;
    }

    private function fail(int $line, string $msg): void
    {
        $this->errors[] = "Baris {$line}: {$msg}";
        $this->skipped++;
    }

    /** Nilai mentah kolom pertama yang terisi (angka Excel tetap numerik agar num() tidak salah baca titik desimal). */
    private function raw(array $row, string ...$keys): mixed
    {
        foreach ($keys as $k) {
            if (isset($row[$k]) && trim((string) $row[$k]) !== '') return is_string($row[$k]) ? trim($row[$k]) : $row[$k];
        }
        return null;
    }

    private function blank(array $row): bool
    {
        return collect($row)->every(fn ($v) => trim((string) $v) === '');
    }
}
