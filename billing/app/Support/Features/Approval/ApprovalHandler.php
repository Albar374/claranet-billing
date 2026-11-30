<?php

namespace App\Support\Features\Approval;

/**
 * PERSETUJUAN BERJENJANG — handler satu jenis aksi (didaftarkan di ActionRegistry::all()).
 *
 * Handler memutar ulang aksi asli saat permintaan disetujui, memakai payload yang disimpan
 * Approval::request(). execute() dijalankan di dalam transaksi DB pada koneksi perusahaan permintaan
 * (koneksi default sudah diarahkan ke sana oleh Approval::approve()).
 */
interface ApprovalHandler
{
    /** Nama aksi untuk tampilan, mis. "Batalkan pembayaran". */
    public function label(): string;

    /** Baris rincian untuk halaman detail: [label => nilai, ...]. */
    public function describe(ApprovalRequest $r): array;

    /**
     * Jalankan aksi sebenarnya. Return pesan untuk manusia.
     * Lempar ApprovalException (pesan terbaca) bila aksi sudah tidak bisa diterapkan (mis. invoice sudah lunas).
     */
    public function execute(ApprovalRequest $r): string;
}
