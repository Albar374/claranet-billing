<?php

namespace App\AppModules\Pelanggan;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Models\DismantleTicket;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Tiket → Tiket Dismantle (CustomerDismantleController::dismantleTickets).
 * Default hanya tiket aktif (bukan done/cancelled), seperti web. Aksi: atur teknisi,
 * batalkan & hapus (bulk-action web).
 */
class DismantleTicketModule extends PelangganModule
{
    public const STATUS = [
        'pending' => 'Pending', 'in_progress' => 'Dalam Proses', 'taking' => 'Sedang Diambil',
        'pending_return' => 'Menunggu Serah Gudang', 'done' => 'Selesai', 'cancelled' => 'Dibatalkan',
    ];
    public const STATUS_TONE = ['pending' => 'warning', 'in_progress' => 'info', 'taking' => 'info', 'pending_return' => 'warning', 'done' => 'success', 'cancelled' => 'neutral'];

    public function key(): string { return 'dismantle-tickets'; }
    public function menuRoutes(): array { return ['customer-dismantles.tickets']; }
    public function title(): string { return 'Tiket Dismantle'; }
    public function icon(): string { return 'fa-truck-ramp-box'; }

    public function query(User $user, Request $request): Builder
    {
        $q = DismantleTicket::with(['dismantle.customer', 'technician']);
        // Tanpa filter status → sembunyikan selesai/batal (sama dengan web).
        if ($this->hidesByDefault($request, 'status')) {
            $q->whereNotIn('status', ['done', 'cancelled']);
        }
        if (($s = $this->takeSearch($request)) !== '') {
            $q->where(fn ($w) => $w->where('ticket_number', 'like', "%{$s}%")
                ->orWhereHas('dismantle.customer', fn ($c) => $c->where('name', 'like', "%{$s}%")));
        }

        return $q;
    }

    public function searchable(): array { return ['ticket_number', 'dismantle.customer.name']; }
    public function defaultSort(): array { return ['created_at', 'desc']; }

    public function filters(): array
    {
        // 'all' (kartu "Total Tiket" laporan dismantle) = semua status termasuk selesai/batal.
        return [Field::make('status', 'Status')->type('select')->options(self::STATUS + ['all' => 'Semua (termasuk selesai/batal)'])
            ->apply(fn ($q, $v) => $v === 'all' ? null : $q->where($q->qualifyColumn('status'), $v))];
    }

    public function row(Model $model): array
    {
        $c = $model->dismantle?->customer;
        return [
            'id'       => $model->id,
            'title'    => $model->ticket_number,
            'subtitle' => $c ? $c->name . ' (' . $c->customer_id . ')' : null,
            'badge'    => ['label' => self::STATUS[$model->status] ?? (string) $model->status, 'tone' => self::STATUS_TONE[$model->status] ?? 'neutral'],
            'meta'     => 'Teknisi: ' . self::names($model->technicians_list),
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('ticket_number', 'No. Tiket'),
            Field::make('customer', 'Pelanggan')->value(fn ($m) => $m->dismantle?->customer?->name),
            Field::make('status', 'Status')->type('select')->options(self::STATUS)->badge(self::STATUS_TONE),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('ticket_number', 'No. Tiket'),
            Field::make('customer', 'Pelanggan')->value(fn ($m) => self::customerLabel($m->dismantle?->customer)),
            Field::make('address', 'Alamat')->type('textarea')->value(fn ($m) => $m->dismantle?->customer?->address),
            Field::make('status', 'Status')->type('select')->options(self::STATUS)->badge(self::STATUS_TONE),
            Field::make('technicians', 'Teknisi')->value(fn ($m) => self::names($m->technicians_list)),
            Field::make('equipment', 'Daftar Alat')->type('textarea')->value(fn ($m) => collect($m->equipment_list ?? [])
                ->map(fn ($e) => ($e['name'] ?? '') . ' ×' . ($e['qty'] ?? 1) . (!empty($e['sn']) ? ' (SN ' . $e['sn'] . ')' : ''))->implode("\n") ?: null),
            Field::make('notes', 'Catatan')->type('textarea'),
            Field::make('pickup_at', 'Diambil')->type('datetime'),
            Field::make('pickup_notes', 'Catatan Pengambilan')->type('textarea'),
            Field::make('completed_at', 'Selesai')->type('datetime'),
            Field::make('created_at', 'Dibuat')->type('datetime'),
        ];
    }

    public function actions(): array
    {
        $active = fn ($m) => $m && !in_array($m->status, ['done', 'cancelled'], true);

        return [
            Action::make('assign', 'Atur Teknisi')->route('customer-dismantles.tickets.assign')->icon('fa-user-gear')->tone('primary')
                ->fields([
                    Field::make('technician_ids', 'Teknisi')->type('multiselect')->options($this->activeTechnicianOptions()),
                    Field::make('notes', 'Catatan')->type('textarea')->max(500),
                ])
                ->input(fn ($m, $data) => array_key_exists('technician_ids', $data) ? [] : ['technician_ids' => $m->technician_ids ?? []]),
            Action::make('cancel', 'Batalkan Tiket')->route('customer-dismantles.tickets.bulk-action')->icon('fa-ban')->tone('warning')
                ->visible($active)->params(fn () => [])
                ->input(fn ($m) => ['action' => 'cancel', 'ticket_ids' => [$m->id]])
                ->confirm('Batalkan tiket dismantle ini?'),
            Action::make('delete', 'Hapus Tiket')->route('customer-dismantles.tickets.bulk-action')->icon('fa-trash')->tone('danger')
                ->params(fn () => [])
                ->input(fn ($m) => ['action' => 'delete', 'ticket_ids' => [$m->id]])
                ->confirm('Hapus tiket dismantle ini?'),
        ];
    }
}
