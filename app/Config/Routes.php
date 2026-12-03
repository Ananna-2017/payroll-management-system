<?php

declare(strict_types=1);

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */

// Public authentication routes.
$routes->get('login', 'Auth\LoginController::showLogin', ['filter' => 'guest']);
$routes->post('login', 'Auth\LoginController::attemptLogin', ['filter' => 'guest']);
$routes->post('logout', 'Auth\LoginController::logout', ['filter' => 'auth']);

// Authenticated application routes.
$routes->group('', ['filter' => 'auth'], static function (RouteCollection $routes): void {
    $routes->get('/', 'Dashboard::index', ['filter' => 'permission:dashboard.view']);
    $routes->get('dashboard', 'Dashboard::index', ['filter' => 'permission:dashboard.view']);
    $routes->get('profile', 'Profile::index');
    $routes->post('profile/password', 'Profile::updatePassword');
});
