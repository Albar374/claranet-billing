<?php

namespace App\AppModules\Persetujuan;

use App\AppModules\Action;
use App\AppModules\AppModule;
use App\AppModules\Field;
use App\Models\User;
use App\Support\Features\Approval\Approval;
use App\Support\Features\Approval\ApprovalRequest;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Laporan → Persetujuan Berjenjang (ApprovalAdminController web) di aplikasi staf: kotak masuk permintaan
 * (default status Menunggu; filter status/aksi; cari ringkasan/subjek/pembuat), detail + rincian handler,
 * aksi "Setujui" / "Tolak" → route web approvals.approve / approvals.reject (POST, butuh approvals.index.edit).
 * Pengaturan hanya di web. Konteks perusahaan aktif (koneksi default), sama dengan web.
 */
class ApprovalInboxModule extends AppModule
{
    public function key(): string { return 'approvals'; }
    public function menuRoutes(): array { return ['approvals.index']; }
    public function title(): string { return 'Persetujuan Berjenjang'; }
    public function icon(): string { return 'fa-stamp'; }
    public function permission(): string { return Approval::MENU; }

    public function canView(User $user): bool
    {
        return Approval::ready() && parent::canView($user);
    }

    public function canWrite(User $user): bool
    {
        return Approval::canApprove($user);
    }

    public function allows(string $ability, Model $model): bool
    {
        if (in_array($ability, ['edit', 'delete'], true)) return false;
        return true;
    }

    public function query(User $user, Request $request): Builder
    {
        return ApprovalRequest::query();
    }

    public function defaultSort(): array { return ['id', 'desc']; }
    public function sortable(): array { return ['id' => 'Terbaru', 'amount' => 'Nominal']; }
    public function searchable(): array { return ['summary', 'subject_label', 'requested_name']; }

    public function filters(): array
    {
        $actions = [];
        foreach (Approval::registry() as $k => $def) $actions[$k] = (string) ($def['label'] ?? $k);
        return [
            Field::make('status', 'Status')->type('select')->options(ApprovalRequest::STATUSES)->default('pending'),
            Field::make('action_key', 'Aksi')->type('select')->options($actions),
        ];
    }

    public function listSummary(Builder $q, User $user): array
    {
        $row = (clone $q)->setEagerLoads([])->reorder()
            ->selectRaw("SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_n,
                COALESCE(SUM(CASE WHEN status = 'pending' THEN amount ELSE 0 END), 0) as pending_s")->toBase()->first();
        return [
            ['label' => 'Menunggu', 'value' => (int) ($row->pending_n ?? 0), 'type' => 'number', 'tone' => 'warning'],
            ['label' => 'Nominal menunggu', 'value' => (float) ($row->pending_s ?? 0), 'type' => 'money'],
        ];
    }

    public function row(Model $m): array
    {
        return [
            'id'       => $m->id,
            'title'    => '#' . $m->id . ' · ' . $m->summary,
            'subtitle' => $m->actionLabel() . ' · ' . ($m->requested_name ?: '-') . ' · ' . ($m->created_at?->format('d/m/Y H:i') ?? '-'),
            'badge'    => ['label' => $m->statusLabel(), 'tone' => ApprovalRequest::STATUS_TONE[$m->status] ?? 'neutral'],
            'meta'     => trim(($m->subject_label ?: '') . ($m->amount !== null ? ' · ' . Field::formatMoney($m->amount) : ''), ' ·'),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('summary', 'Ringkasan'),
            Field::make('action', 'Aksi')->value(fn ($m) => $m->actionLabel()),
            Field::make('status', 'Status')->type('select')->options(ApprovalRequest::STATUSES)->badge(ApprovalRequest::STATUS_TONE),
            Field::make('subject', 'Subjek')->value(fn ($m) => trim(($m->subjectShort() ? $m->subjectShort() . ' ' : '') . ($m->subject_label ?: ($m->subject_id ? '#' . $m->subject_id : '-')))),
            Field::make('amount', 'Nominal')->type('money'),
            Field::make('reason', 'Alasan Pembuat')->type('textarea'),
            Field::make('requested_name', 'Diajukan oleh'),
            Field::make('created_at', 'Diajukan')->type('datetime'),
            Field::make('decided_name', 'Diputuskan oleh'),
            Field::make('decided_at', 'Diputuskan')->type('datetime'),
            Field::make('decision_note', 'Catatan Keputusan')->type('textarea'),
            Field::make('result_message', 'Hasil')->type('textarea'),
            Field::make('error', 'Kesalahan')->type('textarea'),
        ];
    }

    public function detail(Model $model): array
    {
        $out = parent::detail($model);
        $rows = [];
        foreach (Approval::describe($model) as $label => $value) {
            $rows[] = ['label' => (string) $label, 'value' => $value, 'display' => $value];
        }
        if ($rows) $out['sections'] = [['title' => 'Rincian Aksi', 'fields' => $rows]];
        return $out;
    }

    public function actions(): array
    {
        $open = fn ($m, $u) => $m && $m->status === 'pending' && (int) $m->requested_by !== (int) $u->id;

        return [
            Action::make('setujui', 'Setujui')->route('approvals.approve')->icon('fa-check')->tone('success')
                ->visible($open)
                ->fields([Field::make('decision_note', 'Catatan')->type('textarea')->max(1000)->placeholder('Opsional')])
                ->confirm('Setujui & jalankan aksi ini sekarang?'),
            Action::make('tolak', 'Tolak')->route('approvals.reject')->icon('fa-xmark')->tone('danger')
                ->visible($open)
                ->fields([Field::make('decision_note', 'Alasan penolakan')->type('textarea')->max(1000)->required(true)->placeholder('Wajib diisi')]),
        ];
    }
}
