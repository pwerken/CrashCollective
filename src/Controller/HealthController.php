<?php
declare(strict_types=1);

namespace App\Controller;

use Cake\Http\Response;

class HealthController extends AppController
{
    /**
     * @return void
     */
    public function initialize(): void
    {
        parent::initialize();
        $this->Authorization->skipAuthorization();
    }

    /**
     * Return the application health status.
     *
     * @return \Cake\Http\Response
     */
    public function index(): Response
    {
        return $this->jsonResponse(200, [
            'data' => [
                'status' => 'ok',
                'service' => 'crash-collective',
            ],
        ]);
    }
}
