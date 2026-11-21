<?php

namespace App\AppModules\Pelanggan;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Pelanggan → Calon Pelanggan (ProspectCustomerController::index, status 'pending', prospek ISP).
 * CRUD lewat prospects.store/update/destroy; aksi approve, pindah ke Pending, buat tiket survei.
 */
class ProspectModule extends ProspectBase
{
    public function key(): string { return 'prospects'; }
    public function menuRoutes(): array { return ['prospects.index']; }
    public function title(): string { return 'Calon Pelanggan'; }
    public function icon(): string { return 'fa-user-plus'; }

    /** Sama dengan ProspectCustomerController::index (menu PELANGGAN → reseller_id NULL). */
    public function query(User $user, Request $request): Builder
    {
        $q = self::baseQuery('pending')->with('reseller')->whereNull('reseller_id');
        $this->applySearch($q, $this->takeSearch($request));

        return $q;
    }

    public function searchable(): array { return ['name', 'whatsapp', 'email']; }

    public function formFields(): array
    {
        return $this->prospectFormFields(true);
    }

    public function routes(): array
    {
        return ['store' => 'prospects.store', 'update' => 'prospects.update', 'destroy' => 'prospects.destroy', 'show' => 'prospects.show'];
    }

    public function actions(): array
    {
        return [
            Action::make('approve', 'Approve')->route('prospects.approve')->icon('fa-check')->tone('success')
                ->fields([
                    Field::make('connection_type', 'Tipe Koneksi')->type('select')->required()
                        ->options(['pppoe' => 'PPPoE', 'static' => 'IP Static'])->default('pppoe'),
                    Field::make('rx_ack', 'Saya bertanggung jawab atas redaman area tinggi')->type('toggle')->default(false)
                        ->help('Wajib dicentang bila approve ditahan karena redaman pelanggan terdekat tinggi'),
                ]),
            Action::make('set-pending', 'Jadikan Pending')->route('prospects.set-pending')->icon('fa-user-clock')->tone('neutral')
                ->fields([Field::make('notes', 'Catatan Pending')->type('textarea')->max(500)]),
            Action::make('survey-ticket', 'Buat Tiket Survei')->route('prospects.survey-ticket')->icon('fa-clipboard-list')->tone('neutral')
                ->fields([Field::make('technician_ids', 'Teknisi')->type('multiselect')->options($this->technicianOptions())]),
        ];
    }
}
