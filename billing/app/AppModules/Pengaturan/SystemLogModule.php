<?php

namespace App\AppModules\Pengaturan;

use App\AppModules\Action;
use App\AppModules\Field;
use App\AppModules\Pengaturan\Support\PengaturanModule;
use App\Models\SystemLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Pengaturan → Sistem → Log Sistem (LogController) — baca saja + aksi global hapus log lama
 * (logs.purge). Route web dijaga middleware role Developer|super-admin|superadmin → sama di sini.
 */
class SystemLogModule extends PengaturanModule
{
    public const ROLES = ['Developer', 'super-admin', 'superadmin'];
    public const LEVEL_TONES = ['error' => 'danger', 'critical' => 'danger', 'warning' => 'warning', 'warn' => 'warning', 'notice' => 'info', 'info' => 'neutral'];

    public function key(): string { return 'system-logs'; }
    public function menuRoutes(): array { return ['logs.index']; }
    public function title(): string { return 'Log Sistem'; }
    public function icon(): string { return 'fa-clipboard-list'; }

    public function canView(User $user): bool
    {
        return $user->hasAnyRole(static::ROLES) && parent::canView($user);
    }

    /** Sama dengan LogController::index (terbaru dulu). */
    public function query(User $user, Request $request): Builder
    {
        return SystemLog::query()->orderByDesc('created_at')->orderByDesc('id');
    }

    public function defaultSort(): array { return []; }
    public function searchable(): array { return ['description', 'url', 'user_name', 'action']; }

    protected static function distinctOptions(string $col): \Closure
    {
        return fn () => SystemLog::query()->whereNotNull($col)->select($col)->distinct()->orderBy($col)->pluck($col, $col)->all();
    }

    protected static function dateFilters(): array
    {
        return [
            Field::make('from', 'Dari Tanggal')->type('date')->apply(fn ($q, $v) => $q->whereDate('created_at', '>=', $v)),
            Field::make('to', 'Sampai Tanggal')->type('date')->apply(fn ($q, $v) => $q->whereDate('created_at', '<=', $v)),
        ];
    }

    public function filters(): array
    {
        return [
            Field::make('type', 'Tipe')->type('select')->options(static::distinctOptions('type')),
            Field::make('level', 'Level')->type('select')->options(static::distinctOptions('level')),
            Field::make('user_id', 'User')->type('select')->remote(),
            Field::make('subject_type', 'Subjek')->type('select')->options(fn () => SystemLog::query()->whereNotNull('subject_type')
                ->select('subject_type')->distinct()->orderBy('subject_type')->pluck('subject_type')
                ->mapWithKeys(fn ($s) => [$s => class_basename($s)])->all()),
            ...static::dateFilters(),
        ];
    }

    public function options(string $field, string $q): array
    {
        if ($field !== 'user_id') return [];
        return User::query()->when($q !== '', fn ($w) => $w->where('name', 'like', '%' . $q . '%'))
            ->orderBy('name')->limit(50)->get(['id', 'name'])->map(fn ($u) => ['value' => $u->id, 'label' => $u->name])->all();
    }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => $model->description ?: ($model->action ?: $model->type),
            'subtitle' => trim(($model->user_name ?: 'Sistem') . ' · ' . $model->type . ($model->action ? ' · ' . $model->action : '')),
            'badge'    => $model->level ? ['label' => strtoupper($model->level), 'tone' => self::LEVEL_TONES[$model->level] ?? 'neutral'] : null,
            'meta'     => $model->created_at ? Field::formatDate($model->created_at) : null,
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('created_at', 'Waktu')->type('datetime'),
            Field::make('type', 'Tipe'),
            Field::make('action', 'Aksi'),
            Field::make('level', 'Level')->badge(self::LEVEL_TONES),
            Field::make('description', 'Deskripsi')->type('textarea'),
            Field::make('user_name', 'User'),
            Field::make('user_role', 'Role'),
            Field::make('subject', 'Subjek')->value(fn ($m) => $m->subject_type ? class_basename($m->subject_type) . ' #' . $m->subject_id : null),
            Field::make('ip_address', 'IP Address'),
            Field::make('location', 'Lokasi (IP/GPS)'),
            Field::make('method', 'Metode'),
            Field::make('url', 'URL'),
            Field::make('user_agent', 'User Agent'),
        ];
    }

    /** Detail + perubahan data (old/new) dan metadata seperti logs/show. */
    public function detail(Model $model): array
    {
        $out = parent::detail($model);
        $sections = [];
        $old = (array) ($model->old_values ?? []);
        $new = (array) ($model->new_values ?? []);
        if ($old || $new) {
            $fields = [];
            foreach (array_unique(array_merge(array_keys($old), array_keys($new))) as $k) {
                $o = self::str($old[$k] ?? null);
                $n = self::str($new[$k] ?? null);
                $fields[] = ['label' => (string) $k, 'value' => ['old' => $old[$k] ?? null, 'new' => $new[$k] ?? null], 'display' => $o . ' → ' . $n];
            }
            $sections[] = ['title' => 'Perubahan Data', 'fields' => $fields];
        }
        if ($meta = (array) ($model->metadata ?? [])) {
            $sections[] = ['title' => 'Metadata', 'fields' => array_map(fn ($k) => ['label' => (string) $k, 'value' => $meta[$k], 'display' => self::str($meta[$k])], array_keys($meta))];
        }
        if ($sections) $out['sections'] = $sections;
        return $out;
    }

    protected static function str(mixed $v): string
    {
        if ($v === null || $v === '') return '-';
        return is_scalar($v) ? (string) $v : json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public function actions(): array
    {
        return [
            Action::make('purge', 'Hapus Log Lama')->route('logs.purge')->icon('fa-trash')->tone('danger')->global()->params(fn () => [])
                ->fields([Field::make('days', 'Hapus log lebih lama dari (hari)')->type('number')->required()->min(7)->default(90)->help('Minimal 7 hari')])
                ->confirm('Hapus permanen log yang lebih lama dari jumlah hari ini?'),
        ];
    }
}
