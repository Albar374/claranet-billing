<?php

namespace App\AppModules\Pengaturan;

use App\AppModules\Field;
use App\AppModules\Pengaturan\Support\SettingsPage;

/**
 * Pengaturan → Landing Page → Pengaturan Halaman (LandingPageController::settings/saveSettings).
 * Form teks hero/seksi + gambar hero; web menyimpan SEMUA key sekaligus (kosong = '').
 */
class LpSettingsModule extends SettingsPage
{
    public function key(): string { return 'lp-settings'; }
    public function menuRoutes(): array { return ['lp.settings']; }
    public function title(): string { return 'Pengaturan Halaman'; }
    public function icon(): string { return 'fa-sliders'; }

    protected function saveRoute(): string { return 'lp.settings.save'; }

    /** Default sama dengan value="{{ setting(.., default) }}" di landing-page/settings.blade.php. */
    private const DEFAULTS = [
        'lp_theme_color' => 'ungu', 'lp_cta_text' => 'Coba Gratis', 'lp_features_title' => 'Mengapa Pilih Kami?',
        'lp_testimonials_title' => 'Apa Kata Pelanggan Kami', 'lp_clients_title' => 'Dipercaya Oleh', 'lp_blog_title' => 'Artikel Terbaru',
    ];

    protected function pageFields(): array
    {
        return [
            Field::make('lp_theme_color', 'Tema Warna (Landing Page & Portal Pelanggan)')->type('select')->options(['ungu' => 'Ungu', 'biru' => 'Biru']),
            Field::make('lp_hero_badge', 'Badge / Label Kecil'),
            Field::make('lp_hero_title', 'Judul Utama (Hero Title)'),
            Field::make('lp_hero_subtitle', 'Subjudul Hero')->type('textarea'),
            Field::make('lp_cta_text', 'Teks Tombol CTA Utama'),
            Field::make('lp_cta_url', 'URL Tombol CTA Utama'),
            Field::make('lp_cta2_text', 'Teks Tombol CTA Kedua'),
            Field::make('lp_cta2_url', 'URL Tombol CTA Kedua'),
            Field::make('lp_hero_image', 'Gambar Hero (opsional)')->type('image')->help('Kosongkan = tetap'),
            Field::make('lp_features_title', 'Judul Seksi Fitur'),
            Field::make('lp_features_subtitle', 'Subjudul Seksi Fitur'),
            Field::make('lp_testimonials_title', 'Judul Seksi Testimoni'),
            Field::make('lp_clients_title', 'Judul Seksi Client/Partner'),
            Field::make('lp_blog_title', 'Judul Seksi Blog'),
            Field::make('lp_about_title', 'Judul Ajakan'),
            Field::make('lp_about_text', 'Teks Ajakan')->type('textarea'),
            Field::make('lp_footer_text', 'Teks Footer'),
        ];
    }

    protected function current(): array
    {
        $out = [];
        foreach ($this->pageFields() as $f) {
            $out[$f->key()] = setting($f->key(), self::DEFAULTS[$f->key()] ?? null);
        }
        $out['lp_hero_image'] = self::fileUrl($out['lp_hero_image'] ?: null);

        return $out;
    }

    protected function summary(): ?string
    {
        return (string) (setting('lp_hero_title') ?: 'Hero, seksi & footer landing page');
    }
}
