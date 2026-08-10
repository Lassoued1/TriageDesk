<?php

declare(strict_types=1);

return [
    // Privacy notice (NFR-4). The retention figure comes from config, never
    // from this copy, so the page cannot promise a number the purge disagrees
    // with.
    'title' => 'Privacy',
    'intro' => 'What TriageDesk does with the message you send it, in plain terms.',
    'collected' => [
        'title' => 'What is collected',
        'body' => 'Your name, your email address, the subject and text of your message, any file you attach, and the technical timestamps needed to answer you.',
    ],
    'purpose' => [
        'title' => 'What it is used for',
        'body' => 'Answering your request, and nothing else. Your message is not used to train any model, is not sold, and is not shared beyond the support team and the AI provider named below.',
    ],
    'ai' => [
        'title' => 'The AI part',
        'body' => 'Your message is sent to Anthropic’s Claude API to be classified and to draft a reply. A person reads and approves every reply before it reaches you — nothing is sent automatically.',
    ],
    'retention' => [
        'title' => 'How long it is kept',
        'body' => 'Tickets and their attachments are deleted :days days after they arrive, automatically and whatever state they are in.',
    ],
    'rights' => [
        'title' => 'Erasing your data early',
        'body' => 'Ask us and we erase everything you wrote — your name, your address, your messages and your files. The ticket count and response times stay, with nothing left pointing at you.',
    ],
    'hosting' => [
        'title' => 'Where it lives',
        'body' => 'On servers in the European Union. AI processing is carried out by Anthropic under their own terms.',
    ],
    'demo_note' => 'This deployment may be a public demo whose data is generated and reset nightly.',
    'back_to_contact' => 'Back to the contact form',
];
