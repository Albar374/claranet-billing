<?php

namespace App\AppModules\Pengaturan;

use App\AppModules\Pengaturan\Support\RawAction;
use App\AppModules\Field;
use App\AppModules\Pengaturan\Support\PengaturanModule;
use App\Models\ShareLink;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Pengaturan → Landing Page → Sharelink (ShareLinkController): tombol "linktree" + aksi global
 * pengaturan halaman (judul, sub-judul, logo). Urutan drag-drop tetap di web.
 */
class ShareLinkModule extends PengaturanModule
{
    /** Sama dengan pilihan warna di resources/views/sharelink/index.blade.php. */
    public const COLORS = ['' => 'Default (abu-abu)', 'blue' => 'Biru', 'green' => 'Hijau', 'red' => 'Merah', 'yellow' => 'Kuning',
        'purple' => 'Ungu', 'pink' => 'Pink', 'indigo' => 'Indigo', 'sky' => 'Sky', 'emerald' => 'Emerald', 'amber' => 'Amber',
        'rose' => 'Rose', 'teal' => 'Teal', 'gray' => 'Abu'];

    public function key(): string { return 'lp-sharelinks'; }
    public function menuRoutes(): array { return ['lp.sharelink.index']; }
    public function title(): string { return 'Sharelink'; }
    public function icon(): string { return 'fa-link'; }

    /** Sama dengan ShareLinkController::index (ShareLink::ordered()). */
    public function query(User $user, Request $request): Builder
    {
        return ShareLink::query()->ordered();
    }

    public function defaultSort(): array { return []; }
    public function sortable(): array { return ['label' => 'Label']; }
    public function searchable(): array { return ['label', 'url', 'icon']; }
    public function filters(): array { return [$this->statusFilter()]; }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => $model->label,
            'subtitle' => $model->url,
            'badge'    => self::activeBadge((bool) $model->is_active),
            'meta'     => trim((self::COLORS[$model->color ?? ''] ?? $model->color) . ($model->target_blank ? ' · tab baru' : '')),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('label', 'Label'),
            Field::make('url', 'URL Tujuan')->type('url'),
            Field::make('icon', 'Icon (Font Awesome)'),
            Field::make('color', 'Warna')->type('select')->options(self::COLORS)->value(fn ($m) => $m->color ?? ''),
            Field::make('target_blank', 'Buka di tab baru')->type('toggle'),
            Field::make('is_active', 'Aktif')->type('toggle'),
            Field::make('sort_order', 'Urutan')->type('number'),
        ];
    }

    /** Input sama dengan modal web: label, url, icon, color, target_blank, is_active. */
    public function formFields(): array
    {
        return [
            Field::make('label', 'Label')->required()->max(100),
            Field::make('url', 'URL Tujuan')->required()->max(500)->placeholder('https://wa.me/628xxx atau https://...'),
            Field::make('icon', 'Icon (Font Awesome class)')->max(80)->placeholder('Contoh: fa-brands fa-whatsapp'),
            Field::make('color', 'Warna')->type('select')->options(self::COLORS)->default('')->value(fn ($m) => $m->color ?? ''),
            Field::make('target_blank', 'Buka di tab baru')->type('toggle')->default(true),
            Field::make('is_active', 'Aktif')->type('toggle')->default(true),
        ];
    }

    public function routes(): array
    {
        return ['store' => 'lp.sharelink.store', 'update' => 'lp.sharelink.update', 'destroy' => 'lp.sharelink.destroy'];
    }

    public function actions(): array
    {
        return [
            RawAction::make('page', 'Pengaturan Halaman')->route('lp.sharelink.settings')->icon('fa-sliders')->tone('neutral')->global()
                ->params(fn () => [])
                ->fields([
                    Field::make('sharelink_title', 'Judul Halaman')->max(150)->default((string) setting('sharelink_title', config('app.name'))),
                    Field::make('sharelink_subtitle', 'Sub-judul')->type('textarea')->max(300)
                        ->default((string) setting('sharelink_subtitle', 'Klik tombol di bawah untuk akses cepat ke layanan kami.')),
                    Field::make('logo', 'Logo')->type('image')->help('jpg/png/webp/svg, maks. 2 MB · kosongkan = tetap'),
                    Field::make('remove_logo', 'Hapus logo')->type('toggle')->default(false),
                ])
                // File logo dikirim lewat multipart; input teks disusun sendiri (URL logo tidak ikut).
                ->input(fn ($m, $data) => [
                    'sharelink_title'    => $data['sharelink_title'] ?? (string) setting('sharelink_title', ''),
                    'sharelink_subtitle' => $data['sharelink_subtitle'] ?? (string) setting('sharelink_subtitle', ''),
                    'remove_logo'        => filter_var($data['remove_logo'] ?? false, FILTER_VALIDATE_BOOLEAN) ? '1' : '0',
                ]),
        ];
    }
}
