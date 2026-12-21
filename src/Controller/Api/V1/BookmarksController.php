<?php
declare(strict_types=1);

namespace App\Controller\Api\V1;

use App\Controller\AppController;
use App\Model\Service\SynchronizationStatusReader;
use Cake\Http\Response;

/**
 * Handles the browser bookmark collection and resource routes.
 *
 * The controller translates HTTP data and responses. The development
 * synchronization list and future access workflows stay in model services.
 */
class BookmarksController extends AppController
{
    /**
     * Return the development synchronization list.
     *
     * @return \Cake\Http\Response
     */
    public function index(): Response
    {
        $data = (new SynchronizationStatusReader())->read();
        if ($data === null) {
            return $this->jsonResponse(503, [
                'error' => [
                    'code' => 'development_account_unavailable',
                    'message' => 'Development synchronization access is not configured.',
                ],
            ]);
        }

        return $this->jsonResponse(200, ['data' => $data]);
    }
}
