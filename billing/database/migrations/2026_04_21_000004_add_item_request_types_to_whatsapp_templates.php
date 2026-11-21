<?php

use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE whatsapp_templates MODIFY COLUMN `type` ENUM(
            'invoice','payment_reminder','payment_confirm','suspension','activation',
            'welcome','custom','ticket_assigned','ticket_install_tech',
            'ticket_complaint_customer','ticket_install_customer','otp_login',
            'item_request_created','item_request_approved','item_request_rejected'
        ) NOT NULL");
    }

    public function down(): void
    {
        DB::statement("ALTER TABLE whatsapp_templates MODIFY COLUMN `type` ENUM(
            'invoice','payment_reminder','payment_confirm','suspension','activation',
            'welcome','custom','ticket_assigned','ticket_install_tech',
            'ticket_complaint_customer','ticket_install_customer','otp_login'
        ) NOT NULL");
    }
};
