<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Messages de validation (FR-6.3)
|--------------------------------------------------------------------------
|
| Uniquement les règles réellement utilisées par l'application — voir le fichier
| anglais pour le pourquoi. Une règle absente d'ici retombe sur la locale de
| repli (anglais) plutôt que d'afficher une clé brute.
|
*/

return [
    'required' => 'Le champ :attribute est obligatoire.',
    'string' => 'Le champ :attribute doit être une chaîne de caractères.',
    'email' => 'Le champ :attribute doit être une adresse e-mail valide.',
    'numeric' => 'Le champ :attribute doit être un nombre.',
    'integer' => 'Le champ :attribute doit être un entier.',
    'boolean' => 'Le champ :attribute doit valoir vrai ou faux.',
    'array' => 'Le champ :attribute doit être un tableau.',
    'alpha_dash' => 'Le champ :attribute ne peut contenir que des lettres, des chiffres, des tirets et des tirets bas.',
    'unique' => 'Cette valeur du champ :attribute est déjà utilisée.',

    'max' => [
        'string' => 'Le champ :attribute ne peut pas dépasser :max caractères.',
        'numeric' => 'Le champ :attribute ne peut pas être supérieur à :max.',
        'array' => 'Le champ :attribute ne peut pas contenir plus de :max éléments.',
    ],

    'min' => [
        'string' => 'Le champ :attribute doit contenir au moins :min caractères.',
        'numeric' => 'Le champ :attribute doit être au moins égal à :min.',
        'array' => 'Le champ :attribute doit contenir au moins :min éléments.',
    ],

    // Noms des champs tels qu'ils apparaissent dans un message.
    'attributes' => [
        'name' => 'nom',
        'email' => 'adresse e-mail',
        'password' => 'mot de passe',
        'subject' => 'objet',
        'message' => 'message',
    ],
];
