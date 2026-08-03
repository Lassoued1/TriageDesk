<?php

declare(strict_types=1);

namespace App\Providers;

use App\Ai\ClaudeGateway;
use App\Ai\CostCalculator;
use App\Ai\LoggingClaudeGateway;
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

        // Cost accounting (§4.6): fixed USD prices + rate from config/ai.php.
        $this->app->singleton(CostCalculator::class, function (): CostCalculator {
            $prices = config('ai.prices');

            return new CostCalculator(
                is_array($prices) ? $prices : [],
                (float) config('ai.usd_eur_rate'),
            );
        });

        // Single Claude seam (invariant #3), always behind the logging decorator
        // so every call writes an ai_calls row (FR-2.4). Prod wraps the SDK
        // gateway; tests bind App\Ai\FakeClaudeGateway instead (TEST_PLAN §3.3).
        // Lazy singleton: the SDK client is only built when first resolved.
        $this->app->singleton(ClaudeGateway::class, function (): ClaudeGateway {
            $inner = SdkClaudeGateway::fromApiKey((string) config('services.anthropic.key'));

            return new LoggingClaudeGateway($inner, $this->app->make(CostCalculator::class));
        });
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
