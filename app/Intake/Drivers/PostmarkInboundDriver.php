<?php

declare(strict_types=1);

namespace App\Intake\Drivers;

use App\Intake\Contracts\InboundMailDriver;
use App\Intake\InboundAttachment;
use App\Intake\InboundEmail;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Parses the Postmark inbound payload shape (SPECIFICATION.md §6.5).
 *
 * Signature verification uses HMAC-SHA256 over the raw request body, compared
 * in constant time against the `X-Webhook-Signature` header. Postmark itself
 * authenticates inbound hooks with HTTP Basic auth on the URL; keeping the
 * scheme behind this driver means swapping to Basic auth (Postmark) or the
 * timestamp+token scheme (Mailgun) is a driver change, not an intake change.
 */
final readonly class PostmarkInboundDriver implements InboundMailDriver
{
    public function __construct(private ?string $secret) {}

    public function verify(Request $request): bool
    {
        $signature = $request->header('X-Webhook-Signature');

        if (blank($this->secret) || ! is_string($signature) || blank($signature)) {
            return false;
        }

        $expected = base64_encode(hash_hmac('sha256', $request->getContent(), $this->secret, true));

        return hash_equals($expected, $signature);
    }

    public function parse(array $payload): InboundEmail
    {
        /** @var array<string, mixed> $from */
        $from = is_array($payload['FromFull'] ?? null) ? $payload['FromFull'] : [];
        $headers = $this->headerMap($payload['Headers'] ?? []);

        return new InboundEmail(
            fromEmail: $this->string($from['Email'] ?? $payload['From'] ?? ''),
            fromName: filled($from['Name'] ?? null) ? $this->string($from['Name']) : null,
            subject: $this->string($payload['Subject'] ?? ''),
            textBody: filled($payload['TextBody'] ?? null) ? $this->string($payload['TextBody']) : null,
            htmlBody: filled($payload['HtmlBody'] ?? null) ? $this->string($payload['HtmlBody']) : null,
            messageId: $headers['message-id'] ?? null,
            inReplyTo: $this->firstMessageId($headers['in-reply-to'] ?? null),
            references: $this->messageIds($headers['references'] ?? null),
            attachments: $this->attachments($payload['Attachments'] ?? []),
        );
    }

    /**
     * Postmark sends headers as a list of {Name, Value}; index them lower-cased.
     *
     * @return array<string, string>
     */
    private function headerMap(mixed $headers): array
    {
        if (! is_array($headers)) {
            return [];
        }

        $map = [];

        foreach ($headers as $header) {
            if (is_array($header) && isset($header['Name'], $header['Value'])) {
                $map[Str::lower($this->string($header['Name']))] = $this->string($header['Value']);
            }
        }

        return $map;
    }

    /**
     * Split a References / In-Reply-To value into individual message-ids.
     *
     * @return list<string>
     */
    private function messageIds(?string $value): array
    {
        if (blank($value)) {
            return [];
        }

        preg_match_all('/<[^>]+>/', $value, $matches);

        return $matches[0];
    }

    private function firstMessageId(?string $value): ?string
    {
        return $this->messageIds($value)[0] ?? null;
    }

    /**
     * @return list<InboundAttachment>
     */
    private function attachments(mixed $attachments): array
    {
        if (! is_array($attachments)) {
            return [];
        }

        $parsed = [];

        foreach ($attachments as $attachment) {
            if (! is_array($attachment)) {
                continue;
            }

            $parsed[] = new InboundAttachment(
                filename: $this->string($attachment['Name'] ?? 'attachment'),
                contentType: $this->string($attachment['ContentType'] ?? 'application/octet-stream'),
                sizeBytes: (int) ($attachment['ContentLength'] ?? 0),
                contentBase64: $this->string($attachment['Content'] ?? ''),
            );
        }

        return $parsed;
    }

    private function string(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
