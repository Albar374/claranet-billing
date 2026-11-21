<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sembuhkan data: role dashboard admin (Administrator/Helpdesk/Admin Keuangan)
 * WAJIB portal=NULL (Portal Admin). Bila kolom `portal`-nya pernah salah di-set
 * ke portal non-admin (mis. 'reseller'), pemilik role tersebut ikut dilempar ke
 * portal reseller saat login (isPortalOnly jadi true). Reset di sini.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('roles') || ! Schema::hasColumn('roles', 'portal')) {
            return;
        }

        DB::table('roles')
            ->whereIn('name', \App\Models\User::ADMIN_ROLES)
            ->whereNotNull('portal')
            ->update(['portal' => null]);
    }

    public function down(): void
    {
        // Tidak ada rollback — pengembalian data korup tidak diinginkan.
    }
};
