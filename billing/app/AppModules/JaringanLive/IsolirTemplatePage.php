<?php

namespace App\AppModules\JaringanLive;

use App\AppModules\Action;
use App\AppModules\Field;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Mikrotik → Template Isolir (MikrotikController::isolirTemplate / isolirTemplateSave).
 * Isian template dibaca dari Setting grup `isolir_template` (sama dengan view web, termasuk default);
 * pratinjau = blok `html` statis meniru panel pratinjau web; simpan = aksi global
 * `mikrotik.isolir-template.save` (field terisi nilai sekarang; yang tidak dikirim tetap nilai lama).
 */
class IsolirTemplatePage extends LivePage
{
    /** key => [label, default] — sama dengan form & default view web. */
    public const FIELDS = [
        'isolir_header_title'    => ['Judul Utama', 'Layanan Internet Diisolir'],
        'isolir_header_subtitle' => ['Subjudul / Deskripsi', 'Akses internet Anda dibatasi sementara. Selesaikan tagihan untuk memulihkan layanan.'],
        'isolir_color_from'      => ['Warna Header (Awal)', '#dc2626'],
        'isolir_color_to'        => ['Warna Header (Akhir)', '#991b1b'],
        'isolir_step1'           => ['Langkah 1', '<strong>Bayar tagihan</strong> yang tertunggak melalui tombol <em>Bayar Sekarang</em> di atas, atau konfirmasi langsung ke CS.'],
        'isolir_step2'           => ['Langkah 2', '<strong>Kirim bukti pembayaran</strong> ke nomor WhatsApp CS di bawah agar dapat diproses lebih cepat.'],
        'isolir_step3'           => ['Langkah 3', 'Layanan internet Anda akan <strong>dipulihkan otomatis</strong> setelah pembayaran dikonfirmasi oleh tim kami.'],
        'isolir_footer_text'     => ['Teks Footer', ''],
    ];

    /** @var array<string,string>|null nilai tersimpan (per instance = per request) */
    private ?array $values = null;
    private ?string $banner = null;

    public function key(): string { return 'mikrotik-isolir-template'; }
    public function menuRoutes(): array { return ['mikrotik.isolir-template']; }
    public function title(): string { return 'Template Isolir'; }
    public function icon(): string { return 'fa-paint-brush'; }

    /** Nilai seperti `$g()` di view: `$s->get(key)?->value ?? default`. */
    public function values(): array
    {
        if ($this->values !== null) return $this->values;
        $s = Setting::getGroup('isolir_template');
        $out = [];
        foreach (self::FIELDS as $k => [, $def]) $out[$k] = (string) ($s->get($k)?->value ?? $def);
        $this->banner = $s->get('isolir_banner_image')?->value ?: null;
        return $this->values = $out;
    }

    private function footerText(array $v): string
    {
        return $v['isolir_footer_text'] !== ''
            ? $v['isolir_footer_text']
            : '© ' . date('Y') . ' ' . setting('company_name', config('app.name')) . '. Semua hak dilindungi.';
    }

    public function blocks(User $user, Request $request): array
    {
        $v = $this->values();
        $bannerUrl = $this->banner ? storage_url($this->banner) : null;

        $blocks = [
            ['type' => 'text', 'tone' => 'info', 'text' => 'Kustomisasi teks, warna, dan gambar yang tampil di halaman isolir pelanggan. Ubah lewat tombol "Simpan Template".'],
            ['type' => 'html', 'title' => 'Pratinjau Halaman', 'height' => 640, 'html' => $this->previewHtml($v, $bannerUrl)],
            ['type' => 'kv', 'title' => 'Isian Template', 'items' => array_values(array_map(fn ($k) => [
                'label' => self::FIELDS[$k][0],
                'display' => $v[$k] !== '' ? strip_tags($v[$k]) : ($k === 'isolir_footer_text' ? '(default) ' . $this->footerText($v) : '-'),
            ], array_keys(self::FIELDS)))],
        ];
        $blocks[] = ['type' => 'kv', 'title' => 'Gambar Banner / Logo', 'items' => [
            ['label' => 'Banner', 'display' => $this->banner ? basename($this->banner) : 'Belum ada gambar'],
        ]];
        if ($bannerUrl) $blocks[] = ['type' => 'image', 'url' => $bannerUrl, 'height' => 120];
        $blocks[] = ['type' => 'actions', 'items' => ['save']];

        return $blocks;
    }

    /** HTML mandiri (CSS inline) meniru panel "Preview Halaman" web. */
    private function previewHtml(array $v, ?string $bannerUrl): string
    {
        $e = fn ($s) => e((string) $s);
        $from = preg_match('/^#[0-9a-fA-F]{3,8}$/', $v['isolir_color_from']) ? $v['isolir_color_from'] : '#dc2626';
        $to = preg_match('/^#[0-9a-fA-F]{3,8}$/', $v['isolir_color_to']) ? $v['isolir_color_to'] : '#991b1b';
        $steps = '';
        foreach (['isolir_step1', 'isolir_step2', 'isolir_step3'] as $i => $k) {
            // Langkah boleh HTML (sama dengan web: {!! !!}); skrip/atribut event dibuang untuk pratinjau.
            $html = strip_tags($v[$k], '<strong><b><em><i><u><br><a><span>');
            $html = preg_replace('/\son\w+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $html);
            $steps .= '<div style="display:flex;gap:10px;align-items:flex-start;margin-bottom:10px">'
                . '<div style="width:20px;height:20px;border-radius:50%;background:' . $from . ';color:#fff;font-size:11px;font-weight:700;display:flex;align-items:center;justify-content:center;flex-shrink:0">' . ($i + 1) . '</div>'
                . '<p style="margin:0;font-size:12px;color:#4b5563;line-height:1.5">' . $html . '</p></div>';
        }
        $banner = $bannerUrl ? '<img src="' . $e($bannerUrl) . '" style="width:64px;height:64px;object-fit:contain;border-radius:16px;background:rgba(255,255,255,.2);padding:8px;margin-bottom:12px">' : '';
        $row = fn ($l, $val) => '<div style="display:flex;justify-content:space-between;font-size:12px;margin-bottom:6px"><span style="color:#9ca3af">' . $l . '</span><span style="font-weight:600;color:#374151">' . $val . '</span></div>';

        return '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head>'
            . '<body style="margin:0;font-family:sans-serif;background:#fff">'
            . '<div style="padding:28px 20px;text-align:center;color:#fff;background:linear-gradient(135deg,' . $from . ' 0%,' . $to . ' 100%);display:flex;flex-direction:column;align-items:center">'
            . $banner
            . '<div style="width:64px;height:64px;border-radius:50%;background:rgba(255,255,255,.2);border:2px solid rgba(255,255,255,.3);display:flex;align-items:center;justify-content:center;margin-bottom:12px;font-size:28px">&#128246;</div>'
            . '<h2 style="margin:0 0 4px;font-size:20px">' . $e($v['isolir_header_title'] ?: 'Layanan Internet Diisolir') . '</h2>'
            . '<p style="margin:0;font-size:13px;opacity:.85;max-width:300px;line-height:1.5">' . $e($v['isolir_header_subtitle']) . '</p></div>'
            . '<div style="padding:16px 20px">'
            . '<div style="background:#f9fafb;border:1px solid #e5e7eb;border-radius:12px;padding:14px;margin-bottom:12px">'
            . '<p style="margin:0 0 8px;font-size:10px;font-weight:700;color:#9ca3af;text-transform:uppercase;letter-spacing:.05em">Informasi Pelanggan</p>'
            . $row('Nama', 'Budi Santoso') . $row('ID Pelanggan', 'PLG-001') . $row('Paket', 'Paket 20 Mbps')
            . $row('Status', '<span style="background:' . $from . ';color:#fff;border-radius:999px;padding:2px 8px;font-size:10px;font-weight:700">Diisolir</span>')
            . '</div>'
            . '<div style="background:#fef2f2;border:1px solid #fecaca;border-radius:12px;padding:14px;margin-bottom:12px">'
            . '<p style="margin:0 0 8px;font-size:10px;font-weight:700;color:#9ca3af;text-transform:uppercase">Tagihan Belum Lunas</p>'
            . '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px"><div><p style="margin:0;font-size:12px;font-weight:700;color:#dc2626;font-family:monospace">INV-2025-0001</p><p style="margin:0;font-size:10px;color:#9ca3af">01 Mei – 31 Mei 2025</p></div><p style="margin:0;font-size:16px;font-weight:700;color:#dc2626">Rp 150.000</p></div>'
            . '<div style="text-align:center;font-size:12px;font-weight:700;color:#fff;padding:10px;border-radius:8px;background:' . $from . '">Bayar Sekarang</div></div>'
            . '<div style="border:1px solid #f3f4f6;border-radius:12px;padding:14px;margin-bottom:12px">'
            . '<p style="margin:0 0 12px;font-size:10px;font-weight:700;color:#9ca3af;text-transform:uppercase">Cara Memulihkan Layanan</p>' . $steps . '</div>'
            . '<p style="text-align:center;font-size:11px;color:#9ca3af;padding:8px 0">' . $e($this->footerText($v)) . '</p>'
            . '</div></body></html>';
    }

    public function actions(): array
    {
        $v = $this->user ? $this->values() : array_map(fn ($f) => $f[1], self::FIELDS);
        $fields = [];
        foreach (self::FIELDS as $k => [$label, $def]) {
            $type = match (true) {
                str_starts_with($k, 'isolir_color_') => 'color',
                in_array($k, ['isolir_header_subtitle', 'isolir_step1', 'isolir_step2', 'isolir_step3'], true) => 'textarea',
                default => 'text',
            };
            $f = Field::make($k, $label)->type($type)->default($v[$k] ?? $def);
            if (str_starts_with($k, 'isolir_step')) $f->help('HTML diizinkan (<strong>, <em>, dll)');
            if ($k === 'isolir_footer_text') $f->placeholder('Kosongkan untuk teks default (© Tahun NamaPerusahaan)');
            $fields[] = $f;
        }
        $fields[] = Field::make('isolir_banner_image', 'Gambar Banner / Logo')->type('image')->help('JPG, PNG, WebP. Maks 2MB. Kosongkan bila tidak diganti.');
        $fields[] = Field::make('remove_banner_image', 'Hapus gambar banner')->type('toggle')->default(false);

        return [
            Action::make('save', 'Simpan Template')->route('mikrotik.isolir-template.save')->icon('fa-save')->global()
                ->fields($fields)
                // Form web selalu mengirim semua isian; yang tidak dikirim aplikasi = nilai tersimpan (bukan dikosongkan).
                ->input(fn ($m, array $data) => array_diff_key($this->values(), $data)),
        ];
    }
}
