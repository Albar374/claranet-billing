<?php

namespace App\AppModules\Sistem;

use App\AppModules\Action;
use App\AppModules\AppPage;
use App\AppModules\Field;
use App\AppModules\Sistem\Support\RawAction;
use App\Models\Invoice;
use App\Models\Setting;
use App\Models\User;
use App\Services\InvoiceTemplateService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Pengaturan → Template Invoice (SettingController::invoiceTemplate / updateInvoiceTemplate /
 * upload*\/delete* aset / invoiceTemplatePreview). Halaman: nilai saat ini, aset (logo, tanda tangan,
 * stempel, stempel lunas), pratinjau HTML invoice terbaru (InvoiceTemplateService::render, sama
 * dengan PDF web). Simpan = form web settings.invoice-template.update (semua field form web dikirim:
 * checkbox → "1"/"0" seperti hidden input web). Pratinjau PDF = unduhan route web preview.
 */
class InvoiceTemplatePage extends AppPage
{
    public const COLORS = ['#1e40af', '#7c3aed', '#0f766e', '#b45309', '#be123c', '#374151', '#0369a1', '#15803d'];

    /** [setting key, label, route upload, route delete, input] — sama dengan $assets di blade. */
    public const ASSETS = [
        'logo'          => ['invoice_logo', 'Logo Invoice', 'settings.invoice-logo.upload', 'settings.invoice-logo.delete', 'PNG/JPG/SVG/WEBP, maks. 2 MB'],
        'signature'     => ['invoice_signature', 'Tanda Tangan', 'settings.invoice-signature.upload', 'settings.invoice-signature.delete', 'PNG/JPG/WEBP, maks. 2 MB'],
        'stempel'       => ['invoice_stempel', 'Stempel', 'settings.invoice-stempel.upload', 'settings.invoice-stempel.delete', 'PNG/JPG/WEBP, maks. 2 MB'],
        'stempel-lunas' => ['invoice_stempel_lunas', 'Stempel Lunas', 'settings.invoice-stempel-lunas.upload', 'settings.invoice-stempel-lunas.delete', 'PNG/JPG/WEBP, maks. 2 MB'],
    ];

    public function key(): string { return 'invoice-template'; }
    public function menuRoutes(): array { return ['settings.invoice-template']; }
    public function title(): string { return 'Template Invoice'; }
    public function icon(): string { return 'fa-file-invoice'; }

    private ?array $valuesCache = null;

    /** Nilai seperti @php di blade (default warna #1e40af, checkbox default "1"). */
    protected function values(): array
    {
        if ($this->valuesCache !== null) return $this->valuesCache;
        $s = Setting::getGroup('invoice_template');
        $v = fn (string $k, $d = null) => $s[$k]->value ?? $d;
        return $this->valuesCache = [
            'invoice_theme_color'    => $v('invoice_theme_color', '#1e40af') ?: '#1e40af',
            'invoice_header_text'    => $v('invoice_header_text', ''),
            'invoice_footer_text'    => $v('invoice_footer_text', ''),
            'invoice_signature_name' => $v('invoice_signature_name', ''),
            'invoice_show_logo'      => ($v('invoice_show_logo', '1') ?? '1') === '1',
            'invoice_show_signature' => ($v('invoice_show_signature', '1') ?? '1') === '1',
            'invoice_show_stempel'   => ($v('invoice_show_stempel', '1') ?? '1') === '1',
            'invoice_template_html'  => (string) $v('invoice_template_html', ''),
            'invoice_logo'           => $v('invoice_logo'),
            'invoice_signature'      => $v('invoice_signature'),
            'invoice_stempel'        => $v('invoice_stempel'),
            'invoice_stempel_lunas'  => $v('invoice_stempel_lunas'),
        ];
    }

    private static function url(?string $path): ?string
    {
        if (!$path) return null;
        return preg_match('#^https?://#i', $path) ? $path : Storage::disk('public')->url($path);
    }

    public function blocks(User $user, Request $request): array
    {
        $v = $this->values();
        $yn = fn (bool $b) => $b ? 'Ya' : 'Tidak';

        $blocks = [[
            'type' => 'kv', 'title' => 'Pengaturan Saat Ini', 'items' => [
                ['label' => 'Warna Tema', 'display' => $v['invoice_theme_color']],
                ['label' => 'Teks Header', 'display' => $v['invoice_header_text'] !== '' ? $v['invoice_header_text'] : '-'],
                ['label' => 'Teks Footer', 'display' => $v['invoice_footer_text'] !== '' ? $v['invoice_footer_text'] : '-'],
                ['label' => 'Nama Penanda Tangan', 'display' => $v['invoice_signature_name'] !== '' ? $v['invoice_signature_name'] : '-'],
                ['label' => 'Tampilkan Logo', 'display' => $yn($v['invoice_show_logo']), 'tone' => $v['invoice_show_logo'] ? 'success' : 'neutral'],
                ['label' => 'Tampilkan Tanda Tangan', 'display' => $yn($v['invoice_show_signature']), 'tone' => $v['invoice_show_signature'] ? 'success' : 'neutral'],
                ['label' => 'Tampilkan Stempel', 'display' => $yn($v['invoice_show_stempel']), 'tone' => $v['invoice_show_stempel'] ? 'success' : 'neutral'],
                ['label' => 'Template HTML', 'display' => $v['invoice_template_html'] !== '' ? 'Kustom' : 'Bawaan sistem'],
            ],
        ], ['type' => 'actions', 'items' => ['edit', 'preview-pdf']]];

        foreach (self::ASSETS as $k => [$setting, $label]) {
            $url = self::url($v[$setting]);
            $blocks[] = $url
                ? ['type' => 'image', 'title' => $label, 'url' => $url, 'height' => 120]
                : ['type' => 'text', 'title' => $label, 'text' => 'Belum diunggah.', 'tone' => 'neutral'];
        }
        $blocks[] = ['type' => 'actions', 'items' => array_merge(
            array_map(fn ($k) => 'upload-' . $k, array_keys(self::ASSETS)),
            array_values(array_filter(array_map(fn ($k) => $v[self::ASSETS[$k][0]] ? 'delete-' . $k : null, array_keys(self::ASSETS)))),
        )];

        $blocks[] = $this->previewBlock();

        return $blocks;
    }

    /** Pratinjau = HTML yang sama dengan PDF web (invoice terbaru). */
    private function previewBlock(): array
    {
        $invoice = Invoice::with(['customer.package', 'items', 'payments'])->latest()->first();
        if (!$invoice) {
            return ['type' => 'text', 'title' => 'Pratinjau', 'text' => 'Belum ada invoice untuk dipreview. Buat invoice terlebih dahulu.', 'tone' => 'info'];
        }
        try {
            $html = app(InvoiceTemplateService::class)->render($invoice);
        } catch (\Throwable $e) {
            return ['type' => 'text', 'title' => 'Pratinjau', 'text' => 'Pratinjau gagal dibuat: ' . $e->getMessage(), 'tone' => 'warning'];
        }
        // Gambar di HTML PDF memakai path disk (public/storage/..) → URL publik agar tampil di aplikasi.
        $html = str_replace(public_path('storage') . DIRECTORY_SEPARATOR, rtrim(Storage::disk('public')->url(''), '/') . '/', $html);
        $html = str_replace(public_path('storage') . '/', rtrim(Storage::disk('public')->url(''), '/') . '/', $html);

        return ['type' => 'html', 'title' => 'Pratinjau (' . $invoice->invoice_number . ')', 'html' => $html, 'height' => 900];
    }

    /** Field form web (nilai saat ini). */
    private function editFields(): array
    {
        $v = $this->values();
        return [
            Field::make('invoice_theme_color', 'Warna Tema')->type('color')->max(7)->default($v['invoice_theme_color'])
                ->help('Warna header, tabel, dan judul. Pilihan: ' . implode(' ', self::COLORS)),
            Field::make('invoice_header_text', 'Teks Header Invoice')->type('textarea')->max(500)->default($v['invoice_header_text']),
            Field::make('invoice_footer_text', 'Teks Footer Invoice')->type('textarea')->max(500)->default($v['invoice_footer_text']),
            Field::make('invoice_signature_name', 'Nama Penanda Tangan')->max(100)->default($v['invoice_signature_name']),
            Field::make('invoice_show_logo', 'Tampilkan Logo')->type('toggle')->default($v['invoice_show_logo']),
            Field::make('invoice_show_signature', 'Tampilkan Tanda Tangan')->type('toggle')->default($v['invoice_show_signature']),
            Field::make('invoice_show_stempel', 'Tampilkan Stempel')->type('toggle')->default($v['invoice_show_stempel']),
        ];
    }

    public function actions(): array
    {
        $actions = [
            RawAction::make('edit', 'Ubah Template')->route('settings.invoice-template.update')->icon('fa-pen')->global()
                ->params(fn () => [])->fields($this->editFields())
                ->input(function ($m, array $data) {
                    $v = $this->values();
                    $out = [];
                    foreach (['invoice_theme_color', 'invoice_header_text', 'invoice_footer_text', 'invoice_signature_name'] as $k) {
                        $out[$k] = array_key_exists($k, $data) ? ($data[$k] ?? '') : $v[$k];
                    }
                    foreach (['invoice_show_logo', 'invoice_show_signature', 'invoice_show_stempel'] as $k) {
                        $b = array_key_exists($k, $data) ? filter_var($data[$k], FILTER_VALIDATE_BOOLEAN) : $v[$k];
                        $out[$k] = $b ? '1' : '0';
                    }
                    return $out;
                }),
            Action::make('preview-pdf', 'Pratinjau PDF')->route('settings.invoice-template.preview')->method('GET')->download()
                ->icon('fa-file-pdf')->tone('neutral')->global()->params(fn () => []),
        ];
        foreach (self::ASSETS as $k => [$setting, $label, $up, $del, $help]) {
            $actions[] = Action::make('upload-' . $k, 'Unggah ' . $label)->route($up)->icon('fa-upload')->tone('neutral')->global()
                ->params(fn () => [])->fields([Field::make($setting, $label)->type('image')->required()->help($help)]);
        }
        foreach (self::ASSETS as $k => [$setting, $label, $up, $del]) {
            $actions[] = Action::make('delete-' . $k, 'Hapus ' . $label)->route($del)->method('DELETE')->icon('fa-trash')->tone('danger')->global()
                ->params(fn () => [])->confirm("Hapus {$label}?")
                ->visible(fn () => (bool) $this->values()[$setting]);
        }
        return $actions;
    }
}
