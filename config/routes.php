<?php
declare(strict_types=1);

use Cake\Routing\Route\DashedRoute;
use Cake\Routing\RouteBuilder;

return function (RouteBuilder $routes): void {
    $routes->setRouteClass(DashedRoute::class);

    $routes->scope('/api/v1', function (RouteBuilder $builder): void {
        $builder->get('/health', [
            'controller' => 'Health',
            'action' => 'index',
        ]);
    });

    $routes->prefix('Api', function (RouteBuilder $api): void {
        $api->prefix('V1', function (RouteBuilder $v1): void {
            $v1->get('/overview', [
                'controller' => 'Overview',
                'action' => 'view',
            ]);
            $v1->get('/bookmarks', [
                'controller' => 'Bookmarks',
                'action' => 'index',
            ]);
            $v1->get('/bookmark-facets', [
                'controller' => 'Bookmarks',
                'action' => 'facets',
            ]);
            $v1->get('/crashes/{crashId}/recent-bookmarks', [
                'controller' => 'Bookmarks',
                'action' => 'recentCrash',
            ])->setPass(['crashId']);
            $v1->get('/systems', [
                'controller' => 'Bookmarks',
                'action' => 'systems',
            ]);
            $v1->get('/bodies', [
                'controller' => 'Bookmarks',
                'action' => 'bodies',
            ]);
            $v1->get('/bodies/{id}/locations', [
                'controller' => 'Bookmarks',
                'action' => 'locations',
            ])->setPass(['id']);
            $v1->get('/bookmarks/{id}', [
                'controller' => 'Bookmarks',
                'action' => 'view',
            ])->setPass(['id']);
            $v1->delete('/bookmarks/{id}', [
                'controller' => 'Bookmarks',
                'action' => 'delete',
            ])->setPass(['id']);
            $v1->get('/session', [
                'controller' => 'Sessions',
                'action' => 'view',
            ]);
            $v1->delete('/session', [
                'controller' => 'Sessions',
                'action' => 'delete',
            ]);
            $v1->get('/account', [
                'controller' => 'Accounts',
                'action' => 'view',
            ]);
            $v1->get('/crashes', [
                'controller' => 'Crashes',
                'action' => 'index',
            ]);
            $v1->post('/crashes', [
                'controller' => 'Crashes',
                'action' => 'add',
            ]);
            $v1->get('/public/crashes', [
                'controller' => 'Crashes',
                'action' => 'publicIndex',
            ]);
            $v1->get('/public/crashes/{crashId}', [
                'controller' => 'Crashes',
                'action' => 'publicView',
            ])->setPass(['crashId']);
            $v1->delete('/crashes/{crashId}', [
                'controller' => 'Crashes',
                'action' => 'delete',
            ])->setPass(['crashId']);
            $v1->get('/crashes/{crashId}/members', [
                'controller' => 'CrashMemberships',
                'action' => 'index',
            ])->setPass(['crashId']);
            $v1->patch('/crashes/{crashId}/members/{accountId}', [
                'controller' => 'CrashMemberships',
                'action' => 'update',
            ])->setPass(['crashId', 'accountId']);
            $v1->delete('/crashes/{crashId}/members/current', [
                'controller' => 'CrashMemberships',
                'action' => 'leave',
            ])->setPass(['crashId']);
            $v1->delete('/crashes/{crashId}/members/{accountId}', [
                'controller' => 'CrashMemberships',
                'action' => 'delete',
            ])->setPass(['crashId', 'accountId']);
            $v1->get('/crashes/{crashId}/join-settings', [
                'controller' => 'CrashJoin',
                'action' => 'settings',
            ])->setPass(['crashId']);
            $v1->put('/crashes/{crashId}/join-settings', [
                'controller' => 'CrashJoin',
                'action' => 'replaceSettings',
            ])->setPass(['crashId']);
            $v1->get('/crashes/{crashId}/join-tokens', [
                'controller' => 'CrashJoin',
                'action' => 'tokenIndex',
            ])->setPass(['crashId']);
            $v1->post('/crashes/{crashId}/join-tokens', [
                'controller' => 'CrashJoin',
                'action' => 'tokenAdd',
            ])->setPass(['crashId']);
            $v1->delete('/crashes/{crashId}/join-tokens/{tokenId}', [
                'controller' => 'CrashJoin',
                'action' => 'tokenDelete',
            ])->setPass(['crashId', 'tokenId']);
            $v1->post('/crashes/{crashId}/join-requests', [
                'controller' => 'CrashJoin',
                'action' => 'requestAdd',
            ])->setPass(['crashId']);
            $v1->post('/join-requests', [
                'controller' => 'CrashJoin',
                'action' => 'codeRequestAdd',
            ]);
            $v1->get('/crashes/{crashId}/join-requests', [
                'controller' => 'CrashJoin',
                'action' => 'requestIndex',
            ])->setPass(['crashId']);
            $v1->get('/crashes/{crashId}/join-requests/{requestId}', [
                'controller' => 'CrashJoin',
                'action' => 'requestView',
            ])->setPass(['crashId', 'requestId']);
            $v1->patch('/crashes/{crashId}/join-requests/{requestId}', [
                'controller' => 'CrashJoin',
                'action' => 'requestDecide',
            ])->setPass(['crashId', 'requestId']);
            $v1->get('/account/join-requests', [
                'controller' => 'CrashJoin',
                'action' => 'accountRequestIndex',
            ]);
            $v1->delete('/account/join-requests/{requestId}', [
                'controller' => 'CrashJoin',
                'action' => 'accountRequestDelete',
            ])->setPass(['requestId']);
            $v1->patch('/account', [
                'controller' => 'Accounts',
                'action' => 'update',
            ]);
            $v1->get('/account/plugin-access-key', [
                'controller' => 'PluginAccessKeys',
                'action' => 'view',
            ]);
            $v1->post('/account/plugin-access-key', [
                'controller' => 'PluginAccessKeys',
                'action' => 'add',
            ]);
            $v1->delete('/account/plugin-access-key', [
                'controller' => 'PluginAccessKeys',
                'action' => 'delete',
            ]);
            $v1->get('/account/pending-uploads', [
                'controller' => 'PendingUploads',
                'action' => 'index',
            ]);
            $v1->delete('/account/pending-uploads/{id}', [
                'controller' => 'PendingUploads',
                'action' => 'delete',
            ])->setPass(['id']);
            $v1->get('/admin/queue', [
                'controller' => 'Admin',
                'action' => 'queue',
            ]);
            $v1->get('/admin/pending-uploads', [
                'controller' => 'Admin',
                'action' => 'pending',
            ]);
            $v1->post('/admin/pending-uploads/{id}/retry', [
                'controller' => 'Admin',
                'action' => 'retry',
            ])->setPass(['id']);
            $v1->delete('/admin/pending-uploads/{id}', [
                'controller' => 'Admin',
                'action' => 'remove',
            ])->setPass(['id']);
        });
    });

    $routes->get('/api/openapi.json', [
        'controller' => 'ApiDocs',
        'action' => 'schema',
    ]);
    $routes->get('/api/docs', [
        'controller' => 'ApiDocs',
        'action' => 'index',
    ]);
    $routes->post('/submit', ['controller' => 'Submit', 'action' => 'submit']);
    $routes->get('/auth/frontier', [
        'controller' => 'Frontier',
        'action' => 'start',
    ]);
    $routes->get('/auth/frontier/callback', [
        'controller' => 'Frontier',
        'action' => 'callback',
    ]);
    $routes->get('/', ['controller' => 'Spa', 'action' => 'index']);
    $routes->get('/bookmarks', ['controller' => 'Spa', 'action' => 'index']);
    $routes->get('/crashes', ['controller' => 'Spa', 'action' => 'index']);
    $routes->get('/account', ['controller' => 'Spa', 'action' => 'index']);
    $routes->get('/admin', ['controller' => 'Spa', 'action' => 'index']);
};
