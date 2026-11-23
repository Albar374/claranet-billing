<?php

namespace App\Http\Controllers\Features;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Ticket;
use App\Services\DeveloperRoleContextService;
use App\Support\Features\FieldIntegration;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Aksi KONTRAK DIGITAL di Tiket Pemasangan admin (modul native aplikasi staf / web) —
 * routes/features/field_integration.php: installation-tickets.contract.open / .send
 * (izin menu installation-tickets.index via menu.access; tulis wajib installation-tickets.index.edit,
 * contracts.manage atau contracts.index.edit). Dipanggil lewat WebProxy (Accept JSON) maupun form web.
 * Kirim ulang / PDF di modul Kontrak memakai route admin fitur kontrak (contracts.resend / contracts.pdf).
 *
 * Bila fitur kontrak belum terpasang/aktif → 404.
 */
class FieldContractController extends Controller
{
    private function can(string ...$permissions): bool
    {
        $u = auth()->user();
        if (!$u) return false;
        $ctx = app(DeveloperRoleContextService::class);
        if ($ctx->canUseDeveloperBypass($u) || $u->hasRole('Administrator')) return true;
        foreach ($permissions as $p) {
            if ($ctx->canAccessPermission($u, $p)) return true;
        }
        return false;
    }

    private function reply(Request $request, bool $ok, string $message, array $extra = [])
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $message] + $extra, $ok ? 200 : 422);
        }
        return back()->with($ok ? 'success' : 'error', $message);
    }

    // ── Aksi Kontrak di Tiket Pemasangan (admin) ────────────────────────────

    private function ticketCustomer(Ticket $ticket): Customer
    {
        abort_unless(FieldIntegration::contractsEnabled(), 404, 'Fitur kontrak digital belum aktif.');
        abort_unless($this->can('installation-tickets.index.edit', 'contracts.manage', 'contracts.index.edit'), 403, 'Anda hanya memiliki akses lihat pada menu ini.');
        abort_unless($ticket->type === 'pemasangan', 422, 'Kontrak hanya untuk tiket pemasangan.');
        $customer = $ticket->customer;
        abort_unless($customer !== null, 422, 'Pelanggan belum dibuat (aktivasi belum selesai).');
        return $customer;
    }

    /** Siapkan kontrak (tanpa WA) → JSON {url} / redirect ke halaman tanda tangan. */
    public function ticketOpen(Request $request, Ticket $ticket)
    {
        $customer = $this->ticketCustomer($ticket);
        try {
            $k = FieldIntegration::ensureContract($customer, auth()->id());
        } catch (\Throwable $e) {
            return $this->reply($request, false, 'Gagal menyiapkan kontrak: ' . $e->getMessage());
        }
        $url = FieldIntegration::signUrl($k);
        if (!$request->expectsJson() && $url && (string) $k->status !== 'signed') {
            return redirect()->away($url);
        }

        return $this->reply($request, true, (string) $k->status === 'signed'
            ? 'Kontrak pelanggan ini sudah ditandatangani.'
            : 'Kontrak siap ditandatangani. Buka "Link Tanda Tangan" di detail tiket.', ['url' => $url]);
    }

    public function ticketSend(Request $request, Ticket $ticket)
    {
        $customer = $this->ticketCustomer($ticket);
        try {
            FieldIntegration::sendContract($customer, auth()->id());
        } catch (\Throwable $e) {
            Log::warning('FieldContract ticketSend gagal', ['ticket' => $ticket->id, 'error' => $e->getMessage()]);
            return $this->reply($request, false, 'Gagal mengirim kontrak: ' . $e->getMessage());
        }

        return $this->reply($request, true, 'Link tanda tangan kontrak dikirim ke WhatsApp ' . ($customer->whatsapp ?: 'pelanggan') . '.');
    }
}
