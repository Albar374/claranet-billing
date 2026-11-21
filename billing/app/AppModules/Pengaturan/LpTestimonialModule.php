<?php

namespace App\AppModules\Pengaturan;

use App\AppModules\Field;
use App\AppModules\Pengaturan\Support\PengaturanModule;
use App\Models\LpTestimonial;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** Pengaturan → Landing Page → Testimonial (LandingPageController::testimonial*). */
class LpTestimonialModule extends PengaturanModule
{
    public function key(): string { return 'lp-testimonials'; }
    public function menuRoutes(): array { return ['lp.testimonials']; }
    public function title(): string { return 'Testimonial'; }
    public function icon(): string { return 'fa-star'; }

    /** Sama dengan LandingPageController::testimonials (urut sort_order). */
    public function query(User $user, Request $request): Builder
    {
        return LpTestimonial::query()->orderBy('sort_order');
    }

    public function defaultSort(): array { return ['sort_order', 'asc']; }
    public function sortable(): array { return ['sort_order' => 'Urutan', 'name' => 'Nama']; }
    public function searchable(): array { return ['name', 'position', 'company', 'content']; }
    public function filters(): array { return [$this->statusFilter()]; }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => $model->name,
            'subtitle' => trim(implode(' · ', array_filter([$model->position, $model->company]))) ?: null,
            'badge'    => self::activeBadge((bool) $model->is_active),
            'meta'     => mb_strimwidth((string) $model->content, 0, 80, '…'),
            'avatar'   => self::fileUrl($model->avatar),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('name', 'Nama'),
            Field::make('position', 'Jabatan'),
            Field::make('company', 'Perusahaan'),
            Field::make('content', 'Testimoni')->type('textarea'),
            $this->imageField('avatar', 'Foto'),
            $this->imageField('company_logo', 'Logo Perusahaan'),
            Field::make('sort_order', 'Urutan')->type('number'),
            Field::make('is_active', 'Aktif')->type('toggle'),
        ];
    }

    /** Input sama dengan form web: name, position, company, content, sort_order, avatar, company_logo (+ is_active saat ubah). */
    public function formFields(): array
    {
        return [
            Field::make('name', 'Nama')->required()->max(100),
            Field::make('position', 'Jabatan')->max(100),
            Field::make('company', 'Perusahaan')->max(100),
            Field::make('content', 'Testimoni')->type('textarea')->required(),
            Field::make('sort_order', 'Urutan')->type('number')->default(0),
            $this->imageField('avatar', 'Foto')->help('jpeg/png/webp, maks. 1 MB'),
            $this->imageField('company_logo', 'Logo Perusahaan')->help('Maks. 512 KB'),
            Field::make('is_active', 'Aktif')->type('toggle')->default(true)->on('edit'),
        ];
    }

    public function routes(): array
    {
        return ['store' => 'lp.testimonials.store', 'update' => 'lp.testimonials.update', 'destroy' => 'lp.testimonials.destroy'];
    }
}
