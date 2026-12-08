<?php

namespace App\Mail;

use App\Models\User;
use App\Support\SystemSettings;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Sent once per period when an Organizer has used 80% of the certificate
 * quota, and once more when it is used up.
 */
class CertificateQuotaWarning extends Mailable
{
    use Queueable, SerializesModels;

    public string $pricingUrl;

    public string $periodEnd;

    /**
     * @param  array{limit: int, used: int, remaining: int, pending: int, percent: int, start: \Illuminate\Support\Carbon, end: \Illuminate\Support\Carbon}  $summary
     */
    public function __construct(
        public User $user,
        public int $level,
        public array $summary,
    ) {
        $this->pricingUrl = (string) config('payments.pricing_url');
        $this->periodEnd = SystemSettings::date($summary['end']);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->level >= 100
            ? 'Your e-Certificate quota is used up'
            : 'Your e-Certificate quota is almost used up');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.certificate-quota-warning');
    }
}
