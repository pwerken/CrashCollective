<?php
declare(strict_types=1);

namespace App\Controller;

use Cake\Http\Response;

class SmokeController extends AppController
{
    /**
     * Return the application smoke status.
     */
    public function index(): Response
    {
        return $this->response
            ->withType('application/json')
            ->withStringBody((string)json_encode([
                'data' => [
                    'status' => 'ok',
                    'service' => 'crash-collective',
                ],
            ], JSON_THROW_ON_ERROR));
    }
}
