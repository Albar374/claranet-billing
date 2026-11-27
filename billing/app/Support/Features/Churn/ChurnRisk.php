<?php

namespace App\Support\Features\Churn;

use App\Models\ChurnFollowup;
use App\Models\Customer;
use App\Models\Setting;
use App\Models\Ticket;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * RETENSI — "Pelanggan Berisiko" (churn alert).
 *
 * Skor 0–100 per pelanggan AKTIF dari data yang sudah ada (berbasis aturan, bisa dijelaskan):
 *   telat bayar (tagihan jatuh tempo 4 bulan terakhir yang dibayar telat / belum dibayar),
 *   tunggakan saat ini, isolir (sedang + perkiraan kejadian 6 bulan = tagihan dibayar melewati
 *   toleransi auto_suspend_days, karena status isolir tidak punya riwayat sendiri),
 *   tiket gangguan N hari, survei kepuasan terakhir rendah (CSAT/NPS), pengajuan turun paket
 *   & cuti berlangganan 90 hari.
 * Bobot & ambang level diatur lewat setting grup `churn` (lihat SETTINGS). Hasil disimpan di
 * snapshot `churn_scores` (perintah churn:score tiap malam + tombol "Hitung ulang").
 *
 * Semua query lewat DB::connection($conn) eksplisit (multi-company A/B).
 * Catatan: modul Analitik Bisnis (App\Services\Analytics\ChurnService) punya prediksi serupa
 * untuk dashboard analitik (cache, read-only); modul ini menyimpan snapshot + tindak lanjut CS.
 */
final class ChurnRisk
{
    public const LEVELS = ['tinggi' => 'Tinggi', 'sedang' => 'Sedang', 'rendah' => 'Rendah'];

    public const LEVEL_BADGES = [
        'tinggi' => 'bg-red-100 text-red-700',
        'sedang' => 'bg-amber-100 text-amber-700',
        'rendah' => 'bg-emerald-100 text-emerald-700',
    ];

    public const DEFAULT_WA_TEMPLATE = "Halo {nama} 👋\n\nKami dari {nama_isp} ingin memastikan layanan internet Anda berjalan lancar. Apakah ada kendala yang bisa kami bantu?\n\nSilakan balas pesan ini, tim kami siap membantu. Terima kasih 🙏";

    /** key => [default, label]. Disimpan di grup setting 'churn'. */
    public const SETTINGS = [
        'churn_enabled'      => ['1', 'Fitur Pelanggan Berisiko aktif'],
        'churn_w_late'       => ['8', 'Poin per tagihan telat bayar (4 bulan terakhir, maks 4×)'],
        'churn_w_overdue'    => ['12', 'Poin bila masih ada tagihan lewat jatuh tempo'],
        'churn_w_isolir_now' => ['10', 'Poin bila sedang diisolir'],
        'churn_w_isolir'     => ['6', 'Poin per perkiraan kejadian isolir 6 bulan (maks 3×)'],
        'churn_w_ticket'     => ['10', 'Poin per tiket gangguan (maks 3×)'],
        'churn_w_csat'       => ['15', 'Poin bila survei kepuasan terakhir rendah'],
        'churn_w_downgrade'  => ['20', 'Poin bila mengajukan turun paket (90 hari)'],
        'churn_w_hold'       => ['10', 'Poin bila mengajukan cuti berlangganan (90 hari)'],
        'churn_ticket_days'  => ['30', 'Rentang hari tiket gangguan'],
        'churn_level_high'   => ['60', 'Skor minimal level tinggi'],
        'churn_level_medium' => ['30', 'Skor minimal level sedang'],
        'churn_wa_template'  => ['', 'Template pesan WA (kosong = bawaan)'],
    ];

    public const LATE_MONTHS = 4;
    public const ISOLIR_MONTHS = 6;
    public const REQUEST_DAYS = 90;
    public const SURVEY_DAYS = 180;
    private const CHUNK = 1000;

    // ── Pengaturan ───────────────────────────────────────────────────────────

    public static function setting(string $key): string
    {
        try {
            return (string) (setting($key, self::SETTINGS[$key][0] ?? '') ?? '');
        } catch (\Throwable) {
            return (string) (self::SETTINGS[$key][0] ?? '');
        }
    }

    public static function enabled(): bool
    {
        return self::setting('churn_enabled') === '1';
    }

    public static function ready(?string $conn = null): bool
    {
        try {
            $s = Schema::connection($conn ?: DB::getDefaultConnection());
            return $s->hasTable('churn_scores') && $s->hasTable('churn_followups');
        } catch (\Throwable) {
            return false;
        }
    }

    /** Bobot & ambang terpakai (int). */
    public static function weights(): array
    {
        $w = [];
        foreach (self::SETTINGS as $key => [$default]) {
            if ($key === 'churn_enabled' || $key === 'churn_wa_template') continue;
            $v = self::setting($key);
            $w[substr($key, 6)] = max(0, (int) ($v === '' ? $default : $v));
        }
        $w['ticket_days']  = max(1, min(365, $w['ticket_days']));
        $w['level_high']   = max(1, min(100, $w['level_high']));
        $w['level_medium'] = max(1, min($w['level_high'] - 1, $w['level_medium'])) ?: 1;
        return $w;
    }

    public static function settings(): array
    {
        $out = [];
        foreach (self::SETTINGS as $key => [$default]) $out[$key] = self::setting($key);
        $out['churn_wa_template'] = $out['churn_wa_template'] !== '' ? $out['churn_wa_template'] : self::DEFAULT_WA_TEMPLATE;
        return $out;
    }

    public static function saveSettings(array $input): void
    {
        foreach (self::SETTINGS as $key => [$default, $label]) {
            if ($key === 'churn_enabled') {
                $val = !empty($input[$key]) ? '1' : '0';
            } elseif ($key === 'churn_wa_template') {
                $val = trim((string) ($input[$key] ?? ''));
                if ($val === trim(self::DEFAULT_WA_TEMPLATE)) $val = '';
                $val = Str::limit($val, 2000, '');
            } else {
                $val = (string) max(0, min($key === 'churn_ticket_days' ? 365 : 100, (int) ($input[$key] ?? $default)));
            }
            Setting::set($key, $val, $label, 'text', 'churn');
        }
    }

    // ── Penilaian (murni) ────────────────────────────────────────────────────

    public static function levelOf(int $score, ?array $w = null): string
    {
        $w ??= self::weights();
        return $score >= $w['level_high'] ? 'tinggi' : ($score >= $w['level_medium'] ? 'sedang' : 'rendah');
    }

    /**
     * Sinyal → skor/level/alasan. $s (semua opsional):
     *  late, late_of, overdue, isolir_now(bool), isolir, tickets, csat(?int 1-5), nps(?int 0-10),
     *  csat_low(bool), downgrade(bool), hold(bool).
     * @return array{score:int, level:string, reasons:array<int,array{code:string,text:string,points:int}>}
     */
    public static function evaluate(array $s, ?array $w = null): array
    {
        $w ??= self::weights();
        $r = [];
        $add = function (string $code, int $pts, string $text) use (&$r) {
            if ($pts > 0) $r[] = ['code' => $code, 'text' => $text, 'points' => $pts];
        };

        $late = (int) ($s['late'] ?? 0);
        if ($late > 0) {
            $of = max($late, (int) ($s['late_of'] ?? $late));
            $add('late', $w['w_late'] * min(self::LATE_MONTHS, $late), "Telat bayar {$late} dari {$of} bulan terakhir");
        }
        $overdue = (int) ($s['overdue'] ?? 0);
        if ($overdue > 0) {
            $add('overdue', $w['w_overdue'], $overdue > 1 ? "Ada {$overdue} tagihan lewat jatuh tempo" : 'Ada tagihan lewat jatuh tempo');
        }
        if (!empty($s['isolir_now'])) {
            $add('isolir_now', $w['w_isolir_now'], 'Sedang diisolir');
        }
        $iso = (int) ($s['isolir'] ?? 0);
        if ($iso > 0) {
            $add('isolir', $w['w_isolir'] * min(3, $iso), $iso >= 2
                ? "Sering diisolir ({$iso}× dalam " . self::ISOLIR_MONTHS . ' bulan)'
                : 'Pernah diisolir (1× dalam ' . self::ISOLIR_MONTHS . ' bulan)');
        }
        $tk = (int) ($s['tickets'] ?? 0);
        if ($tk > 0) {
            $add('tickets', $w['w_ticket'] * min(3, $tk), "{$tk} tiket gangguan dalam {$w['ticket_days']} hari");
        }
        if (!empty($s['csat_low'])) {
            $txt = isset($s['csat']) && $s['csat'] !== null ? "CSAT {$s['csat']}/5"
                : (isset($s['nps']) && $s['nps'] !== null ? "NPS {$s['nps']}/10" : 'Survei kepuasan rendah');
            $add('csat', $w['w_csat'], $txt);
        }
        if (!empty($s['downgrade'])) $add('downgrade', $w['w_downgrade'], 'Mengajukan turun paket');
        if (!empty($s['hold'])) $add('hold', $w['w_hold'], 'Mengajukan cuti berlangganan');

        usort($r, fn ($a, $b) => $b['points'] <=> $a['points']);
        $score = (int) min(100, array_sum(array_column($r, 'points')));
        return ['score' => $score, 'level' => self::levelOf($score, $w), 'reasons' => $r];
    }

    // ── Sumber data ──────────────────────────────────────────────────────────

    private static function has(string $conn, string $table, ?string $col = null): bool
    {
        static $cache = [];
        $k = "{$conn}|{$table}|{$col}";
        if (!array_key_exists($k, $cache)) {
            try {
                $s = Schema::connection($conn);
                $cache[$k] = $col === null ? $s->hasTable($table) : ($s->hasTable($table) && $s->hasColumn($table, $col));
            } catch (\Throwable) {
                $cache[$k] = false;
            }
        }
        return $cache[$k];
    }

    /**
     * Sinyal untuk sekumpulan pelanggan (id => ['service_status' => ...]).
     * @param array<int,string|null> $customers id => service_status
     * @return array<int,array> id => sinyal
     */
    public static function signals(string $conn, array $customers, ?Carbon $today = null): array
    {
        $today = ($today ?: now())->copy()->startOfDay();
        $db = DB::connection($conn);
        $ids = array_keys($customers);
        $out = [];
        foreach ($customers as $id => $svc) {
            $out[$id] = ['late' => 0, 'late_of' => 0, 'overdue' => 0, 'isolir_now' => $svc === 'isolir', 'isolir' => 0,
                         'tickets' => 0, 'csat' => null, 'nps' => null, 'csat_low' => false, 'downgrade' => false, 'hold' => false];
        }
        if (!$ids) return $out;
        $w = self::weights();
        $tolerance = max(0, (int) (setting('auto_suspend_days', 3) ?? 3));
        $lateSince = $today->copy()->subMonthsNoOverflow(self::LATE_MONTHS);
        $isoSince  = $today->copy()->subMonthsNoOverflow(self::ISOLIR_MONTHS);

        // Tagihan bulanan jatuh tempo 6 bulan terakhir (satu query, dihitung di PHP agar lintas driver).
        try {
            $q = $db->table('invoices')->whereIn('customer_id', $ids)
                ->where('status', '!=', 'cancelled')
                ->whereNotNull('due_date')
                ->whereDate('due_date', '>=', $isoSince->toDateString())
                ->whereDate('due_date', '<', $today->toDateString());
            if (self::has($conn, 'invoices', 'is_manual')) $q->where(fn ($w) => $w->where('is_manual', false)->orWhereNull('is_manual'));
            $cols = ['customer_id', 'due_date', 'paid_at', 'status', 'total_amount', 'paid_amount'];
            if (self::has($conn, 'invoices', 'pending_due_date')) $cols[] = 'pending_due_date';
            foreach ($q->select($cols)->cursor() as $inv) {
                $cid = (int) $inv->customer_id;
                if (!isset($out[$cid])) continue;
                $due = Carbon::parse($inv->due_date)->startOfDay();
                $paid = in_array($inv->status, ['paid', 'verified'], true);
                $open = !$paid && (float) $inv->total_amount > (float) $inv->paid_amount;
                $paidAt = $inv->paid_at ? Carbon::parse($inv->paid_at)->startOfDay() : null;

                if ($due->gte($lateSince)) {
                    $out[$cid]['late_of']++;
                    if (($paid && $paidAt && $paidAt->gt($due)) || $open) $out[$cid]['late']++;
                }
                if ($open) {
                    $pending = !empty($inv->pending_due_date ?? null) && Carbon::parse($inv->pending_due_date)->startOfDay()->gte($today);
                    if (!$pending) $out[$cid]['overdue']++;
                }
                if ($paid && $paidAt && $due->diffInDays($paidAt, false) > $tolerance) $out[$cid]['isolir']++;
            }
        } catch (\Throwable $e) {
            Log::warning('[ChurnRisk] invoices: ' . $e->getMessage());
        }

        // Tiket gangguan N hari terakhir.
        if (self::has($conn, 'tickets')) {
            try {
                $q = $db->table('tickets')->whereIn('customer_id', $ids)
                    ->where('created_at', '>=', $today->copy()->subDays($w['ticket_days'])->toDateTimeString());
                if (self::has($conn, 'tickets', 'type')) $q->where('type', 'gangguan');
                foreach ($q->selectRaw('customer_id, COUNT(*) AS n')->groupBy('customer_id')->get() as $r) {
                    if (isset($out[(int) $r->customer_id])) $out[(int) $r->customer_id]['tickets'] = (int) $r->n;
                }
            } catch (\Throwable $e) {
                Log::warning('[ChurnRisk] tickets: ' . $e->getMessage());
            }
        }

        // Survei kepuasan: respons TERAKHIR per jenis dalam 180 hari.
        if (self::has($conn, 'customer_surveys')) {
            try {
                $low = min(5, max(1, (int) (setting('csat_low_threshold', 3) ?? 3)));
                $rows = $db->table('customer_surveys')->whereIn('customer_id', $ids)
                    ->whereNotNull('responded_at')
                    ->where('responded_at', '>=', $today->copy()->subDays(self::SURVEY_DAYS)->toDateTimeString())
                    ->orderBy('responded_at')->orderBy('id')
                    ->get(['customer_id', 'kind', 'rating', 'nps_score']);
                $last = [];
                foreach ($rows as $r) $last[(int) $r->customer_id][$r->kind] = $r; // urut naik → terakhir menang
                foreach ($last as $cid => $kinds) {
                    if (!isset($out[$cid])) continue;
                    $csat = isset($kinds['csat']) && $kinds['csat']->rating !== null ? (int) $kinds['csat']->rating : null;
                    $nps  = isset($kinds['nps']) && $kinds['nps']->nps_score !== null ? (int) $kinds['nps']->nps_score : null;
                    $csatLow = $csat !== null && $csat < $low;
                    $npsLow  = $nps !== null && $nps <= 6;
                    $out[$cid]['csat'] = $csatLow ? $csat : null;
                    $out[$cid]['nps']  = !$csatLow && $npsLow ? $nps : null;
                    $out[$cid]['csat_low'] = $csatLow || $npsLow;
                }
            } catch (\Throwable $e) {
                Log::warning('[ChurnRisk] surveys: ' . $e->getMessage());
            }
        }

        $since = $today->copy()->subDays(self::REQUEST_DAYS)->toDateTimeString();
        if (self::has($conn, 'package_change_requests')) {
            try {
                $db->table('package_change_requests')->whereIn('customer_id', $ids)
                    ->where('direction', 'downgrade')->whereIn('status', ['pending', 'applied'])
                    ->where('created_at', '>=', $since)->distinct()->pluck('customer_id')
                    ->each(function ($cid) use (&$out) { if (isset($out[(int) $cid])) $out[(int) $cid]['downgrade'] = true; });
            } catch (\Throwable $e) {
                Log::warning('[ChurnRisk] downgrade: ' . $e->getMessage());
            }
        }
        if (self::has($conn, 'subscription_holds')) {
            try {
                $db->table('subscription_holds')->whereIn('customer_id', $ids)
                    ->whereNotIn('status', ['rejected', 'cancelled'])
                    ->where('created_at', '>=', $since)->distinct()->pluck('customer_id')
                    ->each(function ($cid) use (&$out) { if (isset($out[(int) $cid])) $out[(int) $cid]['hold'] = true; });
            } catch (\Throwable $e) {
                Log::warning('[ChurnRisk] holds: ' . $e->getMessage());
            }
        }

        return $out;
    }

    // ── Snapshot ─────────────────────────────────────────────────────────────

    /**
     * Hitung ulang & simpan snapshot untuk pelanggan aktif di koneksi $conn.
     * $onlyIds = hanya pelanggan tertentu (tanpa menghapus snapshot lain).
     * @return array{total:int, tinggi:int, sedang:int, rendah:int}
     */
    public static function snapshot(?string $conn = null, ?array $onlyIds = null): array
    {
        $conn = $conn ?: DB::getDefaultConnection();
        $stats = ['total' => 0, 'tinggi' => 0, 'sedang' => 0, 'rendah' => 0];
        if (!self::ready($conn)) return $stats;
        $db = DB::connection($conn);
        $w = self::weights();
        $now = now();

        $q = $db->table('customers')->where('status', 'active')->select(['id', 'service_status'])->orderBy('id');
        if ($onlyIds !== null) $q->whereIn('id', $onlyIds ?: [0]);

        $q->chunkById(self::CHUNK, function ($chunk) use ($conn, $db, $w, $now, &$stats) {
            $customers = [];
            foreach ($chunk as $c) $customers[(int) $c->id] = $c->service_status;
            $rows = [];
            foreach (self::signals($conn, $customers) as $id => $sig) {
                $res = self::evaluate($sig, $w);
                $stats['total']++;
                $stats[$res['level']]++;
                $rows[] = [
                    'customer_id' => $id,
                    'score'       => $res['score'],
                    'level'       => $res['level'],
                    'reasons'     => json_encode($res['reasons'], JSON_UNESCAPED_UNICODE),
                    'computed_at' => $now,
                    'created_at'  => $now,
                    'updated_at'  => $now,
                ];
            }
            foreach (array_chunk($rows, 500) as $part) {
                $db->table('churn_scores')->upsert($part, ['customer_id'], ['score', 'level', 'reasons', 'computed_at', 'updated_at']);
            }
        }, 'id');

        // Pelanggan yang tidak aktif lagi → hapus dari snapshot.
        if ($onlyIds === null) {
            $db->table('churn_scores')->whereNotIn('customer_id', fn ($s) => $s->select('id')->from('customers')->where('status', 'active'))->delete();
        } else {
            $db->table('churn_scores')->whereIn('customer_id', $onlyIds ?: [0])
                ->whereNotIn('customer_id', fn ($s) => $s->select('id')->from('customers')->where('status', 'active'))->delete();
        }
        return $stats;
    }

    /** Snapshot satu pelanggan (dari tabel). */
    public static function forCustomer(Customer $c): ?\App\Models\ChurnScore
    {
        $conn = $c->getConnectionName() ?: DB::getDefaultConnection();
        if (!self::ready($conn)) return null;
        return \App\Models\ChurnScore::on($conn)->where('customer_id', $c->id)->first();
    }

    // ── Tindak lanjut ────────────────────────────────────────────────────────

    public static function logFollowup(int $customerId, ?int $userId, string $action, ?string $note = null, ?string $conn = null): ChurnFollowup
    {
        $conn = $conn ?: DB::getDefaultConnection();
        $score = DB::connection($conn)->table('churn_scores')->where('customer_id', $customerId)->value('score');
        return ChurnFollowup::on($conn)->create([
            'customer_id' => $customerId,
            'user_id'     => $userId,
            'action'      => array_key_exists($action, ChurnFollowup::ACTIONS) ? $action : 'note',
            'note'        => $note !== null && trim($note) !== '' ? Str::limit(trim($note), 495, '') : null,
            'score'       => $score !== null ? (int) $score : null,
        ]);
    }

    /** Nomor WA format 62… (kosong bila tidak ada). */
    public static function phone(?string $raw): string
    {
        $wa = preg_replace('/\D/', '', (string) $raw);
        if ($wa === '') return '';
        if (str_starts_with($wa, '62')) return $wa;
        if (str_starts_with($wa, '0')) return '62' . substr($wa, 1);
        if (str_starts_with($wa, '8')) return '62' . $wa;
        return $wa;
    }

    /** Teks pesan WA dari template. $c = Customer atau baris (name, customer_id, package_name). */
    public static function waMessage(object $c): string
    {
        $vars = [
            '{nama}'         => (string) ($c->name ?? 'Pelanggan'),
            '{id_pelanggan}' => (string) ($c->customer_id ?? ''),
            '{paket}'        => (string) ($c->package_name ?? ($c instanceof Customer ? ($c->package?->name ?? '') : '')),
            '{nama_isp}'     => (string) (setting('company_name', config('app.name')) ?? config('app.name')),
        ];
        return trim(strtr(self::settings()['churn_wa_template'], $vars));
    }

    public static function waUrl(object $c): ?string
    {
        $phone = self::phone($c->whatsapp ?? null);
        return $phone === '' ? null : 'https://wa.me/' . $phone . '?text=' . rawurlencode(self::waMessage($c));
    }

    /**
     * Tiket gangguan "cek jaringan" proaktif (jalur sama dengan tiket tindak lanjut CSAT:
     * Ticket::createWithUniqueNumber + notifikasi in-app). Lempar RuntimeException bila masih ada tiket terbuka.
     */
    public static function createCheckTicket(Customer $c, ?int $userId, ?string $note = null): Ticket
    {
        $conn = $c->getConnectionName() ?: DB::getDefaultConnection();
        $open = Ticket::on($conn)->where('customer_id', $c->id)->where('type', 'gangguan')
            ->whereIn('status', ['open', 'in_progress'])->value('ticket_number');
        if ($open) throw new \RuntimeException("Pelanggan masih punya tiket gangguan terbuka ({$open}).");

        $snap = self::forCustomer($c);
        $reasons = $snap ? $snap->reasonTexts() : [];
        $desc = 'Tiket proaktif dari menu Pelanggan Berisiko'
            . ($snap ? " (skor {$snap->score}, risiko " . (self::LEVELS[$snap->level] ?? $snap->level) . ')' : '') . '.'
            . ($reasons ? "\nAlasan: " . implode('; ', $reasons) . '.' : '')
            . "\n\nMohon cek kualitas jaringan pelanggan (redaman, modem, kabel drop) dan pastikan layanan normal."
            . ($note ? "\n\nCatatan: {$note}" : '');

        $original = DB::getDefaultConnection();
        try {
            DB::setDefaultConnection($conn);
            $ticket = Ticket::createWithUniqueNumber([
                'type'        => 'gangguan',
                'customer_id' => $c->id,
                'reseller_id' => $c->reseller_id,
                'title'       => Str::limit('Cek jaringan proaktif: ' . $c->name, 195, ''),
                'description' => $desc,
                'priority'    => ($snap && $snap->level === 'tinggi') ? 'high' : 'medium',
                'status'      => 'open',
                'created_by'  => $userId,
            ]);
        } finally {
            DB::setDefaultConnection($original);
        }
        try {
            app(\App\Services\AppNotificationService::class)->notifyTicketCreated($ticket, route('tickets.index'));
        } catch (\Throwable $e) {
            Log::warning('[ChurnRisk] notif tiket: ' . $e->getMessage());
        }
        return $ticket;
    }

    // ── Laporan Owner ────────────────────────────────────────────────────────

    /**
     * Bagian "Pelanggan berisiko tinggi" untuk Laporan Owner: null bila fitur nonaktif / tabel belum ada.
     * @return array{count:int, top:array<int,array{name:string,customer_id:string,score:int,reason:string}>, computed_at:?string}|null
     */
    public static function ownerReportSection(?string $conn = null, int $top = 10): ?array
    {
        $conn = $conn ?: DB::getDefaultConnection();
        if (!self::enabled() || !self::ready($conn)) return null;
        $db = DB::connection($conn);
        $base = fn () => $db->table('churn_scores as s')->join('customers as c', 'c.id', '=', 's.customer_id')
            ->where('s.level', 'tinggi')->where('c.status', 'active');

        $rows = $base()->orderByDesc('s.score')->orderBy('c.name')->limit($top)
            ->get(['c.name', 'c.customer_id', 's.score', 's.reasons']);
        return [
            'count'       => (int) $base()->count(),
            'top'         => $rows->map(function ($r) {
                $reasons = json_decode((string) $r->reasons, true) ?: [];
                return [
                    'name'        => (string) $r->name,
                    'customer_id' => (string) $r->customer_id,
                    'score'       => (int) $r->score,
                    'reason'      => (string) ($reasons[0]['text'] ?? '-'),
                ];
            })->all(),
            'computed_at' => ($t = $db->table('churn_scores')->max('computed_at')) ? Carbon::parse($t)->toIso8601String() : null,
        ];
    }
}
