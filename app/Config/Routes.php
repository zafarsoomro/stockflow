<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->get('/', static fn () => view('stockflow'));
$routes->group('api/v1', static function ($routes) {
    $routes->get('products', 'Inventory::products');
    $routes->post('products', 'Inventory::createProduct');
    $routes->get('reservations', 'Inventory::reservations');
    $routes->post('reservations', 'Inventory::reserve');
    $routes->post('reservations/(:num)/cancel', 'Inventory::cancel/$1');
    $routes->post('reservations/(:num)/fulfill', 'Inventory::fulfill/$1');
});
