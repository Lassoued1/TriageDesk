<?php

declare(strict_types=1);

return [
    // Page d'accueil de la démo S10 (FR-6.4).
    // Le gabarit ajoute le nom du produit : ne pas le répéter ici.
    'title' => 'Démonstration',
    'heading' => 'TriageDesk',
    'subheading' => 'Un service de support assisté par IA où un humain valide chaque réponse envoyée à un client.',
    'explore' => 'Explorer la démonstration',
    'read_only' => 'Accès invité en lecture seule — aucun clic ne modifie les données.',
    'reset_notice' => 'Le jeu de données est généré et restauré chaque nuit : il se présente toujours ainsi.',
    'open_ticket' => 'Envoyer un ticket comme un client',
    'sign_in' => 'Se connecter plutôt',
    'points' => [
        'triage' => [
            'title' => 'Un triage qui s’explique',
            'body' => 'Chaque ticket est classé avec un score de confiance, et tout ce dont le modèle n’était pas sûr attend dans une file humaine.',
        ],
        'drafts' => [
            'title' => 'Des brouillons ancrés dans le centre d’aide',
            'body' => 'Les réponses sont rédigées à partir d’articles retrouvés et les citent. Un brouillon sans source le dit, au lieu d’en inventer une.',
        ],
        'measures' => [
            'title' => 'Des chiffres autorisés à être mauvais',
            'body' => 'Taux d’acceptation, taux de triage manuel et euros dépensés : mesurés, pas affirmés.',
        ],
    ],
];
