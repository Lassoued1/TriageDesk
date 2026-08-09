<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Ticket;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * The ticket-list filter set (FR-3.1), owned in one place.
 *
 * The CSV export (FR-5.4) has to return exactly what the screen was showing, and
 * "exactly" cannot rest on two copies of the same four `if`s agreeing forever.
 * The component and the export build the same object and hand it the same
 * builder, so a filter added to one is a filter added to both.
 */
final readonly class TicketFilters
{
    public function __construct(
        public string $category = '',
        public string $priority = '',
        public string $assignee = '',
        public string $language = '',
    ) {}

    public static function fromRequest(Request $request): self
    {
        return new self(
            category: self::text($request, 'category'),
            priority: self::text($request, 'priority'),
            assignee: self::text($request, 'assignee'),
            language: self::text($request, 'language'),
        );
    }

    /**
     * @param  Builder<Ticket>  $query
     * @return Builder<Ticket>
     */
    public function apply(Builder $query): Builder
    {
        // Filters combine with AND; an empty one is absent rather than a match
        // on the empty string.
        return $query
            ->when($this->category !== '', fn (Builder $q) => $q->where('category_id', $this->category))
            ->when($this->priority !== '', fn (Builder $q) => $q->where('priority', $this->priority))
            ->when($this->assignee !== '', fn (Builder $q) => $q->where('assignee_id', $this->assignee))
            ->when($this->language !== '', fn (Builder $q) => $q->where('language', $this->language));
    }

    /**
     * The active filters as query-string parameters, for a link that carries the
     * current view somewhere else (the export button).
     *
     * @return array<string, string>
     */
    public function toQuery(): array
    {
        return array_filter([
            'category' => $this->category,
            'priority' => $this->priority,
            'assignee' => $this->assignee,
            'language' => $this->language,
        ], static fn (string $value): bool => $value !== '');
    }

    /**
     * `?category[]=x` arrives as an array; anything that is not a plain string
     * is treated as no filter at all rather than cast into one.
     */
    private static function text(Request $request, string $key): string
    {
        $value = $request->query($key);

        return is_string($value) ? $value : '';
    }
}
