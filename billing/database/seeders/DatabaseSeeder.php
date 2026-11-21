<?php

namespace Database\Seeders;

use App\Http\Controllers\RoleController;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // ── Settings ──────────────────────────────────────────────────────────

        $settings = [
            ['key' => 'company_name',          'value' => 'ISP Billing System',   'type' => 'text',     'group' => 'general',          'label' => 'Nama Perusahaan'],
            ['key' => 'company_email',          'value' => 'info@isp.com',         'type' => 'text',     'group' => 'general',          'label' => 'Email Perusahaan'],
            ['key' => 'company_phone',          'value' => '08123456789',          'type' => 'text',     'group' => 'general',          'label' => 'Nomor Telepon'],
            ['key' => 'company_address',        'value' => 'Jl. Contoh No. 1',    'type' => 'textarea', 'group' => 'general',          'label' => 'Alamat Perusahaan'],
            ['key' => 'company_logo',           'value' => '',                     'type' => 'image',    'group' => 'general',          'label' => 'Logo Perusahaan'],
            ['key' => 'company_favicon',        'value' => '',                     'type' => 'image',    'group' => 'general',          'label' => 'Favicon'],
            ['key' => 'currency',               'value' => 'IDR',                  'type' => 'text',     'group' => 'general',          'label' => 'Mata Uang'],
            ['key' => 'tax_percent',            'value' => '0',                    'type' => 'number',   'group' => 'general',          'label' => 'Pajak (%)'],
            ['key' => 'pppoe_domain',           'value' => '',                     'type' => 'text',     'group' => 'general',          'label' => 'Domain PPPoE'],
            ['key' => 'invoice_prefix',         'value' => 'INV',                  'type' => 'text',     'group' => 'general',          'label' => 'Awalan Nomor Invoice'],
            ['key' => 'invoice_due_days',       'value' => '10',                   'type' => 'number',   'group' => 'general',          'label' => 'Jatuh Tempo Tagihan (Hari)'],
            ['key' => 'new_customer_due_hours', 'value' => '3',                    'type' => 'number',   'group' => 'general',          'label' => 'Jatuh Tempo Invoice Pelanggan Baru (Jam)'],
            ['key' => 'points_per_amount',      'value' => '10000',                'type' => 'number',   'group' => 'general',          'label' => 'Nominal per 1 Poin (Rp)'],
            ['key' => 'auto_suspend_days',      'value' => '3',                    'type' => 'number',   'group' => 'general',          'label' => 'Toleransi Suspend (Hari)'],
            ['key' => 'auto_generate_invoice',  'value' => '1',                    'type' => 'boolean',  'group' => 'general',          'label' => 'Generate Tagihan Otomatis'],
            ['key' => 'midtrans_enabled',       'value' => '0',                    'type' => 'text',     'group' => 'payment_gateway',  'label' => 'Midtrans Aktif'],
            ['key' => 'midtrans_mode',          'value' => 'sandbox',              'type' => 'text',     'group' => 'payment_gateway',  'label' => 'Mode Midtrans'],
            ['key' => 'midtrans_server_key',    'value' => '',                     'type' => 'text',     'group' => 'payment_gateway',  'label' => 'Server Key Midtrans'],
            ['key' => 'midtrans_client_key',    'value' => '',                     'type' => 'text',     'group' => 'payment_gateway',  'label' => 'Client Key Midtrans'],
            ['key' => 'xendit_enabled',         'value' => '0',                    'type' => 'text',     'group' => 'payment_gateway',  'label' => 'Xendit Aktif'],
            ['key' => 'xendit_secret_key',      'value' => '',                     'type' => 'text',     'group' => 'payment_gateway',  'label' => 'Secret Key Xendit'],
            ['key' => 'xendit_webhook_token',   'value' => '',                     'type' => 'text',     'group' => 'payment_gateway',  'label' => 'Webhook Token Xendit'],
            ['key' => 'doku_enabled',           'value' => '0',                    'type' => 'text',     'group' => 'payment_gateway',  'label' => 'Doku Aktif'],
            ['key' => 'doku_client_id',         'value' => '',                     'type' => 'text',     'group' => 'payment_gateway',  'label' => 'Client ID Doku'],
            ['key' => 'doku_secret_key',        'value' => '',                     'type' => 'text',     'group' => 'payment_gateway',  'label' => 'Secret Key Doku'],
            ['key' => 'doku_mode',              'value' => 'sandbox',              'type' => 'text',     'group' => 'payment_gateway',  'label' => 'Mode Doku'],
            ['key' => 'whatsapp_enabled',       'value' => '0',                    'type' => 'text',     'group' => 'whatsapp_settings','label' => 'WhatsApp Aktif'],
            ['key' => 'whatsapp_send_invoice',  'value' => '1',                    'type' => 'text',     'group' => 'whatsapp_settings','label' => 'Kirim Invoice via WA'],
            ['key' => 'whatsapp_send_reminder', 'value' => '1',                    'type' => 'text',     'group' => 'whatsapp_settings','label' => 'Kirim Pengingat via WA'],
            ['key' => 'whatsapp_reminder_days', 'value' => '3',                    'type' => 'number',    'group' => 'whatsapp_settings','label' => 'Hari Pengingat WA'],
            ['key' => 'genieacs_scheme',        'value' => 'http',                 'type' => 'text',     'group' => 'genieacs',         'label' => 'GenieACS Scheme'],
            ['key' => 'genieacs_host',          'value' => '',                     'type' => 'text',     'group' => 'genieacs',         'label' => 'GenieACS Host'],
            ['key' => 'genieacs_port',          'value' => '7557',                 'type' => 'text',     'group' => 'genieacs',         'label' => 'GenieACS NBI Port'],
            ['key' => 'genieacs_cwmp_port',     'value' => '7547',                 'type' => 'text',     'group' => 'genieacs',         'label' => 'GenieACS CWMP Port'],
            ['key' => 'genieacs_username',      'value' => 'admin',                'type' => 'text',     'group' => 'genieacs',         'label' => 'GenieACS Username'],
            ['key' => 'genieacs_password',      'value' => '',                     'type' => 'text',     'group' => 'genieacs',         'label' => 'GenieACS Password'],
            ['key' => 'genieacs_ui_port',       'value' => '3000',                 'type' => 'text',     'group' => 'genieacs',         'label' => 'GenieACS UI Port'],
        ];

        foreach ($settings as $s) {
            DB::table('settings')->insertOrIgnore(
                array_merge($s, ['created_at' => now(), 'updated_at' => now()])
            );
        }

        // ── Zones ─────────────────────────────────────────────────────────────

        $zones = [
            ['name' => 'Griya Kenari Mas',      'description' => 'Gkm, Cileungsi, Rawaputat', 'is_active' => true],
            ['name' => 'Cluster Arjuno, Bromo', 'description' => null,                         'is_active' => true],
        ];
        foreach ($zones as $z) {
            DB::table('zones')->insertOrIgnore(
                array_merge($z, ['created_at' => now(), 'updated_at' => now()])
            );
        }

        // ── Packages ──────────────────────────────────────────────────────────

        DB::table('packages')->insertOrIgnore([
            ['name' => 'paket-tester', 'description' => null, 'type' => 'pppoe',
             'speed_download' => 0, 'speed_upload' => 0, 'price' => 200000.00,
             'billing_cycle' => 1, 'mikrotik_profile' => 'paket-tester', 'is_active' => true,
             'created_at' => now(), 'updated_at' => now()],
        ]);

        // ── Inventory Categories ──────────────────────────────────────────────

        $invCategories = [
            ['name' => 'ONT',     'description' => null, 'color' => '#3b82f6', 'is_active' => true],
            ['name' => 'Kabel 8C','description' => null, 'color' => '#7571c1', 'is_active' => true],
        ];
        foreach ($invCategories as $cat) {
            DB::table('inventory_categories')->insertOrIgnore(
                array_merge($cat, ['created_at' => now(), 'updated_at' => now()])
            );
        }

        // ── Inventory Units ───────────────────────────────────────────────────

        $units = [
            ['name' => 'pcs',    'description' => null, 'is_active' => true],
            ['name' => 'unit',   'description' => null, 'is_active' => true],
            ['name' => 'buah',   'description' => null, 'is_active' => true],
            ['name' => 'set',    'description' => null, 'is_active' => true],
            ['name' => 'lusin',  'description' => null, 'is_active' => true],
            ['name' => 'box',    'description' => null, 'is_active' => false],
            ['name' => 'karton', 'description' => null, 'is_active' => false],
            ['name' => 'roll',   'description' => null, 'is_active' => true],
            ['name' => 'meter',  'description' => null, 'is_active' => false],
        ];
        foreach ($units as $u) {
            DB::table('inventory_units')->insertOrIgnore(
                array_merge($u, ['created_at' => now(), 'updated_at' => now()])
            );
        }

        // ── WhatsApp Templates ────────────────────────────────────────────────

        $templates = [
            ['name' => 'Invoice Baru',         'type' => 'invoice',          'body' => "Halo *{nama_pelanggan}*,\n\nBerikut tagihan internet Anda:\n\n📋 *Invoice: {nomor_invoice}*\n📅 Periode: {periode}\n💰 Total: Rp {total}\n📅 Jatuh Tempo: {jatuh_tempo}\n\nLink Pembayaran:\n{link_bayar}\n\nTerima kasih 🙏\n*{nama_isp}*"],
            ['name' => 'Pengingat Pembayaran', 'type' => 'payment_reminder', 'body' => "Halo *{nama_pelanggan}*,\n\n⚠️ Tagihan Anda jatuh tempo *{sisa_hari} hari* lagi.\n\nInvoice: {nomor_invoice}\nTotal: Rp {total}\nJatuh Tempo: {jatuh_tempo}\n\nLink Bayar: {link_bayar}\n\nTerima kasih 🙏\n*{nama_isp}*"],
            ['name' => 'Konfirmasi Pembayaran','type' => 'payment_confirm',  'body' => "Halo *{nama_pelanggan}*,\n\n✅ Pembayaran Anda berhasil!\n\nInvoice: {nomor_invoice}\nDibayar: Rp {total}\nTanggal: {tanggal_bayar}\n\nTerima kasih 🙏\n*{nama_isp}*"],
            ['name' => 'Penangguhan',          'type' => 'suspension',       'body' => "Halo *{nama_pelanggan}*,\n\n🔴 Layanan internet Anda ditangguhkan karena tagihan belum dibayar.\n\nInvoice: {nomor_invoice}\nTotal: Rp {total}\n\nSegera bayar untuk aktivasi kembali.\n\nTerima kasih 🙏\n*{nama_isp}*"],
            ['name' => 'Aktivasi Layanan',     'type' => 'activation',       'body' => "Halo *{nama_pelanggan}*,\n\n🟢 Layanan internet Anda telah diaktifkan!\n\nPaket: {nama_paket}\nUsername PPPoE: {username_pppoe}\nPassword PPPoE: {password_pppoe}\n\nSelamat menikmati! 🙏\n*{nama_isp}*"],
        ];
        foreach ($templates as $tpl) {
            DB::table('whatsapp_templates')->insertOrIgnore(
                array_merge($tpl, ['subject' => null, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()])
            );
        }

        // ── Modem Types ───────────────────────────────────────────────────────

        DB::table('modem_types')->insertOrIgnore([
            ['brand' => 'ZTE', 'model' => 'F609', 'category' => 'ONT', 'description' => null, 'is_active' => true,
             'created_at' => now(), 'updated_at' => now()],
        ]);

        // ── PPPoE Profiles ────────────────────────────────────────────────────

        DB::table('pppoe_profiles')->insertOrIgnore([
            ['name' => 'paket-tester', 'rate_limit_up' => '10M', 'rate_limit_down' => '10M',
             'local_address' => null, 'remote_address' => null, 'session_timeout' => null,
             'idle_timeout' => null, 'description' => null, 'is_active' => true,
             'created_at' => now(), 'updated_at' => now()],
        ]);

        // ── VLANs ─────────────────────────────────────────────────────────────

        $vlans = [
            ['vlan_id' => 1001, 'name' => 'OLT Area GKM', 'description' => null, 'is_active' => true],
        ];
        foreach ($vlans as $v) {
            // Unique kini (reseller_id, vlan_id) — NULL (VLAN ISP) tidak dijaga DB, jadi cek manual
            // agar seeder tetap idempoten.
            if (DB::table('vlans')->whereNull('reseller_id')->where('vlan_id', $v['vlan_id'])->exists()) continue;
            DB::table('vlans')->insertOrIgnore(
                array_merge($v, ['created_at' => now(), 'updated_at' => now()])
            );
        }

        // ── Mikrotik Devices ──────────────────────────────────────────────────

        $zoneGkm = DB::table('zones')->where('name', 'Griya Kenari Mas')->value('id');

        $mikrotiks = [
            ['name' => 'CHR',    'host' => '10.1.101.2',   'port' => 8728, 'username' => 'rgl', 'password' => '', 'zone_id' => $zoneGkm, 'is_active' => true],
            ['name' => 'RETAIL', 'host' => '103.250.14.8', 'port' => 8726, 'username' => 'rgl', 'password' => '', 'zone_id' => $zoneGkm, 'is_active' => true],
        ];
        foreach ($mikrotiks as $m) {
            DB::table('mikrotik_devices')->insertOrIgnore(
                array_merge($m, ['created_at' => now(), 'updated_at' => now()])
            );
        }

        // ── OLT Devices ───────────────────────────────────────────────────────

        $olts = [
            ['name' => 'OLT GKM',    'device_type' => 'olt',     'brand' => 'ZTE',  'model' => 'C300',  'host' => '172.2.5.2',  'port' => 23, 'snmp_community' => 'olt-c300-gkm', 'snmp_version' => 'v2c', 'connection_type' => 'snmp', 'zone_id' => $zoneGkm, 'is_active' => true],
            ['name' => 'OLT HSGQ',   'device_type' => 'lainnya', 'brand' => 'HSGQ', 'model' => '8 PON', 'host' => '172.2.5.18', 'port' => 23, 'snmp_community' => 'hsgq-18-gkm',  'snmp_version' => 'v2c', 'connection_type' => 'snmp', 'zone_id' => null,     'is_active' => true],
            ['name' => 'OLT PALAPA', 'device_type' => 'olt',     'brand' => 'ZTE',  'model' => 'C300',  'host' => '172.2.2.6',  'port' => 23, 'snmp_community' => 'olt-c300-plp',  'snmp_version' => 'v2c', 'connection_type' => 'snmp', 'zone_id' => $zoneGkm, 'is_active' => true],
        ];
        foreach ($olts as $o) {
            DB::table('olt_devices')->insertOrIgnore(
                array_merge($o, [
                    'ssh_port' => 22, 'snmp_port' => 161, 'netconf_port' => 830,
                    'username' => null, 'password' => null, 'enable_password' => null,
                    'created_at' => now(), 'updated_at' => now(),
                ])
            );
        }

        // ── ODCs ──────────────────────────────────────────────────────────────

        $oltGkm = DB::table('olt_devices')->where('name', 'OLT GKM')->value('id');

        $odcs = [
            ['name' => 'ODC-GKM-2', 'address' => 'GKM', 'capacity' => 8, 'zone_id' => null, 'olt_device_id' => $oltGkm, 'is_active' => true],
            ['name' => 'ODC-GKM-1', 'address' => null,   'capacity' => 8, 'zone_id' => null, 'olt_device_id' => $oltGkm, 'is_active' => true],
        ];
        foreach ($odcs as $odc) {
            DB::table('odcs')->insertOrIgnore(
                array_merge($odc, ['created_at' => now(), 'updated_at' => now()])
            );
        }

        // ── ODPs ──────────────────────────────────────────────────────────────

        $odc2 = DB::table('odcs')->where('name', 'ODC-GKM-2')->value('id');
        $odc1 = DB::table('odcs')->where('name', 'ODC-GKM-1')->value('id');

        $odps = [
            ['name' => 'ODP-GKM-1', 'address' => null, 'capacity' => 16, 'odc_id' => $odc2, 'zone_id' => null, 'is_active' => true],
            ['name' => 'ODP-GKM-2', 'address' => null, 'capacity' => 8,  'odc_id' => $odc1, 'zone_id' => null, 'is_active' => true],
        ];
        foreach ($odps as $odp) {
            DB::table('odps')->insertOrIgnore(
                array_merge($odp, ['created_at' => now(), 'updated_at' => now()])
            );
        }

        // ── Roles & Menu Permissions ──────────────────────────────────────────

        $permNames = RoleController::allPermissionNames();
        $allPerms  = [];
        foreach ($permNames as $perm) {
            $allPerms[] = Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']);
        }

        // Developer: all permissions
        $developer = Role::firstOrCreate(['name' => User::DEVELOPER_ROLE, 'guard_name' => 'web']);
        $developer->syncPermissions($allPerms);

        // Other roles with their assigned menu permissions
        $rolePermissions = [
            'admin' => [
                'dashboard', 'customers.index', 'customers.map', 'packages.index',
                'invoices.index', 'payments.index', 'mikrotik.index', 'pppoe-profiles.index',
                'olt.index', 'whatsapp.index', 'reports.index',
            ],
            'teknisi' => [
                'dashboard', 'invoices.index',
                'network-map.index', 'pops.index', 'network-routers.index',
                'odcs.index', 'odps.index', 'mikrotik.index', 'olt.index',
            ],
            'sales' => [
                'dashboard', 'customers.index', 'customers.map',
                'invoices.index', 'payments.index', 'reports.index',
            ],
            'hrd' => [
                'dashboard', 'users.index',
            ],
            'GUDANG' => [
                'dashboard', 'inventory.index', 'inventory.damaged',
                'inventory.checks', 'inventory-categories.index', 'inventory-units.index',
            ],
        ];

        foreach ($rolePermissions as $roleName => $perms) {
            $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
            $rolePerms = array_filter($allPerms, fn($p) => in_array($p->name, $perms));
            $role->syncPermissions(array_values($rolePerms));
        }

        // Kolom `portal` (migrasi add_portal_to_roles_table) dijalankan sebelum seeder, jadi
        // role teknisi yang baru dibuat di sini belum ber-portal → isi agar login teknisi
        // (termasuk teknisi mitra yang dibuat reseller) diarahkan ke portal teknisi.
        if (\Illuminate\Support\Facades\Schema::hasColumn('roles', 'portal')) {
            Role::where('guard_name', 'web')->whereNull('portal')
                ->whereRaw('LOWER(name) = ?', ['teknisi'])
                ->update(['portal' => 'teknisi']);
        }

        // ── Users ─────────────────────────────────────────────────────────────
        // Default password: admin123 — ganti setelah login pertama

        $users = [
            ['username' => 'admin',   'name' => 'RAGIL',      'email' => 'admin@billing.isp',   'role' => User::DEVELOPER_ROLE],
            ['username' => 'teknisi', 'name' => 'Teknisi 1',  'email' => 'teknisi@billing.isp', 'role' => 'teknisi'],
            ['username' => 'sales',   'name' => 'Sales 1',    'email' => 'sales@billing.isp',   'role' => 'sales'],
            ['username' => 'hrd',     'name' => 'HRD 1',      'email' => 'hrd@billing.isp',     'role' => 'hrd'],
            ['username' => 'gudang',  'name' => 'demo gudang','email' => 'gudang@billing.isp',  'role' => 'GUDANG'],
        ];

        foreach ($users as $u) {
            $user = \App\Models\User::where('username', $u['username'])
                ->orWhere('email', $u['email'])
                ->first();

            if (!$user) {
                $user = \App\Models\User::create([
                    'name'      => $u['name'],
                    'username'  => $u['username'],
                    'email'     => $u['email'],
                    'password'  => Hash::make('admin123'),
                    'is_active' => true,
                ]);
            }

            $user->syncRoles([$u['role']]);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->command->info('Seeder selesai.');
        $this->command->info('Login default semua user: password = admin123');
        $this->command->info('Ganti password setelah login pertama!');
    }
}
