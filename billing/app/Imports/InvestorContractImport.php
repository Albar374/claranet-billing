<?php

namespace App\Imports;

use App\Imports\Concerns\ImportHelpers;
use App\Support\Features\Investor\Investor;
use App\Support\Features\Investor\InvestorContract;
use App\Support\Features\Investor\InvestorService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

/**
 * Import Kontrak Investor (Bagi Hasil Investor) — perusahaan aktif (koneksi default).
 * Kolom: investor*, nama_kontrak*, modal*, mulai*, selesai, bagi_hasil_persen*, dasar, tanpa_ppn, potongan_bulanan,
 *        ket_potongan, stop_balik_modal, status, odp, odc, pop, area, regional, catatan.
 * - Investor dicocokkan dengan NAMA (harus sudah ada — import Investor dulu).
 * - Kontrak dicocokkan dengan (investor, nama_kontrak), tidak membedakan huruf besar/kecil:
 *   sudah ada → DIPERBARUI, belum ada → dibuat. Kontrak kembar → dilewati.
 * - Cakupan: nama ODP / ODC / POP / Area / Regional dipisah koma (cocok nama, case-insensitive). Kontrak baru wajib
 *   minimal satu cakupan. Saat memperbarui, kolom cakupan yang semuanya kosong = cakupan lama dipertahankan;
 *   bila ada yang diisi, cakupan DIGANTI dengan isi file (sama seperti form).
 * - Aturan validasi sama dengan form kontrak. Laporan yang sudah dibuat tidak diubah (draft bisa dihitung ulang).
 */
class InvestorContractImport implements ToCollection, WithHeadingRow
{
    use ImportHelpers;

    /** kolom file => scope_type */
    public const SCOPE_COLUMNS = ['odp' => 'odp', 'odc' => 'odc', 'pop' => 'pop', 'area' => 'zone', 'regional' => 'regional'];

    public array $errors   = [];
    public int   $imported = 0;
    public int   $updated  = 0;
    public int   $skipped  = 0;

    public function collection(Collection $rows): void
    {
        if (!InvestorService::ready()) {
            $this->errors[] = 'Tabel Bagi Hasil Investor belum ada. Jalankan php artisan migrate.';
            $this->skipped += $rows->count();
            return;
        }

        /** @var array<string, int[]> nama investor (lowercase) => [id] */
        $investors = [];
        foreach (Investor::query()->get(['id', 'name']) as $inv) {
            $investors[mb_strtolower(trim((string) $inv->name))][] = (int) $inv->id;
        }
        /** @var array<string, array<string, int[]>> scope_type => nama (lowercase) => [id] */
        $scopeIndex = [];
        foreach (InvestorService::scopeOptions() as $type => $opts) {
            foreach ($opts as $id => $n) $scopeIndex[$type][mb_strtolower(trim((string) $n))][] = (int) $id;
        }
        $seen = [];

        foreach ($rows as $i => $row) {
            $row  = $row->toArray();
            $line = 'Baris ' . ($i + 2);
            if (!array_filter($row, fn ($v) => trim((string) $v) !== '')) continue;

            // ── Investor & nama kontrak ──
            $invName = $this->str($row, 'investor', 'nama_investor');
            if ($invName === '') { $this->fail("{$line}: kolom 'investor' wajib diisi."); continue; }
            $invIds = $investors[mb_strtolower($invName)] ?? [];
            if (!$invIds) { $this->fail("{$line}: investor '{$invName}' tidak ditemukan — import Investor terlebih dahulu."); continue; }
            if (count($invIds) > 1) { $this->fail("{$line}: ada lebih dari satu investor bernama '{$invName}'."); continue; }
            $investorId = $invIds[0];

            $name = $this->str($row, 'nama_kontrak', 'kontrak', 'nama');
            if ($name === '' || mb_strlen($name) > 150) { $this->fail("{$line}: kolom 'nama_kontrak' wajib diisi (maks 150 karakter)."); continue; }
            $key = $investorId . '|' . mb_strtolower($name);
            if (isset($seen[$key])) { $this->fail("{$line}: kontrak '{$name}' ({$invName}) muncul lebih dari sekali di file, dilewati."); continue; }
            $seen[$key] = true;

            $matches = InvestorContract::query()->where('investor_id', $investorId)
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->get();
            if ($matches->count() > 1) { $this->fail("{$line}: investor '{$invName}' punya lebih dari satu kontrak bernama '{$name}'."); continue; }
            $existing = $matches->first();

            // ── Angka & tanggal ──
            $capital = $this->num($row['modal'] ?? null);
            if ($capital === null || $capital < 0 || $capital > 100000000000) { $this->fail("{$line}: kolom 'modal' wajib angka 0 – 100.000.000.000."); continue; }
            $share = $this->num($row['bagi_hasil_persen'] ?? null);
            if ($share === null || $share < 0 || $share > 100) { $this->fail("{$line}: kolom 'bagi_hasil_persen' wajib angka 0 – 100."); continue; }
            $start = $this->date($row['mulai'] ?? null);
            if (!$start) { $this->fail("{$line}: kolom 'mulai' wajib tanggal (YYYY-MM-DD / DD/MM/YYYY)."); continue; }
            $endRaw = $row['selesai'] ?? null;
            $end = $this->date($endRaw);
            if (trim((string) $endRaw) !== '' && !$end) { $this->fail("{$line}: kolom 'selesai' bukan tanggal yang valid."); continue; }
            if ($end && $end < $start) { $this->fail("{$line}: tanggal selesai tidak boleh sebelum tanggal mulai."); continue; }
            $costRaw = $row['potongan_bulanan'] ?? null;
            $cost = $this->num($costRaw);
            if (trim((string) $costRaw) !== '' && ($cost === null || $cost < 0 || $cost > 10000000000)) { $this->fail("{$line}: kolom 'potongan_bulanan' harus angka 0 – 10.000.000.000."); continue; }

            $basis = $this->basis($this->str($row, 'dasar', 'basis'), $existing?->basis ?? 'paid');
            if ($basis === null) { $this->fail("{$line}: kolom 'dasar' harus 'paid' (pembayaran diterima) atau 'billed' (tagihan terbit)."); continue; }
            $status = $this->status($this->str($row, 'status'), $existing?->status ?? 'active');
            if ($status === null) { $this->fail("{$line}: kolom 'status' harus salah satu: " . implode(', ', array_keys(InvestorContract::STATUSES)) . '.'); continue; }

            $costNote = $this->str($row, 'ket_potongan', 'keterangan_potongan', 'cost_note');
            if (mb_strlen($costNote) > 150) { $this->fail("{$line}: kolom 'ket_potongan' maks 150 karakter."); continue; }
            $notes = $this->str($row, 'catatan', 'notes');
            if (mb_strlen($notes) > 2000) { $this->fail("{$line}: kolom 'catatan' maks 2000 karakter."); continue; }

            // ── Cakupan ──
            $input = [];
            $scopeError = null;
            $anyScope = false;
            foreach (self::SCOPE_COLUMNS as $col => $type) {
                $raw = $this->str($row, $col);
                if ($raw === '') continue;
                $anyScope = true;
                foreach (preg_split('/\s*[,;]\s*/', $raw) ?: [] as $n) {
                    $n = trim($n);
                    if ($n === '') continue;
                    $ids = $scopeIndex[$type][mb_strtolower($n)] ?? [];
                    if (!$ids) { $scopeError = strtoupper($col) . " '{$n}' tidak ditemukan"; break 2; }
                    if (count($ids) > 1) { $scopeError = strtoupper($col) . " '{$n}' bernama kembar"; break 2; }
                    $input[$type][] = $ids[0];
                }
            }
            if ($scopeError) { $this->fail("{$line}: cakupan {$scopeError}."); continue; }
            $scopes = $anyScope ? InvestorService::resolveScopes($input) : [];
            if (!$existing && !$scopes) { $this->fail("{$line}: isi minimal satu cakupan (odp, odc, pop, area atau regional)."); continue; }

            $data = [
                'investor_id'     => $investorId,
                'name'            => $name,
                'capital_amount'  => round($capital, 2),
                'start_date'      => $start,
                'end_date'        => $end,
                'share_percent'   => round($share, 2),
                'basis'           => $basis,
                'exclude_tax'     => $this->bool($row['tanpa_ppn'] ?? null, $existing ? (bool) $existing->exclude_tax : true),
                'monthly_cost'    => round((float) ($cost ?? 0), 2),
                'cost_note'       => $costNote !== '' ? $costNote : null,
                'stop_at_payback' => $this->bool($row['stop_balik_modal'] ?? null, $existing ? (bool) $existing->stop_at_payback : false),
                'status'          => $status,
                'notes'           => $notes !== '' ? $notes : null,
            ];

            DB::transaction(function () use ($existing, $data, $scopes) {
                if ($existing) {
                    $existing->update($data);
                    if ($scopes) InvestorService::syncScopes($existing, $scopes);
                } else {
                    $k = InvestorContract::create($data + ['created_by' => auth()->id()]);
                    InvestorService::syncScopes($k, $scopes);
                }
            });
            $existing ? $this->updated++ : $this->imported++;
        }
    }

    private function basis(string $v, string $default): ?string
    {
        $v = mb_strtolower(trim($v));
        if ($v === '') return $default;
        if (in_array($v, ['paid', 'bayar', 'dibayar', 'pembayaran', 'pembayaran diterima'], true)) return 'paid';
        if (in_array($v, ['billed', 'tagihan', 'tagihan terbit', 'invoice'], true)) return 'billed';
        return null;
    }

    private function status(string $v, string $default): ?string
    {
        $v = mb_strtolower(trim($v));
        if ($v === '') return $default;
        if (array_key_exists($v, InvestorContract::STATUSES)) return $v;
        foreach (InvestorContract::STATUSES as $k => $label) {
            if (mb_strtolower($label) === $v) return $k;
        }
        return null;
    }

    private function fail(string $msg): void
    {
        $this->errors[] = $msg;
        $this->skipped++;
    }
}
