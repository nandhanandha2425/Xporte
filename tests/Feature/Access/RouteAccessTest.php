<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Tests\Support\Personas;
use Tests\Support\RouteAccessMatrix;

/*
 * AC-01: every route against every persona (guest, each customer state, each vendor status, each staff role, staff
 * without two-factor sign-in, without a role, or suspended). The table lives in Tests\Support\RouteAccessMatrix.
 */

uses(RefreshDatabase::class);

it('has an access rule for every route, and a route for every rule', function () {
    $routes = collect(Route::getRoutes()->getRoutes())->map(RouteAccessMatrix::key(...))->sort()->values()->all();
    $rules = collect(array_keys(RouteAccessMatrix::expectations()))->sort()->values()->all();

    expect($routes)->toBe($rules);
});

it('gives every persona the expected result', function (string $key) {
    $route = collect(Route::getRoutes()->getRoutes())->first(fn ($route) => RouteAccessMatrix::key($route) === $key);
    expect($route)->not->toBeNull("No route matches {$key}.");

    $expected = RouteAccessMatrix::expectations()[$key];
    $failures = [];
    foreach (Personas::ALL as $persona) {
        $user = Personas::make($persona);

        Auth::forgetGuards();
        $this->flushSession();
        if ($user !== null) {
            $this->actingAs($user);
        }

        $actual = RouteAccessMatrix::outcome($this->call($route->methods()[0], RouteAccessMatrix::uri($route)));
        if ($actual !== $expected[$persona]) {
            $failures[] = "{$persona}: expected {$expected[$persona]}, got {$actual}";
        }
    }

    expect($failures)->toBe([]);
})->with(fn () => array_map(fn (string $key) => [$key], array_combine(
    array_keys(RouteAccessMatrix::expectations()),
    array_keys(RouteAccessMatrix::expectations()),
)));
