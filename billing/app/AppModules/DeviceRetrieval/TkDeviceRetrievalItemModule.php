<?php

namespace App\AppModules\DeviceRetrieval;

use App\AppModules\Action;
use App\AppModules\Field;
use App\AppModules\Portal\TeknisiBase;
use App\Models\DismantleTicket;
use App\Models\User;
use App\Support\Features\DeviceRetrieval\DeviceRetrieval;
use App\Support\Features\DeviceRetrieval\DeviceRetrievalItem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Portal teknisi → "Tarik Perangkat" (menu teknisi.device-retrieval.index): satu baris = satu perangkat dari tugas tarik
 * yang ditugaskan ke teknisi. Aksi "Catat Hasil" (kembali baik / rusak / hilang / pelanggan menolak, foto kamera, catatan)
 * → route web teknisi.device-retrieval.items.update (WebProxy). Default = perangkat belum dicatat pada tugas berjalan.
 * Disembunyikan saat device_retrieval_enabled = 0.
 */
class TkDeviceRetrievalItemModule extends TeknisiBase
{
    public function key(): string { return 'tk-tarik-perangkat'; }
    public function title(): string { return 'Tarik Perangkat'; }
    public function icon(): string { return 'fa-truck-ramp-box'; }
    public function menuRoutes(): array { return ['teknisi.device-retrieval.index']; }

    public function canView(User $user): bool
    {
        return DeviceRetrieval::enabled() && parent::canView($user);
    }

    public function query(User $user, Request $request): Builder
    {
        $tickets = DeviceRetrieval::scopeAssigned(DismantleTicket::query(), $user)->where('status', '!=', 'cancelled')->select('id');
        $q = DeviceRetrievalItem::query()->with(['customer:id,name,customer_id,address,whatsapp,latitude,longitude', 'ticket:id,ticket_number,status'])
            ->whereIn('dismantle_ticket_id', $tickets);
        if ($this->isListing($request) && $this->filterValue($request, 'view') !== 'done') {
            $q->whereNull('outcome');
        } elseif ($this->isListing($request)) {
            $q->whereNotNull('outcome');
        }
        return $q;
    }

    public function searchable(): array { return ['name', 'sn', 'customer.name', 'ticket.ticket_number']; }
    public function defaultSort(): array { return ['created_at', 'asc']; }
    public function sortable(): array { return ['created_at' => 'Tugas terlama', 'processed_at' => 'Tanggal dicatat']; }

    public function filters(): array
    {
        return [self::readFilter(Field::make('view', 'Tampilkan')->type('select')
            ->options(['pending' => 'Belum dicatat', 'done' => 'Sudah dicatat'])->default('pending'))];
    }

    public function row(Model $m): array
    {
        /** @var DeviceRetrievalItem $m */
        $tone = $m->outcome ? (DeviceRetrieval::OUTCOME_TONE[$m->outcome] ?? 'neutral') : 'warning';
        return [
            'id'       => $m->id,
            'title'    => $m->name . ($m->qty > 1 ? ' × ' . $m->qty : '') . ' · ' . ($m->customer?->name ?? '-'),
            'subtitle' => $m->customer?->address,
            'badge'    => ['label' => $m->outcomeLabel(), 'tone' => $tone],
            'meta'     => collect([$m->ticket?->ticket_number, $m->sn ? 'SN ' . $m->sn : null, $m->ageDays() . ' hari'])->filter()->implode(' · '),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('name', 'Perangkat'),
            Field::make('sn', 'SN'),
            Field::make('qty', 'Jumlah'),
            Field::make('outcome_label', 'Hasil')->value(fn ($m) => $m->outcomeLabel()),
            Field::make('ticket_number', 'No. Tiket')->value(fn ($m) => $m->ticket?->ticket_number),
            Field::make('customer', 'Pelanggan')->value(fn ($m) => $m->customer ? $m->customer->name . ' (' . $m->customer->customer_id . ')' : null),
            Field::make('customer_phone', 'WhatsApp')->type('phone')->value(fn ($m) => $m->customer?->whatsapp),
            Field::make('customer_address', 'Alamat')->type('textarea')->value(fn ($m) => $m->customer?->address),
            Field::make('customer_location', 'Lokasi')->type('location')->value(fn ($m) => self::latLng($m->customer?->latitude, $m->customer?->longitude)),
            Field::make('notes', 'Catatan')->type('textarea'),
            Field::make('stock_note', 'Stok'),
            Field::make('photo_url', 'Foto')->type('image')->value(fn ($m) => $m->photoUrl()),
            Field::make('created_at', 'Tugas Dibuat')->type('datetime'),
            Field::make('processed_at', 'Dicatat')->type('datetime'),
        ];
    }

    public function actions(): array
    {
        return [
            Action::make('catat', 'Catat Hasil')->route('teknisi.device-retrieval.items.update')->icon('fa-pen-to-square')->tone('primary')
                ->visible(fn ($m) => $m && $m->outcome === null && $m->ticket && $m->ticket->status !== 'cancelled')
                ->confirm('Simpan hasil perangkat ini? Hasil tidak bisa diubah setelah disimpan.')
                ->fields([
                    Field::make('outcome', 'Hasil')->type('select')->required()->options(DeviceRetrieval::OUTCOMES)->default('returned_good'),
                    Field::make('photo', 'Foto')->type('image')->help('Opsional · maks 5 MB'),
                    Field::make('notes', 'Catatan')->type('textarea')->max(500)->placeholder('Kondisi perangkat, alasan, dll.'),
                ]),
        ];
    }
}
