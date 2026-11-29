<?php

namespace App\AppModules\Analitik;

use App\AppModules\Action;
use App\AppModules\AppModule;
use App\AppModules\Field;
use App\Models\User;
use App\Support\Features\Audit\Audit;
use App\Support\Features\Audit\AuditFinding;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Laporan → Audit & Anti-Kecurangan (AuditFindingController web) di aplikasi staf: daftar temuan baca-saja
 * (filter status/tingkat/aturan, cari judul/subjek/pelaku) + aksi tinjau "Wajar" / "Ditindaklanjuti" /
 * "Buka lagi" → route web audit-findings.update (PUT). Pengaturan, pindai & ekspor CSV hanya di web.
 * Konteks perusahaan aktif (koneksi default), sama dengan web.
 */
class AuditFindingModule extends AppModule
{
    public function key(): string { return 'audit-findings'; }
    public function menuRoutes(): array { return ['audit-findings.index']; }
    public function title(): string { return 'Audit & Anti-Kecurangan'; }
    public function icon(): string { return 'fa-user-secret'; }
    public function permission(): string { return 'audit-findings.index'; }

    public function canView(User $user): bool
    {
        return Audit::ready() && parent::canView($user);
    }

    public function query(User $user, Request $request): Builder
    {
        return AuditFinding::query();
    }

    public function defaultSort(): array { return ['id', 'desc']; }
    public function sortable(): array { return ['id' => 'Terbaru', 'amount' => 'Nominal']; }
    public function searchable(): array { return ['title', 'subject_label', 'actor_name']; }

    public function filters(): array
    {
        return [
            Field::make('status', 'Status')->type('select')->options(AuditFinding::STATUSES)->default('open'),
            Field::make('severity', 'Tingkat')->type('select')->options(AuditFinding::SEVERITIES),
            Field::make('rule_key', 'Aturan')->type('select')->options(AuditFinding::RULES),
        ];
    }

    public function listSummary(Builder $q, User $user): array
    {
        $row = (clone $q)->setEagerLoads([])->reorder()
            ->selectRaw("SUM(CASE WHEN status = 'open' THEN 1 ELSE 0 END) as open_n,
                SUM(CASE WHEN status = 'open' AND severity = 'high' THEN 1 ELSE 0 END) as high_n,
                COALESCE(SUM(CASE WHEN status = 'open' THEN amount ELSE 0 END), 0) as open_s")->toBase()->first();
        return [
            ['label' => 'Belum ditinjau', 'value' => (int) ($row->open_n ?? 0), 'type' => 'number', 'tone' => 'warning'],
            ['label' => 'Tingkat tinggi', 'value' => (int) ($row->high_n ?? 0), 'type' => 'number', 'tone' => 'danger'],
            ['label' => 'Nominal terbuka', 'value' => (float) ($row->open_s ?? 0), 'type' => 'money'],
        ];
    }

    public function row(Model $m): array
    {
        return [
            'id'       => $m->id,
            'title'    => $m->title,
            'subtitle' => $m->ruleLabel() . ' · ' . ($m->actor_name ?: '-') . ' · ' . ($m->created_at?->format('d/m/Y H:i') ?? '-'),
            'badge'    => ['label' => $m->severityLabel(), 'tone' => AuditFinding::SEVERITY_TONE[$m->severity] ?? 'neutral'],
            'meta'     => $m->statusLabel() . ($m->amount !== null ? ' · ' . Field::formatMoney($m->amount) : ''),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('title', 'Temuan'),
            Field::make('rule', 'Aturan')->value(fn ($m) => $m->ruleLabel()),
            Field::make('severity', 'Tingkat')->type('select')->options(AuditFinding::SEVERITIES)->badge(AuditFinding::SEVERITY_TONE),
            Field::make('status', 'Status')->type('select')->options(AuditFinding::STATUSES)->badge(AuditFinding::STATUS_TONE),
            Field::make('subject', 'Subjek')->value(fn ($m) => trim(($m->subjectShort() ? $m->subjectShort() . ' ' : '') . ($m->subject_label ?: ('#' . $m->subject_id)))),
            Field::make('actor_name', 'Pelaku'),
            Field::make('amount', 'Nominal')->type('money'),
            Field::make('period', 'Periode'),
            Field::make('occurred_at', 'Kejadian')->type('datetime'),
            Field::make('created_at', 'Terdeteksi')->type('datetime'),
            Field::make('rincian', 'Rincian')->type('textarea')->value(fn ($m) => collect($m->detailLines())
                ->map(fn ($v, $k) => "{$k}: {$v}")->implode("\n")),
            Field::make('reviewer_name', 'Ditinjau oleh'),
            Field::make('reviewed_at', 'Ditinjau')->type('datetime'),
            Field::make('review_note', 'Catatan Peninjau')->type('textarea'),
        ];
    }

    public function actions(): array
    {
        $note = fn (bool $required) => Field::make('review_note', 'Catatan')->type('textarea')->max(1000)
            ->required($required)->placeholder($required ? 'Tindakan yang diambil' : 'Opsional');

        return [
            Action::make('wajar', 'Wajar')->route('audit-findings.update')->method('PUT')->icon('fa-check')->tone('success')
                ->visible(fn ($m) => $m && $m->status === 'open')
                ->fields([$note(false)])
                ->input(fn () => ['status' => 'ok'])
                ->confirm('Tandai temuan ini wajar?'),
            Action::make('tindak', 'Ditindaklanjuti')->route('audit-findings.update')->method('PUT')->icon('fa-gavel')->tone('warning')
                ->visible(fn ($m) => $m && $m->status === 'open')
                ->fields([$note(true)])
                ->input(fn () => ['status' => 'ditindaklanjuti']),
            Action::make('buka', 'Buka Lagi')->route('audit-findings.update')->method('PUT')->icon('fa-rotate-left')->tone('neutral')
                ->visible(fn ($m) => $m && $m->status !== 'open')
                ->input(fn () => ['status' => 'open'])
                ->confirm('Buka kembali temuan ini?'),
        ];
    }
}
