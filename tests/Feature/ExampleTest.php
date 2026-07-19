<?php

declare(strict_types=1);

it('returns a successful response for the home page', function () {
    $this->get('/')->assertStatus(200);
});
