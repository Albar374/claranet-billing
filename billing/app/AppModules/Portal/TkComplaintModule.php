<?php

namespace App\AppModules\Portal;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Models\InventoryCategory;
use App\Models\InventoryTransaction;
use App\Models\RepairType;
use App\Models\TicketManualItem;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Teknisi → Tiket Gangguan (complaintTickets: gangguan, belum ditutup).
 * Aksi = form ticket-show gangguan: progress, jenis perbaikan, foto data lapangan pelanggan,
 * ODP pelanggan, barang dari stok, barang manual, ganti perangkat, tandai selesai.
 */
class TkComplaintModule extends TeknisiTicketBase
{
    public function key(): string { return 'tk-complaint'; }
    public function menuRoutes(): array { return ['teknisi.tickets.complaint']; }
    public function title(): string { return 'Tiket Gangguan'; }
    public function icon(): string { return 'fa-triangle-exclamation'; }
    protected function ticketType(): string { return 'gangguan'; }

    public function query(User $user, Request $request): Builder
    {
        return parent::query($user, $request)->with(['repairTypes', 'customer.odp']);
    }

    public function detailFields(): array
    {
        $fields = parent::detailFields();
        array_splice($fields, 4, 0, [
            Field::make('complaint_type', 'Jenis Gangguan')->value(fn ($m) => $m->complaintType?->name),
            Field::make('repair_types', 'Jenis Perbaikan')->value(fn ($m) => self::names($m->repairTypes)),
            Field::make('odp', 'ODP Pelanggan')->value(fn ($m) => $m->customer?->odp?->name),
            Field::make('customer_photo_speedtest', 'Foto Speedtest Pelanggan')->type('image')->value(fn ($m) => self::photo($m->customer?->photo_speedtest)),
            Field::make('customer_photo_fo_power', 'Foto Power FO Pelanggan')->type('image')->value(fn ($m) => self::photo($m->customer?->photo_fo_power)),
        ]);
        return $fields;
    }

    public function detail(Model $model): array
    {
        $out = parent::detail($model);
        $manual = TicketManualItem::on($model->getConnectionName())->where('ticket_id', $model->id)->orderBy('id')->get();
        $out['sections'][] = ['title' => 'Barang Terpasang Manual', 'fields' => $manual->map(fn ($i) => self::line(
            $i->name . ' × ' . $i->quantity, $i->sn, collect([$i->category, $i->sn ? 'SN ' . $i->sn : null])->filter()->implode(' · ') ?: '-'
        ))->values()->all()];
        $out['sections'][] = ['title' => 'Perangkat di Pelanggan', 'fields' => $this->customerDevices($model)->map(fn ($t) => self::line(
            ($t->item?->name ?? '-') . ' × ' . $t->quantity, $t->sn, ($t->sn ? 'SN ' . $t->sn . ' · ' : '') . Field::formatDate($t->created_at)
        ))->values()->all()];
        return $out;
    }

    /** Perangkat yang dipegang pelanggan (out ke customer, belum returned) — showTicket. */
    protected function customerDevices(?Model $ticket)
    {
        if (!$ticket?->customer_id) return collect();
        return InventoryTransaction::with('item.category')->where('type', 'out')
            ->where('related_type', \App\Models\Customer::class)->where('related_id', $ticket->customer_id)
            ->whereNull('returned_at')->latest()->get();
    }

    private static function repairOptions(): \Closure
    {
        return fn () => RepairType::active()->orderBy('name')->pluck('name', 'id')->all();
    }

    public function actions(): array
    {
        return [
            $this->startAction(),
            $this->progressAction(),
            Action::make('repair-type', 'Jenis Perbaikan')->route('teknisi.tickets.repair-type')->icon('fa-wrench')
                ->visible(fn ($m) => self::isOpen($m))
                ->fields($this->prefill([
                    Field::make('repair_type_ids', 'Jenis Perbaikan')->type('multiselect')->options(self::repairOptions())
                        ->value(fn ($m) => $m->repairTypes->pluck('id')->all()),
                ])),
            Action::make('customer-photos', 'Foto Data Lapangan')->route('teknisi.tickets.customer-photos')->icon('fa-camera')
                ->visible(fn ($m) => self::isOpen($m) && $m->customer_id)
                ->fields([
                    Field::make('photo_speedtest', 'Foto Speedtest')->type('image')->help('Maks 10 MB'),
                    Field::make('photo_fo_power', 'Foto Power FO')->type('image')->help('Maks 10 MB'),
                ]),
            $this->setOdpAction()->visible(fn ($m) => self::isOpen($m) && $m->customer_id),
            $this->itemsAction(),
            Action::make('manual-items', 'Barang Manual')->route('teknisi.tickets.manual-items')->icon('fa-pen-to-square')
                ->visible(fn ($m) => self::isOpen($m) && !in_array($m->status, ['closed', 'done', 'selesai'], true))
                ->fields([
                    Field::make('name', 'Nama Barang')->required()->max(150),
                    Field::make('category', 'Jenis')->type('select')
                        ->options(fn () => $this->categoryOptions('name')),
                    Field::make('qty', 'Jumlah')->type('number')->required()->min(1)->max(9999)->default(1),
                    Field::make('sn', 'Serial Number')->max(150)->help('Hanya untuk jenis ONT'),
                ])
                ->input(fn ($m, $d) => ['items' => [['name' => $d['name'] ?? null, 'category' => $d['category'] ?? null, 'qty' => $d['qty'] ?? null, 'sn' => $d['sn'] ?? null]]]),
            Action::make('device-swap', 'Ganti Perangkat')->route('teknisi.tickets.device-swap')->icon('fa-right-left')
                ->visible(fn ($m) => self::isOpen($m) && $m->customer_id)
                ->fields([
                    Field::make('repair_type_id', 'Jenis Perbaikan')->type('select')->required()->options(self::repairOptions()),
                    Field::make('old_device_trx_id', 'Perangkat Lama')->type('select')->required()
                        ->options(fn () => $this->customerDevices($this->contextModel())
                            ->map(fn ($t) => ['value' => $t->id, 'label' => ($t->item?->name ?? '-') . ($t->sn ? ' · SN ' . $t->sn : '')])->values()->all()),
                    Field::make('old_device_status', 'Status Perangkat Lama')->type('select')->required()->default('check')
                        ->options(['check' => 'Perlu Dicek', 'damaged' => 'Rusak']),
                    self::holdingField('new_device_id', 'Perangkat Baru (Stok Saya)'),
                    Field::make('new_device_sn', 'SN Perangkat Baru')->max(200)->help('Wajib untuk ONT, satu SN'),
                    Field::make('notes', 'Catatan')->type('textarea')->max(500),
                ])
                ->input(fn () => ['new_device_qty' => 1]),
            $this->closeAction(),
        ];
    }
}
