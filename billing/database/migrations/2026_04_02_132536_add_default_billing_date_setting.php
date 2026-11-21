<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::table('settings')->insertOrIgnore([
            'key'        => 'default_billing_date',
            'value'      => '1',
            'type'       => 'number',
            'group'      => 'general',
            'label'      => 'Tanggal Tagihan Default (1-28)',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('settings')->where('key', 'default_billing_date')->delete();
    }
};
