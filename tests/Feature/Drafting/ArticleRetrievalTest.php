<?php

declare(strict_types=1);

use App\Enums\MessageKind;
use App\Models\Article;
use App\Models\DraftCitation;
use App\Models\Message;
use App\Models\ReplyDraft;
use App\Models\Ticket;
use App\Retrieval\ArticleRetriever;
use App\Retrieval\RetrievalResult;
use Illuminate\Foundation\Testing\RefreshDatabase;

/*
|--------------------------------------------------------------------------
| TC-DRA-02 — grounding retrieval (FR-4.2)
|--------------------------------------------------------------------------
|
| Top-4 published articles by weighted full-text search, and the citations the
| draft keeps of them. Runs on Postgres: the ranking is the database's, so
| there is nothing meaningful to assert against anything else.
|
*/

uses(RefreshDatabase::class);

function retriever(): ArticleRetriever
{
    return app(ArticleRetriever::class);
}

/**
 * @param  array<string, mixed>  $attributes
 */
function article(string $title, string $body, array $attributes = []): Article
{
    return Article::factory()->create([
        'title' => $title,
        'body_md' => $body,
        ...$attributes,
    ]);
}

it('returns at most the top four articles, best first (TC-DRA-02, FR-4.2)', function () {
    foreach (range(1, 6) as $i) {
        article("Invoice guide {$i}", "Invoice download and billing receipt help, part {$i}.");
    }

    $result = retriever()->forText('I cannot download my invoice from the billing page');

    expect($result->count())->toBe(4)
        ->and($result->grounded())->toBeTrue()
        ->and($result->hits[0]->rank)->toBe(1)
        ->and($result->hits[3]->rank)->toBe(4);

    $scores = array_map(fn ($hit): float => $hit->score, $result->hits);
    expect($scores)->toEqual(collect($scores)->sortDesc()->values()->all());
});

it('ranks a title match above the same term buried in the body (TC-DRA-02, FR-4.2)', function () {
    $inTitle = article('Chargeback handling', 'Contact the payment provider and wait for a decision.');
    article('General support hours', 'We answer on weekdays. A chargeback may take longer to resolve.');

    $result = retriever()->forText('How do I deal with a chargeback?');

    // Weight A on the title against weight B on the body — the whole point of
    // the weighted vector built in the articles migration.
    expect($result->count())->toBe(2)
        ->and($result->hits[0]->article->id)->toBe($inTitle->id)
        ->and($result->hits[0]->score)->toBeGreaterThan($result->hits[1]->score);
});

it('never retrieves an unpublished article (TC-DRA-01/02, FR-4.1)', function () {
    article('Refund policy', 'Refunds are issued within fourteen days.', ['published' => false]);

    expect(retriever()->forText('What is your refund policy?')->isEmpty())->toBeTrue();

    Article::sole()->update(['published' => true]);

    expect(retriever()->forText('What is your refund policy?')->grounded())->toBeTrue();
});

it('reports nothing found when no article is relevant (FR-4.6 groundwork)', function () {
    article('Refund policy', 'Refunds are issued within fourteen days of purchase.');

    $result = retriever()->forText('My parcel was delivered to the wrong street address');

    expect($result->isEmpty())->toBeTrue()
        ->and($result->grounded())->toBeFalse()
        ->and($result->topScore())->toBeNull();
});

it('does not let stop words alone ground a draft (FR-4.2)', function () {
    // The search vector uses the `simple` configuration, so these words *are*
    // indexed; they are stripped from the query side instead. Without that, a
    // polite greeting would match every article in the corpus.
    article('Refund policy', 'The refund is issued to the card that was used for the purchase.');

    expect(retriever()->forText('Bonjour, merci beaucoup par avance. The and of a for.')->isEmpty())->toBeTrue();
});

it('matches a French ticket against an English article on shared terms (FR-4.2, FR-4.4 groundwork)', function () {
    $sepa = article('SEPA direct debit mandate', 'How to set up a SEPA mandate for recurring payments.');
    article('Password reset', 'Use the reset link sent to your email address.');

    $result = retriever()->forText('Je voudrais mettre en place un mandat SEPA pour mes paiements');

    // Cross-language retrieval works on the terms both languages share — brand
    // and domain nouns. It is the reason the index is language-neutral, and the
    // reason semantic retrieval is on the roadmap (§12).
    expect($result->count())->toBe(1)
        ->and($result->hits[0]->article->id)->toBe($sepa->id);
});

it('builds the query from the subject, the summary and the newest customer message (FR-4.2)', function () {
    $ticket = Ticket::factory()->create(['subject' => 'Question', 'summary' => null]);
    Message::factory()->for($ticket)->create([
        'kind' => MessageKind::Customer,
        'body_text' => 'I need help with a chargeback on my card.',
        'created_at' => now()->subHour(),
    ]);

    $chargeback = article('Chargeback handling', 'What to do when a customer disputes a payment.');
    $shipping = article('Shipping delays', 'Parcels can be delayed during peak season.');

    expect(retriever()->forTicket($ticket)->hits[0]->article->id)->toBe($chargeback->id);

    // A newer customer message moves the conversation on; retrieval follows it.
    Message::factory()->for($ticket)->create([
        'kind' => MessageKind::Customer,
        'body_text' => 'Actually my parcel shipping is delayed, forget the rest.',
        'created_at' => now(),
    ]);

    expect(retriever()->forTicket($ticket)->hits[0]->article->id)->toBe($shipping->id);
});

it('returns nothing for a ticket with no usable text (FR-4.2)', function () {
    article('Refund policy', 'Refunds are issued within fourteen days.');

    $ticket = Ticket::factory()->create(['subject' => '...', 'summary' => null]);

    expect(retriever()->forTicket($ticket)->isEmpty())->toBeTrue();
});

it('logs the retrieved articles as citations with rank and score (TC-DRA-02, FR-4.2)', function () {
    article('Invoice download', 'Open the billing page to download an invoice.');
    article('Billing address', 'Change the billing address from your account settings.');

    $result = retriever()->forText('How do I download an invoice for my billing address?');
    $draft = ReplyDraft::factory()->ungrounded()->create();

    $draft->recordCitations($result);

    $citations = $draft->citations()->get();

    expect($citations)->toHaveCount($result->count())
        ->and($citations->pluck('rank')->all())->toBe(range(1, $result->count()))
        ->and($citations->pluck('article_id')->all())->toBe($result->articleIds())
        ->and($citations->first()?->article_title)->toBe($result->hits[0]->article->title)
        ->and($citations->first()?->score)->toEqualWithDelta($result->hits[0]->score, 0.00001)
        // The banner flag follows the retrieval outcome (FR-4.6).
        ->and($draft->fresh()?->grounded)->toBeTrue();
});

it('replaces the citations when a draft is regenerated (FR-4.2)', function () {
    $draft = ReplyDraft::factory()->create();
    DraftCitation::factory()->for($draft, 'replyDraft')->create(['rank' => 1]);

    article('Refund policy', 'Refunds are issued within fourteen days.');
    $fresh = retriever()->forText('What is the refund policy?');

    $draft->recordCitations($fresh);

    expect($draft->citations()->count())->toBe(1)
        ->and($draft->citations()->first()?->article_title)->toBe('Refund policy');
});

it('flags a draft as ungrounded when retrieval found nothing (FR-4.6)', function () {
    $draft = ReplyDraft::factory()->create(['grounded' => true]);

    $draft->recordCitations(RetrievalResult::empty());

    expect($draft->citations()->count())->toBe(0)
        ->and($draft->fresh()?->grounded)->toBeFalse();
});

it('keeps a citation readable after its article is deleted (FR-4.2, audit)', function () {
    $article = article('Refund policy', 'Refunds are issued within fourteen days.');
    $draft = ReplyDraft::factory()->create();
    $draft->recordCitations(retriever()->forText('refund policy'));

    $article->delete();

    $citation = $draft->citations()->sole();
    expect($citation->article_id)->toBeNull()
        ->and($citation->article_title)->toBe('Refund policy');
});
