<?php

namespace App\AppModules\Operasional;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/** Inventaris → Barang Rusak (InventoryController::damaged): kembalikan ke stok / masukkan ke pengecekan. */
class InventoryDamagedModule extends InventoryTransactionBase
{
    public function key(): string { return 'inventory-damaged'; }
    public function menuRoutes(): array { return ['inventory.damaged']; }
    public function title(): string { return 'Barang Rusak'; }
    public function icon(): string { return 'fa-triangle-exclamation'; }

    public function query(User $user, Request $request): Builder
    {
        return $this->pendingQuery('damaged');
    }

    public function actions(): array
    {
        return [$this->returnAction(), $this->checkAction()];
    }
}
