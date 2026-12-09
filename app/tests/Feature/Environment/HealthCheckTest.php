<?php

it('answers the health check', function () {
    $this->get('/up')->assertOk();
});

it('serves the home page', function () {
    $this->get('/')
        ->assertOk()
        ->assertSee('<title>'.e(config('app.name')).' · B2B sourcing made simple</title>', false);
});
