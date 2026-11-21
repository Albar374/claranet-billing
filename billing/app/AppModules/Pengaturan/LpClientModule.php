<?php

namespace App\AppModules\Pengaturan;

use App\AppModules\Field;
use App\AppModules\Pengaturan\Support\PengaturanModule;
use App\Models\LpClient;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** Pengaturan → Landing Page → Client / Partner (LandingPageController::client*). */
class LpClientModule extends PengaturanModule
{
    public function key(): string { return 'lp-clients'; }
    public function menuRoutes(): array { return ['lp.clients']; }
    public function title(): string { return 'Client / Partner'; }
    public function icon(): string { return 'fa-building'; }

    /** Sama dengan LandingPageController::clients (urut sort_order). */
    public function query(User $user, Request $request): Builder
    {
        return LpClient::query()->orderBy('sort_order');
    }

    public function defaultSort(): array { return ['sort_order', 'asc']; }
    public function sortable(): array { return ['sort_order' => 'Urutan', 'name' => 'Nama']; }
    public function searchable(): array { return ['name', 'url']; }
    public function filters(): array { return [$this->statusFilter()]; }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => $model->name,
            'subtitle' => $model->url,
            'badge'    => self::activeBadge((bool) $model->is_active),
            'meta'     => 'Urutan ' . (int) $model->sort_order,
            'avatar'   => self::fileUrl($model->logo),
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('name', 'Nama'),
            Field::make('url', 'Website')->type('url'),
            $this->imageField('logo', 'Logo'),
            Field::make('sort_order', 'Urutan')->type('number'),
            Field::make('is_active', 'Aktif')->type('toggle'),
        ];
    }

    /** Input sama dengan form web: name, url, sort_order, logo (+ is_active saat ubah). */
    public function formFields(): array
    {
        return [
            Field::make('name', 'Nama')->required()->max(100),
            Field::make('url', 'Website')->type('url')->max(255)->placeholder('https://...'),
            Field::make('sort_order', 'Urutan')->type('number')->default(0),
            $this->imageField('logo', 'Logo')->help('jpeg/png/webp/svg, maks. 1 MB'),
            Field::make('is_active', 'Aktif')->type('toggle')->default(true)->on('edit'),
        ];
    }

    public function routes(): array
    {
        return ['store' => 'lp.clients.store', 'update' => 'lp.clients.update', 'destroy' => 'lp.clients.destroy'];
    }
}
