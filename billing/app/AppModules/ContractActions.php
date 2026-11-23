<?php

namespace App\AppModules;

use App\Support\Features\FieldIntegration;
use Illuminate\Database\Eloquent\Model;

/**
 * KONTRAK DIGITAL di modul tiket pemasangan aplikasi staf (teknisi & admin).
 * Field detail: status kontrak + "Link Tanda Tangan" (url — dibuka di HP teknisi agar pelanggan
 * tanda tangan di layar) + PDF. Aksi: siapkan link (tanpa WA) & kirim link via WA.
 * Semua kosong/tersembunyi bila fitur kontrak belum ada/aktif atau tiket belum punya pelanggan.
 */
trait ContractActions
{
    /** @var \WeakMap<Model, ?array>|null cache kartu kontrak per tiket (satu query per detail) */
    private ?\WeakMap $contractCards = null;

    protected function contractCardOf(?Model $ticket): ?array
    {
        if (!$ticket || $ticket->type !== 'pemasangan' || !$ticket->customer_id) return null;
        $this->contractCards ??= new \WeakMap();
        if (!isset($this->contractCards[$ticket])) {
            // isset() false juga untuk nilai null → bungkus supaya hasil null tetap ter-cache.
            $this->contractCards[$ticket] = ['card' => FieldIntegration::contractCard($ticket->customer)];
        }
        return $this->contractCards[$ticket]['card'];
    }

    /** @return Field[] */
    protected function contractFields(): array
    {
        if (!FieldIntegration::contractsEnabled()) return [];

        return [
            Field::make('contract_status', 'Status Kontrak')->value(fn ($m) => $this->contractCardOf($m)['label'] ?? null),
            Field::make('contract_number', 'No. Kontrak')->value(fn ($m) => $this->contractCardOf($m)['number'] ?? null),
            Field::make('contract_sign_url', 'Link Tanda Tangan')->type('url')
                ->help('Buka di HP ini supaya pelanggan tanda tangan langsung di layar')
                ->value(fn ($m) => $this->contractCardOf($m)['sign_url'] ?? null),
            Field::make('contract_pdf_url', 'PDF Kontrak')->type('url')->value(fn ($m) => $this->contractCardOf($m)['pdf_url'] ?? null),
        ];
    }

    /** @return Action[] aksi kontrak ke route web $openRoute / $sendRoute (dilewati bila route belum ada). */
    protected function contractActions(string $openRoute, string $sendRoute): array
    {
        if (!FieldIntegration::contractsEnabled()) return [];
        $out = [];
        if (\Illuminate\Support\Facades\Route::has($openRoute)) {
            $out[] = Action::make('contract-open', 'Buat Link Tanda Tangan Kontrak')->route($openRoute)->icon('fa-file-signature')->tone('primary')
                ->visible(fn ($m) => ($c = $this->contractCardOf($m)) !== null && !$c['signed'] && !$c['sign_url'])
                ->confirm('Siapkan kontrak berlangganan untuk ditandatangani pelanggan di HP ini? (tanpa kirim WA)');
        }
        if (\Illuminate\Support\Facades\Route::has($sendRoute)) {
            $out[] = Action::make('contract-send', 'Kirim Link Kontrak via WA')->route($sendRoute)->icon('fa-whatsapp')->tone('success')
                ->visible(fn ($m) => ($c = $this->contractCardOf($m)) !== null && !$c['signed'])
                ->confirm('Kirim link tanda tangan kontrak ke WhatsApp pelanggan?');
        }
        return $out;
    }
}
