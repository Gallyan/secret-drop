<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Daily operator digest of one day's HTTP 5xx errors per route and failed scheduled tasks. */
class OperatorDigestMail extends Mailable
{
    use HasOperatorIdentity;
    use PrefixesSubjectWithEmoji;
    use Queueable;
    use SerializesModels;

    /** Routes listed in the mail; the remaining ones are only counted. */
    public const int MAX_LISTED_ROUTES = 10;

    /**
     * @param  string  $date  Day covered by the digest (Y-m-d).
     * @param  list<array{route: string, status: int, count: int}>  $serverErrors  Most frequent first.
     * @param  array<string, int>  $failedTasks  Failure count per task, most frequent first.
     */
    public function __construct(
        public string $date,
        public array $serverErrors,
        public array $failedTasks,
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->emojiSubject(self::WARNING_EMOJI, __('messages.email_operator_digest_subject', [
                'date' => $this->date,
                'app' => config_string('app.name', 'Secret Drop'),
            ])),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.operator-digest',
            text: 'emails.operator-digest-text',
            with: [
                'date' => $this->date,
                'serverErrorTotal' => array_sum(array_column($this->serverErrors, 'count')),
                'taskFailureTotal' => array_sum($this->failedTasks),
                'listedRoutes' => array_slice($this->serverErrors, 0, self::MAX_LISTED_ROUTES),
                'unlistedRouteCount' => max(0, count($this->serverErrors) - self::MAX_LISTED_ROUTES),
                'failedTasks' => $this->failedTasks,
                ...$this->operatorIdentity(),
            ],
        );
    }
}
