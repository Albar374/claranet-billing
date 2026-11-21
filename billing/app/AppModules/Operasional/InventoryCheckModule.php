<?php

namespace App\AppModules\Operasional;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/** Inventaris → Barang Perlu Dicek (InventoryController::checks): kembalikan ke stok / tandai rusak. */
class InventoryCheckModule extends InventoryTransactionBase
{
    public function key(): string { return 'inventory-checks'; }
    public function menuRoutes(): array { return ['inventory.checks']; }
    public function title(): string { return 'Barang Perlu Dicek'; }
    public function icon(): string { return 'fa-magnifying-glass'; }

    public function query(User $user, Request $request): Builder
    {
        return $this->pendingQuery('check');
    }

    public function actions(): array
    {
        return [$this->returnAction(), $this->damagedAction()];
    }
}
