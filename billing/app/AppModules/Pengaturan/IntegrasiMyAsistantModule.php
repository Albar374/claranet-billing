<?php

namespace App\AppModules\Pengaturan;

use App\AppModules\Action;
use App\AppModules\Field;
use App\AppModules\Pengaturan\Support\SettingsPage;
use App\Services\IntegrasiGateway;

/**
 * Pengaturan → Integrasi → MyAsistant (IntegrasiSettingController). Konfigurasi = update standar
 * (route web PUT tanpa parameter); status kunci + nomor terverifikasi tampil di detail, aksi cabut
 * verifikasi. Rotasi kunci TETAP di web: kunci baru hanya ditampilkan sekali lewat flash halaman web.
 */
class IntegrasiMyAsistantModule extends SettingsPage
{
    public function key(): string { return 'integrasi-myasistant'; }
    public function menuRoutes(): array { return ['integrasi-myasistant.index']; }
    public function title(): string { return 'MyAsistant'; }
    public function icon(): string { return 'fa-robot'; }

    protected function saveRoute(): string { return 'integrasi-myasistant.update'; }
    protected function saveMethod(): string { return 'PUT'; }

    /** Label sama dengan settings/integrasi-myasistant.blade.php. */
    protected function pageFields(): array
    {
        return [
            Field::make('enabled', 'Integrasi aktif')->type('toggle')
                ->help('Bila dimatikan, semua permintaan MyAsistant ditolak (503) tanpa perlu merotasi kunci.'),
            Field::make('rate_limit', 'Batas permintaan bot (per menit)')->type('number')->required()->min(10)->max(5000),
            Field::make('verif_mode', 'Syarat verifikasi nomor tidak terdaftar')->type('select')->required()->options([
                'salah_satu' => 'Salah satu: ID pelanggan ATAU nomor HP terdaftar',
                'id_kode'    => 'Ketat: ID pelanggan + 4 digit terakhir nomor terdaftar',
            ]),
            Field::make('verifikasi_jam', 'Lama verifikasi berlaku (jam)')->type('number')->required()->min(1)->max(720),
            Field::make('verif_max_wa', 'Maks. salah / nomor (per 30 menit)')->type('number')->required()->min(1)->max(50),
            Field::make('verif_max_id', 'Maks. salah / ID (per 60 menit)')->type('number')->required()->min(1)->max(100),
            Field::make('supervisor', 'Izinkan peran supervisor (alat jaringan)')->type('toggle'),
            Field::make('tiket_supervisor', 'Izinkan supervisor MEMBUAT tiket gangguan lewat chat')->type('toggle'),
            Field::make('teknisi', 'Izinkan peran teknisi (data satu pelanggan yang disebut)')->type('toggle'),
            Field::make('helpdesk', 'Izinkan peran helpdesk')->type('toggle'),
            Field::make('sales', 'Izinkan peran sales')->type('toggle'),
            Field::make('admin_staf', 'Izinkan peran admin kantor')->type('toggle'),
            Field::make('owner', 'Izinkan peran owner (ringkasan bisnis & analitik)')->type('toggle'),
            Field::make('putus_sesi', 'Izinkan bot memutus sesi PPPoE')->type('toggle'),
        ];
    }

    protected function current(): array
    {
        $out = [];
        foreach ($this->pageFields() as $f) {
            $out[$f->key()] = IntegrasiGateway::setting($f->key());
        }
        return $out;
    }

    private function verified(): array
    {
        try {
            return app(IntegrasiGateway::class)->verifiedSenders();
        } catch (\Throwable) {
            return [];
        }
    }

    protected function summary(): ?string
    {
        $st = IntegrasiGateway::status();
        return ($st['configured'] ? 'Kunci terpasang' : 'Kunci belum dibuat') . ' · ' . (int) $st['calls_24h'] . ' panggilan 24 jam';
    }

    protected function badge(): ?array
    {
        return self::activeBadge(IntegrasiGateway::enabled());
    }

    protected function sections(): array
    {
        $st = IntegrasiGateway::status();
        $row = fn ($l, $v) => ['label' => $l, 'value' => $v, 'display' => ($v === null || $v === '') ? '-' : (string) $v];
        $date = fn ($v) => $v ? Field::formatDate($v) : null;
        $sections = [['title' => 'Status Kunci Layanan', 'fields' => [
            $row('Kunci layanan', $st['configured'] ? 'Terpasang' : 'Belum dibuat'),
            $row('Dirotasi', $date($st['rotated_at'])),
            $row('Terakhir dipakai', $date($st['last_used_at'])),
            $row('Panggilan berhasil 24 jam', (string) (int) $st['calls_24h']),
            $row('Panggilan gagal 24 jam', (string) (int) $st['failed_24h']),
        ]]];
        $v = $this->verified();
        $sections[] = ['title' => 'Nomor Terverifikasi (' . count($v) . ')', 'fields' => array_map(fn ($s) => $row(
            $s['whatsapp'],
            collect($s['pelanggan'] ?? [])->map(fn ($p) => trim(($p['name'] ?? $p['nama'] ?? '') . ' ' . (isset($p['customer_id']) ? '(' . $p['customer_id'] . ')' : '')))->filter()->implode(', ')
                . ' · s/d ' . Field::formatDate($s['berlaku_sampai'])
        ), $v)];

        return $sections;
    }

    protected function extraActions(): array
    {
        $opts = collect($this->verified())->mapWithKeys(fn ($s) => [$s['whatsapp'] => $s['whatsapp']])->all();

        return [
            Action::make('revoke', 'Cabut Verifikasi Nomor')->route('integrasi-myasistant.verifikasi.destroy')->method('DELETE')
                ->icon('fa-user-xmark')->tone('danger')->params(fn () => [])
                ->visible(fn () => $opts !== [])
                ->fields([Field::make('whatsapp', 'Nomor WhatsApp')->type('select')->required()->options($opts)])
                ->confirm('Cabut verifikasi ID pelanggan untuk nomor ini?'),
        ];
    }
}
