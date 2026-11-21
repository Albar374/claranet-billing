<?php

namespace App\AppModules\Pengaturan;

use App\AppModules\Field;
use App\AppModules\Pengaturan\Support\PengaturanModule;
use App\AppModules\Pengaturan\Support\RawAction;
use App\AppModules\Pengaturan\Support\VirtualRow;
use App\Models\NotificationChannel;
use App\Models\User;
use App\Models\WhatsappGateway;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Pengaturan → Integrasi → Qiscus Omnichannel (QiscusController). Baris "Gateway" (form
 * konfigurasi → qiscus.save-gateway) + satu baris per kanal notifikasi (template Qiscus →
 * qiscus.save-templates, hanya kanal itu yang dikirim). API key disensor; kosong = tetap
 * (web mewajibkan api_key → nilai tersimpan dikirim ulang dari server). Tes koneksi tetap di web.
 */
class QiscusModule extends PengaturanModule
{
    private const COLS = ['kind' => 'VARCHAR(20)', 'ref_id' => 'INT', 'title' => 'VARCHAR(255)', 'subtitle' => 'VARCHAR(500)', 'active' => 'INT'];

    public function key(): string { return 'qiscus'; }
    public function menuRoutes(): array { return ['qiscus.index']; }
    public function title(): string { return 'Qiscus Omnichannel'; }
    public function icon(): string { return 'fa-comments'; }

    private function gateway(): ?WhatsappGateway
    {
        // Sama dengan QiscusController::index (latest) — saveGateway memperbarui yang pertama.
        return WhatsappGateway::where('provider', 'qiscus')->latest()->first();
    }

    public function query(User $user, Request $request): Builder
    {
        $g = $this->gateway();
        $rows = [[
            'id' => 'gateway', 'kind' => 'gateway', 'ref_id' => $g?->id, 'title' => 'Gateway Qiscus',
            'subtitle' => $g ? ($g->name . ' · App ID ' . ($g->extra['app_id'] ?? '-')) : 'Belum dikonfigurasi', 'active' => $g?->is_active ? 1 : 0,
        ]];
        foreach (NotificationChannel::orderBy('id')->get() as $ch) {
            $rows[] = [
                'id' => 'ch-' . $ch->id, 'kind' => 'channel', 'ref_id' => $ch->id, 'title' => $ch->label ?: $ch->notification_type,
                'subtitle' => $ch->qiscus_template_name ? 'Template: ' . $ch->qiscus_template_name : 'Template belum diisi', 'active' => $ch->is_active ? 1 : 0,
            ];
        }

        return VirtualRow::rows($rows, self::COLS);
    }

    public function defaultSort(): array { return ['sort_key', 'asc']; }
    public function searchable(): array { return ['title', 'subtitle']; }

    public function filters(): array
    {
        return [Field::make('kind', 'Jenis')->type('select')->options(['gateway' => 'Gateway', 'channel' => 'Template Kanal'])];
    }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => $model->title,
            'subtitle' => $model->subtitle,
            'badge'    => $model->kind === 'gateway' ? ((int) $model->active ? ['label' => 'Aktif', 'tone' => 'success'] : ['label' => 'Nonaktif', 'tone' => 'neutral'])
                : ['label' => 'Template', 'tone' => 'info'],
        ];
    }

    public function detailFields(): array
    {
        return [Field::make('title', 'Nama'), Field::make('subtitle', 'Keterangan')];
    }

    public function detail(Model $model): array
    {
        $f = fn (string $label, $v, string $type = 'text') => ['key' => \Illuminate\Support\Str::slug($label, '_'), 'label' => $label, 'type' => $type,
            'value' => $v, 'display' => $type === 'toggle' ? ($v ? 'Ya' : 'Tidak') : (($v === null || $v === '') ? '-' : (string) $v)];
        if ($model->kind === 'gateway') {
            $g = $this->gateway();
            return ['fields' => [
                $f('Nama Gateway', $g?->name),
                $f('App ID', $g?->extra['app_id'] ?? null),
                $f('Channel ID', $g?->extra['channel_id'] ?? null),
                $f('API Key (Secret Key)', $g ? self::mask($g->api_key) : null),
                $f('Aktif', (bool) $g?->is_active, 'toggle'),
                $f('Gateway Default', (bool) $g?->is_default, 'toggle'),
            ]];
        }
        $ch = NotificationChannel::find($model->ref_id);
        return ['fields' => [
            $f('Kanal', $ch?->label),
            $f('Tipe Notifikasi', $ch?->notification_type),
            $f('Nama Template', $ch?->qiscus_template_name),
            $f('Namespace', $ch?->qiscus_template_namespace),
            $f('Bahasa', $ch?->qiscus_language_code),
            $f('Parameter', self::paramsText($ch?->qiscus_template_params)),
        ]];
    }

    private static function paramsText(?string $json): string
    {
        $arr = json_decode((string) $json, true);
        return is_array($arr) ? implode(',', $arr) : '';
    }

    public function actions(): array
    {
        $m = $this->contextModel();
        $g = $this->gateway();
        $ch = $m && $m->kind === 'channel' ? NotificationChannel::find($m->ref_id) : null;

        return [
            RawAction::make('edit-gateway', 'Ubah Gateway')->route('qiscus.save-gateway')->icon('fa-pen')->params(fn () => [])
                ->visible(fn ($row) => $row?->kind === 'gateway')
                ->fields([
                    Field::make('name', 'Nama')->required()->max(100)->default($g?->name ?? 'Qiscus WA'),
                    Field::make('qiscus_app_id', 'App ID')->required()->default($g?->extra['app_id'] ?? null),
                    Field::make('qiscus_channel_id', 'Channel ID')->type('number')->required()->default($g?->extra['channel_id'] ?? null),
                    Field::make('api_key', 'API Key (Secret Key)')->type('password')->required(!$g)
                        ->help($g ? 'Kosongkan = tetap memakai key lama' : null),
                    Field::make('is_active', 'Aktif')->type('toggle')->default($g ? (bool) $g->is_active : true),
                    Field::make('is_default', 'Jadikan gateway default')->type('toggle')->default((bool) $g?->is_default),
                ])
                ->input(function ($row, $data) use ($g) {
                    $key = trim((string) ($data['api_key'] ?? ''));
                    $b = fn ($k, $def) => filter_var($data[$k] ?? $def, FILTER_VALIDATE_BOOLEAN) ? '1' : '0';
                    return [
                        'name'              => $data['name'] ?? $g?->name,
                        'qiscus_app_id'     => $data['qiscus_app_id'] ?? ($g?->extra['app_id'] ?? null),
                        'qiscus_channel_id' => $data['qiscus_channel_id'] ?? ($g?->extra['channel_id'] ?? null),
                        'api_key'           => $key !== '' ? $key : $g?->api_key,
                        'is_active'         => $b('is_active', $g ? $g->is_active : true),
                        'is_default'        => $b('is_default', (bool) $g?->is_default),
                    ];
                }),
            RawAction::make('edit-template', 'Ubah Template')->route('qiscus.save-templates')->icon('fa-pen')->params(fn () => [])
                ->visible(fn ($row) => $row?->kind === 'channel')
                ->fields([
                    Field::make('template_name', 'Nama Template')->default($ch?->qiscus_template_name),
                    Field::make('template_namespace', 'Namespace')->default($ch?->qiscus_template_namespace),
                    Field::make('language_code', 'Bahasa')->type('select')->options(['id' => 'id', 'en' => 'en'])->default($ch?->qiscus_language_code ?? 'id'),
                    Field::make('params', 'Parameter')->placeholder('nama_pelanggan,nomor_invoice,total')
                        ->default(self::paramsText($ch?->qiscus_template_params))->help('Pisahkan dengan koma'),
                ])
                ->input(function ($row, $data) {
                    $c = NotificationChannel::find($row?->ref_id);
                    if (!$c) return [];
                    $pick = fn ($k, $cur) => array_key_exists($k, $data) ? $data[$k] : $cur;
                    return ['templates' => [$c->id => [
                        'template_name'      => $pick('template_name', $c->qiscus_template_name),
                        'template_namespace' => $pick('template_namespace', $c->qiscus_template_namespace),
                        'language_code'      => $pick('language_code', $c->qiscus_language_code ?? 'id'),
                        'params'             => $pick('params', self::paramsText($c->qiscus_template_params)),
                    ]]];
                }),
        ];
    }
}
