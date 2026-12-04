<?php

namespace App\Http\Controllers\Features;

use App\Http\Controllers\Controller;
use App\Models\ComplaintType;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Ticket;
use App\Services\AppNotificationService;
use App\Support\Features\PartnerApi\ApiKey;
use App\Support\Features\PartnerApi\PartnerApiMiddleware;
use App\Support\Features\PartnerApi\Serializer;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * API mitra v1 (/api/partner/v1/*). Baca-saja + buat tiket. Konteks perusahaan & kunci sudah disiapkan oleh
 * PartnerApiMiddleware (default koneksi = perusahaan pemilik kunci). Semua respons JSON:
 *   daftar : { success, data: [...], meta: {current_page, per_page, total, last_page} }
 *   detail : { success, data: {...} }
 *   galat  : { success: false, message, errors? }
 */
class PartnerApiController extends Controller
{
    private function key(Request $request): ApiKey
    {
        return $request->attributes->get('partner_key');
    }

    private function denyScope(Request $request, string $scope): ?JsonResponse
    {
        return $this->key($request)->hasScope($scope)
            ? null
            : PartnerApiMiddleware::error(403, "Kunci API tidak memiliki scope '{$scope}'.");
    }

    private function nominal(Request $request): bool
    {
        return $this->key($request)->hasScope('nominal.read');
    }

    private function notFound(string $what): JsonResponse
    {
        return PartnerApiMiddleware::error(404, "{$what} tidak ditemukan.");
    }

    /** Validasi query umum daftar. Mengembalikan [perPage, order] atau JsonResponse 422. */
    private function listParams(Request $request, array $extra = []): array|JsonResponse
    {
        $v = Validator::make($request->query(), array_merge([
            'per_page'      => 'nullable|integer|min:1|max:100',
            'page'          => 'nullable|integer|min:1',
            'order'         => 'nullable|in:asc,desc',
            'updated_since' => 'nullable|date',
        ], $extra));
        if ($v->fails()) {
            return response()->json(['success' => false, 'message' => 'Parameter tidak valid.', 'errors' => $v->errors()], 422);
        }
        return [(int) ($request->query('per_page') ?: 25), $request->query('order') === 'asc' ? 'asc' : 'desc'];
    }

    private function applyUpdatedSince(Builder $q, Request $request, string $table): void
    {
        if ($request->filled('updated_since')) {
            $q->where($table . '.updated_at', '>=', Carbon::parse((string) $request->query('updated_since')));
        }
    }

    private function listResponse(LengthAwarePaginator $p, callable $map): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data'    => collect($p->items())->map($map)->values(),
            'meta'    => [
                'current_page' => $p->currentPage(),
                'per_page'     => $p->perPage(),
                'total'        => $p->total(),
                'last_page'    => $p->lastPage(),
            ],
        ]);
    }

    // ── Pelanggan ────────────────────────────────────────────────────────────
    public function customers(Request $request): JsonResponse
    {
        if ($r = $this->denyScope($request, 'customers.read')) return $r;
        $params = $this->listParams($request, ['status' => 'nullable|string|max:30', 'search' => 'nullable|string|max:100', 'isolated' => 'nullable|in:0,1,true,false']);
        if ($params instanceof JsonResponse) return $params;
        [$perPage, $order] = $params;

        $q = Customer::query()->with(['package:id,name,price', 'zone:id,name']);
        if ($request->filled('status')) $q->where('status', (string) $request->query('status'));
        if ($request->filled('isolated')) {
            in_array((string) $request->query('isolated'), ['1', 'true'], true)
                ? $q->where('service_status', 'isolir')
                : $q->where(fn ($w) => $w->whereNull('service_status')->orWhere('service_status', '!=', 'isolir'));
        }
        if ($request->filled('search')) {
            $s = '%' . addcslashes((string) $request->query('search'), '%_\\') . '%';
            $q->where(fn ($w) => $w->where('name', 'like', $s)->orWhere('customer_id', 'like', $s));
        }
        $this->applyUpdatedSince($q, $request, 'customers');
        $nominal = $this->nominal($request);
        return $this->listResponse($q->orderBy('id', $order)->paginate($perPage)->withQueryString(), fn ($c) => Serializer::customer($c, $nominal));
    }

    public function customer(Request $request, int $id): JsonResponse
    {
        if ($r = $this->denyScope($request, 'customers.read')) return $r;
        $c = Customer::query()->with(['package:id,name,price', 'zone:id,name'])->find($id);
        if (!$c) return $this->notFound('Pelanggan');
        return response()->json(['success' => true, 'data' => Serializer::customer($c, $this->nominal($request))]);
    }

    // ── Tagihan ──────────────────────────────────────────────────────────────
    public function invoices(Request $request): JsonResponse
    {
        if ($r = $this->denyScope($request, 'invoices.read')) return $r;
        $params = $this->listParams($request, [
            'status' => 'nullable|string|max:20', 'customer_id' => 'nullable|integer|min:1', 'period' => 'nullable|date_format:Y-m',
        ]);
        if ($params instanceof JsonResponse) return $params;
        [$perPage, $order] = $params;

        $q = Invoice::query();
        if ($request->filled('status')) $q->where('status', (string) $request->query('status'));
        if ($request->filled('customer_id')) $q->where('customer_id', (int) $request->query('customer_id'));
        if ($request->filled('period')) {
            $start = Carbon::createFromFormat('Y-m', (string) $request->query('period'))->startOfMonth();
            $q->whereBetween('period_start', [$start->toDateString(), $start->copy()->endOfMonth()->toDateString()]);
        }
        $this->applyUpdatedSince($q, $request, 'invoices');
        $nominal = $this->nominal($request);
        return $this->listResponse($q->orderBy('id', $order)->paginate($perPage)->withQueryString(), fn ($i) => Serializer::invoice($i, $nominal));
    }

    public function invoice(Request $request, int $id): JsonResponse
    {
        if ($r = $this->denyScope($request, 'invoices.read')) return $r;
        $i = Invoice::query()->find($id);
        if (!$i) return $this->notFound('Tagihan');
        return response()->json(['success' => true, 'data' => Serializer::invoice($i, $this->nominal($request))]);
    }

    // ── Pembayaran ───────────────────────────────────────────────────────────
    public function payments(Request $request): JsonResponse
    {
        if ($r = $this->denyScope($request, 'payments.read')) return $r;
        $params = $this->listParams($request, [
            'customer_id' => 'nullable|integer|min:1', 'invoice_id' => 'nullable|integer|min:1',
            'from' => 'nullable|date', 'to' => 'nullable|date',
        ]);
        if ($params instanceof JsonResponse) return $params;
        [$perPage, $order] = $params;

        $q = Payment::query();
        if ($request->filled('customer_id')) $q->where('customer_id', (int) $request->query('customer_id'));
        if ($request->filled('invoice_id')) $q->where('invoice_id', (int) $request->query('invoice_id'));
        if ($request->filled('from')) $q->where('paid_at', '>=', Carbon::parse((string) $request->query('from'))->startOfDay());
        if ($request->filled('to')) $q->where('paid_at', '<=', Carbon::parse((string) $request->query('to'))->endOfDay());
        $this->applyUpdatedSince($q, $request, 'payments');
        $nominal = $this->nominal($request);
        return $this->listResponse($q->orderBy('id', $order)->paginate($perPage)->withQueryString(), fn ($p) => Serializer::payment($p, $nominal));
    }

    public function payment(Request $request, int $id): JsonResponse
    {
        if ($r = $this->denyScope($request, 'payments.read')) return $r;
        $p = Payment::query()->find($id);
        if (!$p) return $this->notFound('Pembayaran');
        return response()->json(['success' => true, 'data' => Serializer::payment($p, $this->nominal($request))]);
    }

    // ── Tiket ────────────────────────────────────────────────────────────────
    public function tickets(Request $request): JsonResponse
    {
        if ($r = $this->denyScope($request, 'tickets.read')) return $r;
        $params = $this->listParams($request, [
            'status' => 'nullable|string|max:20', 'type' => 'nullable|string|max:20', 'customer_id' => 'nullable|integer|min:1',
        ]);
        if ($params instanceof JsonResponse) return $params;
        [$perPage, $order] = $params;

        $q = Ticket::query();
        if ($request->filled('status')) $q->where('status', (string) $request->query('status'));
        if ($request->filled('type')) $q->where('type', (string) $request->query('type'));
        if ($request->filled('customer_id')) $q->where('customer_id', (int) $request->query('customer_id'));
        $this->applyUpdatedSince($q, $request, 'tickets');
        return $this->listResponse($q->orderBy('id', $order)->paginate($perPage)->withQueryString(), fn ($t) => Serializer::ticket($t));
    }

    public function ticket(Request $request, int $id): JsonResponse
    {
        if ($r = $this->denyScope($request, 'tickets.read')) return $r;
        $t = Ticket::query()->find($id);
        if (!$t) return $this->notFound('Tiket');
        return response()->json(['success' => true, 'data' => Serializer::ticket($t)]);
    }

    /** Buat tiket gangguan untuk pelanggan (customer_id = id internal ATAU customer_code = kode pelanggan). */
    public function storeTicket(Request $request): JsonResponse
    {
        if ($r = $this->denyScope($request, 'tickets.create')) return $r;
        $v = Validator::make($request->all(), [
            'customer_id'       => 'nullable|integer|min:1|required_without:customer_code',
            'customer_code'     => 'nullable|string|max:50|required_without:customer_id',
            'title'             => 'required|string|max:200',
            'description'       => 'nullable|string|max:2000',
            'priority'          => 'nullable|in:low,medium,high,critical',
            'complaint_type_id' => 'nullable|integer|min:1',
        ]);
        if ($v->fails()) {
            return response()->json(['success' => false, 'message' => 'Data tidak valid.', 'errors' => $v->errors()], 422);
        }
        $data = $v->validated();

        $customer = !empty($data['customer_id'])
            ? Customer::query()->find((int) $data['customer_id'])
            : Customer::query()->where('customer_id', (string) $data['customer_code'])->first();
        if (!$customer) return $this->notFound('Pelanggan');

        $complaintTypeId = null;
        if (!empty($data['complaint_type_id'])) {
            $exists = ComplaintType::query()->where('id', (int) $data['complaint_type_id'])->where('is_active', true)->exists();
            if (!$exists) {
                return response()->json(['success' => false, 'message' => 'Data tidak valid.', 'errors' => ['complaint_type_id' => ['Jenis gangguan tidak ditemukan.']]], 422);
            }
            $complaintTypeId = (int) $data['complaint_type_id'];
        }

        $keyName = (string) $this->key($request)->name;
        $desc = trim((string) ($data['description'] ?? ''));
        $desc = trim($desc . "\n\n[Dibuat via API mitra: {$keyName}]");

        $ticket = Ticket::create([
            'ticket_number'     => Ticket::generateNumber(),
            'type'              => 'gangguan',
            'customer_id'       => $customer->id,
            'complaint_type_id' => $complaintTypeId,
            'title'             => $data['title'],
            'description'       => mb_substr($desc, 0, 2300),
            'priority'          => $data['priority'] ?? 'medium',
            'status'            => 'open',
        ]);
        \App\Support\Features\Dispatch\SmartDispatch::autoAssign($ticket); // SMART DISPATCH (aman bila mati/gagal)
        try {
            app(AppNotificationService::class)->notifyStaffNewTicket($ticket, route('tickets.index'));
        } catch (\Throwable) {
            // notifikasi staf opsional
        }

        return response()->json(['success' => true, 'message' => 'Tiket berhasil dibuat.', 'data' => Serializer::ticket($ticket->refresh())], 201);
    }
}
