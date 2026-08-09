<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\Locale;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Config;
use Symfony\Component\HttpFoundation\Response;

/**
 * Applies the request's locale (FR-6.3).
 *
 * A signed-in user's stored preference wins over the session: the choice
 * belongs to the person, not to the browser they happen to be using, so an
 * agent who works in French gets French on a colleague's machine too. The
 * session only carries the choice of someone with nowhere to store it yet —
 * a visitor on the public form, or an agent still on the login screen.
 */
final class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        App::setLocale($this->resolve($request));

        return $next($request);
    }

    private function resolve(Request $request): string
    {
        $user = $request->user();

        if ($user instanceof User) {
            return $user->locale->value;
        }

        $chosen = $request->session()->get('locale');
        $session = Locale::tryFrom(is_string($chosen) ? $chosen : '');

        return $session instanceof Locale ? $session->value : Config::string('app.locale');
    }
}
