<?php

namespace App\Http\Controllers\Features;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Zone;
use App\Support\Features\Collector\Collector;
use App\Support\Features\Collector\CollectorDeposit;
use App\Support\Features\Collector\CollectorException;
use App\Support\Features\Collector\CollectorVisit;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * Kolektor: "Tagih Lapangan" — daftar tagihan pelanggan yang ditugaskan, catat bayar tunai / hasil kunjungan,
 * ajukan setoran harian. Permission: collector.tasks (lihat); aksi tulis (*.store) wajib collector.tasks.edit
 * (menu.access). Cakupan data selalu dari Collector::tasks()/isAssigned() — kolektor tidak bisa menagih
 * pelanggan di luar penugasannya walau tahu id invoice-nya.
 * Aksi tulis juga dipakai modul aplikasi staf (app/AppModules/Kolektor) lewat WebProxy.
 */
class CollectorTaskController extends Controller
{
    private function unavailable()
    {
        if (!Collector::ready()) {
            return redirect()->route('dashboard')->with('error', 'Tabel Kolektor Lapangan belum ada. Jalankan php artisan migrate.');
        }
        if (!Collector::enabled()) {
            return redirect()->route('dashboard')->with('error', 'Fitur Kolektor Lapangan sedang nonaktif.');
        }
        return null;
    }

    public function index(Request $request)
    {
        if ($r = $this->unavailable()) return $r;
        $uid = (int) auth()->id();

        $q = Collector::tasks($uid);
        if ($s = trim((string) $request->input('search'))) {
            $like = '%' . addcslashes($s, '%_\\') . '%';
            $q->where(fn ($w) => $w->where('invoices.invoice_number', 'like', $like)
                ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', $like)->orWhere('customer_id', 'like', $like)
                    ->orWhere('address', 'like', $like)->orWhere('installation_address', 'like', $like)));
        }
        $status = (string) $request->input('status', '');
        if ($status === 'overdue') {
            $q->where(fn ($w) => $w->where('invoices.status', 'overdue')->orWhereDate('invoices.due_date', '<', now()->toDateString()));
        } elseif (in_array($status, ['unpaid', 'partial'], true)) {
            $q->where('invoices.status', $status);
        } elseif ($status === 'promise') {
            $q->whereExists(fn ($s) => $s->selectRaw('1')->from('collector_visits')->whereColumn('collector_visits.invoice_id', 'invoices.id')
                ->where('collector_visits.outcome', 'promise'));
        }
        if ($zone = (int) $request->input('zone_id')) {
            $q->whereHas('customer', fn ($c) => $c->where('zone_id', $zone));
        }
        $sort = (string) $request->input('sort', 'area');
        match ($sort) {
            'due'    => $q->orderBy('invoices.due_date')->orderBy('invoices.id'),
            'amount' => $q->orderByRaw('(invoices.total_amount - invoices.paid_amount) DESC')->orderBy('invoices.id'),
            default  => $q->orderBy('zone_name')->orderBy('customer_address')->orderBy('invoices.id'),
        };
        $invoices = $q->paginate(30)->withQueryString();

        $zoneIds = Collector::customers($uid)->whereNotNull('zone_id')->distinct()->pluck('zone_id');
        $zones = Zone::whereIn('id', $zoneIds)->orderBy('name')->get(['id', 'name']);

        [$outN, $outS] = Collector::outstanding($uid);
        [$heldN, $heldS] = Collector::heldCash($uid);
        $today = CollectorVisit::where('user_id', $uid)->where('outcome', 'paid')->where('visited_at', '>=', now()->startOfDay())
            ->selectRaw('COUNT(*) as n, COALESCE(SUM(amount), 0) as s')->toBase()->first();
        $summary = [
            'outstanding_n' => $outN, 'outstanding_sum' => $outS,
            'held_n' => $heldN, 'held_sum' => $heldS,
            'today_n' => (int) ($today->n ?? 0), 'today_sum' => (float) ($today->s ?? 0),
        ];
        $hasAssignments = Collector::hasAssignments($uid);
        $allowPartial = Collector::allowPartial();

        return view('features.collector.tasks.index', compact('invoices', 'zones', 'summary', 'hasAssignments', 'allowPartial', 'status', 'sort'));
    }

    private function findInvoice(int $id): ?Invoice
    {
        return Invoice::with('customer')->find($id);
    }

    public function pay(Request $request, int $invoice)
    {
        if ($r = $this->unavailable()) return $r;
        $data = $request->validate([
            'amount'    => 'required|numeric|min:1',
            'note'      => 'nullable|string|max:200',
            'latitude'  => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
        ]);
        $inv = $this->findInvoice($invoice);
        if (!$inv) return back()->with('error', 'Invoice tidak ditemukan.');

        try {
            $visit = Collector::recordPayment(auth()->user(), $inv, (float) $data['amount'], (string) ($data['note'] ?? ''),
                isset($data['latitude']) ? (float) $data['latitude'] : null, isset($data['longitude']) ? (float) $data['longitude'] : null);
        } catch (CollectorException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        $inv->refresh();
        return back()->with('success', 'Pembayaran tunai ' . Collector::rp($visit->amount) . ' dari ' . ($inv->customer?->name ?? 'pelanggan')
            . ' dicatat (' . ($inv->status === 'paid' ? 'LUNAS' : 'sisa ' . Collector::rp(Collector::remaining($inv))) . ').');
    }

    public function visit(Request $request, int $invoice)
    {
        if ($r = $this->unavailable()) return $r;
        $data = $request->validate([
            'outcome'      => 'required|in:' . implode(',', Collector::VISIT_OUTCOMES),
            'promise_date' => 'nullable|date|required_if:outcome,promise',
            'note'         => 'nullable|string|max:255',
            'latitude'     => 'nullable|numeric|between:-90,90',
            'longitude'    => 'nullable|numeric|between:-180,180',
        ], ['promise_date.required_if' => 'Tanggal janji bayar wajib diisi.']);
        $inv = $this->findInvoice($invoice);
        if (!$inv) return back()->with('error', 'Invoice tidak ditemukan.');

        try {
            $v = Collector::recordVisit(auth()->user(), $inv, $data['outcome'], $data['promise_date'] ?? null, (string) ($data['note'] ?? ''),
                isset($data['latitude']) ? (float) $data['latitude'] : null, isset($data['longitude']) ? (float) $data['longitude'] : null);
        } catch (CollectorException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Kunjungan dicatat: ' . $v->outcomeLabel()
            . ($v->promise_date ? ' (' . $v->promise_date->format('d/m/Y') . ')' : '') . '.');
    }

    public function deposits(Request $request)
    {
        if ($r = $this->unavailable()) return $r;
        $uid = (int) auth()->id();

        [$heldN, $heldS] = Collector::heldCash($uid);
        $collections = Collector::undeposited($uid)->with(['customer:id,name,customer_id', 'invoice:id,invoice_number'])
            ->orderBy('collector_visits.visited_at')->limit(200)->get();
        $deposits = CollectorDeposit::where('user_id', $uid)->with('reviewer:id,name')->latest('id')->paginate(15)->withQueryString();

        return view('features.collector.tasks.deposits', compact('heldN', 'heldS', 'collections', 'deposits'));
    }

    public function storeDeposit(Request $request)
    {
        if ($r = $this->unavailable()) return $r;
        $data = $request->validate([
            'declared_amount' => 'required|numeric|min:0',
            'deposit_date'    => 'nullable|date|before_or_equal:today',
            'note'            => 'nullable|string|max:255',
        ], ['deposit_date.before_or_equal' => 'Tanggal setoran tidak boleh di masa depan.']);

        try {
            $d = Collector::submitDeposit(auth()->user(), (float) $data['declared_amount'], (string) ($data['note'] ?? ''),
                !empty($data['deposit_date']) ? Carbon::parse($data['deposit_date']) : null);
        } catch (CollectorException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        $diff = $d->declaredVariance();
        return back()->with('success', "Setoran {$d->number} diajukan: " . Collector::rp($d->declared_amount) . " untuk {$d->collections_count} tagihan (tertagih "
            . Collector::rp($d->expected_amount) . ($diff != 0.0 ? ', selisih ' . Collector::rp($diff) : '') . '). Menunggu diterima kasir.');
    }
}
