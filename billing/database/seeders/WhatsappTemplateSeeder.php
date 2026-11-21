<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\WhatsappTemplate;

class WhatsappTemplateSeeder extends Seeder
{
    public function run(): void
    {
        $templates = [
            [
                'type'         => 'invoice',
                'name'         => 'Tagihan Invoice',
                'message_type' => 'text',
                'body'         => "Halo *{nama_pelanggan}*,\n\n📋 Tagihan internet Anda telah diterbitkan.\n\nNo. Invoice: *{nomor_invoice}*\nPeriode: {periode}\nTotal: *Rp {total}*\nJatuh Tempo: {jatuh_tempo}\n\nLink Invoice: {link_invoice}\nLink Bayar: {link_bayar}\n\nTerima kasih 🙏\n*{nama_isp}*",
                'is_active'    => true,
            ],
            [
                'type'         => 'payment_reminder',
                'name'         => 'Pengingat Pembayaran',
                'message_type' => 'text',
                'body'         => "Halo *{nama_pelanggan}*,\n\n⚠️ Tagihan Anda jatuh tempo *{sisa_hari} hari* lagi.\n\nInvoice: {nomor_invoice}\nTotal: Rp {total}\nJatuh Tempo: {jatuh_tempo}\n\nLink Bayar: {link_bayar}\n\nTerima kasih 🙏\n*{nama_isp}*",
                'is_active'    => true,
            ],
            [
                'type'         => 'payment_confirm',
                'name'         => 'Konfirmasi Pembayaran',
                'message_type' => 'text',
                'body'         => "✅ Pembayaran Anda berhasil!\n\nHalo *{nama_pelanggan}*,\nPembayaran invoice telah kami terima.\n\nNo. Invoice: {nomor_invoice}\nJumlah: Rp {total}\nMetode: {metode_bayar}\nTanggal: {tanggal_bayar}\n\nLihat kwitansi: {link_invoice}\n\nTerima kasih 🙏\n*{nama_isp}*",
                'is_active'    => true,
            ],
            [
                'type'         => 'suspension',
                'name'         => 'Penangguhan Layanan',
                'message_type' => 'text',
                'body'         => "Halo *{nama_pelanggan}*,\n\n🔴 Layanan internet Anda ditangguhkan karena tagihan belum dibayar.\n\nInvoice: {nomor_invoice}\nTotal: Rp {total}\n\nSegera bayar untuk aktivasi kembali.\n\nTerima kasih 🙏\n*{nama_isp}*",
                'is_active'    => true,
            ],
            [
                'type'         => 'activation',
                'name'         => 'Aktivasi Layanan',
                'message_type' => 'text',
                'body'         => "Halo *{nama_pelanggan}*,\n\n🟢 Layanan internet Anda telah diaktifkan!\n\nPaket: {paket}\nUsername PPPoE: {pppoe_username}\n\nSelamat menikmati! 🙏\n*{nama_isp}*",
                'is_active'    => true,
            ],
            [
                'type'         => 'ticket_assigned',
                'name'         => 'Tiket Gangguan ke Teknisi',
                'message_type' => 'text',
                'body'         => "*[TIKET GANGGUAN BARU]*\n━━━━━━━━━━━━━━━━━━━━\nHalo *{nama_teknisi}*, Anda mendapat penugasan tiket gangguan baru.\n\n*No. Tiket:* {nomor_tiket}\n*Judul:* {judul_gangguan}\n*Jenis:* {jenis_gangguan}\n*Prioritas:* {prioritas}\n*Deskripsi:* {deskripsi}\n\n*— Data Pelanggan —*\n*Nama:* {nama_pelanggan}\n*ID:* {id_pelanggan}\n*No. HP:* {no_hp_pelanggan}\n*Alamat:* {alamat_pasang}\n\n*— Data Teknis —*\n*PPPoE:* {pppoe_username}\n*OLT:* {olt_device} Port {olt_port}\n*Koordinat:* {link_maps}\n\n— {nama_isp}",
                'is_active'    => true,
            ],
            [
                'type'         => 'ticket_install_tech',
                'name'         => 'Tiket Pemasangan ke Teknisi',
                'message_type' => 'text',
                'body'         => "*[TIKET PEMASANGAN BARU]* 🛠\n━━━━━━━━━━━━━━━━━━━━\nHalo *{nama_teknisi}*, Anda mendapat penugasan pemasangan baru.\n\n*No. Tiket:* {nomor_tiket}\n*Judul:* {judul_tiket}\n*Prioritas:* {prioritas}\n*Deskripsi:* {deskripsi}\n\n*— Data Pelanggan —*\n*Nama:* {nama_pelanggan}\n*No. HP:* {no_hp_pelanggan}\n*Alamat Pasang:* {alamat_pasang}\n*Paket:* {paket}\n\n*Koordinat:* {link_maps}\n\n— {nama_isp}",
                'is_active'    => true,
            ],
            [
                'type'         => 'ticket_complaint_customer',
                'name'         => 'Konfirmasi Tiket Gangguan ke Pelanggan',
                'message_type' => 'text',
                'body'         => "*[LAPORAN GANGGUAN DITERIMA]*\n\nYang terhormat *{nama_pelanggan}*,\n\nLaporan gangguan Anda telah kami terima dan sedang diproses.\n\n*No. Tiket:* {nomor_tiket}\n*Judul:* {judul_gangguan}\n*Jenis:* {jenis_gangguan}\n*Prioritas:* {prioritas}\n\nTeknisi kami akan segera menangani.\nTerima kasih.\n\n— {nama_isp}",
                'is_active'    => true,
            ],
            [
                'type'         => 'ticket_install_customer',
                'name'         => 'Konfirmasi Pemasangan ke Pelanggan',
                'message_type' => 'text',
                'body'         => "*[JADWAL PEMASANGAN]*\n━━━━━━━━━━━━━━━━━━━━\nYang Terhormat *{nama_pelanggan}*,\n\nPermohonan pemasangan Anda telah kami terima.\n\n*No. Tiket:* {nomor_tiket}\n*Paket:* {paket}\n*Alamat Pasang:* {alamat_pasang}\n\nTeknisi kami akan menghubungi Anda sebelum datang.\nTerima kasih telah memilih kami.\n\n— {nama_isp}",
                'is_active'    => true,
            ],
            [
                'type'         => 'otp_login',
                'name'         => 'OTP Login Portal Pelanggan',
                'message_type' => 'text',
                'body'         => "🔐 *Kode OTP Login Portal Pelanggan*\n\nHalo *{nama_pelanggan}*,\n\nKode OTP Anda:\n\n*{kode_otp}*\n\n⏱ Berlaku selama *5 menit*.\n🚫 Jangan bagikan kode ini kepada siapapun.\n\n— {nama_isp}",
                'is_active'    => true,
            ],
        ];

        foreach ($templates as $tpl) {
            // Hanya insert jika belum ada template aktif dengan type yang sama
            $exists = WhatsappTemplate::where('type', $tpl['type'])->where('is_active', true)->exists();
            if (!$exists) {
                WhatsappTemplate::create($tpl);
                $this->command->info("  Template '{$tpl['name']}' (type: {$tpl['type']}) ditambahkan.");
            } else {
                $this->command->line("  Template type '{$tpl['type']}' sudah ada, dilewati.");
            }
        }
    }
}
