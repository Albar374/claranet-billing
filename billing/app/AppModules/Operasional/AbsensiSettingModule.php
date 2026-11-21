<?php

namespace App\AppModules\Operasional;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Models\Setting;
use App\Models\User;
use App\Services\AbsensiService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Absensi → Pengaturan Absensi (AbsensiController::settings). Daftar = nilai setting tersimpan
 * (grup absensi); ubah lewat aksi global "Ubah Pengaturan" yang mengirim SELURUH form web
 * (PUT absensi.settings.update — toggle yang tak dikirim dianggap mati oleh web).
 * Backup / restore (unduh & unggah file) tetap di WebView.
 */
class AbsensiSettingModule extends OperasionalModule
{
    private const TOGGLES = ['absensi_self_enroll', 'absensi_notify_wa', 'absensi_notify_email', 'absensi_reminder_enabled'];

    public function key(): string { return 'absensi-settings'; }
    public function menuRoutes(): array { return ['absensi.settings.index']; }
    public function title(): string { return 'Pengaturan Absensi'; }
    public function icon(): string { return 'fa-sliders'; }

    private static function keys(): array
    {
        return [...array_keys(AbsensiService::SETTINGS), 'absensi_roles'];
    }

    public function query(User $user, Request $request): Builder
    {
        return Setting::whereIn('key', self::keys())
            ->orderByRaw('FIELD(`key`, ' . implode(',', array_map(fn ($k) => "'" . $k . "'", self::keys())) . ')');
    }

    public function defaultSort(): array { return []; }
    public function sortable(): array { return []; }

    private static function label(string $key): string
    {
        return $key === 'absensi_roles' ? 'Role wajib absen' : (AbsensiService::SETTINGS[$key][1] ?? $key);
    }

    private static function display(string $key, ?string $value): string
    {
        if (in_array($key, self::TOGGLES, true)) return $value === '1' ? 'Ya' : 'Tidak';
        if ($key === 'absensi_roles') {
            $roles = json_decode((string) $value, true);
            return is_array($roles) ? (implode(', ', $roles) ?: '-') : '-';
        }
        return $value === null || $value === '' ? '-' : $value;
    }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => self::label($model->key),
            'subtitle' => self::display($model->key, $model->value),
            'meta'     => $model->key,
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('label', 'Pengaturan')->value(fn ($m) => self::label($m->key)),
            Field::make('value', 'Nilai')->display(fn ($v, $m) => self::display($m->key, $v)),
            Field::make('key', 'Kunci'),
            Field::make('updated_at', 'Diubah')->type('datetime'),
        ];
    }

    /** Field form web (absensi/settings.blade.php) dengan nilai awal = pengaturan aktif. */
    private function settingFields(): array
    {
        $v = fn (string $k) => AbsensiService::setting($k);
        $roles = AbsensiService::availableRoles();
        return [
            Field::make('absensi_face_threshold', self::label('absensi_face_threshold'))->type('number')->required()->min(0.3)->max(0.9)->default((float) $v('absensi_face_threshold')),
            Field::make('absensi_liveness_min', self::label('absensi_liveness_min'))->type('number')->required()->min(0)->max(1)->default((float) $v('absensi_liveness_min')),
            Field::make('absensi_gps_max_age', self::label('absensi_gps_max_age'))->type('number')->required()->min(10)->max(3600)->default((int) $v('absensi_gps_max_age')),
            Field::make('absensi_gps_max_accuracy', self::label('absensi_gps_max_accuracy'))->type('number')->required()->min(0)->max(5000)->default((int) $v('absensi_gps_max_accuracy')),
            Field::make('absensi_enroll_samples', self::label('absensi_enroll_samples'))->type('number')->required()->min(1)->max(10)->default((int) $v('absensi_enroll_samples')),
            Field::make('absensi_admin_phone', self::label('absensi_admin_phone'))->type('phone')->max(30)->default($v('absensi_admin_phone')),
            ...array_map(fn ($k) => Field::make($k, self::label($k))->type('toggle')->default($v($k) === '1'), self::TOGGLES),
            Field::make('absensi_roles', 'Role wajib absen')->type('multiselect')
                ->options(fn () => $roles->mapWithKeys(fn ($r) => [$r => $r])->all())
                ->default(AbsensiService::attendanceRoles()),
        ];
    }

    public function actions(): array
    {
        $fields = $this->settingFields();
        return [
            Action::make('edit', 'Ubah Pengaturan')->route('absensi.settings.update')->method('PUT')->icon('fa-pen')->global()
                ->fields($fields)
                // Web menyimpan semua kunci sekaligus (toggle tak dikirim = mati), jadi kunci yang
                // tidak dikirim aplikasi diisi nilai aktif agar tidak ikut berubah.
                ->input(function ($m, $data) use ($fields) {
                    $out = ['absensi_roles_present' => '1'];
                    foreach ($fields as $f) {
                        if (!array_key_exists($f->key(), $data)) $out[$f->inputName()] = $f->inputValue($f->getDefault());
                    }
                    $out['absensi_roles'] = array_values((array) (array_key_exists('absensi_roles', $data) ? $data['absensi_roles'] : AbsensiService::attendanceRoles()));
                    return $out;
                }),
        ];
    }
}
