<?php

declare(strict_types=1);

use App\Livewire\Workspace\TicketList;
use App\Models\Category;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;

/*
|--------------------------------------------------------------------------
| TC-ANA-04 — CSV export (FR-5.4)
|--------------------------------------------------------------------------
|
| The requirement is that the export matches the filters, so the central test
| compares the file against the screen it was launched from rather than against
| a second hand-written query.
|
*/

uses(RefreshDatabase::class);

/**
 * @return list<list<string>>
 */
function csvOf(TestResponse $response): array
{
    $body = $response->streamedContent();
    $body = str_starts_with($body, "\u{FEFF}") ? substr($body, 3) : $body;

    $handle = fopen('php://memory', 'r+b');
    fwrite($handle, $body);
    rewind($handle);

    $rows = [];

    while (($row = fgetcsv($handle, escape: '')) !== false) {
        $rows[] = $row;
    }

    fclose($handle);

    return $rows;
}

/**
 * A cell by column name, so a reordered header does not silently change what a
 * test is asserting about.
 *
 * @param  list<list<string>>  $rows
 */
function cell(array $rows, int $row, string $column): string
{
    return $rows[$row][array_flip($rows[0])[$column]];
}

// --------------------------------------------------------------- tickets

it('exports exactly the rows the filtered screen shows (TC-ANA-04, FR-5.4)', function () {
    $agent = User::factory()->create();
    $billing = Category::factory()->create(['name' => 'Billing']);
    $technical = Category::factory()->create(['name' => 'Technical']);

    $wanted = Ticket::factory()->create(['category_id' => $billing->id, 'language' => 'fr']);
    Ticket::factory()->create(['category_id' => $billing->id, 'language' => 'en']);
    Ticket::factory()->create(['category_id' => $technical->id, 'language' => 'fr']);

    $filters = ['category' => $billing->id, 'language' => 'fr'];

    $onScreen = Livewire::actingAs($agent)->test(TicketList::class, $filters)->viewData('tickets');
    $exported = csvOf($this->actingAs($agent)->get(route('exports.tickets', $filters)));

    // The same tickets, not merely the same number of them.
    expect(array_column(array_slice($exported, 1), 0))->toBe([$wanted->id])
        ->and($onScreen->pluck('id')->all())->toBe([$wanted->id]);
});

it('exports the whole table when no filter is set (FR-5.4)', function () {
    Ticket::factory()->count(3)->create();

    $rows = csvOf($this->actingAs(User::factory()->create())->get(route('exports.tickets')));

    expect($rows)->toHaveCount(4); // header + three tickets
});

it('leaves the requester address out of the file (NFR-4)', function () {
    Ticket::factory()->create(['requester_name' => 'Amélie Dupont', 'requester_email' => 'amelie@example.test']);

    $rows = csvOf($this->actingAs(User::factory()->create())->get(route('exports.tickets')));

    // An exported file is where personal data sprawls; the address answers none
    // of the questions this CSV is opened for, so it is not in it.
    expect($rows[0])->not->toContain('requester_email')
        ->and($rows[1])->toContain('Amélie Dupont')
        ->and($rows[1])->not->toContain('amelie@example.test');
});

it('defuses a spreadsheet formula planted in a ticket subject (FR-1.2)', function () {
    // Subjects arrive from a public form, and Excel runs a cell that opens with
    // "=". The export is aimed at an analyst's machine, so it must not carry it.
    Ticket::factory()->create(['subject' => '=HYPERLINK("http://evil.test","Invoice")']);

    $rows = csvOf($this->actingAs(User::factory()->create())->get(route('exports.tickets')));

    expect(cell($rows, 1, 'subject'))->toBe('\'=HYPERLINK("http://evil.test","Invoice")');
});

it('opens with a byte-order mark so Excel reads the accents (FR-6.3)', function () {
    Ticket::factory()->create(['subject' => 'Prélèvement refusé']);

    $body = $this->actingAs(User::factory()->create())->get(route('exports.tickets'))->streamedContent();

    expect($body)->toStartWith("\u{FEFF}")
        ->and($body)->toContain('Prélèvement refusé');
});

it('stamps every timestamp with its zone (FR-5.4)', function () {
    Ticket::factory()->create(['first_response_at' => null]);

    $rows = csvOf($this->actingAs(User::factory()->create())->get(route('exports.tickets')));

    // A bare local timestamp in a file that outlives its session is a time
    // nobody can place.
    expect(cell($rows, 1, 'created_at'))->toMatch('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2}$/')
        ->and(cell($rows, 1, 'first_response_at'))->toBe('');
});

// --------------------------------------------------------------- metrics

it('exports the dashboard figures for the requested window (TC-ANA-04, FR-5.1–5.3)', function () {
    Ticket::factory()->create([
        'created_at' => now()->subDays(2),
        'first_response_at' => now()->subDays(2)->addMinutes(20),
    ]);
    Ticket::factory()->create(['created_at' => now()->subDays(40)]); // outside a 7-day window

    $rows = csvOf($this->actingAs(User::factory()->create())->get(route('exports.metrics', ['days' => 7])));

    $value = function (string $metric) use ($rows): string {
        foreach ($rows as $row) {
            if ($row[1] === $metric && $row[2] === '') {
                return $row[3];
            }
        }

        return '';
    };

    $days = array_filter($rows, static fn (array $row): bool => $row[1] === 'tickets_opened');

    expect($value('window_days'))->toBe('7')
        // The 40-day-old ticket is not in the window, so it moves nothing.
        ->and($value('median_first_response_minutes'))->toBe('20')
        ->and($days)->toHaveCount(7)
        ->and(array_column($rows, 0))->toContain('ops', 'ai', 'cost');
});

it('falls back to the default window for a days value it cannot answer (FR-5.4)', function () {
    $rows = csvOf($this->actingAs(User::factory()->create())->get(route('exports.metrics', ['days' => 999])));

    // An arbitrary day count would quietly become an aggregate over everything.
    expect($rows[1][3])->toBe('30');
});

it('leaves an unmeasurable figure blank rather than zero (FR-5.1)', function () {
    Ticket::factory()->create(['first_response_at' => null]);

    $rows = csvOf($this->actingAs(User::factory()->create())->get(route('exports.metrics')));

    $median = array_values(array_filter($rows, static fn (array $row): bool => $row[1] === 'median_first_response_minutes'));

    // Zero minutes would read as "answered instantly".
    expect($median[0][3])->toBe('');
});

// ------------------------------------------------------------------ access

it('lets a guest export what a guest can already read (§6.7)', function () {
    $guest = User::factory()->guest()->create();

    $this->actingAs($guest)->get(route('exports.tickets'))->assertOk();
    $this->actingAs($guest)->get(route('exports.metrics'))->assertOk();
});

it('refuses both exports to a visitor who is not signed in (§6.7)', function () {
    $this->get(route('exports.tickets'))->assertRedirect(route('login'));
    $this->get(route('exports.metrics'))->assertRedirect(route('login'));
});
