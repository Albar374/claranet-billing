<?php

namespace App\AppModules\Operasional;

use App\AppModules\Portal\PortalModule;
use App\Models\User;
use App\Support\Features\Maintenance\Maintenance;
use Illuminate\Database\Eloquent\Builder;

/**
 * Portal teknisi → "Tugas Perawatan" tab "Tugas" (menu teknisi.maintenance.index): tugas milik teknisi yang login
 * (Maintenance::scopeAssigned — ditugaskan langsung, ke tim/role-nya, atau tanpa penanggung jawab).
 * Aksi "Selesaikan" → route web teknisi.maintenance.complete (WebProxy; cek penugasan sama dengan web).
 */
class TkMaintenanceTaskModule extends PortalModule
{
    use MaintenanceTaskModuleTrait;

    protected function portal(): string { return 'teknisi'; }

    public function key(): string { return 'tk-perawatan-tugas'; }
    public function title(): string { return 'Tugas Perawatan'; }
    public function icon(): string { return 'fa-calendar-check'; }
    public function tabLabel(): ?string { return 'Tugas'; }
    public function menuRoutes(): array { return ['teknisi.maintenance.index']; }

    public function canView(User $user): bool
    {
        return Maintenance::enabled() && parent::canView($user);
    }

    protected function scopeTasks(Builder $q, User $user): void
    {
        Maintenance::scopeAssigned($q, $user);
    }

    protected function completeRoute(): string { return 'teknisi.maintenance.complete'; }
}
