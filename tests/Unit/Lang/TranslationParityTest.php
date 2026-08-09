<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| TC-ADM-02 — EN/FR key parity (FR-6.3)
|--------------------------------------------------------------------------
|
| "Both locales maintained together" is a promise nobody keeps by discipline:
| a key added to one file and forgotten in the other renders the raw key path
| on screen, and only to the half of the audience that reads the other
| language. This test is what makes the promise hold.
|
*/

/**
 * The lang directory, resolved from this file rather than from the container:
 * the unit suite does not boot the application, and parity is a property of the
 * files on disk, not of a running app.
 */
function langDir(string $locale): string
{
    return dirname(__DIR__, 3).'/lang/'.$locale;
}

/**
 * Every key in a lang file, flattened to `file.a.b` paths.
 *
 * @return array<string, string>
 */
function flattenLang(string $locale): array
{
    $flat = [];

    foreach (glob(langDir($locale).'/*.php') ?: [] as $file) {
        $group = basename($file, '.php');
        $lines = require $file;

        $walk = function (array $node, string $prefix) use (&$walk, &$flat): void {
            foreach ($node as $key => $value) {
                $path = $prefix.'.'.$key;

                if (is_array($value)) {
                    $walk($value, $path);

                    continue;
                }

                $flat[$path] = (string) $value;
            }
        };

        $walk(is_array($lines) ? $lines : [], $group);
    }

    return $flat;
}

it('defines exactly the same keys in English and French (TC-ADM-02, FR-6.3)', function () {
    $en = flattenLang('en');
    $fr = flattenLang('fr');

    // Named both ways round: one list tells you what to translate, the other
    // what to delete, and a single symmetric-difference count tells you neither.
    expect(array_keys(array_diff_key($en, $fr)))->toBe([], 'Keys missing from the French translation')
        ->and(array_keys(array_diff_key($fr, $en)))->toBe([], 'Keys missing from the English translation')
        ->and($en)->not->toBeEmpty();
});

it('ships the same set of lang files per locale (FR-6.3)', function () {
    $files = static fn (string $locale): array => array_map(
        static fn (string $path): string => basename($path),
        glob(langDir($locale).'/*.php') ?: [],
    );

    expect($files('fr'))->toBe($files('en'));
});

it('keeps the same :placeholders in both locales (FR-6.3)', function () {
    $en = flattenLang('en');
    $fr = flattenLang('fr');
    $mismatched = [];

    foreach ($en as $key => $line) {
        // A translation that drops :seconds silently renders a sentence with a
        // hole in it — present, plausible, and wrong.
        preg_match_all('/:\w+/', $line, $source);
        preg_match_all('/:\w+/', $fr[$key] ?? '', $target);

        sort($source[0]);
        sort($target[0]);

        if ($source[0] !== $target[0]) {
            $mismatched[] = $key;
        }
    }

    expect($mismatched)->toBe([]);
});

it('leaves no translation blank (FR-6.3)', function () {
    foreach (['en', 'fr'] as $locale) {
        $blank = array_keys(array_filter(
            flattenLang($locale),
            static fn (string $line): bool => trim($line) === '',
        ));

        // An empty string is worse than a missing key: the fallback never fires,
        // so the UI just renders nothing where a label should be.
        expect($blank)->toBe([], "Blank lines in the {$locale} translation");
    }
});
