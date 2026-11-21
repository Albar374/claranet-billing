<?php

namespace App\AppModules\Pelanggan;

use App\AppModules\Action;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Pelanggan → Pelanggan Pending (ProspectCustomerController::pendingIndex, status 'on_hold').
 * Ubah lewat prospects.update (form edit calon pelanggan), hapus prospects.destroy,
 * aksi kembalikan ke Calon Pelanggan (prospects.unset-pending).
 */
class PendingProspectModule extends ProspectBase
{
    public function key(): string { return 'prospects-pending'; }
    public function menuRoutes(): array { return ['prospects.pending']; }
    public function title(): string { return 'Pelanggan Pending'; }
    public function icon(): string { return 'fa-user-clock'; }

    public function query(User $user, Request $request): Builder
    {
        $q = self::baseQuery('on_hold');
        $this->applySearch($q, $this->takeSearch($request));

        return $q;
    }

    public function searchable(): array { return ['name', 'whatsapp', 'email']; }

    /** Form edit web (prospects.edit) — validasi update tidak mewajibkan zona/paket/lokasi. */
    public function formFields(): array
    {
        return array_map(fn ($f) => $f->on('edit'), $this->prospectFormFields(false));
    }

    public function routes(): array
    {
        return ['update' => 'prospects.update', 'destroy' => 'prospects.destroy'];
    }

    public function actions(): array
    {
        return [
            Action::make('unset-pending', 'Kembalikan ke Calon Pelanggan')->route('prospects.unset-pending')->icon('fa-rotate-left')->tone('primary')
                ->confirm('Kembalikan data ini ke daftar Calon Pelanggan?'),
        ];
    }
}
