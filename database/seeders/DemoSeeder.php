<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\AiCallPurpose;
use App\Enums\AiCallStatus;
use App\Enums\Locale;
use App\Enums\MessageKind;
use App\Enums\Sentiment;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Enums\TriageOutcome;
use App\Enums\UserRole;
use App\Models\ActivityLog;
use App\Models\AiCall;
use App\Models\Article;
use App\Models\Category;
use App\Models\Message;
use App\Models\ReplyDraft;
use App\Models\Ticket;
use App\Models\TriageResult;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * The public demo dataset (FR-6.4, SPECIFICATION.md §7.2).
 *
 * Builds on DraftingDemoSeeder — the accounts, categories, SLA policies and the
 * hand-written French SEPA walkthrough all come from there, so the Sprint 3 demo
 * script stays walkable inside the full dataset instead of becoming a second,
 * drifting copy of the same fixtures.
 *
 * Everything here is **deterministic**: proportions come from index arithmetic,
 * not from a random draw. A demo that reseeds nightly should present the same
 * numbers every morning — otherwise a README screenshot goes stale on its own
 * and a reviewer cannot tell a seeded quirk from a bug.
 *
 * Rows are written with forceCreate: the timestamps are the whole point of the
 * dataset, and `created_at` is not mass-assignable on any of these models.
 *
 * The AI rows are pre-computed on purpose — the demo must show triage output and
 * drafts without spending a token per visitor (§7.2, NFR-7).
 */
final class DemoSeeder extends Seeder
{
    private const TICKETS = 120;

    private const DAYS = 30;

    private const PASSWORD = 'password';

    public function run(): void
    {
        // The production guard lives in DraftingDemoSeeder, which runs first.
        $this->call(DraftingDemoSeeder::class);

        $this->agents();
        $this->helpCentre();
        $this->tickets();
    }

    /**
     * Three agents (§7.2) — the first is DraftingDemoSeeder's Alex Agent, so
     * only two more are needed. One works in English, one in French: the
     * per-user locale (FR-6.3) is worth showing, not merely supporting.
     */
    private function agents(): void
    {
        $agents = [
            ['email' => 'nadia@triagedesk.test', 'name' => 'Nadia Nord', 'locale' => Locale::French],
            ['email' => 'sam@triagedesk.test', 'name' => 'Sam Sud', 'locale' => Locale::English],
        ];

        foreach ($agents as $agent) {
            User::firstOrCreate(
                ['email' => $agent['email']],
                [
                    'name' => $agent['name'],
                    'password' => Hash::make(self::PASSWORD),
                    'role' => UserRole::Agent,
                    'locale' => $agent['locale'],
                ],
            );
        }
    }

    /**
     * Eleven more published articles on top of DraftingDemoSeeder's five, for
     * the ~15 the demo spec asks for.
     *
     * Nearly half are French. Retrieval only bridges languages on shared
     * vocabulary (§12), so a French corpus is what makes the French half of the
     * ticket set groundable at all — without it the demo would show the
     * ungrounded banner on three tickets out of five.
     */
    private function helpCentre(): void
    {
        $articles = [
            ['Reset your password', 'reset-your-password', "## Resetting a password\n\nUse **Account > Security > Reset password**. The link stays valid for one hour.\n\nIf it expires, request a new one; old links cannot be reused."],
            ['Two-factor authentication', 'two-factor-authentication', "## Two-factor authentication\n\nEnable 2FA under **Account > Security**. Keep the recovery codes: they are the only way back in if the device is lost."],
            ['Update your billing address', 'update-billing-address', "## Billing address\n\nChange it under **Billing > Details**. The new address appears on the next invoice, never on one already issued."],
            ['Cancel a subscription', 'cancel-subscription', "## Cancelling\n\nA cancellation takes effect at the end of the paid period. Access continues until then and no further charge is made."],
            ['Export your data', 'export-your-data', "## Exporting\n\n**Account > Privacy > Export** produces a CSV of your data within an hour. The link is emailed and expires after seven days."],
            ['The app is slow', 'app-is-slow', "## Slow performance\n\nMost slowness is a stale cached bundle. Reload with the cache cleared, then check the status page before reporting."],
            ['Prélèvement SEPA : mandat expiré', 'prelevement-sepa-mandat-expire', "## Mandat SEPA expiré\n\nUn mandat SEPA devient caduc après 36 mois sans prélèvement.\n\n1. Vérifiez la date du dernier prélèvement dans **Facturation > Mandats**.\n2. Signez un nouveau mandat depuis la même page.\n3. Le prélèvement repart au cycle suivant, sans frais."],
            ['Télécharger une facture', 'telecharger-une-facture', "## Factures\n\nChaque facture est disponible en PDF depuis **Facturation > Factures**. Les factures restent accessibles pendant 24 mois."],
            ['Réinitialiser son mot de passe', 'reinitialiser-mot-de-passe', "## Mot de passe oublié\n\nDemandez un lien depuis **Compte > Sécurité**. Le lien reste valable une heure et ne peut pas servir deux fois."],
            ['Délais de livraison', 'delais-de-livraison', "## Livraison\n\nComptez deux à quatre jours ouvrés. En période de forte affluence, un colis peut prendre jusqu'à une semaine."],
            ['Demander un remboursement', 'demander-un-remboursement', "## Remboursements\n\nLe remboursement est effectué sur le moyen de paiement d'origine sous quatorze jours."],
        ];

        foreach ($articles as [$title, $slug, $body]) {
            Article::firstOrCreate(['slug' => $slug], [
                'title' => $title,
                'body_md' => $body,
                'published' => true,
            ]);
        }
    }

    private function tickets(): void
    {
        // Only the walkthrough ticket should be here; anything more means the
        // set is already seeded and a re-run must not stack 120 on top of it.
        if (Ticket::query()->count() > 1) {
            return;
        }

        /** @var array<string, string> $categories */
        $categories = Category::query()->pluck('id', 'slug')->all();

        /** @var array<int, User> $agents */
        $agents = User::query()->where('role', UserRole::Agent)->orderBy('email')->get()->all();

        // One transaction for the whole set. Written row by row so every model
        // event fires exactly as it does in the app — the SLA deadlines below
        // are computed by the observer, not hardcoded — but committing each of
        // the ~900 statements separately turned a two-second seed into a
        // fifteen-second one, and this runs nightly.
        DB::transaction(function () use ($categories, $agents): void {
            for ($i = 0; $i < self::TICKETS; $i++) {
                $this->ticket($i, $categories, $agents);
            }
        });
    }

    /**
     * @param  array<string, string>  $categories
     * @param  array<int, User>  $agents
     */
    private function ticket(int $i, array $categories, array $agents): void
    {
        $openedAt = $this->openedAt($i);
        $language = $this->pick($i, ['fr', 'fr', 'fr', 'en', 'en']);           // ~60 / 40
        $category = $this->pick($i, ['billing', 'billing', 'billing', 'technical', 'technical', 'technical', 'account', 'account', 'other', 'other']);
        $priority = $this->pick($i, [TicketPriority::P3, TicketPriority::P2, TicketPriority::P3, TicketPriority::P1, TicketPriority::P4, TicketPriority::P2, TicketPriority::P3, TicketPriority::P4, TicketPriority::P2, TicketPriority::P3]);
        $sentiment = $this->pick($i, [Sentiment::Neutral, Sentiment::Negative, Sentiment::Neutral, Sentiment::Negative, Sentiment::Neutral, Sentiment::Positive, Sentiment::Negative, Sentiment::Neutral, Sentiment::Negative, Sentiment::Neutral]);
        $status = $this->pick($i, [TicketStatus::Resolved, TicketStatus::Resolved, TicketStatus::Open, TicketStatus::Resolved, TicketStatus::Closed, TicketStatus::Resolved, TicketStatus::Waiting, TicketStatus::Open, TicketStatus::Resolved, TicketStatus::New]);
        [$subject, $body] = $this->conversation($i, $language, $category);

        // Created without a first response so the observer computes sla_due_at
        // from the seeded policy (FR-3.3): the deadline is set at intake and the
        // answer lands afterwards, exactly as it does in the running app.
        $ticket = Ticket::forceCreate([
            'subject' => $subject,
            'status' => $status === TicketStatus::New ? TicketStatus::New : TicketStatus::Open,
            'priority' => $priority,
            'category_id' => $categories[$category] ?? null,
            'requester_name' => $this->requesterName($i, $language),
            'requester_email' => sprintf('client%02d@example.test', $i),
            'language' => $language,
            'sentiment' => $sentiment,
            'summary' => $this->summary($language, $category),
            'needs_manual_triage' => false,
            'created_at' => $openedAt,
            'updated_at' => $openedAt,
        ]);

        Message::forceCreate([
            'ticket_id' => $ticket->id,
            'kind' => MessageKind::Customer,
            'from_email' => $ticket->requester_email,
            'body_text' => $body,
            'created_at' => $openedAt,
            'updated_at' => $openedAt,
        ]);

        $this->triage($ticket, $category, $i, $openedAt);

        if ($status === TicketStatus::New) {
            return;
        }

        $agent = $agents[$i % max(count($agents), 1)];
        $ticket->assignee_id = $agent->id;

        $this->answer($ticket, $agent, $i, $openedAt, $status);
    }

    /**
     * Records the first response, the resolution and — for a few tickets — the
     * draft that produced the reply.
     */
    private function answer(Ticket $ticket, User $agent, int $i, Carbon $openedAt, TicketStatus $status): void
    {
        // Every eleventh answered ticket misses its target and one in
        // twenty-three is still unanswered past the deadline: the SLA panel is
        // only worth looking at if it has something to report (FR-5.1).
        $late = $i % 11 === 0;
        $unanswered = $i % 23 === 0;

        if (! $unanswered) {
            $repliedAt = $openedAt->copy()->addMinutes($late ? 540 + $i % 40 : 12 + $i % 45);

            $ticket->first_response_at = $repliedAt;

            $reply = Message::forceCreate([
                'ticket_id' => $ticket->id,
                'kind' => MessageKind::AgentReply,
                'author_id' => $agent->id,
                'body_text' => $this->replyText($ticket->language ?? 'en'),
                'created_at' => $repliedAt,
                'updated_at' => $repliedAt,
            ]);

            // A handful of pre-generated drafts (§7.2). Some were sent as
            // written and some were rewritten, so the acceptance rate (FR-5.2)
            // has both outcomes to average instead of a flat 100 %.
            if ($i % 7 === 0) {
                ReplyDraft::forceCreate([
                    'ticket_id' => $ticket->id,
                    'draft_text' => $this->replyText($ticket->language ?? 'en'),
                    'sent_text' => $reply->body_text,
                    'similarity' => $i % 21 === 0 ? 0.61 : 0.98,
                    'grounded' => $i % 5 !== 0,
                    'sent_by' => $agent->id,
                    'sent_message_id' => $reply->id,
                    'created_at' => $repliedAt,
                    'updated_at' => $repliedAt,
                ]);
            }
        }

        if (in_array($status, [TicketStatus::Resolved, TicketStatus::Closed], true)) {
            $ticket->status = $status;
            $ticket->resolved_at = $openedAt->copy()->addHours(4 + $i % 30);
            $ticket->closed_at = $status === TicketStatus::Closed ? $openedAt->copy()->addHours(30 + $i % 20) : null;
        } elseif ($status === TicketStatus::Waiting) {
            $ticket->status = TicketStatus::Waiting;
        }

        $ticket->save();

        // Same event name and payload shape TicketWorkflow writes, so a seeded
        // ticket's activity trail reads exactly like a worked one.
        ActivityLog::forceCreate([
            'ticket_id' => $ticket->id,
            'user_id' => $agent->id,
            'event' => 'assigned',
            'payload' => ['from' => null, 'to' => $agent->id],
            'created_at' => $openedAt,
            'updated_at' => $openedAt,
        ]);
    }

    /**
     * One pre-computed triage run per ticket, with the AI call that paid for it.
     */
    private function triage(Ticket $ticket, string $category, int $i, Carbon $openedAt): void
    {
        // Roughly one run in eight could not label the ticket on its own, which
        // is what the manual queue (S5) and the manual-triage rate (FR-5.2) are
        // there to show.
        $lowConfidence = $i % 8 === 3;
        $failed = $i % 37 === 5;
        $confidence = $lowConfidence ? 0.52 + ($i % 15) / 100 : 0.82 + ($i % 17) / 100;

        $call = AiCall::forceCreate([
            'purpose' => AiCallPurpose::Triage,
            'model' => 'claude-opus-4-8',
            'input_tokens' => 620 + $i % 180,
            'output_tokens' => 90 + $i % 40,
            // Zero, and left that way deliberately: our prompt prefix sits below
            // the provider's cacheable minimum, so a demo showing cache hits
            // would show something the running system cannot do (§4.5, FR-5.3).
            'cache_read_tokens' => 0,
            'cache_write_tokens' => 0,
            'cost_eur' => 0.0041 + ($i % 9) / 10000,
            'latency_ms' => 900 + $i % 700,
            'status' => $failed ? AiCallStatus::Error : AiCallStatus::Ok,
            'error_code' => $failed ? 'transient_server' : null,
            'created_at' => $openedAt,
            'updated_at' => $openedAt,
        ]);

        $outcome = match (true) {
            $failed => TriageOutcome::Failed,
            $lowConfidence => TriageOutcome::LowConfidence,
            default => TriageOutcome::Applied,
        };

        TriageResult::forceCreate([
            'ticket_id' => $ticket->id,
            'ai_call_id' => $call->id,
            // The slug the caller already has: reading $ticket->category here
            // would lazy-load the same row a hundred and twenty times.
            'category_value' => $category,
            'category_confidence' => round($confidence, 2),
            'priority_value' => $ticket->priority?->value,
            'priority_confidence' => round($confidence + 0.02, 2),
            'sentiment_value' => $ticket->sentiment?->value,
            'sentiment_confidence' => round($confidence + 0.04, 2),
            'language_value' => $ticket->language,
            'language_confidence' => 0.99,
            'summary' => $ticket->summary,
            'min_confidence' => round($confidence, 2),
            'outcome' => $outcome,
            'created_at' => $openedAt,
            'updated_at' => $openedAt,
        ]);

        if ($outcome !== TriageOutcome::Applied) {
            $ticket->needs_manual_triage = true;
            $ticket->save();
        }
    }

    /**
     * Spread evenly across the window, four a day, at plausible office hours.
     */
    private function openedAt(int $i): Carbon
    {
        $day = intdiv($i * self::DAYS, self::TICKETS);

        return now()
            ->subDays(self::DAYS - 1 - $day)
            ->startOfDay()
            ->addHours(8 + ($i % 9))
            ->addMinutes(($i * 7) % 60);
    }

    /**
     * Proportions by index rather than by draw: the mix is exact, and the
     * dataset is identical after every reset.
     *
     * @template T
     *
     * @param  non-empty-list<T>  $mix
     * @return T
     */
    private function pick(int $i, array $mix): mixed
    {
        return $mix[$i % count($mix)];
    }

    /**
     * @return array{string, string}
     */
    private function conversation(int $i, string $language, string $category): array
    {
        $threads = [
            'fr' => [
                'billing' => ['Facture de juillet incorrecte', 'Bonjour, le montant de ma facture de juillet ne correspond pas à mon abonnement. Pouvez-vous vérifier ?'],
                'technical' => ['Impossible de me connecter', "Bonjour, depuis la mise à jour je n'arrive plus à me connecter depuis mon téléphone. L'application se ferme aussitôt."],
                'account' => ['Changer mon adresse de facturation', "Bonjour, j'ai déménagé et je souhaite mettre à jour mon adresse de facturation avant la prochaine échéance."],
                'other' => ['Question sur le délai de livraison', "Bonjour, ma commande est annoncée pour la semaine prochaine. Est-il possible de l'accélérer ?"],
            ],
            'en' => [
                'billing' => ['Charged twice this month', 'Hello, I was charged twice for the same subscription this month. Could you look into it?'],
                'technical' => ['Export keeps failing', 'Hi, every CSV export I start fails after a few seconds with no error message.'],
                'account' => ['Cannot enable two-factor', 'Hello, the two-factor setup screen never shows me the recovery codes.'],
                'other' => ['Where is my parcel?', 'Hi, the tracking page has not moved for four days. Can you check on it?'],
            ],
        ];

        [$subject, $body] = $threads[$language][$category] ?? $threads['en']['other'];

        // Numbered so a hundred and twenty rows stay tellable apart on screen.
        return [sprintf('%s (#%03d)', $subject, $i + 1), $body];
    }

    private function requesterName(int $i, string $language): string
    {
        $names = $language === 'fr'
            ? ['Camille Roux', 'Yanis Bernard', 'Léa Marchand', 'Hugo Petit', 'Inès Faure']
            : ['Priya Shah', 'Tom Baker', 'Grace Okafor', 'Liam Doyle', 'Mia Hansen'];

        return $names[$i % count($names)];
    }

    private function summary(string $language, string $category): string
    {
        $summaries = [
            'fr' => [
                'billing' => 'Le client conteste un montant facturé et demande une vérification.',
                'technical' => "Le client ne parvient plus à utiliser l'application depuis une mise à jour.",
                'account' => 'Le client souhaite modifier les informations de son compte.',
                'other' => "Le client s'interroge sur le suivi de sa commande.",
            ],
            'en' => [
                'billing' => 'The customer disputes a charge and asks for a review.',
                'technical' => 'The customer reports a feature failing without an error message.',
                'account' => 'The customer needs help changing an account setting.',
                'other' => 'The customer is asking about delivery progress.',
            ],
        ];

        return $summaries[$language][$category] ?? $summaries['en']['other'];
    }

    private function replyText(string $language): string
    {
        return $language === 'fr'
            ? "Bonjour,\n\nMerci pour votre message. Nous avons vérifié votre dossier et corrigé le problème ; "
                ."vous devriez le constater dès aujourd'hui.\n\nN'hésitez pas à revenir vers nous si besoin.\n\nBonne journée."
            : "Hello,\n\nThanks for getting in touch. We have checked your account and fixed the issue; "
                ."you should see the change today.\n\nDo come back to us if anything is still wrong.\n\nBest regards.";
    }
}
