<?php

namespace App\Http\Controllers;

use App\Models\CustomerSurvey;
use App\Support\Features\Csat;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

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
