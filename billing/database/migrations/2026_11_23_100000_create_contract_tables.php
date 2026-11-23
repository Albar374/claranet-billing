<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fitur KONTRAK DIGITAL — perjanjian berlangganan dengan tanda tangan elektronik pelanggan.
 *  - contract_templates : template isi kontrak (placeholder {nama_pelanggan} dst., lihat Contract::PLACEHOLDERS)
 *  - customer_contracts : kontrak per pelanggan (draft → sent → signed | void). body_snapshot = isi
 *    yang sudah dirender saat dikirim (tidak berubah walau template/data pelanggan diubah).
 *    document_hash = sha256 isi final + tanda tangan (lihat Contract::computeHash).
 * Per perusahaan (koneksi default, seperti tabel Speed Boost / Saldo). Idempotent.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('contract_templates')) {
            Schema::create('contract_templates', function (Blueprint $t) {
                $t->id();
                $t->string('name', 150);
                $t->longText('body');
                $t->boolean('is_default')->default(false);
                $t->boolean('is_active')->default(true);
                $t->timestamps();
            });
        }

        if (!Schema::hasTable('customer_contracts')) {
            Schema::create('customer_contracts', function (Blueprint $t) {
                $t->id();
                // Kontrak bertanda tangan = arsip hukum: TIDAK ikut terhapus saat pelanggan dihapus.
                // customer_name/customer_code = salinan identitas pelanggan saat kontrak dibuat.
                $t->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
                $t->string('customer_name')->nullable();
                $t->string('customer_code', 30)->nullable();
                $t->unsignedBigInteger('template_id')->nullable()->index();
                $t->string('number', 40)->unique();
                $t->string('token', 40)->unique();
                $t->enum('status', ['draft', 'sent', 'signed', 'void'])->default('draft');
                $t->longText('body_snapshot')->nullable();
                $t->string('signer_name', 150)->nullable();
                $t->string('signature_path')->nullable();
                $t->timestamp('signed_at')->nullable();
                $t->string('signed_ip', 45)->nullable();
                $t->string('signed_user_agent', 500)->nullable();
                $t->string('document_hash', 64)->nullable();
                $t->string('pdf_path')->nullable();
                $t->timestamp('sent_at')->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->string('voided_reason', 500)->nullable();
                $t->timestamps();
                $t->index(['customer_id', 'status']);
                $t->index('status');
            });
        }

        // Tabel sudah ada dari versi awal fitur → lengkapi kolom salinan identitas pelanggan.
        Schema::table('customer_contracts', function (Blueprint $t) {
            if (!Schema::hasColumn('customer_contracts', 'customer_name')) $t->string('customer_name')->nullable()->after('customer_id');
            if (!Schema::hasColumn('customer_contracts', 'customer_code')) $t->string('customer_code', 30)->nullable()->after('customer_id');
        });

        if (!DB::table('contract_templates')->exists()) {
            DB::table('contract_templates')->insert([
                'name'       => 'Perjanjian Berlangganan Internet',
                'body'       => self::defaultBody(),
                'is_default' => true,
                'is_active'  => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_contracts');
        Schema::dropIfExists('contract_templates');
    }

    private static function defaultBody(): string
    {
        return <<<'TXT'
# PERJANJIAN BERLANGGANAN LAYANAN INTERNET
Nomor: **{nomor_kontrak}**

Pada tanggal {tanggal}, yang bertanda tangan di bawah ini:

## Pasal 1 — Para Pihak
1. **{nama_isp}**, beralamat di {alamat_isp}, selanjutnya disebut **"Penyedia Layanan"**.
2. **{nama_pelanggan}**, ID Pelanggan {id_pelanggan}, NIK {nik}, nomor HP/WhatsApp {no_hp}, beralamat di {alamat}, selanjutnya disebut **"Pelanggan"**.
Para Pihak sepakat untuk mengikatkan diri dalam Perjanjian Berlangganan Layanan Internet ini dengan ketentuan sebagai berikut.

## Pasal 2 — Layanan dan Paket
1. Penyedia Layanan menyediakan layanan akses internet dengan paket **{paket}** berkecepatan hingga **{kecepatan}** di alamat Pelanggan.
2. Kecepatan yang tercantum adalah kecepatan maksimum ("up to") dan dapat dipengaruhi oleh kondisi jaringan, perangkat Pelanggan, serta lalu lintas internet.
3. Penyedia Layanan berupaya menjaga layanan tetap tersedia dan akan menangani laporan gangguan sesegera mungkin.

## Pasal 3 — Biaya dan Jatuh Tempo
1. Biaya berlangganan sebesar **{harga}** per bulan (belum termasuk pajak/biaya lain bila ada, sesuai tagihan).
2. Tagihan diterbitkan setiap bulan dan wajib dibayar paling lambat pada **{jatuh_tempo}**.
3. Pembayaran dilakukan melalui kanal pembayaran resmi yang disediakan Penyedia Layanan.

## Pasal 4 — Masa Berlangganan
1. Layanan mulai berlaku sejak tanggal **{tanggal_mulai}**.
2. Perjanjian berlaku terus-menerus dari bulan ke bulan sampai diakhiri oleh salah satu pihak sesuai Pasal 8.

## Pasal 5 — Isolir dan Denda Keterlambatan
1. Apabila tagihan belum dibayar setelah jatuh tempo, Penyedia Layanan berhak membatasi atau menghentikan sementara (isolir) layanan tanpa pemberitahuan tambahan.
2. Layanan akan diaktifkan kembali setelah seluruh tagihan yang tertunggak dilunasi.
3. Penyedia Layanan dapat mengenakan biaya keterlambatan/denda sesuai ketentuan yang berlaku dan diinformasikan kepada Pelanggan.

## Pasal 6 — Perangkat Milik Penyedia Layanan
1. Perangkat yang dipasang (antara lain modem/ONT, kabel, dan aksesorinya) adalah milik Penyedia Layanan yang dipinjamkan selama masa berlangganan, kecuali dinyatakan lain secara tertulis.
2. Pelanggan wajib menjaga perangkat dengan baik dan tidak memindahkan, membongkar, atau mengubah konfigurasinya tanpa persetujuan Penyedia Layanan.
3. Kerusakan atau kehilangan perangkat akibat kelalaian Pelanggan menjadi tanggung jawab Pelanggan.
4. Saat berhenti berlangganan, perangkat wajib dikembalikan dalam kondisi baik.

## Pasal 7 — Kewajiban Pelanggan
1. Membayar tagihan tepat waktu.
2. Tidak menggunakan layanan untuk kegiatan yang melanggar hukum, termasuk menyebarkan konten ilegal, peretasan, atau spam.
3. Tidak menjual kembali atau membagikan layanan kepada pihak lain tanpa izin tertulis Penyedia Layanan.
4. Memberikan data diri yang benar dan memberi tahu Penyedia Layanan bila terjadi perubahan data.
5. Memberikan akses kepada petugas Penyedia Layanan untuk pemasangan, pemeliharaan, dan perbaikan.

## Pasal 8 — Pemutusan Layanan
1. Pelanggan dapat berhenti berlangganan dengan mengajukan permohonan kepada Penyedia Layanan paling lambat 7 (tujuh) hari sebelumnya serta melunasi seluruh tagihan.
2. Penyedia Layanan dapat memutus layanan apabila Pelanggan melanggar ketentuan perjanjian ini atau menunggak pembayaran dalam jangka waktu yang ditetapkan.
3. Pemutusan tidak menghapus kewajiban Pelanggan atas tagihan dan pengembalian perangkat.

## Pasal 9 — Penyelesaian Sengketa
1. Setiap perselisihan akan diselesaikan terlebih dahulu secara musyawarah untuk mufakat.
2. Apabila musyawarah tidak mencapai kesepakatan, Para Pihak sepakat menyelesaikannya melalui jalur hukum yang berlaku di Republik Indonesia.

## Pasal 10 — Penutup
Perjanjian ini ditandatangani secara elektronik oleh Pelanggan dan memiliki kekuatan hukum yang sama dengan perjanjian tertulis sesuai UU No. 11 Tahun 2008 tentang Informasi dan Transaksi Elektronik beserta perubahannya.
TXT;
    }
};
