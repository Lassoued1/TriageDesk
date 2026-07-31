<?php

declare(strict_types=1);

use App\Intake\Drivers\PostmarkInboundDriver;
use App\Intake\InboundEmail;
use Illuminate\Http\Request;

/*
|--------------------------------------------------------------------------
| PostmarkInboundDriver — parsing & signature (FR-1.1 / FR-1.7)
|--------------------------------------------------------------------------
|
| Pure unit tests: no database, no application boot. They exercise the parser
| against the fixture corpus and the HMAC signature check, so they stay green
| locally even before Postgres is available. TC-INT-01/02 and TC-SEC-02 are
| also asserted end-to-end over HTTP in tests/Feature/Intake.
|
*/

function inboundFixture(string $name): array
{
    $path = __DIR__.'/../../Fixtures/inbound/'.$name.'.json';

    return json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
}

function parseInbound(string $name): InboundEmail
{
    return (new PostmarkInboundDriver('secret'))->parse(inboundFixture($name));
}

// --- parsing ---------------------------------------------------------------

it('parses a full Postmark payload into a normalized email (TC-INT-01)', function () {
    $email = parseInbound('plain-text');

    expect($email->fromEmail)->toBe('anna.muster@example.com')
        ->and($email->fromName)->toBe('Anna Muster')
        ->and($email->subject)->toBe('Double charge on my June invoice')
        ->and($email->messageId)->toBe('<msg-anna-001@example.com>')
        ->and($email->resolvedText())->toContain('charged twice')
        ->and($email->attachments)->toBe([]);
});

it('falls back to stripped HTML when there is no text body (TC-INT-02)', function () {
    $email = parseInbound('html-only');

    expect($email->textBody)->toBeNull()
        ->and($email->htmlBody)->toContain('<strong>')
        ->and($email->resolvedText())->toContain('cannot log in')
        ->and($email->resolvedText())->not->toContain('<strong>');
});

it('decodes HTML entities and drops markup in the fallback text', function () {
    $text = parseInbound('html-entities')->resolvedText();

    expect($text)->toContain('«terms & conditions»')
        ->and($text)->not->toContain('<script>')
        ->and($text)->not->toContain('<p>');
});

it('extracts references and in-reply-to as message-ids', function () {
    $email = parseInbound('multiple-references');

    expect($email->references)->toBe([
        '<a-001@example.com>',
        '<b-002@triagedesk.test>',
        '<reply-agent-002@triagedesk.test>',
    ])->and($email->inReplyTo)->toBe('<reply-agent-002@triagedesk.test>');
});

it('returns null identifiers when the headers are absent', function () {
    $email = parseInbound('missing-message-id');

    expect($email->messageId)->toBeNull()
        ->and($email->inReplyTo)->toBeNull()
        ->and($email->references)->toBe([]);
});

it('substitutes a placeholder for an empty or whitespace subject', function () {
    expect(parseInbound('empty-subject')->resolvedSubject())->toBe('(no subject)')
        ->and(parseInbound('whitespace-subject')->resolvedSubject())->toBe('(no subject)');
});

it('treats an empty sender name as null', function () {
    expect(parseInbound('no-sender-name')->fromName)->toBeNull();
});

it('parses a minimal payload that omits FromFull, Headers and Attachments', function () {
    $email = parseInbound('minimal');

    expect($email->fromEmail)->toBe('barebones@example.com')
        ->and($email->fromName)->toBeNull()
        ->and($email->messageId)->toBeNull()
        ->and($email->attachments)->toBe([]);
});

it('parses attachment metadata', function () {
    $email = parseInbound('with-attachment');

    expect($email->attachments)->toHaveCount(1);
    expect($email->attachments[0]->filename)->toBe('receipt.pdf')
        ->and($email->attachments[0]->contentType)->toBe('application/pdf')
        ->and($email->attachments[0]->sizeBytes)->toBe(12)
        ->and($email->attachments[0]->contentBase64)->toBe('JVBERi0xLjQK');
});

it('preserves unicode in the sender name and body', function () {
    $email = parseInbound('emoji-and-unicode');

    expect($email->fromName)->toBe('山田太郎')
        ->and($email->resolvedText())->toContain('こんにちは')
        ->and($email->resolvedText())->toContain('🙏');
});

it('parses every fixture in the corpus without error', function () {
    $files = glob(__DIR__.'/../../Fixtures/inbound/*.json');

    expect(count($files))->toBeGreaterThanOrEqual(15);

    foreach ($files as $file) {
        $payload = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        $email = (new PostmarkInboundDriver('secret'))->parse($payload);

        expect($email->fromEmail)->not->toBe('')
            ->and($email->resolvedSubject())->not->toBe('');
    }
});

// --- signature verification (TC-SEC-02) ------------------------------------

function inboundRequest(string $body, ?string $signature): Request
{
    $request = Request::create('/webhooks/inbound-email', 'POST', [], [], [], [], $body);

    if ($signature !== null) {
        $request->headers->set('X-Webhook-Signature', $signature);
    }

    return $request;
}

it('accepts a correctly signed request (TC-SEC-02)', function () {
    $body = '{"Subject":"hi"}';
    $signature = base64_encode(hash_hmac('sha256', $body, 'top-secret', true));

    expect((new PostmarkInboundDriver('top-secret'))->verify(inboundRequest($body, $signature)))->toBeTrue();
});

it('rejects a tampered body (TC-SEC-02)', function () {
    $signature = base64_encode(hash_hmac('sha256', '{"Subject":"original"}', 'top-secret', true));

    expect((new PostmarkInboundDriver('top-secret'))->verify(inboundRequest('{"Subject":"tampered"}', $signature)))->toBeFalse();
});

it('rejects a missing signature header (TC-SEC-02)', function () {
    expect((new PostmarkInboundDriver('top-secret'))->verify(inboundRequest('{"Subject":"hi"}', null)))->toBeFalse();
});

it('rejects verification when no secret is configured (TC-SEC-02)', function () {
    $body = '{"Subject":"hi"}';
    $signature = base64_encode(hash_hmac('sha256', $body, 'top-secret', true));

    expect((new PostmarkInboundDriver(null))->verify(inboundRequest($body, $signature)))->toBeFalse();
});
