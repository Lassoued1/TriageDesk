<?php

declare(strict_types=1);

use App\Models\Article;
use App\Models\Ticket;
use App\Models\User;
use App\Retrieval\ArticleRetriever;
use Database\Seeders\DraftingDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

/*
|--------------------------------------------------------------------------
| Sprint 3 demo data (§8)
|--------------------------------------------------------------------------
|
| The demo script is only walkable if the seeded ticket actually retrieves the
| seeded articles. Cross-language retrieval hangs on shared vocabulary, so that
| is a property of the fixtures worth testing rather than rediscovering live.
|
*/

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(DraftingDemoSeeder::class);
});

it('seeds accounts for all three roles (§8)', function () {
    expect(User::where('email', 'agent@triagedesk.test')->exists())->toBeTrue()
        ->and(User::where('email', 'admin@triagedesk.test')->exists())->toBeTrue()
        ->and(User::where('email', 'guest@triagedesk.test')->exists())->toBeTrue();
});

it('seeds a French ticket that reaches two English articles (§8)', function () {
    $ticket = Ticket::where('subject', 'Prélèvement SEPA rejeté')->sole();

    $result = app(ArticleRetriever::class)->forTicket($ticket);
    $titles = array_map(fn ($hit): string => $hit->article->title, $result->hits);

    // The demo promises a French draft citing English sources; if the fixtures
    // stop matching, the walkthrough silently becomes the ungrounded one.
    expect($ticket->language)->toBe('fr')
        ->and($result->grounded())->toBeTrue()
        ->and($titles)->toContain('SEPA direct debit rejected')
        ->and($titles)->toContain('Download a PDF invoice');
});

it('keeps the unpublished article out of the demo retrieval (FR-4.1)', function () {
    $ticket = Ticket::where('subject', 'Prélèvement SEPA rejeté')->sole();

    $titles = array_map(
        fn ($hit): string => $hit->article->title,
        app(ArticleRetriever::class)->forTicket($ticket)->hits,
    );

    // Seeded on purpose with the demo's own vocabulary: it would be retrieved
    // if publishing were not enforced.
    expect(Article::where('slug', 'sepa-runbook-internal')->sole()->published)->toBeFalse()
        ->and($titles)->not->toContain('SEPA runbook (internal draft)');
});

it('is safe to run twice (§8)', function () {
    $this->seed(DraftingDemoSeeder::class);

    expect(Ticket::where('subject', 'Prélèvement SEPA rejeté')->count())->toBe(1)
        ->and(User::where('email', 'agent@triagedesk.test')->count())->toBe(1)
        ->and(Article::where('slug', 'refund-policy')->count())->toBe(1)
        // A re-seed must not stack duplicate customer messages on the ticket.
        ->and(Ticket::where('subject', 'Prélèvement SEPA rejeté')->sole()->messages()->count())->toBe(1);
});
