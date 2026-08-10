<?php

declare(strict_types=1);

return [
    // Tableaux de bord S7 (FR-5.1 à 5.3).
    'title' => 'Tableaux de bord',
    'subtitle' => 'Ce que le service a produit, et ce que l’IA a valu.',
    'days' => ':count j',
    'no_data' => 'Rien sur cette période.',
    'export' => 'Exporter en CSV',
    'tab' => [
        'ops' => 'Exploitation',
        'ai' => 'IA',
        'cost' => 'Coût',
    ],
    'ops' => [
        'median_frt' => 'Première réponse médiane',
        'median_resolution' => 'Résolution médiane',
        'sla_compliance' => 'Respect du SLA',
        'volume_by_day' => 'Tickets par jour',
        'by_category' => 'Par catégorie',
        'by_priority' => 'Par priorité',
    ],
    'ai' => [
        'acceptance_rate' => 'Taux d’acceptation',
        'manual_triage_rate' => 'Taux de triage manuel',
        'confidence' => 'Confiance du triage',
        'confidence_help' => 'Mêmes tranches que le rapport du jeu de référence, pour qu’une lecture ici et une exécution de régression se comparent directement.',
        'acceptance_help' => 'L’acceptation est la part des réponses envoyées que l’agent a laissées quasi intactes (similarité ≥ 0,95). Le taux de triage manuel compte les exécutions de triage incapables d’étiqueter seules un ticket — confiance faible, sortie invalide ou échec.',
    ],
    'cost' => [
        'total' => 'Dépense IA totale',
        'per_ticket' => 'Dépense par ticket',
        'cache_hit' => 'Taux d’utilisation du cache',
        'alarm' => 'La dépense IA du jour atteint :spend €, au-delà du seuil de :threshold €. Vérifiez la file avant que la boucle ne tourne toute la nuit.',
        'per_day' => 'Euros par jour',
        'tokens_per_day' => 'Jetons par jour',
        'cache_help' => 'Un taux de cache à 0 % est une lecture exacte, pas une panne : le fournisseur ne met en cache qu’un préfixe dépassant un minimum propre au modèle (~1 k jetons), et nos prompts système sont plus courts, donc le point de césure est accepté puis ignoré. La dépense par ticket divise la dépense IA totale par les tickets ouverts sur la période — les appels IA ne portent pas d’identifiant de ticket, c’est donc un ratio, pas une facture par ticket.',
    ],
];
