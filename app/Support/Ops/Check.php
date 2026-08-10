<?php

declare(strict_types=1);

namespace App\Support\Ops;

/**
 * One go-live check (DEPLOYMENT §8.1).
 *
 * Three outcomes, not two. A warning is something an operator should look at
 * without it blocking a release — folding warnings into failures teaches people
 * to run the tool with a flag that ignores it, which is worse than not having
 * the check.
 */
final readonly class Check
{
    private function __construct(
        public string $name,
        public string $status,
        public string $detail,
    ) {}

    public static function pass(string $name, string $detail = ''): self
    {
        return new self($name, 'ok', $detail);
    }

    public static function warn(string $name, string $detail): self
    {
        return new self($name, 'warn', $detail);
    }

    public static function fail(string $name, string $detail): self
    {
        return new self($name, 'fail', $detail);
    }

    public function failed(): bool
    {
        return $this->status === 'fail';
    }
}
