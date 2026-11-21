<?php

namespace Database\Seeders;

use App\Models\WhatsappTemplate;
use Illuminate\Database\Seeder;

class ItemRequestTemplateSeeder extends Seeder
{
    public function run(): void
    {
        $templates = [
            [
                'type'         => 'item_request_created',
                'name'         => 'Permintaan Barang ke Gudang',
                'message_type' => 'text',
                'body'         => "*[PERMINTAAN BARANG BARU]* 📦\n━━━━━━━━━━━━━━━━━━━━\nHalo *{nama_gudang}*, ada permintaan barang baru.\n\n*No. Request:* {nomor_request}\n*Dari Teknisi:* {nama_teknisi}\n*Catatan:* {catatan}\n\n*Daftar Barang:*\n{daftar_barang}\n\nMohon segera diperiksa.\n— {nama_isp}",
                'is_active'    => true,
            ],
            [
                'type'         => 'item_request_approved',
                'name'         => 'Permintaan Barang Disetujui',
                'message_type' => 'text',
                'body'         => "*[PERMINTAAN DISETUJUI]* ✅\n━━━━━━━━━━━━━━━━━━━━\nHalo *{nama_teknisi}*, permintaan barang Anda telah disetujui.\n\n*No. Request:* {nomor_request}\n*Disetujui oleh:* {nama_gudang}\n\n*Barang Diserahkan:*\n{daftar_barang}\n\nSilakan cek stok Anda di portal.\n— {nama_isp}",
                'is_active'    => true,
            ],
            [
                'type'         => 'item_request_rejected',
                'name'         => 'Permintaan Barang Ditolak',
                'message_type' => 'text',
                'body'         => "*[PERMINTAAN DITOLAK]* ❌\n━━━━━━━━━━━━━━━━━━━━\nHalo *{nama_teknisi}*, permintaan barang Anda ditolak.\n\n*No. Request:* {nomor_request}\n*Ditolak oleh:* {nama_gudang}\n*Alasan:* {alasan}\n\nHubungi admin gudang untuk info lebih lanjut.\n— {nama_isp}",
                'is_active'    => true,
            ],
        ];

        foreach ($templates as $tpl) {
            $exists = WhatsappTemplate::where('type', $tpl['type'])->where('is_active', true)->exists();
            if (!$exists) {
                WhatsappTemplate::create($tpl);
                $this->command->info("  Template '{$tpl['name']}' ditambahkan.");
            } else {
                $this->command->line("  Template '{$tpl['type']}' sudah ada, dilewati.");
            }
        }
    }
}
