<?php

namespace App\Http\Controllers;

use App\Exports\Generic\RowsExport;
use App\Models\CreditNote;
use App\Models\Customer;
use App\Models\Incident;
use App\Models\Odc;
use App\Models\Odp;
use App\Models\OltDevice;
use App\Models\Pop;
use App\Models\Ticket;
use App\Models\Zone;
use App\Support\Features\Incidents\CompensationService;
use App\Support\Features\Incidents\IncidentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;

/** Admin: Insiden Gangguan Massal & Status Page (menu Tiket → Insiden Gangguan). */
class IncidentController extends Controller
{
    public function __construct(private IncidentService $svc, private CompensationService $comp) {}

    private function canEdit(): bool
    {
        return (bool) auth()->user()?->canEditMenu('incidents.index');
    }

    private function guardEdit(): void
    {
        abort_unless($this->canEdit(), 403, 'Anda hanya memiliki akses lihat pada menu ini.');
    }

    public function index(Request $request)
    {
        $q = Incident::query()->with('areas')->withCount('tickets');
        if ($s = trim((string) $request->get('q'))) {
            $q->where(fn ($w) => $w->where('title', 'like', "%{$s}%")->orWhere('code', 'like', "%{$s}%"));
        }
        if ($request->get('status') === 'active') $q->active();
        elseif ($request->filled('status')) $q->where('status', $request->get('status'));
        if ($request->filled('severity')) $q->where('severity', $request->get('severity'));

        $incidents = $q->orderByRaw("status = 'resolved'")->orderByDesc('started_at')->paginate(20)->withQueryString();

        $stats = [
            'active'    => Incident::active()->count(),
            'affected'  => (int) Incident::active()->sum('affected_count'),
            'resolved30' => Incident::where('status', 'resolved')->where('resolved_at', '>=', now()->subDays(30))->count(),
            'tickets'   => (int) DB::table('incident_tickets')->whereIn('incident_id', Incident::active()->select('id'))->count(),
        ];

        return view('incidents.index', ['incidents' => $incidents, 'stats' => $stats, 'canEdit' => $this->canEdit()]);
    }

    private const EXPORT_CAP = 50000;
    private const METHOD_LABELS = ['invoice' => 'Potong invoice', 'wallet' => 'Masuk saldo'];

    /**
     * Ekspor Excel daftar insiden — filter sama dengan halaman (q, status, severity), urutan sama.
     * Kolom kompensasi menjumlah kredit non-batal per insiden. Route incidents.export → permission incidents.index;
     * diblokir GuardNominalExport untuk user bersensor nominal.
     */
    public function export(Request $request)
    {
        $q = Incident::query()->with('areas')->withCount('tickets');
        if ($s = trim((string) $request->get('q'))) {
            $q->where(fn ($w) => $w->where('title', 'like', "%{$s}%")->orWhere('code', 'like', "%{$s}%"));
        }
        if ($request->get('status') === 'active') $q->active();
        elseif ($request->filled('status')) $q->where('status', $request->get('status'));
        if ($request->filled('severity')) $q->where('severity', $request->get('severity'));
        $incidents = $q->orderByRaw("status = 'resolved'")->orderByDesc('started_at')->limit(self::EXPORT_CAP)->get();

        $credits = $incidents->isEmpty() ? collect() : CreditNote::whereIn('incident_id', $incidents->pluck('id'))
            ->where('status', '!=', 'cancelled')
            ->selectRaw('incident_id, COUNT(*) AS n, SUM(amount) AS total')->groupBy('incident_id')->get()->keyBy('incident_id');

        $rows = $incidents->map(function (Incident $i) use ($credits) {
            $start = $i->started_at ?? $i->created_at;
            $end = $i->resolved_at ?? now();
            $c = $credits->get($i->id);
            return [
                $i->code, $i->title, $i->severityLabel(), $i->statusLabel(), $i->areaSummary(50), (bool) $i->is_public,
                (int) $i->affected_count, (int) $i->tickets_count, $i->started_at, $i->eta_at, $i->resolved_at,
                $start ? (int) round(abs($end->getTimestamp() - $start->getTimestamp()) / 60) : null,
                (int) ($c->n ?? 0), (float) ($c->total ?? 0), $i->description,
            ];
        });
        $headings = ['Kode', 'Judul', 'Tingkat', 'Status', 'Area Terdampak', 'Tampil di Status Page', 'Pelanggan Terdampak',
            'Tiket Terkait', 'Mulai', 'Estimasi Selesai', 'Selesai', 'Durasi (menit)', 'Pelanggan Dikompensasi', 'Total Kompensasi (Rp)', 'Deskripsi'];
        return Excel::download(new RowsExport('Insiden Gangguan', $headings, $rows), 'insiden-gangguan-' . now()->format('Ymd-His') . '.xlsx');
    }

    /**
     * Ekspor Excel pelanggan terdampak satu insiden (+ kompensasi per pelanggan). Filter ?cq sama dengan halaman detail.
     * Route incidents.export-terdampak → permission incidents.index; diblokir GuardNominalExport untuk user bersensor.
     */
    public function exportAffected(Request $request, Incident $incident)
    {
        @set_time_limit(300);
        // Kredit per pelanggan: yang dibatalkan dimuat dulu agar ditimpa kredit aktif (keyBy = baris terakhir menang).
        $credit = CreditNote::where('incident_id', $incident->id)->orderByRaw("status = 'cancelled' DESC")->orderBy('id')
            ->get(['customer_id', 'days', 'amount', 'method', 'status'])->keyBy('customer_id');
        $statusLabels = CreditNote::STATUS_LABELS;

        $rows = [];
        Customer::whereIn('id', DB::table('incident_customers')->where('incident_id', $incident->id)->select('customer_id'))
            ->with(['zone:id,name', 'odp:id,name', 'package:id,name,price'])
            ->when($request->filled('cq'), fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', '%' . $request->cq . '%')->orWhere('customer_id', 'like', '%' . $request->cq . '%')))
            ->chunkById(1000, function ($customers) use (&$rows, $credit, $statusLabels) {
                foreach ($customers as $c) {
                    if (count($rows) >= self::EXPORT_CAP) return false;
                    $cn = $credit->get($c->id);
                    $rows[] = [
                        $c->customer_id, $c->name, $c->whatsapp, $c->address, $c->zone?->name, $c->odp?->name,
                        $c->package?->name, $c->package ? (float) $c->package->price : null, $c->status,
                        $cn ? (int) $cn->days : null, $cn ? (float) $cn->amount : null,
                        $cn ? (self::METHOD_LABELS[$cn->method] ?? $cn->method) : null,
                        $cn ? ($statusLabels[$cn->status] ?? $cn->status) : 'Belum dikompensasi',
                    ];
                }
            });
        usort($rows, fn ($a, $b) => strcasecmp((string) $a[1], (string) $b[1]));

        $headings = ['ID Pelanggan', 'Nama', 'WhatsApp', 'Alamat', 'Zona', 'ODP', 'Paket', 'Harga Paket (Rp)', 'Status Pelanggan',
            'Kompensasi (hari)', 'Kompensasi (Rp)', 'Metode Kompensasi', 'Status Kompensasi'];
        $code = (string) ($incident->code ?: $incident->id);
        return Excel::download(new RowsExport('Terdampak ' . $code, $headings, $rows),
            'insiden-' . strtolower(preg_replace('/[^A-Za-z0-9-]+/', '-', $code)) . '-terdampak-' . now()->format('Ymd-His') . '.xlsx');
    }

    /**
     * Ekspor Excel daftar kredit kompensasi — filter sama dengan halaman (status, q pelanggan), terbaru dulu.
     * Route incidents.credits.export → permission incidents.index; diblokir GuardNominalExport untuk user bersensor.
     */
    public function exportCredits(Request $request)
    {
        $q = CreditNote::with(['customer:id,name,customer_id', 'incident:id,code,title', 'invoice:id,invoice_number']);
        if ($request->filled('status')) $q->where('status', $request->status);
        if ($s = trim((string) $request->get('q'))) {
            $q->whereHas('customer', fn ($w) => $w->where('name', 'like', "%{$s}%")->orWhere('customer_id', 'like', "%{$s}%"));
        }
        $statusLabels = CreditNote::STATUS_LABELS;
        $rows = [];
        $q->chunkByIdDesc(1000, function ($notes) use (&$rows, $statusLabels) {
            foreach ($notes as $cn) {
                if (count($rows) >= self::EXPORT_CAP) return false;
                $rows[] = [
                    $cn->created_at, $cn->customer?->customer_id, $cn->customer?->name, $cn->incident?->code, $cn->incident?->title,
                    $cn->source, (int) $cn->days, (float) $cn->amount, (float) $cn->remaining,
                    self::METHOD_LABELS[$cn->method] ?? $cn->method, $statusLabels[$cn->status] ?? $cn->status,
                    $cn->invoice?->invoice_number, $cn->applied_at, $cn->note,
                ];
            }
        });
        $headings = ['Dibuat', 'ID Pelanggan', 'Nama', 'Kode Insiden', 'Judul Insiden', 'Sumber', 'Hari', 'Jumlah (Rp)', 'Sisa (Rp)',
            'Metode', 'Status', 'Invoice', 'Diterapkan', 'Catatan'];
        return Excel::download(new RowsExport('Kredit Kompensasi', $headings, $rows), 'kredit-kompensasi-' . now()->format('Ymd-His') . '.xlsx');
    }

    private function areaOptions(): array
    {
        $pick = fn ($rows, $extra = null) => $rows->map(fn ($r) => ['id' => (int) $r->id, 'name' => (string) $r->name, 'sub' => $extra ? (string) ($extra($r) ?? '') : ''])->values()->all();
        return [
            'zone' => $pick(Zone::orderBy('name')->get(['id', 'name', 'is_active'])),
            'pop'  => $pick(Pop::orderBy('name')->get(['id', 'name'])),
            'olt'  => $pick(OltDevice::with('zone:id,name')->orderBy('name')->get(['id', 'name', 'zone_id']), fn ($r) => $r->zone?->name),
            'odc'  => $pick(Odc::with('zone:id,name')->orderBy('name')->get(['id', 'name', 'zone_id']), fn ($r) => $r->zone?->name),
            'odp'  => $pick(Odp::with('odc:id,name')->orderBy('name')->get(['id', 'name', 'odc_id']), fn ($r) => $r->odc?->name ? 'ODC ' . $r->odc->name : ''),
        ];
    }

    public function create()
    {
        $this->guardEdit();
        return view('incidents.form', ['incident' => new Incident(['severity' => 'major', 'status' => 'investigating', 'is_public' => true, 'started_at' => now()]),
            'selected' => [], 'options' => $this->areaOptions()]);
    }

    private function validated(Request $request, bool $creating): array
    {
        $rules = [
            'title'       => 'required|string|max:200',
            'description' => 'nullable|string|max:5000',
            'severity'    => ['required', Rule::in(array_keys(Incident::SEVERITIES))],
            'is_global'   => 'nullable|boolean',
            'is_public'   => 'nullable|boolean',
            'started_at'  => 'nullable|date',
            'eta_at'      => 'nullable|date',
            'areas'       => 'nullable|array',
            'areas.*'     => 'nullable|array',
            'areas.*.*'   => 'integer',
        ];
        if ($creating) {
            $rules['status']    = ['required', Rule::in(array_keys(Incident::STATUSES))];
            $rules['message']   = 'nullable|string|max:2000';
            $rules['notify_wa'] = 'nullable|boolean';
        }
        $data = $request->validate($rules, [], [
            'title' => 'judul', 'severity' => 'tingkat', 'eta_at' => 'estimasi selesai', 'started_at' => 'waktu mulai',
        ]);
        $data['is_global'] = $request->boolean('is_global');
        $data['is_public'] = $request->boolean('is_public');
        $data['notify_wa'] = $request->boolean('notify_wa');
        $hasArea = collect((array) ($data['areas'] ?? []))->flatten()->filter()->isNotEmpty();
        if (!$data['is_global'] && !$hasArea) {
            throw \Illuminate\Validation\ValidationException::withMessages(['areas' => 'Pilih minimal satu area terdampak atau centang "Seluruh jaringan".']);
        }
        return $data;
    }

    public function store(Request $request)
    {
        $this->guardEdit();
        $incident = $this->svc->create($this->validated($request, true), auth()->id());
        return redirect()->route('incidents.show', $incident)
            ->with('success', "Insiden {$incident->code} dibuat — {$incident->affected_count} pelanggan terdampak." . ($request->boolean('notify_wa') ? ' Broadcast WA diantrekan.' : ''));
    }

    /** Pratinjau jumlah pelanggan terdampak (AJAX dari form). */
    public function preview(Request $request)
    {
        $areas = $this->svc->resolveAreas((array) $request->input('areas', []));
        $q = $this->svc->customerQuery($request->boolean('is_global'), $areas);
        $count = (clone $q)->count();
        $withWa = (clone $q)->whereNotNull('whatsapp')->where('whatsapp', '!=', '')->count();
        $sample = (clone $q)->orderBy('name')->limit(8)->pluck('name');
        return response()->json(['count' => $count, 'with_wa' => $withWa, 'sample' => $sample]);
    }

    public function show(Request $request, Incident $incident)
    {
        $incident->load(['areas', 'updates.createdBy', 'createdBy']);
        $tickets = $incident->tickets()->with('customer:id,name,customer_id')->orderByDesc('tickets.created_at')->limit(100)->get();

        $customers = Customer::whereIn('id', DB::table('incident_customers')->where('incident_id', $incident->id)->select('customer_id'))
            ->with(['zone:id,name', 'odp:id,name', 'package:id,name,price'])
            ->when($request->filled('cq'), fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', '%' . $request->cq . '%')->orWhere('customer_id', 'like', '%' . $request->cq . '%')))
            ->orderBy('name')->paginate(25, ['*'], 'cpage')->withQueryString();

        $credits = CreditNote::where('incident_id', $incident->id)->selectRaw("status, method, COUNT(*) as n, SUM(amount) as total")
            ->groupBy('status', 'method')->get();

        return view('incidents.show', [
            'incident'  => $incident,
            'tickets'   => $tickets,
            'customers' => $customers,
            'credits'   => $credits,
            'duration'  => $this->svc->humanDuration($incident),
            'canEdit'   => $this->canEdit(),
            'walletOk'  => CompensationService::walletAvailable(),
        ]);
    }

    public function edit(Incident $incident)
    {
        $this->guardEdit();
        $incident->load('areas');
        $selected = $incident->areas->groupBy('area_type')->map(fn ($g) => $g->pluck('area_id')->map(fn ($v) => (int) $v)->values())->all();
        return view('incidents.form', ['incident' => $incident, 'selected' => $selected, 'options' => $this->areaOptions()]);
    }

    public function update(Request $request, Incident $incident)
    {
        $this->guardEdit();
        $incident = $this->svc->edit($incident, $this->validated($request, false), auth()->id());
        return redirect()->route('incidents.show', $incident)->with('success', "Insiden diperbarui — {$incident->affected_count} pelanggan terdampak.");
    }

    public function destroy(Incident $incident)
    {
        $this->guardEdit();
        DB::transaction(function () use ($incident) {
            DB::table('incident_customers')->where('incident_id', $incident->id)->delete();
            DB::table('incident_tickets')->where('incident_id', $incident->id)->delete();
            $incident->areas()->delete();
            $incident->updates()->delete();
            CreditNote::where('incident_id', $incident->id)->where('status', 'pending')->update(['status' => 'cancelled']);
            $incident->delete();
        });
        return redirect()->route('incidents.index')->with('success', 'Insiden dihapus.');
    }

    /** Tambah update timeline. */
    public function storeUpdate(Request $request, Incident $incident)
    {
        $this->guardEdit();
        $data = $request->validate([
            'status'  => ['required', Rule::in(array_keys(Incident::STATUSES))],
            'message' => 'required|string|max:2000',
            'eta_at'  => 'nullable|date',
        ], [], ['message' => 'pesan update']);
        $this->svc->addUpdate($incident, $data['status'], $data['message'], $request->boolean('notify_wa'),
            $request->has('eta_at') ? ($data['eta_at'] ?? '') : null, auth()->id());
        return back()->with('success', 'Update insiden ditambahkan.' . ($request->boolean('notify_wa') ? ' Broadcast WA diantrekan.' : ''));
    }

    /** Hitung ulang pelanggan terdampak (mis. setelah data pelanggan/ODP berubah). */
    public function resync(Incident $incident)
    {
        $this->guardEdit();
        $n = $this->svc->syncAffected($incident);
        return back()->with('success', "Pelanggan terdampak dihitung ulang: {$n}.");
    }

    public function linkTicket(Request $request, Incident $incident)
    {
        $this->guardEdit();
        $data = $request->validate(['ticket_number' => 'required|string|max:50']);
        $t = Ticket::where('ticket_number', trim($data['ticket_number']))->first();
        if (!$t) return back()->with('error', 'Nomor tiket tidak ditemukan.');
        $this->svc->linkTicketToIncident($incident->id, $t->id, 'manual');
        return back()->with('success', "Tiket {$t->ticket_number} ditautkan.");
    }

    public function unlinkTicket(Incident $incident, int $ticket)
    {
        $this->guardEdit();
        DB::table('incident_tickets')->where('incident_id', $incident->id)->where('ticket_id', $ticket)->delete();
        return back()->with('success', 'Tautan tiket dilepas.');
    }

    public function compensate(Request $request, Incident $incident)
    {
        $this->guardEdit();
        $data = $request->validate([
            'days'   => 'required|integer|min:1|max:31',
            'method' => 'nullable|in:invoice,wallet',
        ], [], ['days' => 'jumlah hari']);
        $r = $this->comp->compensateIncident($incident, (int) $data['days'], $data['method'] ?? 'invoice', auth()->id());
        $msg = "Kompensasi dibuat untuk {$r['created']} pelanggan (total Rp " . number_format($r['total'], 0, ',', '.') . ')';
        if ($r['wallet']) $msg .= ", {$r['wallet']} masuk saldo";
        if ($r['skipped']) $msg .= ", {$r['skipped']} dilewati (sudah diberi / tanpa paket)";
        return back()->with('success', $msg . '.');
    }

    /** Daftar kredit kompensasi. */
    public function credits(Request $request)
    {
        $q = CreditNote::with(['customer:id,name,customer_id', 'incident:id,code,title', 'invoice:id,invoice_number']);
        if ($request->filled('status')) $q->where('status', $request->status);
        if ($s = trim((string) $request->get('q'))) {
            $q->whereHas('customer', fn ($w) => $w->where('name', 'like', "%{$s}%")->orWhere('customer_id', 'like', "%{$s}%"));
        }
        $credits = $q->orderByDesc('id')->paginate(30)->withQueryString();
        $sum = [
            'pending' => (float) CreditNote::where('status', 'pending')->sum('remaining'),
            'applied' => (float) CreditNote::where('status', 'applied')->sum('amount'),
        ];
        return view('incidents.credits', ['credits' => $credits, 'sum' => $sum, 'canEdit' => $this->canEdit()]);
    }

    public function cancelCredit(CreditNote $creditNote)
    {
        $this->guardEdit();
        return $this->comp->cancel($creditNote)
            ? back()->with('success', 'Kredit dibatalkan.')
            : back()->with('error', 'Hanya kredit berstatus menunggu yang bisa dibatalkan.');
    }
}
