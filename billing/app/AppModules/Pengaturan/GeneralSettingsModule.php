<?php

namespace App\AppModules\Pengaturan;

use App\AppModules\Action;
use App\AppModules\Field;
use App\AppModules\Pengaturan\Support\PengaturanModule;
use App\AppModules\Pengaturan\Support\RawAction;
use App\AppModules\Pengaturan\Support\VirtualRow;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Pengaturan → Sistem → Pengaturan Umum (SettingController::index/update). Tiap pengaturan pada
 * halaman web = satu baris (grup & label sama dengan web, termasuk seksi tetap: pindah pelanggan,
 * invoice pelanggan baru, kontak aplikasi, poin teknisi, Turnstile). Ubah = aksi "Ubah" yang
 * mengirim HANYA key baris itu ke settings.update (web menyimpan setiap key yang dikirim).
 * Kunci rahasia disensor; dikosongkan = tidak dikirim (tetap).
 * Aksi global: tema tampilan (per user), logo, favicon, suara notifikasi.
 */
class GeneralSettingsModule extends PengaturanModule
{
    private const COLS = ['grp' => 'VARCHAR(60)', 'grp_label' => 'VARCHAR(120)', 'title' => 'VARCHAR(255)', 'type' => 'VARCHAR(20)',
        'value' => 'VARCHAR(10000)', 'options' => 'VARCHAR(2000)', 'description' => 'VARCHAR(1000)'];

    /** Sama dengan $groupLabels / $labelOverrides / $excludedKeys di settings/index.blade.php. */
    private const GROUP_LABELS = ['general' => 'Informasi & Konfigurasi Umum', 'multi_company' => 'Multi-Perusahaan (Perusahaan A & B)'];
    private const LABELS = [
        'app_name' => 'Nama Aplikasi', 'company_name' => 'Nama Perusahaan', 'company_a_name' => 'Nama Perusahaan A (Database Utama)',
        'company_b_name' => 'Nama Perusahaan B (Database Kedua)', 'company_email' => 'Email Perusahaan', 'company_phone' => 'Nomor Telepon',
        'company_address' => 'Alamat Perusahaan', 'currency' => 'Mata Uang', 'tax_percent' => 'Pajak (%)', 'invoice_prefix' => 'Awalan Nomor Invoice',
        'invoice_due_days' => 'Jatuh Tempo Tagihan (Hari)', 'new_customer_due_hours' => 'Jatuh Tempo Invoice Pelanggan Baru (Jam)',
        'auto_suspend_days' => 'Toleransi Suspend (Hari)', 'auto_generate_invoice' => 'Generate Tagihan Otomatis', 'pppoe_domain' => 'Domain PPPoE',
        'default_billing_date' => 'Tanggal Tagihan Default (1-28)', 'default_use_admin_fee' => 'Gunakan Biaya Admin di Invoice',
    ];
    private const EXCLUDED = ['company_logo', 'company_favicon', 'test', 'point_dismantle', 'point_pemasangan', 'new_customer_due_hours', 'customer_transfer_enabled'];
    /** Sama dengan whereNotIn di SettingController::index. */
    private const HIDDEN_GROUPS = ['genieacs', 'payment_gateway', 'whatsapp_settings', 'invoice_template'];
    private const HIDDEN_KEYS = ['company_favicon', 'test', 'update_github_repo', 'update_github_branch', 'update_github_token', 'invoice_logo',
        'invoice_header_text', 'invoice_theme_color', 'invoice_footer_text', 'invoice_signature_name', 'invoice_show_logo', 'invoice_show_signature',
        'invoice_template_html', 'invoice_signature', 'invoice_stempel', 'invoice_stempel_lunas', 'invoice_show_stempel',
        'ai_provider', 'ai_api_key', 'ai_model', 'admin_theme', 'turnstile_site_key', 'turnstile_secret_key'];
    /** Kunci yang ditolak settings.update (dikelola halaman lain). */
    private const PROTECTED = ['midtrans_server_key', 'midtrans_client_key', 'xendit_server_key', 'xendit_api_key', 'xendit_webhook_token',
        'doku_client_id', 'doku_secret_key', 'doku_shared_key', 'update_github_token', 'update_github_repo', 'update_github_branch', 'ai_api_key'];
    /** Pengaturan yang dibuat otomatis SettingController::index bila belum ada. */
    private const AUTO = [
        'default_use_admin_fee' => ['1', 'boolean', 'general', 'Gunakan Biaya Admin di Invoice'],
        'require_location'      => ['1', 'boolean', 'general', 'Wajib Izin Lokasi (akses web)'],
        'lock_screen_timeout'   => ['60', 'number', 'general', 'Waktu Kunci Layar Otomatis (detik)'],
    ];
    public const THEMES = ['tailwind' => 'Tailwind (Default)', 'nextadmin' => 'NextAdmin', 'softui' => 'Soft UI', 'materio' => 'Materio', 'modernize' => 'Modernize', 'sneat' => 'Sneat'];

    public function key(): string { return 'settings-general'; }
    public function menuRoutes(): array { return ['settings.index']; }
    public function title(): string { return 'Pengaturan Umum'; }
    public function icon(): string { return 'fa-gear'; }

    private ?array $rowsCache = null;

    /** Baris sama dengan isi halaman web (urutan: seksi tetap admin, grup tabel, seksi tetap bawah, Turnstile). */
    private function settingRows(User $user): array
    {
        if ($this->rowsCache !== null) return $this->rowsCache;
        $rows = [];
        $add = function (string $key, string $label, string $type, $value, string $grp, string $grpLabel, ?string $desc = null, ?string $options = null) use (&$rows) {
            $rows[] = ['id' => $key, 'title' => $label, 'type' => $type, 'value' => $value, 'grp' => $grp, 'grp_label' => $grpLabel, 'description' => $desc, 'options' => $options];
        };

        if ($user->hasRole('Administrator') || $user->isDeveloper()) {
            $add('customer_transfer_enabled', 'Aktifkan fitur pindah pelanggan antar perusahaan', 'boolean', setting('customer_transfer_enabled', '0'),
                'transfer', 'Pindah Pelanggan Antar Perusahaan', 'Hanya Administrator/Developer; lintas-database & sulit dibatalkan.');
        }

        $all = Setting::orderBy('group')->whereNotIn('group', self::HIDDEN_GROUPS)->whereNotIn('key', self::HIDDEN_KEYS)->get()->keyBy('key');
        foreach (self::AUTO as $k => [$v, $t, $g, $l]) {
            if (!$all->has($k)) $all[$k] = new Setting(['key' => $k, 'value' => $v, 'type' => $t, 'group' => $g, 'label' => $l]);
        }
        foreach (['company_a_name' => \App\Services\CompanyContext::COMPANY_A, 'company_b_name' => \App\Services\CompanyContext::COMPANY_B] as $k => $cid) {
            if (!$all->has($k)) $all[$k] = new Setting(['key' => $k, 'value' => \App\Services\CompanyContext::COMPANIES[$cid]['name'], 'type' => 'text', 'group' => 'multi_company', 'label' => $k]);
        }
        foreach ($all->sortBy('group', SORT_STRING)->groupBy('group') as $group => $settings) {
            foreach ($settings as $s) {
                if (in_array($s->key, self::EXCLUDED, true)) continue;
                $add($s->key, self::LABELS[$s->key] ?? ($s->label ?: $s->key), (string) ($s->type ?: 'text'), $s->value,
                    (string) $group, self::GROUP_LABELS[$group] ?? ucwords(str_replace('_', ' ', (string) $group)), $s->description ?? null, $s->options ?? null);
            }
        }

        $add('new_customer_due_hours', 'Jatuh Tempo Invoice Bulan Depan (Jam)', 'number', setting('new_customer_due_hours', 3), 'new_customer', 'Invoice Pelanggan Baru (Tgl 26–Akhir Bulan)');
        $c = 'Kontak – Aplikasi Pelanggan';
        $add('contact_cs_name', 'Nama CS / Customer Service', 'text', setting('contact_cs_name', 'Customer Service'), 'contact', $c);
        $add('contact_cs_whatsapp', 'WhatsApp CS', 'text', setting('contact_cs_whatsapp', ''), 'contact', $c, '628xxxxxxxxxx (format internasional)');
        $add('contact_cs_phone', 'Telepon CS', 'text', setting('contact_cs_phone', ''), 'contact', $c);
        $add('contact_payment_name', 'Nama Admin Pembayaran', 'text', setting('contact_payment_name', 'Admin Pembayaran'), 'contact', $c);
        $add('contact_payment_whatsapp', 'WhatsApp Admin Pembayaran', 'text', setting('contact_payment_whatsapp', ''), 'contact', $c);
        $add('contact_payment_phone', 'Telepon Admin Pembayaran', 'text', setting('contact_payment_phone', ''), 'contact', $c);
        $add('contact_email', 'Email Kontak', 'text', setting('contact_email', setting('company_email', '')), 'contact', $c);
        $add('contact_hours', 'Jam Operasional', 'text', setting('contact_hours', 'Senin – Sabtu, 08.00 – 17.00'), 'contact', $c);
        $add('contact_address', 'Alamat Kantor', 'textarea', setting('contact_address', ''), 'contact', $c);
        $add('point_dismantle', 'Poin Tiket Dismantle', 'number', setting('point_dismantle', 2), 'points', 'Sistem Poin Teknisi');
        $add('point_pemasangan', 'Poin Tiket Pemasangan', 'number', setting('point_pemasangan', 10), 'points', 'Sistem Poin Teknisi');
        $add('turnstile_site_key', 'Site Key', 'text', setting('turnstile_site_key', ''), 'turnstile', 'Cloudflare Turnstile (Login)');
        $add('turnstile_secret_key', 'Secret Key', 'text', setting('turnstile_secret_key', ''), 'turnstile', 'Cloudflare Turnstile (Login)');

        // Kunci yang ditolak settings.update tidak bisa diubah dari halaman ini — tidak ditampilkan.
        $rows = array_values(array_filter($rows, fn ($r) => !in_array($r['id'], self::PROTECTED, true)));

        return $this->rowsCache = $rows;
    }

    public function query(User $user, Request $request): Builder
    {
        return VirtualRow::rows($this->settingRows($user), self::COLS);
    }

    public function defaultSort(): array { return ['sort_key', 'asc']; }
    public function searchable(): array { return ['id', 'title', 'grp_label', 'description']; }

    public function filters(): array
    {
        return [
            Field::make('grp', 'Grup')->type('select')->options(fn () => collect($this->settingRows($this->user ?? new User()))->pluck('grp_label', 'grp')->all()),
        ];
    }

    private static function display(Model $m): string
    {
        $v = $m->value;
        if (self::isSecret((string) $m->id)) return self::mask($v);
        if ($m->type === 'boolean') return $v ? 'Aktif' : 'Nonaktif';
        return ($v === null || $v === '') ? '-' : mb_strimwidth((string) $v, 0, 120, '…');
    }

    public function row(Model $model): array
    {
        return [
            'id'       => $model->id,
            'title'    => $model->title,
            'subtitle' => self::display($model),
            'badge'    => ['label' => $model->grp_label, 'tone' => 'neutral'],
            'meta'     => $model->description,
        ];
    }

    public function detailFields(): array
    {
        return [
            Field::make('title', 'Pengaturan'),
            Field::make('grp_label', 'Grup'),
            Field::make('value', 'Nilai')->display(fn ($v, $m) => $m ? self::display($m) : '-'),
            Field::make('id', 'Kunci'),
            Field::make('description', 'Keterangan'),
        ];
    }

    public function detail(Model $model): array
    {
        $out = parent::detail($model);
        foreach ($out['fields'] as &$f) {
            if ($f['key'] === 'value' && self::isSecret((string) $model->id)) $f['value'] = null;   // nilai asli rahasia tidak dikirim
        }
        return $out;
    }

    /** Field "Nilai" mengikuti tipe pengaturan baris (boolean/select/number/textarea/text). */
    private function valueField(?Model $m): Field
    {
        if (!$m) return Field::make('value', 'Nilai');
        $f = Field::make('value', $m->title)->help($m->description ?: null);
        if (self::isSecret((string) $m->id)) return $f->type('password')->help('Kosongkan = tetap');

        return match ($m->type) {
            'boolean'  => $f->type('toggle')->default((bool) $m->value),
            'select'   => $f->type('select')->default($m->value)->options(collect(explode(',', (string) $m->options))
                ->map(fn ($o) => trim($o))->filter(fn ($o) => $o !== '')->mapWithKeys(fn ($o) => [$o => $o])->all()),
            'number'   => $f->type('number')->default(is_numeric($m->value) ? $m->value + 0 : $m->value),
            'textarea' => $f->type('textarea')->default($m->value),
            default    => $f->default($m->value),
        };
    }

    public function actions(): array
    {
        $ctx = $this->contextModel();
        $u = $this->user;

        return [
            RawAction::make('edit', 'Ubah')->route('settings.update')->icon('fa-pen')->params(fn () => [])
                ->fields([$this->valueField($ctx)])
                ->input(function ($m, $data) {
                    if (!$m || !array_key_exists('value', $data)) return [];
                    $v = $data['value'];
                    if (self::isSecret((string) $m->id) && trim((string) $v) === '') return [];   // kosong = tetap
                    if ($m->type === 'boolean') $v = filter_var($v, FILTER_VALIDATE_BOOLEAN) ? '1' : '0';
                    return [(string) $m->id => is_bool($v) ? ($v ? '1' : '0') : ($v ?? '')];
                }),
            Action::make('theme', 'Tema Tampilan')->route('settings.theme')->icon('fa-palette')->tone('neutral')->global()->permission('view')
                ->params(fn () => [])
                ->fields([Field::make('admin_theme', 'Tema (hanya untuk akun Anda)')->type('select')->required()->options(self::THEMES)
                    ->default($u?->admin_theme ?: setting('admin_theme', 'tailwind'))]),
            Action::make('logo', 'Ganti Logo')->route('settings.logo.upload')->icon('fa-image')->tone('neutral')->global()
                ->params(fn () => [])
                ->fields([Field::make('company_logo', 'Logo Perusahaan')->type('image')->required()->help('PNG/JPG/SVG/WEBP, maks. 2 MB')]),
            Action::make('favicon', 'Ganti Favicon')->route('settings.favicon.upload')->icon('fa-star')->tone('neutral')->global()
                ->params(fn () => [])
                ->fields([Field::make('company_favicon', 'Favicon')->type('image')->required()->help('PNG/JPG/ICO/WEBP, maks. 512 KB')]),
            Action::make('notif-sound', 'Suara Notifikasi')->route('settings.notif-sound.upload')->icon('fa-volume-high')->tone('neutral')->global()
                ->params(fn () => [])
                ->fields([Field::make('notif_sound', 'File Audio')->type('file')->required()->help('MP3/WAV/OGG, maks. 1 MB')]),
        ];
    }
}
