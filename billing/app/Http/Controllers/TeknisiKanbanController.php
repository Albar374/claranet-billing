<?php
namespace App\Http\Controllers;

use App\Models\Ticket;
use App\Services\CompanyContext;
use App\Support\TicketKanban;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Papan Tugas (Kanban) teknisi — hanya tiket yang ditugaskan ke teknisi login.
 * Teknisi mitra: tiket milik reseller-nya; teknisi ISP: tiket ISP (reseller_id NULL).
 * Logika tahap & perpindahan ada di App\Support\TicketKanban (server-enforced).
 */
class TeknisiKanbanController extends Controller
{
    /** Tahap yang tampil di papan teknisi (antrian = belum ditugaskan, tidak relevan). */
    private const BOARD_STAGES = ['ditugaskan', 'dikerjakan', 'selesai', 'ditutup'];

    private bool $resellerIdLoaded = false;
    private ?int $resellerIdCache  = null;

    /** Sama dengan TeknisiPortalController::getResellerId(): reseller pemilik teknisi mitra, null = teknisi ISP. */
    private function getResellerId(): ?int
    {
        if (!$this->resellerIdLoaded) {
            $user = Auth::user();
            $rid  = $user && method_exists($user, 'resellerIdAsTeknisi')
                ? $user->resellerIdAsTeknisi()
                : DB::table('reseller_teknisi')->where('user_id', Auth::id())->value('reseller_id');
            $this->resellerIdCache  = $rid !== null ? (int) $rid : null;
            $this->resellerIdLoaded = true;
        }
        return $this->resellerIdCache;
    }

    /** Sama dengan TeknisiPortalController::authorizeTicket(): wajib ditugaskan + (mitra) tiket reseller-nya. */
    private function authorizeTicket(Ticket $ticket): void
    {
        abort_if(!$ticket->technicians->contains('id', Auth::id()), 403, 'Tiket ini tidak ditugaskan kepada Anda.');
        $rid = $this->getResellerId();
        if ($rid !== null) {
            abort_if((int) $ticket->reseller_id !== $rid, 403, 'Tiket ini bukan milik mitra Anda.');
        }
    }

    /** Query flag perusahaan B (?c=b) agar route-model binding & board memakai koneksi yang sama. */
    private function companyFlag(): ?string
    {
        return app(CompanyContext::class)->isCompanyB() ? 'b' : null;
    }

    private function filters(Request $request): array
    {
        $type = $request->query('type');
        $prio = $request->query('priority');
        return [
            'type'         => in_array($type, ['gangguan', 'pemasangan'], true) ? $type : null,
            'priority'     => is_string($prio) && $prio !== '' ? $prio : null,
            'q'            => trim((string) $request->query('q', '')) ?: null,
            'only_overdue' => $request->boolean('only_overdue'),
            'closed_days'  => max(1, min(30, (int) $request->query('closed_days', 3))),
            'stages'       => self::BOARD_STAGES,
        ];
    }

    /** Board untuk teknisi login, dibatasi pada tahap BOARD_STAGES. */
    private function boardFor(Request $request): array
    {
        $board = TicketKanban::board($this->getResellerId(), $this->filters($request), (int) Auth::id());

        $stages = [];
        foreach (self::BOARD_STAGES as $key) {
            if (isset($board['stages'][$key])) $stages[$key] = $board['stages'][$key];
        }
        $board['stages'] = $stages;
        unset($board['teknisi']); // daftar teknisi lain tidak relevan bagi teknisi

        return $board;
    }

    public function index(Request $request)
    {
        $user = Auth::user();
        try {
            $board = $this->boardFor($request);
            $error = null;
        } catch (\Throwable $e) {
            Log::warning('Papan teknisi gagal dimuat: ' . $e->getMessage(), ['user_id' => $user->id]);
            $board = ['stages' => [], 'summary' => []];
            $error = 'Papan tugas gagal dimuat. Coba muat ulang.';
        }

        $allStages = TicketKanban::stages();
        $stageMeta = array_intersect_key($allStages, array_flip(self::BOARD_STAGES));

        // Toggle perusahaan A/B hanya untuk staf bersama (company_id kosong) pada mode dua perusahaan.
        $showCompanyToggle = !CompanyContext::singleCompany() && empty($user->company_id);

        // Matriks perpindahan untuk UI ("from>to" => rule); tetap divalidasi server di move().
        try {
            $moveRules = TicketKanban::moveRules('teknisi');
        } catch (\Throwable) {
            $moveRules = [];
        }

        return view('teknisi.kanban', [
            'moveRules'         => $moveRules,
            'board'             => $board,
            'stageMeta'         => $stageMeta,
            'filters'           => $this->filters($request),
            'isMitra'           => $this->getResellerId() !== null,
            'companyFlag'       => $this->companyFlag(),
            'showCompanyToggle' => $showCompanyToggle,
            'loadError'         => $error,
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        try {
            return response()->json(['ok' => true] + $this->boardFor($request));
        } catch (\Throwable $e) {
            Log::warning('Papan teknisi (data) gagal: ' . $e->getMessage(), ['user_id' => Auth::id()]);
            return response()->json(['ok' => false, 'message' => 'Gagal memuat papan tugas.'], 500);
        }
    }

    public function move(Request $request, Ticket $ticket): JsonResponse
    {
        $data = $request->validate([
            'to'   => 'required|string|in:' . implode(',', TicketKanban::STAGES),
            'from' => 'nullable|string|in:' . implode(',', TicketKanban::STAGES),
            'note' => 'nullable|string|max:1000',
        ]);

        $this->authorizeTicket($ticket);

        try {
            $res = TicketKanban::move($ticket, $data['to'], 'teknisi', Auth::user(), [
                'from' => $data['from'] ?? null,
                'note' => $data['note'] ?? null,
            ]);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage() ?: 'Aksi tidak diizinkan.'], $e->getStatusCode());
        } catch (\Throwable $e) {
            Log::warning('Papan teknisi (pindah) gagal: ' . $e->getMessage(), ['ticket_id' => $ticket->id, 'user_id' => Auth::id()]);
            return response()->json(['ok' => false, 'message' => 'Gagal memindahkan tiket.'], 500);
        }

        // need_form = URL form penyelesaian (foto/ODP/redaman wajib) → UI membuka halaman tsb.
        $needForm = $res['need_form'] ?? null;
        if ($needForm && $this->companyFlag() === 'b' && !str_contains($needForm, 'c=b')) {
            // Sisipkan query SEBELUM fragment (#selesaikan) agar ?c=b tidak masuk ke hash.
            [$base, $frag] = array_pad(explode('#', $needForm, 2), 2, null);
            $needForm = $base . (str_contains($base, '?') ? '&' : '?') . 'c=b'
                . ($frag !== null ? '#' . $frag : '');
        }
        $res['need_form'] = $needForm;

        $status = (int) ($res['code'] ?? 0);
        if ($status < 200 || $status > 599) {
            $status = !empty($res['conflict']) ? 409 : ((empty($res['ok']) && !$needForm) ? 422 : 200);
        }

        return response()->json($res, $status);
    }
}
