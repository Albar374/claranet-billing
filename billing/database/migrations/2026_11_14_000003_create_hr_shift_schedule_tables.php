<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Jadwal shift permanen.
 * - hr_shift_patterns  : pola mingguan per karyawan (Sen..Min → shift / libur). Berlaku
 *                        terus sampai diubah — tidak perlu generate ulang tiap periode.
 * - hr_shift_schedules : pengecualian satu tanggal (tukar shift, lembur di hari libur, dll).
 * Urutan: pengecualian tanggal > pola mingguan > shift default karyawan.
 */
return new class extends Migration
{
    private array $perms = ['absensi.schedules.index', 'absensi.schedules.index.edit'];

    public function up(): void
    {
        Schema::create('hr_shift_patterns', function (Blueprint $t) {
            $t->id();
            $t->foreignId('employee_id')->constrained('hr_employees')->cascadeOnDelete();
            $t->unsignedTinyInteger('weekday'); // ISO 1 = Senin … 7 = Minggu
            $t->foreignId('shift_id')->nullable()->constrained('hr_shifts')->nullOnDelete(); // null = libur
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['employee_id', 'weekday']);
        });

        Schema::create('hr_shift_schedules', function (Blueprint $t) {
            $t->id();
            $t->foreignId('employee_id')->constrained('hr_employees')->cascadeOnDelete();
            $t->date('date');
            $t->foreignId('shift_id')->nullable()->constrained('hr_shifts')->nullOnDelete(); // null = libur
            $t->string('note', 255)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['employee_id', 'date']);
            $t->index('date');
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach ($this->perms as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }
        Role::where('guard_name', 'web')->whereIn('name', ['Administrator', 'hrd'])->get()
            ->each(fn (Role $r) => $r->givePermissionTo($this->perms));
        $allPerms = Permission::where('guard_name', 'web')->get();
        Role::where('guard_name', 'web')->whereIn('name', \App\Models\User::developerRoleNames())->get()
            ->each(fn (Role $dev) => $dev->syncPermissions($allPerms));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_shift_schedules');
        Schema::dropIfExists('hr_shift_patterns');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::whereIn('name', $this->perms)->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
