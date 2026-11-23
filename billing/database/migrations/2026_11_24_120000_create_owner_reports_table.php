<?php

use App\Models\Setting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * LAPORAN OWNER OTOMATIS:
 *  - tabel owner_reports (per perusahaan, koneksi default) — arsip laporan mingguan/bulanan + status kirim
 *  - setting default owner_report_* (global, tabel settings mysql). Master owner_report_enabled = '0'.
 *  - permission owner-report.index (lihat/unduh/pratinjau) + owner-report.index.edit (pengaturan, buat & kirim).
 *    Administrator & Developer mendapat semuanya; role yang punya reports.index (Laporan Pendapatan) ikut Lihat.
 * Idempotent.
 */
return new class extends Migration
{
    private const PERMS = ['owner-report.index', 'owner-report.index.edit'];

    private const SETTINGS = [
        'owner_report_enabled'         => ['0', 'Laporan Owner otomatis aktif', 'boolean'],
        'owner_report_weekly_enabled'  => ['1', 'Laporan Owner mingguan aktif', 'boolean'],
        'owner_report_weekly_day'      => ['1', 'Hari kirim laporan mingguan (1=Senin … 7=Minggu)', 'number'],
        'owner_report_monthly_enabled' => ['1', 'Laporan Owner bulanan aktif', 'boolean'],
        'owner_report_monthly_day'     => ['1', 'Tanggal kirim laporan bulanan (1-28)', 'number'],
        'owner_report_send_time'       => ['07:00', 'Jam kirim Laporan Owner (HH:MM)', 'text'],
        'owner_report_wa_numbers'      => ['', 'Nomor WhatsApp penerima Laporan Owner (pisah koma)', 'text'],
        'owner_report_emails'          => ['', 'Email penerima Laporan Owner (pisah koma)', 'text'],
        'owner_report_send_wa'         => ['1', 'Kirim Laporan Owner via WhatsApp', 'boolean'],
        'owner_report_send_email'      => ['0', 'Kirim Laporan Owner via email', 'boolean'],
    ];

    public function up(): void
    {
        if (!Schema::hasTable('owner_reports')) {
            Schema::create('owner_reports', function (Blueprint $t) {
                $t->id();
                $t->string('period', 10);                    // weekly | monthly
                $t->date('period_start');
                $t->date('period_end');
                $t->string('file_path')->nullable();         // disk privat 'local'
                $t->json('summary')->nullable();
                $t->string('status', 15)->default('generated'); // generated | sent | partial | failed
                $t->json('sent_to')->nullable();             // [{channel,to,ok}]
                $t->text('error')->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamps();
                $t->unique(['period', 'period_start']);
                $t->index('created_at');
            });
        }

        // Setting global (Setting dipin ke mysql) — hanya isi bila belum ada.
        try {
            foreach (self::SETTINGS as $key => [$value, $label, $type]) {
                if (!Setting::where('key', $key)->exists()) {
                    Setting::set($key, $value, $label, $type, 'owner_report');
                }
            }
        } catch (\Throwable) {
            // tabel settings belum ada (instalasi baru) → default dibaca dari kode.
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $p = [];
        foreach (self::PERMS as $name) {
            $p[$name] = Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }
        foreach (Role::where('guard_name', 'web')->with('permissions')->get() as $role) {
            $names = $role->permissions->pluck('name')->all();
            if ($role->name === 'Administrator') {
                $role->givePermissionTo(array_values($p));
                continue;
            }
            if (in_array('reports.index', $names, true) && !in_array('owner-report.index', $names, true)) {
                $role->givePermissionTo($p['owner-report.index']);
            }
        }
        // Developer: selalu punya SEMUA permission.
        $allPerms = Permission::where('guard_name', 'web')->get();
        Role::where('guard_name', 'web')
            ->whereIn('name', \App\Models\User::developerRoleNames())
            ->get()
            ->each(fn (Role $dev) => $dev->syncPermissions($allPerms));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('owner_reports');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::whereIn('name', self::PERMS)->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
