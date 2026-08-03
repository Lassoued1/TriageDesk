<?php

declare(strict_types=1);

use App\Ai\Prompts\TriagePrompt;
use App\Enums\AiCallPurpose;

/*
|--------------------------------------------------------------------------
| TriagePrompt — versioned prompt + strict schema (FR-2.1, §4.3/§4.5)
|--------------------------------------------------------------------------
|
| No DB: categories are passed in as slugs, config supplies model/caps. Pins
| the schema strictness and the cache-stable prefix the pipeline relies on.
|
*/

it('builds a triage request with the configured model, caps and purpose (FR-2.1)', function () {
    $request = app(TriagePrompt::class)->build('Double charge', 'I was billed twice.', ['billing', 'technical']);

    expect($request->model)->toBe(config('ai.models.triage'))
        ->and($request->maxTokens)->toBe((int) config('ai.max_tokens.triage'))
        ->and($request->purpose)->toBe(AiCallPurpose::Triage)
        ->and($request->cache)->toBeTrue()
        ->and($request->schemaName)->toBe('triage');
});

it('keeps the system prefix free of ticket content so the cache prefix stays stable (§4.5)', function () {
    $a = app(TriagePrompt::class)->build('Subject A', 'Body A', ['billing']);
    $b = app(TriagePrompt::class)->build('Subject B', 'Body B', ['billing']);

    expect($a->system)->toBe($b->system)
        ->and($a->system)->not->toContain('Subject A')
        ->and($a->userContent)->toContain('Subject A')
        ->and($a->userContent)->toContain('Body A');
});

it('injects active categories into a strict schema enum (FR-2.1, §4.3)', function () {
    $schema = app(TriagePrompt::class)->build('s', 'b', ['billing', 'account'])->schema;

    expect($schema)->toMatchArray([
        'type' => 'object',
        'additionalProperties' => false,
        'required' => ['category', 'priority', 'sentiment', 'language', 'summary'],
    ])
        ->and($schema)->toHaveKey('properties.category.properties.value.enum', ['billing', 'account'])
        ->and($schema)->toHaveKey('properties.category.additionalProperties', false);
});

it('constrains priority and sentiment to their enums (FR-2.1)', function () {
    $schema = app(TriagePrompt::class)->build('s', 'b', ['billing'])->schema;

    expect($schema)->toHaveKey('properties.priority.properties.value.enum', ['P1', 'P2', 'P3', 'P4'])
        ->and($schema)->toHaveKey('properties.sentiment.properties.value.enum', ['positive', 'neutral', 'negative']);
});

it('leaves language as a free ISO code, not an enum (§4.3)', function () {
    $schema = app(TriagePrompt::class)->build('s', 'b', ['billing'])->schema;

    expect($schema)->toHaveKey('properties.language.properties.value.type', 'string')
        ->and($schema)->not->toHaveKey('properties.language.properties.value.enum');
});

it('requires value and confidence on every labelled field (FR-2.1)', function () {
    $schema = app(TriagePrompt::class)->build('s', 'b', ['billing'])->schema;

    foreach (['category', 'priority', 'sentiment', 'language'] as $field) {
        expect($schema)->toHaveKey("properties.{$field}.required", ['value', 'confidence']);
    }
});

it('refuses to build without any active categories', function () {
    expect(fn () => app(TriagePrompt::class)->build('s', 'b', []))
        ->toThrow(InvalidArgumentException::class);
});
