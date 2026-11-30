<?php

namespace App\Http\Controllers\Features;

use App\Http\Controllers\Controller;
use App\Support\Features\Approval\Approval;
use App\Support\Features\Approval\ApprovalException;
use App\Support\Features\Approval\ApprovalRequest;
use Illuminate\Http\Request;

/**
 * "Permintaan Saya" (/persetujuan-saya): pembuat melihat status permintaan persetujuannya sendiri dan boleh
 * membatalkan yang masih menunggu. Route approval-mine.* sengaja tidak dipetakan ke permission menu
 * (semua staf admin boleh), karena data selalu dibatasi requested_by = user login.
 */
class ApprovalMineController extends Controller
{
    private function mine(int $id): ApprovalRequest
    {
        abort_unless(Approval::ready(), 404);
        return ApprovalRequest::query()->where('requested_by', (int) auth()->id())->findOrFail($id);
    }

    public function index(Request $request)
    {
        $ready = Approval::ready();
        $requests = null;
        if ($ready) {
            $requests = ApprovalAdminController::filtered($request, 'all')
                ->where('requested_by', (int) auth()->id())
                ->orderByRaw("CASE status WHEN 'pending' THEN 0 ELSE 1 END")
                ->latest('id')->paginate(25)->withQueryString();
        }

        return view('features.approval.index', [
            'mode'       => 'mine',
            'tab'        => 'list',
            'ready'      => $ready,
            'enabled'    => Approval::enabled(),
            'requests'   => $requests,
            'summary'    => ['status' => [], 'pending_amount' => 0, 'today' => 0],
            'requesters' => [],
            'actions'    => ApprovalAdminController::actionOptions(),
            'filters'    => ApprovalAdminController::filterValues($request, 'all'),
            'settings'   => [],
            'canEdit'    => Approval::canApprove(auth()->user()),
            'canViewInbox' => ApprovalAdminController::canViewInbox(),
            'myPending'  => $ready ? ApprovalRequest::query()->where('requested_by', (int) auth()->id())->where('status', 'pending')->count() : 0,
        ]);
    }

    public function show(int $approval)
    {
        return view('features.approval.show', ApprovalAdminController::showData($this->mine($approval), 'mine'));
    }

    public function cancel(Request $request, int $approval)
    {
        $r = $this->mine($approval);
        try {
            Approval::cancel($r, $request->user());
        } catch (ApprovalException $e) {
            return ApprovalAdminController::decisionResponse($request, false, $e->getMessage(), $r);
        }
        return ApprovalAdminController::decisionResponse($request, true, "Permintaan #{$r->id} dibatalkan.", $r);
    }
}
