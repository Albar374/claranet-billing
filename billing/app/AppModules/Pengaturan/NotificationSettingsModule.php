<?php

namespace App\AppModules\Pengaturan;

use App\AppModules\Field;
use App\AppModules\Pengaturan\Support\SettingsPage;
use App\Http\Controllers\NotificationSettingController;
use App\Models\NotificationRoleSetting;

/**
 * Pengaturan → Notifikasi → Pengaturan Notifikasi (NotificationSettingController).
 * Matriks web (tipe notifikasi × role) → satu multiselect role penerima per tipe;
 * dikirim sebagai settings[tipe][role]=1 persis checkbox web (yang tidak dipilih = mati).
 */
class NotificationSettingsModule extends SettingsPage
{
    public function key(): string { return 'notification-settings'; }
    public function menuRoutes(): array { return ['notification-settings.index']; }
    public function title(): string { return 'Pengaturan Notifikasi'; }
    public function icon(): string { return 'fa-bell'; }

    protected function saveRoute(): string { return 'notification-settings.update'; }

    /** Tipe & role diambil dari controller web (method privat) agar selalu sama. */
    private function web(string $method): array
    {
        $m = new \ReflectionMethod(NotificationSettingController::class, $method);
        $m->setAccessible(true);
        return $m->invoke(app(NotificationSettingController::class));
    }

    private ?array $rolesCache = null;
    private ?array $typesCache = null;

    private function roles(): array
    {
        return $this->rolesCache ??= $this->web('configurableRoles');
    }

    private function types(): array
    {
        return $this->typesCache ??= $this->web('notificationTypes');
    }

    protected function pageFields(): array
    {
        $roles = array_combine($this->roles(), $this->roles()) ?: [];
        $out = [];
        foreach ($this->types() as $group => $types) {
            foreach ($types as $type => $label) {
                $out[] = Field::make($type, $group . ' · ' . $label)->type('multiselect')->options($roles)
                    ->help('Role yang menerima notifikasi ini');
            }
        }
        return $out;
    }

    /** Sama dengan NotificationSettingController::index: role yang enabled per tipe. */
    protected function current(): array
    {
        $settings = NotificationRoleSetting::all()->groupBy('notification_type')
            ->map(fn ($rows) => $rows->pluck('enabled', 'role_name')->toArray())->toArray();
        $out = [];
        foreach ($this->types() as $types) {
            foreach (array_keys($types) as $type) {
                $out[$type] = array_values(array_filter($this->roles(), fn ($r) => !empty($settings[$type][$r])));
            }
        }
        return $out;
    }

    /** settings[tipe][role] = 1 untuk role terpilih (tipe yang tidak dikirim aplikasi = nilai saat ini). */
    protected function webInput(array $data): array
    {
        $vals = $this->values();
        $settings = [];
        foreach ($vals as $type => $enabled) {
            $sel = array_key_exists($type, $data) ? (array) $data[$type] : $enabled;
            foreach (array_intersect($this->roles(), $sel) as $role) {
                $settings[$type][$role] = '1';
            }
        }
        return ['settings' => $settings];
    }

    protected function summary(): ?string
    {
        $on = collect($this->values())->filter()->count();
        return $on . ' dari ' . count($this->values()) . ' notifikasi punya penerima';
    }
}
