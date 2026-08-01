<?php

declare(strict_types=1);

use App\Intake\ThreadMatcher;

/*
|--------------------------------------------------------------------------
| ThreadMatcher::normalizeSubject — the subject-token fallback (FR-1.4)
|--------------------------------------------------------------------------
|
| Pure unit tests: no database, no application boot. Threading over headers and
| the end-to-end fallback are asserted with a database in tests/Feature/Intake
| (TC-INT-05 / TC-INT-06).
|
*/

it('strips reply and forward prefixes down to a stable token', function (string $input, string $expected) {
    expect(ThreadMatcher::normalizeSubject($input))->toBe($expected);
})->with([
    'plain' => ['Double charge on my invoice', 'double charge on my invoice'],
    'reply' => ['Re: Double charge on my invoice', 'double charge on my invoice'],
    'shouted reply' => ['RE: Double charge on my invoice', 'double charge on my invoice'],
    'stacked replies' => ['Re: RE: re: Double charge', 'double charge'],
    'numbered reply' => ['Re[2]: Double charge', 'double charge'],
    'forward' => ['Fwd: Double charge', 'double charge'],
    'short forward' => ['Fw: Double charge', 'double charge'],
    'german reply' => ['AW: Rechnung', 'rechnung'],
    'german forward' => ['WG: Rechnung', 'rechnung'],
    'french forward' => ['TR: Facture', 'facture'],
    'french reply' => ['Rép: Facture', 'facture'],
    'messy whitespace' => ['  Re:    Double   charge  ', 'double charge'],
]);

it('normalizes a blank or prefix-only subject to an empty token (never threads)', function (string $input) {
    expect(ThreadMatcher::normalizeSubject($input))->toBe('');
})->with([
    'empty' => [''],
    'spaces' => ['   '],
    'prefix only' => ['Re:'],
    'stacked prefixes only' => ['Re: Fwd:'],
]);

it('does not strip a lookalike word that is not a prefix', function () {
    expect(ThreadMatcher::normalizeSubject('Reference number 42'))->toBe('reference number 42')
        ->and(ThreadMatcher::normalizeSubject('Review of my order'))->toBe('review of my order');
});
