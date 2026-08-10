<?php

declare(strict_types=1);

return [
    // Politique de confidentialité (NFR-4). La durée de conservation vient de
    // la configuration, jamais de ce texte : la page ne peut pas promettre un
    // chiffre que la purge contredit.
    'title' => 'Confidentialité',
    'intro' => 'Ce que TriageDesk fait du message que vous lui envoyez, dit simplement.',
    'collected' => [
        'title' => 'Ce qui est collecté',
        'body' => 'Votre nom, votre adresse e-mail, l’objet et le texte de votre message, les fichiers que vous joignez, et les horodatages techniques nécessaires pour vous répondre.',
    ],
    'purpose' => [
        'title' => 'À quoi cela sert',
        'body' => 'À traiter votre demande, et à rien d’autre. Votre message ne sert pas à entraîner un modèle, n’est pas vendu et n’est communiqué à personne en dehors de l’équipe de support et du fournisseur d’IA mentionné ci-dessous.',
    ],
    'ai' => [
        'title' => 'La part de l’IA',
        'body' => 'Votre message est transmis à l’API Claude d’Anthropic pour être classé et pour rédiger un projet de réponse. Une personne lit et valide chaque réponse avant qu’elle ne vous parvienne : rien n’est envoyé automatiquement.',
    ],
    'retention' => [
        'title' => 'Durée de conservation',
        'body' => 'Les tickets et leurs pièces jointes sont supprimés :days jours après leur arrivée, automatiquement et quel que soit leur état.',
    ],
    'rights' => [
        'title' => 'Effacer vos données plus tôt',
        'body' => 'Demandez-le-nous et nous effaçons tout ce que vous avez écrit : votre nom, votre adresse, vos messages et vos fichiers. Le nombre de tickets et les délais de réponse subsistent, sans plus rien qui vous désigne.',
    ],
    'hosting' => [
        'title' => 'Où cela se trouve',
        'body' => 'Sur des serveurs situés dans l’Union européenne. Le traitement par l’IA est effectué par Anthropic selon ses propres conditions.',
    ],
    'demo_note' => 'Ce déploiement peut être une démonstration publique dont les données sont générées et réinitialisées chaque nuit.',
    'back_to_contact' => 'Retour au formulaire de contact',
];
