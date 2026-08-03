<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    // Claude API credential (SPECIFICATION.md §4.1). Secret via env only,
    // never committed. All calls go through App\Ai\ClaudeGateway.
    'anthropic' => [
        'key' => env('ANTHROPIC_API_KEY'),
    ],

    // Inbound-email intake (FR-1.1 / FR-1.7). Provider is swappable behind the
    // App\Intake\Contracts\InboundMailDriver seam; the secret verifies webhook
    // signatures. See SPECIFICATION.md §6.5.
    'inbound_mail' => [
        'driver' => env('INBOUND_MAIL_DRIVER', 'postmark'),
        'secret' => env('INBOUND_WEBHOOK_SECRET'),
        // Per-file attachment cap (FR-1.6): 10 MB by default.
        'max_attachment_bytes' => (int) env('INBOUND_MAX_ATTACHMENT_BYTES', 10 * 1024 * 1024),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
