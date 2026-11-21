<?php

namespace App\AppModules\Portal;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Models\DismantleTicket;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Teknisi → Tiket Dismantle (dismantleTickets): tiket milik teknisi (technician_id / technician_ids).
 * Default = tiket aktif (pending/in_progress/taking/pending_return); filter "Selesai" = riwayat selesai.
 * Aksi (sama tombol web): ambil alat → masuk stok saya / kembalikan ke gudang.
 */
class TkDismantleModule extends TeknisiBase
{
    public const STATUS = ['pending' => 'Pending', 'in_progress' => 'Dalam Proses', 'taking' => 'Sedang Diambil',
        'pending_return' => 'Menunggu Serah Gudang', 'done' => 'Selesai', 'cancelled' => 'Dibatalkan'];
    public const STATUS_TONE = ['pending' => 'warning', 'in_progress' => 'info', 'taking' => 'info',
        'pending_return' => 'warning', 'done' => 'success', 'cancelled' => 'neutral'];
    private const ACTIVE = ['pending', 'in_progress', 'taking', 'pending_return'];

    public function key(): string { return 'tk-dismantle'; }
    public function menuRoutes(): array { return ['teknisi.tickets.dismantle']; }
    public function title(): string { return 'Tiket Dismantle'; }
    public function icon(): string { return 'fa-truck-ramp-box'; }

    public function query(User $user, Request $request): Builder
    {
        $q = DismantleTicket::with(['dismantle.customer.package'])
            ->where(fn ($w) => $w->where('technician_id', $user->id)->orWhereJsonContains('technician_ids', $user->id));
        if ($this->isListing($request)) {
            $this->filterValue($request, 'view') === 'done' ? $q->where('status', 'done') : $q->whereIn('status', self::ACTIVE);
        }
        return $q;
    }

    public function searchable(): array { return ['ticket_number', 'dismantle.customer.name']; }
    public function defaultSort(): array { return ['created_at', 'desc']; }
    public function sortable(): array { return ['created_at' => 'Terbaru', 'completed_at' => 'Tanggal selesai']; }

    public function filters(): array
    {
        return [self::readFilter(Field::make('view', 'Tampilkan')->type('select')->options(['active' => 'Aktif', 'done' => 'Selesai'])->default('active'))];
    }

    public function row(Model $model): array
    {
        $c = $model->dismantle?->customer;
        return [
            'id'       => $model->id,
            'title'    => $model->ticket_number . ' · ' . ($c?->name ?? '-'),
            'subtitle' => $c?->address,
            'badge'    => self::badgeOf(self::STATUS, self::STATUS_TONE, $model->status),
            'meta'     => collect([$c?->customer_id, Field::formatDate($model->created_at)])->filter()->implode(' · '),
        ];
    }

    public function detailFields(): array
    {
        $c = fn ($m) => $m->dismantle?->customer;
        return [
            Field::make('ticket_number', 'No. Tiket'),
            Field::make('status', 'Status')->type('select')->options(self::STATUS)->badge(self::STATUS_TONE),
            Field::make('customer', 'Pelanggan')->value(fn ($m) => $c($m) ? $c($m)->name . ' (' . $c($m)->customer_id . ')' : null),
            Field::make('customer_phone', 'WhatsApp')->type('phone')->value(fn ($m) => $c($m)?->whatsapp),
            Field::make('customer_address', 'Alamat')->type('textarea')->value(fn ($m) => $c($m)?->address),
            Field::make('customer_location', 'Lokasi')->type('location')->value(fn ($m) => self::latLng($c($m)?->latitude, $c($m)?->longitude)),
            Field::make('package', 'Paket')->value(fn ($m) => $c($m)?->package?->name),
            Field::make('technicians', 'Teknisi')->value(fn ($m) => self::names($m->technicians_list)),
            Field::make('equipment', 'Daftar Alat')->type('textarea')->value(fn ($m) => collect($m->equipment_list ?? [])
                ->map(fn ($e) => is_array($e) ? collect($e)->filter(fn ($v) => is_scalar($v) && $v !== '')->implode(' · ') : (string) $e)->filter()->implode("\n") ?: null),
            Field::make('pickup_action', 'Tindakan')->type('select')->options(['stok_saya' => 'Masuk Stok Saya', 'kembalikan_gudang' => 'Kembalikan ke Gudang']),
            Field::make('pickup_notes', 'Catatan Pengambilan')->type('textarea'),
            Field::make('notes', 'Catatan')->type('textarea'),
            Field::make('created_at', 'Dibuat')->type('datetime'),
            Field::make('pickup_at', 'Diambil')->type('datetime'),
            Field::make('completed_at', 'Selesai')->type('datetime'),
        ];
    }

    public function actions(): array
    {
        $notes = [Field::make('pickup_notes', 'Catatan')->type('textarea')->max(500)->placeholder('Kondisi alat, lokasi, dll...')];
        return [
            Action::make('pickup', 'Ambil Alat')->route('teknisi.tickets.dismantle.pickup')->icon('fa-hand')
                ->visible(fn ($m) => $m->status === 'in_progress')->confirm('Mulai proses pengambilan alat?'),
            Action::make('stok', 'Masuk Stok Saya')->route('teknisi.tickets.dismantle.stok')->icon('fa-box')->tone('success')
                ->visible(fn ($m) => $m->status === 'taking')->fields($notes),
            Action::make('return', 'Kembalikan ke Gudang')->route('teknisi.tickets.dismantle.return')->icon('fa-warehouse')
                ->visible(fn ($m) => $m->status === 'taking')->fields($notes),
        ];
    }
}
