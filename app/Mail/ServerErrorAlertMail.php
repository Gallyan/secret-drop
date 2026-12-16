<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Immediate operator alert on an HTTP 5xx, sent at most once per throttle window; the daily digest lists them all. */
class ServerErrorAlertMail extends Mailable
{
    use HasOperatorIdentity;
    use PrefixesSubjectWithEmoji;
    use Queueable;
    use SerializesModels;

    /**
     * @param  string  $occurredAt  Time of the error, as shown to the operator (Y-m-d H:i:s, UTC).
     */
    public function __construct(
        public int $status,
        public string $route,
        public string $occurredAt,
        public int $throttleMinutes,
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->emojiSubject(self::CRITICAL_EMOJI, __('messages.email_server_error_alert_subject', [
                'status' => $this->status,
                'app' => config_string('app.name', 'Secret Drop'),
            ])),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.server-error-alert',
            text: 'emails.server-error-alert-text',
            with: [
                'status' => $this->status,
                'route' => $this->route,
                'occurredAt' => $this->occurredAt,
                'throttleMinutes' => $this->throttleMinutes,
                ...$this->operatorIdentity(),
            ],
        );
    }
}
