<?php

declare(strict_types=1);

namespace Vendor\LaravelAuthentication\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Mailable dispatching a signed email verification link upon registration.
 */
class EmailVerificationMail extends Mailable implements ShouldBeEncrypted
{
    use Queueable, SerializesModels;

    public ?string $queuedLocale = null;

    public function __construct(
        public readonly string $verificationUrl,
        public readonly int $expiryMinutes,
        public readonly ?Authenticatable $user = null
    ) {
        $this->queuedLocale ??= app()->getLocale();

        $queueConnection = config('authentication.mail.queue_connection');
        if ($queueConnection) {
            $this->onConnection((string) $queueConnection);
        }
    }

    public function envelope(): Envelope
    {
        if ($this->queuedLocale !== null) {
            app()->setLocale($this->queuedLocale);
        }

        $appName = (string) config('app.name', 'Laravel');
        $subject = "{$appName} — " . (string) __('authentication::messages.mail_verify_email_subject');

        return new Envelope(subject: $subject);
    }

    public function content(): Content
    {
        return new Content(
            view: 'authentication::emails.verify-email',
            with: [
                'verificationUrl' => $this->verificationUrl,
                'expiryMinutes'   => $this->expiryMinutes,
                'user'            => $this->user,
                'appName'         => config('app.name', 'Laravel'),
            ],
        );
    }
}
