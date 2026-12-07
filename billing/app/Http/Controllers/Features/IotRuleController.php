<?php

namespace App\Http\Controllers\Features;

use App\Http\Controllers\Controller;
use App\Models\IotAlert;
use App\Models\IotRule;
use App\Models\Setting;
use App\Models\User;
use App\Support\Features\Iot\Rules\IotRules;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * MODUL PERANGKAT IoT — halaman "Aturan Peringatan" (/iot/aturan). Permission iot.index (lihat) /
 * iot.index.edit (kelola; create/store/edit/update/destroy dijaga menu.access, toggle & pengaturan dicek di sini).
 * Data per perusahaan (koneksi aktif).
 */
class IotRuleController extends Controller
{
    private function canEdit(): bool
    {
        return (bool) auth()->user()?->canEditMenu(IotRules::PERMISSION);
    }

    private function guardEdit(): void
    {
        abort_unless($this->canEdit(), 403, 'Anda hanya memiliki akses lihat.');
    }

    public function index()
    {
        $ready = IotRules::ready();
        $rules = $ready ? IotRule::orderByDesc('is_active')->orderBy('name')->get() : collect();
        $openCounts = $ready
            ? IotAlert::whereIn('status', ['open', 'acknowledged'])->groupBy('rule_id')->selectRaw('rule_id, COUNT(*) as n')->pluck('n', 'rule_id')
            : collect();
        return view('features.iot-rules.rules', [
            'enabled'    => IotRules::enabled(),
            'iotEnabled' => (string) Setting::get('iot_enabled', '0') === '1',
            'rulesOn'    => (string) Setting::get('iot_rules_enabled', '1') === '1',
            'ready'      => $ready,
            'rules'      => $rules,
            'openCounts' => $openCounts,
            'canEdit'    => $this->canEdit(),
        ]);
    }

    public function create()
    {
        abort_unless(IotRules::ready(), 404);
        $rule = new IotRule(['operator' => '>', 'severity' => 'warning', 'cooldown_minutes' => 30, 'auto_resolve' => true,
            'is_active' => true, 'duration_minutes' => 0, 'actions' => ['branch_targets' => true]]);
        return view('features.iot-rules.rule-form', ['rule' => $rule] + $this->formData());
    }

    public function store(Request $request)
    {
        abort_unless(IotRules::ready(), 404);
        $rule = IotRule::create($this->validated($request));
        return redirect()->route('iot.rules.index')->with('success', "Aturan \"{$rule->name}\" disimpan.");
    }

    public function edit(int $rule)
    {
        $rule = IotRule::findOrFail($rule);
        return view('features.iot-rules.rule-form', ['rule' => $rule] + $this->formData());
    }

    public function update(Request $request, int $rule)
    {
        $rule = IotRule::findOrFail($rule);
        $rule->update($this->validated($request));
        // Lingkup/kondisi berubah → hitung ulang durasi dari awal.
        DB::table('iot_rule_states')->where('rule_id', $rule->id)->delete();
        return redirect()->route('iot.rules.index')->with('success', "Aturan \"{$rule->name}\" diperbarui.");
    }

    public function toggle(int $rule)
    {
        $this->guardEdit();
        $rule = IotRule::findOrFail($rule);
        $rule->update(['is_active' => !$rule->is_active]);
        if (!$rule->is_active) DB::table('iot_rule_states')->where('rule_id', $rule->id)->delete();
        return back()->with('success', "Aturan \"{$rule->name}\" " . ($rule->is_active ? 'diaktifkan' : 'dinonaktifkan') . '.');
    }

    public function destroy(int $rule)
    {
        $rule = IotRule::findOrFail($rule);
        // Peringatan terbuka aturan ini ditutup (tanpa pesan pulih) agar tidak menggantung.
        IotAlert::where('rule_id', $rule->id)->whereIn('status', ['open', 'acknowledged'])
            ->update(['status' => 'resolved', 'resolved_at' => now(), 'updated_at' => now()]);
        DB::table('iot_rule_states')->where('rule_id', $rule->id)->delete();
        $name = $rule->name;
        $rule->delete();
        return redirect()->route('iot.rules.index')->with('success', "Aturan \"{$name}\" dihapus.");
    }

    public function updateSettings(Request $request)
    {
        $this->guardEdit();
        Setting::set('iot_rules_enabled', $request->boolean('iot_rules_enabled') ? '1' : '0');
        return back()->with('success', 'Pengaturan aturan IoT disimpan.');
    }

    // ── Helper ──────────────────────────────────────────────────────────────

    private function formData(): array
    {
        $devices = collect();
        try {
            $devices = DB::table('iot_devices')->orderBy('name')->limit(2000)->get(['id', 'name', 'type']);
        } catch (\Throwable) {
        }
        // POP/ODC/ODP bersama (mysql); kantor = cabang perusahaan aktif (sama dengan halaman perangkat IoT).
        $loc = fn (string $table, ?string $conn = 'mysql') => (function () use ($table, $conn) {
            try { return DB::connection($conn)->table($table)->orderBy('name')->limit(3000)->pluck('name', 'id'); } catch (\Throwable) { return collect(); }
        })();
        $roles = collect();
        try { $roles = \Spatie\Permission\Models\Role::on('mysql')->orderBy('name')->pluck('name'); } catch (\Throwable) {}
        $users = collect();
        try { $users = User::on('mysql')->where('is_active', true)->orderBy('name')->limit(1000)->get(['id', 'name']); } catch (\Throwable) {}

        return [
            'devices'   => $devices,
            'locations' => ['pop' => $loc('pops'), 'odc' => $loc('odcs'), 'odp' => $loc('odps'), 'office' => $loc('branches', null)],
            'roles'     => $roles,
            'users'     => $users,
        ];
    }

    private function validated(Request $request): array
    {
        $v = $request->validate([
            'name'             => 'required|string|max:150',
            'device_id'        => 'nullable|integer|min:1',
            'device_type'      => ['nullable', Rule::in(array_keys(IotRules::DEVICE_TYPES))],
            'location_type'    => ['nullable', Rule::in(array_keys(IotRules::LOCATION_TYPES))],
            'location_id'      => 'nullable|integer|min:1',
            'operator'         => ['required', Rule::in(array_keys(IotRules::OPERATORS))],
            'metric'           => ['nullable', 'required_unless:operator,offline', Rule::in(array_keys(IotRules::METRICS))],
            'threshold'        => 'nullable|required_unless:operator,offline|numeric',
            'duration_minutes' => 'required|integer|min:0|max:10080',
            'schedule_enabled' => 'nullable|boolean',
            'schedule_mode'    => 'nullable|in:inside,outside',
            'schedule_days'    => 'nullable|array',
            'schedule_days.*'  => 'integer|between:1,7',
            'schedule_from'    => 'nullable|required_if:schedule_enabled,1|date_format:H:i',
            'schedule_to'      => 'nullable|required_if:schedule_enabled,1|date_format:H:i',
            'severity'         => ['required', Rule::in(array_keys(IotRules::SEVERITIES))],
            'wa_numbers'       => 'nullable|string|max:2000',
            'wa_groups'        => 'nullable|string|max:2000',
            'branch_targets'   => 'nullable|boolean',
            'staff_roles'      => 'nullable|array',
            'staff_roles.*'    => 'string|max:100',
            'staff_users'      => 'nullable|array',
            'staff_users.*'    => 'integer',
            'create_ticket'    => 'nullable|boolean',
            'create_incident'  => 'nullable|boolean',
            'cooldown_minutes' => 'required|integer|min:0|max:10080',
            'auto_resolve'     => 'nullable|boolean',
            'is_active'        => 'nullable|boolean',
        ], [
            'metric.required_unless'    => 'Pilih metrik (kecuali operator "Perangkat offline").',
            'threshold.required_unless' => 'Isi ambang (kecuali operator "Perangkat offline").',
        ]);

        if ($v['device_id'] ?? null) {
            abort_unless(DB::table('iot_devices')->where('id', $v['device_id'])->exists(), 422, 'Perangkat tidak ditemukan.');
        }

        $split = fn (?string $s) => array_values(array_unique(array_filter(array_map('trim', preg_split('/[\s,;]+/', (string) $s)))));
        $numbers = array_values(array_unique(array_filter(array_map(fn ($n) => IotRules::normalizeNumber($n), $split($v['wa_numbers'] ?? '')),
            fn ($n) => strlen($n) >= 9)));
        $groups = $split($v['wa_groups'] ?? '');
        foreach ($groups as $g) {
            if (!str_ends_with($g, '@g.us')) {
                throw \Illuminate\Validation\ValidationException::withMessages(['wa_groups' => "ID grup WA tidak valid: {$g} (harus berakhiran @g.us)."]);
            }
        }

        $offline = $v['operator'] === 'offline';
        $locType = $v['location_type'] ?? null;
        $schedule = null;
        if (!empty($v['schedule_enabled'])) {
            $schedule = [
                'mode' => $v['schedule_mode'] ?? 'inside',
                'days' => array_values(array_unique(array_map('intval', $v['schedule_days'] ?? [1, 2, 3, 4, 5, 6, 7]))),
                'from' => $v['schedule_from'],
                'to'   => $v['schedule_to'],
            ];
        }

        return [
            'name'             => $v['name'],
            'device_id'        => $v['device_id'] ?? null,
            'device_type'      => $v['device_type'] ?? null,
            'location_type'    => $locType,
            'location_id'      => $locType ? ($v['location_id'] ?? null) : null,
            'metric'           => $offline ? null : $v['metric'],
            'operator'         => $v['operator'],
            'threshold'        => $offline ? null : (float) $v['threshold'],
            'duration_minutes' => (int) $v['duration_minutes'],
            'schedule'         => $schedule,
            'severity'         => $v['severity'],
            'actions'          => [
                'wa_numbers'      => $numbers,
                'wa_groups'       => $groups,
                'branch_targets'  => !empty($v['branch_targets']),
                'staff_roles'     => array_values($v['staff_roles'] ?? []),
                'staff_users'     => array_values(array_map('intval', $v['staff_users'] ?? [])),
                'create_ticket'   => !empty($v['create_ticket']),
                'create_incident' => !empty($v['create_incident']) && in_array($locType, ['pop', 'odc'], true),
            ],
            'cooldown_minutes' => (int) $v['cooldown_minutes'],
            'auto_resolve'     => !empty($v['auto_resolve']),
            'is_active'        => !empty($v['is_active']),
        ];
    }
}
