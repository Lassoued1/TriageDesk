<?php

declare(strict_types=1);

namespace App\Providers;

use App\Intake\Contracts\InboundMailDriver;
use App\Intake\Drivers\PostmarkInboundDriver;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;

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
    }

    public function boot(): void
    {
        // Public intake endpoints are rate-limited (FR-1.7 / NFR-3).
        RateLimiter::for(
            'inbound-email',
            fn (Request $request) => Limit::perMinute(60)->by($request->ip() ?? 'unknown'),
        );
    }
}
