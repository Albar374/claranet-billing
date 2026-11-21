<?php
namespace App\Http\Controllers;

use App\Models\InfraUpdateRequest;
use App\Models\Odp;
use App\Models\Odc;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class InfraUpdateRequestController extends Controller
{
    public function index(Request $request)
    {
        $query = InfraUpdateRequest::with(['requester', 'reviewer'])->latest();

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('type')) {
            $query->where('type', $request->type);
        }

        $requests     = $query->paginate(20)->withQueryString();
        $pendingCount = InfraUpdateRequest::where('status', 'pending')->count();

        return view('admin.infra-requests.index', compact('requests', 'pendingCount'));
    }

    public function show(InfraUpdateRequest $infraRequest)
    {
        $infraRequest->load(['requester', 'reviewer']);
        $labels = InfraUpdateRequest::fieldLabels();
        $record = $infraRequest->record;

        return view('admin.infra-requests.show', compact('infraRequest', 'labels', 'record'));
    }

    public function approve(Request $request, InfraUpdateRequest $infraRequest)
    {
        if ($infraRequest->status !== 'pending') {
            return back()->with('error', 'Request ini sudah diproses.');
        }

        $data = $infraRequest->new_data;

        if ($infraRequest->action === 'create') {
            if ($infraRequest->type === 'odp') {
                Odp::create($data);
            } else {
                Odc::create($data);
            }
        } else {
            $record = $infraRequest->type === 'odp'
                ? Odp::find($infraRequest->record_id)
                : Odc::find($infraRequest->record_id);

            if ($record) {
                $record->update($data);
            }
        }

        $infraRequest->update([
            'status'       => 'approved',
            'reviewed_by'  => Auth::id(),
            'reviewed_at'  => now(),
            'review_notes' => $request->input('review_notes'),
        ]);

        if ($infraRequest->requested_by) {
            app(\App\Services\AppNotificationService::class)->notifyTechnicianInfraApproved(
                $infraRequest->requested_by,
                strtoupper($infraRequest->type),
                $infraRequest->action,
                route('infra-requests.show', $infraRequest)
            );
        }

        return back()->with('success', 'Request disetujui dan data berhasil diperbarui.');
    }

    public function reject(Request $request, InfraUpdateRequest $infraRequest)
    {
        if ($infraRequest->status !== 'pending') {
            return back()->with('error', 'Request ini sudah diproses.');
        }

        $infraRequest->update([
            'status'       => 'rejected',
            'reviewed_by'  => Auth::id(),
            'reviewed_at'  => now(),
            'review_notes' => $request->input('review_notes'),
        ]);

        if ($infraRequest->requested_by) {
            app(\App\Services\AppNotificationService::class)->notifyTechnicianInfraRejected(
                $infraRequest->requested_by,
                strtoupper($infraRequest->type),
                $infraRequest->action,
                route('infra-requests.show', $infraRequest),
                (string) $request->input('review_notes', '')
            );
        }

        return back()->with('success', 'Request ditolak.');
    }

    public function destroy(InfraUpdateRequest $infraRequest)
    {
        $infraRequest->delete();
        return redirect()->route('infra-requests.index')->with('success', 'Request dihapus.');
    }
}
