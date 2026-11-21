<?php

namespace App\AppModules\Sistem;

use App\AppModules\Action;
use App\AppModules\AppModule;
use App\AppModules\Field;
use App\Models\BroadcastTemplate;
use App\Models\Customer;
use App\Models\User;
use App\Models\WhatsappGateway;
use App\Models\Zone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Sistem → Pengumuman, tab "Broadcast Qiscus" (isi halaman web announcements.index):
 * daftar template broadcast (CRUD announcements.broadcast-templates.*) + aksi global
 * "Kirim Broadcast" → announcements.broadcast-qiscus (target, template, zona, bulan isolir,
 * pelanggan tertentu) — validasi & pengiriman identik web.
 */
class BroadcastTemplateModule extends AppModule
{
    /** Sama dengan AnnouncementController::BROADCAST_TARGETS. */
    public const TARGETS = [
        'all' => 'Semua Pelanggan', 'active' => 'Pelanggan Aktif', 'off_sementara' => 'Pelanggan Off Sementara',
        'inactive' => 'Pelanggan Off Permanen', 'isolir' => 'Pelanggan Isolir', 'dismantle' => 'Pelanggan Dismantle',
        'specific' => 'Pelanggan Tertentu',
    ];

    public function key(): string { return 'broadcast-templates'; }
    public function menuRoutes(): array { return ['announcements.index']; }
    public function title(): string { return 'Broadcast Qiscus'; }
    public function icon(): string { return 'fa-bullhorn'; }
    public function tabLabel(): ?string { return 'Broadcast Qiscus'; }

    /** BroadcastTemplate::orderBy('name') (AnnouncementController::index). */
    public function query(User $user, Request $request): Builder
    {
        return BroadcastTemplate::query();
    }

    public function defaultSort(): array { return ['name', 'asc']; }
    public function sortable(): array { return ['name' => 'Nama', 'created_at' => 'Terbaru']; }
    public function searchable(): array { return ['name', 'qiscus_template_name', 'body']; }

    public function filters(): array
    {
        return [Field::make('is_active', 'Aktif')->type('toggle')];
    }

    public function listSummary(Builder $q, User $u): array
    {
        $ready = WhatsappGateway::where('provider', 'qiscus')->where('is_active', true)->exists();
        return [
            ['label' => 'Template', 'value' => (clone $q)->count(), 'type' => 'number'],
            ['label' => 'Gateway Qiscus', 'value' => $ready ? 'Aktif' : 'Belum ada', 'type' => 'text', 'tone' => $ready ? 'success' : 'warning'],
        ];
    }

    public function row(Model $model): array
    {
        /** @var BroadcastTemplate $model */
        $params = (array) ($model->qiscus_template_params ?? []);
        return [
            'id'       => $model->id,
            'title'    => $model->name,
            'subtitle' => $model->qiscus_template_name . ' · ' . ($model->qiscus_language_code ?: 'id'),
            'badge'    => $model->is_active ? ['label' => 'Aktif', 'tone' => 'success'] : ['label' => 'Nonaktif', 'tone' => 'neutral'],
            'meta'     => $params ? 'Parameter: ' . implode(', ', $params) : null,
        ];
    }

    private static function paramsText(Model $m): string
    {
        return implode(', ', (array) ($m->qiscus_template_params ?? []));
    }

    public function detailFields(): array
    {
        return [
            Field::make('name', 'Nama'),
            Field::make('qiscus_template_name', 'Nama Template Qiscus'),
            Field::make('qiscus_language_code', 'Bahasa'),
            Field::make('qiscus_template_namespace', 'Namespace'),
            Field::make('qiscus_template_params', 'Parameter (urut)')->value(fn ($m) => self::paramsText($m)),
            Field::make('body', 'Contoh Isi')->type('textarea'),
            Field::make('is_active', 'Aktif')->type('toggle'),
        ];
    }

    /** Nama input persis form #tplForm web (validateBroadcastTemplate). */
    public function formFields(): array
    {
        return [
            Field::make('name', 'Nama')->required()->max(150)->placeholder('cth: Broadcast Promo'),
            Field::make('qiscus_template_name', 'Nama Template Qiscus')->required()->max(150)->placeholder('cth: promo_internet'),
            Field::make('qiscus_language_code', 'Kode Bahasa')->max(10)->placeholder('id')->default('id'),
            Field::make('qiscus_template_namespace', 'Namespace')->max(191),
            Field::make('qiscus_template_params', 'Parameter (pisahkan koma)')->value(fn ($m) => self::paramsText($m))
                ->help('Variabel: nama_pelanggan, id_pelanggan, paket, zona, status, alamat, no_hp, total_tunggakan, nama_isp'),
            Field::make('body', 'Contoh Isi')->type('textarea'),
            Field::make('is_active', 'Aktif')->type('toggle')->default(true),
        ];
    }

    public function routes(): array
    {
        return [
            'store'   => 'announcements.broadcast-templates.store',
            'update'  => 'announcements.broadcast-templates.update',
            'destroy' => 'announcements.broadcast-templates.destroy',
        ];
    }

    /** Opsi bulan isolir — sama dengan AnnouncementController::isolirMonthOptions. */
    private function isolirMonths(): array
    {
        $rows = \App\Models\Invoice::where('is_manual', false)
            ->whereIn('status', ['unpaid', 'overdue', 'partial'])
            ->whereHas('customer', fn ($q) => $q->where('service_status', 'isolir'))
            ->selectRaw('customer_id, MIN(period_start) as isolir_period')
            ->groupBy('customer_id')->get();
        $by = [];
        foreach ($rows as $r) {
            if (!$r->isolir_period) continue;
            $k = \Carbon\Carbon::parse($r->isolir_period)->format('Y-m');
            $by[$k] = ($by[$k] ?? 0) + 1;
        }
        krsort($by);
        $out = ['' => 'Semua bulan'];
        foreach ($by as $k => $n) {
            $out[$k] = \Carbon\Carbon::createFromFormat('Y-m', $k)->locale('id')->isoFormat('MMMM YYYY') . " ({$n})";
        }
        $noInv = max(0, Customer::where('service_status', 'isolir')->count() - array_sum($by));
        if ($noInv > 0) $out['none'] = "Tanpa tagihan bulanan ({$noInv})";
        return $out;
    }

    public function actions(): array
    {
        return [
            Action::make('broadcast', 'Kirim Broadcast')->route('announcements.broadcast-qiscus')->icon('fa-paper-plane')->global()
                ->confirm('Kirim broadcast WhatsApp (template Qiscus) ke pelanggan sesuai target?')
                ->params(fn () => [])
                ->fields([
                    Field::make('target', 'Tujuan')->type('select')->required()->options(self::TARGETS)->default('all'),
                    Field::make('isolir_month', 'Bulan Isolir')->type('select')->options(fn () => $this->isolirMonths())
                        ->showIf('target', '=', 'isolir'),
                    Field::make('customer_ids', 'Pelanggan')->type('multiselect')->remote()->showIf('target', '=', 'specific'),
                    Field::make('template_id', 'Template')->type('select')->required()
                        ->options(fn () => BroadcastTemplate::where('is_active', true)->orderBy('name')->pluck('name', 'id')->all()),
                    Field::make('zone_id', 'Zona')->type('select')->help('Kosongkan = semua zona')
                        ->options(fn () => Zone::active()->orderBy('name')->pluck('name', 'id')->all())->showIf('target', '!=', 'specific'),
                ]),
        ];
    }

    /** Cari pelanggan (target "Pelanggan Tertentu") — sama dengan AnnouncementController::searchCustomers. */
    public function options(string $field, string $q): array
    {
        if ($field !== 'customer_ids' || $q === '') return [];
        return Customer::with('zone:id,name')
            ->where(fn ($w) => $w->where('name', 'like', "%{$q}%")->orWhere('customer_id', 'like', "%{$q}%")->orWhere('whatsapp', 'like', "%{$q}%"))
            ->orderBy('name')->limit(30)->get()
            ->map(fn ($c) => ['value' => $c->id, 'label' => $c->name . ' (' . $c->customer_id . ') — ' . ($c->zone->name ?? 'Tanpa Zona')])->all();
    }
}
