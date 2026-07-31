<?php

declare(strict_types=1);

namespace App\Intake;

/**
 * A parsed inbound attachment, provider-agnostic. The binary is carried as
 * base64 until it is persisted to disk (FR-1.6, task 1.6).
 */
final readonly class InboundAttachment
{
    public function __construct(
        public string $filename,
        public string $contentType,
        public int $sizeBytes,
        public string $contentBase64,
    ) {}
}
