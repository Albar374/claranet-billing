<?php

namespace Tests\Feature;

use App\AppModules\Booking\BookingModule;
use App\AppModules\Booking\TkBookingModule;
use App\AppModules\Registry;
use App\Models\InstallationRequest;
use App\Models\Setting;
use App\Models\StaffNotification;
use App\Models\User;
use App\Support\Features\Booking\Booking;
use App\Support\Features\Booking\BookingClosedDate;
use App\Support\Features\Booking\BookingException;
use App\Support\Features\Booking\BookingSlot;
use App\Support\Features\Booking\InstallBooking;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * BOOKING JADWAL PEMASANGAN — engine & admin: slot tersedia (lead days, kuota, tanggal tutup, slot area mengalahkan umum),
 * reserve (penuh, satu jadwal aktif per request), reschedule (batas jumlah & jam untuk pelanggan, admin bebas), batal,
 * selesai / tidak hadir, notifikasi teknisi, token self-service, halaman admin + izin, portal teknisi, modul aplikasi staf,
 * saklar mati. "Sekarang" dipatok Senin 2026-12-07 07:00.
 */
class BookingTest extends IntegrasiTestCase
{
    private const CONN = 'mysql';
    private static bool $tablesReady = false;

    /** Tabel fitur dibuat SEBELUM transaksi tes dimulai (DDL MySQL = implicit commit). Booking dipin ke DB A. */
    public function createApplication()
    {
        $app = parent::createApplication();
        if (!self::$tablesReady) {
            $file = $app->databasePath('migrations/2026_12_01_130000_create_install_booking_tables.php');
            $original = DB::getDefaultConnection();
            foreach (['mysql', 'mysql_b'] as $conn) {
                DB::setDefaultConnection($conn);
                try { (require $file)->up(); } catch (\Throwable) { /* tes di-skip di setUp */ }
                DB::setDefaultConnection($original);
            }
            self::$tablesReady = true;
        }
        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        if (!InstallBooking::ready(self::CONN)) $this->markTestSkipped('Migration Jadwal Pemasangan belum dijalankan.');
        Http::fake(['*' => Http::response(['success' => true], 200)]);
        Carbon::setTestNow(Carbon::parse('2026-12-07 07:00:00', config('app.timezone')));
        foreach ([
            'booking_enabled' => '1', 'booking_lead_days' => '1', 'booking_window_days' => '14', 'booking_max_reschedule' => '2',
            'booking_reschedule_min_hours' => '12', 'booking_zone_radius_m' => '1500', 'booking_notify_technician' => '1',
            'whatsapp_enabled' => '0',
        ] as $k => $v) {
            Setting::set($k, $v);
        }
        InstallBooking::flushCache();
        Registry::flush();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Registry::flush();
        parent::tearDown();
    }

    // ── Fixture ──────────────────────────────────────────────────────────────

    private function user(string $roleName = 'Administrator', array $perms = []): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $r = Role::on(self::CONN)->firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
        foreach ($perms as $p) {
            $r->givePermissionTo(Permission::on(self::CONN)->firstOrCreate(['name' => $p, 'guard_name' => 'web']));
        }
        $id = DB::connection(self::CONN)->table('users')->insertGetId([
            'name' => 'Staf Booking ' . substr(uniqid(), -5), 'email' => 'bkg_' . uniqid('', true) . '@tes.local', 'password' => bcrypt('x'),
            'is_active' => 1, 'company_id' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $u = User::on(self::CONN)->findOrFail($id);
        $u->assignRole($r);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        return $u;
    }

    private function teknisi(): User
    {
        return $this->user('Teknisi');
    }

    private function request(array $attrs = []): InstallationRequest
    {
        return InstallationRequest::create(array_merge([
            'name'     => 'Calon Booking ' . substr(uniqid(), -5),
            'address'  => 'Jl. Uji Jadwal No. 1',
            'whatsapp' => '0812' . random_int(10000000, 99999999),
            'status'   => 'pending',
        ], $attrs));
    }

    /** Slot umum untuk hari ISO $weekday (1=Senin). */
    private function slot(int $weekday = 2, int $quota = 2, string $start = '08:00', string $end = '10:00', array $attrs = []): BookingSlot
    {
        return InstallBooking::saveSlot(array_merge([
            'weekday' => $weekday, 'start_time' => $start, 'end_time' => $end, 'quota' => $quota, 'is_active' => true,
        ], $attrs));
    }

    private function bookingNotifs(User $u): int
    {
        return StaffNotification::where('user_id', $u->id)->where('type', InstallBooking::STAFF_NOTIF_TYPE)->count();
    }

    // ── Slot tersedia & kuota ────────────────────────────────────────────────

    public function test_slot_tersedia_lead_days_label_dan_kuota(): void
    {
        $tue = $this->slot(2, 2);                       // Selasa 08:00–10:00 kuota 2
        $this->slot(1, 5, '13:00', '15:00');             // Senin — hari ini (H+0) & lewat lead days

        $rows = InstallBooking::availableSlots(null, null, null, Carbon::now(), 14);
        $this->assertNotEmpty($rows);
        $this->assertSame('2026-12-08', $rows[0]['date']);   // Senin 7 Des dilewati (lead 1 hari)
        $this->assertSame($tue->id, $rows[0]['slot_id']);
        $this->assertSame('08:00', $rows[0]['start']);
        $this->assertSame('10:00', $rows[0]['end']);
        $this->assertSame('Selasa, 8 Des 2026 · 08:00–10:00', $rows[0]['label']);
        $this->assertSame(2, $rows[0]['remaining']);
        $this->assertNotContains('2026-12-07', array_column($rows, 'date'));
        // 14 hari mulai 8 Des (s.d. 21 Des): Selasa 8 & 15, Senin 14 & 21.
        $this->assertSame(['2026-12-08', '2026-12-14', '2026-12-15', '2026-12-21'], array_values(array_unique(array_column($rows, 'date'))));

        $a = InstallBooking::reserve($this->request(), '2026-12-08', $tue->id);
        $this->assertSame('booked', $a->status);
        $this->assertSame(40, strlen($a->token));
        $this->assertSame('online', $a->source);
        $this->assertSame(1, $this->remainingFor('2026-12-08', $tue->id));

        InstallBooking::reserve($this->request(), '2026-12-08', $tue->id);
        $this->assertNull($this->remainingFor('2026-12-08', $tue->id)); // penuh → tidak ditawarkan

        try {
            InstallBooking::reserve($this->request(), '2026-12-08', $tue->id);
            $this->fail('Slot penuh harus ditolak.');
        } catch (BookingException $e) {
            $this->assertStringContainsString('penuh', $e->getMessage());
        }
        $this->assertSame(2, Booking::where('slot_id', $tue->id)->whereDate('booking_date', '2026-12-08')->count());

        // Batal → kuota kembali.
        InstallBooking::cancel($a, 'customer', 'Tidak jadi');
        $this->assertSame('cancelled', $a->fresh()->status);
        $this->assertSame(1, $this->remainingFor('2026-12-08', $tue->id));
    }

    private function remainingFor(string $date, int $slotId): ?int
    {
        foreach (InstallBooking::availableSlots(null, null, null, Carbon::now(), 14) as $r) {
            if ($r['date'] === $date && $r['slot_id'] === $slotId) return $r['remaining'];
        }
        return null;
    }

    public function test_reserve_menolak_tanggal_salah_lead_dan_jadwal_ganda(): void
    {
        $tue = $this->slot(2, 3);
        $mon = $this->slot(1, 3, '13:00', '15:00');
        $req = $this->request();

        foreach ([
            ['2026-12-09', $tue->id, 'hanya tersedia hari Selasa'],   // Rabu
            ['2026-12-07', $mon->id, 'paling cepat'],                 // hari ini, online lead 1
            ['2026-12-01', $tue->id, 'sudah lewat'],
            ['bukan-tanggal', $tue->id, 'tidak valid'],
        ] as [$date, $slotId, $msg]) {
            try {
                InstallBooking::reserve($req, $date, $slotId);
                $this->fail("Harus ditolak: {$date}");
            } catch (BookingException $e) {
                $this->assertStringContainsString($msg, $e->getMessage());
            }
        }

        // Admin boleh hari ini (lead 0) selama slot belum mulai.
        $b = InstallBooking::reserve($req, '2026-12-07', $mon->id, 'admin');
        $this->assertSame('admin', $b->source);

        try {
            InstallBooking::reserve($req, '2026-12-08', $tue->id);
            $this->fail('Request dengan jadwal aktif tidak boleh booking lagi.');
        } catch (BookingException $e) {
            $this->assertStringContainsString('sudah punya jadwal', $e->getMessage());
        }

        $this->assertSame($b->id, InstallBooking::findByToken($b->token)?->id);
        $this->assertNull(InstallBooking::findByToken(str_repeat('x', 40)));
        $this->assertNull(InstallBooking::findByToken('pendek'));
        $this->assertStringContainsString($b->token, InstallBooking::selfServiceUrl($b));
        $this->assertSame($b->id, InstallBooking::activeFor($req)?->id);
    }

    public function test_tanggal_tutup_umum_dan_per_area(): void
    {
        $tue = $this->slot(2, 3);
        $zoneId = (int) DB::connection(self::CONN)->table('zones')->insertGetId([
            'name' => 'Area Uji Booking ' . substr(uniqid(), -4), 'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        InstallBooking::addClosedDate('2026-12-08', null, 'Libur nasional');
        $dates = array_column(InstallBooking::availableSlots(null, null, null, Carbon::now(), 14), 'date');
        $this->assertNotContains('2026-12-08', $dates);
        $this->assertContains('2026-12-15', $dates);
        try {
            InstallBooking::reserve($this->request(), '2026-12-08', $tue->id);
            $this->fail('Tanggal tutup harus ditolak.');
        } catch (BookingException $e) {
            $this->assertStringContainsString('tutup', $e->getMessage());
        }

        // Tutup khusus area: area lain tetap buka.
        InstallBooking::addClosedDate('2026-12-15', $zoneId, 'Perbaikan jaringan');
        $this->assertNotContains('2026-12-15', array_column(InstallBooking::availableSlots(null, null, $zoneId, Carbon::now(), 14), 'date'));
        $this->assertContains('2026-12-15', array_column(InstallBooking::availableSlots(null, null, null, Carbon::now(), 14), 'date'));
        // Idempoten: tanggal + area yang sama tidak dobel.
        InstallBooking::addClosedDate('2026-12-15', $zoneId, null);
        $this->assertSame(1, BookingClosedDate::whereDate('date', '2026-12-15')->where('zone_id', $zoneId)->count());

        // Slot khusus area mengalahkan slot umum.
        $zoneSlot = $this->slot(3, 1, '09:00', '11:00', ['zone_id' => $zoneId]);
        $zoneRows = InstallBooking::availableSlots(null, null, $zoneId, Carbon::now(), 14);
        $this->assertSame([$zoneSlot->id], array_values(array_unique(array_column($zoneRows, 'slot_id'))));
        $this->assertNotContains($zoneSlot->id, array_column(InstallBooking::availableSlots(null, null, null, Carbon::now(), 14), 'slot_id'));
    }

    // ── Ubah jadwal ──────────────────────────────────────────────────────────

    public function test_batas_ubah_jadwal_pelanggan_dan_admin_bebas(): void
    {
        $tue = $this->slot(2, 3);
        $wed = $this->slot(3, 3, '13:00', '15:00');
        $b = InstallBooking::reserve($this->request(), '2026-12-08', $tue->id);

        try {
            InstallBooking::reschedule($b, '2026-12-08', $tue->id);
            $this->fail('Jadwal sama harus ditolak.');
        } catch (BookingException $e) {
            $this->assertStringContainsString('sama', $e->getMessage());
        }

        $b = InstallBooking::reschedule($b, '2026-12-09', $wed->id);
        $this->assertSame('rescheduled', $b->status);
        $this->assertSame(1, $b->reschedule_count);
        $this->assertSame('13:00', $b->start_time);
        $this->assertSame('2026-12-09', $b->fresh()->booking_date->toDateString());
        $this->assertSame('customer', $b->rescheduled_by);

        $b = InstallBooking::reschedule($b, '2026-12-15', $tue->id);
        $this->assertSame(2, $b->reschedule_count);
        try {
            InstallBooking::reschedule($b, '2026-12-16', $wed->id);
            $this->fail('Batas ubah jadwal pelanggan harus berlaku.');
        } catch (BookingException $e) {
            $this->assertStringContainsString('maksimal 2', $e->getMessage());
        }

        // Admin/staf tidak dibatasi jumlah.
        $b = InstallBooking::reschedule($b, '2026-12-16', $wed->id, 'staf:Admin Uji');
        $this->assertSame(3, $b->reschedule_count);
        $this->assertSame('staf:Admin Uji', $b->rescheduled_by);
    }

    public function test_ubah_jadwal_ditolak_mendekati_kunjungan(): void
    {
        $mon = $this->slot(1, 3, '15:00', '17:00');   // hari ini 15:00 = 8 jam lagi
        $tue = $this->slot(2, 3);
        $b = InstallBooking::reserve($this->request(), '2026-12-07', $mon->id, 'admin');

        try {
            InstallBooking::reschedule($b, '2026-12-08', $tue->id, 'customer');
            $this->fail('Kurang dari 12 jam harus ditolak.');
        } catch (BookingException $e) {
            $this->assertStringContainsString('12 jam', $e->getMessage());
        }
        Setting::set('booking_reschedule_min_hours', '6');
        $this->assertSame('rescheduled', InstallBooking::reschedule($b, '2026-12-08', $tue->id, 'customer')->status);

        // Booking tertutup tidak bisa diubah / dibatalkan lagi.
        InstallBooking::markDone($b->fresh());
        try {
            InstallBooking::cancel($b->fresh(), 'customer');
            $this->fail('Booking selesai tidak bisa dibatalkan.');
        } catch (BookingException) {
            $this->assertSame('done', $b->fresh()->status);
        }
    }

    public function test_kuota_ubah_jadwal_ke_slot_penuh(): void
    {
        $tue = $this->slot(2, 1);
        $wed = $this->slot(3, 1, '13:00', '15:00');
        InstallBooking::reserve($this->request(), '2026-12-09', $wed->id);
        $b = InstallBooking::reserve($this->request(), '2026-12-08', $tue->id);
        try {
            InstallBooking::reschedule($b, '2026-12-09', $wed->id);
            $this->fail('Pindah ke slot penuh harus ditolak.');
        } catch (BookingException $e) {
            $this->assertStringContainsString('penuh', $e->getMessage());
        }
        $this->assertSame(0, (int) $b->fresh()->reschedule_count);
    }

    // ── Penugasan & notifikasi ───────────────────────────────────────────────

    public function test_penugasan_default_slot_notifikasi_dan_tutup(): void
    {
        $tek = $this->teknisi();
        $other = $this->teknisi();
        $tue = $this->slot(2, 3, '08:00', '10:00', ['assigned_user_id' => $tek->id]);
        $wed = $this->slot(3, 3, '08:00', '10:00', ['assigned_user_id' => $other->id]);

        $b = InstallBooking::reserve($this->request(), '2026-12-08', $tue->id);
        $this->assertSame($tek->id, $b->assigned_user_id);
        $this->assertSame(1, $this->bookingNotifs($tek));

        // Penugasan masih default slot → ikut slot baru saat pindah.
        $b = InstallBooking::reschedule($b, '2026-12-09', $wed->id);
        $this->assertSame($other->id, $b->assigned_user_id);
        $this->assertSame(1, $this->bookingNotifs($other));

        // Penugasan manual dipertahankan saat pindah slot.
        InstallBooking::assign($b, $tek->id, null);
        $this->assertSame(2, $this->bookingNotifs($tek));
        $b = InstallBooking::reschedule($b, '2026-12-08', $tue->id, 'staf:x');
        $this->assertSame($tek->id, $b->assigned_user_id);
        $this->assertSame(3, $this->bookingNotifs($tek));

        $this->assertTrue(InstallBooking::isAssigned($tek, $b));
        $this->assertFalse(InstallBooking::isAssigned($other, $b));

        InstallBooking::markNoShow($b, null, 'Rumah kosong');
        $this->assertSame('no_show', $b->fresh()->status);
        $this->assertStringContainsString('Rumah kosong', (string) $b->fresh()->notes);

        Setting::set('booking_notify_technician', '0');
        $before = $this->bookingNotifs($tek);
        InstallBooking::reserve($this->request(), '2026-12-08', $tue->id);
        $this->assertSame($before, $this->bookingNotifs($tek));
    }

    // ── Saklar ───────────────────────────────────────────────────────────────

    public function test_saklar_mati(): void
    {
        $tue = $this->slot(2, 3);
        $b = InstallBooking::reserve($this->request(), '2026-12-08', $tue->id);
        Setting::set('booking_enabled', '0');

        $this->assertFalse(InstallBooking::enabled());
        $this->assertSame([], InstallBooking::availableSlots(null, null, null, Carbon::now(), 14));
        foreach ([
            fn () => InstallBooking::reschedule($b, '2026-12-15', $tue->id, 'customer'),
            fn () => InstallBooking::cancel($b, 'customer'),
            fn () => InstallBooking::reserve($this->request(), '2026-12-08', $tue->id, 'online'),
        ] as $i => $fn) {
            try {
                $fn();
                $this->fail("Aksi pelanggan #{$i} harus ditolak saat fitur mati.");
            } catch (BookingException) {
                // ok
            }
        }
        // Staf tetap bisa mengelola booking yang ada.
        $this->assertSame('rescheduled', InstallBooking::reschedule($b, '2026-12-15', $tue->id, 'staf:x')->status);
        InstallBooking::cancel($b, 'staf:x', 'Dibatalkan admin');
        $this->assertSame('cancelled', $b->fresh()->status);
    }

    // ── Halaman web & izin ───────────────────────────────────────────────────

    public function test_halaman_admin_dan_izin(): void
    {
        $admin = $this->user();
        $tek = $this->teknisi();
        $this->actingAs($admin);

        $this->post(route('booking.slots.store'), [
            'weekday' => [2, 4], 'start_time' => '09:00', 'end_time' => '11:00', 'quota' => 2, 'is_active' => '1',
            'assigned_user_id' => $tek->id,
        ])->assertRedirect(route('booking.slots'));
        $this->assertSame(2, BookingSlot::where('start_time', '09:00')->count());
        $slot = BookingSlot::where('start_time', '09:00')->where('weekday', 2)->firstOrFail();
        $this->post(route('booking.slots.store'), ['weekday' => [2], 'start_time' => '11:00', 'end_time' => '10:00', 'quota' => 1])
            ->assertSessionHas('error');

        $this->get(route('booking.slots'))->assertOk()->assertSee('09:00–11:00');
        $this->get(route('booking.slots', ['edit' => $slot->id]))->assertOk();
        $this->put(route('booking.slots.update', $slot->id), [
            'weekday' => [2], 'start_time' => '09:00', 'end_time' => '11:00', 'quota' => 3, 'is_active' => '1', 'assigned_user_id' => $tek->id,
        ])->assertRedirect(route('booking.slots'));
        $this->assertSame(3, $slot->fresh()->quota);

        $this->post(route('booking.closed.store'), ['date' => '2026-12-24', 'date_to' => '2026-12-25', 'reason' => 'Natal'])
            ->assertRedirect(route('booking.slots'));
        $this->assertSame(2, BookingClosedDate::whereIn('date', ['2026-12-24', '2026-12-25'])->count());

        $this->post(route('booking.settings.update'), [
            'booking_enabled' => '1', 'booking_lead_days' => '2', 'booking_window_days' => '21', 'booking_max_reschedule' => '1',
            'booking_reschedule_min_hours' => '24', 'booking_zone_radius_m' => '2000', 'booking_notify_technician' => '1',
        ])->assertSessionHas('success');
        $this->assertSame(2, InstallBooking::leadDays());
        $this->assertSame(21, InstallBooking::windowDays());
        $this->assertSame(1, InstallBooking::maxReschedule());

        // Booking manual dari detail request.
        $req = $this->request(['name' => 'Pelanggan Manual Uji']);
        $this->get(route('installation-requests.show', $req->id))->assertOk()->assertSee('Jadwal Pemasangan');
        $this->post(route('booking.reserve.store', $req->id), ['slot' => '2026-12-08|' . $slot->id])->assertSessionHas('success');
        $b = Booking::where('installation_request_id', $req->id)->firstOrFail();
        $this->assertSame('admin', $b->source);
        $this->assertSame($admin->id, (int) $b->created_by);
        $this->assertSame($tek->id, $b->assigned_user_id);

        $this->get(route('booking.index', ['date' => '2026-12-08']))->assertOk()->assertSee('Pelanggan Manual Uji');
        $this->get(route('booking.index', ['view' => 'week', 'date' => '2026-12-08']))->assertOk()->assertSee('Pelanggan Manual');
        $this->get(route('booking.show', $b->id))->assertOk()->assertSee('Pelanggan Manual Uji')->assertSee('Ubah Jadwal');

        $thu = BookingSlot::where('start_time', '09:00')->where('weekday', 4)->firstOrFail();
        $this->post(route('booking.reschedule.update', $b->id), ['slot' => '2026-12-10|' . $thu->id])->assertSessionHas('success');
        $this->assertSame('2026-12-10', $b->fresh()->booking_date->toDateString());
        $this->post(route('booking.assign.update', $b->id), ['assigned_role' => 'Teknisi'])->assertSessionHas('success');
        $this->assertSame('Teknisi', $b->fresh()->assigned_role);
        $this->post(route('booking.done.update', $b->id))->assertSessionHas('success');
        $this->assertSame('done', $b->fresh()->status);
        $this->post(route('booking.cancel.update', $b->id), ['reason' => 'x'])->assertSessionHas('error');

        // Slot terpakai → dinonaktifkan, bukan dihapus.
        $this->delete(route('booking.slots.destroy', $thu->id))->assertRedirect(route('booking.slots'));
        $this->assertFalse((bool) $thu->fresh()->is_active);

        // Lihat saja: halaman boleh, tulis ditolak.
        $viewer = $this->user('Staf Lihat Booking ' . substr(uniqid(), -4), ['booking.index']);
        $this->actingAs($viewer);
        $this->get(route('booking.index'))->assertOk();
        $this->post(route('booking.slots.store'), ['weekday' => [5], 'start_time' => '07:00', 'end_time' => '08:00', 'quota' => 1])->assertRedirect();
        $this->assertSame(0, BookingSlot::where('start_time', '07:00')->count());

        $this->actingAs($this->user('Staf Tanpa Izin Booking ' . substr(uniqid(), -4)));
        $this->get(route('booking.index'))->assertRedirect(route('dashboard'));
    }

    public function test_portal_teknisi_dan_modul_aplikasi(): void
    {
        $tek = $this->teknisi();
        $other = $this->teknisi();
        $tue = $this->slot(2, 5);
        $mine = InstallBooking::reserve($this->request(['name' => 'Jadwal Saya Uji']), '2026-12-08', $tue->id);
        InstallBooking::assign($mine, $tek->id, null);
        $notMine = InstallBooking::reserve($this->request(['name' => 'Jadwal Orang Lain']), '2026-12-08', $tue->id);
        InstallBooking::assign($notMine, $other->id, null);

        $this->actingAs($tek);
        $this->get(route('teknisi.booking.index', ['date' => '2026-12-08']))->assertOk()
            ->assertSee('Jadwal Saya Uji')->assertDontSee('Jadwal Orang Lain');
        $this->post(route('teknisi.booking.done', $notMine->id))->assertSessionHas('error');
        $this->assertSame('booked', $notMine->fresh()->status);

        $map = Registry::map();
        $this->assertSame(BookingModule::class, $map['jadwal-pemasangan'] ?? null);
        $this->assertSame(TkBookingModule::class, $map['tk-jadwal-pasang'] ?? null);

        $req = Request::create('/api/staff/m/tk-jadwal-pasang', 'GET', ['f' => ['date' => '2026-12-08']]);
        $m = Registry::get('tk-jadwal-pasang');
        $m->bind($tek, $req);
        $this->assertTrue($m->canView($tek));
        $ids = $m->query($tek, $req)->pluck('install_bookings.id')->map(fn ($v) => (int) $v)->all();
        $this->assertSame([$mine->id], $ids);
        $row = $m->row($m->query($tek, $req)->whereKey($mine->id)->firstOrFail());
        $this->assertStringContainsString('Jadwal Saya Uji', $row['title']);
        $this->assertSame('teknisi.booking.done', $m->action('selesai')->routeName());
        $this->assertIsArray($m->detailFields());

        $admin = $this->user();
        $am = Registry::get('jadwal-pemasangan');
        $am->bind($admin, $req);
        $this->assertTrue($am->canView($admin));
        $this->assertSame(2, $am->query($admin, $req)->count());
        $this->assertSame('booking.no-show.update', $am->action('tidak-hadir')->routeName());
        $this->assertSame('booking.done.update', $am->action('selesai')->routeName());

        $this->post(route('teknisi.booking.done', $mine->id))->assertSessionHas('success');
        $this->assertSame('done', $mine->fresh()->status);

        Setting::set('booking_enabled', '0');
        $this->assertFalse((new TkBookingModule())->canView($tek));
        $this->assertFalse((new BookingModule())->canView($admin));
        $this->get(route('teknisi.booking.index'))->assertRedirect(route('teknisi.dashboard'));
    }
}
