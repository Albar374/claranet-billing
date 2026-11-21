<?php

namespace App\AppModules\Pengaturan;

use App\AppModules\Field;
use App\AppModules\Pengaturan\Support\SettingsPage;
use App\Http\Controllers\AiSettingController;

/**
 * Pengaturan → AI Assistant (AiSettingController). API key: web hanya mengubah bila diisi
 * (kosong = pertahankan), jadi aman sebagai field rahasia. Tombol "Tes koneksi" tetap di web.
 */
class AiSettingsModule extends SettingsPage
{
    public function key(): string { return 'ai-settings'; }
    public function menuRoutes(): array { return ['ai-settings.index']; }
    public function title(): string { return 'AI Assistant'; }
    public function icon(): string { return 'fa-robot'; }

    protected function saveRoute(): string { return 'ai-settings.update'; }
    protected function secretFields(): array { return ['ai_api_key']; }

    protected function pageFields(): array
    {
        return [
            Field::make('ai_enabled', 'AI Assistant Aktif')->type('toggle'),
            Field::make('ai_base_url', 'Base URL (9Router)')->type('url')->required()->max(255),
            Field::make('ai_api_key', 'API Key')->type('password')->max(255)->help('Kosongkan = tetap memakai key lama'),
            Field::make('ai_model', 'Model Default')->required()->max(100),
            Field::make('ai_timeout', 'Timeout (detik)')->type('number')->min(10)->max(600),
            Field::make('ai_models', 'Model Lain (opsi pilihan user)')->type('textarea')->help('Satu model per baris'),
        ];
    }

    /** Nilai efektif sama dengan AiSettingController::index (DB → fallback config). */
    protected function current(): array
    {
        $cfg = AiSettingController::config();

        return [
            'ai_enabled'  => $cfg['enabled'],
            'ai_base_url' => $cfg['base_url'],
            'ai_api_key'  => $cfg['api_key'],
            'ai_model'    => $cfg['model'],
            'ai_timeout'  => $cfg['timeout'],
            'ai_models'   => implode("\n", array_diff($cfg['models'], [$cfg['model']])),
        ];
    }

    protected function summary(): ?string
    {
        $c = $this->values();
        return ($c['ai_model'] ?: '-') . ' · ' . ($c['ai_api_key'] !== '' ? 'API key terpasang' : 'API key belum diisi');
    }

    protected function badge(): ?array
    {
        return self::activeBadge((bool) $this->values()['ai_enabled']);
    }
}
