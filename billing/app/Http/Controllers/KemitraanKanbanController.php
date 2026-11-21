<?php

namespace App\Http\Controllers;

use App\Models\Reseller;
use App\Models\Ticket;
use App\Models\Zone;
use App\Support\TicketKanban;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/**
 * Admin Kemitraan → Kanban Teknisi Mitra.
 *
 * - Tanpa mitra dipilih: ringkasan jumlah tiket per tahap untuk semua mitra (read-only).
 * - Dengan mitra dipilih: papan kanban tiket mitra tsb; pindah kartu sebagai actor 'admin'
 *   hanya bila user punya hak edit menu `kemitraan.kanban`.
 *
 * Tidak menampilkan data pendapatan apa pun (aman terhadap can_see_mitra_revenue()).
 */
class KemitraanKanbanController extends Controller
{
    private const MENU = 'kemitraan.kanban';

    public function index(Request $request)
    {
        $resellers  = Reseller::safeMode()->orderBy('name')->get(['id', 'name']);
        $resellerId = $this->resolveResellerId($request, $resellers->pluck('id')->all());
        $canEdit    = (bool) auth()->user()?->canEditMenu(self::MENU);
        $stages     = TicketKanban::stages();

        $overview = $resellerId ? [] : $this->overview($resellers);
        $zones    = $resellerId
            ? Zone::where('reseller_id', $resellerId)->orderBy('name')->get(['id', 'name'])
            : collect();
        $reseller = $resellerId ? $resellers->firstWhere('id', $resellerId) : null;

        return view('kemitraan.kanban', compact('resellers', 'resellerId', 'reseller', 'canEdit', 'stages', 'overview', 'zones'));
    }

    public function data(Request $request): JsonResponse
    {
        $resellers  = Reseller::safeMode()->orderBy('name')->get(['id', 'name']);
        $resellerId = $this->resolveResellerId($request, $resellers->pluck('id')->all());

        if (!$resellerId) {
            return response()->json(['ok' => true, 'overview' => $this->overview($resellers)]);
        }

        $canEdit = (bool) auth()->user()?->canEditMenu(self::MENU);
        $user    = auth()->user();

        // ?card=ID → detail kartu untuk drawer (progress, foto, tahap tujuan yang sah).
        if ($cardId = $request->integer('card')) {
            $t = Ticket::with(['technicians', 'customer', 'prospect'])->where('reseller_id', $resellerId)->find($cardId);
            if (!$t) return response()->json(['ok' => false, 'message' => 'Tiket tidak ditemukan.'], 404);
            $detail = TicketKanban::detail($t, 'admin', $user);
            if (!$canEdit) { $detail['allowed'] = []; $detail['moves'] = []; }
            return response()->json(['ok' => true, 'card' => $this->decorate($detail, $t, $canEdit, $user)]);
        }

        $board   = TicketKanban::board($resellerId, $this->filters($request));

        // Lengkapi tiap kartu dengan URL detail admin + daftar tahap tujuan yang sah.
        $ids     = collect($board['stages'] ?? [])->flatMap(fn ($s) => collect($s['cards'] ?? [])->pluck('id'))->all();
        $tickets = $ids ? Ticket::with(['technicians', 'customer', 'prospect'])->whereIn('id', $ids)->get()->keyBy('id') : collect();

        foreach ($board['stages'] as $key => $stage) {
            foreach ($stage['cards'] ?? [] as $i => $card) {
                $t = $tickets->get($card['id']);
                $board['stages'][$key]['cards'][$i] = $this->decorate($card, $t, $canEdit, $user);
            }
        }

        return response()->json([
            'ok'          => true,
            'reseller_id' => $resellerId,
            'can_edit'    => $canEdit,
            'board'       => $board,
            'rules'       => $canEdit ? TicketKanban::moveRules('admin') : [],
            'generated'   => now()->format('H:i:s'),
        ]);
    }

    public function move(Request $request, Ticket $ticket): JsonResponse
    {
        $user = auth()->user();
        if (!$user?->canEditMenu(self::MENU)) {
            return response()->json(['ok' => false, 'message' => 'Anda hanya memiliki akses lihat.'], 403);
        }

        $sr = safe_reseller_ids();
        if (!$ticket->reseller_id || ($sr !== null && !in_array((int) $ticket->reseller_id, array_map('intval', $sr), true))) {
            return response()->json(['ok' => false, 'message' => 'Tiket bukan milik mitra.'], 404);
        }

        $data = $request->validate([
            'to'               => ['required', 'string', 'in:' . implode(',', TicketKanban::STAGES)],
            'from'             => ['nullable', 'string', 'in:' . implode(',', TicketKanban::STAGES)],
            'technician_ids'   => ['nullable', 'array'],
            'technician_ids.*' => ['integer'],
            'note'             => ['nullable', 'string', 'max:1000'],
        ]);

        $res = TicketKanban::move($ticket, $data['to'], 'admin', $user, [
            'from'           => $data['from'] ?? null,
            'technician_ids' => array_values(array_unique(array_map('intval', $data['technician_ids'] ?? []))),
            'note'           => trim((string) ($data['note'] ?? '')),
        ]);

        if (!empty($res['card'])) {
            $fresh = Ticket::with(['technicians', 'customer', 'prospect'])->find($ticket->id);
            $res['card'] = $this->decorate($res['card'], $fresh, true, $user);
        }

        $status = (int) ($res['code'] ?? (!empty($res['ok']) ? 200 : (!empty($res['conflict']) ? 409 : 422)));

        return response()->json($res, $status ?: 200);
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    private function resolveResellerId(Request $request, array $allowedIds): ?int
    {
        $id = (int) $request->input('reseller_id');
        return $id && in_array($id, array_map('intval', $allowedIds), true) ? $id : null;
    }

    private function filters(Request $request): array
    {
        $f = [
            'type'         => in_array($request->input('type'), ['gangguan', 'pemasangan'], true) ? $request->input('type') : null,
            'teknisi_id'   => $request->integer('teknisi_id') ?: null,
            'priority'     => in_array($request->input('priority'), ['low', 'medium', 'high', 'critical'], true) ? $request->input('priority') : null,
            'zone_id'      => $request->integer('zone_id') ?: null,
            'q'            => trim((string) $request->input('q', '')) ?: null,
            'closed_days'  => max(0, min(90, $request->has('closed_days') ? $request->integer('closed_days') : 7)),
            'only_overdue' => $request->boolean('only_overdue'),
        ];
        return $f;
    }

    private function decorate(array $card, ?Ticket $t, bool $canEdit, $user): array
    {
        $card['allowed'] = ($canEdit && $t) ? array_values(TicketKanban::allowedMoves($t, 'admin', $user)) : [];

        $type = $card['type'] ?? $t?->type;
        $card['admin_url'] = null;
        if ($type === 'pemasangan' && Route::has('installation-tickets.show')) {
            $card['admin_url'] = route('installation-tickets.show', $card['id']);
        } elseif (Route::has('tickets.detail')) {
            $card['admin_url'] = route('tickets.detail', $card['id']);
        }
        return $card;
    }

    /**
     * Ringkasan per mitra (satu query agregat): antrian / ditugaskan / dikerjakan / selesai / overdue.
     */
    private function overview($resellers): array
    {
        $ids = $resellers->pluck('id')->all();
        if (!$ids) return [];

        $sla      = max(1, TicketKanban::slaHours());
        $deadline = now()->subHours($sla)->toDateTimeString();
        $hasTech  = 'EXISTS (SELECT 1 FROM ticket_technicians tt WHERE tt.ticket_id = tickets.id)';

        $rows = Ticket::query()
            ->whereIn('reseller_id', $ids)
            ->whereIn('type', ['gangguan', 'pemasangan'])
            ->whereIn('status', ['open', 'in_progress', 'resolved'])
            ->groupBy('reseller_id')
            ->selectRaw("reseller_id,
                SUM(CASE WHEN status = 'open' AND NOT {$hasTech} THEN 1 ELSE 0 END) AS antrian,
                SUM(CASE WHEN status = 'open' AND {$hasTech} THEN 1 ELSE 0 END) AS ditugaskan,
                SUM(CASE WHEN status = 'in_progress' THEN 1 ELSE 0 END) AS dikerjakan,
                SUM(CASE WHEN status = 'resolved' THEN 1 ELSE 0 END) AS selesai,
                SUM(CASE WHEN status IN ('open','in_progress') AND created_at < ? THEN 1 ELSE 0 END) AS overdue", [$deadline])
            ->get()
            ->keyBy('reseller_id');

        $teknisiCounts = DB::table('reseller_teknisi')->whereIn('reseller_id', $ids)
            ->selectRaw('reseller_id, COUNT(*) AS c')->groupBy('reseller_id')->pluck('c', 'reseller_id');

        return $resellers->map(function ($r) use ($rows, $teknisiCounts) {
            $row = $rows->get($r->id);
            $out = [
                'id'         => $r->id,
                'name'       => $r->name,
                'teknisi'    => (int) ($teknisiCounts[$r->id] ?? 0),
                'antrian'    => (int) ($row->antrian ?? 0),
                'ditugaskan' => (int) ($row->ditugaskan ?? 0),
                'dikerjakan' => (int) ($row->dikerjakan ?? 0),
                'selesai'    => (int) ($row->selesai ?? 0),
                'overdue'    => (int) ($row->overdue ?? 0),
            ];
            $out['aktif'] = $out['antrian'] + $out['ditugaskan'] + $out['dikerjakan'] + $out['selesai'];
            return $out;
        })->sortByDesc('aktif')->values()->all();
    }
}
