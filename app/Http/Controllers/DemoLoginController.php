<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Config;

/**
 * One-click entry to the demo (FR-6.4, screen S10).
 *
 * Two conditions, both of them load-bearing: the deployment must be in demo
 * mode, and the account signed in must hold the Guest role. The role check is
 * not redundant with the seeder — it is what stops this route from ever becoming
 * a password-free door into an agent account, whatever a future seeder or a
 * hand-edited row decides to call itself.
 */
final class DemoLoginController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        abort_unless(Config::boolean('triagedesk.demo_mode'), 404);

        $guest = User::query()->where('role', UserRole::Guest)->orderBy('email')->first();

        abort_if($guest === null, 404);

        Auth::login($guest);
        $request->session()->regenerate();

        return redirect()->route('dashboard');
    }
}
