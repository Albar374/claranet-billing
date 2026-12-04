<?php

namespace App\Imports\Operasional;

use App\Imports\Concerns\ImportHelpers;
use App\Support\Features\Maintenance\Maintenance;
use App\Support\Features\Maintenance\MaintenanceException;
use App\Support\Features\Maintenance\MaintenancePlan;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

/**
 * Import Rencana Perawatan Berkala (beserta butir checklist) — ditulis lewat Maintenance::savePlan() (validasi aset,
 * checklist, penanggung jawab; tugas terbuka ikut penanggung jawab baru).
 * Kolom: nama*, tipe_aset*, aset*, interval, satuan_interval, jatuh_tempo_berikutnya*, teknisi, tim_role, aktif, checklist*, catatan.
 * - Kunci alami: nama + tipe_aset + aset (tidak membedakan huruf besar/kecil) → sudah ada = DIPERBARUI, belum = dibuat.
 * - checklist: butir dipisah ";" atau baris baru; penanda opsional [foto] (wajib foto) & [nilai] / [nilai:satuan]
 *   (wajib isi angka), mis. "Redaman optik [nilai:dBm]; Kebersihan box [foto]".
 * - Saat memperbarui: checklist / jatuh_tempo_berikutnya kosong = tidak diubah.
 * - Tidak pernah menghapus data. Data = perusahaan aktif (koneksi default).
 */
class MaintenancePlanImport implements ToCollection, WithHeadingRow
{
    use ImportHelpers, OperasionalLookups;

    public const HEADINGS = [
        'nama', 'tipe_aset', 'aset', 'interval', 'satuan_interval', 'jatuh_tempo_berikutnya', 'teknisi', 'tim_role', 'aktif',
        'checklist', 'catatan',
    ];

    public const MAX_ROWS = 5000;

    public array $errors   = [];
    public int   $imported = 0;
    public int   $updated  = 0;
    public int   $skipped  = 0;

    private const UNIT_ALIASES = ['hari' => 'day', 'harian' => 'day', 'minggu' => 'week', 'mingguan' => 'week', 'bulan' => 'month', 'bulanan' => 'month'];

    public function collection(Collection $rows): void
    {
        if (!Maintenance::ready()) {
            $this->errors[] = 'Tabel Perawatan Berkala belum ada. Jalankan php artisan migrate.';
            $this->skipped += $rows->count();
            return;
        }
        if ($this->deniedFor(Maintenance::PERMISSION_EDIT, $rows->count())) return;

        $assets = Maintenance::assetOptions();
        $existing = [];
        foreach (MaintenancePlan::query()->orderBy('id')->get() as $p) {
            $existing[self::key($p->name, $p->asset_type, $p->asset_id, $p->asset_label)] ??= $p;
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

            $name = $this->str($row, 'nama', 'name', 'nama_rencana');
            if ($name === '' || mb_strlen($name) > 150) {
                $this->fail("{$line}: kolom 'nama' wajib diisi (maks 150 karakter).");
                continue;
            }

            $type = $this->keyFromMap(Maintenance::ASSET_TYPES, $this->str($row, 'tipe_aset', 'asset_type', 'tipe'), ['lain' => 'other', 'lain-lain' => 'other']);
            if (!$type) {
                $this->fail("{$line}: tipe_aset wajib salah satu: " . implode(', ', array_keys(Maintenance::ASSET_TYPES)) . '.');
                continue;
            }

            $assetRaw = $this->str($row, 'aset', 'asset', 'nama_aset');
            $assetId = null;
            $assetLabel = $assetRaw;
            if (isset(Maintenance::ASSET_MODELS[$type])) {
                $assetId = $this->idFromOptions($assets[$type] ?? [], $assetRaw);
                if (!$assetId) {
                    $this->fail("{$line}: " . Maintenance::ASSET_TYPES[$type] . " \"{$assetRaw}\" tidak ditemukan (isi nama persis seperti di data jaringan).");
                    continue;
                }
                $assetLabel = (string) ($assets[$type][$assetId] ?? $assetRaw);
            } elseif ($assetRaw === '') {
                $this->fail("{$line}: kolom 'aset' wajib diisi (untuk tipe Lainnya: nama aset bebas, mis. Genset POP Utama).");
                continue;
            }

            $key = self::key($name, $type, $assetId, $assetLabel);
            if (isset($seen[$key])) {
                $this->fail("{$line}: rencana \"{$name}\" untuk aset yang sama muncul lebih dari sekali di file, dilewati.");
                continue;
            }
            $plan = $existing[$key] ?? null;

            $intervalRaw = $this->str($row, 'interval', 'interval_value', 'setiap');
            $interval = $intervalRaw === '' ? ($plan?->interval_value ?? 1) : $this->num($intervalRaw);
            if ($interval === null || floor((float) $interval) != $interval || $interval < 1 || $interval > 3650) {
                $this->fail("{$line}: interval harus angka bulat 1–3650.");
                continue;
            }

            $unitRaw = $this->str($row, 'satuan_interval', 'interval_unit', 'satuan');
            $unit = $unitRaw === '' ? ($plan?->interval_unit ?? 'month') : $this->keyFromMap(Maintenance::UNITS, $unitRaw, self::UNIT_ALIASES);
            if (!$unit) {
                $this->fail("{$line}: satuan_interval '{$unitRaw}' tidak dikenal (pilihan: hari, minggu, bulan).");
                continue;
            }

            $dueRaw = $row['jatuh_tempo_berikutnya'] ?? $row['next_due_at'] ?? $row['jatuh_tempo'] ?? null;
            $due = $this->date($dueRaw);
            if (!$due && trim((string) $dueRaw) !== '') {
                $this->fail("{$line}: jatuh_tempo_berikutnya tidak valid (pakai YYYY-MM-DD atau DD/MM/YYYY).");
                continue;
            }
            $due ??= $plan?->next_due_at?->toDateString();
            if (!$due) {
                $this->fail("{$line}: jatuh_tempo_berikutnya wajib diisi untuk rencana baru.");
                continue;
            }

            $userId = null;
            $teknisi = $this->str($row, 'teknisi', 'penanggung_jawab', 'assigned_user');
            if ($teknisi !== '') {
                $userId = $this->findUserId($teknisi);
                if (!$userId) {
                    $this->fail("{$line}: teknisi \"{$teknisi}\" tidak ditemukan (isi nama atau email user teknisi).");
                    continue;
                }
            }
            $role = null;
            $roleRaw = $this->str($row, 'tim_role', 'tim', 'assigned_role');
            if ($roleRaw !== '' && !$userId) {
                $role = $this->findRoleName($roleRaw);
                if (!$role) {
                    $this->fail("{$line}: role tim \"{$roleRaw}\" tidak ditemukan.");
                    continue;
                }
            }

            $checklistRaw = $this->str($row, 'checklist', 'butir_checklist', 'item_checklist');
            $checklist = $checklistRaw !== '' ? self::parseChecklist($checklistRaw) : ($plan ? $plan->checklistItems() : []);
            if (!$checklist) {
                $this->fail("{$line}: checklist wajib berisi minimal satu butir (pisahkan dengan ;).");
                continue;
            }
            if (count($checklist) > Maintenance::MAX_ITEMS) {
                $this->fail("{$line}: checklist maksimal " . Maintenance::MAX_ITEMS . ' butir.');
                continue;
            }

            $notes = $this->str($row, 'catatan', 'notes', 'keterangan');
            $data = [
                'name'             => $name,
                'asset_type'       => $type,
                'asset_id'         => $assetId,
                'asset_label'      => $assetLabel,
                'interval_value'   => (int) $interval,
                'interval_unit'    => $unit,
                'next_due_at'      => $due,
                'assigned_user_id' => $userId,
                'assigned_role'    => $role,
                'is_active'        => $this->bool($row['aktif'] ?? $row['is_active'] ?? null, true),
                'notes'            => $notes !== '' ? $notes : null,
                'checklist'        => $checklist,
            ];

            try {
                $saved = Maintenance::savePlan($data, $plan, auth()->user());
            } catch (MaintenanceException $e) {
                $this->fail("{$line}: " . $e->getMessage());
                continue;
            } catch (\Throwable $e) {
                $this->fail("{$line}: gagal disimpan — " . mb_substr($e->getMessage(), 0, 150));
                continue;
            }
            $plan ? $this->updated++ : $this->imported++;
            $existing[$key] = $saved;
            $seen[$key] = true;
        }
    }

    private function fail(string $msg): void
    {
        $this->errors[] = $msg;
        $this->skipped++;
    }

    public static function key(string $name, string $type, ?int $assetId, ?string $label): string
    {
        $asset = isset(Maintenance::ASSET_MODELS[$type]) ? (string) (int) $assetId : mb_strtolower(trim((string) $label));
        return mb_strtolower(trim($name)) . '|' . $type . '|' . $asset;
    }

    /** "Butir A [foto]; Butir B [nilai:dBm]" → [{label, require_photo, require_value, unit}]. */
    public static function parseChecklist(string $raw): array
    {
        $out = [];
        foreach (preg_split('/[;\r\n]+/', $raw) ?: [] as $part) {
            $part = trim($part);
            if ($part === '') continue;
            $photo = false;
            $value = false;
            $unit = null;
            if (preg_match_all('/\[\s*(foto|photo|nilai|value)\s*(?::\s*([^\]]*))?\]/iu', $part, $m, PREG_SET_ORDER)) {
                foreach ($m as $flag) {
                    if (in_array(mb_strtolower($flag[1]), ['foto', 'photo'], true)) {
                        $photo = true;
                    } else {
                        $value = true;
                        $u = trim((string) ($flag[2] ?? ''));
                        if ($u !== '') $unit = mb_substr($u, 0, 20);
                    }
                }
                $part = trim(preg_replace('/\[\s*(foto|photo|nilai|value)\s*(?::\s*[^\]]*)?\]/iu', '', $part));
            }
            if ($part === '') continue;
            $out[] = ['label' => mb_substr($part, 0, 200), 'require_photo' => $photo, 'require_value' => $value, 'unit' => $unit];
        }
        return $out;
    }

    /** Kebalikan parseChecklist — dipakai ekspor (kolom sama dengan template). */
    public static function formatChecklist(array $items): string
    {
        $parts = [];
        foreach ($items as $it) {
            $s = (string) ($it['label'] ?? '');
            if (!empty($it['require_photo'])) $s .= ' [foto]';
            if (!empty($it['require_value'])) $s .= ' [nilai' . (!empty($it['unit']) ? ':' . $it['unit'] : '') . ']';
            $parts[] = $s;
        }
        return implode('; ', $parts);
    }
}
