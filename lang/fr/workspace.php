<?php

declare(strict_types=1);

return [
    // Tableau Kanban S2 + liste des tickets S3 (FR-3.1 / FR-6.3).
    'nav' => [
        'board' => 'Tableau',
        'list' => 'Tickets',
    ],
    'board' => [
        'title' => 'Tableau',
        'empty' => 'Aucun ticket',
    ],
    'list' => [
        'title' => 'Tickets',
        'empty' => 'Aucun ticket ne correspond à ces filtres.',
        'reset' => 'Réinitialiser les filtres',
    ],
    'filters' => [
        'category' => 'Catégorie',
        'priority' => 'Priorité',
        'assignee' => 'Responsable',
        'language' => 'Langue',
        'all' => 'Tous',
        'unassigned' => 'Non attribué',
    ],
    'columns' => [
        'subject' => 'Sujet',
        'requester' => 'Demandeur',
        'status' => 'Statut',
        'priority' => 'Priorité',
        'category' => 'Catégorie',
        'assignee' => 'Responsable',
        'language' => 'Langue',
    ],
    'status' => [
        'new' => 'Nouveau',
        'open' => 'Ouvert',
        'waiting' => 'En attente',
        'resolved' => 'Résolu',
        'closed' => 'Fermé',
    ],
    'priority' => [
        'P1' => 'P1 — Urgent',
        'P2' => 'P2 — Élevée',
        'P3' => 'P3 — Normale',
        'P4' => 'P4 — Basse',
    ],
    'language' => [
        'en' => 'Anglais',
        'fr' => 'Français',
    ],
];
