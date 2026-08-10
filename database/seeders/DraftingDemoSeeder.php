<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\Locale;
use App\Enums\MessageKind;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Models\Article;
use App\Models\CannedResponse;
use App\Models\Category;
use App\Models\Message;
use App\Models\SlaPolicy;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * Just enough data to walk the Sprint 3 demo script (§8) by hand: a French
 * ticket, an English help centre, and the accounts to sign in with.
 *
 * The article and ticket wording is chosen, not decorative. Full-text
 * retrieval only bridges languages on terms both sides share, so the French
 * customer writes "SEPA", "IBAN" and "PDF" — the vocabulary a real one would
 * use. Rewrite the ticket in purely French words and the demo correctly shows
 * the ungrounded banner instead; that is the documented limit, not a bug.
 *
 * The full ~120-ticket dataset (§8) is Sprint 4's `demo:reset`; this only
 * covers the drafting walkthrough.
 */
final class DraftingDemoSeeder extends Seeder
{
    private const PASSWORD = 'password';

    public function run(): void
    {
        // These accounts have a published password, so they must never exist on
        // a deployment holding real conversations. The public demo *is* a
        // production deployment, though, and published credentials are the
        // point of it — so the gate is the demo flag, not the environment
        // (FR-6.4, §7.1).
        if (App::environment('production') && ! Config::boolean('triagedesk.demo_mode')) {
            throw new RuntimeException('DraftingDemoSeeder needs TRIAGEDESK_DEMO_MODE to run in production.');
        }

        $this->users();
        $this->categories();
        $this->slaPolicies();
        $this->articles();
        $this->cannedResponses();
        $this->frenchTicket();
    }

    private function users(): void
    {
        User::firstOrCreate(
            ['email' => 'admin@triagedesk.test'],
            [
                'name' => 'Ada Admin',
                'password' => Hash::make(self::PASSWORD),
                'role' => UserRole::Admin,
                'locale' => Locale::English,
            ],
        );

        User::firstOrCreate(
            ['email' => 'guest@triagedesk.test'],
            [
                'name' => 'Gaby Guest',
                'password' => Hash::make(self::PASSWORD),
                'role' => UserRole::Guest,
                'locale' => Locale::English,
            ],
        );

        User::firstOrCreate(
            ['email' => 'agent@triagedesk.test'],
            [
                'name' => 'Alex Agent',
                'password' => Hash::make(self::PASSWORD),
                'role' => UserRole::Agent,
                'locale' => Locale::French,
            ],
        );
    }

    /**
     * Triage needs at least one active category to offer the classifier (§4.3).
     */
    private function categories(): void
    {
        foreach (['Billing' => 'billing', 'Technical' => 'technical', 'Account' => 'account', 'Other' => 'other'] as $name => $slug) {
            Category::firstOrCreate(['slug' => $slug], ['name' => $name, 'active' => true]);
        }
    }

    /**
     * Default first-response targets (FR-3.3). Without a policy row a ticket
     * has no deadline at all, so these ship as data rather than waiting for an
     * admin to discover the S8 form.
     */
    private function slaPolicies(): void
    {
        $targets = [
            TicketPriority::P1->value => 60,      // 1 h
            TicketPriority::P2->value => 240,     // 4 h
            TicketPriority::P3->value => 480,     // 1 working day
            TicketPriority::P4->value => 1440,    // 24 h
        ];

        foreach ($targets as $priority => $minutes) {
            SlaPolicy::firstOrCreate(['priority' => $priority], ['first_response_minutes' => $minutes]);
        }
    }

    private function articles(): void
    {
        $articles = [
            [
                'title' => 'SEPA direct debit rejected',
                'slug' => 'sepa-direct-debit-rejected',
                'body_md' => <<<'MD'
                    ## Why a SEPA direct debit is rejected

                    A SEPA mandate fails when the bank refuses the debit — most often an
                    incorrect IBAN, insufficient funds, or a mandate the customer cancelled.

                    1. Ask the customer to confirm the IBAN on their bank statement.
                    2. Check the mandate is still active in Billing → Mandates.
                    3. Retry the debit once the IBAN is corrected; there is no extra fee.

                    A rejected debit never suspends the account on its own.
                    MD,
                'published' => true,
            ],
            [
                'title' => 'Download a PDF invoice',
                'slug' => 'download-pdf-invoice',
                'body_md' => <<<'MD'
                    ## Downloading an invoice

                    Every invoice is available as a PDF from the billing page.

                    1. Open **Billing → Invoices**.
                    2. Choose the period.
                    3. Click **Download** to get the PDF.

                    Invoices stay available for 24 months.
                    MD,
                'published' => true,
            ],
            [
                'title' => 'Refund policy',
                'slug' => 'refund-policy',
                'body_md' => "## Refunds\n\nRefunds are issued to the original payment method within fourteen days.",
                'published' => true,
            ],
            [
                'title' => 'Shipping delays',
                'slug' => 'shipping-delays',
                'body_md' => "## Shipping\n\nParcels can be delayed during peak season.",
                'published' => true,
            ],
            [
                // Unpublished on purpose: shares the demo vocabulary, and proves
                // in the walkthrough that a draft never reaches the model (FR-4.1).
                'title' => 'SEPA runbook (internal draft)',
                'slug' => 'sepa-runbook-internal',
                'body_md' => "## Internal\n\nUnfinished SEPA PDF notes. This must never appear in a citation.",
                'published' => false,
            ],
        ];

        foreach ($articles as $article) {
            Article::firstOrCreate(['slug' => $article['slug']], $article);
        }
    }

    private function cannedResponses(): void
    {
        $snippets = [
            ['title' => 'Demande d’informations bancaires', 'body' => 'Pourriez-vous nous confirmer l’IBAN figurant sur votre relevé bancaire ?', 'locale' => Locale::French],
            ['title' => 'Clôture polie', 'body' => 'Nous restons à votre disposition. Bonne journée.', 'locale' => Locale::French],
            ['title' => 'Ask for bank details', 'body' => 'Could you confirm the IBAN shown on your bank statement?', 'locale' => Locale::English],
        ];

        foreach ($snippets as $snippet) {
            CannedResponse::firstOrCreate(['title' => $snippet['title']], $snippet);
        }
    }

    private function frenchTicket(): void
    {
        $ticket = Ticket::firstOrCreate(
            ['requester_email' => 'anna.muster@example.com', 'subject' => 'Prélèvement SEPA rejeté'],
            [
                'status' => TicketStatus::Open,
                'requester_name' => 'Anna Muster',
                // Set directly rather than by triage: the drafting walkthrough
                // should not depend on spending tokens first.
                'language' => 'fr',
                'category_id' => Category::where('slug', 'billing')->value('id'),
                'needs_manual_triage' => false,
            ],
        );

        if ($ticket->messages()->count() === 0) {
            Message::create([
                'ticket_id' => $ticket->id,
                'kind' => MessageKind::Customer,
                'from_email' => 'anna.muster@example.com',
                'body_text' => 'Bonjour, mon prélèvement SEPA a été rejeté ce mois-ci et je '
                    ."n'arrive pas non plus à télécharger ma facture PDF. Pouvez-vous m'aider ?",
            ]);
        }
    }
}
