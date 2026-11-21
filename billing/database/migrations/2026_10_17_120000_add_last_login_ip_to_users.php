<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * IP login terakhir user (ditampilkan di Manajemen User). Backfill dari log login
 * terakhir di system_logs (DB yang sama) agar user lama langsung punya data.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('users')) return;

        if (!Schema::hasColumn('users', 'last_login_ip')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('last_login_ip', 45)->nullable()->after('last_login');
            });
        }

        if (!Schema::hasTable('system_logs') || !Schema::hasColumn('system_logs', 'ip_address')) return;

        $latest = DB::table('system_logs')
            ->where('type', 'login')
            ->whereNotNull('user_id')
            ->whereNotNull('ip_address')
            ->selectRaw('user_id, MAX(id) as id')
            ->groupBy('user_id');

        $rows = DB::table('system_logs as l')
            ->joinSub($latest, 'x', 'x.id', '=', 'l.id')
            ->get(['l.user_id', 'l.ip_address']);

        foreach ($rows as $r) {
            DB::table('users')->where('id', $r->user_id)->whereNull('last_login_ip')
                ->update(['last_login_ip' => mb_substr($r->ip_address, 0, 45)]);
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'last_login_ip')) {
            Schema::table('users', fn (Blueprint $t) => $t->dropColumn('last_login_ip'));
        }
    }
};
