<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Extend enum to include ticket_assigned
        DB::statement("ALTER TABLE whatsapp_templates MODIFY COLUMN type ENUM('invoice','payment_reminder','payment_confirm','suspension','activation','welcome','custom','ticket_assigned') NOT NULL");

        $body ="*[TIKET GANGGUAN BARU]* \xF0\x9F\x94\xA7\n"
            . "\u{2501}\u{2501}\u{2501}\u{2501}\u{2501}\u{2501}\u{2501}\u{2501}\u{2501}\u{2501}\u{2501}\u{2501}\u{2501}\u{2501}\u{2501}\u{2501}\u{2501}\u{2501}\u{2501}\u{2501}\n"
            . "Halo *{nama_teknisi}*, Anda mendapat penugasan tiket gangguan baru.\n\n"
            . "*No. Tiket:* {nomor_tiket}\n"
            . "*Judul:* {judul_gangguan}\n"
            . "*Jenis Gangguan:* {jenis_gangguan}\n"
            . "*Prioritas:* {prioritas}\n"
            . "*Deskripsi:* {deskripsi}\n"
            . "*Dilaporkan:* {waktu_lapor}\n\n"
            . "*\u{2014} Data Pelanggan \u{2014}*\n"
            . "*Nama:* {nama_pelanggan}\n"
            . "*ID Pelanggan:* {id_pelanggan}\n"
            . "*No. HP:* {no_hp_pelanggan}\n"
            . "*Alamat Pasang:* {alamat_pasang}\n"
            . "*Zona:* {zona}\n"
            . "*Paket:* {paket}\n\n"
            . "*\u{2014} Data Teknis \u{2014}*\n"
            . "*PPPoE:* {pppoe_username}\n"
            . "*IP Address:* {ip_address}\n"
            . "*MAC Address:* {mac_address}\n\n"
            . "*\u{2014} Data Lapangan \u{2014}*\n"
            . "*OLT:* {olt_device} Port {olt_port}\n"
            . "*OLT SN:* {olt_sn}\n"
            . "*ODP:* {odp}\n"
            . "*Koordinat:* {link_maps}\n\n"
            . "\u{2014} {nama_isp}";

        DB::table('whatsapp_templates')->updateOrInsert(
            ['type' => 'ticket_assigned'],
            [
                'name'       => 'Notifikasi Tiket ke Teknisi',
                'type'       => 'ticket_assigned',
                'body'       => $body,
                'is_active'  => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );
    }

    public function down(): void
    {
        DB::table('whatsapp_templates')->where('type', 'ticket_assigned')->delete();
        DB::statement("ALTER TABLE whatsapp_templates MODIFY COLUMN type ENUM('invoice','payment_reminder','payment_confirm','suspension','activation','welcome','custom') NOT NULL");
    }
};
