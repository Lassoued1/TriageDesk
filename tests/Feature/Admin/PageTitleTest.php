<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;

/*
|--------------------------------------------------------------------------
| Every screen names itself (WCAG 2.4.2)
|--------------------------------------------------------------------------
|
| Found by looking at the browser, not by a failing check: every tab read
| "Laravel". Two faults behind it — APP_NAME never changed from the skeleton
| default, and no full-page component set a title, so even once fixed all ten
| screens would have shared one name.
|
| Lighthouse scored the accessibility of these pages at 100 and said nothing:
| page titles sit in its SEO category, not its accessibility one.
|
*/

uses(RefreshDatabase::class);

/**
 * @return array<int, string>
 */
function titleOf(string $html): array
{
    preg_match('#<title>(.*?)</title>#s', $html, $m);

    return [trim($m[1] ?? '')];
}

it('titles every workspace screen after the screen, not the product (WCAG 2.4.2)', function (string $route, string $expected) {
    $agent = User::factory()->create(['role' => UserRole::Agent, 'locale' => 'en']);

    [$title] = titleOf($this->actingAs($agent)->get(route($route))->getContent() ?: '');

    // "Page — Product": a tab truncates from the right, so the distinguishing
    // half has to come first.
    expect($title)->toBe($expected.' — TriageDesk');
})->with([
    ['dashboard', 'Dashboards'],
    ['board', 'Board'],
    ['tickets.index', 'Tickets'],
    ['triage.queue', 'Manual triage queue'],
    ['articles.index', 'Help-centre articles'],
]);

it('titles the public screens too', function (string $route, string $expected) {
    [$title] = titleOf($this->get(route($route))->getContent() ?: '');

    expect($title)->toBe($expected.' — TriageDesk');
})->with([
    ['login', 'Sign in'],
    ['contact', 'Contact support'],
    ['privacy', 'Privacy'],
]);

it('titles a ticket after its subject, not after "ticket" (WCAG 2.4.2)', function () {
    $ticket = Ticket::factory()->create(['subject' => 'Charged twice this month (#042)']);

    [$title] = titleOf(
        $this->actingAs(User::factory()->create(['role' => UserRole::Agent]))
            ->get(route('tickets.show', $ticket))->getContent() ?: ''
    );

    // An agent with five tickets open picks the right tab from this alone.
    expect($title)->toBe('Charged twice this month (#042) — TriageDesk');
});

it('gives the demo landing its own name (S10)', function () {
    Config::set('triagedesk.demo_mode', true);

    [$title] = titleOf($this->get('/')->getContent() ?: '');

    expect($title)->toBe('Live demo — TriageDesk');
});

it('leaves no two screens sharing a title', function () {
    $agent = User::factory()->create(['role' => UserRole::Agent, 'locale' => 'en']);
    $titles = [];

    foreach (['dashboard', 'board', 'tickets.index', 'triage.queue', 'articles.index'] as $route) {
        $titles[] = titleOf($this->actingAs($agent)->get(route($route))->getContent() ?: '')[0];
    }

    // The original defect was not a missing title but ten identical ones, which
    // asserting each screen separately would not have caught.
    expect($titles)->toHaveCount(count(array_unique($titles)));
});

it('follows the reader’s language (FR-6.3)', function () {
    $agent = User::factory()->create(['role' => UserRole::Agent, 'locale' => 'fr']);

    [$title] = titleOf($this->actingAs($agent)->get(route('tickets.index'))->getContent() ?: '');

    expect($title)->toBe('Tickets — TriageDesk');
});
