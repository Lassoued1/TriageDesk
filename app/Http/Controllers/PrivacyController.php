<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Config;

/**
 * The privacy notice (NFR-4), public and un-authenticated: the people it
 * concerns are the ones who have no account.
 *
 * The retention window is read from config rather than written into the copy,
 * so the page cannot promise one number while `tickets:purge` enforces another.
 */
final class PrivacyController extends Controller
{
    public function __invoke(): View
    {
        return view('legal.privacy', [
            'retentionDays' => Config::integer('triagedesk.retention_days'),
        ]);
    }
}
