<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            // null / 'admin' = portal admin, 'reseller'/'teknisi'/'gudang' = portal masing-masing
            $table->string('portal', 20)->nullable()->after('guard_name');
        });

        // Seed portal default untuk role bawaan berdasarkan nama
        DB::table('roles')->where('guard_name', 'web')->get()->each(function ($role) {
            $portal = match (strtolower($role->name)) {
                'reseller' => 'reseller',
                'teknisi'  => 'teknisi',
                'gudang'   => 'gudang',
                default    => null,
            };
            if ($portal !== null) {
                DB::table('roles')->where('id', $role->id)->update(['portal' => $portal]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            $table->dropColumn('portal');
        });
    }
};
