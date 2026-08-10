<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Config;

uses(RefreshDatabase::class);

it('is readable without an account (NFR-4)', function () {
    // The people the notice concerns are precisely the ones who cannot sign in.
    $this->get(route('privacy'))
        ->assertOk()
        ->assertSee(__('privacy.rights.title'));
});

it('states the retention window the purge actually enforces (NFR-4)', function () {
    Config::set('triagedesk.retention_days', 90);

    $this->get(route('privacy'))->assertSee(__('privacy.retention.body', ['days' => 90]));
});

it('is offered on the form, at the moment data is handed over (FR-1.2)', function () {
    $this->get(route('contact'))->assertSee(route('privacy'));
});

it('reads in French too (FR-6.3)', function () {
    App::setLocale('fr');

    $this->withSession(['locale' => 'fr'])->get(route('privacy'))->assertSee('Confidentialité');
});
