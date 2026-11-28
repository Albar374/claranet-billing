<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\CustomerContract;
use App\Models\CustomerNotification;
use App\Models\CustomerSurvey;
use App\Models\Incident;
use App\Models\Invoice;
use App\Models\PromoCredit;
use App\Models\PromoReferral;
use App\Models\WalletTopup;
use App\Models\WalletTransaction;
use App\Services\CompanyContext;
use App\Support\Features\BoostView;
use App\Support\Features\Contract;
use App\Support\Features\Csat;
use App\Support\Features\CustomerNotifier;
use App\Support\Features\Promo;
use App\Support\Features\Upgrade\PackageChange;
use App\Support\Features\Wallet;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * API aplikasi pelanggan (Sanctum) — fitur tambahan yang sudah ada di portal web:
 * Saldo, Kontrak Digital, Info Gangguan, Ajak Teman (referal), Survei Kepuasan, dan app-config
 * (saklar fitur untuk menyembunyikan menu). Route: routes/features/customer_app_api.php.
 *
 * Semua data dibatasi ke pelanggan pemilik token. Koneksi DB = koneksi model pelanggan
 * (middleware api.company sudah memindah default DB ke perusahaan pemilik token).
 * Fitur mati / tabel belum ada → 200 dengan enabled=false (aplikasi cukup menyembunyikan menu);
 * aksi tulis pada fitur mati → 404 {success:false, enabled:false}.
 */
class CustomerAppApiController extends Controller
{
    private const PER_PAGE = 15;
    private const TOPUP_PRESETS = [50000, 100000, 150000, 200000, 300000, 500000];
    private const DOKU_BANKS = ['BCA', 'BNI', 'BRI', 'MANDIRI', 'CIMB', 'PERMATA', 'BSI'];

    // ── Util ─────────────────────────────────────────────────────────────────

    /** Pelanggan pemilik token (null bila token bukan milik Customer, mis. token staf). */
    private function me(Request $request): ?Customer
    {
        $c = $request->user('customer');
        return $c instanceof Customer ? $c : null;
    }

    private function conn(Customer $c): string
    {
        return $c->getConnectionName() ?: DB::getDefaultConnection();
    }

    private function unauthenticated(): JsonResponse
    {
        return response()->json(['success' => false, 'message' => 'Unauthenticated.'], 401);
    }

    private function disabled(string $message): JsonResponse
    {
        return response()->json(['success' => false, 'enabled' => false, 'message' => $message], 404);
    }

    private function hasTable(string $conn, string $table): bool
    {
        try {
            return Schema::connection($conn)->hasTable($table);
        } catch (\Throwable) {
            return false;
        }
    }

    /** Evaluasi saklar fitur opsional; kelas/tabel/setting bermasalah → false (tidak pernah 500). */
    private function flag(callable $check): bool
    {
        try {
            return (bool) $check();
        } catch (\Throwable) {
            return false;
        }
    }

    private function iso($v): ?string
    {
        return $v instanceof \DateTimeInterface ? $v->format(\DateTimeInterface::ATOM) : null;
    }

    private function meta($page): array
    {
        return [
            'current_page' => $page->currentPage(),
            'last_page'    => $page->lastPage(),
            'total'        => $page->total(),
            'per_page'     => $page->perPage(),
        ];
    }

    // ── Saklar fitur ─────────────────────────────────────────────────────────

    private function walletOn(Customer $c): bool
    {
        return $this->flag(fn () => class_exists(Wallet::class) && Wallet::enabled() && Wallet::ready($this->conn($c)));
    }

    private function contractReady(Customer $c): bool
    {
        return $this->flag(fn () => class_exists(Contract::class) && Contract::ready($this->conn($c)));
    }

    private function promoOn(): bool
    {
        return $this->flag(fn () => class_exists(Promo::class) && Promo::ready()
            && (string) Promo::setting('promo_referral_enabled') === '1');
    }

    private function csatOn(Customer $c): bool
    {
        return $this->flag(function () use ($c) {
            if (!class_exists(Csat::class) || !Csat::ready($this->conn($c))) return false;
            $cfg = Csat::settings();
            return $cfg['csat_enabled'] || $cfg['nps_enabled'];
        });
    }

    private function incidentsReady(Customer $c): bool
    {
        $conn = $this->conn($c);
        return $this->hasTable($conn, 'incidents') && $this->hasTable($conn, 'incident_customers');
    }

    private function dokuOn(): bool
    {
        return $this->flag(fn () => app(\App\Services\DokuService::class)->isEnabled());
    }

    // ═════════════════════════════════════════════════════════════════════════
    //  SALDO
    // ═════════════════════════════════════════════════════════════════════════

    /** GET /api/pelanggan/saldo?page= — saldo, mutasi (15/hal), info top up. */
    public function wallet(Request $request)
    {
        if (!$c = $this->me($request)) return $this->unauthenticated();

        if (!$this->walletOn($c)) {
            return response()->json([
                'success' => true, 'enabled' => false, 'balance' => 0, 'auto_pay' => false,
                'transactions' => [], 'meta' => ['current_page' => 1, 'last_page' => 1, 'total' => 0, 'per_page' => self::PER_PAGE],
                'topup' => null,
            ]);
        }

        $conn = $this->conn($c);

        // Sama dengan portal: kembali dari halaman gateway → cek status top up pending terbaru (maks 3).
        // Wallet::syncTopup menangkap error gateway sendiri.
        if ((int) $request->query('page', 1) <= 1 && $this->hasTable($conn, 'wallet_topups')) {
            WalletTopup::on($conn)->where('customer_id', $c->id)->where('status', 'pending')
                ->where('created_at', '>=', now()->subDay())->latest('id')->limit(3)->get()
                ->each(fn (WalletTopup $t) => Wallet::syncTopup($t));
        }

        $wallet = Wallet::account($c);
        $page   = WalletTransaction::on($conn)->where('customer_id', $c->id)->latest('id')->paginate(self::PER_PAGE);

        return response()->json([
            'success'      => true,
            'enabled'      => true,
            'balance'      => (float) $wallet->balance,
            'auto_pay'     => (bool) $wallet->auto_pay,
            'transactions' => collect($page->items())->map(fn (WalletTransaction $t) => $this->fmtWalletTx($t))->values(),
            'meta'         => $this->meta($page),
            'topup'        => $this->topupInfo($c),
        ]);
    }

    private function fmtWalletTx(WalletTransaction $t): array
    {
        $amount = (float) $t->amount;
        return [
            'id'            => $t->id,
            'type'          => $t->type,
            'label'         => $t->typeLabel(),
            'amount'        => abs($amount),
            'direction'     => $amount >= 0 ? 'in' : 'out',
            'description'   => $t->note ?: $t->reference,
            'reference'     => $t->reference,
            'invoice_id'    => $t->invoice_id,
            'balance_after' => (float) $t->balance_after,
            'created_at'    => $this->iso($t->created_at),
        ];
    }

    /** Info top up persis seperti kartu "Top Up Saldo" di portal. */
    private function topupInfo(Customer $c): array
    {
        $online = Wallet::gatewayAvailable();
        $min = Wallet::minTopup();
        $max = Wallet::maxTopup();
        $conn = $this->conn($c);

        $pending = [];
        if ($this->hasTable($conn, 'wallet_topups')) {
            $pending = WalletTopup::on($conn)->where('customer_id', $c->id)->where('status', 'pending')
                ->whereNotNull('payment_url')
                ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                ->latest('id')->limit(3)->get()
                ->map(fn (WalletTopup $t) => [
                    'id'          => $t->id,
                    'order_id'    => $t->order_id,
                    'amount'      => (float) $t->amount,
                    'payment_url' => $t->payment_url,
                    'expires_at'  => $this->iso($t->expires_at),
                    'created_at'  => $this->iso($t->created_at),
                ])->values()->all();
        }

        return [
            'online'       => $online,
            'gateway'      => $online ? 'doku' : null,
            'min'          => $min,
            'max'          => $max,
            'presets'      => array_values(array_filter(self::TOPUP_PRESETS, fn ($p) => $p >= $min && $p <= $max)),
            'methods'      => $online ? ['QRIS', 'Virtual Account', 'E-Wallet'] : ['Kasir / Admin'],
            'instructions' => $online
                ? 'Minimal ' . Wallet::rp($min) . ' · maksimal ' . Wallet::rp($max) . '. Bayar via QRIS / Virtual Account / e-wallet.'
                : 'Top up online belum tersedia. Silakan top up melalui kasir / admin kami.',
            'pending'      => $pending,
        ];
    }

    /** POST /api/pelanggan/saldo/topup {amount} → link pembayaran gateway (buka di browser). */
    public function walletTopup(Request $request)
    {
        if (!$c = $this->me($request)) return $this->unauthenticated();
        if (!$this->walletOn($c)) return $this->disabled('Fitur saldo belum tersedia.');

        $data = $request->validate(['amount' => 'required|integer|min:' . Wallet::minTopup() . '|max:' . Wallet::maxTopup()]);
        if (!Wallet::gatewayAvailable()) {
            return response()->json(['success' => false, 'message' => 'Top up online belum tersedia. Silakan top up melalui kasir/admin.'], 422);
        }
        try {
            $t = Wallet::createTopup($c, (float) $data['amount']);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => 'Gagal membuat top up: ' . $e->getMessage()], 422);
        }

        return response()->json([
            'success'     => true,
            'message'     => 'Silakan selesaikan pembayaran.',
            'order_id'    => $t->order_id,
            'amount'      => (float) $t->amount,
            'payment_url' => $t->payment_url,
            'expires_at'  => $this->iso($t->expires_at),
        ]);
    }

    /** POST /api/pelanggan/saldo/bayar/{invoiceId} — bayar sisa tagihan dari saldo. */
    public function walletPayInvoice(Request $request, int $invoiceId)
    {
        if (!$c = $this->me($request)) return $this->unauthenticated();
        if (!$this->walletOn($c)) return $this->disabled('Fitur saldo belum tersedia.');

        $invoice = Invoice::on($this->conn($c))->where('customer_id', $c->id)->find($invoiceId);
        if (!$invoice) return response()->json(['success' => false, 'message' => 'Tagihan tidak ditemukan.'], 404);

        try {
            $p = Wallet::payInvoice($invoice);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage(), 'balance' => Wallet::balance($c)], 422);
        }

        return response()->json([
            'success' => true,
            'message' => $p ? "Tagihan {$invoice->invoice_number} berhasil dibayar dari saldo." : 'Tagihan sudah lunas.',
            'paid'    => (bool) $p,
            'balance' => Wallet::balance($c),
        ]);
    }

    // ═════════════════════════════════════════════════════════════════════════
    //  KONTRAK DIGITAL
    // ═════════════════════════════════════════════════════════════════════════

    /**
     * GET /api/pelanggan/kontrak — kontrak terbaru (bukan void). Sama seperti kartu di Profil portal,
     * kontrak yang sudah ada tetap ditampilkan walau saklar contract_enabled dimatikan.
     */
    public function contract(Request $request)
    {
        if (!$c = $this->me($request)) return $this->unauthenticated();

        $enabled = $this->flag(fn () => class_exists(Contract::class) && Contract::enabled());
        if (!$this->contractReady($c)) {
            return response()->json(['success' => true, 'enabled' => false, 'contract' => null]);
        }

        $k = Contract::forCustomer($c);

        return response()->json([
            'success'  => true,
            'enabled'  => $enabled,
            'contract' => $k ? $this->fmtContract($k) : null,
        ]);
    }

    private function fmtContract(CustomerContract $k): array
    {
        return [
            'number'       => $k->number,
            'status'       => $k->status,
            'status_label' => Contract::statusLabel((string) $k->status),
            'signed'       => $k->isSigned(),
            'signer_name'  => $k->isSigned() ? $k->signer_name : null,
            'signed_at'    => $this->iso($k->signed_at),
            'sent_at'      => $this->iso($k->sent_at),
            'created_at'   => $this->iso($k->created_at),
            // Halaman tanda tangan publik (token) — hanya selama masih bisa ditandatangani.
            'sign_url'     => $k->isSignable() ? Contract::signUrl($k) : null,
            // PDF publik via token (/kontrak/{token}/pdf) — bisa dibuka tanpa sesi login.
            'pdf_url'      => $k->isSigned() ? Contract::pdfUrl($k) : null,
        ];
    }

    // ═════════════════════════════════════════════════════════════════════════
    //  INFO GANGGUAN
    // ═════════════════════════════════════════════════════════════════════════

    /**
     * GET /api/pelanggan/gangguan — insiden aktif (belum resolved) yang:
     *   - mengenai pelanggan ini (snapshot incident_customers, atau area zona/ODP/OLT pelanggan), atau
     *   - global (seluruh jaringan), atau
     *   - publik (memang tampil di halaman /status) → affects_me=false.
     * Insiden non-publik yang tidak mengenai pelanggan TIDAK pernah dikirim.
     */
    public function incidents(Request $request)
    {
        if (!$c = $this->me($request)) return $this->unauthenticated();
        if (!$this->incidentsReady($c)) {
            return response()->json(['success' => true, 'enabled' => false, 'items' => []]);
        }

        $conn = $this->conn($c);
        $mine = DB::connection($conn)->table('incident_customers')->where('customer_id', $c->id)
            ->pluck('incident_id')->map(fn ($v) => (int) $v)->all();

        // Pelanggan baru (setelah snapshot dibuat) tetap terdeteksi lewat area langsung.
        $areas = array_filter([
            'zone' => (int) $c->zone_id,
            'odp'  => (int) $c->odp_id,
            'olt'  => (int) $c->olt_device_id,
        ]);
        if ($areas && $this->hasTable($conn, 'incident_areas')) {
            $byArea = DB::connection($conn)->table('incident_areas')
                ->where(function ($w) use ($areas) {
                    foreach ($areas as $type => $id) {
                        $w->orWhere(fn ($q) => $q->where('area_type', $type)->where('area_id', $id));
                    }
                })
                ->pluck('incident_id')->map(fn ($v) => (int) $v)->all();
            $mine = array_values(array_unique(array_merge($mine, $byArea)));
        }

        $rows = Incident::on($conn)->active()
            ->where(function ($w) use ($mine) {
                $w->where('is_global', true)->orWhere('is_public', true);
                if ($mine) $w->orWhereIn('id', $mine);
            })
            ->with(['updates' => fn ($q) => $q->limit(1)])
            ->orderByDesc('started_at')->orderByDesc('id')
            ->limit(50)->get();

        $items = $rows->map(function (Incident $i) use ($mine) {
            $last = $i->updates->first();
            return [
                'id'             => $i->id,
                'code'           => $i->code,
                'title'          => $i->title,
                'status'         => $i->status,
                'status_label'   => $i->statusLabel(),
                'severity'       => $i->severity,
                'severity_label' => $i->severityLabel(),
                'is_maintenance' => $i->severity === 'maintenance',
                'is_global'      => (bool) $i->is_global,
                'started_at'     => $this->iso($i->started_at ?? $i->created_at),
                'estimated_end'  => $this->iso($i->eta_at),
                'message'        => $last?->message ?: $i->description,
                'updated_at'     => $this->iso($last?->created_at ?? $i->updated_at),
                'affects_me'     => (bool) $i->is_global || in_array((int) $i->id, $mine, true),
            ];
        })
            // Yang mengenai pelanggan didahulukan.
            ->sortByDesc(fn ($x) => $x['affects_me'] ? 1 : 0)->values();

        return response()->json([
            'success' => true,
            'enabled' => true,
            'items'   => $items,
            'status_page_url' => Route::has('status.public') ? route('status.public') : null,
        ]);
    }

    // ═════════════════════════════════════════════════════════════════════════
    //  AJAK TEMAN (referal)
    // ═════════════════════════════════════════════════════════════════════════

    /** GET /api/pelanggan/promo — sama dengan halaman portal /pelanggan/ajak-teman. */
    public function promo(Request $request)
    {
        if (!$c = $this->me($request)) return $this->unauthenticated();
        if (!$this->promoOn()) {
            return response()->json(['success' => true, 'enabled' => false]);
        }

        $code = Promo::referralCodeFor($c); // dibuat sekali bila belum ada (sama dengan portal)
        $conn = Promo::connOf($c);

        $referrals = PromoReferral::where('conn', $conn)->where('referrer_customer_id', $c->id)->latest('id')->limit(50)->get();
        $names = $referrals->isNotEmpty()
            ? Customer::on($conn)->whereIn('id', $referrals->pluck('referee_customer_id'))->pluck('name', 'id')->all()
            : [];
        $credit = (float) PromoCredit::where('conn', $conn)->where('customer_id', $c->id)->where('status', 'pending')->sum('amount');

        $rewardType = (string) Promo::setting('promo_referral_reward_type');
        $rewardLabel = $rewardType === 'points'
            ? number_format((int) Promo::setting('promo_referral_reward_points'), 0, ',', '.') . ' poin'
            : Promo::rupiah((float) Promo::setting('promo_referral_reward_amount')) . ($rewardType === 'wallet' ? ' saldo' : ' potongan tagihan');

        $statusLabels = ['rewarded' => 'Berhasil', 'pending' => 'Menunggu'];

        return response()->json([
            'success'        => true,
            'enabled'        => true,
            'code'           => $code,
            'share_url'      => Promo::shareUrl($code),
            'share_text'     => Promo::shareText($c, $code),
            'reward'         => [
                'type'   => $rewardType,
                'label'  => $rewardLabel,
                'points' => $rewardType === 'points' ? (int) Promo::setting('promo_referral_reward_points') : null,
                'amount' => $rewardType === 'points' ? null : (float) Promo::setting('promo_referral_reward_amount'),
            ],
            'referee_benefit' => Promo::refereeDiscountLabel(),
            'pending_credit'  => $credit,
            'summary'         => [
                'total'    => $referrals->count(),
                'rewarded' => $referrals->where('status', 'rewarded')->count(),
                'pending'  => $referrals->where('status', 'pending')->count(),
            ],
            'referrals'       => $referrals->map(function (PromoReferral $r) use ($names, $statusLabels) {
                // Nama teman disamarkan persis seperti portal (kata pertama, sisa setelah 3 huruf = *).
                $nm = (string) ($names[$r->referee_customer_id] ?? 'Teman');
                $first = trim(Str::before($nm, ' ')) ?: $nm;
                return [
                    'name'         => Str::mask($first, '*', 3),
                    'status'       => $r->status,
                    'status_label' => $statusLabels[$r->status] ?? 'Batal',
                    'reward_label' => $r->status === 'rewarded'
                        ? '+' . ($r->reward_type === 'points'
                            ? number_format((float) $r->reward_value, 0, ',', '.') . ' poin'
                            : Promo::rupiah((float) $r->reward_value))
                        : null,
                    'created_at'   => $this->iso($r->created_at),
                ];
            })->values(),
        ]);
    }

    // ═════════════════════════════════════════════════════════════════════════
    //  SURVEI KEPUASAN (CSAT / NPS)
    // ═════════════════════════════════════════════════════════════════════════

    /** GET /api/pelanggan/csat/pending — survei milik pelanggan yang belum dijawab & belum kedaluwarsa. */
    public function csatPending(Request $request)
    {
        if (!$c = $this->me($request)) return $this->unauthenticated();
        if (!$this->csatOn($c)) {
            return response()->json(['success' => true, 'enabled' => false, 'items' => []]);
        }

        $conn = $this->conn($c);
        $rows = CustomerSurvey::on($conn)->where('customer_id', $c->id)
            ->whereNull('responded_at')
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->latest('id')->limit(20)->get();

        $ticketNos = [];
        $ticketIds = $rows->pluck('ticket_id')->filter()->unique()->values()->all();
        if ($ticketIds) {
            $ticketNos = DB::connection($conn)->table('tickets')->whereIn('id', $ticketIds)->pluck('ticket_number', 'id')->all();
        }

        return response()->json([
            'success' => true,
            'enabled' => true,
            'items'   => $rows->map(fn (CustomerSurvey $s) => $this->fmtSurvey($s, $ticketNos[$s->ticket_id] ?? null))->values(),
        ]);
    }

    private function fmtSurvey(CustomerSurvey $s, ?string $ticketNo): array
    {
        $nps = $s->isNps();
        return [
            'id'                => $s->id,
            'kind'              => $s->kind,                       // csat | nps
            'ticket_id'         => $s->ticket_id,
            'ticket_number'     => $ticketNo,
            'ticket_type'       => $s->ticket_type,
            'ticket_type_label' => Csat::TYPE_LABELS[$s->ticket_type] ?? null,
            'title'             => $nps ? 'Survei Kepuasan Layanan' : 'Bagaimana layanan kami?',
            'question'          => $nps
                ? 'Seberapa besar kemungkinan Anda merekomendasikan layanan kami kepada teman atau keluarga?'
                : 'Beri penilaian 1-5 bintang untuk penanganan tiket' . ($ticketNo ? " {$ticketNo}" : '') . '.',
            'scale'             => $nps ? ['min' => 0, 'max' => 10] : ['min' => 1, 'max' => 5],
            'aspects'           => $nps ? [] : collect(Csat::ASPECTS)->map(fn ($label, $key) => ['key' => $key, 'label' => $label])->values()->all(),
            'expires_at'        => $this->iso($s->expires_at),
            'created_at'        => $this->iso($s->created_at),
        ];
    }

    /**
     * POST /api/pelanggan/csat/{id} — jawab survei (aturan validasi = halaman publik /survei/{token}).
     * CSAT: {rating 1-5, aspect_speed?, aspect_friendliness?, aspect_quality? (1-5), comment?}
     * NPS : {nps_score 0-10, comment?}
     */
    public function csatSubmit(Request $request, int $id)
    {
        if (!$c = $this->me($request)) return $this->unauthenticated();
        if (!$this->csatOn($c)) return $this->disabled('Fitur survei belum tersedia.');

        $conn = $this->conn($c);
        $survey = CustomerSurvey::on($conn)->where('customer_id', $c->id)->find($id);
        if (!$survey) return response()->json(['success' => false, 'message' => 'Survei tidak ditemukan.'], 404);

        $rules = ['comment' => 'nullable|string|max:1000'];
        if ($survey->isNps()) {
            $rules['nps_score'] = 'required|integer|between:0,10';
        } else {
            $rules['rating'] = 'required|integer|between:1,5';
            foreach (array_keys(Csat::ASPECTS) as $a) $rules[$a] = 'nullable|integer|between:1,5';
        }
        $data = $request->validate($rules, [
            'rating.required'    => 'Silakan pilih jumlah bintang.',
            'nps_score.required' => 'Silakan pilih nilai 0-10.',
        ]);

        // Kunci baris supaya dua kiriman bersamaan tidak sama-sama tersimpan.
        $result = DB::connection($conn)->transaction(function () use ($conn, $survey, $data) {
            $s = CustomerSurvey::on($conn)->whereKey($survey->id)->lockForUpdate()->first();
            if (!$s || $s->isResponded()) return 'responded';
            if ($s->isExpired()) return 'expired';
            if (!$s->opened_at) $s->opened_at = now();
            Csat::submit($s, $data);
            return 'ok';
        });

        if ($result !== 'ok') {
            return response()->json([
                'success' => false,
                'message' => $result === 'expired' ? 'Masa berlaku survei sudah habis.' : 'Survei ini sudah dijawab.',
            ], 422);
        }

        return response()->json(['success' => true, 'message' => 'Terima kasih atas penilaian Anda.']);
    }

    // ═════════════════════════════════════════════════════════════════════════
    //  NOTIFIKASI (feed polling — aplikasi tanpa Firebase)
    // ═════════════════════════════════════════════════════════════════════════

    private const FEED_LIMIT = 20;

    /**
     * GET /api/pelanggan/notifikasi/feed?after_id=N — notifikasi baru milik pelanggan (id > after_id),
     * maks 20, urut id naik. Dipanggil berkala oleh aplikasi (WorkManager) + saat aplikasi dibuka.
     * Tanpa after_id (instal pertama) → data kosong, hanya latest_id (supaya tidak membanjiri HP);
     * aplikasi menyimpan latest_id lalu memakainya sebagai after_id berikutnya (termasuk 0).
     */
    public function notificationFeed(Request $request)
    {
        if (!$c = $this->me($request)) return $this->unauthenticated();
        $conn = $this->conn($c);

        $enabled = $this->flag(fn () => CustomerNotifier::enabled());
        $poll = CustomerNotifier::pollMinutes();
        $empty = ['success' => true, 'enabled' => false, 'poll_minutes' => $poll, 'latest_id' => 0,
            'unread_count' => 0, 'has_more' => false, 'data' => []];
        if (!$this->hasTable($conn, 'customer_notifications')) return response()->json($empty);

        $base = CustomerNotification::on($conn)->where('customer_id', $c->id);
        $latest = (int) (clone $base)->max('id');
        $unread = (clone $base)->whereNull('read_at')->count();

        $data = collect();
        $hasMore = false;
        $after = $request->query('after_id');
        if ($enabled && is_scalar($after) && preg_match('/^\d+$/', (string) $after)) {
            $rows = (clone $base)->where('id', '>', (int) $after)->orderBy('id')->limit(self::FEED_LIMIT + 1)->get();
            $hasMore = $rows->count() > self::FEED_LIMIT;
            $data = $rows->take(self::FEED_LIMIT)->map(fn (CustomerNotification $n) => [
                'id'         => $n->id,
                'type'       => $n->type,
                'title'      => $n->title,
                'body'       => $n->body,
                'url'        => $n->url,
                'read'       => $n->read_at !== null,
                'created_at' => $this->iso($n->created_at),
                'target'     => CustomerNotifier::targetFor($n),
            ])->values();
        }

        return response()->json([
            'success'      => true,
            'enabled'      => $enabled,
            'poll_minutes' => $poll,
            'latest_id'    => $latest,
            'unread_count' => $unread,
            'has_more'     => $hasMore,
            'data'         => $data,
        ]);
    }

    // ═════════════════════════════════════════════════════════════════════════
    //  APP CONFIG
    // ═════════════════════════════════════════════════════════════════════════

    /** GET /api/pelanggan/app-config — fitur yang aktif untuk pelanggan ini (untuk menampilkan/menyembunyikan menu). */
    public function appConfig(Request $request)
    {
        if (!$c = $this->me($request)) return $this->unauthenticated();
        $conn = $this->conn($c);

        $upgradeReady = $this->flag(fn () => class_exists(PackageChange::class) && PackageChange::tablesReady());
        $wallet = $this->walletOn($c);
        $doku = $this->dokuOn();
        $contractReady = $this->contractReady($c);

        $features = [
            'boost'          => $this->flag(fn () => class_exists(BoostView::class) && BoostView::available($conn)),
            'upgrade'        => $upgradeReady && $this->flag(fn () => PackageChange::enabled('upgrade_portal_enabled')),
            'downgrade'      => $upgradeReady && $this->flag(fn () => PackageChange::enabled('upgrade_portal_enabled') && PackageChange::enabled('upgrade_allow_downgrade')),
            'cuti'           => $upgradeReady && $this->hasTable($conn, 'subscription_holds')
                                    && $this->flag(fn () => PackageChange::enabled('upgrade_hold_enabled')),
            'wallet'         => $wallet,
            'wallet_topup'   => $wallet && $this->flag(fn () => Wallet::gatewayAvailable()),
            // Menu kontrak tampil bila fitur aktif ATAU pelanggan sudah punya kontrak (sama dengan Profil portal).
            'contract'       => $contractReady && ($this->flag(fn () => Contract::enabled()) || $this->flag(fn () => Contract::forCustomer($c) !== null)),
            'promo'          => $this->promoOn(),
            'csat'           => $this->csatOn($c),
            'incidents'      => $this->incidentsReady($c),
            'device_remote'  => !empty($c->genieacs_device_id),
            'online_payment' => $doku,
            // Feed notifikasi (GET /api/pelanggan/notifikasi/feed) — polling tiap notif_poll_minutes.
            'notifications'  => $this->flag(fn () => CustomerNotifier::enabled()) && $this->hasTable($conn, 'customer_notifications'),
            // Chat CS di aplikasi (GET/POST /api/pelanggan/chat) & bayar otomatis dari saldo.
            'chat'           => $this->flag(fn () => \App\Support\Features\AppChat::enabled()),
            'autopay'        => $wallet && $this->flag(fn () => Wallet::enabled()),
            'quality'        => $this->flag(fn () => \App\Support\Features\Quality\ConnectionQuality::enabled()), // KUALITAS KONEKSI (GET kualitas)
            'prepaid'        => $this->flag(fn () => \App\Support\Features\Prepaid\Prepaid::available($conn) && \App\Support\Features\Prepaid\Prepaid::isPrepaid($c)), // PAKET PRABAYAR (C3)
            'bank_transfer'  => $this->flag(fn () => \App\Support\Features\BankMutation\BankMutation::available($conn)), // MUTASI BANK: GET invoices/{id}/transfer (C3)
            'loyalty'        => $this->flag(fn () => \App\Support\Features\Loyalty\Loyalty::available($conn) && \App\Support\Features\Loyalty\Loyalty::eligible($c)), // POIN LOYALITAS: GET poin, POST poin/tukar (C2)
            'fup'            => $this->flag(fn () => \App\Support\Features\Fup\Fup::appliesTo($c)), // FUP & NIGHT BOOST: GET fup, POST fup/topup (C1)
        ];

        $gateways = $doku ? [[
            'code'    => 'doku',
            'name'    => 'DOKU',
            'methods' => ['checkout', 'va', 'qris'],
            'banks'   => self::DOKU_BANKS,
        ]] : [];

        $signup = $this->flag(fn () => Route::has('signup.form') && \App\Services\Signup\SignupService::enabled());

        $logo = null;
        try { $logo = storage_url(brand_logo_path()); } catch (\Throwable) {}

        return response()->json([
            'success'          => true,
            'features'         => $features,
            'payment_gateways' => $gateways,
            'notif_poll_minutes' => CustomerNotifier::pollMinutes(),
            'signup_url'       => $signup ? route('signup.form') : null,
            'status_page_url'  => $features['incidents'] && Route::has('status.public') ? route('status.public') : null,
            'company'          => [
                'code'        => $conn === CompanyContext::CONNECTION_B ? 'b' : 'a',
                'name'        => $this->companyName($conn),
                'logo_url'    => $logo,
                'cs_whatsapp' => (string) setting('contact_cs_whatsapp', ''),
                'cs_phone'    => (string) setting('contact_cs_phone', ''),
            ],
        ]);
    }

    /** Nama perusahaan sesuai koneksi (perusahaan B memakai company_b_name bila diisi). */
    private function companyName(string $conn): string
    {
        if ($conn === CompanyContext::CONNECTION_B && !CompanyContext::singleCompany()) {
            $b = trim((string) setting('company_b_name', ''));
            if ($b !== '') return $b;
        }
        return (string) setting('company_name', config('app.name'));
    }
}
