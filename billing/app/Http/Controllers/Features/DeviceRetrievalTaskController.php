<?php

namespace App\Http\Controllers\Features;

use App\Http\Controllers\Controller;
use App\Models\DismantleTicket;
use App\Support\Features\DeviceRetrieval\DeviceRetrieval;
use App\Support\Features\DeviceRetrieval\DeviceRetrievalItem;
use Illuminate\Http\Request;

/**
 * Portal teknisi "Tarik Perangkat": tugas tarik milik teknisi (tiket dismantle yang ditugaskan kepadanya), catat hasil
 * per perangkat (kembali baik / rusak / hilang / pelanggan menolak) + foto opsional. Middleware portal:teknisi.
 * Cakupan selalu dicek lewat DeviceRetrieval::isAssigned. Aksi catat juga dipakai modul aplikasi staf (WebProxy).
 */
class DeviceRetrievalTaskController extends Controller
{
    use DeviceRetrievalItemActions;

    private function unavailable()
    {
        if (!DeviceRetrieval::ready()) {
            return redirect()->route('teknisi.dashboard')->with('error', 'Tabel Penarikan Perangkat belum ada.');
        }
        if (!DeviceRetrieval::enabled()) {
            return redirect()->route('teknisi.dashboard')->with('error', 'Fitur Penarikan Perangkat sedang nonaktif.');
        }
        return null;
    }

    private function findTicket(int $id): ?DismantleTicket
    {
        $t = DismantleTicket::with('dismantle.customer.package')->find($id);
        return $t && DeviceRetrieval::isAssigned(auth()->user(), $t) ? $t : null;
    }

    public function index()
    {
        if ($r = $this->unavailable()) return $r;
        $u = auth()->user();
        $count = fn ($pending) => DeviceRetrievalItem::query()->selectRaw('COUNT(*)')->whereColumn('dismantle_ticket_id', 'dismantle_tickets.id')
            ->when($pending, fn ($q) => $q->whereNull('outcome'));

        $open = DeviceRetrieval::scopeAssigned(DismantleTicket::query(), $u)
            ->with('dismantle.customer:id,name,customer_id,address')
            ->addSelect(['items_total' => $count(false), 'items_pending' => $count(true)])
            ->whereIn('status', DeviceRetrieval::OPEN_TICKET)
            ->orderBy('dismantle_tickets.created_at')->limit(200)->get();

        $done = DeviceRetrieval::scopeAssigned(DismantleTicket::query(), $u)
            ->with('dismantle.customer:id,name,customer_id')
            ->where('status', 'done')
            ->whereIn('id', DeviceRetrievalItem::query()->select('dismantle_ticket_id'))
            ->orderByDesc('completed_at')->limit(20)->get();

        return view('features.device-retrieval.teknisi.index', compact('open', 'done'));
    }

    public function show(int $ticket)
    {
        if ($r = $this->unavailable()) return $r;
        $t = $this->findTicket($ticket);
        if (!$t) return redirect()->route('teknisi.device-retrieval.index')->with('error', 'Tugas tarik tidak ditemukan.');
        // Tiket dari alur lama tanpa daftar perangkat → siapkan otomatis supaya teknisi bisa mencatat.
        if (in_array($t->status, DeviceRetrieval::OPEN_TICKET, true)) DeviceRetrieval::ensureItems($t);
        $items = DeviceRetrievalItem::where('dismantle_ticket_id', $t->id)->orderBy('id')->get();
        $canFill = $t->status !== 'cancelled';
        return view('features.device-retrieval.teknisi.show', compact('t', 'items', 'canFill'));
    }

    public function recordItem(Request $request, int $item)
    {
        if ($r = $this->unavailable()) return $r;
        $it = DeviceRetrievalItem::find($item);
        $t = $it ? $this->findTicket((int) $it->dismantle_ticket_id) : null;
        if (!$it || !$t) return back()->with('error', 'Perangkat tidak ditemukan.');
        return $this->recordItemOutcome($request, $it, false);
    }
}
