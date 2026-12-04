<?php

namespace App\Http\Controllers;

use App\Exports\Generic\RowsExport;
use App\Models\Customer;
use App\Models\CustomerSurvey;
use App\Models\Ticket;
use App\Support\Features\Csat;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Facades\Excel;

/** Dashboard admin Survei Kepuasan (CSAT + NPS). Permission: csat.index (+ .edit). */
class CsatController extends Controller
{
    private const MENU = 'csat.index';

    private function canEdit(): bool
    {
        return (bool) auth()->user()?->canEditMenu(self::MENU);
    }

    public function index(Request $request)
    {
        if (!Csat::ready()) {
            return view('csat.index', ['notReady' => true, 'canEdit' => false]);
        }

        $from = $this->date($request->input('from'), now()->subDays(89))->startOfDay();
        $to   = $this->date($request->input('to'), now())->endOfDay();
        $type = in_array($request->input('type'), array_keys(Csat::TYPE_LABELS), true) ? $request->input('type') : null;
        $reseller = $request->filled('reseller') ? (int) $request->input('reseller') : null;

        $stats = Csat::stats($from, $to, $type, $reseller);
        $low   = Csat::settings()['csat_low_threshold'];

        $scope = function ($q) use ($type, $reseller) {
            $q->when($type, fn ($q) => $q->where(fn ($w) => $w->where('ticket_type', $type)->orWhere('kind', 'nps')))
              ->when($reseller !== null, fn ($q) => $reseller === 0 ? $q->whereNull('reseller_id') : $q->where('reseller_id', $reseller));
        };

        $negative = CustomerSurvey::query()->whereNotNull('responded_at')
            ->whereBetween('responded_at', [$from, $to])
            ->where(fn ($q) => $q->where(fn ($w) => $w->where('kind', 'csat')->where('rating', '<', $low))
                                 ->orWhere(fn ($w) => $w->where('kind', 'nps')->where('nps_score', '<=', 6)))
            ->tap($scope)
            ->with('ticket:id,ticket_number,type')
            ->latest('responded_at')->paginate(15, ['*'], 'neg')->withQueryString();

        $recent = CustomerSurvey::query()->whereNotNull('responded_at')->tap($scope)
            ->with('ticket:id,ticket_number,type')
            ->latest('responded_at')->limit(10)->get();

        $resellers = collect();
        try { $resellers = \App\Models\Reseller::orderBy('name')->get(['id', 'name']); } catch (\Throwable) {}

        return view('csat.index', [
            'notReady'     => false,
            'stats'        => $stats,
            'negative'     => $negative,
            'recent'       => $recent,
            'resellers'    => $resellers,
            'filters'      => ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'type' => $type, 'reseller' => $reseller],
            'settings'     => Csat::settings(),
            'canEdit'      => $this->canEdit(),
            'lowThreshold' => $low,
        ]);
    }

    /**
     * Ekspor Excel: sheet "Respon Survei" (semua survei yang DIKIRIM pada rentang tanggal — basis yang sama
     * dengan KPI halaman, filter jenis tiket & mitra sama) + sheet "Ringkasan" (skor CSAT/NPS & per teknisi).
     * Maks. 50.000 baris, dibaca per 1.000.
     */
    public function export(Request $request)
    {
        if (!Csat::ready()) return redirect()->route('csat.index');
        @set_time_limit(300);

        $from = $this->date($request->input('from'), now()->subDays(89))->startOfDay();
        $to   = $this->date($request->input('to'), now())->endOfDay();
        $type = in_array($request->input('type'), array_keys(Csat::TYPE_LABELS), true) ? $request->input('type') : null;
        $reseller = $request->filled('reseller') ? (int) $request->input('reseller') : null;

        $resellerNames = [];
        try { $resellerNames = \App\Models\Reseller::pluck('name', 'id')->all(); } catch (\Throwable) {}

        $rows = [];
        $max = 50000;
        CustomerSurvey::query()->whereBetween('created_at', [$from, $to])
            ->when($type, fn ($q) => $q->where(fn ($w) => $w->where('ticket_type', $type)->orWhere('kind', 'nps')))
            ->when($reseller !== null, fn ($q) => $reseller === 0 ? $q->whereNull('reseller_id') : $q->where('reseller_id', $reseller))
            ->chunkById(1000, function ($chunk) use (&$rows, $max, $resellerNames) {
                $ticketIds = $chunk->pluck('ticket_id')->merge($chunk->pluck('followup_ticket_id'))->filter()->unique()->all();
                $tickets = $ticketIds ? Ticket::whereIn('id', $ticketIds)->pluck('ticket_number', 'id')->all() : [];
                $custIds = $chunk->pluck('customer_id')->filter()->unique()->all();
                $codes = $custIds ? Customer::whereIn('id', $custIds)->pluck('customer_id', 'id')->all() : [];
                $techIds = $chunk->pluck('technician_ids')->flatten()->filter()->unique()->all();
                $techs = $techIds ? Csat::technicianNamesMap($techIds) : [];

                foreach ($chunk as $s) {
                    $nps = $s->nps_score;
                    $rows[] = [
                        $s->sent_at ?? $s->created_at,
                        $s->isNps() ? 'NPS' : 'CSAT',
                        $s->isNps() ? ($s->period ?: null) : (Csat::TYPE_LABELS[$s->ticket_type] ?? $s->ticket_type),
                        $s->ticket_id ? ($tickets[$s->ticket_id] ?? ('#' . $s->ticket_id)) : null,
                        $s->customer_id ? ($codes[$s->customer_id] ?? null) : null,
                        $s->name, $s->phone,
                        $s->reseller_id ? ($resellerNames[$s->reseller_id] ?? ('Mitra #' . $s->reseller_id)) : 'ISP (langsung)',
                        implode(', ', array_map(fn ($id) => $techs[$id] ?? ('#' . $id), (array) $s->technician_ids)),
                        $s->isResponded() ? 'Direspon' : ($s->isExpired() ? 'Kedaluwarsa' : 'Menunggu'),
                        $s->responded_at,
                        $s->rating, $s->aspect_speed, $s->aspect_friendliness, $s->aspect_quality,
                        $nps,
                        $nps === null ? null : ($nps >= 9 ? 'Promotor' : ($nps >= 7 ? 'Pasif' : 'Detraktor')),
                        $s->comment,
                        $s->followup_ticket_id ? ($tickets[$s->followup_ticket_id] ?? ('#' . $s->followup_ticket_id)) : null,
                    ];
                    if (count($rows) >= $max) return false;
                }
            });

        $headings = ['Dikirim', 'Jenis Survei', 'Jenis Tiket / Periode NPS', 'No. Tiket', 'ID Pelanggan', 'Nama', 'No. WA',
                     'Mitra', 'Teknisi', 'Status', 'Direspon', 'Rating CSAT (1-5)', 'Kecepatan', 'Keramahan', 'Kualitas',
                     'Skor NPS (0-10)', 'Kategori NPS', 'Komentar', 'Tiket Tindak Lanjut'];

        $st = Csat::stats($from, $to, $type, $reseller);
        $summary = [
            ['Periode', $from->format('d/m/Y') . ' – ' . $to->format('d/m/Y'), null, null],
            ['Jenis tiket', $type ? Csat::TYPE_LABELS[$type] : 'Semua', null, null],
            ['Mitra', $reseller === null ? 'Semua' : ($reseller === 0 ? 'ISP (langsung)' : ($resellerNames[$reseller] ?? ('Mitra #' . $reseller))), null, null],
            ['CSAT terkirim', $st['csat_sent'], null, null],
            ['CSAT direspon', $st['csat_responded'], null, null],
            ['Tingkat respon CSAT (%)', $st['csat_rate'], null, null],
            ['Rata-rata CSAT (1-5)', $st['csat_avg'], null, null],
            ['CSAT puas (rating 4-5, %)', $st['csat_pct'], null, null],
        ];
        foreach ($st['aspects'] as $a) $summary[] = ['Rata-rata ' . $a['label'], $a['avg'], null, null];
        array_push($summary,
            ['NPS terkirim', $st['nps_sent'], null, null],
            ['NPS direspon', $st['nps_responded'], null, null],
            ['Skor NPS', $st['nps'], null, null],
            ['Promotor / Pasif / Detraktor', $st['nps_promoters'] . ' / ' . $st['nps_passives'] . ' / ' . $st['nps_detractors'], null, null],
            [null, null, null, null],
            ['PER TEKNISI', 'Rata-rata', 'Jumlah respon', 'Rating rendah'],
        );
        foreach ($st['per_technician'] as $t) $summary[] = [$t['name'], $t['avg'], $t['n'], $t['low']];
        $summary[] = [null, null, null, null];
        $summary[] = ['PER MITRA', 'Rata-rata', 'Jumlah respon', 'Rating rendah'];
        foreach ($st['per_mitra'] as $m) $summary[] = [$m['name'], $m['avg'], $m['n'], $m['low']];

        $sheets = [
            new RowsExport('Respon Survei', $headings, $rows),
            new RowsExport('Ringkasan', ['Metrik', 'Nilai', '', ''], $summary),
        ];
        $export = new class($sheets) implements WithMultipleSheets {
            public function __construct(private array $sheets) {}
            public function sheets(): array { return $this->sheets; }
        };
        return Excel::download($export, 'survei-kepuasan-' . now()->format('Ymd-His') . '.xlsx');
    }

    public function followup(CustomerSurvey $survey)
    {
        abort_unless($this->canEdit(), 403, 'Anda hanya memiliki akses lihat.');
        if ($survey->followup_ticket_id) {
            return back()->with('error', 'Tiket tindak lanjut sudah pernah dibuat.');
        }
        if (!$survey->customer_id) {
            return back()->with('error', 'Survei ini tidak terhubung ke data pelanggan — tiket tidak dapat dibuat.');
        }
        $ticket = Csat::createFollowupTicket($survey, auth()->id());
        return back()->with('success', "Tiket tindak lanjut {$ticket->ticket_number} berhasil dibuat.");
    }

    public function updateSettings(Request $request)
    {
        abort_unless($this->canEdit(), 403, 'Anda hanya memiliki akses lihat.');
        $data = $request->validate([
            'csat_enabled'        => 'nullable|boolean',
            'csat_ticket_types'   => 'nullable|array',
            'csat_ticket_types.*' => 'in:' . implode(',', array_keys(Csat::TYPE_LABELS)),
            'csat_send_wa'        => 'nullable|boolean',
            'csat_expire_days'    => 'required|integer|min:1|max:90',
            'csat_low_threshold'  => 'required|integer|min:1|max:5',
            'csat_wa_template'    => 'nullable|string|max:2000',
            'nps_enabled'         => 'nullable|boolean',
            'nps_sample_size'     => 'required|integer|min:1|max:5000',
            'nps_wa_template'     => 'nullable|string|max:2000',
        ]);
        Csat::saveSettings($data);
        return back()->with('success', 'Pengaturan survei disimpan.');
    }

    private function date(?string $v, Carbon $default): Carbon
    {
        try {
            return $v ? Carbon::parse($v) : $default;
        } catch (\Throwable) {
            return $default;
        }
    }
}
