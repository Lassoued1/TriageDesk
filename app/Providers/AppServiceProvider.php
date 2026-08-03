<?php

declare(strict_types=1);

namespace App\Providers;

use App\Ai\ClaudeGateway;
use App\Ai\SdkClaudeGateway;
use App\Intake\Contracts\InboundMailDriver;
use App\Intake\Drivers\PostmarkInboundDriver;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;
use Laravel\Sanctum\PersonalAccessToken;

final class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Provider-swappable inbound-mail seam (FR-1.1).
        $this->app->bind(InboundMailDriver::class, function (): InboundMailDriver {
            $driver = (string) config('services.inbound_mail.driver');
            $secret = config('services.inbound_mail.secret');
            $secret = is_string($secret) ? $secret : null;

            return match ($driver) {
                'postmark' => new PostmarkInboundDriver($secret),
                default => throw new InvalidArgumentException("Unsupported inbound mail driver [{$driver}]."),
            };
        });

        // Single Claude seam (invariant #3). Prod resolves the SDK-backed
        // gateway; tests bind App\Ai\FakeClaudeGateway instead (TEST_PLAN §3.3).
        // Lazy singleton: the SDK client is only built when first resolved.
        $this->app->singleton(
            ClaudeGateway::class,
            fn (): ClaudeGateway => SdkClaudeGateway::fromApiKey((string) config('services.anthropic.key')),
        );
    }

    public function boot(): void
    {
        // Public intake endpoints are rate-limited (FR-1.7 / NFR-3).
        RateLimiter::for(
            'inbound-email',
            fn (Request $request) => Limit::perMinute(60)->by($request->ip() ?? 'unknown'),
        );

        // REST API: 60 requests/min per token (§6.5), falling back to the user
        // or IP when there is no personal access token (e.g. session-based tests).
        RateLimiter::for('api', function (Request $request): Limit {
            $token = $request->user()?->currentAccessToken();

            $key = $token instanceof PersonalAccessToken
                ? 'token:'.(string) $token->getKey()
                : 'user:'.(string) ($request->user()?->getAuthIdentifier() ?? $request->ip() ?? 'unknown');

            return Limit::perMinute(60)->by($key);
        });
    }
}
