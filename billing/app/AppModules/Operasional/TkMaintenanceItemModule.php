<?php

namespace App\AppModules\Operasional;

use App\AppModules\Portal\PortalModule;
use App\Models\User;
use App\Support\Features\Maintenance\Maintenance;
use Illuminate\Database\Eloquent\Builder;

/**
 * Portal teknisi → "Tugas Perawatan" tab "Checklist": butir checklist tugas terbuka milik teknisi. Aksi "Isi Hasil"
 * (OK/Tidak OK, nilai, foto kamera, catatan, tiket perbaikan) → route web teknisi.maintenance.items.update (WebProxy).
 */
class TkMaintenanceItemModule extends PortalModule
{
    use MaintenanceItemModuleTrait;

    protected function portal(): string { return 'teknisi'; }

    public function key(): string { return 'tk-perawatan-checklist'; }
    public function title(): string { return 'Checklist Perawatan'; }
    public function icon(): string { return 'fa-list-check'; }
    public function tabLabel(): ?string { return 'Checklist'; }
    public function menuRoutes(): array { return ['teknisi.maintenance.index']; }

    public function canView(User $user): bool
    {
        return Maintenance::enabled() && parent::canView($user);
    }

    protected function scopeTasks(Builder $q, User $user): void
    {
        Maintenance::scopeAssigned($q, $user);
    }

    protected function itemRoute(): string { return 'teknisi.maintenance.items.update'; }
}
