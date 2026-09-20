<?php

declare(strict_types=1);

return [
    // Lignes d'authentification du framework.
    'failed' => 'Ces identifiants ne correspondent pas à nos enregistrements.',
    'password' => 'Le mot de passe fourni est incorrect.',
    'throttle' => 'Trop de tentatives de connexion. Veuillez réessayer dans :seconds secondes.',

    // Écran de connexion S1 (FR-6.1 / FR-6.3).
    'login' => [
        // Forme courte pour l'onglet du navigateur, où le gabarit ajoute le nom
        // du produit ; le titre ci-dessous est celui affiché sur la page.
        'title' => 'Connexion',
        'heading' => 'Connexion à TriageDesk',
        'subheading' => 'Support assisté par IA — un humain valide chaque réponse.',
        'email' => 'E-mail',
        'password' => 'Mot de passe',
        'remember' => 'Se souvenir de moi',
        'submit' => 'Se connecter',
    ],

    'sign_out' => 'Se déconnecter',

    // Rôles (FR-6.1), affichés dans l'en-tête à côté de l'utilisateur connecté.
    'role' => [
        'admin' => 'Administrateur',
        'agent' => 'Agent',
        'guest' => 'Invité',
    ],

    // Chaque langue se nomme dans sa propre langue : elle doit être
    // reconnaissable par celui qui la cherche, pas par celui qui l'a déjà.
    'locale' => [
        'en' => 'English',
        'fr' => 'Français',
    ],
];
