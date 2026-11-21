<?php
namespace App\Services;

use App\Models\Invoice;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use chillerlan\QRCode\Output\QRGdImagePNG;

class InvoiceTemplateService
{
    private function generateQrCode(Invoice $invoice): string
    {
        return (new QRCode(new QROptions([
            'outputType'    => QRGdImagePNG::class,
            'outputBase64'  => true,
            'scale'         => 4,
            'quietzoneSize' => 2,
        ])))->render($invoice->publicUrl());
    }

    /**
     * Render invoice to HTML using custom template (if set) or default pdf.blade.php.
     */
    public function render(Invoice $invoice): string
    {
        $invoice->loadMissing(['customer.package', 'items', 'payments']);

        $templateHtml = setting('invoice_template_html');

        if (!$templateHtml) {
            // Fallback to the default Blade template
            $qrCode = $this->generateQrCode($invoice);
            return view('invoices.pdf', compact('invoice', 'qrCode'))->render();
        }

        return str_replace(
            array_keys($this->buildVars($invoice)),
            array_values($this->buildVars($invoice)),
            $templateHtml
        );
    }

    /**
     * Build all replacement variables for an invoice.
     */
    public function buildVars(Invoice $invoice): array
    {
        $invoice->loadMissing(['customer.package', 'items', 'payments']);

        $tc       = setting('invoice_theme_color', '#1e40af');
        $showLogo = setting('invoice_show_logo', '1') === '1';
        $showSig  = setting('invoice_show_signature', '1') === '1';
        $iLogo    = setting('invoice_logo') ?: ($showLogo ? setting('company_logo') : null);
        $iSig          = setting('invoice_signature');
        $iStempel      = setting('invoice_stempel');
        $iStempelLunas = $invoice->status === 'paid' ? setting('invoice_stempel_lunas') : null;
        $sigName       = setting('invoice_signature_name', '');

        $c = $invoice->customer;

        return [
            // Company
            '{company_name}'    => e(setting('company_name', config('app.name'))),
            '{company_address}' => e(setting('company_address', '')),
            '{company_phone}'   => e(setting('company_phone', '')),
            '{company_email}'   => e(setting('company_email', '')),
            '{header_text}'     => e(setting('invoice_header_text', '')),
            '{footer_text}'     => e(setting('invoice_footer_text', '')),
            '{theme_color}'     => $tc,

            // Logo
            '{logo}' => $this->buildLogoHtml($iLogo),

            // Invoice
            '{doc_title}'      => $invoice->status === 'paid' ? 'KWITANSI' : 'INVOICE',
            '{billing_label}'  => $invoice->status === 'paid' ? 'Diterima Dari' : 'Tagihan Untuk',
            '{invoice_number}' => e($invoice->invoice_number),
            '{invoice_date}'   => $invoice->invoice_date->format('d/m/Y'),
            '{due_date}'       => $invoice->due_date->format('d/m/Y'),
            '{due_date_long}'  => $invoice->due_date->isoFormat('D MMMM YYYY'),
            '{period}'         => $invoice->periodLabel(),
            '{period_start}'   => $invoice->period_start->format('d/m/Y'),
            '{period_end}'     => $invoice->period_end->format('d/m/Y'),
            '{status}'         => $invoice->status,
            '{status_label}'   => match($invoice->status) {
                'paid'    => 'Lunas',
                'unpaid'  => 'Belum Dibayar',
                'overdue' => 'Jatuh Tempo',
                'partial' => 'Dibayar Sebagian',
                default   => $invoice->status,
            },
            '{status_badge}'   => $this->buildStatusBadge($invoice, $iStempelLunas),

            // Customer
            '{customer_name}'    => e($c->name),
            '{customer_id}'      => e($c->customer_id),
            '{customer_phone}'   => e($c->phone ?? ''),
            '{customer_address}' => e($c->address ?? ''),
            '{package_name}'     => e($c->package?->name ?? '—'),

            // Amounts
            '{subtotal}'   => 'Rp ' . number_format($invoice->subtotal,         0, ',', '.'),
            '{tax_percent}'=> $invoice->tax_percent ?? 0,
            '{tax_amount}' => 'Rp ' . number_format($invoice->tax_amount,        0, ',', '.'),
            '{admin_fee}'  => 'Rp ' . number_format($invoice->admin_fee,         0, ',', '.'),
            '{discount}'   => 'Rp ' . number_format($invoice->discount_amount,   0, ',', '.'),
            '{total}'      => 'Rp ' . number_format($invoice->total_amount,      0, ',', '.'),
            '{paid_amount}'=> 'Rp ' . number_format($invoice->paid_amount,       0, ',', '.'),
            '{remaining}'  => 'Rp ' . number_format($invoice->remaining,         0, ',', '.'),
            '{notes}'      => e($invoice->notes ?? ''),
            '{print_date}' => now()->format('d/m/Y H:i'),

            // Complex blocks
            '{items_table}'     => $this->buildItemsTable($invoice, $tc),
            '{totals_table}'    => $this->buildTotalsTable($invoice, $tc),
            '{signature_block}' => $this->buildSignatureBlock($showSig, $iSig, $iStempel, $sigName, $invoice->notes ?? ''),
            '{watermark}'       => $this->buildWatermark($iStempelLunas, $invoice->status),
            '{qr_code}'         => '<img src="' . $this->generateQrCode($invoice) . '" style="width:72px;height:72px;display:block"><div style="font-size:8px;color:#9ca3af;margin-top:2px">Scan untuk lihat invoice</div>',
        ];
    }

    private function buildWatermark(?string $stempelLunasPath, string $status): string
    {
        if ($status !== 'paid' || !$stempelLunasPath) return '';
        $f = public_path('storage/' . $stempelLunasPath);
        if (!file_exists($f)) return '';
        // dompdf: position:absolute, transform rotate didukung tapi tidak translate
        // A4 595x842pt, padding 30px → tengah ~297, ~421; gambar 280px → left=157, top=281
        return '<div style="position:absolute;top:281px;left:157px;width:280px;height:280px;opacity:0.15;z-index:0;transform:rotate(-25deg)">'
            . '<img src="' . $f . '" style="width:280px;height:280px">'
            . '</div>';
    }

    private function buildStatusBadge(Invoice $invoice, ?string $stempelLunasPath): string
    {
        if ($stempelLunasPath) {
            $f = public_path('storage/' . $stempelLunasPath);
            if (file_exists($f)) {
                return '<div style="margin-top:8px;text-align:right">'
                    . '<img src="' . $f . '" style="max-height:100px;max-width:100px;display:inline-block;transform:rotate(-25deg)">'
                    . '</div>';
            }
        }

        $colors = [
            'paid'    => ['background:#dcfce7', 'color:#15803d', 'Lunas'],
            'unpaid'  => ['background:#fef9c3', 'color:#854d0e', 'Belum Dibayar'],
            'overdue' => ['background:#fee2e2', 'color:#b91c1c', 'Jatuh Tempo'],
            'partial' => ['background:#dbeafe', 'color:#1d4ed8', 'Dibayar Sebagian'],
        ];
        [$bg, $color, $label] = $colors[$invoice->status] ?? ['background:#f3f4f6', 'color:#374151', $invoice->status];

        return '<div style="margin-top:8px">'
            . '<span style="display:inline-block;padding:3px 10px;border-radius:12px;font-size:10px;font-weight:bold;' . $bg . ';' . $color . '">' . $label . '</span>'
            . '</div>';
    }

    private function buildLogoHtml(?string $path): string
    {
        if (!$path) return '';
        $file = public_path('storage/' . $path);
        if (!file_exists($file)) return '';
        return '<img src="' . $file . '" alt="Logo" style="height:44px;margin-bottom:6px;display:block">';
    }

    private function buildSignatureBlock(bool $showSig, ?string $sigPath, ?string $stempelPath, string $sigName, string $notes = ''): string
    {
        $companyName = e(setting('company_name', config('app.name')));
        $label       = e($sigName ?: $companyName);
        $tc          = setting('invoice_theme_color', '#1e40af');

        $sigImgHtml     = '';
        $stempelImgHtml = '';

        if ($showSig && $sigPath) {
            $f = public_path('storage/' . $sigPath);
            if (file_exists($f)) {
                $sigImgHtml = '<img src="' . $f . '" style="max-height:101px;max-width:270px;display:block;margin-bottom:2px">';
            }
        }

        if ($stempelPath) {
            $f = public_path('storage/' . $stempelPath);
            if (file_exists($f)) {
                $stempelImgHtml = '<img src="' . $f . '" style="max-height:115px;max-width:115px;display:block;margin-bottom:2px">';
            }
        }

        if (!$sigImgHtml && !$stempelImgHtml) {
            return '';
        }

        $notesHtml = '';
        if ($notes) {
            $notesHtml = '<div style="background:#f9fafb;border-left:3px solid ' . $tc . ';padding:8px 12px;font-size:10px;color:#555;margin-bottom:10px">'
                . '<strong>Catatan:</strong> ' . e($notes)
                . '</div>';
        }

        $rightCell = $stempelImgHtml . $sigImgHtml
            . '<div style="font-size:10px;border-top:1px solid #aaa;padding-top:4px;min-width:130px">'
            . $label . '</div>';

        return '<table style="width:100%;margin-top:6px;border-collapse:collapse"><tr>'
            . '<td style="vertical-align:top;padding-right:20px">'
            . $notesHtml
            . '<div style="font-size:9px;color:#999;margin-bottom:2px">Support By :</div>'
            . '<span style="font-size:18px;font-weight:bold;color:' . $tc . '">' . $companyName . '</span>'
            . '</td>'
            . '<td style="text-align:right;vertical-align:top;width:210px">'
            . $rightCell
            . '</td>'
            . '</tr></table>';
    }

    private function buildItemsTable(Invoice $invoice, string $tc): string
    {
        $h  = '<table style="width:100%;border-collapse:collapse;margin-bottom:16px">';
        $h .= '<thead><tr>';
        $h .= '<th style="background:' . $tc . ';color:#fff;padding:8px 10px;text-align:left;font-size:10px;text-transform:uppercase">Deskripsi</th>';
        $h .= '<th style="background:' . $tc . ';color:#fff;padding:8px 10px;text-align:center;font-size:10px;width:60px">Qty</th>';
        $h .= '<th style="background:' . $tc . ';color:#fff;padding:8px 10px;text-align:right;font-size:10px;width:130px">Total</th>';
        $h .= '</tr></thead><tbody>';
        foreach ($invoice->items as $item) {
            $h .= '<tr>';
            $h .= '<td style="padding:8px 10px;border-bottom:1px solid #e5e7eb">' . e($item->description) . '</td>';
            $h .= '<td style="padding:8px 10px;border-bottom:1px solid #e5e7eb;text-align:center">' . $item->quantity . '</td>';
            $h .= '<td style="padding:8px 10px;border-bottom:1px solid #e5e7eb;text-align:right;font-family:monospace">Rp ' . number_format($item->total_price, 0, ',', '.') . '</td>';
            $h .= '</tr>';
        }
        $h .= '</tbody></table>';
        return $h;
    }

    private function buildTotalsTable(Invoice $invoice, string $tc): string
    {
        $h  = '<div style="display:table;width:100%"><div style="display:table-cell"></div>';
        $h .= '<div style="display:table-cell;width:240px;vertical-align:top">';
        $h .= '<table style="width:100%;border-collapse:collapse">';
        $h .= '<tr><td style="padding:4px 0">Subtotal</td><td style="text-align:right;font-family:monospace">Rp ' . number_format($invoice->subtotal, 0, ',', '.') . '</td></tr>';
        if ($invoice->tax_amount > 0) {
            $h .= '<tr><td style="padding:4px 0">Pajak (' . $invoice->tax_percent . '%)</td><td style="text-align:right;font-family:monospace">Rp ' . number_format($invoice->tax_amount, 0, ',', '.') . '</td></tr>';
        }
        if ($invoice->admin_fee > 0) {
            $h .= '<tr><td style="padding:4px 0">Biaya Admin</td><td style="text-align:right;font-family:monospace">Rp ' . number_format($invoice->admin_fee, 0, ',', '.') . '</td></tr>';
        }
        if ($invoice->discount_amount > 0) {
            $h .= '<tr><td style="padding:4px 0;color:#16a34a">Diskon</td><td style="text-align:right;font-family:monospace;color:#16a34a">- Rp ' . number_format($invoice->discount_amount, 0, ',', '.') . '</td></tr>';
        }
        $h .= '<tr><td style="padding-top:8px;font-weight:bold;font-size:13px;color:' . $tc . ';border-top:2px solid ' . $tc . '">TOTAL</td>';
        $h .= '<td style="text-align:right;font-family:monospace;font-weight:bold;font-size:13px;color:' . $tc . ';border-top:2px solid ' . $tc . '">Rp ' . number_format($invoice->total_amount, 0, ',', '.') . '</td></tr>';
        if ($invoice->paid_amount > 0) {
            $h .= '<tr><td style="padding:4px 0;color:#16a34a">Sudah Dibayar</td><td style="text-align:right;font-family:monospace;color:#16a34a">Rp ' . number_format($invoice->paid_amount, 0, ',', '.') . '</td></tr>';
            if ($invoice->remaining > 0) {
                $h .= '<tr><td style="color:#dc2626;font-weight:bold">Sisa Tagihan</td><td style="text-align:right;font-family:monospace;color:#dc2626;font-weight:bold">Rp ' . number_format($invoice->remaining, 0, ',', '.') . '</td></tr>';
            }
        }
        $h .= '</table></div></div><div style="clear:both"></div>';
        return $h;
    }

    /**
     * Return the built-in default template as editable HTML string.
     */
    public function defaultTemplate(): string
    {
        return <<<'HTML'
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Invoice {invoice_number}</title>
<style>
* { margin: 0; padding: 0; box-sizing: border-box; }
body { font-family: 'DejaVu Sans', Arial, sans-serif; font-size: 11px; color: #333; }
.page { padding: 30px; position: relative; overflow: hidden; }

/* ── Header ── */
.header { display: table; width: 100%; margin-bottom: 30px; border-bottom: 2px solid {theme_color}; padding-bottom: 16px; }
.hd-left  { display: table-cell; vertical-align: top; }
.hd-right { display: table-cell; vertical-align: top; text-align: right; }
.company-name   { font-size: 18px; font-weight: bold; color: {theme_color}; }
.company-info   { font-size: 10px; color: #666; line-height: 1.6; margin-top: 6px; }
.invoice-title  { font-size: 24px; font-weight: bold; color: {theme_color}; }
.invoice-number { font-size: 12px; color: #666; font-family: 'Courier New', monospace; margin-top: 4px; }
.badge { display: inline; padding: 3px 10px; border-radius: 12px; font-size: 10px; font-weight: bold; }

/* ── Billing info ── */
.billing-grid { display: table; width: 100%; margin-bottom: 24px; }
.billing-col  { display: table-cell; width: 50%; vertical-align: top; }
.section-label    { font-size: 9px; color: #999; text-transform: uppercase; letter-spacing: 1px; margin-bottom: 6px; font-weight: bold; }
.detail-td-label  { color: #666; padding-right: 16px; padding-bottom: 3px; }

/* ── Footer ── */
.footer       { margin-top: 30px; display: table; width: 100%; border-top: 1px solid #e5e7eb; padding-top: 14px; }
.footer-left  { display: table-cell; font-size: 10px; color: #999; }
.footer-right { display: table-cell; text-align: right; font-size: 10px; color: #999; }
</style>
</head>
<body>
<div class="page">

  {watermark}

  <!-- ── Header: logo, nama perusahaan, nomor invoice ── -->
  <div class="header">
    <div class="hd-left">
      {logo}
      <div class="company-name">{company_name}</div>
      <div class="company-info">
        {company_address}<br>
        Telp: {company_phone} | Email: {company_email}
        <br><em>{header_text}</em>
      </div>
    </div>
    <div class="hd-right">
      <div class="invoice-title">{doc_title}</div>
      <div class="invoice-number">{invoice_number}</div>
      {status_badge}
    </div>
  </div>

  <!-- ── Info tagihan & detail invoice ── -->
  <div class="billing-grid">
    <div class="billing-col">
      <div class="section-label">{billing_label}</div>
      <p><strong>{customer_name}</strong></p>
      <p style="color:#666">{customer_id}</p>
      <p style="color:#666">{customer_phone}</p>
      <p style="color:#666">{customer_address}</p>
    </div>
    <div class="billing-col" style="padding-left:20px">
      <div class="section-label">Detail Invoice</div>
      <table>
        <tr><td class="detail-td-label">Tanggal:</td><td>{invoice_date}</td></tr>
        <tr><td class="detail-td-label">Jatuh Tempo:</td><td>{due_date}</td></tr>
        <tr><td class="detail-td-label">Periode:</td><td>{period}</td></tr>
        <tr><td class="detail-td-label">Paket:</td><td>{package_name}</td></tr>
      </table>
    </div>
  </div>

  <!-- ── Tabel item ── -->
  {items_table}

  <!-- ── Subtotal / Total ── -->
  {totals_table}

  <!-- ── Tanda tangan + stempel (kanan) & catatan + nama perusahaan (kiri) ── -->
  {signature_block}

  <!-- ── Footer ── -->
  <div class="footer">
    <div class="footer-left">{footer_text}<br>Dicetak: {print_date}</div>
    <div class="footer-right">{company_name}</div>
  </div>

</div>
</body>
</html>
HTML;
    }
}
