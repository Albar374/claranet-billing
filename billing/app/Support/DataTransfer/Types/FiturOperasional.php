<?php

namespace App\Support\DataTransfer\Types;

use App\Exports\Generic\RowsExport;
use App\Exports\Generic\TemplateExport;
use App\Imports\Operasional\BookingClosedDateImport;
use App\Imports\Operasional\BookingSlotImport;
use App\Imports\Operasional\MaintenancePlanImport;
use App\Imports\Operasional\PoleImport;
use App\Imports\Operasional\PoleLeaseImport;
use App\Imports\Operasional\PolePermitImport;
use App\Support\Features\Booking\BookingClosedDate;
use App\Support\Features\Booking\BookingSlot;
use App\Support\Features\Booking\InstallBooking;
use App\Support\Features\Maintenance\Maintenance;
use App\Support\Features\Maintenance\MaintenancePlan;
use App\Support\Features\Poles\Pole;
use App\Support\Features\Poles\PoleLease;
use App\Support\Features\Poles\PolePermit;
use App\Support\Features\Poles\Poles;

/**
 * Operasional Lapangan & Infrastruktur (fitur 1.0.48–1.0.61) — data master/setup yang layak diisi massal:
 *  - rencana-perawatan     : rencana Perawatan Berkala + butir checklist (Maintenance::savePlan)
 *  - tiang-jaringan        : registri tiang (Poles::savePole; padanan impor CSV di halaman Tiang yang tetap ada)
 *  - kontrak-sewa-tiang    : kontrak sewa tiang (Poles::saveLease)
 *  - izin-jaringan         : izin jaringan (Poles::savePermit)
 *  - slot-jadwal-pasang    : template slot mingguan Jadwal Pemasangan (InstallBooking::saveSlot)
 *  - tanggal-tutup-pasang  : tanggal tutup / libur Jadwal Pemasangan (InstallBooking::addClosedDate)
 * Transaksional (tugas perawatan, pembayaran sewa, booking, draft pembelian) TIDAK diimpor — dibuat oleh sistem/halaman.
 * Export = data saat ini dengan kolom sama dengan template (bisa diedit lalu diimport ulang).
 */
class FiturOperasional
{
    public const MAX_EXPORT = 50000;

    public static function types(): array
    {
        return [
            'rencana-perawatan' => [
                'permission' => 'maintenance.index',
                'group' => 'operasional', 'label' => 'Rencana Perawatan Berkala', 'title' => 'Import Rencana Perawatan Berkala',
                'desc'  => 'Rencana perawatan aset (POP/ODC/ODP/router/OLT/lainnya) + interval + checklist + penanggung jawab. Dicocokkan dengan nama + aset.',
                'icon'  => 'fa-calendar-check', 'color' => 'teal',
                'cols'  => 'nama*, tipe_aset*, aset*, interval, satuan_interval, jatuh_tempo_berikutnya*, teknisi, tim_role, aktif, checklist*, catatan',
                'import'   => MaintenancePlanImport::class,
                'template' => fn () => self::planTemplate(),
                'export'   => fn () => new RowsExport('Rencana Perawatan', MaintenancePlanImport::HEADINGS, self::planRows()),
                'count'    => fn () => Maintenance::ready() ? MaintenancePlan::query()->count() : 0,
            ],
            'tiang-jaringan' => [
                'permission' => 'poles.index',
                'group' => 'operasional', 'label' => 'Tiang Jaringan', 'title' => 'Import Tiang Jaringan',
                'desc'  => 'Registri tiang (pemilik, koordinat, zona, ODP/ODC, status). Dicocokkan dengan kode tiang; kolom kosong tidak menimpa.',
                'icon'  => 'fa-tower-broadcast', 'color' => 'orange',
                'cols'  => 'kode*, pemilik, nama_pemilik, latitude, longitude, alamat, zona, odp, odc, status, catatan',
                'import'   => PoleImport::class,
                'template' => fn () => self::poleTemplate(),
                'export'   => fn () => new RowsExport('Tiang', PoleImport::HEADINGS, self::poleRows()),
                'count'    => fn () => Poles::ready() ? Pole::query()->count() : 0,
            ],
            'kontrak-sewa-tiang' => [
                'permission' => 'poles.index',
                'group' => 'operasional', 'label' => 'Kontrak Sewa Tiang', 'title' => 'Import Kontrak Sewa Tiang',
                'desc'  => 'Kontrak sewa tiang ke pemilik (harga per tiang, periode, jatuh tempo). Dicocokkan dengan nomor kontrak / nama. Pembayaran dicatat dari halaman kontrak.',
                'icon'  => 'fa-file-contract', 'color' => 'amber',
                'cols'  => 'nama*, jenis_pemilik, nama_pemilik*, kontak_pemilik, nomor_kontrak, jumlah_tiang, kode_tiang, harga_per_tiang*, periode, tanggal_mulai*, tanggal_berakhir, jatuh_tempo_berikutnya, status, catatan',
                'import'   => PoleLeaseImport::class,
                'template' => fn () => self::leaseTemplate(),
                'export'   => fn () => new RowsExport('Kontrak Sewa', PoleLeaseImport::HEADINGS, self::leaseRows()),
                'count'    => fn () => Poles::ready() ? PoleLease::query()->count() : 0,
            ],
            'izin-jaringan' => [
                'permission' => 'poles.index',
                'group' => 'operasional', 'label' => 'Izin Jaringan', 'title' => 'Import Izin Jaringan',
                'desc'  => 'Izin tiang/galian/crossing/pemda (penerbit, nomor, masa berlaku, cakupan). Dicocokkan dengan nomor izin / nama + penerbit. Dokumen diunggah dari halaman izin.',
                'icon'  => 'fa-stamp', 'color' => 'indigo',
                'cols'  => 'jenis_izin*, nama_izin*, penerbit*, nomor_izin, berlaku_dari, berlaku_sampai, cakupan, zona, regional, keterangan_cakupan, kode_tiang, status, catatan',
                'import'   => PolePermitImport::class,
                'template' => fn () => self::permitTemplate(),
                'export'   => fn () => new RowsExport('Izin Jaringan', PolePermitImport::HEADINGS, self::permitRows()),
                'count'    => fn () => Poles::ready() ? PolePermit::query()->count() : 0,
            ],
            'slot-jadwal-pasang' => [
                'permission' => 'booking.index',
                'group' => 'operasional', 'label' => 'Slot Jadwal Pemasangan', 'title' => 'Import Slot Jadwal Pemasangan',
                'desc'  => 'Template slot mingguan (hari, jam, kuota, area, tim/teknisi). Dicocokkan dengan hari + jam + area. Booking yang ada tidak berubah.',
                'icon'  => 'fa-calendar-plus', 'color' => 'cyan',
                'cols'  => 'hari*, jam_mulai*, jam_selesai*, kuota*, area, regional, tim_role, teknisi, aktif, catatan',
                'import'   => BookingSlotImport::class,
                'template' => fn () => self::slotTemplate(),
                'export'   => fn () => new RowsExport('Slot Jadwal', BookingSlotImport::HEADINGS, self::slotRows()),
                'count'    => fn () => InstallBooking::ready() ? BookingSlot::query()->count() : 0,
            ],
            'tanggal-tutup-pasang' => [
                'permission' => 'booking.index',
                'group' => 'operasional', 'label' => 'Tanggal Tutup Pemasangan', 'title' => 'Import Tanggal Tutup / Libur Pemasangan',
                'desc'  => 'Tanggal libur jadwal pemasangan (semua area atau per area). Tanggal + area yang sama → alasan diperbarui.',
                'icon'  => 'fa-calendar-xmark', 'color' => 'red',
                'cols'  => 'tanggal*, sampai_tanggal, area, alasan',
                'import'   => BookingClosedDateImport::class,
                'template' => fn () => self::closedTemplate(),
                'export'   => fn () => new RowsExport('Tanggal Tutup', BookingClosedDateImport::HEADINGS, self::closedRows()),
                'count'    => fn () => InstallBooking::ready() ? BookingClosedDate::query()->count() : 0,
            ],
        ];
    }

    // ── Referensi umum ───────────────────────────────────────────────────────

    /** [[heading], [k, v], ...] dari peta [key => label]. */
    private static function mapSheet(string $h1, string $h2, array $map): array
    {
        $rows = [[$h1, $h2]];
        foreach ($map as $k => $v) $rows[] = [(string) $k, (string) $v];
        return $rows;
    }

    private static function namesSheet(string $heading, array $options): array
    {
        $rows = [[$heading]];
        foreach ($options as $name) $rows[] = [(string) $name];
        return $rows;
    }

    private static function technicianSheet(): array
    {
        $rows = [['nama', 'email']];
        try {
            foreach (\App\Models\User::withRoleScoped(\App\Models\User::TEKNISI_ROLE, ['id', 'name', 'email']) as $u) {
                $rows[] = [$u->name, $u->email];
            }
        } catch (\Throwable) {
        }
        return $rows;
    }

    private static function poleCodes(iterable $poles): string
    {
        $codes = [];
        foreach ($poles as $p) $codes[] = $p->code;
        sort($codes);
        return implode(', ', $codes);
    }

    // ── Rencana perawatan ────────────────────────────────────────────────────

    private static function planRows(): array
    {
        if (!Maintenance::ready()) return [];
        $assets = Maintenance::assetOptions();
        return MaintenancePlan::with('assignee:id,name')->orderBy('name')->orderBy('id')->limit(self::MAX_EXPORT)->get()
            ->map(fn (MaintenancePlan $p) => [
                $p->name, $p->asset_type,
                isset(Maintenance::ASSET_MODELS[$p->asset_type]) ? ($assets[$p->asset_type][$p->asset_id] ?? $p->asset_label) : $p->asset_label,
                (int) $p->interval_value, mb_strtolower(Maintenance::UNITS[$p->interval_unit] ?? 'bulan'), $p->next_due_at,
                $p->assigned_user_id ? $p->assignee?->name : null, $p->assigned_user_id ? null : $p->assigned_role, (bool) $p->is_active,
                MaintenancePlanImport::formatChecklist($p->checklistItems()), $p->notes,
            ])->all();
    }

    private static function planTemplate(): TemplateExport
    {
        $refs = ['Tipe Aset' => self::mapSheet('tipe_aset', 'keterangan', Maintenance::ASSET_TYPES)];
        $assets = Maintenance::ready() ? Maintenance::assetOptions() : [];
        foreach (Maintenance::ASSET_MODELS as $type => $_) {
            $refs['Aset ' . Maintenance::ASSET_TYPES[$type]] = self::namesSheet('nama', $assets[$type] ?? []);
        }
        $refs['Teknisi'] = self::technicianSheet();

        return new TemplateExport('Rencana Perawatan Berkala', MaintenancePlanImport::HEADINGS, [
            ['Cek ODP bulanan', 'odp', 'ODP-001', 1, 'bulan', now()->addDays(7)->toDateString(), '', '', 'ya',
                'Kondisi fisik & kebersihan [foto]; Redaman optik [nilai:dBm]; Label port terpasang', ''],
            ['Servis genset POP', 'other', 'Genset POP Utama', 3, 'bulan', now()->addMonth()->startOfMonth()->toDateString(), '', '', 'ya',
                'Ganti oli [foto]; Jam operasi [nilai:jam]; Uji start', 'Contoh aset bebas (tipe Lainnya)'],
        ], [
            'Kolom wajib: nama, tipe_aset, aset, jatuh_tempo_berikutnya (rencana baru), checklist (rencana baru).',
            'Rencana dicocokkan dengan NAMA + TIPE ASET + ASET (tidak membedakan huruf besar/kecil): sudah ada → DIPERBARUI, belum ada → dibuat baru. Tidak ada data yang dihapus.',
            'tipe_aset: pop, odc, odp, router, olt, other (lihat sheet Tipe Aset). aset: nama POP/ODC/ODP/router/OLT persis seperti di data jaringan (lihat sheet Aset …); untuk other isi nama aset bebas.',
            'interval: angka 1–3650 (bawaan 1). satuan_interval: hari, minggu, atau bulan (bawaan bulan). Contoh: 3 + bulan = tiap 3 bulan.',
            'jatuh_tempo_berikutnya: tanggal YYYY-MM-DD atau DD/MM/YYYY. Saat memperbarui, kosong = tidak diubah.',
            'teknisi: nama atau email user teknisi (lihat sheet Teknisi) — penanggung jawab perorangan mengalahkan tim_role. tim_role: nama role (tim). Keduanya kosong = semua teknisi.',
            'checklist: butir dipisah titik koma (;) atau baris baru. Tambahkan [foto] bila wajib foto, [nilai] atau [nilai:satuan] bila wajib isi angka. Maks ' . Maintenance::MAX_ITEMS . ' butir. Saat memperbarui, kosong = checklist tidak diubah.',
            'Perubahan checklist hanya berlaku untuk tugas berikutnya; tugas terbuka ikut penanggung jawab baru. aktif: ya/tidak (bawaan ya).',
            'Hapus baris contoh sebelum import. File hasil Export memakai kolom yang sama, bisa diedit lalu diimport ulang.',
        ], $refs);
    }

    // ── Tiang ────────────────────────────────────────────────────────────────

    private static function poleRows(): array
    {
        if (!Poles::ready()) return [];
        $zones = Poles::zoneOptions();
        $odps = Poles::odpOptions();
        $odcs = Poles::odcOptions();
        $rows = [];
        Pole::query()->lazyById(1000)->take(self::MAX_EXPORT)->each(function (Pole $p) use (&$rows, $zones, $odps, $odcs) {
            $rows[] = [
                $p->code, $p->owner_type, $p->owner_name,
                $p->latitude !== null ? rtrim(rtrim(number_format((float) $p->latitude, 7, '.', ''), '0'), '.') : null,
                $p->longitude !== null ? rtrim(rtrim(number_format((float) $p->longitude, 7, '.', ''), '0'), '.') : null,
                $p->address, $zones[$p->zone_id] ?? null, $odps[$p->odp_id] ?? null, $odcs[$p->odc_id] ?? null, $p->status, $p->notes,
            ];
        });
        usort($rows, fn ($a, $b) => strcmp((string) $a[0], (string) $b[0]));
        return $rows;
    }

    private static function poleTemplate(): TemplateExport
    {
        return new TemplateExport('Tiang Jaringan', PoleImport::HEADINGS, [
            ['TG-0001', 'pln', 'PLN ULP Kota', '-6.2000000', '106.8166667', 'Jl. Merdeka No. 1', '', '', '', 'active', 'Tiang beton 9 m'],
            ['TG-0002', 'sendiri', '', '', '', 'Gg. Melati', '', '', '', 'planned', ''],
        ], [
            'Kolom wajib: kode (maks 60 karakter, otomatis huruf besar).',
            'Tiang dicocokkan dengan KODE: sudah ada → DIPERBARUI (kolom kosong TIDAK menimpa data lama), belum ada → dibuat baru (bawaan pemilik pln, status active). Tidak ada data yang dihapus.',
            'pemilik: pln, telkom, pemda, sendiri, lainnya. status: active (terpasang), planned (rencana), damaged (rusak), removed (dicabut). Lihat sheet Pemilik & Status.',
            'latitude / longitude: angka desimal (titik atau koma), mis. -6.2000000 dan 106.8166667. Isi keduanya.',
            'zona / odp / odc: nama persis seperti di data jaringan (lihat sheet Zona / ODP / ODC) atau ID-nya. Regional mengikuti zona.',
            'Foto tiang diunggah dari halaman Tiang atau portal teknisi. Impor CSV di halaman Tiang tetap bisa dipakai.',
            'Hapus baris contoh sebelum import. File hasil Export memakai kolom yang sama, bisa diedit lalu diimport ulang.',
        ], [
            'Pemilik' => self::mapSheet('pemilik', 'keterangan', Poles::OWNER_TYPES),
            'Status'  => self::mapSheet('status', 'keterangan', Poles::POLE_STATUSES),
            'Zona'    => self::namesSheet('nama', Poles::ready() ? Poles::zoneOptions() : []),
            'ODP'     => self::namesSheet('nama', Poles::ready() ? Poles::odpOptions() : []),
            'ODC'     => self::namesSheet('nama', Poles::ready() ? Poles::odcOptions() : []),
        ]);
    }

    // ── Kontrak sewa tiang ───────────────────────────────────────────────────

    private static function leaseRows(): array
    {
        if (!Poles::ready()) return [];
        return PoleLease::with(['poles' => fn ($q) => $q->select('poles.id', 'poles.code')])->orderBy('name')->orderBy('id')->limit(self::MAX_EXPORT)->get()
            ->map(fn (PoleLease $l) => [
                $l->name, $l->lessor_type, $l->lessor_name, $l->lessor_contact, $l->contract_number, (int) $l->pole_count,
                self::poleCodes($l->poles), (float) $l->price_per_pole, $l->periodLabel(), $l->start_date, $l->end_date,
                $l->next_due_date, $l->statusLabel(), $l->notes,
            ])->all();
    }

    private static function leaseTemplate(): TemplateExport
    {
        return new TemplateExport('Kontrak Sewa Tiang', PoleLeaseImport::HEADINGS, [
            ['Sewa Tiang PLN Kec. Kota', 'pln', 'PLN ULP Kota', '0812xxxx (Pak Budi)', 'SPK/PLN/2026/001', 120, '', 15000, 'bulanan',
                now()->startOfMonth()->toDateString(), '', now()->startOfMonth()->addMonth()->toDateString(), 'aktif', ''],
            ['Sewa Tiang Telkom Jalur A', 'telkom', 'Telkom Witel', '', '', 0, 'TG-0001, TG-0002', 250000, 'tahunan',
                now()->startOfYear()->toDateString(), '', '', 'aktif', 'Contoh dengan daftar tiang'],
        ], [
            'Kolom wajib: nama, nama_pemilik, harga_per_tiang, tanggal_mulai; serta jumlah_tiang ATAU kode_tiang.',
            'Kontrak dicocokkan dengan NOMOR_KONTRAK bila diisi, selain itu dengan NAMA (tidak membedakan huruf besar/kecil): sudah ada → DIPERBARUI, belum ada → dibuat baru. Tidak ada data yang dihapus.',
            'jenis_pemilik: pln, telkom, pemda, sendiri, lainnya (bawaan pln). periode: bulanan / tahunan (bawaan bulanan). status: aktif, berakhir, dibatalkan (bawaan aktif).',
            'harga_per_tiang: rupiah per tiang per periode (boleh 15.000 / 15000). Tagihan per periode = jumlah tiang × harga per tiang.',
            'kode_tiang: kode tiang dipisah koma (harus sudah ada di registri tiang — impor Tiang Jaringan dulu). Bila diisi, jumlah tiang = jumlah kode. Saat memperbarui, kosong = daftar tiang tidak diubah.',
            'Tanggal: YYYY-MM-DD atau DD/MM/YYYY. jatuh_tempo_berikutnya kosong: kontrak baru = tanggal_mulai, kontrak lama = tidak diubah.',
            'Pembayaran sewa & akun/kategori Transaksi Kas TIDAK diimpor — atur dari halaman detail kontrak.',
            'Hapus baris contoh sebelum import. File hasil Export memakai kolom yang sama, bisa diedit lalu diimport ulang.',
        ], [
            'Jenis Pemilik' => self::mapSheet('jenis_pemilik', 'keterangan', Poles::OWNER_TYPES),
        ]);
    }

    // ── Izin jaringan ────────────────────────────────────────────────────────

    private static function permitRows(): array
    {
        if (!Poles::ready()) return [];
        $zones = Poles::zoneOptions();
        $regionals = Poles::regionalOptions();
        return PolePermit::with(['poles' => fn ($q) => $q->select('poles.id', 'poles.code')])->orderBy('title')->orderBy('id')->limit(self::MAX_EXPORT)->get()
            ->map(fn (PolePermit $p) => [
                $p->permit_type, $p->title, $p->issuer, $p->permit_number, $p->valid_from, $p->valid_until,
                PolePermitImport::SCOPE_WORDS[$p->scope_type] ?? $p->scope_type,
                $zones[$p->zone_id] ?? null, $regionals[$p->regional_id] ?? null, $p->scope_note,
                $p->scope_type === 'poles' ? self::poleCodes($p->poles) : null,
                $p->status === 'revoked' ? 'dicabut' : 'aktif', $p->notes,
            ])->all();
    }

    private static function permitTemplate(): TemplateExport
    {
        return new TemplateExport('Izin Jaringan', PolePermitImport::HEADINGS, [
            ['tiang', 'Izin Tanam Tiang Kel. Sukamaju', 'Kelurahan Sukamaju', '503/123/2026', '2026-01-01', '2027-12-31', 'area', '', '', 'RW 01–05', '', 'aktif', ''],
            ['penyelenggara', 'NIB Penyelenggara Jasa Internet', 'OSS / Kominfo', 'NIB-1234567890', '', '', 'semua', '', '', '', '', 'aktif', 'Tanpa masa berlaku'],
        ], [
            'Kolom wajib: jenis_izin, nama_izin, penerbit.',
            'Izin dicocokkan dengan NOMOR_IZIN bila diisi, selain itu dengan NAMA_IZIN + PENERBIT (tidak membedakan huruf besar/kecil): sudah ada → DIPERBARUI, belum ada → dibuat baru. Tidak ada data yang dihapus.',
            'jenis_izin: lihat sheet Jenis Izin. status: aktif / dicabut (bawaan aktif).',
            'berlaku_dari / berlaku_sampai: YYYY-MM-DD atau DD/MM/YYYY; berlaku_sampai kosong = tanpa batas. Pengingat izin habis memakai berlaku_sampai.',
            'cakupan: semua (seluruh jaringan), area (isi zona dan/atau regional, atau keterangan_cakupan), tiang (isi kode_tiang dipisah koma; saat memperbarui kosong = daftar tiang tidak diubah).',
            'Dokumen izin (PDF/foto) tidak diimpor — unggah dari halaman Izin.',
            'Hapus baris contoh sebelum import. File hasil Export memakai kolom yang sama, bisa diedit lalu diimport ulang.',
        ], [
            'Jenis Izin' => self::mapSheet('jenis_izin', 'keterangan', Poles::PERMIT_TYPES),
            'Zona'       => self::namesSheet('nama', Poles::ready() ? Poles::zoneOptions() : []),
            'Regional'   => self::namesSheet('nama', Poles::ready() ? Poles::regionalOptions() : []),
        ]);
    }

    // ── Slot & tanggal tutup jadwal pemasangan ──────────────────────────────

    private static function slotRows(): array
    {
        if (!InstallBooking::ready()) return [];
        $zones = InstallBooking::zoneNames();
        $regionals = InstallBooking::regionalNames();
        return BookingSlot::with('assignee:id,name')->orderBy('weekday')->orderBy('start_time')->orderBy('id')->limit(self::MAX_EXPORT)->get()
            ->map(fn (BookingSlot $s) => [
                $s->weekdayLabel(), $s->start_time, $s->end_time, (int) $s->quota, $zones[$s->zone_id] ?? null,
                $regionals[$s->regional_id] ?? null, $s->assigned_user_id ? null : $s->team_role,
                $s->assigned_user_id ? $s->assignee?->name : null, (bool) $s->is_active, $s->notes,
            ])->all();
    }

    private static function slotTemplate(): TemplateExport
    {
        $days = [['hari', 'angka']];
        foreach (InstallBooking::WEEKDAYS as $k => $v) $days[] = [$v, $k];
        return new TemplateExport('Slot Jadwal Pemasangan', BookingSlotImport::HEADINGS, [
            ['Senin, Selasa, Rabu, Kamis, Jumat', '08:00', '12:00', 3, '', '', '', '', 'ya', 'Sesi pagi'],
            ['Sabtu', '09:00', '12:00', 2, '', '', '', '', 'ya', ''],
        ], [
            'Kolom wajib: hari, jam_mulai, jam_selesai, kuota.',
            'hari: Senin … Minggu atau angka 1–7 (1 = Senin). Boleh beberapa hari dipisah koma → satu slot per hari.',
            'Slot dicocokkan dengan HARI + JAM_MULAI + JAM_SELESAI + AREA/REGIONAL: sudah ada → DIPERBARUI (kuota, tim, aktif, catatan), belum ada → dibuat baru. Tidak ada data yang dihapus.',
            'jam_mulai / jam_selesai: format HH:MM (24 jam). kuota: maks booking per tanggal untuk slot ini (1–999).',
            'area: nama zona (lihat sheet Area); bila diisi, regional diabaikan. regional: nama regional. Keduanya kosong = berlaku semua area.',
            'teknisi: nama atau email user teknisi (mengalahkan tim_role). tim_role: nama role (tim) penanggung jawab default. aktif: ya/tidak (bawaan ya).',
            'Mengubah slot tidak mengubah booking yang sudah ada.',
            'Hapus baris contoh sebelum import. File hasil Export memakai kolom yang sama, bisa diedit lalu diimport ulang.',
        ], [
            'Hari'     => $days,
            'Area'     => self::namesSheet('nama', InstallBooking::ready() ? InstallBooking::zoneNames() : []),
            'Regional' => self::namesSheet('nama', InstallBooking::ready() ? InstallBooking::regionalNames() : []),
            'Teknisi'  => self::technicianSheet(),
        ]);
    }

    private static function closedRows(): array
    {
        if (!InstallBooking::ready()) return [];
        $zones = InstallBooking::zoneNames();
        return BookingClosedDate::query()->orderBy('date')->orderBy('id')->limit(self::MAX_EXPORT)->get()
            ->map(fn (BookingClosedDate $c) => [$c->date, null, $c->zone_id ? ($zones[$c->zone_id] ?? null) : null, $c->reason])
            ->all();
    }

    private static function closedTemplate(): TemplateExport
    {
        $y = (int) now()->format('Y') + 1;
        return new TemplateExport('Tanggal Tutup Pemasangan', BookingClosedDateImport::HEADINGS, [
            [sprintf('%04d-01-01', $y), '', '', 'Tahun Baru'],
            [sprintf('%04d-03-30', $y), sprintf('%04d-04-02', $y), '', 'Cuti bersama'],
        ], [
            'Kolom wajib: tanggal (YYYY-MM-DD atau DD/MM/YYYY).',
            'sampai_tanggal: isi untuk rentang (maks 62 hari) — setiap tanggal dalam rentang ditutup. Kosong = satu tanggal.',
            'area: nama zona (lihat sheet Area); kosong = semua area.',
            'Tanggal + area yang sudah ditutup → alasan DIPERBARUI. Tidak ada data yang dihapus (buka kembali tanggal dari halaman Slot & Tanggal Tutup).',
            'Booking aktif di tanggal tutup TIDAK diubah otomatis — jumlahnya ditampilkan sebagai peringatan setelah import.',
        ], [
            'Area' => self::namesSheet('nama', InstallBooking::ready() ? InstallBooking::zoneNames() : []),
        ]);
    }
}
