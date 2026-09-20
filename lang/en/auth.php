<?php

declare(strict_types=1);

return [
    // Framework authentication lines.
    'failed' => 'These credentials do not match our records.',
    'password' => 'The provided password is incorrect.',
    'throttle' => 'Too many login attempts. Please try again in :seconds seconds.',

    // S1 login screen (FR-6.1 / FR-6.3).
    'login' => [
        // Short form for the browser tab, where the product name is appended
        // by the layout; the heading below is the one on the page itself.
        'title' => 'Sign in',
        'heading' => 'Sign in to TriageDesk',
        'subheading' => 'AI-assisted support — a human approves every reply.',
        'email' => 'Email',
        'password' => 'Password',
        'remember' => 'Remember me',
        'submit' => 'Sign in',
    ],

    'sign_out' => 'Sign out',

    // Roles (FR-6.1), shown in the header next to the signed-in user.
    'role' => [
        'admin' => 'Admin',
        'agent' => 'Agent',
        'guest' => 'Guest',
    ],

    // Each locale names itself in its own language, so it is recognisable to
    // the person looking for it rather than to the one already served.
    'locale' => [
        'en' => 'English',
        'fr' => 'Français',
    ],
];
