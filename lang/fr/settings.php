<?php

declare(strict_types=1);

return [
    // Paramètres S8 — configuration ajustable à chaud (FR-6.2).
    'title' => 'Paramètres',
    'subtitle' => 'Ajustez le système sans redéploiement. Les changements s’appliquent au triage suivant.',
    'save' => 'Enregistrer',
    'saved' => 'Paramètres enregistrés.',
    'ai' => [
        'title' => 'Triage IA',
        'threshold' => 'Seuil de confiance',
        'threshold_help' => 'En dessous de cette confiance minimale par champ, le ticket part dans la file de triage manuel au lieu d’être qualifié.',
        'model' => 'Modèle de classification',
        'model_help' => 'Haiku coûte moins cher mais se trompe davantage — un arbitrage coût/qualité assumé.',
        'cost_alarm' => 'Alarme de coût quotidien (€)',
        'cost_alarm_help' => 'Déclenche une alarme dès que la dépense IA du jour dépasse ce montant.',
    ],
    'categories' => [
        'title' => 'Catégories',
        'add' => 'Nouvelle catégorie',
        'add_button' => 'Ajouter',
        'placeholder' => 'ex. Facturation',
        'empty' => 'Aucune catégorie — le triage en exige au moins une.',
        'retire' => 'Retirer',
        'restore' => 'Réactiver',
        'help' => 'Seules les catégories actives sont proposées au classifieur. En retirer une ne touche pas aux tickets existants.',
    ],
    'errors' => [
        'unknown_model' => 'Ce modèle n’a pas de tarif configuré.',
        'duplicate_category' => 'Cette catégorie existe déjà.',
    ],
    'sla' => [
        'title' => 'Objectifs de première réponse',
        'minutes' => 'minutes',
        'help' => 'S’applique aux tickets ouverts à partir de maintenant. Les échéances déjà fixées sur les tickets en cours ne bougent pas — un SLA est une promesse faite à l’arrivée du ticket.',
    ],
];
