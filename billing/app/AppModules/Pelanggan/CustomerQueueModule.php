<?php

namespace App\AppModules\Pelanggan;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Models\User;
use App\Models\Vlan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Pelanggan → Antrian Pelanggan Baru (ProspectCustomerController::queue, status 'approved').
 * Ubah lewat customer-queue.update (form queue-edit), aksi buat tiket pemasangan, pindah ke
 * Pending, hapus dari antrian (bulk-delete web). "Aktivasi" (lanjut ke form tambah pelanggan
 * via session) tetap di web.
 */
class CustomerQueueModule extends ProspectBase
{
    public function key(): string { return 'customer-queue'; }
    public function menuRoutes(): array { return ['customer-queue.index']; }
    public function title(): string { return 'Antrian Pelanggan Baru'; }
    public function icon(): string { return 'fa-clock'; }

    /** Sama dengan ProspectCustomerController::queue (prospek ISP, urut approved_at). */
    public function query(User $user, Request $request): Builder
    {
        $q = ProspectBase::baseQuery('approved')->with(['approvedBy', 'reseller'])->whereNull('reseller_id');
        $this->applySearch($q, $this->takeSearch($request), false);

        return $q;
    }

    public function searchable(): array { return ['name', 'whatsapp']; }
    public function defaultSort(): array { return ['approved_at', 'asc']; }
    public function sortable(): array { return ['approved_at' => 'Waktu approve', 'name' => 'Nama', 'created_at' => 'Tanggal dibuat']; }

    /** Input sama dengan prospects/queue-edit.blade.php. */
    public function formFields(): array
    {
        $keep = ['name', 'email', 'whatsapp', 'id_card', 'sales_id', 'sales_name', 'id_card_photo', 'house_photo',
            'address', 'package_id', 'zone_id', 'notes', 'latitude', 'longitude'];
        $fields = array_filter($this->prospectFormFields(false), fn ($f) => in_array($f->key(), $keep, true));

        return array_values(array_map(fn ($f) => $f->on('edit'), $fields));
    }

    public function routes(): array
    {
        return ['update' => 'customer-queue.update'];
    }

    public function actions(): array
    {
        return [
            Action::make('installation-ticket', 'Buat Tiket Pemasangan')->route('prospects.installation-ticket')->icon('fa-screwdriver-wrench')->tone('primary')
                ->fields([
                    Field::make('technician_ids', 'Teknisi')->type('multiselect')->required()->options($this->technicianOptions()),
                    Field::make('pppoe_username', 'PPPoE Username')->max(100)->help('Kosong = pakai/generate otomatis'),
                    Field::make('pppoe_password', 'PPPoE Password')->max(100),
                    Field::make('vlan', 'VLAN')->type('select')
                        ->options(fn () => Vlan::whereNull('reseller_id')->orderBy('vlan_id')->get(['vlan_id', 'name'])
                            ->mapWithKeys(fn ($v) => [$v->vlan_id => $v->vlan_id . ($v->name ? ' — ' . $v->name : '')])->all()),
                    Field::make('use_radius', 'Pakai RADIUS')->type('toggle')->default(false),
                ]),
            Action::make('set-pending', 'Jadikan Pending')->route('prospects.set-pending')->icon('fa-user-clock')->tone('neutral')
                ->fields([Field::make('notes', 'Catatan Pending')->type('textarea')->max(500)]),
            // Web hanya punya hapus massal untuk antrian.
            Action::make('delete', 'Hapus dari Antrian')->route('customer-queue.bulk-delete')->icon('fa-trash')->tone('danger')
                ->params(fn () => [])
                ->input(fn ($m) => ['ids' => [$m->id]])
                ->confirm('Hapus data ini dari antrian pelanggan baru?'),
        ];
    }
}
