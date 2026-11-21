<?php
namespace App\Http\Controllers;

use App\Models\Reseller;
use App\Models\Ticket;
use App\Models\Zone;
use App\Support\TicketKanban;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Kanban Flow Teknisi Mitra — papan tiket (gangguan + pemasangan) milik reseller.
 * Semua aturan tahap / perpindahan ada di App\Support\TicketKanban; controller ini hanya
 * menyaring input, memastikan kepemilikan tiket, lalu meneruskan ke service.
 */
class ResellerKanbanController extends Controller
{
    private function reseller(): Reseller
    {
        $r = Reseller::where('user_id', Auth::id())->first();
        abort_unless($r, 403, 'Akun reseller tidak ditemukan.');
        return $r;
    }

    private function ownsTicket(Ticket $ticket, Reseller $r): void
    {
        abort_if((int) $ticket->reseller_id !== (int) $r->id, 403, 'Tiket bukan milik Anda.');
        abort_unless(in_array($ticket->type, ['gangguan', 'pemasangan'], true), 404);
    }

    /** Filter papan dari query string (nilai kosong dibuang). */
    private function filters(Request $request): array
    {
        $v = $request->validate([
            'type'         => 'nullable|in:gangguan,pemasangan',
            'teknisi_id'   => 'nullable|integer',
            'priority'     => 'nullable|in:low,medium,high,critical',
            'zone_id'      => 'nullable|integer',
            'q'            => 'nullable|string|max:100',
            'closed_days'  => 'nullable|integer|min:0|max:90',
            'only_overdue' => 'nullable|in:0,1,true,false,on',
        ]);

        $f = [];
        foreach (['type', 'priority', 'q'] as $k) {
            if (isset($v[$k]) && trim((string) $v[$k]) !== '') $f[$k] = trim((string) $v[$k]);
        }
        foreach (['teknisi_id', 'zone_id'] as $k) {
            if (!empty($v[$k])) $f[$k] = (int) $v[$k];
        }
        $f['closed_days']  = (int) ($v['closed_days'] ?? 7);
        $f['only_overdue'] = in_array($v['only_overdue'] ?? null, ['1', 'true', 'on'], true);
        return $f;
    }

    /** Semua teknisi reseller + beban kerja (untuk modal tugaskan & swimlane). */
    private function workload(Reseller $r): array
    {
        return array_map(fn ($w) => $w + ['active' => (bool) ($w['is_active'] ?? true)], TicketKanban::teknisiWorkload($r->id));
    }

    private function boardPayload(Reseller $r, array $f): array
    {
        $board = TicketKanban::board($r->id, $f);
        $board['workload'] = $this->workload($r);
        $board['generated_label'] = now()->format('H:i:s');
        return $board;
    }

    public function index(Request $request)
    {
        $r       = $this->reseller();
        $f       = $this->filters($request);
        $stages  = TicketKanban::stages();
        $rules   = TicketKanban::moveRules('reseller');
        $zones   = Zone::where('reseller_id', $r->id)->orderBy('name')->get(['id', 'name']);
        $board   = $this->boardPayload($r, $f);

        return view('reseller_portal.kanban', compact('r', 'f', 'stages', 'rules', 'zones', 'board'));
    }

    public function data(Request $request): JsonResponse
    {
        $r = $this->reseller();
        return response()->json($this->boardPayload($r, $this->filters($request)));
    }

    public function card(Ticket $ticket): JsonResponse
    {
        $r = $this->reseller();
        $this->ownsTicket($ticket, $r);
        return response()->json(['ok' => true] + TicketKanban::detail($ticket, 'reseller', Auth::user()));
    }

    public function move(Request $request, Ticket $ticket): JsonResponse
    {
        $r = $this->reseller();
        $this->ownsTicket($ticket, $r);

        $v = $request->validate([
            'to'               => ['required', 'string', 'in:' . implode(',', TicketKanban::STAGES)],
            'from'             => ['nullable', 'string', 'in:' . implode(',', TicketKanban::STAGES)],
            'technician_ids'   => 'nullable|array|max:10',
            'technician_ids.*' => 'integer',
            'note'             => 'nullable|string|max:1000',
        ]);

        $opts = [
            'from'           => $v['from'] ?? null,
            'technician_ids' => array_values(array_unique(array_map('intval', $v['technician_ids'] ?? []))),
            'note'           => isset($v['note']) ? trim($v['note']) : null,
        ];

        try {
            $res = TicketKanban::move($ticket, $v['to'], 'reseller', $request->user(), $opts);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);
            return response()->json(['ok' => false, 'message' => 'Gagal memindahkan tiket. Coba lagi.', 'conflict' => false], 500);
        }

        $status = (int) ($res['code'] ?? (!empty($res['conflict']) ? 409 : (!empty($res['ok']) ? 200 : 422)));
        if (!empty($res['ok']) || !empty($res['conflict'])) {
            // Sertakan beban kerja terbaru agar badge teknisi ikut ter-update tanpa reload papan.
            $res['workload'] = $this->workload($r);
        }
        return response()->json($res, $status);
    }
}
