<?php
declare(strict_types=1);

namespace App\Controller;

use Cake\Http\Response;

class SubmitController extends AppController
{
    /**
     * Reserve the RhinoSpotter synchronization endpoint.
     */
    public function submit(): Response
    {
        return $this->response
            ->withStatus(501)
            ->withType('application/json')
            ->withStringBody((string)json_encode([
                'error' => [
                    'code' => 'not_implemented',
                    'message' => 'RhinoSpotter synchronization is not available yet.',
                ],
            ], JSON_THROW_ON_ERROR));
    }
}
