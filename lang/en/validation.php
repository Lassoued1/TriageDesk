<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Validation messages (FR-6.3)
|--------------------------------------------------------------------------
|
| Only the rules this application actually validates with. Laravel loads the
| framework's own file first and merges this one over it (FileLoader::loadPaths),
| so anything unlisted keeps the default English wording instead of rendering a
| raw key — and the French file only has to cover the same short list.
|
| The English lines match the framework's, on purpose: this file exists so the
| French one has a counterpart the parity test (TC-ADM-02) can check.
|
*/

return [
    'required' => 'The :attribute field is required.',
    'string' => 'The :attribute field must be a string.',
    'email' => 'The :attribute field must be a valid email address.',
    'numeric' => 'The :attribute field must be a number.',
    'integer' => 'The :attribute field must be an integer.',
    'boolean' => 'The :attribute field must be true or false.',
    'array' => 'The :attribute field must be an array.',
    'alpha_dash' => 'The :attribute field must only contain letters, numbers, dashes and underscores.',
    'unique' => 'The :attribute has already been taken.',

    'max' => [
        'string' => 'The :attribute field must not be greater than :max characters.',
        'numeric' => 'The :attribute field must not be greater than :max.',
        'array' => 'The :attribute field must not have more than :max items.',
    ],

    'min' => [
        'string' => 'The :attribute field must be at least :min characters.',
        'numeric' => 'The :attribute field must be at least :min.',
        'array' => 'The :attribute field must have at least :min items.',
    ],

    // Field names as they appear inside a message. Without these, a French
    // sentence ends up quoting an English property name.
    'attributes' => [
        'name' => 'name',
        'email' => 'email address',
        'password' => 'password',
        'subject' => 'subject',
        'message' => 'message',
    ],
];
