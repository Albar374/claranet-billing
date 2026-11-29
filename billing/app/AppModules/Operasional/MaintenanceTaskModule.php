<?php

namespace App\AppModules\Operasional;

use App\AppModules\AppModule;
use App\Models\User;
use App\Support\Features\Maintenance\Maintenance;
use Illuminate\Database\Eloquent\Builder;

/**
 * Perawatan Berkala → tab "Tugas" (menu web maintenance.index, admin): semua tugas perawatan perusahaan aktif.
 * Aksi "Selesaikan" → route web maintenance.tasks.complete.update (butuh maintenance.index.edit).
 * Tersembunyi saat fitur nonaktif (Maintenance::enabled).
 */
class MaintenanceTaskModule extends AppModule
{
    use MaintenanceTaskModuleTrait;

    public function key(): string { return 'perawatan-tugas'; }
    public function title(): string { return 'Tugas Perawatan'; }
    public function icon(): string { return 'fa-calendar-check'; }
    public function tabLabel(): ?string { return 'Tugas'; }
    public function menuRoutes(): array { return ['maintenance.index']; }
    public function permission(): string { return Maintenance::PERMISSION; }

    public function canView(User $user): bool
    {
        return Maintenance::enabled() && parent::canView($user);
    }

    protected function scopeTasks(Builder $q, User $user): void
    {
        // Admin: semua tugas (sama dengan halaman web /perawatan-berkala/tugas).
    }

    protected function completeRoute(): string { return 'maintenance.tasks.complete.update'; }
}
