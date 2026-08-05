<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\Capability;
use App\Jobs\TriageTicket;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * POST /tickets/{ticket}/triage — re-run triage on demand (§6.5, FR-2.5).
 *
 * Session-authenticated like the other per-ticket actions; guests are refused
 * by the RerunTriage capability (§6.7). Queues the same idempotent job the
 * intake path uses, so a re-run replaces the labels rather than layering onto
 * them (TC-TRI-06).
 */
final class RerunTriageController extends Controller
{
    public function __invoke(Request $request, Ticket $ticket): RedirectResponse
    {
        Gate::authorize(Capability::RerunTriage->value);

        $user = $request->user();

        $ticket->activities()->create([
            'user_id' => $user instanceof User ? $user->id : null,
            'event' => 'triage_rerun',
            'payload' => [],
        ]);

        TriageTicket::dispatch($ticket->id);

        return back()->with('triage-rerun', __('workspace.detail.triage_rerun_queued'));
    }
}
