<?php

namespace App\AppModules\Sistem;

use App\AppModules\Action;
use App\AppModules\AppModule;
use App\AppModules\Field;
use App\Models\Announcement;
use App\Models\Reseller;
use App\Models\User;
use App\Models\WhatsappGateway;
use App\Models\Zone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Sistem → Pengumuman (AnnouncementController store/update/destroy/resendPush/resendWhatsapp).
 * Pengumuman tampil di aplikasi pelanggan; tambah/ubah/hapus & kirim ulang lewat route web asli
 * (validateData: judul, isi, tipe, gambar, aktif, push, jadwal tayang, target all/isp/reseller,
 * zona, kirim WhatsApp + gateway). Tab kedua = Broadcast Qiscus (BroadcastTemplateModule).
 */
class AnnouncementModule extends AppModule
{
    public const TYPES = ['info' => 'Info', 'warning' => 'Peringatan', 'promo' => 'Promo'];
    public const TARGETS = ['all' => 'Semua Pelanggan', 'isp' => 'Pelanggan ISP (tanpa reseller)', 'reseller' => 'Pelanggan Reseller Tertentu'];

    public function key(): string { return 'announcements'; }
    public function menuRoutes(): array { return ['announcements.index']; }
    public function title(): string { return 'Pengumuman'; }
    public function icon(): string { return 'fa-bullhorn'; }
    public function tabLabel(): ?string { return 'Pengumuman'; }

    public function query(User $user, Request $request): Builder
    {
        return Announcement::query()->with('targetReseller:id,name');
    }

    public function defaultSort(): array { return ['created_at', 'desc']; }
    public function sortable(): array { return ['created_at' => 'Terbaru', 'published_at' => 'Jadwal tayang', 'title' => 'Judul']; }
    public function searchable(): array { return ['title', 'body']; }

    public function filters(): array
    {
        return [
            Field::make('type', 'Tipe')->type('select')->options(self::TYPES),
            Field::make('status', 'Status')->type('select')->options(['active' => 'Aktif', 'inactive' => 'Nonaktif', 'scheduled' => 'Terjadwal'])
                ->apply(function ($q, $v) {
                    match ($v) {
                        'inactive'  => $q->where('is_active', false),
                        'scheduled' => $q->where('is_active', true)->where('published_at', '>', now()),
                        default     => $q->where('is_active', true)->where(fn ($w) => $w->whereNull('published_at')->orWhere('published_at', '<=', now())),
                    };
                }),
            Field::make('target_type', 'Target')->type('select')->options(self::TARGETS),
        ];
    }

    private static function badge(Announcement $a): array
    {
        if (!$a->is_active) return ['label' => 'Nonaktif', 'tone' => 'neutral'];
        if ($a->published_at && $a->published_at->isFuture()) return ['label' => 'Terjadwal', 'tone' => 'info'];
        return ['label' => 'Aktif', 'tone' => 'success'];
    }

    private static function targetText(Announcement $a): string
    {
        $t = match ($a->target_type) {
            'isp'      => 'Pelanggan ISP',
            'reseller' => 'Reseller: ' . ($a->targetReseller?->name ?? '-'),
            default    => 'Semua pelanggan',
        };
        $zones = (array) ($a->target_zone_ids ?? []);
        if ($zones) $t .= ' · ' . count($zones) . ' zona';
        return $t;
    }

    public static function imageUrl(?string $path): ?string
    {
        if (!$path) return null;
        return preg_match('#^https?://#i', $path) ? $path : Storage::disk('public')->url($path);
    }

    public function row(Model $model): array
    {
        /** @var Announcement $model */
        return [
            'id'       => $model->id,
            'title'    => $model->title,
            'subtitle' => (self::TYPES[$model->type] ?? 'Info') . ' · ' . self::targetText($model),
            'badge'    => self::badge($model),
            'meta'     => $model->published_at ? 'Tayang ' . $model->published_at->timezone(Field::TZ)->format('d M Y H:i') : 'Dibuat ' . $model->created_at?->timezone(Field::TZ)->format('d M Y H:i'),
            'avatar'   => self::imageUrl($model->image),
        ];
    }

    private function zoneOptions(): array
    {
        return Zone::active()->orderBy('name')->pluck('name', 'id')->all();
    }

    private function resellerOptions(): array
    {
        return Reseller::orderBy('name')->pluck('name', 'id')->all();
    }

    private function gatewayOptions(): array
    {
        return WhatsappGateway::where('is_active', true)->orderBy('name')->get(['id', 'name', 'provider'])
            ->mapWithKeys(fn ($g) => [$g->id => $g->name . ' (' . $g->provider . ')'])->all();
    }

    public function detailFields(): array
    {
        return [
            Field::make('title', 'Judul'),
            Field::make('type', 'Tipe')->type('select')->options(self::TYPES),
            Field::make('status', 'Status')->value(fn ($m) => self::badge($m)['label']),
            Field::make('body', 'Isi')->type('textarea'),
            Field::make('image', 'Lampiran Gambar')->type('image')->value(fn ($m) => self::imageUrl($m->image)),
            Field::make('published_at', 'Jadwal Tayang')->type('datetime')->display(fn ($v) => $v ? Field::formatDate($v, 'datetime') : 'Langsung'),
            Field::make('target', 'Target')->value(fn ($m) => self::targetText($m)),
            Field::make('target_zone_ids', 'Zona')->type('multiselect')->options(fn () => $this->zoneOptions())
                ->display(fn ($v) => $v ? Zone::whereIn('id', (array) $v)->orderBy('name')->pluck('name')->implode(', ') : 'Semua zona'),
            Field::make('send_push', 'Push Notifikasi')->type('toggle'),
            Field::make('send_whatsapp', 'Kirim WhatsApp')->type('toggle'),
            Field::make('gateway', 'Gateway WhatsApp')->value(fn ($m) => $m->whatsappGateway?->name ?? ($m->send_whatsapp ? 'Default' : null)),
            Field::make('created_by_name', 'Dibuat oleh')->value(fn ($m) => $m->createdBy?->name),
            Field::make('created_at', 'Dibuat')->type('datetime'),
        ];
    }

    /** Nama input persis validateData() web. */
    public function formFields(): array
    {
        return [
            Field::make('title', 'Judul')->required()->max(200),
            Field::make('body', 'Isi Pengumuman')->type('textarea')->required(),
            Field::make('type', 'Tipe')->type('select')->required()->options(self::TYPES)->default('info'),
            Field::make('image', 'Lampiran Gambar')->type('image')->help('Opsional, maks. 4 MB')->value(fn ($m) => self::imageUrl($m->image)),
            Field::make('remove_image', 'Hapus gambar lama')->type('toggle')->default(false)->on('edit')->value(fn () => false),
            Field::make('published_at', 'Jadwal Tayang')->type('datetime')->help('Kosongkan = tayang sekarang'),
            Field::make('target_type', 'Target')->type('select')->required()->options(self::TARGETS)->default('all'),
            Field::make('target_reseller_id', 'Reseller')->type('select')->options(fn () => $this->resellerOptions())
                ->showIf('target_type', '=', 'reseller'),
            Field::make('target_zone_ids', 'Filter Zona')->type('multiselect')->options(fn () => $this->zoneOptions())
                ->help('Kosongkan = semua zona')->value(fn ($m) => array_values(array_map('intval', (array) ($m->target_zone_ids ?? [])))),
            Field::make('is_active', 'Aktif')->type('toggle')->default(true),
            Field::make('send_push', 'Kirim Push Notifikasi')->type('toggle')->default(true),
            Field::make('send_whatsapp', 'Kirim WhatsApp ke pelanggan')->type('toggle')->default(false)
                ->help('Dikirim saat pengumuman baru disimpan & aktif'),
            Field::make('whatsapp_gateway_id', 'Gateway WhatsApp')->type('select')->options(fn () => $this->gatewayOptions())
                ->help('Kosongkan = gateway default')->showIf('send_whatsapp', '=', true),
        ];
    }

    public function routes(): array
    {
        return ['store' => 'announcements.store', 'update' => 'announcements.update', 'destroy' => 'announcements.destroy'];
    }

    public function actions(): array
    {
        return [
            Action::make('resend-push', 'Kirim Ulang Push')->route('announcements.resend-push')->icon('fa-bell')->tone('neutral')
                ->confirm('Kirim ulang push notifikasi pengumuman ini ke semua pelanggan?'),
            Action::make('resend-wa', 'Kirim Ulang WhatsApp')->route('announcements.resend-wa')->icon('fa-brands fa-whatsapp')->tone('success')
                ->confirm('Kirim ulang WhatsApp pengumuman ini ke pelanggan sesuai target?'),
        ];
    }
}
