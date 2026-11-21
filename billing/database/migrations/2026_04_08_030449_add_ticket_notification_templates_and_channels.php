<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Extend enum: tambah 3 tipe baru
        DB::statement("ALTER TABLE whatsapp_templates MODIFY COLUMN type ENUM(
            'invoice','payment_reminder','payment_confirm','suspension','activation','welcome','custom',
            'ticket_assigned','ticket_install_tech','ticket_complaint_customer','ticket_install_customer'
        ) NOT NULL");

        $now = now()->toDateTimeString();

        // Template: teknisi tiket pemasangan
        $bodyInstallTech =
            "*[TIKET PEMASANGAN BARU]* \xF0\x9F\x9B\xA0\n"
            . "━━━━━━━━━━━━━━━━━━━━\n"
            . "Halo *{nama_teknisi}*, Anda mendapat penugasan pemasangan baru.\n\n"
            . "*No. Tiket:* {nomor_tiket}\n"
            . "*Judul:* {judul_tiket}\n"
            . "*Prioritas:* {prioritas}\n"
            . "*Deskripsi:* {deskripsi}\n"
            . "*Dibuat:* {waktu_lapor}\n\n"
            . "*— Data Pelanggan —*\n"
            . "*Nama:* {nama_pelanggan}\n"
            . "*ID Pelanggan:* {id_pelanggan}\n"
            . "*No. HP:* {no_hp_pelanggan}\n"
            . "*Alamat Pasang:* {alamat_pasang}\n"
            . "*Zona:* {zona}\n"
            . "*Paket:* {paket}\n\n"
            . "*— Data Teknis —*\n"
            . "*PPPoE:* {pppoe_username}\n"
            . "*IP Address:* {ip_address}\n\n"
            . "*— Lokasi —*\n"
            . "*Koordinat:* {link_maps}\n\n"
            . "— {nama_isp}";

        // Template: pelanggan tiket gangguan
        $bodyComplaintCustomer =
            "*[LAPORAN GANGGUAN DITERIMA]* \xF0\x9F\x94\xA7\n"
            . "━━━━━━━━━━━━━━━━━━━━\n"
            . "Halo *{nama_pelanggan}*,\n"
            . "Laporan gangguan Anda telah kami terima dan sedang diproses.\n\n"
            . "*No. Tiket:* {nomor_tiket}\n"
            . "*Judul:* {judul_gangguan}\n"
            . "*Jenis Gangguan:* {jenis_gangguan}\n"
            . "*Prioritas:* {prioritas}\n"
            . "*Waktu Lapor:* {waktu_lapor}\n\n"
            . "Teknisi kami akan segera menangani keluhan Anda.\n"
            . "Terima kasih telah menghubungi kami.\n\n"
            . "— {nama_isp}";

        // Template: pelanggan tiket pemasangan
        $bodyInstallCustomer =
            "*[JADWAL PEMASANGAN]* \xF0\x9F\x93\xA1\n"
            . "━━━━━━━━━━━━━━━━━━━━\n"
            . "Halo *{nama_pelanggan}*,\n"
            . "Permohonan pemasangan Anda telah kami terima dan segera dijadwalkan.\n\n"
            . "*No. Tiket:* {nomor_tiket}\n"
            . "*Judul:* {judul_tiket}\n"
            . "*Prioritas:* {prioritas}\n"
            . "*Paket:* {paket}\n"
            . "*Alamat Pasang:* {alamat_pasang}\n"
            . "*Dibuat:* {waktu_lapor}\n\n"
            . "Teknisi kami akan menghubungi Anda sebelum datang.\n"
            . "Terima kasih telah memilih kami.\n\n"
            . "— {nama_isp}";

        DB::table('whatsapp_templates')->insert([
            [
                'name'       => 'Notifikasi Tiket Pemasangan ke Teknisi',
                'type'       => 'ticket_install_tech',
                'body'       => $bodyInstallTech,
                'is_active'  => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name'       => 'Konfirmasi Tiket Gangguan ke Pelanggan',
                'type'       => 'ticket_complaint_customer',
                'body'       => $bodyComplaintCustomer,
                'is_active'  => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'name'       => 'Konfirmasi Pemasangan ke Pelanggan',
                'type'       => 'ticket_install_customer',
                'body'       => $bodyInstallCustomer,
                'is_active'  => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);

        // Perbarui label channel yang sudah ada (teknisi)
        DB::table('notification_channels')
            ->where('notification_type', 'ticket_install')
            ->update(['label' => 'Tiket Pemasangan (Teknisi)', 'updated_at' => $now]);

        DB::table('notification_channels')
            ->where('notification_type', 'ticket_complaint')
            ->update(['label' => 'Tiket Gangguan (Teknisi)', 'updated_at' => $now]);

        // Ambil gateway default untuk channel baru
        $defaultGwId = DB::table('whatsapp_gateways')
            ->where('is_default', true)
            ->where('is_active', true)
            ->where('provider', '!=', 'qiscus')
            ->orderBy('id')
            ->value('id');

        // Tambah 2 channel baru untuk pelanggan
        DB::table('notification_channels')->insert([
            [
                'notification_type'  => 'ticket_complaint_customer',
                'label'              => 'Tiket Gangguan (Pelanggan)',
                'whatsapp_gateway_id'=> $defaultGwId,
                'is_active'          => true,
                'created_at'         => $now,
                'updated_at'         => $now,
            ],
            [
                'notification_type'  => 'ticket_install_customer',
                'label'              => 'Tiket Pemasangan (Pelanggan)',
                'whatsapp_gateway_id'=> $defaultGwId,
                'is_active'          => true,
                'created_at'         => $now,
                'updated_at'         => $now,
            ],
        ]);
    }

    public function down(): void
    {
        DB::table('whatsapp_templates')
            ->whereIn('type', ['ticket_install_tech', 'ticket_complaint_customer', 'ticket_install_customer'])
            ->delete();

        DB::table('notification_channels')
            ->whereIn('notification_type', ['ticket_complaint_customer', 'ticket_install_customer'])
            ->delete();

        DB::table('notification_channels')
            ->where('notification_type', 'ticket_install')
            ->update(['label' => 'Tiket Pemasangan']);

        DB::table('notification_channels')
            ->where('notification_type', 'ticket_complaint')
            ->update(['label' => 'Tiket Gangguan / Komplain']);

        DB::statement("ALTER TABLE whatsapp_templates MODIFY COLUMN type ENUM(
            'invoice','payment_reminder','payment_confirm','suspension','activation','welcome','custom','ticket_assigned'
        ) NOT NULL");
    }
};
