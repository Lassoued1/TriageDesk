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
use App\Support\DemoCredentials;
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
 * Deterministic is not the same as uniform, though, and the first version
 * conflated them: four tickets every single day produced a volume chart that
 * was a flat line — the one shape real support traffic never has. Daily volume
 * now follows the week and carries one incident, and is still identical on
 * every reseed.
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

    /** Days into the window where the queue gets hit. */
    private const INCIDENT_DAY = 19;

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
                    'password' => Hash::make(DemoCredentials::password(UserRole::Agent)),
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
        $schedule = $this->schedule();

        DB::transaction(function () use ($categories, $agents, $schedule): void {
            for ($i = 0; $i < self::TICKETS; $i++) {
                $this->ticket($i, $schedule[$i], $categories, $agents);
            }
        });
    }

    /**
     * @param  array<string, string>  $categories
     * @param  array<int, User>  $agents
     */
    private function ticket(int $i, Carbon $openedAt, array $categories, array $agents): void
    {
        // The mix lengths are pairwise coprime, and that is the whole trick.
        // Indexing every dimension on $i % 10 locked them together: category and
        // status shared a modulus, so one board column held one category, which
        // held one subject — and the dataset quietly asserted that no account
        // issue is ever resolved. Different strides on the same modulus do not
        // help either: 3i and 7i mod 10 are both bijections of i mod 10, so one
        // still determines the other. Coprime lengths (7, 10, 9, 11, 13) only
        // realign after 90090 tickets, which is 750 times more than we seed.
        $language = $this->pick($i, ['fr', 'fr', 'fr', 'fr', 'en', 'en', 'en']);                    // 57 / 43
        $category = $this->pick($i, ['billing', 'billing', 'billing', 'technical', 'technical', 'technical', 'account', 'account', 'other', 'other']);
        $status = $this->pick($i, [TicketStatus::Resolved, TicketStatus::Open, TicketStatus::Resolved, TicketStatus::Waiting, TicketStatus::Resolved, TicketStatus::New, TicketStatus::Open, TicketStatus::Resolved, TicketStatus::Closed]);
        $priority = $this->pick($i, [TicketPriority::P3, TicketPriority::P2, TicketPriority::P3, TicketPriority::P1, TicketPriority::P4, TicketPriority::P2, TicketPriority::P3, TicketPriority::P4, TicketPriority::P2, TicketPriority::P3, TicketPriority::P1]);
        $sentiment = $this->pick($i, [Sentiment::Neutral, Sentiment::Negative, Sentiment::Neutral, Sentiment::Negative, Sentiment::Neutral, Sentiment::Positive, Sentiment::Negative, Sentiment::Neutral, Sentiment::Negative, Sentiment::Neutral, Sentiment::Positive, Sentiment::Negative, Sentiment::Neutral]);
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
        $repliedAt = $openedAt->copy()->addMinutes($late ? 540 + $i % 40 : 12 + $i % 45);

        // A ticket that arrived twenty minutes ago has not been answered in nine
        // hours yet. Writing the reply anyway would put it in the future, which
        // reads as "5 hours from now" on the thread and quietly poisons the
        // median first-response time.
        if ($repliedAt->greaterThan(now())) {
            $ticket->save();

            return;
        }

        if (! $unanswered) {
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

        $resolvedAt = $openedAt->copy()->addHours(4 + $i % 30);
        $closedAt = $openedAt->copy()->addHours(30 + $i % 20);

        // Same rule as the reply: a resolution cannot predate the present. A
        // ticket young enough that its resolution would land tomorrow simply
        // has not been resolved yet, which is what the queue looks like anyway.
        if (in_array($status, [TicketStatus::Resolved, TicketStatus::Closed], true) && $resolvedAt->lessThanOrEqualTo(now())) {
            $ticket->status = $status === TicketStatus::Closed && $closedAt->greaterThan(now())
                ? TicketStatus::Resolved
                : $status;
            $ticket->resolved_at = $resolvedAt;
            $ticket->closed_at = $ticket->status === TicketStatus::Closed ? $closedAt : null;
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
     * When each of the TICKETS tickets arrived, oldest first.
     *
     * @return list<Carbon>
     */
    private function schedule(): array
    {
        $times = [];
        $cursor = now()->subDays(self::DAYS - 1)->startOfDay();

        foreach ($this->dailyVolumes() as $count) {
            for ($k = 0; $k < $count; $k++) {
                // Spread across a nine-hour working day, whatever the day's
                // volume: a busy Monday is denser, not longer.
                $at = $cursor->copy()->addMinutes((int) round(480 + ($k + 0.5) * (540 / $count)));

                // Today's office hours may not have happened yet. Seeding into
                // them puts "5 hours from now" on a customer message and hands
                // the metrics a ticket answered before it arrived; those fall
                // back to the recent past, spread so they stay distinguishable.
                $times[] = $at->greaterThan(now()) ? now()->subMinutes(3 + $k * 11) : $at;
            }

            $cursor = $cursor->addDay();
        }

        return $times;
    }

    /**
     * Tickets opened per day across the window.
     *
     * Deterministic but not uniform — the distinction the first version missed.
     * Four tickets every single day is reproducible and reads as a simulation:
     * the volume chart is a flat line, which is the one shape real support
     * traffic never has. Weekends are quiet, weekdays are not identical, and
     * one day carries an incident.
     *
     * @return list<int>
     */
    private function dailyVolumes(): array
    {
        $weights = [];
        $cursor = now()->subDays(self::DAYS - 1)->startOfDay();

        for ($day = 0; $day < self::DAYS; $day++) {
            $weight = match ($cursor->dayOfWeekIso) {
                7 => 1,          // Sunday
                6 => 2,          // Saturday
                1 => 6,          // Monday, catching up on the weekend
                3, 5 => 4,       // Wednesday, Friday
                default => 5,
            };

            // One bad day. A month of support without a spike is a month
            // nobody has ever worked.
            $weights[] = $day === self::INCIDENT_DAY ? $weight * 3 : $weight;
            $cursor = $cursor->addDay();
        }

        return $this->apportion($weights, self::TICKETS);
    }

    /**
     * Split $total across $weights, largest remainder first.
     *
     * Every day gets at least one ticket: a zero would put a gap in the volume
     * chart, and a zero-filled axis is precisely what OpsMetrics is careful to
     * produce — the dataset should exercise that, not depend on it.
     *
     * @param  list<int>  $weights
     * @return list<int>
     */
    private function apportion(array $weights, int $total): array
    {
        $sum = array_sum($weights);
        $counts = [];
        $remainders = [];

        foreach ($weights as $day => $weight) {
            $exact = $total * $weight / $sum;
            $counts[$day] = max(1, (int) floor($exact));
            $remainders[$day] = $exact - floor($exact);
        }

        arsort($remainders);
        $order = array_keys($remainders);

        // The floor and the minimum-of-one both push the sum off $total; hand
        // the difference to the days with the largest fractional claim, and
        // take it back from the same list in reverse.
        while (array_sum($counts) < $total) {
            foreach ($order as $day) {
                if (array_sum($counts) >= $total) {
                    break;
                }

                $counts[$day]++;
            }
        }

        while (array_sum($counts) > $total) {
            foreach (array_reverse($order) as $day) {
                if (array_sum($counts) <= $total || $counts[$day] <= 1) {
                    continue;
                }

                $counts[$day]--;
            }
        }

        ksort($counts);

        return array_values($counts);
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
        // Three openings per language and category rather than one. With a
        // single subject per pair, a board column -- which holds one category --
        // showed the same sentence a dozen times and read as a broken fixture
        // rather than a support queue.
        $threads = [
            'fr' => [
                'billing' => [
                    ['Facture de juillet incorrecte', 'Bonjour, le montant de ma facture de juillet ne correspond pas à mon abonnement. Pouvez-vous vérifier ?'],
                    ['Prélèvement en double', "Bonjour, j'ai été prélevé deux fois ce mois-ci pour le même abonnement. Merci de régulariser."],
                    ['Où trouver mes factures ?', 'Bonjour, je ne retrouve plus mes factures des mois précédents dans mon espace client.'],
                ],
                'technical' => [
                    ['Impossible de me connecter', "Bonjour, depuis la mise à jour je n'arrive plus à me connecter depuis mon téléphone. L'application se ferme aussitôt."],
                    ["L'export ne se termine jamais", 'Bonjour, chaque export que je lance reste bloqué et finit par échouer sans message.'],
                    ['Application très lente', "Bonjour, depuis hier les pages mettent plus de dix secondes à s'afficher. Est-ce connu ?"],
                ],
                'account' => [
                    ['Changer mon adresse de facturation', "Bonjour, j'ai déménagé et je souhaite mettre à jour mon adresse de facturation avant la prochaine échéance."],
                    ['Double authentification bloquée', "Bonjour, l'écran de configuration ne m'affiche jamais les codes de secours."],
                    ['Supprimer mon compte', "Bonjour, je souhaite fermer mon compte et savoir ce qu'il advient de mes données."],
                ],
                'other' => [
                    ['Question sur le délai de livraison', "Bonjour, ma commande est annoncée pour la semaine prochaine. Est-il possible de l'accélérer ?"],
                    ['Colis sans suivi depuis 4 jours', "Bonjour, la page de suivi n'a pas bougé depuis quatre jours. Pouvez-vous vérifier ?"],
                    ['Demande de devis', "Bonjour, nous envisageons deux cents postes. Quelqu'un peut-il me rappeler ?"],
                ],
            ],
            'en' => [
                'billing' => [
                    ['Charged twice this month', 'Hello, I was charged twice for the same subscription this month. Could you look into it?'],
                    ['Invoice total looks wrong', 'Hi, the amount on my July invoice does not match the plan I am on.'],
                    ['Cannot download an invoice', 'Hello, the download button on the invoices page does nothing for me.'],
                ],
                'technical' => [
                    ['Export keeps failing', 'Hi, every CSV export I start fails after a few seconds with no error message.'],
                    ['Login loops back to the form', 'Hello, signing in returns me to the login screen without any error.'],
                    ['Attachments will not upload', 'Hi, files over a few megabytes never finish uploading.'],
                ],
                'account' => [
                    ['Cannot enable two-factor', 'Hello, the two-factor setup screen never shows me the recovery codes.'],
                    ['Change the billing address', 'Hi, we have moved offices and need the address updated before the next invoice.'],
                    ['Add a colleague to the account', 'Hello, how do I give a second person access without sharing my password?'],
                ],
                'other' => [
                    ['Where is my parcel?', 'Hi, the tracking page has not moved for four days. Can you check on it?'],
                    ['Delivery date question', 'Hello, is it possible to bring the delivery forward by a few days?'],
                    ['Pricing for a larger team', 'Hi, we are looking at around two hundred seats. Who should I talk to?'],
                ],
            ],
        ];

        $variants = $threads[$language][$category] ?? $threads['en']['other'];
        [$subject, $body] = $variants[$i % count($variants)];

        // Numbered so a hundred and twenty rows stay tellable apart on screen.
        return [sprintf('%s (#%03d)', $subject, $i + 1), $body];
    }

    private function requesterName(int $i, string $language): string
    {
        $names = $language === 'fr'
            ? ['Camille Roux', 'Yanis Bernard', 'Léa Marchand', 'Hugo Petit', 'Inès Faure', 'Sofia Mercier', 'Théo Girard', 'Amina Benali']
            : ['Priya Shah', 'Tom Baker', 'Grace Okafor', 'Liam Doyle', 'Mia Hansen', 'Noah Whitfield', 'Aisha Rahman', 'Ellie Novak'];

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
