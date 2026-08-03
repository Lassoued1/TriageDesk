<?php

declare(strict_types=1);

namespace App\Ai;

/**
 * The outcome of a successful structured-output completion (§4.3).
 *
 * $data is parsed, schema-conforming JSON — the application never sees or
 * parses free text from the model (invariant #4).
 */
final readonly class StructuredResult
{
    /**
     * @param  array<string, mixed>  $data  schema-conforming structured output
     */
    public function __construct(
        public array $data,
        public Usage $usage,
    ) {}
}
