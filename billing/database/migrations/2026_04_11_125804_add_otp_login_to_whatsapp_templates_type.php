<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::statement("ALTER TABLE whatsapp_templates MODIFY COLUMN `type` ENUM(
            'invoice','payment_reminder','payment_confirm','suspension','activation',
            'welcome','custom','ticket_assigned','ticket_install_tech',
            'ticket_complaint_customer','ticket_install_customer','otp_login'
        ) NOT NULL");
    }

    public function down(): void
    {
        DB::statement("ALTER TABLE whatsapp_templates MODIFY COLUMN `type` ENUM(
            'invoice','payment_reminder','payment_confirm','suspension','activation',
            'welcome','custom','ticket_assigned','ticket_install_tech',
            'ticket_complaint_customer','ticket_install_customer'
        ) NOT NULL");
    }
};
