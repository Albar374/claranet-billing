<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::table('settings')->insertOrIgnore([
            'key'        => 'new_customer_due_hours',
            'value'      => '3',
            'type'       => 'number',
            'group'      => 'general',
            'label'      => 'Jatuh Tempo Invoice Pelanggan Baru (Jam)',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('settings')->where('key', 'new_customer_due_hours')->delete();
    }
};
