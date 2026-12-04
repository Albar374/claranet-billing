<?php

namespace App\Http\Controllers\Features;

use App\Exports\Generic\RowsExport;
use App\Http\Controllers\Controller;
use App\Support\Features\Audit\Audit;
use App\Support\Features\Audit\AuditFinding;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Halaman admin "Audit & Anti-Kecurangan" (/audit-kecurangan). Permission audit-findings.index (lihat, detail,
 * ekspor CSV) + audit-findings.index.edit (tinjau, pindai, pengaturan). Konteks perusahaan = koneksi default.
 */
class AuditFindingController extends Controller
{
    private function canEdit(): bool
    {
        return (bool) auth()->user()?->canEditMenu(Audit::MENU);
    }

    /** Filter daftar dari query string (status, severity, rule, actor, q, from, to). */
    private function filtered(Request $request): Builder
    {
        $q = AuditFinding::query();
        $status = (string) $request->query('status', 'open');
        if ($status !== 'all' && array_key_exists($status, AuditFinding::STATUSES)) $q->where('status', $status);
        if (array_key_exists((string) $request->query('severity'), AuditFinding::SEVERITIES)) $q->where('severity', $request->query('severity'));
        if (array_key_exists((string) $request->query('rule'), AuditFinding::RULES)) $q->where('rule_key', $request->query('rule'));
        if ($request->filled('actor')) $q->where('actor_user_id', (int) $request->query('actor'));
        if (($s = trim((string) $request->query('q', ''))) !== '') {
            $q->where(fn ($w) => $w->where('title', 'like', "%{$s}%")->orWhere('subject_label', 'like', "%{$s}%")
                ->orWhere('actor_name', 'like', "%{$s}%"));
        }
        foreach (['from' => '>=', 'to' => '<='] as $k => $op) {
            $v = (string) $request->query($k, '');
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
                $q->where('created_at', $op, $k === 'from' ? $v . ' 00:00:00' : $v . ' 23:59:59');
            }
        }
        return $q;
    }

    public function index(Request $request)
    {
        $ready = Audit::ready();
        $findings = null;
        $summary = ['status' => [], 'severity' => [], 'rules' => [], 'open_amount' => 0, 'today' => 0];
        $actors = [];
        if ($ready) {
            $findings = $this->filtered($request)
                ->orderByRaw("CASE status WHEN 'open' THEN 0 ELSE 1 END")
                ->orderByRaw("CASE severity WHEN 'high' THEN 0 WHEN 'medium' THEN 1 ELSE 2 END")
                ->latest('id')->paginate(25)->withQueryString();
            $summary = Audit::summary();
            $actors = AuditFinding::query()->whereNotNull('actor_user_id')->select('actor_user_id', 'actor_name')
                ->distinct()->orderBy('actor_name')->limit(200)->get()
                ->mapWithKeys(fn ($r) => [(int) $r->actor_user_id => (string) $r->actor_name])->all();
        }

        return view('features.audit.index', [
            'ready'    => $ready,
            'enabled'  => Audit::enabled(),
            'findings' => $findings,
            'summary'  => $summary,
            'actors'   => $actors,
            'filters'  => [
                'status'   => (string) $request->query('status', 'open'),
                'severity' => (string) $request->query('severity', ''),
                'rule'     => (string) $request->query('rule', ''),
                'actor'    => (string) $request->query('actor', ''),
                'q'        => (string) $request->query('q', ''),
                'from'     => (string) $request->query('from', ''),
                'to'       => (string) $request->query('to', ''),
            ],
            'settings' => Audit::settings(),
            'canEdit'  => $this->canEdit(),
        ]);
    }

    public function show(AuditFinding $finding)
    {
        $related = collect();
        if (($finding->subject_type && $finding->subject_id) || $finding->actor_user_id) {
            $related = AuditFinding::query()->where('id', '!=', $finding->id)
                ->where(function ($w) use ($finding) {
                    if ($finding->subject_type && $finding->subject_id) {
                        $w->orWhere(fn ($s) => $s->where('subject_type', $finding->subject_type)->where('subject_id', $finding->subject_id));
                    }
                    if ($finding->actor_user_id) $w->orWhere('actor_user_id', $finding->actor_user_id);
                })
                ->latest('id')->limit(10)->get();
        }

        return view('features.audit.show', [
            'f'       => $finding,
            'canEdit' => $this->canEdit(),
            'related' => $related,
        ]);
    }

    /** Tinjau temuan: status ok (wajar) / ditindaklanjuti / open (buka lagi) + catatan. */
    public function update(Request $request, AuditFinding $finding)
    {
        abort_unless($this->canEdit(), 403, 'Anda hanya memiliki akses lihat.');
        $data = $request->validate([
            'status'      => 'required|in:' . implode(',', array_keys(AuditFinding::STATUSES)),
            'review_note' => 'nullable|string|max:1000',
        ]);
        if ($data['status'] === 'ditindaklanjuti' && trim((string) ($data['review_note'] ?? '')) === '' && trim((string) $finding->review_note) === '') {
            return back()->with('error', 'Isi catatan tindak lanjut.');
        }
        Audit::review($finding, $data['status'], $data['review_note'] ?? null, $request->user());
        return back()->with('success', 'Temuan ditandai: ' . $finding->statusLabel() . '.');
    }

    public function scan()
    {
        abort_unless($this->canEdit(), 403, 'Anda hanya memiliki akses lihat.');
        if (!Audit::enabled()) return back()->with('error', 'Fitur Audit & Anti-Kecurangan sedang nonaktif.');
        $r = Audit::scan();
        if (!$r['ready']) return back()->with('error', 'Tabel temuan belum tersedia. Jalankan migrasi terlebih dahulu.');
        $msg = "Pindai selesai: {$r['new']} temuan baru.";
        if ($r['errors']) $msg .= ' ' . count($r['errors']) . ' aturan gagal (lihat log).';
        return back()->with('success', $msg);
    }

    public function updateSettings(Request $request)
    {
        abort_unless($this->canEdit(), 403, 'Anda hanya memiliki akses lihat.');
        $time = ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'];
        $rules = [
            'audit_wa_numbers'          => 'nullable|string|max:500',
            'audit_wa_digest_time'      => $time,
            'audit_work_start'          => $time,
            'audit_work_end'            => $time,
            'audit_lookback_hours'      => 'required|integer|min:1|max:720',
            'audit_discount_percent'    => 'required|numeric|min:0|max:100',
            'audit_discount_amount'     => 'required|numeric|min:0',
            'audit_cancel_min_amount'   => 'required|numeric|min:0',
            'audit_cash_multiplier'     => 'required|numeric|min:1|max:100',
            'audit_cash_min_amount'     => 'required|numeric|min:0',
            'audit_deposit_tolerance'   => 'required|numeric|min:0',
            'audit_deposit_max_days'    => 'required|integer|min:1|max:60',
            'audit_missing_invoice_day' => 'required|integer|min:1|max:28',
            'audit_duplicate_days'      => 'required|integer|min:1|max:365',
        ];
        foreach (Audit::BOOL_KEYS as $k) $rules[$k] = 'nullable|boolean';
        Audit::saveSettings($request->validate($rules));
        return back()->with('success', 'Pengaturan Audit & Anti-Kecurangan disimpan.');
    }

    private const EXPORT_HEADINGS = ['ID', 'Terdeteksi', 'Kejadian', 'Aturan', 'Tingkat', 'Judul', 'Subjek', 'Pelaku', 'Nominal', 'Periode',
        'Status', 'Ditinjau oleh', 'Ditinjau', 'Catatan', 'Rincian'];

    /** Satu baris ekspor (CSV & Excel memakai kolom yang sama). */
    private static function exportRow(AuditFinding $f): array
    {
        return [
            $f->id,
            $f->created_at?->format('Y-m-d H:i'),
            $f->occurred_at?->format('Y-m-d H:i'),
            $f->ruleLabel(),
            $f->severityLabel(),
            $f->title,
            trim(($f->subjectShort() ? $f->subjectShort() . ' ' : '') . ($f->subject_label ?? ('#' . $f->subject_id))),
            $f->actor_name,
            $f->amount !== null ? (float) $f->amount : '',
            $f->period,
            $f->statusLabel(),
            $f->reviewer_name,
            $f->reviewed_at?->format('Y-m-d H:i'),
            $f->review_note,
            json_encode($f->details ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ];
    }

    /** Ekspor CSV sesuai filter aktif (maks. 20.000 baris). */
    public function export(Request $request)
    {
        abort_unless(Audit::ready(), 404);
        $rows = $this->filtered($request)->latest('id')->limit(20000)->get();
        $name = 'audit-kecurangan-' . now()->format('Ymd-His') . '.csv';

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, self::EXPORT_HEADINGS);
            foreach ($rows as $f) {
                fputcsv($out, self::exportRow($f));
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Ekspor Excel sesuai filter aktif (kolom sama dengan CSV, maks. 20.000 baris, dibaca per kursor). */
    public function exportExcel(Request $request)
    {
        abort_unless(Audit::ready(), 404);
        @set_time_limit(300);
        $rows = [];
        foreach ($this->filtered($request)->latest('id')->limit(20000)->cursor() as $f) {
            $rows[] = self::exportRow($f);
        }
        return Excel::download(new RowsExport('Audit', self::EXPORT_HEADINGS, $rows), 'audit-kecurangan-' . now()->format('Ymd-His') . '.xlsx');
    }
}
