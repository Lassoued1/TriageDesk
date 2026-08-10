<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;

/**
 * The root URL (screen S10).
 *
 * On a demo deployment a signed-out visitor lands on the demo entry point —
 * that is the portfolio's front door (FR-6.4). Everyone else, and every
 * non-demo deployment, keeps the previous behaviour of going straight to the
 * dashboard.
 *
 * A plain view rather than a Livewire component: the page holds no state and
 * has nothing to react to.
 */
final class HomeController extends Controller
{
    public function __invoke(Request $request): View|RedirectResponse
    {
        if (Config::boolean('triagedesk.demo_mode') && $request->user() === null) {
            return view('demo.landing');
        }

        return redirect()->route('dashboard');
    }
}
