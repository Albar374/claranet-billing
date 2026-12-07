<?php

namespace App\Support\Features\Branch;

use App\Models\Branch;
use App\Models\BranchNotifyTarget;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\Setting;
use App\Models\Ticket;
use App\Services\CompanyContext;
use App\Services\GroupNotifier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * MULTI CABANG — notifikasi WA per cabang (tabel branch_notify_targets).
 *
 * Event: ticket.created, ticket.overdue, payment.received, customer.new. Dikirim TAMBAHAN ke grup/nomor
 * cabang pelanggan — notifikasi grup (GroupNotifier) & kanal notifikasi yang sudah ada TIDAK diubah.
 *  - ticket.created / payment.received / customer.new : listener model (register(), satu baris di
 *    AppServiceProvider), setelah commit. Request HTTP → dikirim setelah response (terminating) dan
 *    event sejenis per cabang digabung (impor massal = 1 pesan ringkasan). Console → langsung.
 *  - ticket.overdue : command branch:notify-overdue (tiap jam), ambang branch_notify_overdue_hours.
 *  - Dedup per tujuan + kunci (tiket/pembayaran/pelanggan; overdue per hari) lewat Cache.
 * Master: branch_enabled + branch_notify_enabled (default 0). Tidak pernah melempar exception.
 */
class BranchNotify
{
    public const EVENTS = [
        'ticket.created'   => 'Tiket baru dibuat',
        'ticket.overdue'   => 'Tiket melewati SLA (overdue)',
        'payment.received' => 'Pembayaran diterima',
        'customer.new'     => 'Pelanggan baru',
    ];

    public const TYPES = [
        'group'  => 'Grup WhatsApp',
        'number' => 'Nomor WhatsApp',
    ];

    /** Event per cabang dalam satu request melebihi ini → dikirim sebagai satu pesan ringkasan. */
    private const COALESCE_MAX = 3;

    /** Batas kirim per event per proses console (mis. impor massal lewat command). */
    private const CONSOLE_CAP = 30;

    /** @var array<int, array{event:string, branch_id:int, conn:string, message:string, line:string, dedupe:string}> */
    private static array $queue = [];
    private static bool $hooked = false;
    private static array $consoleCount = [];
    private static array $ready = [];

    // ── Saklar ─────────────────────────────────────────────────────────────

    public static function enabled(): bool
    {
        try {
            return BranchAccess::enabled() && (bool) (int) Setting::get('branch_notify_enabled', 0);
        } catch (\Throwable) {
            return false;
        }
    }

    public static function overdueHours(): int
    {
        return max(1, (int) Setting::get('branch_notify_overdue_hours', 24));
    }

    public static function ready(?string $conn = null): bool
    {
        $conn = $conn ?: DB::getDefaultConnection();
        if (!empty(self::$ready[$conn])) return true;
        try {
            $ok = Schema::connection($conn)->hasTable('branch_notify_targets') && BranchAccess::ready($conn);
        } catch (\Throwable) {
            $ok = false;
        }
        if ($ok) self::$ready[$conn] = true;
        return $ok;
    }

    // ── Hook model (dipanggil sekali dari AppServiceProvider::boot) ──────────

    public static function register(): void
    {
        // Dipanggil sekali per boot aplikasi (dispatcher model baru per aplikasi → tanpa guard statis).
        try {
            Ticket::created(fn (Ticket $t) => self::afterCommit($t, fn () => self::ticketCreated($t)));
            Payment::created(fn (Payment $p) => self::afterCommit($p, fn () => self::paymentReceived($p)));
            Customer::created(fn (Customer $c) => self::afterCommit($c, fn () => self::customerNew($c)));
        } catch (\Throwable $e) {
            Log::warning('[BranchNotify] register gagal: ' . $e->getMessage());
        }
    }

    /** Hanya untuk tes: kosongkan antrean & penghitung proses. */
    public static function resetForTests(): void
    {
        self::$queue = [];
        self::$hooked = false;
        self::$consoleCount = [];
    }

    private static function afterCommit(Model $m, \Closure $fn): void
    {
        try {
            if (!self::enabled()) return; // murah: Setting::get ter-cache
            DB::connection($m->getConnectionName())->afterCommit(function () use ($fn) {
                try { $fn(); } catch (\Throwable $e) { Log::warning('[BranchNotify] ' . $e->getMessage()); }
            });
        } catch (\Throwable $e) {
            Log::warning('[BranchNotify] afterCommit gagal: ' . $e->getMessage());
        }
    }

    // ── Event ───────────────────────────────────────────────────────────────

    public static function ticketCreated(Ticket $t): void
    {
        $branchId = BranchStaff::branchIdForTicket($t);
        if (!$branchId) return;
        $vars = self::ticketVars($t);
        $tpl  = GroupNotifier::defaultTemplates()['ticket.created'] ?? "🆕 *Tiket Baru*\n\nNo: *{nomor_tiket}*\nPelanggan: {pelanggan}";
        self::emit('ticket.created', $branchId, self::conn($t), $tpl, $vars,
            "• {$vars['nomor_tiket']} — {$vars['pelanggan']} ({$vars['judul']})", 'ticket:' . $t->id);
    }

    public static function ticketOverdue(Ticket $t): void
    {
        $branchId = BranchStaff::branchIdForTicket($t);
        if (!$branchId) return;
        $vars = self::ticketVars($t);
        $tpl  = GroupNotifier::defaultTemplates()['ticket.overdue'] ?? "⏰ *Tiket Melewati SLA*\n\nNo: *{nomor_tiket}*\nUmur tiket: {umur}";
        self::emit('ticket.overdue', $branchId, self::conn($t), $tpl, $vars,
            "• {$vars['nomor_tiket']} — {$vars['pelanggan']} ({$vars['umur']})", 'overdue:' . $t->id . ':' . now()->toDateString());
    }

    public static function paymentReceived(Payment $p): void
    {
        $c = null;
        try { $c = $p->customer ?: $p->invoice?->customer; } catch (\Throwable) {}
        if (!$c || !$c->branch_id) return;
        $amount = 'Rp ' . number_format((float) $p->amount, 0, ',', '.');
        $vars = [
            'pelanggan'    => (string) $c->name,
            'id_pelanggan' => (string) ($c->customer_id ?? '-'),
            'invoice'      => (string) ($p->invoice?->invoice_number ?? '-'),
            'nominal'      => $amount,
            'metode'       => (string) ($p->method ?: ($p->gateway ?: '-')),
            'waktu'        => ($p->paid_at ?? $p->created_at ?? now())->isoFormat('D MMM YYYY, HH:mm'),
        ];
        $tpl = "💰 *Pembayaran Diterima — {cabang}*\n\nPelanggan: *{pelanggan}* ({id_pelanggan})\nInvoice: {invoice}\nNominal: *{nominal}*\nMetode: {metode}\nWaktu: {waktu}";
        self::emit('payment.received', (int) $c->branch_id, self::conn($p), $tpl, $vars,
            "• {$vars['pelanggan']} — {$amount} ({$vars['metode']})", 'payment:' . $p->id);
    }

    public static function customerNew(Customer $c): void
    {
        if (!$c->branch_id) return;
        $pkg = $zone = null;
        try { $pkg = $c->package?->name; $zone = $c->zone?->name; } catch (\Throwable) {}
        $vars = [
            'nama'         => (string) $c->name,
            'id_pelanggan' => (string) ($c->customer_id ?? '-'),
            'paket'        => (string) ($pkg ?? '-'),
            'zona'         => (string) ($zone ?? '-'),
            'alamat'       => (string) ($c->installation_address ?: ($c->address ?: '-')),
            'no_hp'        => (string) ($c->whatsapp ?: '-'),
        ];
        $tpl = "👤 *Pelanggan Baru — {cabang}*\n\nNama: *{nama}* ({id_pelanggan})\nPaket: {paket}\nZona: {zona}\nAlamat: {alamat}\nNo HP: {no_hp}";
        self::emit('customer.new', (int) $c->branch_id, self::conn($c), $tpl, $vars,
            "• {$vars['nama']} ({$vars['id_pelanggan']}) — {$vars['paket']}", 'customer:' . $c->id);
    }

    /**
     * Kirim ticket.overdue untuk tiket open/in_progress ≥ ambang jam di cabang yang punya tujuan
     * overdue aktif. Dipanggil command branch:notify-overdue per koneksi. @return jumlah tiket diproses.
     */
    public static function scanOverdue(string $conn, int $limit = 200, bool $dry = false, ?\Closure $line = null): int
    {
        if (!self::enabled() || !self::ready($conn)) return 0;
        $branchIds = BranchNotifyTarget::on($conn)->where('event', 'ticket.overdue')->where('is_active', true)
            ->distinct()->pluck('branch_id')->map(fn ($v) => (int) $v)->all();
        if (!$branchIds) return 0;

        $hours = self::overdueHours();
        $custSub = DB::connection($conn)->table('customers')->select('id')->whereIn('branch_id', $branchIds);
        $prospect = Schema::connection($conn)->hasColumn('prospect_customers', 'branch_id');

        $tickets = Ticket::on($conn)
            ->whereIn('status', ['open', 'in_progress'])
            ->where('created_at', '<=', now()->subHours($hours))
            ->where('created_at', '>=', now()->subDays(60)) // tiket "zombie" lama tidak di-spam
            ->where(function ($w) use ($custSub, $prospect, $conn, $branchIds) {
                $w->whereIn('customer_id', $custSub);
                if ($prospect) {
                    $w->orWhere(fn ($p) => $p->whereNull('customer_id')->whereIn('prospect_id',
                        DB::connection($conn)->table('prospect_customers')->select('id')->whereIn('branch_id', $branchIds)));
                }
            })
            ->orderBy('created_at')->limit(max(1, $limit))->get();

        foreach ($tickets as $t) {
            if ($dry) {
                if ($line) $line("[{$conn}] {$t->ticket_number}");
                continue;
            }
            self::ticketOverdue($t);
        }
        return $tickets->count();
    }

    // ── Antrean & kirim ─────────────────────────────────────────────────────

    private static function emit(string $event, int $branchId, string $conn, string $tpl, array $vars, string $line, string $dedupe): void
    {
        try {
            if (!self::enabled() || !self::ready($conn)) return;
            $branch = self::branchName($conn, $branchId);
            $vars['cabang']   = $branch;
            $vars['nama_isp'] ??= (string) setting('company_name', config('app.name'));
            $vars['waktu']    ??= now()->isoFormat('D MMM YYYY, HH:mm');
            $message = self::render($tpl, $vars);
            if (!str_contains($tpl, '{cabang}')) $message = "🏢 Cabang: *{$branch}*\n" . $message;

            $item = compact('event', 'conn', 'message', 'line', 'dedupe') + ['branch_id' => $branchId, 'branch' => $branch];

            if (app()->runningInConsole()) {
                $k = $event;
                self::$consoleCount[$k] = (self::$consoleCount[$k] ?? 0) + 1;
                if (self::$consoleCount[$k] > self::CONSOLE_CAP) return;
                self::process([$item]);
                return;
            }

            self::$queue[] = $item;
            if (!self::$hooked) {
                self::$hooked = true;
                app()->terminating(function () {
                    $items = self::$queue;
                    self::$queue = [];
                    self::$hooked = false;
                    if ($items) {
                        @set_time_limit(120);
                        self::process($items);
                    }
                });
            }
        } catch (\Throwable $e) {
            Log::warning("[BranchNotify] {$event} gagal: " . $e->getMessage());
        }
    }

    /** Kirim item (digabung per koneksi+cabang+event) ke setiap tujuan aktif. */
    public static function process(array $items): void
    {
        $groups = [];
        foreach ($items as $it) {
            $groups[$it['conn'] . '|' . $it['branch_id'] . '|' . $it['event']][] = $it;
        }
        foreach ($groups as $group) {
            $first = $group[0];
            try {
                $targets = BranchNotifyTarget::on($first['conn'])->where('branch_id', $first['branch_id'])
                    ->where('event', $first['event'])->where('is_active', true)->get();
                if ($targets->isEmpty()) continue;

                if (count($group) > self::COALESCE_MAX) {
                    $label = self::EVENTS[$first['event']] ?? $first['event'];
                    $lines = collect($group)->take(10)->pluck('line')->implode("\n");
                    $more  = count($group) > 10 ? "\n… dan " . (count($group) - 10) . ' lainnya' : '';
                    $msg   = "🔔 *{$label} — {$first['branch']}*\n\nJumlah: *" . count($group) . "*\n\n{$lines}{$more}";
                    $dedupe = 'batch:' . md5(collect($group)->pluck('dedupe')->implode(','));
                    foreach ($targets as $tg) self::deliver($tg, $msg, $dedupe, $first['conn']);
                    continue;
                }
                foreach ($group as $it) {
                    foreach ($targets as $tg) self::deliver($tg, $it['message'], $it['dedupe'], $it['conn']);
                }
            } catch (\Throwable $e) {
                Log::warning('[BranchNotify] proses gagal: ' . $e->getMessage());
            }
        }
    }

    /** Kirim pesan uji ke satu tujuan (sinkron). @return array{ok:bool, error:?string} */
    public static function sendTest(BranchNotifyTarget $t): array
    {
        $branch = self::branchName($t->getConnectionName() ?: DB::getDefaultConnection(), (int) $t->branch_id);
        $msg = "✅ *Tes Notifikasi Cabang*\n\nCabang: {$branch}\nEvent: " . (self::EVENTS[$t->event] ?? $t->event)
            . "\nAplikasi: " . setting('company_name', config('app.name')) . "\nWaktu: " . now()->isoFormat('D MMM YYYY, HH:mm');
        return self::send($t, $msg);
    }

    private static function deliver(BranchNotifyTarget $t, string $msg, string $dedupe, string $conn): void
    {
        $key = 'branch-notify:' . $conn . ':' . $t->id . ':' . mb_substr($dedupe, 0, 150);
        try {
            if (!Cache::add($key, 1, now()->addDay())) return; // sudah terkirim (dedup)
        } catch (\Throwable) {
            // cache bermasalah → tetap kirim
        }
        self::send($t, $msg);
    }

    /** @return array{ok:bool, error:?string} */
    private static function send(BranchNotifyTarget $t, string $msg): array
    {
        $ok = false;
        $error = null;
        try {
            $sender = app(BranchNotifySender::class);
            $ok = $t->target_type === 'group'
                ? $sender->toGroup((string) $t->value, $msg)
                : $sender->toNumber((string) $t->value, $msg);
            if (!$ok) $error = 'Gateway WhatsApp menolak pesan.';
        } catch (\Throwable $e) {
            $error = $e->getMessage();
        }
        try {
            $t->forceFill($ok ? ['last_sent_at' => now(), 'last_error' => null] : ['last_error' => Str::limit((string) $error, 480)])->saveQuietly();
        } catch (\Throwable) {
        }
        return ['ok' => $ok, 'error' => $ok ? null : ($error ?: 'Gagal mengirim.')];
    }

    // ── Helper ──────────────────────────────────────────────────────────────

    private static function ticketVars(Ticket $t): array
    {
        try {
            return GroupNotifier::ticketVars($t);
        } catch (\Throwable) {
            return ['nomor_tiket' => (string) $t->ticket_number, 'pelanggan' => '-', 'judul' => (string) ($t->title ?: '-'),
                    'umur' => GroupNotifier::humanAge($t->created_at, now())];
        }
    }

    private static function render(string $tpl, array $vars): string
    {
        $out = preg_replace_callback('/\{([a-z0-9_]+)\}/i', function ($m) use ($vars) {
            if (!array_key_exists($m[1], $vars)) return '-';
            $v = $vars[$m[1]];
            $v = is_scalar($v) || $v === null ? (string) $v : json_encode($v, JSON_UNESCAPED_UNICODE);
            return $v === '' ? '-' : $v;
        }, $tpl);
        return trim((string) $out);
    }

    private static function branchName(string $conn, int $branchId): string
    {
        try {
            return (string) (Branch::on($conn)->whereKey($branchId)->value('name') ?? ('#' . $branchId));
        } catch (\Throwable) {
            return '#' . $branchId;
        }
    }

    private static function conn(Model $m): string
    {
        return $m->getConnectionName() ?: DB::getDefaultConnection();
    }

    /** Koneksi perusahaan untuk command (single-company → hanya A). */
    public static function connections(): array
    {
        return CompanyContext::singleCompany()
            ? [CompanyContext::CONNECTION_A]
            : [CompanyContext::CONNECTION_A, CompanyContext::CONNECTION_B];
    }

    /** Normalisasi nomor WA: hanya digit, awalan 0 → 62. */
    public static function normalizeNumber(string $v): string
    {
        $d = preg_replace('/\D/', '', $v);
        if (str_starts_with($d, '0')) $d = '62' . substr($d, 1);
        return $d;
    }
}
