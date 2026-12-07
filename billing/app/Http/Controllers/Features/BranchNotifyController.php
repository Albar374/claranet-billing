<?php

namespace App\Http\Controllers\Features;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\BranchNotifyTarget;
use App\Models\Setting;
use App\Services\DeveloperRoleContextService;
use App\Support\Features\Branch\BranchNotify;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * MULTI CABANG — Operasional per Cabang (section di halaman /cabang, partial
 * features/branch/notify/_section): tujuan notifikasi WA per cabang + pengaturan teknisi/notifikasi.
 * Permission: menu.access memetakan branches.notify.* → branches.index; aksi tulis wajib
 * branches.index.edit (dicek ulang di sini karena route test/toggle/settings bukan verb resource baku).
 */
class BranchNotifyController extends Controller
{
    /** Sama dengan halaman /cabang: izin branches.index.edit DAN tidak dibatasi cabang. */
    public static function canManage(): bool
    {
        $u = auth()->user();
        if (!$u) return false;
        if (class_exists(\App\Support\Features\Branch\BranchAdmin::class)) {
            return \App\Support\Features\Branch\BranchAdmin::canManage($u);
        }
        $ctx = app(DeveloperRoleContextService::class);
        return $ctx->canUseDeveloperBypass($u) || $u->hasRole('Administrator') || $ctx->canAccessPermission($u, 'branches.index.edit');
    }

    private function authorizeManage(): void
    {
        abort_unless(self::canManage(), 403, 'Anda tidak memiliki akses mengelola cabang.');
    }

    private function backToSection()
    {
        return \Illuminate\Support\Facades\Route::has('branches.index')
            ? redirect()->route('branches.index', ['tab' => 'notifikasi'])
            : back();
    }

    public function updateSettings(Request $request)
    {
        $this->authorizeManage();
        $data = $request->validate(['branch_notify_overdue_hours' => 'nullable|integer|min:1|max:720']);
        Setting::set('branch_notify_enabled', $request->boolean('branch_notify_enabled') ? '1' : '0', 'Notifikasi WA per cabang', 'boolean', 'branch');
        Setting::set('branch_strict_technicians', $request->boolean('branch_strict_technicians') ? '1' : '0', 'Hanya teknisi cabang pelanggan', 'boolean', 'branch');
        Setting::set('branch_notify_overdue_hours', (string) ($data['branch_notify_overdue_hours'] ?? 24), 'Ambang tiket overdue cabang (jam)', 'number', 'branch');
        return $this->backToSection()->with('success', 'Pengaturan operasional cabang disimpan.');
    }

    public function store(Request $request)
    {
        $this->authorizeManage();
        if (!BranchNotify::ready()) return $this->backToSection()->with('error', 'Tabel notifikasi cabang belum ada. Jalankan php artisan migrate.');
        $data = $this->validated($request);
        BranchNotifyTarget::create($data + ['is_active' => true]);
        return $this->backToSection()->with('success', 'Tujuan notifikasi cabang ditambahkan.');
    }

    public function update(Request $request, int $target)
    {
        $this->authorizeManage();
        $t = BranchNotifyTarget::findOrFail($target);
        $data = $this->validated($request);
        $t->fill($data + ['is_active' => $request->boolean('is_active')])->save();
        return $this->backToSection()->with('success', 'Tujuan notifikasi cabang diperbarui.');
    }

    public function toggle(int $target)
    {
        $this->authorizeManage();
        $t = BranchNotifyTarget::findOrFail($target);
        $t->forceFill(['is_active' => !$t->is_active])->save();
        return $this->backToSection()->with('success', $t->is_active ? 'Tujuan diaktifkan.' : 'Tujuan dinonaktifkan.');
    }

    public function destroy(int $target)
    {
        $this->authorizeManage();
        BranchNotifyTarget::whereKey($target)->delete();
        return $this->backToSection()->with('success', 'Tujuan notifikasi cabang dihapus.');
    }

    public function test(int $target)
    {
        $this->authorizeManage();
        $t = BranchNotifyTarget::findOrFail($target);
        $res = BranchNotify::sendTest($t);
        return $this->backToSection()->with($res['ok'] ? 'success' : 'error',
            $res['ok'] ? 'Pesan uji terkirim.' : 'Gagal mengirim pesan uji: ' . $res['error']);
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'branch_id'   => ['required', 'integer', Rule::exists((new Branch)->getTable(), 'id')],
            'event'       => ['required', Rule::in(array_keys(BranchNotify::EVENTS))],
            'target_type' => ['required', Rule::in(array_keys(BranchNotify::TYPES))],
            'value'       => ['required', 'string', 'max:120'],
            'label'       => ['nullable', 'string', 'max:120'],
        ]);
        $data['value'] = trim($data['value']);
        if ($data['target_type'] === 'group') {
            if (!preg_match('/^[0-9]+(-[0-9]+)?@g\.us$/', $data['value'])) {
                throw \Illuminate\Validation\ValidationException::withMessages(['value' => 'ID grup WhatsApp tidak valid (format: 120363xxxx@g.us).']);
            }
        } else {
            $data['value'] = BranchNotify::normalizeNumber($data['value']);
            if (strlen($data['value']) < 9 || strlen($data['value']) > 16) {
                throw \Illuminate\Validation\ValidationException::withMessages(['value' => 'Nomor WhatsApp tidak valid.']);
            }
        }
        return $data;
    }
}
