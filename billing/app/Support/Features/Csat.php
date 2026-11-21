<?php

namespace App\Support\Features;

use App\Models\Customer;
use App\Models\CustomerNotification;
use App\Models\CustomerSurvey;
use App\Models\Setting;
use App\Models\Ticket;
use App\Services\CompanyContext;
use App\Services\WhatsappService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Survei Kepuasan Pelanggan — CSAT per tiket + NPS periodik.
 *
 *  - Tiket gangguan/pemasangan ditutup → baris customer_surveys (kind=csat) dibuat di DB tiket,
 *    link /survei/{token} dikirim via WA + notifikasi portal pelanggan.
 *  - Command survey:nps → sampel pelanggan aktif, kind=nps, 1x per periode (Y-m).
 *  - Rating < ambang (default 3) → GroupNotifier event `survey.low_rating`.
 */
class Csat
{
    public const ASPECTS = [
        'aspect_speed'        => 'Kecepatan penanganan',
        'aspect_friendliness' => 'Keramahan teknisi',
        'aspect_quality'      => 'Kualitas hasil / layanan',
    ];

    public const TYPE_LABELS = ['gangguan' => 'Gangguan', 'pemasangan' => 'Pemasangan'];

    public const DEFAULT_CSAT_TEMPLATE = "Halo {nama} 👋\n\nTiket {jenis} *{nomor_tiket}* telah selesai ditangani. Bagaimana pengalaman Anda dengan layanan kami?\n\nMohon luangkan 1 menit untuk memberi penilaian:\n{link}\n\nTerima kasih,\n{nama_isp}";

    public const DEFAULT_NPS_TEMPLATE = "Halo {nama} 👋\n\nSeberapa besar kemungkinan Anda merekomendasikan layanan internet {nama_isp} kepada teman atau keluarga?\n\nBeri nilai 0-10 di sini (1 menit):\n{link}\n\nTerima kasih atas masukan Anda 🙏";

    /** @var array<string,bool> */
    private static array $ready = [];

    // ── Pengaturan ─────────────────────────────────────────────────────────

    public static function settings(): array
    {
        $get = fn (string $k, $d) => (string) (setting($k, $d) ?? $d);
        return [
            'csat_enabled'       => $get('csat_enabled', '1') === '1',
            'csat_ticket_types'  => array_values(array_filter(array_map('trim', explode(',', $get('csat_ticket_types', 'gangguan,pemasangan'))))),
            'csat_send_wa'       => $get('csat_send_wa', '1') === '1',
            'csat_expire_days'   => max(1, (int) $get('csat_expire_days', '14')),
            'csat_low_threshold' => min(5, max(1, (int) $get('csat_low_threshold', '3'))),
            'csat_wa_template'   => $get('csat_wa_template', '') ?: self::DEFAULT_CSAT_TEMPLATE,
            'nps_enabled'        => $get('nps_enabled', '1') === '1',
            'nps_sample_size'    => max(1, (int) $get('nps_sample_size', '50')),
            'nps_wa_template'    => $get('nps_wa_template', '') ?: self::DEFAULT_NPS_TEMPLATE,
        ];
    }

    public static function saveSettings(array $data): void
    {
        $b = fn ($v) => !empty($v) ? '1' : '0';
        Setting::set('csat_enabled', $b($data['csat_enabled'] ?? null), 'CSAT aktif', 'boolean', 'csat');
        Setting::set('csat_ticket_types', implode(',', array_intersect((array) ($data['csat_ticket_types'] ?? []), array_keys(self::TYPE_LABELS))), 'CSAT jenis tiket', 'text', 'csat');
        Setting::set('csat_send_wa', $b($data['csat_send_wa'] ?? null), 'CSAT kirim WA', 'boolean', 'csat');
        Setting::set('csat_expire_days', (string) max(1, (int) ($data['csat_expire_days'] ?? 14)), 'CSAT masa berlaku link (hari)', 'number', 'csat');
        Setting::set('csat_low_threshold', (string) min(5, max(1, (int) ($data['csat_low_threshold'] ?? 3))), 'CSAT ambang rating rendah', 'number', 'csat');
        Setting::set('csat_wa_template', trim((string) ($data['csat_wa_template'] ?? '')), 'CSAT template WA', 'textarea', 'csat');
        Setting::set('nps_enabled', $b($data['nps_enabled'] ?? null), 'NPS aktif', 'boolean', 'csat');
        Setting::set('nps_sample_size', (string) max(1, (int) ($data['nps_sample_size'] ?? 50)), 'NPS jumlah sampel', 'number', 'csat');
        Setting::set('nps_wa_template', trim((string) ($data['nps_wa_template'] ?? '')), 'NPS template WA', 'textarea', 'csat');
    }

    public static function ready(?string $conn = null): bool
    {
        $conn = $conn ?: DB::getDefaultConnection();
        if (!isset(self::$ready[$conn])) {
            try {
                self::$ready[$conn] = Schema::connection($conn)->hasTable('customer_surveys');
            } catch (\Throwable) {
                self::$ready[$conn] = false;
            }
        }
        return self::$ready[$conn];
    }

    // ── CSAT: hook penutupan tiket ────────────────────────────────────────

    /** Dipanggil observer saat tiket berubah ke "closed". Tidak pernah melempar exception. */
    public static function onTicketClosed(Ticket $ticket): ?CustomerSurvey
    {
        try {
            $cfg = self::settings();
            if (!$cfg['csat_enabled'] || !in_array((string) $ticket->type, $cfg['csat_ticket_types'], true)) return null;

            $conn = $ticket->getConnectionName() ?: DB::getDefaultConnection();
            if (!self::ready($conn)) return null;
            if (CustomerSurvey::on($conn)->where('kind', 'csat')->where('ticket_id', $ticket->id)->exists()) return null;

            $customer = $ticket->customer_id ? Customer::on($conn)->find($ticket->customer_id) : null;
            $prospect = null;
            if (!$customer && $ticket->prospect_id) {
                try { $prospect = $ticket->prospect()->first(); } catch (\Throwable) {}
            }
            $phone = $customer?->whatsapp ?: ($prospect?->whatsapp ?? $prospect?->phone ?? null);
            if (!$customer && !$phone) return null;

            $techIds = [];
            try {
                $techIds = DB::connection($conn)->table('ticket_technicians')->where('ticket_id', $ticket->id)
                    ->pluck('user_id')->map(fn ($v) => (int) $v)->unique()->values()->all();
            } catch (\Throwable) {}

            $survey = CustomerSurvey::on($conn)->create([
                'kind'           => 'csat',
                'token'          => self::newToken(),
                'ticket_id'      => $ticket->id,
                'ticket_type'    => (string) $ticket->type,
                'customer_id'    => $customer?->id,
                'prospect_id'    => $ticket->prospect_id,
                'reseller_id'    => $ticket->reseller_id ?: $customer?->reseller_id,
                'technician_ids' => $techIds,
                'name'           => $customer?->name ?? $prospect?->name,
                'phone'          => $phone,
                'expires_at'     => now()->addDays($cfg['csat_expire_days']),
            ]);

            $id = $survey->id;
            $send = function () use ($conn, $id) {
                try {
                    $s = CustomerSurvey::on($conn)->find($id); // transaksi di-rollback → tidak terkirim
                    if ($s && !$s->sent_at) self::deliver($s);
                } catch (\Throwable $e) {
                    Log::warning('CSAT kirim survei gagal: ' . $e->getMessage());
                }
            };
            if (app()->runningInConsole()) $send(); else app()->terminating($send);

            return $survey;
        } catch (\Throwable $e) {
            Log::warning('CSAT onTicketClosed gagal: ' . $e->getMessage());
            return null;
        }
    }

    /** Kirim link survei: WA (bila diaktifkan & ada nomor) + notifikasi portal pelanggan. */
    public static function deliver(CustomerSurvey $s): void
    {
        $cfg  = self::settings();
        $conn = $s->getConnectionName() ?: DB::getDefaultConnection();
        $isp  = (string) setting('company_name', config('app.name'));
        $ticketNo = $s->ticket_id ? (string) DB::connection($conn)->table('tickets')->where('id', $s->ticket_id)->value('ticket_number') : '';

        $vars = [
            'nama'        => $s->name ?: 'Pelanggan',
            'nomor_tiket' => $ticketNo ?: '-',
            'jenis'       => self::TYPE_LABELS[$s->ticket_type] ?? '',
            'link'        => $s->publicUrl(),
            'nama_isp'    => $isp,
        ];
        $tpl = $s->isNps() ? $cfg['nps_wa_template'] : $cfg['csat_wa_template'];
        $msg = strtr($tpl, collect($vars)->mapWithKeys(fn ($v, $k) => ['{' . $k . '}' => (string) $v])->all());
        $msg = preg_replace('/ {2,}/', ' ', $msg);

        $waSent = false;
        if ($s->phone && ($s->isNps() || $cfg['csat_send_wa'])) {
            try {
                $waSent = app(WhatsappService::class)->send($s->phone, $msg, null, $s->isNps() ? 'survey_nps' : 'survey_csat');
            } catch (\Throwable $e) {
                Log::warning('CSAT WA gagal: ' . $e->getMessage());
            }
        }

        if ($s->customer_id) {
            try {
                CustomerNotification::on($conn)->create([
                    'customer_id' => $s->customer_id,
                    'type'        => 'survey',
                    'title'       => $s->isNps() ? 'Survei Kepuasan Layanan' : 'Bagaimana layanan kami?',
                    'body'        => $s->isNps()
                        ? 'Bantu kami jadi lebih baik — beri nilai 0-10 untuk layanan kami.'
                        : "Tiket {$ticketNo} telah selesai. Beri penilaian 1-5 bintang untuk penanganannya.",
                    'url'         => $s->publicUrl(),
                ]);
            } catch (\Throwable $e) {
                Log::warning('CSAT notifikasi portal gagal: ' . $e->getMessage());
            }
        }

        $s->forceFill(['sent_at' => now(), 'wa_sent' => $waSent])->save();
    }

    public static function newToken(): string
    {
        return Str::lower(Str::random(40));
    }

    /** Cari survei berdasar token di semua DB perusahaan. */
    public static function findByToken(string $token): ?CustomerSurvey
    {
        if (!preg_match('/^[a-z0-9]{20,64}$/', $token)) return null;
        foreach (app(CompanyContext::class)->allConnections() as $conn) {
            try {
                if (!config("database.connections.{$conn}") || !self::ready($conn)) continue;
                $s = CustomerSurvey::on($conn)->where('token', $token)->first();
                if ($s) return $s;
            } catch (\Throwable) {}
        }
        return null;
    }

    /** Simpan jawaban survei (sudah tervalidasi). */
    public static function submit(CustomerSurvey $s, array $data): void
    {
        if ($s->isNps()) {
            $s->nps_score = (int) $data['nps_score'];
        } else {
            $s->rating = (int) $data['rating'];
            foreach (array_keys(self::ASPECTS) as $a) {
                $s->{$a} = isset($data[$a]) && $data[$a] !== '' ? (int) $data[$a] : null;
            }
        }
        $s->comment      = trim((string) ($data['comment'] ?? '')) ?: null;
        $s->responded_at = now();
        $s->save();

        if (!$s->isNps() && $s->rating < self::settings()['csat_low_threshold']) {
            self::notifyLowRating($s);
        }
    }

    public static function notifyLowRating(CustomerSurvey $s): void
    {
        try {
            $conn   = $s->getConnectionName() ?: DB::getDefaultConnection();
            $ticket = $s->ticket_id ? Ticket::on($conn)->find($s->ticket_id) : null;
            $cust   = $s->customer_id ? Customer::on($conn)->find($s->customer_id) : null;
            $techs  = self::technicianNames((array) $s->technician_ids);
            $mitra  = '-';
            try { $mitra = $s->reseller_id ? (\App\Models\Reseller::on($conn)->whereKey($s->reseller_id)->value('name') ?: '-') : '-'; } catch (\Throwable) {}
            $aspek = collect(self::ASPECTS)->map(fn ($l, $k) => $s->{$k} ? "{$l}: {$s->{$k}}/5" : null)->filter()->implode(', ');

            \App\Services\GroupNotifier::notify('survey.low_rating', [
                'connection'   => $conn,
                'reseller_id'  => $s->reseller_id ? (int) $s->reseller_id : null,
                'zone_id'      => $cust?->zone_id ? (int) $cust->zone_id : null,
                'ticket_type'  => $s->ticket_type === 'pemasangan' ? 'pemasangan' : 'gangguan',
                'subject_type' => 'CustomerSurvey',
                'subject_id'   => (int) $s->id,
                'url'          => self::safeRoute('csat.index') ?? '',
                'vars'         => [
                    'pelanggan'    => $s->name ?: ($cust?->name ?? '-'),
                    'id_pelanggan' => $cust?->customer_id ?? '-',
                    'no_hp'        => $s->phone ?: '-',
                    'nomor_tiket'  => $ticket?->ticket_number ?? '-',
                    'jenis'        => self::TYPE_LABELS[$s->ticket_type] ?? '-',
                    'rating'       => $s->rating . '/5',
                    'aspek'        => $aspek ?: '-',
                    'komentar'     => $s->comment ?: '-',
                    'teknisi'      => $techs ? implode(', ', $techs) : '-',
                    'mitra'        => $mitra,
                ],
            ]);
        } catch (\Throwable $e) {
            Log::warning('CSAT notifyLowRating gagal: ' . $e->getMessage());
        }
    }

    // ── NPS periodik ──────────────────────────────────────────────────────

    /**
     * Ambil sampel pelanggan aktif (ber-WA, belum disurvei NPS 90 hari terakhir) di koneksi default.
     * @return Collection<int, Customer>
     */
    public static function npsCandidates(int $limit): Collection
    {
        $recent = CustomerSurvey::query()->where('kind', 'nps')->where('created_at', '>=', now()->subDays(90))
            ->whereNotNull('customer_id')->pluck('customer_id')->all();

        return Customer::query()->where('status', 'active')
            ->whereNotNull('whatsapp')->where('whatsapp', '!=', '')
            ->when($recent, fn ($q) => $q->whereNotIn('id', $recent))
            ->inRandomOrder()->limit($limit)
            ->get(['id', 'name', 'whatsapp', 'reseller_id', 'customer_id']);
    }

    public static function createNps(Customer $c, string $period): CustomerSurvey
    {
        return CustomerSurvey::query()->create([
            'kind'        => 'nps',
            'token'       => self::newToken(),
            'customer_id' => $c->id,
            'reseller_id' => $c->reseller_id,
            'period'      => $period,
            'name'        => $c->name,
            'phone'       => $c->whatsapp,
            'expires_at'  => now()->addDays(30),
        ]);
    }

    // ── Statistik dashboard (koneksi default = perusahaan aktif) ─────────

    public static function stats(Carbon $from, Carbon $to, ?string $type = null, ?int $resellerId = null): array
    {
        $base = fn (string $kind) => CustomerSurvey::query()->where('kind', $kind)
            ->whereBetween('created_at', [$from, $to])
            ->when($type && $kind === 'csat', fn ($q) => $q->where('ticket_type', $type))
            ->when($resellerId !== null, fn ($q) => $resellerId === 0 ? $q->whereNull('reseller_id') : $q->where('reseller_id', $resellerId));

        $csat = $base('csat')->get(['id', 'ticket_type', 'reseller_id', 'technician_ids', 'rating', 'aspect_speed', 'aspect_friendliness', 'aspect_quality', 'responded_at', 'sent_at']);
        $resp = $csat->whereNotNull('responded_at');
        $nps  = $base('nps')->get(['id', 'nps_score', 'responded_at', 'created_at']);
        $npsResp = $nps->whereNotNull('responded_at');

        $low = self::settings()['csat_low_threshold'];
        $avg = fn (Collection $c, string $f) => ($v = $c->whereNotNull($f)->avg($f)) !== null ? round((float) $v, 2) : null;

        // Per teknisi
        $perTech = [];
        foreach ($resp as $s) {
            foreach ((array) $s->technician_ids as $tid) {
                $perTech[$tid]['sum'] = ($perTech[$tid]['sum'] ?? 0) + $s->rating;
                $perTech[$tid]['n']   = ($perTech[$tid]['n'] ?? 0) + 1;
                $perTech[$tid]['low'] = ($perTech[$tid]['low'] ?? 0) + ($s->rating < $low ? 1 : 0);
            }
        }
        $names = $perTech ? self::technicianNamesMap(array_keys($perTech)) : [];
        $techRows = collect($perTech)->map(fn ($r, $id) => [
            'name' => $names[$id] ?? ('#' . $id), 'avg' => round($r['sum'] / $r['n'], 2), 'n' => $r['n'], 'low' => $r['low'],
        ])->sortByDesc('n')->values();

        // Per mitra
        $resellerNames = [];
        try {
            $ids = $resp->pluck('reseller_id')->filter()->unique()->all();
            if ($ids) $resellerNames = \App\Models\Reseller::whereIn('id', $ids)->pluck('name', 'id')->all();
        } catch (\Throwable) {}
        $mitraRows = $resp->groupBy(fn ($s) => (int) $s->reseller_id)->map(fn ($g, $rid) => [
            'name' => $rid ? ($resellerNames[$rid] ?? ('Mitra #' . $rid)) : 'ISP (langsung)',
            'avg'  => round((float) $g->avg('rating'), 2), 'n' => $g->count(), 'low' => $g->where('rating', '<', $low)->count(),
        ])->sortByDesc('n')->values();

        // Tren 12 bulan (tanpa filter tanggal)
        $trendFrom = now()->startOfMonth()->subMonths(11);
        $trendCsat = CustomerSurvey::query()->where('kind', 'csat')->whereNotNull('responded_at')->where('responded_at', '>=', $trendFrom)
            ->when($type, fn ($q) => $q->where('ticket_type', $type))
            ->get(['rating', 'responded_at'])->groupBy(fn ($s) => $s->responded_at->format('Y-m'));
        $trendNps = CustomerSurvey::query()->where('kind', 'nps')->whereNotNull('responded_at')->where('responded_at', '>=', $trendFrom)
            ->get(['nps_score', 'responded_at'])->groupBy(fn ($s) => $s->responded_at->format('Y-m'));
        $trend = [];
        for ($m = $trendFrom->copy(); $m <= now(); $m->addMonth()) {
            $k = $m->format('Y-m');
            $c = $trendCsat->get($k, collect());
            $n = $trendNps->get($k, collect());
            $trend[] = [
                'label' => $m->isoFormat('MMM YY'),
                'csat'  => $c->count() ? round((float) $c->avg('rating'), 2) : null,
                'csat_n' => $c->count(),
                'nps'   => $n->count() ? self::npsScore($n->pluck('nps_score')) : null,
                'nps_n' => $n->count(),
            ];
        }

        $dist = [];
        for ($i = 5; $i >= 1; $i--) $dist[$i] = $resp->where('rating', $i)->count();

        return [
            'csat_sent'      => $csat->count(),
            'csat_responded' => $resp->count(),
            'csat_rate'      => $csat->count() ? round($resp->count() / $csat->count() * 100, 1) : null,
            'csat_avg'       => $avg($resp, 'rating'),
            'csat_pct'       => $resp->count() ? round($resp->where('rating', '>=', 4)->count() / $resp->count() * 100, 1) : null,
            'aspects'        => collect(self::ASPECTS)->map(fn ($l, $k) => ['label' => $l, 'avg' => $avg($resp, $k)])->all(),
            'distribution'   => $dist,
            'nps_sent'       => $nps->count(),
            'nps_responded'  => $npsResp->count(),
            'nps'            => $npsResp->count() ? self::npsScore($npsResp->pluck('nps_score')) : null,
            'nps_promoters'  => $npsResp->where('nps_score', '>=', 9)->count(),
            'nps_passives'   => $npsResp->whereBetween('nps_score', [7, 8])->count(),
            'nps_detractors' => $npsResp->where('nps_score', '<=', 6)->count(),
            'per_technician' => $techRows,
            'per_mitra'      => $mitraRows,
            'trend'          => $trend,
        ];
    }

    public static function npsScore(Collection $scores): int
    {
        $n = $scores->count();
        if (!$n) return 0;
        $p = $scores->filter(fn ($v) => $v >= 9)->count();
        $d = $scores->filter(fn ($v) => $v <= 6)->count();
        return (int) round(($p - $d) / $n * 100);
    }

    /** @return array<int,string> */
    public static function technicianNamesMap(array $ids): array
    {
        try {
            return \App\Models\User::whereIn('id', array_map('intval', $ids))->pluck('name', 'id')->all();
        } catch (\Throwable) {
            return [];
        }
    }

    public static function technicianNames(array $ids): array
    {
        return $ids ? array_values(self::technicianNamesMap($ids)) : [];
    }

    /** Buat tiket gangguan tindak lanjut dari survei negatif. */
    public static function createFollowupTicket(CustomerSurvey $s, ?int $userId): Ticket
    {
        $ticketNo = $s->ticket_id ? (string) Ticket::query()->whereKey($s->ticket_id)->value('ticket_number') : '';
        $score = $s->isNps() ? "NPS {$s->nps_score}/10" : "rating {$s->rating}/5";
        $desc  = "Tindak lanjut survei kepuasan ({$score})"
            . ($ticketNo ? " atas tiket {$ticketNo}" : '') . ".\n\nKomentar pelanggan: " . ($s->comment ?: '-');

        $ticket = Ticket::createWithUniqueNumber([
            'type'        => 'gangguan',
            'customer_id' => $s->customer_id,
            'reseller_id' => $s->reseller_id,
            'title'       => Str::limit('Tindak lanjut survei: ' . ($s->name ?: 'pelanggan') . " ({$score})", 195, ''),
            'description' => $desc,
            'priority'    => 'high',
            'status'      => 'open',
            'created_by'  => $userId,
        ]);
        $s->forceFill(['followup_ticket_id' => $ticket->id])->save();
        return $ticket;
    }

    private static function safeRoute(string $name, mixed $param = null): ?string
    {
        try {
            if (!\Illuminate\Support\Facades\Route::has($name)) return null;
            return $param === null ? route($name) : route($name, $param);
        } catch (\Throwable) {
            return null;
        }
    }
}
