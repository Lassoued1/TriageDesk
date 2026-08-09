<?php

declare(strict_types=1);

use App\Support\Similarity;

/*
|--------------------------------------------------------------------------
| TC-DRA-08 (unit half) — acceptance metric integrity (FR-4.7, §6.4)
|--------------------------------------------------------------------------
|
| The number behind the acceptance rate. If this drifts, the AI dashboard
| reports a quality signal that is not real.
|
*/

it('scores an untouched draft as 1.0 (FR-4.7)', function () {
    expect(Similarity::between('Hello, here is your refund.', 'Hello, here is your refund.'))
        ->toBe(1.0)
        ->and(Similarity::isUnedited(1.0))->toBeTrue();
});

it('scores a lightly edited draft above the unedited threshold (TC-DRA-08)', function () {
    $draft = 'Hello Anna, your invoice is attached. Let me know if you need anything else.';
    $sent = 'Hello Anna, your invoice is attached. Let me know if you need anything else!';

    $similarity = Similarity::between($draft, $sent);

    expect($similarity)->toBeGreaterThanOrEqual(0.95)
        ->and($similarity)->toBeLessThan(1.0)
        ->and(Similarity::isUnedited($similarity))->toBeTrue();
});

it('scores a rewritten draft below the threshold (TC-DRA-08)', function () {
    $draft = 'Hello Anna, your invoice is attached. Let me know if you need anything else.';
    $sent = 'Bonjour Anna, je vous confirme le remboursement sous quatorze jours.';

    $similarity = Similarity::between($draft, $sent);

    expect($similarity)->toBeLessThan(0.95)
        ->and(Similarity::isUnedited($similarity))->toBeFalse();
});

it('scores nothing in common as 0.0', function () {
    expect(Similarity::between('aaaa', 'bbbb'))->toBe(0.0);
});

it('handles an empty draft or an empty reply', function () {
    expect(Similarity::between('', ''))->toBe(1.0)
        ->and(Similarity::between('', 'Hello'))->toBe(0.0)
        ->and(Similarity::between('Hello', ''))->toBe(0.0);
});

it('measures beyond PHP levenshtein()’s 255-byte ceiling (FR-4.7)', function () {
    $draft = str_repeat('The refund will reach your account within fourteen days. ', 40);
    $sent = $draft.'Kind regards, Support.';

    // Built-in levenshtein() gives up here; a real draft is routinely this long,
    // so a silent -1 would have poisoned every acceptance figure.
    expect(mb_strlen($draft))->toBeGreaterThan(255)
        ->and(Similarity::between($draft, $sent))->toBeGreaterThan(0.95)
        ->and(Similarity::between($draft, $sent))->toBeLessThan(1.0);
});

it('counts characters, not bytes, so accents do not skew the score (FR-4.7)', function () {
    // "é" is two bytes: a byte-based distance would over-count every accent and
    // make French replies look more edited than identical English ones.
    $accented = Similarity::between('Réglé', 'Réglés');
    $plain = Similarity::between('Regle', 'Regles');

    expect($accented)->toBe($plain);
});
