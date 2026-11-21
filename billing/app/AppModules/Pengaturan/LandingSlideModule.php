<?php

namespace App\AppModules\Pengaturan;

use App\AppModules\Field;
use App\AppModules\Pengaturan\Support\PengaturanModule;
use App\Models\LandingSlide;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** Pengaturan → Landing Page → Hero / Slide (LandingAdminController). Urutan drag-drop tetap di web (kolom Urutan bisa diisi). */
class LandingSlideModule extends PengaturanModule
{
    public function key(): string { return 'lp-slides'; }
    public function menuRoutes(): array { return ['landing-admin.index']; }
    public function title(): string { return 'Hero / Slide'; }
    public function icon(): string { return 'fa-images'; }

    /** Sama dengan LandingAdminController::index (urut kolom order). */
    public function query(User $user, Request $request): Builder
    {
        return LandingSlide::query()->orderBy('order');
    }

    public function defaultSort(): array { return ['order', 'asc']; }
    public function sortable(): array { return ['order' => 'Urutan', 'created_at' => 'Tanggal dibuat']; }
    public function searchable(): array { return ['title', 'subtitle', 'button_text']; }

    public function filters(): array
    {
        return [$this->statusFilter(), Field::make('show_in_app', 'Tampil di Aplikasi')->type('toggle')];
    }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => $model->title ?: 'Slide #' . $model->id,
            'subtitle' => $model->subtitle,
            'badge'    => self::activeBadge((bool) $model->is_active),
            'meta'     => 'Urutan ' . (int) $model->order . ($model->show_in_app ? ' · tampil di aplikasi' : ''),
            'avatar'   => self::fileUrl($model->image),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('title', 'Judul'),
            Field::make('subtitle', 'Subjudul'),
            Field::make('button_text', 'Teks Tombol'),
            Field::make('button_url', 'URL Tombol')->type('url'),
            $this->imageField('image', 'Gambar'),
            Field::make('bg_color', 'Warna Latar')->type('color'),
            Field::make('order', 'Urutan')->type('number'),
            Field::make('is_active', 'Aktif')->type('toggle'),
            Field::make('show_in_app', 'Tampil di Aplikasi')->type('toggle'),
        ];
    }

    /** Input sama dengan modal web (title, subtitle, button_text, button_url, image, bg_color, order, is_active, show_in_app, remove_image). */
    public function formFields(): array
    {
        return [
            Field::make('title', 'Judul')->max(200),
            Field::make('subtitle', 'Subjudul')->max(300),
            Field::make('button_text', 'Teks Tombol')->max(60),
            Field::make('button_url', 'URL Tombol')->max(300),
            $this->imageField('image', 'Gambar')->help('Maks. 4 MB'),
            Field::make('remove_image', 'Hapus gambar')->type('toggle')->default(false)->on('edit')->value(fn () => false),
            Field::make('bg_color', 'Warna Latar')->type('color')->max(20),
            Field::make('order', 'Urutan')->type('number')->min(0)->help('Kosongkan = paling akhir'),
            Field::make('is_active', 'Aktif')->type('toggle')->default(true),
            Field::make('show_in_app', 'Tampil di Aplikasi')->type('toggle')->default(true),
        ];
    }

    public function routes(): array
    {
        return ['store' => 'landing-admin.store', 'update' => 'landing-admin.update', 'destroy' => 'landing-admin.destroy'];
    }
}
