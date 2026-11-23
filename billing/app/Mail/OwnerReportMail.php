<?php

namespace App\Mail;

use App\Models\OwnerReport;
use App\Support\Features\OwnerReport as OwnerReportFeature;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Email Laporan Owner (view features.owner-report.email) + lampiran PDF dari disk privat. Dikirim sinkron. */
class OwnerReportMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public OwnerReport $report,
        public array $reportData,
        public string $downloadUrl,
    ) {
    }

    public function envelope(): Envelope
    {
        $type = $this->report->period === 'monthly' ? 'Bulanan' : 'Mingguan';
        return new Envelope(
            subject: "Laporan Owner {$type} " . ($this->reportData['period_label'] ?? '') . ' — ' . ($this->reportData['company_name'] ?? config('app.name')),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'features.owner-report.email',
            with: ['data' => $this->reportData, 'downloadUrl' => $this->downloadUrl, 'report' => $this->report],
        );
    }

    public function attachments(): array
    {
        if (!$this->report->file_path) return [];
        return [
            Attachment::fromStorageDisk(OwnerReportFeature::DISK, $this->report->file_path)
                ->as(OwnerReportFeature::fileName($this->report))
                ->withMime('application/pdf'),
        ];
    }
}
