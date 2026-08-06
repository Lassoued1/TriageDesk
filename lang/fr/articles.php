<?php

declare(strict_types=1);

return [
    // S6 articles — base de connaissances qui ancre les brouillons (FR-4.1).
    'title' => 'Articles du centre d’aide',
    'subtitle' => '{0}Aucun article publié — les brouillons seront non ancrés.|{1}1 article publié disponible pour l’ancrage.|[2,*]:count articles publiés disponibles pour l’ancrage.',
    'new' => 'Nouvel article',
    'empty' => 'Aucun article ne correspond.',
    'saved' => 'Article enregistré.',
    'deleted' => 'Article supprimé.',
    'grounding_help' => 'Seuls les articles publiés sont utilisés lors de la rédaction d’une réponse. Les brouillons restent internes.',
    'filters' => [
        'search' => 'Recherche',
        'search_placeholder' => 'Titre ou identifiant',
        'state' => 'État',
        'all' => 'Tous',
    ],
    'state' => [
        'published' => 'Publié',
        'draft' => 'Brouillon',
    ],
    'fields' => [
        'title' => 'Titre',
        'slug' => 'Identifiant',
        'slug_help' => 'Identifiant stable utilisé dans les citations — ne le modifiez qu’en cas de nécessité.',
        'body' => 'Contenu (markdown)',
        'body_placeholder' => "## Télécharger une facture\n\n1. Ouvrez Facturation…",
        'published' => 'Publié',
        'published_help' => 'Seuls les articles publiés peuvent être cités par l’IA.',
        'state' => 'État',
        'updated' => 'Mis à jour',
        'actions' => 'Actions',
    ],
    'actions' => [
        'edit' => 'Modifier',
        'delete' => 'Supprimer',
        'delete_confirm' => 'Supprimer cet article ? Les réponses déjà envoyées conservent leurs citations.',
        'publish' => 'Publier',
        'unpublish' => 'Dépublier',
    ],
    'editor' => [
        'new_title' => 'Nouvel article',
        'edit_title' => 'Modifier l’article',
        'subtitle' => 'Rédigé en markdown. L’IA est ancrée exactement sur ce texte.',
        'preview' => 'Aperçu',
        'preview_empty' => 'L’aperçu s’affiche au fil de la saisie.',
        'save' => 'Enregistrer l’article',
        'cancel' => 'Annuler',
        'back' => 'Retour aux articles',
    ],
];
