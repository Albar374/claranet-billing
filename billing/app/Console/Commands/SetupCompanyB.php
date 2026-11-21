<?php

namespace App\Console\Commands;

use App\Services\CompanyContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Setup awal database perusahaan B.
 * Jalankan SEKALI saat pertama kali menyiapkan perusahaan B:
 *   php artisan app:setup-company-b
 */
class SetupCompanyB extends Command
{
    protected $signature   = 'app:setup-company-b';
    protected $description = 'Inisialisasi database perusahaan B: buat DB, jalankan migrasi, buat admin awal.';

    public function handle(): void
    {
        $conn    = CompanyContext::CONNECTION_B;
        $dbName  = config("database.connections.{$conn}.database");
        $host    = config("database.connections.{$conn}.host");
        $port    = config("database.connections.{$conn}.port");
        $user    = config("database.connections.{$conn}.username");
        $pass    = config("database.connections.{$conn}.password");

        $this->info("=== Setup Database Perusahaan B ===");
        $this->line("Host    : {$host}:{$port}");
        $this->line("Database: {$dbName}");
        $this->line("User    : {$user}");
        $this->newLine();

        // 1. Buat database jika belum ada
        $this->info("1. Membuat database '{$dbName}'...");
        try {
            $rootDsn = "mysql:host={$host};port={$port}";
            $pdo = new \PDO($rootDsn, $user, $pass, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
            $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            $this->line("   <info>✓ Database siap.</info>");
        } catch (\Exception $e) {
            $this->error("   Gagal membuat database: " . $e->getMessage());
            return;
        }

        // 2. Jalankan semua migrasi pada koneksi mysql_b
        $this->info("2. Menjalankan migrasi pada koneksi '{$conn}'...");
        try {
            $this->call('migrate', [
                '--database' => $conn,
                '--force'    => true,
            ]);
            $this->line("   <info>✓ Migrasi selesai.</info>");
        } catch (\Exception $e) {
            $this->error("   Migrasi gagal: " . $e->getMessage());
            return;
        }

        // 3. Seed data dasar yang wajib ada
        $this->info("3. Membuat data dasar (role, setting, dll)...");
        try {
            // Salin roles dari DB A ke DB B
            $roles = DB::connection('mysql')->table('roles')->get();
            foreach ($roles as $role) {
                DB::connection($conn)->table('roles')->updateOrInsert(
                    ['name' => $role->name, 'guard_name' => $role->guard_name],
                    (array) $role
                );
            }
            $this->line("   <info>✓ " . $roles->count() . " role disalin.</info>");

            // Setting default
            $settings = [
                ['key' => 'app_name', 'value' => 'PT. Pandawa Global Telematika'],
                ['key' => 'currency', 'value' => 'IDR'],
            ];
            foreach ($settings as $s) {
                DB::connection($conn)->table('settings')->updateOrInsert(['key' => $s['key']], $s);
            }
            $this->line("   <info>✓ Setting default dibuat.</info>");
        } catch (\Exception $e) {
            $this->warn("   Peringatan data dasar: " . $e->getMessage());
        }

        // 4. Buat user admin perusahaan B di DB A (users selalu di mysql)
        $this->info("4. Membuat user admin perusahaan B...");
        $adminName  = $this->ask('Nama admin perusahaan B', 'Admin B');
        $adminUser  = $this->ask('Username', 'admin_b');
        $adminEmail = $this->ask('Email', 'admin@perusahaan-b.com');
        $adminPass  = $this->secret('Password (kosong = "password")') ?: 'password';

        $existing = DB::connection('mysql')->table('users')->where('username', $adminUser)->first();
        if ($existing) {
            // Update company_id jika sudah ada
            DB::connection('mysql')->table('users')
                ->where('username', $adminUser)
                ->update(['company_id' => CompanyContext::COMPANY_B]);
            $this->line("   <info>✓ User '{$adminUser}' sudah ada, company_id diset ke 2.</info>");
        } else {
            DB::connection('mysql')->table('users')->insert([
                'company_id' => CompanyContext::COMPANY_B,
                'name'       => $adminName,
                'username'   => $adminUser,
                'email'      => $adminEmail,
                'password'   => Hash::make($adminPass),
                'is_active'  => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->line("   <info>✓ User admin '{$adminUser}' berhasil dibuat.</info>");
        }

        // Assign role Developer ke user baru di DB A
        $devRole = DB::connection('mysql')->table('roles')
            ->where('name', 'Developer')->first();
        $newUser = DB::connection('mysql')->table('users')
            ->where('username', $adminUser)->first();
        if ($devRole && $newUser) {
            $exists = DB::connection('mysql')->table('model_has_roles')
                ->where('role_id', $devRole->id)
                ->where('model_id', $newUser->id)
                ->exists();
            if (!$exists) {
                DB::connection('mysql')->table('model_has_roles')->insert([
                    'role_id'    => $devRole->id,
                    'model_type' => 'App\\Models\\User',
                    'model_id'   => $newUser->id,
                ]);
            }
            $this->line("   <info>✓ Role Developer di-assign.</info>");
        }

        $this->newLine();
        $this->info("=== Setup Perusahaan B Selesai! ===");
        $this->table(
            ['Item', 'Value'],
            [
                ['Database',  $dbName],
                ['Koneksi',   $conn],
                ['Admin user', $adminUser],
                ['Login URL',  url('/login') . " (pilih Perusahaan B)"],
            ]
        );
    }
}

