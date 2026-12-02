<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class MonthlyFinanceReportMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  array<string, mixed>  $report
     */
    public function __construct(public readonly array $report)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Call Force AI — Monthly Finance Summary ({$this->report['month_label']})",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.monthly_finance_report',
            with: ['report' => $this->report],
        );
    }
}

