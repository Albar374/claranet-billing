<?php

namespace App\AppModules\Pengaturan;

use App\AppModules\Field;
use App\AppModules\Pengaturan\Support\PengaturanModule;
use App\Models\LpBlog;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Pengaturan → Landing Page → Blog (LandingPageController::blog*). */
class LpBlogModule extends PengaturanModule
{
    public function key(): string { return 'lp-blog'; }
    public function menuRoutes(): array { return ['lp.blog.index']; }
    public function title(): string { return 'Blog'; }
    public function icon(): string { return 'fa-rss'; }

    /** Sama dengan blogIndex (urut published_at terbaru). */
    public function query(User $user, Request $request): Builder
    {
        return LpBlog::query()->orderByDesc('published_at');
    }

    public function defaultSort(): array { return ['published_at', 'desc']; }
    public function sortable(): array { return ['published_at' => 'Tanggal terbit', 'title' => 'Judul']; }
    public function searchable(): array { return ['title', 'excerpt', 'category', 'author']; }

    public function filters(): array
    {
        return [
            Field::make('status', 'Status')->type('select')->options(['published' => 'Terbit', 'draft' => 'Draft'])
                ->apply(fn ($q, $v) => $q->where('is_published', $v === 'published')),
        ];
    }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => $model->title,
            'subtitle' => $model->excerpt ?: $model->category,
            'badge'    => $model->is_published ? ['label' => 'Terbit', 'tone' => 'success'] : ['label' => 'Draft', 'tone' => 'neutral'],
            'meta'     => trim(($model->author ? $model->author . ' · ' : '') . ($model->published_at ? Field::formatDate($model->published_at, 'date') : '')) ?: null,
            'avatar'   => self::fileUrl($model->image),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('title', 'Judul'),
            Field::make('slug', 'Slug'),
            Field::make('category', 'Kategori'),
            Field::make('author', 'Penulis'),
            Field::make('published_at', 'Tanggal Terbit')->type('datetime'),
            Field::make('is_published', 'Terbit')->type('toggle'),
            $this->imageField('image', 'Gambar'),
            Field::make('excerpt', 'Ringkasan')->type('textarea'),
            Field::make('content', 'Konten')->type('textarea'),
        ];
    }

    /** Input sama dengan form web (title, excerpt, content, category, author, published_at, is_published, image). */
    public function formFields(): array
    {
        return [
            Field::make('title', 'Judul')->required()->max(255),
            Field::make('excerpt', 'Ringkasan')->type('textarea')->max(500),
            Field::make('content', 'Konten')->type('textarea'),
            Field::make('category', 'Kategori')->max(100),
            Field::make('author', 'Penulis')->max(100),
            Field::make('published_at', 'Tanggal Terbit')->type('datetime')
                ->toInput(fn ($v) => $v ? Carbon::parse($v)->timezone(Field::TZ)->format('Y-m-d H:i:s') : null),
            Field::make('is_published', 'Terbitkan')->type('toggle')->default(false),
            $this->imageField('image', 'Gambar')->help('jpeg/png/webp/gif, maks. 2 MB'),
        ];
    }

    public function routes(): array
    {
        return ['store' => 'lp.blog.store', 'update' => 'lp.blog.update', 'destroy' => 'lp.blog.destroy', 'edit' => 'lp.blog.edit'];
    }
}
