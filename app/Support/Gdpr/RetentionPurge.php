<?php

declare(strict_types=1);

namespace App\Support\Gdpr;

use App\Models\Attachment;
use App\Models\Message;
use App\Models\Ticket;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * Deletes tickets past their retention window (NFR-4).
 *
 * The window runs from when the ticket arrived, and it applies whatever state
 * the ticket is in. A retention promise with an exception the customer cannot
 * see is not a promise: "we keep your conversation for a year" must not quietly
 * mean "unless a colleague left it open". An operator who finds live work being
 * purged has a window too short for their process — so the command reports how
 * many still-open tickets it took, and that shows up rather than surprising
 * someone later.
 *
 * `ai_calls` are deliberately untouched: they carry no ticket id and no message
 * text (§6.4), so the cost and usage history outlives the conversations it was
 * spent on. That is what keeps the dashboards readable across a purge.
 */
final class RetentionPurge
{
    /**
     * @return array{tickets: int, open: int, files: int}
     */
    public function purge(CarbonInterface $before): array
    {
        $tickets = 0;
        $open = 0;
        $files = 0;

        // Chunked by id: the first run on an old deployment can span years, and
        // loading it in one go is the kind of thing that only fails in
        // production. Deleting inside chunkById is safe — the cursor moves on
        // id, not on an offset the delete would shift.
        Ticket::query()
            ->where('created_at', '<', $before)
            ->select(['id', 'closed_at'])
            ->chunkById(200, function (Collection $batch) use (&$tickets, &$open, &$files): void {
                /** @var list<string> $ids */
                $ids = $batch->pluck('id')->all();

                $open += $batch->whereNull('closed_at')->count();
                $files += $this->deleteFiles($ids);

                // Messages, attachments, drafts, citations, triage runs and the
                // activity trail all cascade from the ticket (§6.4), so this one
                // delete is the whole erasure — except for the binaries above,
                // which no foreign key can reach.
                $tickets += Ticket::query()->whereIn('id', $ids)->delete();
            });

        return ['tickets' => $tickets, 'open' => $open, 'files' => $files];
    }

    /**
     * @param  list<string>  $ticketIds
     */
    private function deleteFiles(array $ticketIds): int
    {
        $deleted = 0;

        $paths = Attachment::query()
            ->whereIn('message_id', Message::query()->whereIn('ticket_id', $ticketIds)->select('id'))
            ->pluck('path');

        foreach ($paths as $path) {
            Storage::delete((string) $path);
            $deleted++;
        }

        return $deleted;
    }
}
