<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Notifikasi WhatsApp untuk TIKET PROJECT ke teknisi.
 *  - Tambah tipe template `ticket_project_tech` ke enum whatsapp_templates.type.
 *  - Seed template default (bisa diedit admin di Pengaturan → Template WhatsApp).
 *  - Seed channel `ticket_project` (Pengaturan Notifikasi) → default gateway, aktif.
 * Jalan di kedua DB via autoMigrate (schema wajib selaras; row seed idempotent).
 */
return new class extends Migration
{
    private const ENUM = "'invoice','invoice_manual','payment_reminder','payment_confirm','suspension','activation','welcome','custom','ticket_assigned','ticket_install_tech','ticket_complaint_customer','ticket_install_customer','otp_login','item_request_created','item_request_approved','item_request_rejected','installation_request_received','ticket_project_tech'";

    public function up(): void
    {
        DB::statement("ALTER TABLE whatsapp_templates MODIFY COLUMN type ENUM(" . self::ENUM . ") NOT NULL");

        $now  = now();
        $body = "🛠️ *Tiket Project Baru*\n\n"
              . "Halo {nama_teknisi}, Anda ditugaskan pada project berikut:\n\n"
              . "📋 No: {nomor_project}\n"
              . "🏷️ Jenis: {jenis_project}\n"
              . "📝 Nama: {nama_project}\n"
              . "⚡ Prioritas: {prioritas}\n"
              . "📍 Lokasi: {lokasi}\n"
              . "🗺️ Maps: {link_maps}\n"
              . "🕒 Mulai: {waktu_mulai}\n"
              . "🏁 Target: {waktu_selesai}\n\n"
              . "Deskripsi: {deskripsi}\n\n"
              . "Tim teknisi: {teknisi}\n\n"
              . "— {nama_isp}";

        if (!DB::table('whatsapp_templates')->where('type', 'ticket_project_tech')->exists()) {
            DB::table('whatsapp_templates')->insert([
                'name'       => 'Notifikasi Tiket Project ke Teknisi',
                'type'       => 'ticket_project_tech',
                'body'       => $body,
                'is_active'  => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        // Channel di Pengaturan Notifikasi (opsional — gatewayFor fallback ke default
        // bila row tak ada, tapi row ini memberi admin toggle aktif/nonaktif + pilih gateway).
        if (Schema::hasTable('notification_channels')
            && !DB::table('notification_channels')->where('notification_type', 'ticket_project')->exists()) {
            DB::table('notification_channels')->insert([
                'notification_type'   => 'ticket_project',
                'label'               => 'Tiket Project — Teknisi',
                'whatsapp_gateway_id' => null, // null = pakai gateway default
                'is_active'           => true,
                'created_at'          => $now,
                'updated_at'          => $now,
            ]);
        }
    }

    public function down(): void
    {
        DB::table('whatsapp_templates')->where('type', 'ticket_project_tech')->delete();
        if (Schema::hasTable('notification_channels')) {
            DB::table('notification_channels')->where('notification_type', 'ticket_project')->delete();
        }
        DB::statement("ALTER TABLE whatsapp_templates MODIFY COLUMN type ENUM(" . str_replace(",'ticket_project_tech'", '', self::ENUM) . ") NOT NULL");
    }
};
