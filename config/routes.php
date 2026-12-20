<?php
declare(strict_types=1);

use Cake\Routing\Route\DashedRoute;
use Cake\Routing\RouteBuilder;

return function (RouteBuilder $routes): void {
    $routes->setRouteClass(DashedRoute::class);

    $routes->scope('/api/v1', function (RouteBuilder $builder): void {
        $builder->get('/smoke', ['controller' => 'Smoke', 'action' => 'index']);
    });

    $routes->post('/submit', ['controller' => 'Submit', 'action' => 'submit']);
    $routes->get('/', ['controller' => 'Spa', 'action' => 'index']);
};
