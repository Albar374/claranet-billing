<?php

namespace App\AppModules\Pengaturan;

use App\AppModules\Action;
use App\AppModules\Field;
use App\AppModules\Pengaturan\Support\PengaturanModule;
use App\Http\Controllers\Api\StaffApiController;
use App\Models\CustomerFcmToken;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Pengaturan → Setting Android (CustomerAndroidController): daftar perangkat aplikasi pelanggan
 * (baca saja) + aksi global versi aplikasi (form web → settings.update) dan upload APK.
 * Kedua aksi itu di web memakai route settings.* → butuh akses Pengaturan Umum.
 */
class AndroidDeviceModule extends PengaturanModule
{
    public function key(): string { return 'android-devices'; }
    public function menuRoutes(): array { return ['customer-android.index']; }
    public function title(): string { return 'Setting Android'; }
    public function icon(): string { return 'fa-mobile-screen-button'; }

    /** Sama dengan CustomerAndroidController::index (urut aktif terakhir). */
    public function query(User $user, Request $request): Builder
    {
        return CustomerFcmToken::query()->with('customer:id,name,customer_id,whatsapp')->orderByDesc('last_used_at');
    }

    public function defaultSort(): array { return []; }
    public function sortable(): array { return ['last_login_at' => 'Login terakhir']; }
    public function searchable(): array { return ['customer.name', 'customer.customer_id', 'customer.whatsapp', 'ip_address', 'device_name']; }

    public function filters(): array
    {
        return [
            Field::make('version', 'Versi Aplikasi')->type('select')
                ->options(fn () => CustomerFcmToken::select('app_version')->whereNotNull('app_version')->groupBy('app_version')
                    ->orderByDesc('app_version')->pluck('app_version', 'app_version')->all())
                ->apply(fn ($q, $v) => $q->where('app_version', $v)),
            Field::make('platform', 'Platform')->type('select')->options(['android' => 'Android', 'ios' => 'iOS']),
        ];
    }

    public function row(Model $model): array
    {
        $c = $model->customer;
        return [
            'id'       => $model->id,
            'title'    => $c ? $c->name . ' (' . $c->customer_id . ')' : 'Pelanggan #' . $model->customer_id,
            'subtitle' => trim(implode(' · ', array_filter([$model->device_brand, $model->device_model ?: $model->device_name,
                $model->android_version ? 'Android ' . $model->android_version : null]))) ?: null,
            'badge'    => $model->app_version ? ['label' => 'v' . $model->app_version, 'tone' => 'info'] : null,
            'meta'     => $model->last_used_at ? 'Aktif ' . Field::formatDate($model->last_used_at) : null,
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('customer', 'Pelanggan')->value(fn ($m) => $m->customer ? $m->customer->name . ' (' . $m->customer->customer_id . ')' : null),
            Field::make('whatsapp', 'WhatsApp')->type('phone')->value(fn ($m) => $m->customer?->whatsapp),
            Field::make('platform', 'Platform'),
            Field::make('device_name', 'Nama Perangkat'),
            Field::make('device_brand', 'Merek'),
            Field::make('device_model', 'Model'),
            Field::make('android_version', 'Versi Android'),
            Field::make('app_version', 'Versi Aplikasi'),
            Field::make('app_build', 'Build'),
            Field::make('ip_address', 'IP Address'),
            Field::make('location', 'Lokasi')->type('location')
                ->value(fn ($m) => $m->latitude !== null && $m->longitude !== null ? $m->latitude . ',' . $m->longitude : null),
            Field::make('perm_camera', 'Izin Kamera')->type('toggle'),
            Field::make('perm_storage', 'Izin Penyimpanan')->type('toggle'),
            Field::make('last_login_at', 'Login Terakhir')->type('datetime'),
            Field::make('last_used_at', 'Aktif Terakhir')->type('datetime'),
        ];
    }

    public function actions(): array
    {
        $canSettings = fn ($m, $u) => StaffApiController::canEdit($u, 'settings.index');

        return [
            Action::make('version', 'Versi Aplikasi')->route('settings.update')->icon('fa-code-branch')->global()->params(fn () => [])
                ->visible($canSettings)
                ->fields([
                    Field::make('app_latest_version', 'Versi Terbaru')->placeholder('1.2.0')->default((string) setting('app_latest_version', '1.0.0')),
                    Field::make('app_latest_version_code', 'Kode Versi Terbaru')->type('number')->min(0)->default((int) setting('app_latest_version_code', '0')),
                    Field::make('app_min_version_code', 'Kode Versi Minimum')->type('number')->min(0)->default((int) setting('app_min_version_code', '0'))
                        ->help('Di bawah ini = paksa update'),
                    Field::make('app_apk_url', 'URL APK Eksternal')->default((string) setting('app_apk_url', ''))->help('Kosongkan jika upload APK'),
                    Field::make('app_release_notes', 'Catatan Rilis')->type('textarea')->default((string) setting('app_release_notes', '')),
                ]),
            Action::make('apk', 'Upload APK')->route('settings.app-apk.upload')->icon('fa-upload')->tone('neutral')->global()->params(fn () => [])
                ->visible($canSettings)
                ->fields([Field::make('app_apk', 'File APK')->type('file')->required()->help('Maks. 100 MB')]),
        ];
    }
}
