<?php

namespace Tests\Feature;

use App\Models\InstallationRequest;
use App\Models\Setting;
use App\Services\Signup\SignupService;
use App\Services\WhatsappService;
use App\Support\Features\Booking\Booking;
use App\Support\Features\Booking\BookingNotifier;
use App\Support\Features\Booking\BookingSlot;
use App\Support\Features\Booking\InstallBooking;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Feature\Integrasi\IntegrasiTestCase;

/**
 * BOOKING JADWAL PEMASANGAN — sisi pelanggan: slot JSON publik, pilih slot di /daftar, halaman self-service
 * /jadwal-pasang/{token} (lihat / ubah / batal), kartu di halaman status, WA konfirmasi & pengingat H-1 idempoten,
 * dan semuanya tidak terlihat saat booking_enabled = 0. WA lewat FakeBookingWhatsapp. Data di-rollback per tes.
 */
class BookingPublicTest extends IntegrasiTestCase
{
    private static bool $tablesReady = false;

    private FakeBookingWhatsapp $wa;

    /** Tabel dibuat SEBELUM transaksi tes (DDL MySQL = implicit commit). Booking dipin ke DB A. */
    public function createApplication()
    {
        $app = parent::createApplication();
        if (!self::$tablesReady) {
            $files = array_merge(
                glob($app->databasePath('migrations/2026_11_23_120000_add_tracking_to_installation_requests.php')) ?: [],
                glob($app->databasePath('migrations/2026_12_01_130000_create_install_booking_tables.php')) ?: [],
                glob($app->databasePath('migrations/2026_12_01_140000_create_install_booking_notices_table.php')) ?: [],
            );
            $original = DB::getDefaultConnection();
            try {
                DB::setDefaultConnection('mysql');
                foreach ($files as $f) {
                    try { (require $f)->up(); } catch (\Throwable) { /* di-skip di setUp */ }
                }
            } finally {
                DB::setDefaultConnection($original);
            }
            self::$tablesReady = true;
        }
        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        SignupService::resetCache();
        if (!InstallBooking::ready() || !Schema::connection('mysql')->hasTable(BookingNotifier::NOTICE_TABLE)
            || !Schema::connection('mysql')->hasColumn('installation_requests', 'track_token')) {
            $this->markTestSkipped('Migrasi booking / tracking belum dijalankan.');
        }
        foreach ([
            'signup_enabled' => '1', 'booking_enabled' => '1', 'booking_lead_days' => '1', 'booking_window_days' => '14',
            'booking_max_reschedule' => '2', 'booking_reschedule_min_hours' => '12', 'booking_require_coverage' => '0',
            'booking_wa_enabled' => '1', 'booking_remind_hour' => '0', 'booking_notify_technician' => '0',
            'whatsapp_enabled' => '0', 'booking_wa_booked' => '', 'booking_wa_reminder' => '',
        ] as $k => $v) {
            Setting::set($k, $v);
        }
        $this->wa = new FakeBookingWhatsapp();
        $this->instance(WhatsappService::class, $this->wa);
    }

    // ── Fixture ──────────────────────────────────────────────────────────────

    /** Pesan WA tipe booking saja (abaikan notifikasi lain yang mungkin ikut terkirim). */
    private function sentBooking(): array
    {
        return array_values(array_filter($this->wa->sent, fn ($m) => $m['type'] === BookingNotifier::WA_TYPE));
    }

    private function day(int $plus): Carbon
    {
        return Carbon::now(config('app.timezone'))->startOfDay()->addDays($plus);
    }

    private function slotFor(Carbon $date, int $quota = 2, string $start = '10:00', string $end = '12:00'): BookingSlot
    {
        return BookingSlot::create([
            'weekday' => $date->dayOfWeekIso, 'start_time' => $start, 'end_time' => $end, 'quota' => $quota, 'is_active' => true,
        ]);
    }

    private function request(array $override = []): InstallationRequest
    {
        return InstallationRequest::create(array_merge([
            'name'     => 'Budi Rahasia Santoso',
            'address'  => 'Jl. Alamat Rahasia No. 99',
            'whatsapp' => '62812' . random_int(10000000, 99999999),
            'nik'      => '3201' . random_int(100000000000, 999999999999),
            'email'    => 'bk' . random_int(1000, 9999) . '@contoh.test',
            'maps_pin' => '-6.200000,106.816666',
            'status'   => 'pending',
            'track_token' => Str::random(40),
        ], $override));
    }

    private function signupPayload(array $override = []): array
    {
        return array_merge([
            'name'           => 'Calon Booking Uji',
            'address'        => 'Jl. Uji Booking No. 7',
            'whatsapp'       => '0812' . random_int(10000000, 99999999),
            'nik'            => '3201' . random_int(100000000000, 999999999999),
            'email'          => 'bk' . random_int(1000, 9999) . '@contoh.test',
            'maps_pin'       => '-6.200000,106.816666',
            'captcha_answer' => 5,
            'website'        => '',
        ], $override);
    }

    // ── Saklar mati → tidak terlihat ─────────────────────────────────────────

    public function test_saklar_mati_semua_tidak_terlihat(): void
    {
        $d = $this->day(3);
        $slot = $this->slotFor($d);
        $req = $this->request();
        $b = InstallBooking::reserve($req, $d->toDateString(), $slot->id, 'online');

        Setting::set('booking_enabled', '0');

        $this->getJson(route('booking.public.slots', ['lat' => -6.2, 'lng' => 106.8]))->assertNotFound();
        $this->get(route('booking.public.show', $b->token))->assertNotFound();
        $this->get(route('booking.public.pick', $req->track_token))->assertNotFound();
        $this->get(route('signup.form'))->assertOk()->assertDontSee('bk-signup', false);
        $this->get(route('signup.status', $req->track_token))->assertOk()->assertDontSee('bk-status-card', false);

        // Pendaftaran tetap jalan, field booking diabaikan.
        $res = $this->withSession(['req_captcha_a' => 2, 'req_captcha_b' => 3])->postJson(route('signup.store'),
            $this->signupPayload(['booking_date' => $d->toDateString(), 'booking_slot_id' => $slot->id]))->assertOk();
        $this->assertTrue($res->json('success'));
        $this->assertArrayNotHasKey('booking', $res->json());
        $this->assertArrayNotHasKey('booking_error', $res->json());
    }

    // ── Slot JSON publik ─────────────────────────────────────────────────────

    public function test_slot_json_hanya_kunci_aman_dan_hormati_lead_days(): void
    {
        $this->slotFor($this->day(0), 3, '23:58', '23:59'); // hari ini → tidak boleh muncul (lead 1 hari)
        $s = $this->slotFor($this->day(2), 3);
        $other = $this->request();
        InstallBooking::reserve($other, $this->day(2)->toDateString(), $s->id, 'online');

        $res = $this->getJson(route('booking.public.slots', ['lat' => -6.2, 'lng' => 106.816666]))->assertOk();
        $days = $res->json('days');
        $this->assertNotEmpty($days);

        $dates = array_column($days, 'date');
        $this->assertNotContains($this->day(0)->toDateString(), $dates);
        $this->assertContains($this->day(2)->toDateString(), $dates);

        $first = collect($days)->firstWhere('date', $this->day(2)->toDateString())['slots'][0];
        $this->assertSame(2, $first['remaining']); // 3 kuota - 1 booking orang lain
        $this->assertEqualsCanonicalizing(['date', 'slot_id', 'start', 'end', 'label', 'remaining', 'current', 'time'], array_keys($first));

        $raw = $res->getContent();
        $this->assertStringNotContainsString('Budi', $raw);
        $this->assertStringNotContainsString($other->whatsapp, $raw);

        $this->getJson(route('booking.public.slots'))->assertStatus(422);
    }

    // ── Pilih slot di /daftar ────────────────────────────────────────────────

    public function test_daftar_dengan_slot_membuat_booking(): void
    {
        $d = $this->day(3);
        $slot = $this->slotFor($d);

        $this->get(route('signup.form'))->assertOk()->assertSee('bk-signup', false);

        $res = $this->withSession(['req_captcha_a' => 2, 'req_captcha_b' => 3])->postJson(route('signup.store'),
            $this->signupPayload(['booking_date' => $d->toDateString(), 'booking_slot_id' => $slot->id]))->assertOk();

        $this->assertTrue($res->json('success'));
        $this->assertNotEmpty($res->json('booking'));
        $this->assertStringContainsString('/jadwal-pasang/', (string) $res->json('booking_url'));

        $req = InstallationRequest::latest('id')->first();
        $b = Booking::where('installation_request_id', $req->id)->first();
        $this->assertNotNull($b);
        $this->assertSame('booked', $b->status);
        $this->assertSame('online', $b->source);
    }

    public function test_daftar_slot_penuh_tetap_tersimpan_dengan_pesan(): void
    {
        $d = $this->day(3);
        $slot = $this->slotFor($d, 1);
        InstallBooking::reserve($this->request(), $d->toDateString(), $slot->id, 'online');

        $res = $this->withSession(['req_captcha_a' => 2, 'req_captcha_b' => 3])->postJson(route('signup.store'),
            $this->signupPayload(['booking_date' => $d->toDateString(), 'booking_slot_id' => $slot->id]))->assertOk();

        $this->assertTrue($res->json('success'));
        $this->assertArrayNotHasKey('booking', $res->json());
        $this->assertNotEmpty($res->json('booking_error'));
        $req = InstallationRequest::latest('id')->first();
        $this->assertFalse(Booking::where('installation_request_id', $req->id)->exists());
    }

    // ── Halaman self-service ─────────────────────────────────────────────────

    public function test_halaman_jadwal_tidak_membocorkan_data_dan_bisa_ubah_lalu_batal(): void
    {
        $d1 = $this->day(3);
        $d2 = $this->day(4);
        $s1 = $this->slotFor($d1);
        $s2 = $this->slotFor($d2, 2, '13:00', '15:00');
        $req = $this->request();
        $b = InstallBooking::reserve($req, $d1->toDateString(), $s1->id, 'online');

        $this->get(route('booking.public.show', $b->token))
            ->assertOk()
            ->assertSee('Jadwal Pemasangan')
            ->assertSee('#' . $req->id)
            ->assertSee('13:00')
            ->assertDontSee('Budi Rahasia Santoso')
            ->assertDontSee('Alamat Rahasia')
            ->assertDontSee($req->whatsapp)
            ->assertDontSee($req->nik);

        $this->post(route('booking.public.reschedule', $b->token), [
            'booking_date' => $d2->toDateString(), 'booking_slot_id' => $s2->id,
        ])->assertRedirect(route('booking.public.show', $b->token));
        $b->refresh();
        $this->assertSame('rescheduled', $b->status);
        $this->assertSame(1, (int) $b->reschedule_count);
        $this->assertSame($d2->toDateString(), $b->booking_date->toDateString());

        // Slot yang tidak ditawarkan (hari tidak cocok) ditolak, data tidak berubah.
        $this->from(route('booking.public.show', $b->token))->post(route('booking.public.reschedule', $b->token), [
            'booking_date' => $d1->copy()->addDay()->toDateString(), 'booking_slot_id' => $s1->id,
        ])->assertRedirect(route('booking.public.show', $b->token))->assertSessionHas('error');
        $this->assertSame(1, (int) $b->fresh()->reschedule_count);

        // Batal wajib konfirmasi.
        $this->post(route('booking.public.cancel', $b->token), ['reason' => 'Ke luar kota'])->assertSessionHasErrors('confirm');
        $this->assertSame('rescheduled', $b->fresh()->status);
        $this->post(route('booking.public.cancel', $b->token), ['reason' => 'Ke luar kota', 'confirm' => '1'])
            ->assertRedirect(route('booking.public.show', $b->token));
        $this->assertSame('cancelled', $b->fresh()->status);
        $this->assertSame('Ke luar kota', $b->fresh()->cancel_reason);

        $this->get(route('booking.public.show', $b->token))->assertOk()->assertDontSee('Simpan Jadwal Baru');
    }

    public function test_batas_ubah_jadwal_disembunyikan(): void
    {
        Setting::set('booking_max_reschedule', '0');
        $d = $this->day(3);
        $slot = $this->slotFor($d);
        $b = InstallBooking::reserve($this->request(), $d->toDateString(), $slot->id, 'online');

        $this->get(route('booking.public.show', $b->token))->assertOk()->assertDontSee('Simpan Jadwal Baru');
        $this->post(route('booking.public.reschedule', $b->token), [
            'booking_date' => $d->copy()->addDays(7)->toDateString(), 'booking_slot_id' => $slot->id,
        ])->assertSessionHas('error');
        $this->assertSame(0, (int) $b->fresh()->reschedule_count);
    }

    public function test_token_tidak_dikenal_404(): void
    {
        $this->get('/jadwal-pasang/' . Str::random(40))->assertNotFound();
        $this->get('/jadwal-pasang/pilih/' . Str::random(40))->assertNotFound();
    }

    // ── Halaman status + pilih jadwal belakangan ─────────────────────────────

    public function test_status_menampilkan_pilih_jadwal_lalu_link_jadwal(): void
    {
        $d = $this->day(3);
        $slot = $this->slotFor($d);
        $req = $this->request();

        $this->get(route('signup.status', $req->track_token))->assertOk()
            ->assertSee('bk-status-card', false)
            ->assertSee(route('booking.public.pick', $req->track_token), false);

        $this->get(route('booking.public.pick', $req->track_token))->assertOk()->assertSee('Pilih Jadwal Pemasangan');

        $res = $this->post(route('booking.public.pick.submit', $req->track_token), [
            'booking_date' => $d->toDateString(), 'booking_slot_id' => $slot->id,
        ]);
        $b = Booking::where('installation_request_id', $req->id)->first();
        $this->assertNotNull($b);
        $res->assertRedirect(route('booking.public.show', $b->token));

        $this->get(route('signup.status', $req->track_token))->assertOk()
            ->assertSee(route('booking.public.show', $b->token), false)
            ->assertSee('Lihat / Ubah Jadwal');

        // Request ditolak → tidak bisa memilih jadwal.
        $rej = $this->request(['status' => 'rejected']);
        $this->get(route('booking.public.pick', $rej->track_token))->assertRedirect(route('signup.status', $rej->track_token));
    }

    // ── WhatsApp ─────────────────────────────────────────────────────────────

    public function test_wa_konfirmasi_dan_pengingat_h1_idempoten(): void
    {
        Setting::set('whatsapp_enabled', '1');
        $tomorrow = $this->day(1);
        $slot = $this->slotFor($tomorrow, 2, '23:00', '23:59');
        $req = $this->request();
        $b = InstallBooking::reserve($req, $tomorrow->toDateString(), $slot->id, 'online');

        $this->assertCount(1, $this->sentBooking());
        $this->assertSame($req->whatsapp, $this->sentBooking()[0]['phone']);
        $this->assertStringContainsString(InstallBooking::selfServiceUrl($b), $this->sentBooking()[0]['message']);
        $this->assertStringContainsString('23:00', $this->sentBooking()[0]['message']);

        Artisan::call('booking:remind');
        $this->assertCount(2, $this->sentBooking());
        $this->assertStringContainsString('Pengingat', $this->sentBooking()[1]['message']);

        Artisan::call('booking:remind'); // idempoten
        $this->assertCount(2, $this->sentBooking());
        $this->assertSame(1, DB::connection('mysql')->table(BookingNotifier::NOTICE_TABLE)->where('booking_id', $b->id)->where('status', 'sent')->count());

        // Booking yang dibatalkan tidak diingatkan.
        $other = InstallBooking::reserve($this->request(), $tomorrow->toDateString(), $slot->id, 'online');
        InstallBooking::cancel($other, 'customer', null);
        $before = count($this->sentBooking());
        Artisan::call('booking:remind');
        $this->assertCount($before, $this->sentBooking());
    }

    public function test_template_wa_kustom_dan_wa_mati(): void
    {
        Setting::set('whatsapp_enabled', '1');
        Setting::set('booking_wa_booked', 'Jadwal {nama} pada {jadwal} #{nomor_request}');
        $d = $this->day(3);
        $slot = $this->slotFor($d);
        $req = $this->request(['name' => 'Sari']);
        InstallBooking::reserve($req, $d->toDateString(), $slot->id, 'online');
        $this->assertCount(1, $this->sentBooking());
        $this->assertStringStartsWith('Jadwal Sari pada ', $this->sentBooking()[0]['message']);
        $this->assertStringContainsString('##' . $req->id, $this->sentBooking()[0]['message']);

        Setting::set('booking_wa_enabled', '0');
        InstallBooking::reserve($this->request(), $d->toDateString(), $slot->id, 'online');
        $this->assertCount(1, $this->sentBooking());
    }
}

class FakeBookingWhatsapp extends WhatsappService
{
    public array $sent = [];

    public function send(string $phone, string $message, ?\App\Models\WhatsappGateway $gateway = null, string $notificationType = '', array $vars = [], array $buttons = [], string $image = '', string $footer = '', bool $useButtonEndpoint = false): bool
    {
        $this->sent[] = ['phone' => $phone, 'message' => $message, 'type' => $notificationType];
        return true;
    }
}
