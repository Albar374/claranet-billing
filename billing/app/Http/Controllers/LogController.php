<?php
namespace App\Http\Controllers;

use App\Models\SystemLog;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Halaman audit log — hanya Developer (sudah dijaga middleware route).
 *
 * Menyediakan list paginated dengan filter:
 *  - search (deskripsi/url)
 *  - type (model_changed/login/logout/error/...)
 *  - level (info/warn/error)
 *  - user (siapa actor)
 *  - subject_type (model apa)
 *  - tanggal range
 */
class LogController extends Controller
{
    public function index(Request $request)
    {
        $perPage = in_array((int) $request->per_page, [25, 50, 100, 200]) ? (int) $request->per_page : 50;

        $q = SystemLog::query()->orderByDesc('created_at')->orderByDesc('id');

        if ($s = trim((string) $request->input('q', ''))) {
            $q->where(function ($w) use ($s) {
                $w->where('description', 'like', "%{$s}%")
                  ->orWhere('url',        'like', "%{$s}%")
                  ->orWhere('user_name',  'like', "%{$s}%")
                  ->orWhere('action',     'like', "%{$s}%");
            });
        }

        if ($type    = $request->input('type'))         $q->where('type', $type);
        if ($level   = $request->input('level'))        $q->where('level', $level);
        if ($userId  = $request->input('user_id'))      $q->where('user_id', $userId);
        if ($subject = $request->input('subject_type')) $q->where('subject_type', $subject);

        if ($from = $request->input('from')) $q->whereDate('created_at', '>=', $from);
        if ($to   = $request->input('to'))   $q->whereDate('created_at', '<=', $to);

        $logs = $q->paginate($perPage)->withQueryString();

        // Dropdown filter
        $types = SystemLog::query()->select('type')->distinct()->orderBy('type')->pluck('type');
        $subjects = SystemLog::query()
            ->whereNotNull('subject_type')
            ->select('subject_type')
            ->distinct()
            ->orderBy('subject_type')
            ->pluck('subject_type');
        $users = User::orderBy('name')->get(['id', 'name']);

        $stats = [
            'total'     => SystemLog::count(),
            'today'     => SystemLog::whereDate('created_at', today())->count(),
            'error'     => SystemLog::where('level', 'error')->count(),
            'login'     => SystemLog::where('type', 'login')->count(),
        ];

        return view('logs.index', compact('logs', 'types', 'subjects', 'users', 'stats'));
    }

    public function show(SystemLog $log)
    {
        return view('logs.show', compact('log'));
    }

    /**
     * Hapus log yang lebih lama dari N hari. Dipakai untuk maintenance.
     * Hanya Developer (lewat route middleware).
     */
    public function purge(Request $request)
    {
        $days = (int) $request->input('days', 90);
        if ($days < 7) $days = 7; // safety: minimal 7 hari
        $deleted = SystemLog::where('created_at', '<', now()->subDays($days))->delete();
        return back()->with('success', "Berhasil menghapus {$deleted} log lebih lama dari {$days} hari.");
    }
}
