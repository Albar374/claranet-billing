<?php

namespace App\Http\Controllers;

use App\Models\CctvUserGroup;
use App\Models\User;
use App\Services\Cctv\CctvClient;
use App\Services\Cctv\CctvException;
use App\Services\Cctv\CctvSso;
use App\Services\DeveloperRoleContextService;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Akses Kamera CCTV: grup kamera (= nama site di mesin) yang boleh dilihat tiap user billing.
 * Disimpan di cctv_user_groups dan ikut di token SSO (allowedGroups). Kosong = semua grup.
 * Role CCTV (admin/teknisi/guest) diturunkan dari permission billing lewat CctvSso::role().
 */
class CctvAccessController extends Controller
{
    public function index(Request $request)
    {
        $status = CctvController::engineStatus();

        // Grup dari mesin (system token = admin, jadi semua grup terlihat).
        $groups      = collect();
        $groupsError = null;
        if ($status['online'] ?? false) {
            try {
                $raw = app(CctvClient::class)->get('/groups');
                $groups = collect(is_array($raw) ? $raw : [])
                    ->filter(fn ($g) => is_array($g) && trim((string) ($g['name'] ?? '')) !== '')
                    ->map(fn ($g) => ['name' => (string) $g['name'], 'cameraCount' => (int) ($g['cameraCount'] ?? 0)])
                    ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
                    ->values();
            } catch (CctvException $e) {
                $groupsError = $e->getMessage();
            }
        } else {
            $groupsError = $status['message'] ?? 'Server CCTV tidak terhubung.';
        }

        $saved = $this->tableReady()
            ? CctvUserGroup::query()->orderBy('group_id')->get()->groupBy('user_id')
                ->map(fn ($rows) => $rows->pluck('group_id')->map(fn ($g) => (string) $g)->values()->all())
            : collect();

        $q     = trim((string) $request->query('q', ''));
        $users = $this->cctvUsers()
            ->when($q !== '', fn ($c) => $c->filter(fn ($u) => stripos($u->name . ' ' . $u->username . ' ' . $u->email, $q) !== false))
            ->map(function (User $u) use ($saved) {
                $role = CctvSso::role($u);
                return [
                    'id'       => $u->id,
                    'name'     => $u->name,
                    'username' => $u->username,
                    'email'    => $u->email,
                    'roles'    => $u->roles->pluck('name')->values()->all(),
                    'cctvRole' => $role,
                    'groups'   => $saved->get($u->id, []),
                    'canEditCameras' => CctvSso::can($u, 'cctv.cameras.index.edit'),
                ];
            })
            ->values();

        // Grup tersimpan yang tidak (lagi) ada di mesin tetap ditampilkan agar bisa dilepas.
        $known  = $groups->pluck('name')->all();
        $orphan = $saved->flatten()->unique()->reject(fn ($g) => in_array($g, $known, true))->values();

        return view('cctv.access', [
            'cctvStatus'  => $status,
            'users'       => $users,
            'groups'      => $groups,
            'orphanGroups'=> $orphan,
            'groupsError' => $groupsError,
            'tableReady'  => $this->tableReady(),
            'canEdit'     => CctvSso::can($request->user(), 'cctv.access.index.edit'),
            'q'           => $q,
        ]);
    }

    public function update(Request $request, User $user)
    {
        if (!CctvSso::can($request->user(), 'cctv.access.index.edit')) {
            return $this->reply($request, false, 'Anda tidak memiliki akses mengubah Akses Kamera.', 403);
        }
        if (!$this->tableReady()) {
            return $this->reply($request, false, 'Tabel cctv_user_groups belum ada. Jalankan migrasi terlebih dahulu.', 422);
        }

        $data = $request->validate([
            'groups'   => ['nullable', 'array', 'max:500'],
            'groups.*' => ['string', 'max:64'],
        ]);

        $groups = collect($data['groups'] ?? [])
            ->map(fn ($g) => trim((string) $g))
            ->filter(fn ($g) => $g !== '')
            ->unique()
            ->values();

        DB::transaction(function () use ($user, $groups) {
            CctvUserGroup::where('user_id', $user->id)->delete();
            $now = now();
            if ($groups->isNotEmpty()) {
                CctvUserGroup::insert($groups->map(fn ($g) => [
                    'user_id' => $user->id, 'group_id' => $g, 'created_at' => $now, 'updated_at' => $now,
                ])->all());
            }
        });

        $msg = $groups->isEmpty()
            ? "Akses CCTV {$user->name}: semua grup kamera."
            : "Akses CCTV {$user->name}: " . $groups->count() . ' grup kamera.';
        if (CctvSso::role($user) === 'admin') {
            $msg .= ' (Role admin CCTV tetap melihat semua grup.)';
        }

        return $this->reply($request, true, $msg . ' Berlaku saat token CCTV user diperbarui (muat ulang halaman CCTV).', 200, [
            'groups' => $groups->all(),
        ]);
    }

    /** User billing aktif yang punya minimal satu permission CCTV (tanpa akun developer bypass). */
    protected function cctvUsers(): Collection
    {
        $perms = collect(CctvSso::PERMISSIONS)->flatMap(fn ($p) => [$p, $p . '.edit'])->all();
        $ctx   = app(DeveloperRoleContextService::class);

        return User::with('roles')
            ->where('is_active', true)
            ->where(function ($q) use ($perms) {
                $q->whereHas('roles.permissions', fn ($p) => $p->whereIn('name', $perms))
                    ->orWhereHas('permissions', fn ($p) => $p->whereIn('name', $perms))
                    ->orWhereHas('roles', fn ($r) => $r->where('name', 'Administrator'));
            })
            ->orderBy('name')
            ->get()
            ->reject(fn (User $u) => $ctx->canUseDeveloperBypass($u))
            ->filter(fn (User $u) => CctvSso::hasAccess($u))
            ->values();
    }

    protected function tableReady(): bool
    {
        try {
            return Schema::hasTable('cctv_user_groups');
        } catch (\Throwable $e) {
            return false;
        }
    }

    protected function reply(Request $request, bool $ok, string $message, int $status = 200, array $extra = [])
    {
        if ($request->expectsJson()) {
            return response()->json(array_merge(['ok' => $ok, 'message' => $message], $extra), $status);
        }
        return back()->with($ok ? 'success' : 'error', $message);
    }
}
