<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        // Tambah enum baru 'installation_request_received' (notif WA ke calon pelanggan
        // setelah submit form public sales).
        DB::statement("ALTER TABLE whatsapp_templates MODIFY COLUMN `type` ENUM(
            'invoice','invoice_manual','payment_reminder','payment_confirm','suspension','activation',
            'welcome','custom','ticket_assigned','ticket_install_tech',
            'ticket_complaint_customer','ticket_install_customer','otp_login',
            'item_request_created','item_request_approved','item_request_rejected',
            'installation_request_received'
        ) NOT NULL");

        // Tambah notification_channel + template default
        DB::table('notification_channels')->insertOrIgnore([
            'notification_type'   => 'installation_request_received',
            'label'               => 'Konfirmasi Request Pemasangan (Form Sales)',
            'whatsapp_gateway_id' => null,
            'is_active'           => true,
            'created_at'          => now(),
            'updated_at'          => now(),
        ]);

        DB::table('whatsapp_templates')->insertOrIgnore([
            'name'      => 'Konfirmasi Request Pemasangan',
            'type'      => 'installation_request_received',
            'body'      => "Halo *{nama_pelanggan}*,\n\n"
                         . "✅ Request pemasangan Anda telah kami terima.\n\n"
                         . "📋 *Detail Request:*\n"
                         . "Nama: {nama_pelanggan}\n"
                         . "WhatsApp: {no_hp}\n"
                         . "Alamat: {alamat}\n"
                         . "Paket: {paket}\n\n"
                         . "Tim kami ({nama_sales}) akan segera menghubungi Anda untuk konfirmasi dan jadwal pemasangan.\n\n"
                         . "Terima kasih atas kepercayaan Anda 🙏\n"
                         . "*{nama_isp}*",
            'is_active' => true,
            'created_at'=> now(),
            'updated_at'=> now(),
        ]);
    }

    public function down(): void
    {
        DB::table('whatsapp_templates')->where('type', 'installation_request_received')->delete();
        DB::table('notification_channels')->where('notification_type', 'installation_request_received')->delete();

        DB::statement("ALTER TABLE whatsapp_templates MODIFY COLUMN `type` ENUM(
            'invoice','invoice_manual','payment_reminder','payment_confirm','suspension','activation',
            'welcome','custom','ticket_assigned','ticket_install_tech',
            'ticket_complaint_customer','ticket_install_customer','otp_login',
            'item_request_created','item_request_approved','item_request_rejected'
        ) NOT NULL");
    }
};
