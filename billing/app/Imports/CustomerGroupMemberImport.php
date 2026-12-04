<?php

namespace App\Imports;

use App\Imports\Concerns\ImportHelpers;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Support\Features\CustomerGroups;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

/**
 * Import keanggotaan AKUN INDUK (perusahaan aktif = koneksi default).
 * Kolom: akun_induk*, customer_id, mode_tagihan (gabungan|terpisah), kirim_wa_anggota (ya|tidak),
 *        nama_pic, telepon_pic, email_pic, npwp, alamat, nama_pelanggan (info saja, tidak diimport).
 * - Akun induk dicocokkan dengan NAMA (tanpa beda huruf besar/kecil): belum ada → dibuat; sudah ada →
 *   kolom akun induk yang DIISI memperbarui datanya (kolom kosong tidak mengubah apa pun).
 * - customer_id kosong → baris hanya membuat/memperbarui data akun induk (tanpa anggota).
 * - Pelanggan dicocokkan dengan ID Pelanggan (customers.customer_id). Penambahan anggota lewat
 *   CustomerGroups::addMembers (aturan fitur: satu pelanggan hanya di satu akun induk).
 * - Sudah anggota akun induk yang sama → dilewati tanpa galat (import ulang aman / idempoten).
 *   Anggota akun induk LAIN → ditolak (keluarkan dulu dari halaman Akun Induk). Tidak pernah menghapus data.
 */
class CustomerGroupMemberImport implements ToCollection, WithHeadingRow
{
    use ImportHelpers;

    public array $errors   = [];
    public int   $imported = 0;
    public int   $skipped  = 0;
    public int   $updated  = 0;

    private const MODES = [
        'gabungan' => 'consolidated', 'consolidated' => 'consolidated', 'tagihan gabungan' => 'consolidated',
        'terpisah' => 'separate', 'separate' => 'separate', 'tagihan terpisah' => 'separate',
    ];

    public function collection(Collection $rows): void
    {
        if (!CustomerGroups::ready()) {
            $this->errors[] = 'Tabel Akun Induk belum ada. Jalankan php artisan migrate.';
            $this->skipped += $rows->count();
            return;
        }

        /** @var array<string, CustomerGroup> $groups nama lowercase => akun induk */
        $groups = [];
        foreach (CustomerGroup::query()->orderBy('id')->get() as $g) {
            $groups[mb_strtolower(trim((string) $g->name))] ??= $g;
        }
        $touched = []; // id akun induk yang sudah dihitung "diperbarui" / dibuat di import ini
        $userId = auth()->id();

        foreach ($rows as $i => $row) {
            $row  = $row->toArray();
            $line = 'Baris ' . ($i + 2);

            if (!array_filter($row, fn ($v) => trim((string) $v) !== '')) continue; // baris kosong

            $name = $this->str($row, 'akun_induk', 'nama_akun_induk', 'group');
            $code = $this->str($row, 'customer_id', 'id_pelanggan');
            if ($name === '') {
                $this->fail("{$line}: kolom 'akun_induk' wajib diisi.");
                continue;
            }
            if (mb_strlen($name) > 150) {
                $this->fail("{$line}: nama akun induk maksimal 150 karakter.");
                continue;
            }

            // Data akun induk (opsional)
            $attrs = [];
            $modeRaw = mb_strtolower($this->str($row, 'mode_tagihan', 'billing_mode'));
            if ($modeRaw !== '') {
                if (!isset(self::MODES[$modeRaw])) {
                    $this->fail("{$line}: mode_tagihan '{$modeRaw}' tidak dikenal (isi gabungan / terpisah).");
                    continue;
                }
                $attrs['billing_mode'] = self::MODES[$modeRaw];
            }
            $notify = $this->str($row, 'kirim_wa_anggota', 'notify_members');
            if ($notify !== '') $attrs['notify_members'] = $this->bool($notify, true);
            $email = $this->str($row, 'email_pic', 'pic_email');
            if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $this->fail("{$line}: email_pic '{$email}' tidak valid.");
                continue;
            }
            foreach ([
                'pic_name'  => [$this->str($row, 'nama_pic', 'pic_name'), 150],
                'pic_phone' => [$this->str($row, 'telepon_pic', 'no_pic', 'pic_phone'), 30],
                'pic_email' => [$email, 150],
                'npwp'      => [$this->str($row, 'npwp'), 30],
                'address'   => [$this->str($row, 'alamat', 'address'), 1000],
            ] as $col => [$val, $max]) {
                if ($val !== '') $attrs[$col] = mb_substr($val, 0, $max);
            }

            $customer = null;
            if ($code !== '') {
                $customer = Customer::query()->where('customer_id', $code)->first(['id', 'customer_id', 'name']);
                if (!$customer) {
                    $this->fail("{$line}: pelanggan dengan ID '{$code}' tidak ditemukan.");
                    continue;
                }
            }

            // Akun induk: buat / perbarui kolom yang diisi.
            $key = mb_strtolower($name);
            $group = $groups[$key] ?? null;
            if (!$group) {
                $group = CustomerGroup::create(array_merge([
                    'name' => $name, 'billing_mode' => 'consolidated', 'notify_members' => true, 'created_by' => $userId,
                ], $attrs));
                $groups[$key] = $group;
                $touched[$group->id] = true;
                if (!$customer) {
                    $this->imported++; // baris akun induk tanpa anggota
                    continue;
                }
            } elseif ($attrs) {
                $group->fill($attrs);
                if ($group->isDirty()) {
                    $group->save();
                    if (!isset($touched[$group->id])) {
                        $touched[$group->id] = true;
                        $this->updated++;
                    }
                }
            }

            if (!$customer) continue; // baris data akun induk saja (tanpa customer_id)

            // Keanggotaan
            $current = DB::table('customer_group_members')->where('customer_id', $customer->id)->value('group_id');
            if ($current && (int) $current === (int) $group->id) {
                $this->skipped++; // sudah anggota akun induk ini
                continue;
            }
            if ($current) {
                $other = CustomerGroup::query()->whereKey($current)->value('name') ?? ('#' . $current);
                $this->fail("{$line}: pelanggan {$customer->customer_id} ({$customer->name}) sudah anggota akun induk '{$other}'. Keluarkan dulu dari halaman Akun Induk.");
                continue;
            }

            $res = CustomerGroups::addMembers($group, [$customer->id]);
            if ($res['added'] > 0) {
                $this->imported++;
            } else {
                $this->fail("{$line}: pelanggan {$customer->customer_id} gagal ditambahkan (sudah anggota akun induk lain).");
            }
        }
    }

    private function fail(string $msg): void
    {
        $this->errors[] = $msg;
        $this->skipped++;
    }
}
