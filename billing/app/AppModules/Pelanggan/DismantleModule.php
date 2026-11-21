<?php

namespace App\AppModules\Pelanggan;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Models\CustomerDismantle;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Pelanggan → Pelanggan Dismantle (CustomerDismantleController::index).
 * Aksi: ambil alat (buat tiket dismantle), batalkan permintaan, hapus data, sinkronkan.
 * Catatan: halaman web menjalankan autoSync() saat dibuka — di aplikasi tersedia aksi global "Sinkronkan".
 */
class DismantleModule extends PelangganModule
{
    public const REASON = ['overdue' => 'Jatuh Tempo', 'permanently_off' => 'Off Permanen'];
    public const EQUIP = ['not_taken' => 'Belum Diambil', 'in_progress' => 'Sedang Diproses', 'taken' => 'Sudah Diambil'];
    public const EQUIP_TONE = ['not_taken' => 'neutral', 'in_progress' => 'info', 'taken' => 'success'];

    public function key(): string { return 'customer-dismantles'; }
    public function menuRoutes(): array { return ['customer-dismantles.index']; }
    public function title(): string { return 'Pelanggan Dismantle'; }
    public function icon(): string { return 'fa-user-slash'; }

    public function query(User $user, Request $request): Builder
    {
        $q = CustomerDismantle::with(['customer.package', 'tickets.technician']);
        if (($s = $this->takeSearch($request)) !== '') {
            $q->whereHas('customer', fn ($c) => $c->where(fn ($w) => $w->where('name', 'like', "%{$s}%")
                ->orWhere('whatsapp', 'like', "%{$s}%")->orWhere('customer_id', 'like', "%{$s}%")));
        }

        return $q;
    }

    public function searchable(): array { return ['customer.name', 'customer.customer_id', 'customer.whatsapp']; }
    public function defaultSort(): array { return ['created_at', 'desc']; }
    public function sortable(): array { return ['created_at' => 'Terbaru', 'total_arrears' => 'Tunggakan']; }

    public function filters(): array
    {
        return [
            Field::make('reason', 'Alasan')->type('select')->options(self::REASON),
            Field::make('equipment_status', 'Status Alat')->type('select')->options(self::EQUIP),
        ];
    }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => $model->customer?->name ?? '(pelanggan terhapus)',
            'subtitle' => trim(($model->customer?->customer_id ?? '') . ' · ' . (self::REASON[$model->reason] ?? $model->reason), ' ·'),
            'badge'    => ['label' => self::EQUIP[$model->equipment_status] ?? (string) $model->equipment_status, 'tone' => self::EQUIP_TONE[$model->equipment_status] ?? 'neutral'],
            'meta'     => 'Tunggakan ' . Field::formatMoney($model->total_arrears),
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('customer', 'Pelanggan')->value(fn ($m) => $m->customer?->name),
            Field::make('reason', 'Alasan')->type('select')->options(self::REASON),
            Field::make('total_arrears', 'Tunggakan')->money(),
            Field::make('equipment_status', 'Status Alat')->type('select')->options(self::EQUIP)->badge(self::EQUIP_TONE),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('customer', 'Pelanggan')->value(fn ($m) => self::customerLabel($m->customer)),
            Field::make('whatsapp', 'WhatsApp')->type('phone')->value(fn ($m) => $m->customer?->whatsapp),
            Field::make('address', 'Alamat')->type('textarea')->value(fn ($m) => $m->customer?->address),
            Field::make('package', 'Paket')->value(fn ($m) => $m->customer?->package?->name),
            Field::make('reason', 'Alasan')->type('select')->options(self::REASON),
            Field::make('total_arrears', 'Total Tunggakan')->money(),
            Field::make('equipment_status', 'Status Alat')->type('select')->options(self::EQUIP)->badge(self::EQUIP_TONE),
            Field::make('notes', 'Catatan')->type('textarea'),
            Field::make('requested_at', 'Diminta')->type('datetime'),
            Field::make('taken_at', 'Diambil')->type('datetime'),
            Field::make('created_at', 'Masuk Daftar')->type('datetime'),
        ];
    }

    public function detail(Model $model): array
    {
        return parent::detail($model) + ['sections' => [
            ['title' => 'Tiket Dismantle', 'fields' => $model->tickets->map(fn ($t) => self::line(
                $t->ticket_number, $t->status, $t->status_label . ' · ' . ($t->technician?->name ?? 'Tanpa teknisi')
            ))->values()->all()],
        ]];
    }

    /** Hapus data dismantle = route web customer-dismantles.remove (DELETE). */
    public function routes(): array
    {
        return ['destroy' => 'customer-dismantles.remove'];
    }

    public function actions(): array
    {
        return [
            Action::make('take', 'Ambil Alat')->route('customer-dismantles.take')->icon('fa-truck-ramp-box')->tone('primary')
                ->visible(fn ($m) => $m && $m->equipment_status === 'not_taken')
                ->fields([
                    Field::make('technician_ids', 'Teknisi')->type('multiselect')->options($this->activeTechnicianOptions()),
                    Field::make('equipment_list', 'Daftar Alat')->type('textarea')
                        ->help('Satu alat per baris: nama;jumlah;SN (jumlah & SN opsional), mis. "ONT ZTE;1;ZTEG123"')
                        ->toInput(fn ($v) => self::parseEquipment((string) $v)),
                    Field::make('notes', 'Catatan')->type('textarea')->max(500),
                ]),
            Action::make('cancel', 'Batalkan Permintaan')->route('customer-dismantles.cancel')->icon('fa-xmark')->tone('warning')
                ->visible(fn ($m) => $m && $m->equipment_status === 'in_progress')
                ->confirm('Batalkan permintaan pengambilan alat?'),
            Action::make('sync', 'Sinkronkan')->route('customer-dismantles.sync')->icon('fa-rotate')->tone('neutral')->global()
                ->confirm('Sinkronkan daftar dismantle (tunggakan > 2 bulan & off permanen)?'),
        ];
    }

    /** "nama;qty;sn" per baris → equipment_list[] web ({name, qty, sn}). */
    public static function parseEquipment(string $text): array
    {
        $out = [];
        foreach (preg_split('/\r\n|\r|\n/', $text) as $line) {
            $parts = array_map('trim', explode(';', $line));
            if (($parts[0] ?? '') === '') continue;
            $out[] = ['name' => $parts[0], 'qty' => (int) (($parts[1] ?? '') !== '' ? $parts[1] : 1), 'sn' => $parts[2] ?? ''];
        }
        return $out;
    }
}
