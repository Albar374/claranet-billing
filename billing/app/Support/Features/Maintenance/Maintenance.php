<?php

namespace App\Support\Features\Maintenance;

use App\Models\NetworkRouter;
use App\Models\Odc;
use App\Models\Odp;
use App\Models\OltDevice;
use App\Models\Pop;
use App\Models\StaffNotification;
use App\Models\Ticket;
use App\Models\User;
use App\Services\CompanyContext;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * PERAWATAN BERKALA ASET — rencana perawatan rutin per aset (POP/ODC/ODP/Router/OLT/lainnya), tugas per jatuh tempo,
 * checklist (OK/tidak OK, nilai angka, foto), riwayat per aset dan kepatuhan per bulan.
 *
 * Alur: maintenance:generate (harian, semua perusahaan) membuat tugas N hari sebelum jatuh tempo
 * (setting maintenance_lead_days), menandai tugas lewat jatuh tempo menjadi "overdue" dan memberi notifikasi
 * (StaffNotification) ke teknisi penanggung jawab + admin (sekali per tugas). Teknisi mengisi checklist lalu
 * menyelesaikan tugas → next_due_at rencana maju satu interval (mengikuti irama jatuh tempo; interval yang
 * sudah terlewat dilompati). Item "tidak OK" boleh langsung dibuatkan tiket gangguan (tanpa pelanggan).
 *
 * Saklar: setting maintenance_enabled (default '0'). Saat mati: generate berhenti, menu teknisi & modul aplikasi
 * disembunyikan, aksi isi/selesai ditolak. Halaman admin tetap bisa dibuka untuk menyiapkan rencana.
 * Tabel per perusahaan (koneksi default request = konteks perusahaan aktif).
 */
class Maintenance
{
    public const ASSET_TYPES = [
        'pop'    => 'POP',
        'odc'    => 'ODC',
        'odp'    => 'ODP',
        'router' => 'Router',
        'olt'    => 'OLT',
        'other'  => 'Lainnya',
    ];

    /** Tipe aset yang menunjuk tabel existing (asset_id wajib). */
    public const ASSET_MODELS = [
        'pop'    => Pop::class,
        'odc'    => Odc::class,
        'odp'    => Odp::class,
        'router' => NetworkRouter::class,
        'olt'    => OltDevice::class,
    ];

    public const UNITS = ['day' => 'Hari', 'week' => 'Minggu', 'month' => 'Bulan'];

    public const STATUSES = [
        'pending'   => 'Terjadwal',
        'overdue'   => 'Terlambat',
        'done'      => 'Selesai',
        'cancelled' => 'Dibatalkan',
    ];

    public const STATUS_TONE = [
        'pending'   => 'info',
        'overdue'   => 'danger',
        'done'      => 'success',
        'cancelled' => 'neutral',
    ];

    /** Status tugas yang masih harus dikerjakan. */
    public const OPEN = ['pending', 'overdue'];

    public const RESULTS = ['ok' => 'OK', 'not_ok' => 'Tidak OK'];

    public const STAFF_NOTIF_TYPE = 'maintenance';
    public const PERMISSION = 'maintenance.index';
    public const PERMISSION_EDIT = 'maintenance.index.edit';
    public const MAX_ITEMS = 50;
    public const PHOTO_FOLDER = 'maintenance/photos';

    /** @var array<string, bool> */
    private static array $ready = [];

    // ── Saklar & pengaturan ──────────────────────────────────────────────────
    public static function enabled(): bool
    {
        try {
            return (string) setting('maintenance_enabled', '0') === '1' && self::ready();
        } catch (\Throwable) {
            return false;
        }
    }

    public static function ready(?string $conn = null): bool
    {
        $conn ??= DB::getDefaultConnection();
        if (!empty(self::$ready[$conn])) return true;
        try {
            $s = Schema::connection($conn);
            $ok = $s->hasTable('maintenance_plans') && $s->hasTable('maintenance_tasks') && $s->hasTable('maintenance_task_items');
        } catch (\Throwable) {
            return false;
        }
        if ($ok) self::$ready[$conn] = true;
        return $ok;
    }

    /** Tugas dibuat N hari sebelum jatuh tempo (0–60, default 3). */
    public static function leadDays(): int
    {
        return max(0, min(60, (int) setting('maintenance_lead_days', '3')));
    }

    public static function notifyAdminOnOverdue(): bool
    {
        return (string) setting('maintenance_notify_admin', '1') === '1';
    }

    /** Item "tidak OK" boleh dibuatkan tiket gangguan. */
    public static function ticketEnabled(): bool
    {
        return (string) setting('maintenance_ticket_enabled', '1') === '1';
    }

    // ── Aset & interval ──────────────────────────────────────────────────────
    /** Opsi aset per tipe untuk form: [type => [id => nama]]. */
    public static function assetOptions(): array
    {
        $out = [];
        foreach (self::ASSET_MODELS as $type => $class) {
            try {
                $out[$type] = $class::query()->orderBy('name')->limit(3000)->pluck('name', 'id')->all();
            } catch (\Throwable) {
                $out[$type] = [];
            }
        }
        return $out;
    }

    /** Nama aset existing (null bila tidak ditemukan). */
    public static function assetName(string $type, ?int $id): ?string
    {
        $class = self::ASSET_MODELS[$type] ?? null;
        if (!$class || !$id) return null;
        try {
            return $class::query()->whereKey($id)->value('name');
        } catch (\Throwable) {
            return null;
        }
    }

    public static function nextDue(Carbon $from, int $value, string $unit): Carbon
    {
        $value = max(1, $value);
        $d = $from->copy()->startOfDay();
        return match ($unit) {
            'day'   => $d->addDays($value),
            'week'  => $d->addWeeks($value),
            default => $d->addMonthsNoOverflow($value),
        };
    }

    /**
     * Jatuh tempo berikutnya setelah tugas ber-due $due ditutup pada $closed: maju satu interval dari $due;
     * bila hasilnya masih <= tanggal tutup (tugas sangat terlambat), terus maju sampai melewati tanggal tutup.
     */
    public static function advance(MaintenancePlan $plan, Carbon $due, Carbon $closed): Carbon
    {
        $next = self::nextDue($due, (int) $plan->interval_value, (string) $plan->interval_unit);
        $closed = $closed->copy()->startOfDay();
        $guard = 0;
        while ($next->lte($closed) && $guard++ < 1000) {
            $next = self::nextDue($next, (int) $plan->interval_value, (string) $plan->interval_unit);
        }
        return $next;
    }

    /**
     * Rapikan template checklist dari form/JSON: [{label, require_photo, require_value, unit}] — label kosong dibuang,
     * maks MAX_ITEMS butir.
     * @return array<int, array{label:string, require_photo:bool, require_value:bool, unit:?string}>
     */
    public static function normalizeChecklist(array $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            if (is_string($row)) $row = ['label' => $row];
            if (!is_array($row)) continue;
            $label = trim(mb_substr((string) ($row['label'] ?? ''), 0, 200));
            if ($label === '') continue;
            $unit = trim(mb_substr((string) ($row['unit'] ?? ''), 0, 20));
            $out[] = [
                'label'         => $label,
                'require_photo' => filter_var($row['require_photo'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'require_value' => filter_var($row['require_value'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'unit'          => $unit !== '' ? $unit : null,
            ];
            if (count($out) >= self::MAX_ITEMS) break;
        }
        return $out;
    }

    // ── Rencana ──────────────────────────────────────────────────────────────
    /**
     * Simpan rencana (baru / ubah). $data sudah divalidasi controller:
     * name, asset_type, asset_id?, asset_label?, interval_value, interval_unit, checklist[], assigned_user_id?,
     * assigned_role?, next_due_at, is_active, notes?.
     */
    public static function savePlan(array $data, ?MaintenancePlan $plan = null, ?User $by = null): MaintenancePlan
    {
        $type = (string) ($data['asset_type'] ?? '');
        if (!array_key_exists($type, self::ASSET_TYPES)) throw new MaintenanceException('Tipe aset tidak dikenal.');

        $assetId = null;
        $label = trim((string) ($data['asset_label'] ?? ''));
        if (isset(self::ASSET_MODELS[$type])) {
            $assetId = (int) ($data['asset_id'] ?? 0) ?: null;
            $name = self::assetName($type, $assetId);
            if ($name === null) throw new MaintenanceException('Pilih ' . self::ASSET_TYPES[$type] . ' yang akan dirawat.');
            $label = $name;
        } elseif ($label === '') {
            throw new MaintenanceException('Nama aset wajib diisi untuk tipe Lainnya (mis. Genset POP Utama, Tower A).');
        }

        $checklist = self::normalizeChecklist((array) ($data['checklist'] ?? []));
        if (!$checklist) throw new MaintenanceException('Checklist minimal berisi satu butir pemeriksaan.');

        $unit = (string) ($data['interval_unit'] ?? 'month');
        if (!array_key_exists($unit, self::UNITS)) $unit = 'month';
        $userId = (int) ($data['assigned_user_id'] ?? 0) ?: null;
        $role = trim((string) ($data['assigned_role'] ?? '')) ?: null;
        if ($userId) $role = null; // penanggung jawab perorangan mengalahkan tim

        $attrs = [
            'name'             => trim(mb_substr((string) $data['name'], 0, 150)),
            'asset_type'       => $type,
            'asset_id'         => $assetId,
            'asset_label'      => mb_substr($label, 0, 150),
            'interval_value'   => max(1, min(3650, (int) ($data['interval_value'] ?? 1))),
            'interval_unit'    => $unit,
            'checklist'        => $checklist,
            'assigned_user_id' => $userId,
            'assigned_role'    => $role,
            'next_due_at'      => Carbon::parse((string) $data['next_due_at'])->toDateString(),
            'is_active'        => (bool) ($data['is_active'] ?? true),
            'notes'            => isset($data['notes']) ? mb_substr((string) $data['notes'], 0, 2000) : null,
        ];

        if ($plan) {
            $plan->fill($attrs)->save();
            // Tugas terbuka ikut penanggung jawab baru (checklist tugas tetap salinan saat dibuat).
            MaintenanceTask::where('plan_id', $plan->id)->whereIn('status', self::OPEN)
                ->update(['assigned_user_id' => $userId, 'assigned_role' => $role, 'title' => $attrs['name'],
                    'asset_label' => $attrs['asset_label'], 'updated_at' => now()]);
            return $plan;
        }

        return MaintenancePlan::create($attrs + ['created_by' => $by?->id]);
    }

    /** Hapus rencana: tanpa riwayat selesai → dihapus beserta tugasnya; ada riwayat → dinonaktifkan. */
    public static function deletePlan(MaintenancePlan $plan): string
    {
        $hasHistory = MaintenanceTask::where('plan_id', $plan->id)->where('status', 'done')->exists();
        if ($hasHistory) {
            DB::transaction(function () use ($plan) {
                $plan->update(['is_active' => false]);
                MaintenanceTask::where('plan_id', $plan->id)->whereIn('status', self::OPEN)
                    ->update(['status' => 'cancelled', 'notes' => 'Rencana dinonaktifkan', 'updated_at' => now()]);
            });
            return 'deactivated';
        }
        $photos = DB::transaction(function () use ($plan) {
            $taskIds = MaintenanceTask::where('plan_id', $plan->id)->pluck('id');
            $photos = MaintenanceTaskItem::whereIn('task_id', $taskIds)->whereNotNull('photo')->pluck('photo')->all();
            MaintenanceTaskItem::whereIn('task_id', $taskIds)->delete();
            MaintenanceTask::whereIn('id', $taskIds)->delete();
            $plan->delete();
            return $photos;
        });
        self::deletePhotos($photos);
        return 'deleted';
    }

    // ── Pembuatan tugas ──────────────────────────────────────────────────────
    /**
     * Buat tugas untuk jatuh tempo rencana berikutnya. null bila: rencana nonaktif, masih ada tugas terbuka,
     * belum masuk jendela H-leadDays (kecuali $force), atau tugas untuk due tsb sudah pernah dibuat.
     */
    public static function generateForPlan(MaintenancePlan $plan, ?Carbon $today = null, bool $force = false, ?User $by = null): ?MaintenanceTask
    {
        $today = ($today ?? now())->copy()->startOfDay();
        try {
            return DB::transaction(function () use ($plan, $today, $force, $by) {
                $p = MaintenancePlan::whereKey($plan->id)->lockForUpdate()->first();
                if (!$p || !$p->is_active || !$p->next_due_at) return null;
                if (!$force && $p->next_due_at->gt($today->copy()->addDays(self::leadDays()))) return null;
                if (MaintenanceTask::where('plan_id', $p->id)->whereIn('status', self::OPEN)->exists()) return null;
                $due = $p->next_due_at->toDateString();
                if (MaintenanceTask::where('plan_id', $p->id)->whereDate('due_date', $due)->exists()) return null;

                $task = MaintenanceTask::create([
                    'plan_id'          => $p->id,
                    'title'            => $p->name,
                    'asset_type'       => $p->asset_type,
                    'asset_id'         => $p->asset_id,
                    'asset_label'      => $p->asset_label,
                    'due_date'         => $due,
                    'status'           => 'pending',
                    'assigned_user_id' => $p->assigned_user_id,
                    'assigned_role'    => $p->assigned_role,
                    'created_by'       => $by?->id,
                ]);
                foreach ($p->checklistItems() as $i => $row) {
                    MaintenanceTaskItem::create([
                        'task_id'       => $task->id,
                        'position'      => $i + 1,
                        'label'         => $row['label'],
                        'require_photo' => $row['require_photo'],
                        'require_value' => $row['require_value'],
                        'value_unit'    => $row['unit'],
                    ]);
                }
                return $task;
            });
        } catch (QueryException $e) {
            // Unik (plan_id, due_date) — dibuat proses lain bersamaan.
            Log::info('[Maintenance] generate plan=' . $plan->id . ' dilewati: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Jalankan untuk semua perusahaan: buat tugas jatuh tempo + tandai terlambat + notifikasi.
     * @return array{created:int, overdue:int, notified:int, failed:int}
     */
    public static function generate(?callable $log = null, ?Carbon $today = null): array
    {
        $stats = ['created' => 0, 'overdue' => 0, 'notified' => 0, 'failed' => 0];
        if ((string) setting('maintenance_enabled', '0') !== '1') return $stats;
        $today = ($today ?? now())->copy()->startOfDay();

        foreach (self::connections() as $conn) {
            self::onConnection($conn, function () use ($conn, $today, $log, &$stats) {
                $limit = $today->copy()->addDays(self::leadDays())->toDateString();
                $plans = MaintenancePlan::where('is_active', true)->whereNotNull('next_due_at')
                    ->whereDate('next_due_at', '<=', $limit)->orderBy('next_due_at')->limit(2000)->get();
                foreach ($plans as $plan) {
                    try {
                        $task = self::generateForPlan($plan, $today);
                        if (!$task) continue;
                        $stats['created']++;
                        $log && $log("[{$conn}] tugas #{$task->id} {$task->title} — jatuh tempo {$task->due_date->format('d/m/Y')}");
                        $stats['notified'] += self::notifyNewTask($task);
                    } catch (\Throwable $e) {
                        $stats['failed']++;
                        Log::warning("[Maintenance] generate plan={$plan->id}: " . $e->getMessage());
                        $log && $log("[{$conn}] ERROR rencana #{$plan->id}: " . $e->getMessage());
                    }
                }

                $r = self::markOverdue($today, $log, $conn);
                $stats['overdue'] += $r['overdue'];
                $stats['notified'] += $r['notified'];
            });
        }
        return $stats;
    }

    /**
     * Tugas pending yang lewat jatuh tempo → overdue; notifikasi teknisi (per tugas) + ringkasan ke admin — sekali
     * per tugas (overdue_notified_at).
     * @return array{overdue:int, notified:int}
     */
    public static function markOverdue(?Carbon $today = null, ?callable $log = null, string $conn = ''): array
    {
        $today = ($today ?? now())->copy()->startOfDay();
        $res = ['overdue' => 0, 'notified' => 0];

        $res['overdue'] = MaintenanceTask::where('status', 'pending')->whereDate('due_date', '<', $today->toDateString())
            ->update(['status' => 'overdue', 'updated_at' => now()]);

        $tasks = MaintenanceTask::where('status', 'overdue')->whereNull('overdue_notified_at')
            ->orderBy('due_date')->limit(500)->get();
        if ($tasks->isEmpty()) return $res;

        foreach ($tasks as $t) {
            $days = (int) $t->due_date->diffInDays($today);
            $res['notified'] += self::notifyAssignees($t, 'Perawatan terlambat: ' . $t->title,
                ($t->asset_label ? $t->asset_label . ' — ' : '') . "lewat {$days} hari dari jatuh tempo " . $t->due_date->format('d/m/Y') . '.');
            $t->forceFill(['overdue_notified_at' => now()])->save();
            $log && $log("[{$conn}] terlambat: tugas #{$t->id} {$t->title}");
        }

        if (self::notifyAdminOnOverdue()) {
            $lines = $tasks->take(10)->map(fn ($t) => '- ' . $t->title . ($t->asset_label ? ' (' . $t->asset_label . ')' : '')
                . ' — tempo ' . $t->due_date->format('d/m/Y') . ' · ' . $t->assigneeLabel())->all();
            if ($tasks->count() > 10) $lines[] = '- dan ' . ($tasks->count() - 10) . ' lainnya';
            $url = Route::has('maintenance.tasks') ? route('maintenance.tasks', ['status' => 'overdue']) : null;
            $res['notified'] += self::notifyUsers(self::adminIds(), 'Perawatan berkala: ' . $tasks->count() . ' tugas terlambat',
                implode("\n", $lines), fn () => $url);
        }
        return $res;
    }

    // ── Cakupan teknisi ──────────────────────────────────────────────────────
    /** Nama role user (RBAC di mysql). */
    public static function roleNames(User $u): array
    {
        try {
            return $u->getRoleNames()->map(fn ($n) => (string) $n)->all();
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Batasi query tugas ke tugas milik user: ditugaskan langsung, ditugaskan ke tim (role) user tanpa orang
     * tertentu, atau tanpa penanggung jawab sama sekali (siapa saja).
     */
    public static function scopeAssigned(Builder $q, User $u, string $table = 'maintenance_tasks'): void
    {
        $roles = self::roleNames($u) ?: ['__tanpa_role__'];
        $q->where(function ($w) use ($u, $roles, $table) {
            $w->where("{$table}.assigned_user_id", $u->id)
              ->orWhere(fn ($r) => $r->whereNull("{$table}.assigned_user_id")->whereIn("{$table}.assigned_role", $roles))
              ->orWhere(fn ($n) => $n->whereNull("{$table}.assigned_user_id")->whereNull("{$table}.assigned_role"));
        });
    }

    public static function isAssigned(User $u, MaintenanceTask $t): bool
    {
        if ($t->assigned_user_id) return (int) $t->assigned_user_id === (int) $u->id;
        if ($t->assigned_role) return in_array($t->assigned_role, self::roleNames($u), true);
        return true;
    }

    /** Tugas teknisi: terbuka + selesai 30 hari terakhir. */
    public static function myTasks(User $u): Builder
    {
        $q = MaintenanceTask::query();
        self::scopeAssigned($q, $u);
        return $q->where(fn ($w) => $w->whereIn('status', self::OPEN)
            ->orWhere(fn ($d) => $d->where('status', 'done')->where('completed_at', '>=', now()->subDays(30))));
    }

    // ── Pengerjaan ───────────────────────────────────────────────────────────
    /**
     * Isi satu butir checklist. $photoPath = path disk public yang sudah disimpan controller (null = tidak ganti).
     * Item "tidak OK" + $createTicket → tiket gangguan tanpa pelanggan (sekali per item).
     */
    public static function fillItem(User $u, MaintenanceTaskItem $item, string $result, mixed $value, ?string $note, ?string $photoPath, bool $createTicket = false): MaintenanceTaskItem
    {
        if (!array_key_exists($result, self::RESULTS)) throw new MaintenanceException('Pilih hasil pemeriksaan (OK / Tidak OK).');
        $value = ($value === null || $value === '') ? null : (is_numeric($value) ? (float) $value : null);
        $oldPhoto = null;

        $item = DB::transaction(function () use ($u, $item, $result, $value, $note, $photoPath, &$oldPhoto) {
            $task = MaintenanceTask::whereKey($item->task_id)->lockForUpdate()->first();
            if (!$task || !$task->isOpen()) throw new MaintenanceException('Tugas perawatan ini sudah ditutup.');
            $it = MaintenanceTaskItem::whereKey($item->id)->lockForUpdate()->first();
            if (!$it) throw new MaintenanceException('Butir checklist tidak ditemukan.');

            if ($it->require_value && $value === null) {
                throw new MaintenanceException('Nilai "' . $it->label . '" wajib diisi' . ($it->value_unit ? ' (' . $it->value_unit . ')' : '') . '.');
            }
            if ($it->require_photo && !$photoPath && !$it->photo) {
                throw new MaintenanceException('Foto "' . $it->label . '" wajib diunggah.');
            }
            if ($photoPath && $it->photo && $it->photo !== $photoPath) $oldPhoto = $it->photo;

            $it->fill([
                'result'     => $result,
                'value'      => $value,
                'note'       => $note !== null && trim($note) !== '' ? mb_substr(trim($note), 0, 255) : null,
                'photo'      => $photoPath ?: $it->photo,
                'checked_by' => $u->id,
                'checked_at' => now(),
            ])->save();
            return $it;
        });

        if ($oldPhoto) self::deletePhotos([$oldPhoto]);

        if ($result === 'not_ok' && $createTicket && self::ticketEnabled() && !$item->ticket_id) {
            $ticket = self::createRepairTicket($item, $u);
            if ($ticket) $item->forceFill(['ticket_id' => $ticket->id])->save();
        }
        return $item;
    }

    /** Tiket gangguan (tanpa pelanggan) untuk item tidak OK; teknisi pengisi langsung ditugaskan. null bila gagal. */
    public static function createRepairTicket(MaintenanceTaskItem $item, User $u): ?Ticket
    {
        $task = $item->task;
        if (!$task) return null;
        try {
            $data = [
                'ticket_number' => Ticket::generateNumber(),
                'type'          => 'gangguan',
                'customer_id'   => null,
                'title'         => mb_substr('Perbaikan ' . ($task->asset_label ?: $task->assetTypeLabel()) . ': ' . $item->label, 0, 200),
                'description'   => trim('Temuan perawatan berkala "' . $task->title . '" (tugas #' . $task->id . ', jatuh tempo '
                    . $task->due_date?->format('d/m/Y') . ').' . "\n"
                    . 'Butir: ' . $item->label . ' — TIDAK OK'
                    . ($item->valueDisplay() ? "\nNilai: " . $item->valueDisplay() : '')
                    . ($item->note ? "\nCatatan: " . $item->note : '')),
                'priority'      => 'medium',
                'status'        => 'open',
                'created_by'    => $u->id,
            ];
            if ($task->asset_type === 'odp' && $task->asset_id && Schema::hasColumn('tickets', 'odp_id')) {
                $data['odp_id'] = $task->asset_id;
            }
            $ticket = Ticket::create($data);
            try {
                $ticket->syncTechnicians([$u->id]);
            } catch (\Throwable $e) {
                Log::info('[Maintenance] tugaskan teknisi tiket gagal: ' . $e->getMessage());
            }
            return $ticket;
        } catch (\Throwable $e) {
            Log::warning('[Maintenance] buat tiket perbaikan gagal item=' . $item->id . ': ' . $e->getMessage());
            return null;
        }
    }

    /** Selesaikan tugas: semua butir wajib terisi. Rencana maju ke jatuh tempo berikutnya. */
    public static function complete(User $u, MaintenanceTask $task, ?string $notes = null): MaintenanceTask
    {
        return DB::transaction(function () use ($u, $task, $notes) {
            $t = MaintenanceTask::whereKey($task->id)->lockForUpdate()->first();
            if (!$t || !$t->isOpen()) throw new MaintenanceException('Tugas perawatan ini sudah ditutup.');
            $items = MaintenanceTaskItem::where('task_id', $t->id)->orderBy('position')->get();
            $missing = $items->whereNull('result')->pluck('label')->all();
            if ($missing) {
                throw new MaintenanceException('Checklist belum lengkap: ' . implode(', ', array_slice($missing, 0, 5))
                    . (count($missing) > 5 ? ' dan ' . (count($missing) - 5) . ' lainnya' : '') . '.');
            }

            $now = now();
            $t->fill([
                'status'       => 'done',
                'completed_at' => $now,
                'completed_by' => $u->id,
                'items_ok'     => $items->where('result', 'ok')->count(),
                'items_not_ok' => $items->where('result', 'not_ok')->count(),
                'notes'        => $notes !== null && trim($notes) !== '' ? mb_substr(trim($notes), 0, 2000) : $t->notes,
            ])->save();

            $plan = $t->plan_id ? MaintenancePlan::whereKey($t->plan_id)->lockForUpdate()->first() : null;
            if ($plan) {
                $plan->forceFill([
                    'last_done_at' => $now->toDateString(),
                    'next_due_at'  => self::advance($plan, $t->due_date->copy(), $now->copy())->toDateString(),
                ])->save();
            }
            return $t;
        });
    }

    /** Batalkan tugas (lewati siklus ini) — rencana tetap maju ke jatuh tempo berikutnya. */
    public static function cancel(User $u, MaintenanceTask $task, string $reason): MaintenanceTask
    {
        return DB::transaction(function () use ($u, $task, $reason) {
            $t = MaintenanceTask::whereKey($task->id)->lockForUpdate()->first();
            if (!$t || !$t->isOpen()) throw new MaintenanceException('Tugas perawatan ini sudah ditutup.');
            $t->fill([
                'status' => 'cancelled',
                'notes'  => mb_substr('Dibatalkan ' . $u->name . ': ' . trim($reason), 0, 2000),
            ])->save();
            $plan = $t->plan_id ? MaintenancePlan::whereKey($t->plan_id)->lockForUpdate()->first() : null;
            if ($plan) {
                $plan->forceFill(['next_due_at' => self::advance($plan, $t->due_date->copy(), now())->toDateString()])->save();
            }
            return $t;
        });
    }

    /** Alihkan penanggung jawab tugas terbuka (+ notifikasi ke penanggung jawab baru). */
    public static function reassign(MaintenanceTask $task, ?int $userId, ?string $role): MaintenanceTask
    {
        if (!$task->isOpen()) throw new MaintenanceException('Tugas perawatan ini sudah ditutup.');
        $role = $userId ? null : (trim((string) $role) ?: null);
        $task->forceFill(['assigned_user_id' => $userId ?: null, 'assigned_role' => $role, 'notified_at' => null])->save();
        self::notifyNewTask($task);
        return $task;
    }

    // ── Laporan ──────────────────────────────────────────────────────────────
    /**
     * Kepatuhan per bulan jatuh tempo ($months bulan terakhir, terbaru dulu): total tugas (tanpa dibatalkan),
     * selesai, tepat waktu, terlambat masih terbuka, persentase tepat waktu & selesai.
     */
    public static function compliance(int $months = 12, ?Carbon $now = null): array
    {
        $now = ($now ?? now())->copy();
        $start = $now->copy()->startOfMonth()->subMonths(max(1, $months) - 1);
        $rows = MaintenanceTask::query()
            ->where('status', '!=', 'cancelled')
            ->whereDate('due_date', '>=', $start->toDateString())
            ->whereDate('due_date', '<=', $now->copy()->endOfMonth()->toDateString())
            ->get(['id', 'due_date', 'status', 'completed_at']);

        $out = [];
        for ($i = 0; $i < max(1, $months); $i++) {
            $m = $now->copy()->startOfMonth()->subMonths($i);
            $out[$m->format('Y-m')] = ['month' => $m->format('Y-m'), 'label' => $m->locale('id')->translatedFormat('F Y'),
                'total' => 0, 'done' => 0, 'on_time' => 0, 'late_open' => 0, 'pct' => null, 'done_pct' => null];
        }
        $today = $now->copy()->startOfDay();
        foreach ($rows as $t) {
            $k = $t->due_date->format('Y-m');
            if (!isset($out[$k])) continue;
            $out[$k]['total']++;
            if ($t->status === 'done') {
                $out[$k]['done']++;
                if ($t->onTime()) $out[$k]['on_time']++;
            } elseif ($t->due_date->lt($today)) {
                $out[$k]['late_open']++;
            }
        }
        foreach ($out as $k => $r) {
            if ($r['total'] > 0) {
                $out[$k]['pct'] = round($r['on_time'] / $r['total'] * 100, 1);
                $out[$k]['done_pct'] = round($r['done'] / $r['total'] * 100, 1);
            }
        }
        return array_values($out);
    }

    public static function summary(): array
    {
        $today = now()->toDateString();
        $month = self::compliance(1)[0] ?? ['pct' => null, 'done' => 0, 'total' => 0];
        return [
            'plans_active' => MaintenancePlan::where('is_active', true)->count(),
            'pending'      => MaintenanceTask::where('status', 'pending')->whereDate('due_date', '>=', $today)->count(),
            'overdue'      => MaintenanceTask::whereIn('status', self::OPEN)->whereDate('due_date', '<', $today)->count(),
            'done_month'   => MaintenanceTask::where('status', 'done')->where('completed_at', '>=', now()->startOfMonth())->count(),
            'compliance'   => $month['pct'],
            'month_total'  => $month['total'],
        ];
    }

    // ── Notifikasi ───────────────────────────────────────────────────────────
    /** Notifikasi tugas baru ke penanggung jawab (sekali — notified_at). Mengembalikan jumlah notifikasi. */
    public static function notifyNewTask(MaintenanceTask $t): int
    {
        if ($t->notified_at) return 0;
        $n = self::notifyAssignees($t, 'Tugas perawatan: ' . $t->title,
            ($t->asset_label ? $t->asset_label . ' — ' : '') . 'jatuh tempo ' . $t->due_date->format('d/m/Y') . '. Isi checklist lalu selesaikan.');
        $t->forceFill(['notified_at' => now()])->save();
        return $n;
    }

    public static function notifyAssignees(MaintenanceTask $t, string $title, string $body): int
    {
        return self::notifyUsers(self::assigneeIds($t), $title, $body, function (int $uid) use ($t) {
            $u = User::find($uid);
            if ($u && $u->isPortalOnly()) {
                return Route::has('teknisi.maintenance.show') ? route('teknisi.maintenance.show', $t->id) : null;
            }
            return Route::has('maintenance.tasks.show') ? route('maintenance.tasks.show', $t->id) : null;
        });
    }

    /** User id penanggung jawab: perorangan, atau anggota aktif role tim. Tanpa penanggung jawab → []. */
    public static function assigneeIds(MaintenanceTask $t): array
    {
        if ($t->assigned_user_id) return [(int) $t->assigned_user_id];
        if (!$t->assigned_role) return [];
        try {
            $role = $t->assigned_role;
            return User::query()->where('is_active', true)
                ->whereHas('roles', fn ($r) => $r->where('name', $role))
                ->limit(200)->pluck('id')->map(fn ($v) => (int) $v)->all();
        } catch (\Throwable) {
            return [];
        }
    }

    /** Administrator + pemilik maintenance.index.edit (aktif). */
    public static function adminIds(): array
    {
        try {
            return User::query()->where('is_active', true)->where(function ($w) {
                $w->whereHas('roles', fn ($r) => $r->where('name', 'Administrator'))
                  ->orWhereHas('roles.permissions', fn ($p) => $p->where('name', self::PERMISSION_EDIT));
            })->limit(200)->pluck('id')->map(fn ($v) => (int) $v)->all();
        } catch (\Throwable) {
            return [];
        }
    }

    /** @param callable(int):?string $url */
    private static function notifyUsers(array $ids, string $title, string $body, callable $url): int
    {
        $n = 0;
        foreach (array_values(array_unique(array_filter(array_map('intval', $ids)))) as $uid) {
            try {
                StaffNotification::create([
                    'user_id' => $uid,
                    'type'    => self::STAFF_NOTIF_TYPE,
                    'title'   => mb_substr($title, 0, 190),
                    'body'    => mb_substr($body, 0, 500),
                    'url'     => $url($uid),
                ]);
                $n++;
            } catch (\Throwable $e) {
                Log::info('[Maintenance] notifikasi staf gagal user=' . $uid . ': ' . $e->getMessage());
            }
        }
        return $n;
    }

    // ── Helper ───────────────────────────────────────────────────────────────
    public static function deletePhotos(array $paths): void
    {
        foreach (array_filter($paths) as $p) {
            try {
                if (!str_starts_with((string) $p, 'http')) Storage::disk('public')->delete($p);
            } catch (\Throwable) {
                // abaikan
            }
        }
    }

    /** Koneksi perusahaan yang siap (tabel ada). */
    public static function connections(): array
    {
        $out = [];
        foreach (array_unique([CompanyContext::CONNECTION_A, CompanyContext::CONNECTION_B]) as $conn) {
            try {
                if (!config("database.connections.{$conn}")) continue;
                DB::connection($conn)->getPdo();
                if (self::ready($conn)) $out[] = $conn;
            } catch (\Throwable) {
                continue;
            }
        }
        return $out;
    }

    /** Model fitur & StaffNotification memakai koneksi default → samakan sementara. */
    private static function onConnection(string $conn, callable $fn): void
    {
        $original = DB::getDefaultConnection();
        try {
            DB::setDefaultConnection($conn);
            $fn();
        } catch (\Throwable $e) {
            Log::warning("[Maintenance] {$conn}: " . $e->getMessage());
        } finally {
            DB::setDefaultConnection($original);
        }
    }
}
