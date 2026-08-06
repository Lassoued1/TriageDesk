<?php

declare(strict_types=1);

return [
    // S6 articles — help-centre corpus used to ground reply drafts (FR-4.1).
    'title' => 'Help-centre articles',
    'subtitle' => '{0}No published article yet — drafts will be ungrounded.|{1}1 published article available for grounding.|[2,*]:count published articles available for grounding.',
    'new' => 'New article',
    'empty' => 'No article matches.',
    'saved' => 'Article saved.',
    'deleted' => 'Article deleted.',
    'grounding_help' => 'Only published articles are retrieved when drafting a reply. Drafts stay private to the team.',
    'filters' => [
        'search' => 'Search',
        'search_placeholder' => 'Title or slug',
        'state' => 'State',
        'all' => 'All',
    ],
    'state' => [
        'published' => 'Published',
        'draft' => 'Draft',
    ],
    'fields' => [
        'title' => 'Title',
        'slug' => 'Slug',
        'slug_help' => 'Stable identifier used in citations — change it only if you must.',
        'body' => 'Content (markdown)',
        'body_placeholder' => "## How to download an invoice\n\n1. Open Billing…",
        'published' => 'Published',
        'published_help' => 'Published articles are the only ones the AI may cite.',
        'state' => 'State',
        'updated' => 'Updated',
        'actions' => 'Actions',
    ],
    'actions' => [
        'edit' => 'Edit',
        'delete' => 'Delete',
        'delete_confirm' => 'Delete this article? Replies already sent keep their citations.',
        'publish' => 'Publish',
        'unpublish' => 'Unpublish',
    ],
    'editor' => [
        'new_title' => 'New article',
        'edit_title' => 'Edit article',
        'subtitle' => 'Written in markdown. The AI is grounded in this exact text.',
        'preview' => 'Preview',
        'preview_empty' => 'The preview appears as you type.',
        'save' => 'Save article',
        'cancel' => 'Cancel',
        'back' => 'Back to articles',
    ],
];
