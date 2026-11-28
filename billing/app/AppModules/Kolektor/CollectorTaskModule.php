<?php

namespace App\AppModules\Kolektor;

use App\AppModules\Action;
use App\AppModules\AppModule;
use App\AppModules\Field;
use App\Models\User;
use App\Models\Zone;
use App\Support\Features\Collector\Collector;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Tagih Lapangan → tab "Tagihan" (menu web collector.tasks): invoice belum lunas pelanggan yang ditugaskan ke
 * kolektor yang login (Collector::tasks — tidak pernah pelanggan kolektor lain). Aksi "Terima Tunai" &
 * "Catat Kunjungan" diteruskan ke route web collector.tasks.pay.store / collector.tasks.visit.store (WebProxy),
 * jadi aturan bayar (InvoiceService::pay, kwitansi WA, cek penugasan) identik dengan web.
 */
class CollectorTaskModule extends AppModule
{
    public function key(): string { return 'tagih-lapangan'; }
    public function title(): string { return 'Tagih Lapangan'; }
    public function icon(): string { return 'fa-hand-holding-dollar'; }
    public function tabLabel(): ?string { return 'Tagihan'; }
    public function menuRoutes(): array { return ['collector.tasks']; }
    public function permission(): string { return 'collector.tasks'; }

    public function canView(User $user): bool
    {
        return Collector::enabled() && parent::canView($user);
    }

    public function query(User $user, Request $request): Builder
    {
        return Collector::tasks((int) $user->id);
    }

    public function defaultSort(): array { return ['zone_name', 'asc']; }

    public function sortable(): array
    {
        return ['zone_name' => 'Area', 'customer_address' => 'Alamat', 'due_date' => 'Jatuh Tempo', 'total_amount' => 'Nominal'];
    }

    public function searchable(): array
    {
        return ['invoice_number', 'customer.name', 'customer.customer_id', 'customer.address', 'customer.installation_address'];
    }

    public function filters(): array
    {
        return [
            Field::make('status', 'Status')->type('select')
                ->options(['overdue' => 'Lewat jatuh tempo', 'unpaid' => 'Belum bayar', 'partial' => 'Bayar sebagian', 'promise' => 'Ada janji bayar'])
                ->apply(function ($q, $v) {
                    if ($v === 'overdue') {
                        $q->where(fn ($w) => $w->where('invoices.status', 'overdue')->orWhereDate('invoices.due_date', '<', now()->toDateString()));
                    } elseif ($v === 'promise') {
                        $q->whereExists(fn ($s) => $s->selectRaw('1')->from('collector_visits')
                            ->whereColumn('collector_visits.invoice_id', 'invoices.id')->where('collector_visits.outcome', 'promise'));
                    } elseif (in_array($v, ['unpaid', 'partial'], true)) {
                        $q->where('invoices.status', $v);
                    }
                }),
            Field::make('zone_id', 'Area')->type('select')
                ->options(fn () => $this->zoneOptions())
                ->apply(fn ($q, $v) => $q->whereHas('customer', fn ($c) => $c->where('zone_id', (int) $v))),
        ];
    }

    private function zoneOptions(): array
    {
        if (!$this->user || !Collector::ready()) return [];
        $ids = Collector::customers((int) $this->user->id)->whereNotNull('zone_id')->distinct()->pluck('zone_id');
        return Zone::whereIn('id', $ids)->orderBy('name')->pluck('name', 'id')->all();
    }

    public function listSummary(Builder $q, User $user): array
    {
        $row = Collector::aggregateBase($q)
            ->selectRaw('COUNT(*) as n, COALESCE(SUM(invoices.total_amount - invoices.paid_amount), 0) as s')->first();
        [, $held] = Collector::heldCash((int) $user->id);
        return [
            ['label' => 'Tagihan', 'value' => (int) ($row->n ?? 0), 'type' => 'number'],
            ['label' => 'Sisa Tagihan', 'value' => (float) ($row->s ?? 0), 'type' => 'money', 'tone' => 'danger'],
            ['label' => 'Belum Disetor', 'value' => $held, 'type' => 'money', 'tone' => 'success'],
        ];
    }

    public function row(Model $m): array
    {
        $c = $m->customer;
        $badge = match (true) {
            $m->last_outcome === 'promise' && $m->last_promise_date => ['label' => 'Janji ' . date('d/m', strtotime((string) $m->last_promise_date)), 'tone' => 'warning'],
            Collector::isOverdue($m) => ['label' => 'Lewat tempo', 'tone' => 'danger'],
            $m->status === 'partial' => ['label' => 'Sebagian', 'tone' => 'warning'],
            default => ['label' => 'Belum bayar', 'tone' => 'neutral'],
        };
        return [
            'id'       => $m->id,
            'title'    => $c?->name ?? ('Pelanggan #' . $m->customer_id),
            'subtitle' => trim(($m->customer_address ?: '-') . ($m->zone_name ? ' · ' . $m->zone_name : '')),
            'badge'    => $badge,
            'meta'     => Field::formatMoney(Collector::remaining($m)) . ' · ' . $m->invoice_number
                . ($m->due_date ? ' · tempo ' . $m->due_date->format('d/m') : ''),
        ];
    }

    public function listFields(): array
    {
        return [
            Field::make('customer', 'Pelanggan')->value(fn ($m) => $m->customer?->name),
            Field::make('zone_name', 'Area'),
            Field::make('due_date', 'Jatuh Tempo')->type('date'),
            Field::make('remaining', 'Sisa')->type('money')->value(fn ($m) => Collector::remaining($m)),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('customer', 'Pelanggan')->value(fn ($m) => $m->customer?->name),
            Field::make('customer_code', 'ID Pelanggan')->value(fn ($m) => $m->customer?->customer_id),
            Field::make('customer_address', 'Alamat')->type('textarea'),
            Field::make('zone_name', 'Area'),
            Field::make('phone', 'WhatsApp')->type('phone')->value(fn ($m) => $m->customer?->whatsapp),
            Field::make('maps', 'Peta Lokasi')->type('url')->value(fn ($m) => $m->customer?->maps_share_url),
            Field::make('invoice_number', 'No. Invoice'),
            Field::make('period', 'Periode')->value(fn ($m) => ($m->period_start?->format('d/m/Y') ?? '-') . ' – ' . ($m->period_end?->format('d/m/Y') ?? '-')),
            Field::make('due_date', 'Jatuh Tempo')->type('date'),
            Field::make('total_amount', 'Total Tagihan')->type('money'),
            Field::make('paid_amount', 'Sudah Dibayar')->type('money'),
            Field::make('remaining', 'Sisa Tagihan')->type('money')->value(fn ($m) => Collector::remaining($m)),
            Field::make('last_outcome', 'Kunjungan Terakhir')->value(fn ($m) => $m->last_outcome
                ? (Collector::OUTCOMES[$m->last_outcome] ?? $m->last_outcome) . ($m->last_promise_date ? ' (' . date('d/m/Y', strtotime((string) $m->last_promise_date)) . ')' : '')
                : '-'),
        ];
    }

    /** "lat,lng" | {lat,lng} | [lat,lng] dari aplikasi → input latitude/longitude web (kosong bila tidak valid). */
    public static function locationInput(mixed $v): array
    {
        if (is_array($v)) {
            $lat = $v['lat'] ?? $v['latitude'] ?? $v[0] ?? null;
            $lng = $v['lng'] ?? $v['lon'] ?? $v['longitude'] ?? $v[1] ?? null;
        } else {
            $parts = array_map('trim', explode(',', (string) $v));
            $lat = $parts[0] ?? null;
            $lng = $parts[1] ?? null;
        }
        return is_numeric($lat) && is_numeric($lng) ? ['latitude' => (float) $lat, 'longitude' => (float) $lng] : [];
    }

    private static function locationField(): Field
    {
        return Field::make('location', 'Lokasi Kunjungan')->type('location')->input('location_raw')
            ->help('Opsional — ambil dari GPS');
    }

    public function actions(): array
    {
        $partial = Collector::allowPartial();
        return [
            Action::make('bayar', 'Terima Tunai')->route('collector.tasks.pay.store')->icon('fa-money-bill-wave')->tone('success')
                ->visible(fn ($m) => $m && in_array($m->status, Collector::PAYABLE, true))
                ->fields([
                    Field::make('amount', 'Jumlah Diterima')->type('money')->required()->min(1)
                        ->readonly(!$partial)
                        ->help($partial ? 'Boleh kurang dari sisa tagihan (bayar sebagian)' : 'Harus lunas sesuai sisa tagihan'),
                    Field::make('note', 'Catatan')->max(200)->placeholder('Opsional'),
                    self::locationField(),
                ])
                ->fieldValues(fn ($m) => ['amount' => Collector::remaining($m)])
                // Nominal readonly (tidak dikirim aplikasi) → selalu sisa tagihan saat ini.
                ->input(fn ($m, array $data) => array_merge(
                    $partial ? [] : ['amount' => $m ? Collector::remaining($m) : 0],
                    self::locationInput($data['location'] ?? null)))
                ->confirm('Catat pembayaran tunai ini? Pastikan uang sudah Anda terima. Invoice langsung tercatat dibayar.'),

            Action::make('kunjungan', 'Catat Kunjungan')->route('collector.tasks.visit.store')->icon('fa-clipboard-check')->tone('neutral')
                ->visible(fn ($m) => $m && in_array($m->status, Collector::PAYABLE, true))
                ->fields([
                    Field::make('outcome', 'Hasil')->type('select')->required()
                        ->options(array_intersect_key(Collector::OUTCOMES, array_flip(Collector::VISIT_OUTCOMES)))->default('not_met'),
                    Field::make('promise_date', 'Tanggal Janji Bayar')->type('date')->showIf('outcome', '=', 'promise'),
                    Field::make('note', 'Keterangan')->type('textarea')->max(255),
                    self::locationField(),
                ])
                ->input(fn ($m, array $data) => self::locationInput($data['location'] ?? null)),
        ];
    }
}
