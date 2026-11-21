<?php

use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE whatsapp_templates MODIFY COLUMN `type` ENUM(
            'invoice','invoice_manual','payment_reminder','payment_confirm','suspension','activation',
            'welcome','custom','ticket_assigned','ticket_install_tech',
            'ticket_complaint_customer','ticket_install_customer','otp_login',
            'item_request_created','item_request_approved','item_request_rejected'
        ) NOT NULL");

        // Tambah notification_channel untuk invoice_manual jika belum ada
        DB::table('notification_channels')->insertOrIgnore([
            'notification_type' => 'invoice_manual',
            'label'             => 'Invoice Manual',
            'whatsapp_gateway_id' => null,
            'is_active'         => true,
            'created_at'        => now(),
            'updated_at'        => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('notification_channels')->where('notification_type', 'invoice_manual')->delete();

        DB::statement("ALTER TABLE whatsapp_templates MODIFY COLUMN `type` ENUM(
            'invoice','payment_reminder','payment_confirm','suspension','activation',
            'welcome','custom','ticket_assigned','ticket_install_tech',
            'ticket_complaint_customer','ticket_install_customer','otp_login',
            'item_request_created','item_request_approved','item_request_rejected'
        ) NOT NULL");
    }
};
