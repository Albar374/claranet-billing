<?php

namespace App\AppModules\Pengaturan;

use App\AppModules\Field;
use App\AppModules\Pengaturan\Support\SettingsPage;
use App\Services\WaMetaService;

/**
 * Pengaturan → Integrasi → WhatsApp Business (WaBusinessController). Access token: web hanya
 * mengubah bila diisi (kosong = pertahankan). Tes ping / kirim tes tetap di web.
 */
class WaBusinessModule extends SettingsPage
{
    public function key(): string { return 'wa-business'; }
    public function menuRoutes(): array { return ['wa-business.index']; }
    public function title(): string { return 'WhatsApp Business'; }
    public function icon(): string { return 'fa-brands fa-whatsapp'; }

    protected function saveRoute(): string { return 'wa-business.update'; }
    protected function secretFields(): array { return ['wa_meta_token']; }

    protected function pageFields(): array
    {
        return [
            Field::make('wa_meta_enabled', 'WhatsApp Business Aktif')->type('toggle'),
            Field::make('wa_meta_phone_id', 'Phone Number ID')->required()->max(60),
            Field::make('wa_meta_waba_id', 'WhatsApp Business Account ID')->max(60),
            Field::make('wa_meta_token', 'Access Token')->type('password')->max(600)->help('Kosongkan = tetap memakai token lama'),
            Field::make('wa_meta_version', 'Graph API Version')->max(10)->placeholder(WaMetaService::DEFAULT_VERSION),
        ];
    }

    /** Sama dengan WaBusinessController::index (WaMetaService::config()). */
    protected function current(): array
    {
        $cfg = WaMetaService::config();

        return [
            'wa_meta_enabled'  => $cfg['enabled'],
            'wa_meta_phone_id' => $cfg['phone_id'],
            'wa_meta_waba_id'  => $cfg['waba_id'],
            'wa_meta_token'    => $cfg['token'],
            'wa_meta_version'  => $cfg['version'],
        ];
    }

    protected function summary(): ?string
    {
        return WaMetaService::isConfigured() ? 'Terkonfigurasi' : 'Belum dikonfigurasi';
    }

    protected function badge(): ?array
    {
        return self::activeBadge((bool) $this->values()['wa_meta_enabled']);
    }
}
