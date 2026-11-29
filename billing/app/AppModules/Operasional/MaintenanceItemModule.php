<?php

namespace App\AppModules\Operasional;

use App\AppModules\AppModule;
use App\Models\User;
use App\Support\Features\Maintenance\Maintenance;
use Illuminate\Database\Eloquent\Builder;

/**
 * Perawatan Berkala → tab "Checklist" (menu web maintenance.index, admin): butir checklist semua tugas terbuka.
 * Aksi "Isi Hasil" → route web maintenance.items.update (butuh maintenance.index.edit).
 */
class MaintenanceItemModule extends AppModule
{
    use MaintenanceItemModuleTrait;

    public function key(): string { return 'perawatan-checklist'; }
    public function title(): string { return 'Checklist Perawatan'; }
    public function icon(): string { return 'fa-list-check'; }
    public function tabLabel(): ?string { return 'Checklist'; }
    public function menuRoutes(): array { return ['maintenance.index']; }
    public function permission(): string { return Maintenance::PERMISSION; }

    public function canView(User $user): bool
    {
        return Maintenance::enabled() && parent::canView($user);
    }

    protected function scopeTasks(Builder $q, User $user): void
    {
        // Admin: semua tugas terbuka.
    }

    protected function itemRoute(): string { return 'maintenance.items.update'; }
}
