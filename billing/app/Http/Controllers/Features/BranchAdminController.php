<?php

namespace App\Http\Controllers\Features;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\User;
use App\Support\Features\Branch\BranchAdmin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

/**
 * Admin: Cabang (Multi Cabang) — master cabang + profil (logo, rekening, catatan tagihan),
 * penugasan user ke cabang, pemetaan zona & regional → cabang, pratinjau + jalankan branch:sync,
 * pengaturan fitur. Permission: branches.index (lihat); aksi tulis wajib branches.index.edit
 * (menu.access + dicek ulang di sini) DAN user tidak sedang dibatasi ke cabang tertentu.
 */
class BranchAdminController extends Controller
{
    public const TABS = ['cabang', 'pengguna', 'pemetaan', 'sinkron', 'pengaturan', 'notifikasi'];

    private function authorizeManage(): void
    {
        abort_unless(BranchAdmin::canManage(), 403, 'Anda tidak memiliki akses mengelola Cabang.');
    }

    private function notReady()
    {
        return redirect()->route('dashboard')->with('error', 'Tabel Cabang belum ada. Jalankan php artisan migrate.');
    }

    private function toTab(string $tab)
    {
        return redirect()->route('branches.index', ['tab' => $tab]);
    }

    public function index(Request $request)
    {
        if (!BranchAdmin::ready()) return $this->notReady();

        $tab = in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : 'cabang';
        $canManage = BranchAdmin::canManage();
        $branches = BranchAdmin::branches();
        $branchOptions = $canManage ? BranchAdmin::branchOptions() : $branches->mapWithKeys(fn ($b) => [$b->id => $b->name . ' (' . $b->code . ')'])->all();
        $staff = BranchAdmin::staffOptions();
        $usersByBranch = BranchAdmin::usersByBranch();
        $zones = BranchAdmin::zones();
        $regionals = BranchAdmin::regionals();
        $preview = BranchAdmin::syncPreview();
        $settings = [];
        foreach (array_keys(BranchAdmin::SETTINGS) as $key) $settings[$key] = BranchAdmin::setting($key);

        return view('features.branch.index', compact(
            'tab', 'canManage', 'branches', 'branchOptions', 'staff', 'usersByBranch', 'zones', 'regionals', 'preview', 'settings'
        ));
    }

    private function rules(?Branch $branch = null): array
    {
        return [
            'code'                  => ['required', 'string', 'max:30', 'regex:/^[A-Za-z0-9._-]+$/',
                Rule::unique('branches', 'code')->ignore($branch?->id)],
            'name'                  => 'required|string|max:120',
            'is_active'             => 'nullable|boolean',
            'address'               => 'nullable|string|max:255',
            'phone'                 => 'nullable|string|max:30',
            'whatsapp'              => 'nullable|string|max:30',
            'email'                 => 'nullable|email|max:120',
            'head_user_id'          => 'nullable|integer',
            'bank_accounts'         => 'nullable|array|max:' . BranchAdmin::MAX_BANK_ACCOUNTS,
            'bank_accounts.*.bank'  => 'nullable|string|max:60',
            'bank_accounts.*.number'=> 'nullable|string|max:60',
            'bank_accounts.*.holder'=> 'nullable|string|max:120',
            'invoice_note'          => 'nullable|string|max:1000',
            'logo'                  => 'nullable|image|mimes:png,jpg,jpeg,webp|max:1024',
            'remove_logo'           => 'nullable|boolean',
        ];
    }

    private const MESSAGES = [
        'code.regex'  => 'Kode cabang hanya huruf, angka, titik, strip, atau garis bawah (tanpa spasi).',
        'code.unique' => 'Kode cabang sudah dipakai.',
        'logo.max'    => 'Ukuran logo maksimal 1 MB.',
    ];

    public function store(Request $request)
    {
        $this->authorizeManage();
        if (!BranchAdmin::ready()) return $this->notReady();
        $data = $request->validate($this->rules(), self::MESSAGES);
        $data['is_active'] = $request->boolean('is_active');
        $data['head_user_id'] = $this->validHead($data['head_user_id'] ?? null);

        $branch = BranchAdmin::save($data);
        $this->handleLogo($request, $branch);
        Log::info('[Branch] user=' . auth()->id() . " tambah cabang #{$branch->id} {$branch->code}");
        return $this->toTab('cabang')->with('success', "Cabang {$branch->name} ditambahkan.");
    }

    public function update(Request $request, int $branch)
    {
        $this->authorizeManage();
        if (!BranchAdmin::ready()) return $this->notReady();
        $b = Branch::findOrFail($branch);
        $data = $request->validate($this->rules($b), self::MESSAGES);
        $data['is_active'] = $request->boolean('is_active');
        $data['head_user_id'] = $this->validHead($data['head_user_id'] ?? null);

        BranchAdmin::save($data, $b);
        $this->handleLogo($request, $b);
        Log::info('[Branch] user=' . auth()->id() . " ubah cabang #{$b->id} {$b->code}");
        return $this->toTab('cabang')->with('success', "Cabang {$b->name} disimpan.");
    }

    public function destroy(int $branch)
    {
        $this->authorizeManage();
        if (!BranchAdmin::ready()) return $this->notReady();
        $b = Branch::findOrFail($branch);
        if ($err = BranchAdmin::delete($b)) {
            return $this->toTab('cabang')->with('error', $err);
        }
        Log::info('[Branch] user=' . auth()->id() . " hapus cabang #{$b->id} {$b->code}");
        return $this->toTab('cabang')->with('success', "Cabang {$b->name} dihapus.");
    }

    public function updateUsers(Request $request, int $branch)
    {
        $this->authorizeManage();
        if (!BranchAdmin::ready()) return $this->notReady();
        $b = Branch::findOrFail($branch);
        $data = $request->validate(['user_ids' => 'nullable|array', 'user_ids.*' => 'integer']);
        BranchAdmin::syncBranchUsers($b->id, $data['user_ids'] ?? []);
        Log::info('[Branch] user=' . auth()->id() . " atur pengguna cabang #{$b->id}");
        return $this->toTab('pengguna')->with('success', "Pengguna cabang {$b->name} disimpan.");
    }

    /** Dari partial halaman Edit User: cabang milik satu user. */
    public function updateUserBranches(Request $request, int $user)
    {
        $this->authorizeManage();
        if (!BranchAdmin::ready()) return $this->notReady();
        $u = User::findOrFail($user);
        $data = $request->validate(['branch_ids' => 'nullable|array', 'branch_ids.*' => 'integer']);
        BranchAdmin::syncUserBranches($u->id, $data['branch_ids'] ?? []);
        Log::info('[Branch] user=' . auth()->id() . " atur cabang user #{$u->id}");
        return back()->with('success', "Cabang untuk {$u->name} disimpan.");
    }

    public function updateZones(Request $request)
    {
        return $this->updateMap($request, 'zones', 'zona');
    }

    public function updateRegionals(Request $request)
    {
        return $this->updateMap($request, 'regionals', 'regional');
    }

    /**
     * mode=rows : map[id] = branch_id|'' per baris.
     * mode=bulk : ids[] dicentang → bulk_branch_id (kosong = lepas dari cabang).
     */
    private function updateMap(Request $request, string $table, string $label)
    {
        $this->authorizeManage();
        if (!BranchAdmin::ready()) return $this->notReady();
        $data = $request->validate([
            'mode'           => 'nullable|in:rows,bulk',
            'map'            => 'nullable|array',
            'map.*'          => 'nullable|integer',
            'ids'            => 'nullable|array',
            'ids.*'          => 'integer',
            'bulk_branch_id' => 'nullable|integer',
        ]);

        if (($data['mode'] ?? 'rows') === 'bulk') {
            $ids = $data['ids'] ?? [];
            if (!$ids) return $this->toTab('pemetaan')->with('error', "Centang minimal satu {$label}.");
            $target = $data['bulk_branch_id'] ?? null;
            $map = array_fill_keys(array_map('intval', $ids), $target === null ? '' : (int) $target);
        } else {
            $map = $data['map'] ?? [];
        }

        $n = BranchAdmin::applyMap($table, $map);
        Log::info('[Branch] user=' . auth()->id() . " petakan {$n} {$label}");
        return $this->toTab('pemetaan')->with('success', $n > 0
            ? "{$n} {$label} dipetakan ulang. Jalankan Sinkronkan agar pelanggan lama ikut cabang barunya."
            : "Tidak ada perubahan pemetaan {$label}.");
    }

    public function sync(Request $request)
    {
        $this->authorizeManage();
        if (!BranchAdmin::ready()) return $this->notReady();
        $force = $request->boolean('force');
        [$code, $output] = BranchAdmin::runSync($force);
        Log::info('[Branch] user=' . auth()->id() . ' branch:sync' . ($force ? ' --force' : '') . " exit={$code}");

        return $this->toTab('sinkron')
            ->with($code === 0 ? 'success' : 'error', $code === 0 ? 'Sinkronisasi cabang pelanggan selesai.' : 'Sinkronisasi cabang gagal.')
            ->with('branch_sync_output', mb_substr($output, 0, 4000));
    }

    public function updateSettings(Request $request)
    {
        $this->authorizeManage();
        BranchAdmin::saveSettings([
            'branch_enabled'             => $request->boolean('branch_enabled'),
            'branch_unassigned_sees_all' => $request->boolean('branch_unassigned_sees_all'),
            'branch_invoice_profile'     => $request->boolean('branch_invoice_profile'),
        ]);
        if (!$request->boolean('branch_enabled')) $request->session()->forget('branch_active_id');
        return $this->toTab('pengaturan')->with('success', 'Pengaturan Multi Cabang disimpan.');
    }

    private function validHead(mixed $id): ?int
    {
        $id = (int) $id;
        return $id > 0 && User::query()->whereKey($id)->exists() ? $id : null;
    }

    private function handleLogo(Request $request, Branch $branch): void
    {
        if ($request->hasFile('logo')) {
            $old = $branch->logo_path;
            $branch->logo_path = $request->file('logo')->store('branches', 'public');
            $branch->save();
            if ($old && $old !== $branch->logo_path) BranchAdmin::deleteLogo($old);
        } elseif ($request->boolean('remove_logo') && $branch->logo_path) {
            BranchAdmin::deleteLogo($branch->logo_path);
            $branch->logo_path = null;
            $branch->save();
        }
    }
}
