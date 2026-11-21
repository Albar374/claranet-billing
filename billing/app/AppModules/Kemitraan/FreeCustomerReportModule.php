<?php

namespace App\AppModules\Kemitraan;

use App\AppModules\Field;
use App\AppModules\Pelanggan\CustomerModule;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Kemitraan → Laporan → Pelanggan Free (KemitraanController::freeCustomerReport). Pelanggan reseller
 * dengan paket harga 0, filter reseller, cari nama/ID/WhatsApp, urut nama. Hanya lihat.
 */
class FreeCustomerReportModule extends KemitraanModule
{
    public function key(): string { return 'kemitraan-free-customer-report'; }
    public function menuRoutes(): array { return ['kemitraan.free-customer-report']; }
    public function title(): string { return 'Pelanggan Free Reseller'; }
    public function icon(): string { return 'fa-gift'; }

    public function query(User $user, Request $request): Builder
    {
        return Customer::whereNotNull('reseller_id')
            ->whereHas('package', fn ($q) => $q->where('price', 0))
            ->with(['package:id,name,price', 'reseller:id,name', 'zone:id,name']);
    }

    public function searchable(): array { return ['name', 'customer_id', 'whatsapp']; }
    public function defaultSort(): array { return ['name', 'asc']; }
    public function sortable(): array { return ['name' => 'Nama', 'created_at' => 'Terbaru']; }

    public function filters(): array
    {
        return [$this->resellerFilter()];
    }

    public function row(Model $m): array
    {
        return [
            'id'       => $m->id,
            'title'    => $m->name,
            'subtitle' => trim($m->customer_id . ' · ' . ($m->package?->name ?? '-')),
            'badge'    => ['label' => CustomerModule::STATUS[$m->status] ?? (string) $m->status, 'tone' => CustomerModule::STATUS_TONE[$m->status] ?? 'neutral'],
            'meta'     => collect([$m->reseller?->name, $m->zone?->name])->filter()->implode(' · '),
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('customer_id', 'ID Pelanggan'),
            Field::make('name', 'Nama'),
            Field::make('reseller', 'Reseller')->value(fn ($m) => $m->reseller?->name),
            Field::make('package', 'Paket')->value(fn ($m) => $m->package?->name),
            Field::make('status', 'Status')->type('select')->options(CustomerModule::STATUS)->badge(CustomerModule::STATUS_TONE),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('customer_id', 'ID Pelanggan'),
            Field::make('name', 'Nama'),
            Field::make('whatsapp', 'WhatsApp')->type('phone'),
            Field::make('address', 'Alamat')->type('textarea'),
            Field::make('reseller', 'Reseller')->value(fn ($m) => $m->reseller?->name),
            Field::make('package', 'Paket')->value(fn ($m) => $m->package?->name),
            Field::make('zone', 'Zona')->value(fn ($m) => $m->zone?->name),
            Field::make('status', 'Status')->type('select')->options(CustomerModule::STATUS)->badge(CustomerModule::STATUS_TONE),
            Field::make('join_date', 'Tanggal Bergabung')->type('date'),
        ];
    }

    /** + rekap jumlah pelanggan free per reseller (kartu rekap web). */
    public function detail(Model $m): array
    {
        $base = Customer::whereNotNull('reseller_id')->where('reseller_id', $m->reseller_id)->whereHas('package', fn ($q) => $q->where('price', 0));
        return ['fields' => $this->resolveFields($this->detailFields(), $m), 'sections' => [['title' => 'Rekap ' . ($m->reseller?->name ?? 'Reseller'), 'fields' => [
            self::line('Total pelanggan free', (clone $base)->count()),
            self::line('Aktif', (clone $base)->where('status', 'active')->count()),
        ]]]];
    }
}
