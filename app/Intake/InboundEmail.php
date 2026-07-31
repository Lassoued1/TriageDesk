<?php

declare(strict_types=1);

namespace App\Intake;

use Illuminate\Support\Str;

/**
 * Normalized inbound email — the provider-agnostic shape every driver produces
 * (SPECIFICATION.md §6.5). Downstream intake (ticket + message creation,
 * threading in task 1.4) depends only on this, never on a provider payload.
 */
final readonly class InboundEmail
{
    /**
     * @param  list<string>  $references
     * @param  list<InboundAttachment>  $attachments
     */
    public function __construct(
        public string $fromEmail,
        public ?string $fromName,
        public string $subject,
        public ?string $textBody,
        public ?string $htmlBody,
        public ?string $messageId,
        public ?string $inReplyTo,
        public array $references,
        public array $attachments,
    ) {}

    /**
     * The plain-text body to store. Falls back to a tag-stripped HTML body when
     * the provider sent HTML only (TC-INT-02).
     */
    public function resolvedText(): string
    {
        if (filled($this->textBody)) {
            return $this->textBody;
        }

        if (filled($this->htmlBody)) {
            return trim(html_entity_decode(strip_tags($this->htmlBody), ENT_QUOTES | ENT_HTML5));
        }

        return '';
    }

    /**
     * A non-empty subject for the ticket; email subjects are frequently blank.
     */
    public function resolvedSubject(): string
    {
        return Str::of($this->subject)->trim()->whenEmpty(fn () => Str::of('(no subject)'))->value();
    }
}
