<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\Locale;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The locale switch (FR-6.3, screen S1).
 *
 * A POST rather than a link: for a signed-in user this writes to their record,
 * and a state change behind a GET is one an image tag can trigger. Reachable
 * signed out, because the login screen and the public contact form are exactly
 * where a French visitor arrives first.
 */
final class SwitchLocaleController extends Controller
{
    public function __invoke(Request $request, string $locale): RedirectResponse
    {
        $target = Locale::tryFrom($locale);

        abort_if($target === null, 404);

        // Kept in the session as well as on the user: the redirect below is
        // served by the same middleware stack, and a guest has nowhere else.
        $request->session()->put('locale', $target->value);

        $user = $request->user();

        if ($user instanceof User) {
            $user->locale = $target;
            $user->save();
        }

        return back();
    }
}
