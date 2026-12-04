<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Services\WhatsappService;
use App\Support\Features\Backup\BackupAuto;
use App\Support\Features\Backup\BackupCrypto;
use App\Support\Features\Backup\RestoreTester;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * BACKUP OTOMATIS & OFFSITE: dump PHP (gzip + checksum), enkripsi passphrase, offsite S3 (SigV4, Http::fake),
 * notifikasi gagal, retensi harian/mingguan/bulanan, jadwal jatuh tempo, uji restore, halaman & izin unduh.
 * Dump dibatasi ke satu tabel uji kecil (BackupAuto::$onlyTables) yang datanya di-commit sekali di createApplication
 * (dumper memakai koneksi terpisah sehingga tidak melihat data transaksi tes yang belum di-commit).
 */
class BackupAutoTest extends IntegrasiTestCase
{
    private const CONN = 'mysql';
    private const T = 'backup_auto_test_items';

    private static bool $tablesReady = false;

    public function createApplication()
    {
        $app = parent::createApplication();
        if (!self::$tablesReady) {
            $original = DB::getDefaultConnection();
            foreach (['mysql', 'mysql_b'] as $conn) {
                DB::setDefaultConnection($conn);
                try { (require $app->databasePath('migrations/2026_12_05_120000_create_backup_runs_table.php'))->up(); } catch (\Throwable) {}
                DB::setDefaultConnection($original);
            }
            try { (require $app->databasePath('migrations/2026_12_05_120100_add_backup_auto_permissions.php'))->up(); } catch (\Throwable) {}

            $db = DB::connection(self::CONN);
            $db->statement('DROP TABLE IF EXISTS `' . self::T . '`');
            $db->statement('CREATE TABLE `' . self::T . '` (
                `id` bigint unsigned NOT NULL AUTO_INCREMENT,
                `phone` varchar(20) NULL,
                `note` text NULL,
                `amount` decimal(12,2) NULL,
                `blob` varbinary(16) NULL,
                PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
            $db->table(self::T)->insert([
                ['phone' => '08123456789', 'note' => "baris1\nbaris2", 'amount' => '150000.00', 'blob' => "\xff\x00\xfe"],
                ['phone' => null, 'note' => "kutip ' dan \\ garis miring; titik koma", 'amount' => null, 'blob' => null],
                ['phone' => '0', 'note' => 'Ünïcödé — 日本', 'amount' => '0.50', 'blob' => ''],
                ['phone' => '628', 'note' => ';', 'amount' => '1', 'blob' => 'abc'],
                ['phone' => '1e5', 'note' => null, 'amount' => '-2.25', 'blob' => null],
            ]);
            self::$tablesReady = true;
        }
        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        if (!BackupAuto::ready()) $this->markTestSkipped('Tabel backup_runs belum ada.');
        Storage::fake(BackupAuto::DISK);
        BackupAuto::$onlyTables = [self::T];
        foreach ([
            'backup_auto_enabled' => '1', 'backup_encrypt_enabled' => '0', 'backup_s3_enabled' => '0', 'backup_sftp_enabled' => '0',
            'backup_wa_numbers' => '', 'backup_notify_success' => '0', 'backup_auto_frequency' => 'daily', 'backup_auto_time' => '02:00',
            'backup_keep_daily' => '7', 'backup_keep_weekly' => '4', 'backup_keep_monthly' => '6', 'backup_offsite_prune' => '1',
        ] as $k => $v) Setting::set($k, $v);
        Setting::setSecret('backup_encrypt_passphrase', '');
        Setting::setSecret('backup_s3_secret', '');
        $this->instance(WhatsappService::class, new FakeBackupWhatsapp());
    }

    protected function tearDown(): void
    {
        BackupAuto::$onlyTables = null;
        Carbon::setTestNow();
        parent::tearDown();
    }

    // ── Helper ───────────────────────────────────────────────────────────────

    private function user(string $roleName, array $perms = [], int $companyId = 1): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $r = Role::on('mysql')->firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
        foreach ($perms as $p) $r->givePermissionTo(Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']));
        $id = DB::connection('mysql')->table('users')->insertGetId([
            'name' => $roleName . ' Uji', 'email' => 'bk_' . uniqid('', true) . '@tes.local', 'password' => bcrypt('x'),
            'is_active' => 1, 'company_id' => $companyId, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::on('mysql')->findOrFail($id);
        $u->assignRole($r);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        return $u;
    }

    private function gz(object $run): string
    {
        return (string) gzdecode((string) Storage::disk(BackupAuto::DISK)->get($run->file_path));
    }

    private function s3(): void
    {
        foreach ([
            'backup_s3_enabled' => '1', 'backup_s3_endpoint' => 'https://s3.uji.local', 'backup_s3_region' => 'ap-southeast-1',
            'backup_s3_bucket' => 'bucket-uji', 'backup_s3_key' => 'AKIDUJI', 'backup_s3_prefix' => 'rgl', 'backup_s3_path_style' => '1',
        ] as $k => $v) Setting::set($k, $v);
        Setting::setSecret('backup_s3_secret', 'rahasia-s3-JANGAN-BOCOR');
    }

    // ── Tes ──────────────────────────────────────────────────────────────────

    public function test_dump_gzip_checksum_dan_isi_aman(): void
    {
        $run = BackupAuto::runOne(self::CONN, 'manual');

        $this->assertSame('success', $run->status, (string) $run->error);
        $this->assertSame(1, (int) $run->tables_count);
        $this->assertSame(5, (int) $run->rows_count);
        $this->assertSame([self::T => 5], json_decode($run->table_counts, true));
        $this->assertStringStartsWith('backups/mysql/', $run->file_path);
        $this->assertStringEndsWith('.sql.gz', $run->file_path);
        $abs = Storage::disk(BackupAuto::DISK)->path($run->file_path);
        $this->assertSame(hash_file('sha256', $abs), $run->checksum_sha256);
        $this->assertSame(filesize($abs), (int) $run->size_bytes);
        $this->assertFalse((bool) $run->encrypted);
        $this->assertSame('none', $run->offsite_status);

        $sql = $this->gz($run);
        $this->assertStringContainsString('CREATE TABLE `' . self::T . '`', $sql);
        $this->assertStringContainsString("'08123456789'", $sql);          // nol di depan tetap (di-quote)
        $this->assertStringContainsString("'1e5'", $sql);                  // string mirip angka tetap string
        $this->assertStringContainsString('baris1\\nbaris2', $sql);        // newline ter-escape
        $this->assertStringContainsString('0xff00fe', $sql);               // biner → hex
        $this->assertStringContainsString('-- selesai', $sql);
        $this->assertSame([self::T => 5], app(RestoreTester::class)->parse($abs));
    }

    public function test_uji_restore_lolos_dan_rusak_terdeteksi(): void
    {
        $run = BackupAuto::runOne(self::CONN, 'manual');
        $r = BackupAuto::restoreTest((int) $run->id);
        $this->assertTrue($r['ok'], $r['message']);
        $this->assertContains($r['mode'], ['database', 'parse']);
        $row = DB::connection(self::CONN)->table(BackupAuto::TABLE)->find($run->id);
        $this->assertSame('ok', $row->restore_status);
        // database sementara selalu dihapus
        $tmp = config('database.connections.mysql.database') . '_restoretest';
        $this->assertEmpty(DB::connection(self::CONN)->select('SELECT schema_name FROM information_schema.schemata WHERE schema_name = ?', [$tmp]));

        $p = BackupAuto::restoreTest((int) $run->id, true);
        $this->assertTrue($p['ok'], $p['message']);
        $this->assertSame('parse', $p['mode']);

        // File diubah → checksum tidak cocok
        Storage::disk(BackupAuto::DISK)->append($run->file_path, 'rusak');
        $bad = BackupAuto::restoreTest((int) $run->id);
        $this->assertFalse($bad['ok']);
        $this->assertStringContainsString('Checksum', $bad['message']);
    }

    public function test_enkripsi_passphrase_round_trip(): void
    {
        Setting::set('backup_encrypt_enabled', '1');
        Setting::setSecret('backup_encrypt_passphrase', 'passphrase-uji-panjang-123');

        $run = BackupAuto::runOne(self::CONN, 'manual');
        $this->assertSame('success', $run->status, (string) $run->error);
        $this->assertTrue((bool) $run->encrypted);
        $this->assertStringEndsWith('.sql.gz.enc', $run->file_path);
        $abs = Storage::disk(BackupAuto::DISK)->path($run->file_path);
        $this->assertTrue(BackupCrypto::isEncrypted($abs));
        $this->assertStringNotContainsString(self::T, (string) file_get_contents($abs));

        $out = $abs . '.dec.gz';
        BackupCrypto::decryptFile($abs, $out, 'passphrase-uji-panjang-123');
        $this->assertStringContainsString('CREATE TABLE `' . self::T . '`', (string) gzdecode((string) file_get_contents($out)));
        @unlink($out);

        try {
            BackupCrypto::decryptFile($abs, $out, 'salah-passphrase');
            $this->fail('Passphrase salah harus ditolak.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('passphrase salah', $e->getMessage());
        }
        @unlink($out);

        // file terpotong terdeteksi
        $cut = $abs . '.cut';
        file_put_contents($cut, substr((string) file_get_contents($abs), 0, -5));
        try {
            BackupCrypto::decryptFile($cut, $out, 'passphrase-uji-panjang-123');
            $this->fail('File terpotong harus ditolak.');
        } catch (\RuntimeException) {
            $this->assertTrue(true);
        }
        @unlink($cut); @unlink($out);

        $this->assertTrue(BackupAuto::restoreTest((int) $run->id, true)['ok']);
    }

    public function test_enkripsi_tanpa_passphrase_gagal_dan_notifikasi(): void
    {
        $admin = $this->user('Administrator');
        Setting::set('backup_encrypt_enabled', '1');

        $r = BackupAuto::runAll('manual');
        $this->assertFalse($r['locked']);
        $mine = collect($r['runs'])->firstWhere('connection', self::CONN);
        $this->assertSame('failed', $mine->status);
        $this->assertStringContainsString('passphrase', $mine->error);
        $this->assertNull($mine->file_path);
        $this->assertEmpty(Storage::disk(BackupAuto::DISK)->allFiles('backups')); // file sementara dibersihkan

        $n = DB::connection(self::CONN)->table('staff_notifications')
            ->where('user_id', $admin->id)->where('type', BackupAuto::STAFF_NOTIF_TYPE)->first();
        $this->assertNotNull($n);
        $this->assertStringContainsString('bermasalah', $n->title);
    }

    public function test_offsite_s3_sigv4_put_dan_rahasia_tidak_bocor(): void
    {
        $this->s3();
        Http::fake(['*' => Http::response('', 200)]);

        $run = BackupAuto::runOne(self::CONN, 'manual');
        $this->assertSame('success', $run->status, (string) $run->error);
        $this->assertSame('ok', $run->offsite_status, (string) $run->offsite);
        $off = json_decode($run->offsite, true);
        $this->assertStringStartsWith('rgl/mysql/', $off['s3']['remote']);

        Http::assertSent(function (HttpRequest $req) use ($run) {
            $auth = $req->header('Authorization')[0] ?? '';
            return $req->method() === 'PUT'
                && str_starts_with($req->url(), 'https://s3.uji.local/bucket-uji/rgl/mysql/')
                && str_starts_with($auth, 'AWS4-HMAC-SHA256 Credential=AKIDUJI/')
                && str_contains($auth, '/ap-southeast-1/s3/aws4_request')
                && str_contains($auth, 'SignedHeaders=host;x-amz-content-sha256;x-amz-date')
                && ($req->header('x-amz-content-sha256')[0] ?? '') === $run->checksum_sha256
                && !str_contains(json_encode($req->headers()), 'rahasia-s3-JANGAN-BOCOR');
        });

        // Retensi/hapus manual ikut menghapus objek remote
        BackupAuto::removeFiles(DB::connection(self::CONN)->table(BackupAuto::TABLE)->find($run->id), true);
        Http::assertSent(fn (HttpRequest $req) => $req->method() === 'DELETE' && str_contains($req->url(), $off['s3']['remote']));
        $this->assertFalse(Storage::disk(BackupAuto::DISK)->exists($run->file_path));
    }

    public function test_offsite_gagal_tercatat_dan_dinotifikasi(): void
    {
        $admin = $this->user('Administrator');
        $this->s3();
        Http::fake(['*' => Http::response('<?xml version="1.0"?><Error><Code>AccessDenied</Code><Message>Access Denied</Message></Error>', 403)]);

        $r = BackupAuto::runAll('manual');
        $mine = collect($r['runs'])->firstWhere('connection', self::CONN);
        $this->assertSame('success', $mine->status);
        $this->assertSame('failed', $mine->offsite_status);
        $this->assertStringContainsString('AccessDenied', $mine->offsite);
        $this->assertStringNotContainsString('rahasia-s3-JANGAN-BOCOR', $mine->offsite);

        $n = DB::connection(self::CONN)->table('staff_notifications')
            ->where('user_id', $admin->id)->where('type', BackupAuto::STAFF_NOTIF_TYPE)->first();
        $this->assertNotNull($n);
        $this->assertStringContainsString('offsite', $n->body);

        // Tes koneksi S3 melaporkan penolakan
        $t = app(\App\Support\Features\Backup\Targets\S3Target::class)->test();
        $this->assertFalse($t['ok']);
        $this->assertStringContainsString('403', $t['message']);
    }

    public function test_retensi_harian_mingguan_bulanan(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-05 10:00:00', 'Asia/Jakarta'));
        Setting::set('backup_keep_daily', '3');
        Setting::set('backup_keep_weekly', '2');
        Setting::set('backup_keep_monthly', '2');
        $disk = Storage::disk(BackupAuto::DISK);
        $ids = [];
        for ($i = 0; $i < 60; $i++) {
            $at = Carbon::parse('2026-12-05 02:00:00', 'Asia/Jakarta')->subDays($i);
            $path = "backups/mysql/uji_{$i}.sql.gz";
            $disk->put($path, 'x');
            $ids[$i] = DB::connection(self::CONN)->table(BackupAuto::TABLE)->insertGetId([
                'connection' => 'mysql', 'source' => 'schedule', 'status' => 'success', 'file_path' => $path,
                'file_name' => "uji_{$i}.sql.gz", 'offsite_status' => 'none', 'started_at' => $at, 'created_at' => $at, 'updated_at' => $at,
            ]);
        }

        $deleted = BackupAuto::prune();

        // 5 Des (Sabtu, minggu ISO 49) = harian+mingguan+bulanan; 4 & 3 Des = harian;
        // 30 Nov = bulanan (Nov); 29 Nov (minggu 48) = mingguan.
        $kept = DB::connection(self::CONN)->table(BackupAuto::TABLE)->whereIn('id', $ids)->whereNull('pruned_at')->pluck('id')->all();
        sort($kept);
        $expected = [$ids[0], $ids[1], $ids[2], $ids[5], $ids[6]];
        sort($expected);
        $this->assertSame($expected, $kept);
        $this->assertSame(55, $deleted);
        $this->assertFalse($disk->exists('backups/mysql/uji_10.sql.gz'));
        $this->assertTrue($disk->exists('backups/mysql/uji_6.sql.gz'));
        $tag = fn ($i) => (string) DB::connection(self::CONN)->table(BackupAuto::TABLE)->where('id', $ids[$i])->value('retention_tag');
        $this->assertStringContainsString('bulanan', $tag(5));
        $this->assertStringContainsString('mingguan', $tag(6));
        $this->assertStringContainsString('terbaru', $tag(0));
    }

    public function test_jadwal_jatuh_tempo_dan_command(): void
    {
        Setting::set('backup_auto_time', '02:00');
        Carbon::setTestNow(Carbon::parse('2026-12-05 02:03:00', 'Asia/Jakarta'));
        $this->assertTrue(BackupAuto::isDue());
        $this->assertSame('2026-12-06 02:00', BackupAuto::nextSlot()->format('Y-m-d H:i'));

        // Nonaktif → command tidak membuat backup
        Setting::set('backup_auto_enabled', '0');
        Artisan::call('backup:run');
        $this->assertSame(0, DB::connection(self::CONN)->table(BackupAuto::TABLE)->count());

        Setting::set('backup_auto_enabled', '1');
        Artisan::call('backup:run');
        $this->assertSame(1, DB::connection(self::CONN)->table(BackupAuto::TABLE)->where('connection', self::CONN)->where('source', 'schedule')->count());
        $this->assertFalse(BackupAuto::isDue());              // sudah dicoba di slot ini
        Artisan::call('backup:run');
        $this->assertSame(1, DB::connection(self::CONN)->table(BackupAuto::TABLE)->where('connection', self::CONN)->where('source', 'schedule')->count());

        // Terlewat > CATCHUP_HOURS → tidak dikejar
        DB::connection(self::CONN)->table(BackupAuto::TABLE)->delete();
        Carbon::setTestNow(Carbon::parse('2026-12-05 09:30:00', 'Asia/Jakarta'));
        $this->assertFalse(BackupAuto::isDue());

        // 2× sehari: slot 14:00
        Setting::set('backup_auto_frequency', 'twice_daily');
        Carbon::setTestNow(Carbon::parse('2026-12-05 14:10:00', 'Asia/Jakarta'));
        $this->assertSame('2026-12-05 14:00', BackupAuto::lastSlot()->format('Y-m-d H:i'));
        $this->assertTrue(BackupAuto::isDue());

        // Mingguan hari Senin: slot terakhir Senin 30 Nov
        Setting::set('backup_auto_frequency', 'weekly');
        Setting::set('backup_auto_weekday', '1');
        $this->assertSame('2026-11-30 02:00', BackupAuto::lastSlot()->format('Y-m-d H:i'));
        $this->assertFalse(BackupAuto::isDue());
    }

    public function test_halaman_rahasia_tersensor_dan_izin_unduh(): void
    {
        $run = BackupAuto::runOne(self::CONN, 'manual');
        $this->s3();

        $this->actingAs($this->user('Administrator'));
        $this->get(route('backup-auto.index'))->assertOk()->assertSee('Backup Otomatis')
            ->assertSee(route('backup-auto.download', $run->id))
            ->assertDontSee('rahasia-s3-JANGAN-BOCOR');
        $this->get(route('backup-auto.download', $run->id))->assertOk()->assertHeader('content-disposition');

        // Simpan pengaturan: rahasia terenkripsi di DB, kosong = tidak diubah
        $this->put(route('backup-auto.settings.update'), [
            'backup_auto_enabled' => '1', 'backup_auto_frequency' => 'daily', 'backup_auto_time' => '03:15', 'backup_auto_weekday' => '0',
            'backup_keep_daily' => '5', 'backup_keep_weekly' => '2', 'backup_keep_monthly' => '1',
            'backup_s3_enabled' => '1', 'backup_s3_endpoint' => 'https://s3.uji.local', 'backup_s3_bucket' => 'bucket-uji',
            'backup_s3_key' => 'AKIDUJI', 'backup_s3_secret' => '', 'backup_sftp_port' => '22',
        ])->assertRedirect();
        $this->assertSame('03:15', BackupAuto::settings()['backup_auto_time']);
        $this->assertSame('rahasia-s3-JANGAN-BOCOR', BackupAuto::secret('backup_s3_secret'));
        $raw = (string) DB::connection('mysql')->table('settings')->where('key', 'backup_s3_secret')->value('value');
        $this->assertStringStartsWith('enc:', $raw);
        $this->assertStringNotContainsString('rahasia', $raw);

        // Enkripsi tanpa passphrase ditolak
        $this->put(route('backup-auto.settings.update'), [
            'backup_auto_frequency' => 'daily', 'backup_auto_time' => '03:15', 'backup_auto_weekday' => '0',
            'backup_keep_daily' => '5', 'backup_keep_weekly' => '2', 'backup_keep_monthly' => '1', 'backup_encrypt_enabled' => '1',
        ])->assertRedirect()->assertSessionHas('error');
        $this->assertSame('0', BackupAuto::raw('backup_encrypt_enabled'));

        // Role dengan izin lihat saja: halaman OK, unduh ditolak, aksi tulis ditolak
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->user('Staf Backup Uji ' . uniqid(), ['backup-auto.index']));
        $this->get(route('backup-auto.index'))->assertOk()->assertDontSee(route('backup-auto.download', $run->id));
        $this->get(route('backup-auto.download', $run->id))->assertRedirect(route('dashboard'));
        $this->delete(route('backup-auto.destroy', $run->id))->assertRedirect();
        $this->assertNotNull(DB::connection(self::CONN)->table(BackupAuto::TABLE)->where('id', $run->id)->value('file_path'));

        // User perusahaan B tidak bisa mengunduh backup perusahaan A
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->user('Staf Backup B ' . uniqid(), ['backup-auto.index', 'backup-auto.download'], 2));
        $this->get(route('backup-auto.download', $run->id))->assertNotFound();

        // Tanpa izin sama sekali
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->user('Staf Tanpa Izin Backup ' . uniqid()));
        $this->get(route('backup-auto.index'))->assertRedirect(route('dashboard'));
    }
}

/** WhatsappService tiruan: catat pesan, tanpa HTTP. */
class FakeBackupWhatsapp extends WhatsappService
{
    public array $sent = [];

    public function send(string $phone, string $message, ?\App\Models\WhatsappGateway $gateway = null, string $notificationType = '', array $vars = [], array $buttons = [], string $image = '', string $footer = '', bool $useButtonEndpoint = false): bool
    {
        $this->sent[] = ['phone' => $phone, 'message' => $message];
        return true;
    }
}
