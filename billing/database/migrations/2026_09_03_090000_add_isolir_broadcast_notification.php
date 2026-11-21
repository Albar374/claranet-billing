<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Fitur Broadcast Isolir: kirim pesan WA (template Qiscus) ke pelanggan yang
 * sedang isolir. Menambah notification_type 'isolir_broadcast' + template default.
 */
return new class extends Migration {
    private string $enumAll = "'invoice','invoice_manual','payment_reminder','payment_confirm','suspension','activation',"
        . "'welcome','custom','ticket_assigned','ticket_install_tech',"
        . "'ticket_complaint_customer','ticket_install_customer','otp_login',"
        . "'item_request_created','item_request_approved','item_request_rejected',"
        . "'installation_request_received','ticket_project_tech'";

    public function up(): void
    {
        DB::statement("ALTER TABLE whatsapp_templates MODIFY COLUMN `type` ENUM({$this->enumAll},'isolir_broadcast') NOT NULL");

        DB::table('notification_channels')->insertOrIgnore([
            'notification_type'   => 'isolir_broadcast',
            'label'               => 'Broadcast Pelanggan Isolir',
            'whatsapp_gateway_id' => null,
            'is_active'           => true,
            'created_at'          => now(),
            'updated_at'          => now(),
        ]);

        DB::table('whatsapp_templates')->insertOrIgnore([
            'name'      => 'Broadcast Isolir',
            'type'      => 'isolir_broadcast',
            'body'      => "Halo *{nama_pelanggan}*,\n\n"
                         . "Layanan internet Anda saat ini *terisolir* karena tagihan yang belum terselesaikan.\n\n"
                         . "🆔 ID Pelanggan: {id_pelanggan}\n"
                         . "📦 Paket: {paket}\n"
                         . "💰 Total Tunggakan: Rp {total_tunggakan}\n\n"
                         . "Mohon segera lakukan pembayaran agar layanan dapat kami aktifkan kembali.\n"
                         . "Bayar di sini: {link_bayar}\n\n"
                         . "Terima kasih 🙏\n*{nama_isp}*",
            'is_active' => true,
            'created_at'=> now(),
            'updated_at'=> now(),
        ]);
    }

    public function down(): void
    {
        DB::table('whatsapp_templates')->where('type', 'isolir_broadcast')->delete();
        DB::table('notification_channels')->where('notification_type', 'isolir_broadcast')->delete();
        DB::statement("ALTER TABLE whatsapp_templates MODIFY COLUMN `type` ENUM({$this->enumAll}) NOT NULL");
    }
};
