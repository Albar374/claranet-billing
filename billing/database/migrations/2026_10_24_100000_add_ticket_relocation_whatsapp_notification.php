<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Notifikasi WhatsApp untuk TIKET RELOKASI — pola sama dengan tiket gangguan/pemasangan:
 *  - Channel `ticket_relocation` (teknisi) + `ticket_relocation_customer` (pelanggan)
 *    di Pengaturan Notifikasi (gateway null = default, aktif).
 *  - Tipe template `ticket_relocation_tech` + `ticket_relocation_customer` (enum
 *    whatsapp_templates.type) dengan template default yang bisa diedit admin.
 * WAJIB jalan di kedua DB (enum schema harus selaras); seed idempotent.
 */
return new class extends Migration
{
    private const ENUM = "'invoice','invoice_manual','payment_reminder','payment_confirm','suspension','activation',"
        . "'welcome','custom','ticket_assigned','ticket_install_tech',"
        . "'ticket_complaint_customer','ticket_install_customer','otp_login',"
        . "'item_request_created','item_request_approved','item_request_rejected',"
        . "'installation_request_received','ticket_project_tech','isolir_broadcast'";

    public function up(): void
    {
        DB::statement("ALTER TABLE whatsapp_templates MODIFY COLUMN `type` ENUM(" . self::ENUM
            . ",'ticket_relocation_tech','ticket_relocation_customer') NOT NULL");

        $now = now();
        $templates = [
            'ticket_relocation_tech' => [
                'name' => 'Notifikasi Tiket Relokasi ke Teknisi',
                'body' => "🚚 *Tiket Relokasi*\n\n"
                        . "Halo {nama_teknisi}, Anda ditugaskan memindahkan layanan pelanggan berikut:\n\n"
                        . "📋 No: {nomor_tiket}\n"
                        . "👤 Pelanggan: {nama_pelanggan} ({id_pelanggan})\n"
                        . "📞 HP: {no_hp_pelanggan}\n"
                        . "📦 Paket: {paket}\n\n"
                        . "📍 Lokasi lama: {alamat_lama}\n"
                        . "🗺️ Maps lama: {link_maps_lama}\n\n"
                        . "🏠 Lokasi baru: {alamat_baru}\n"
                        . "🗺️ Maps baru: {link_maps}\n\n"
                        . "🔧 Perubahan: {perubahan}\n"
                        . "Catatan: {catatan}\n\n"
                        . "Tim teknisi: {teknisi}\n\n"
                        . "— {nama_isp}",
            ],
            'ticket_relocation_customer' => [
                'name' => 'Notifikasi Tiket Relokasi ke Pelanggan',
                'body' => "Halo *{nama_pelanggan}*,\n\n"
                        . "Permintaan pindah lokasi layanan internet Anda sudah kami terima.\n\n"
                        . "📋 No. Tiket: {nomor_tiket}\n"
                        . "🆔 ID Pelanggan: {id_pelanggan}\n"
                        . "🏠 Alamat baru: {alamat_baru}\n"
                        . "👷 Teknisi: {teknisi}\n\n"
                        . "Teknisi kami akan menghubungi Anda sebelum datang ke lokasi.\n\n"
                        . "Terima kasih 🙏\n*{nama_isp}*",
            ],
        ];
        foreach ($templates as $type => $tpl) {
            if (!DB::table('whatsapp_templates')->where('type', $type)->exists()) {
                DB::table('whatsapp_templates')->insert($tpl + [
                    'type' => $type, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }

        if (Schema::hasTable('notification_channels')) {
            $channels = [
                'ticket_relocation'          => 'Tiket Relokasi (Teknisi)',
                'ticket_relocation_customer' => 'Tiket Relokasi (Pelanggan)',
            ];
            foreach ($channels as $type => $label) {
                if (!DB::table('notification_channels')->where('notification_type', $type)->exists()) {
                    DB::table('notification_channels')->insert([
                        'notification_type'   => $type,
                        'label'               => $label,
                        'whatsapp_gateway_id' => null, // null = pakai gateway default
                        'is_active'           => true,
                        'created_at'          => $now,
                        'updated_at'          => $now,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        DB::table('whatsapp_templates')->whereIn('type', ['ticket_relocation_tech', 'ticket_relocation_customer'])->delete();
        if (Schema::hasTable('notification_channels')) {
            DB::table('notification_channels')->whereIn('notification_type', ['ticket_relocation', 'ticket_relocation_customer'])->delete();
        }
        DB::statement("ALTER TABLE whatsapp_templates MODIFY COLUMN `type` ENUM(" . self::ENUM . ") NOT NULL");
    }
};
