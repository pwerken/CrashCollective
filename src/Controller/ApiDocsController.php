<?php
declare(strict_types=1);

namespace App\Controller;

use Cake\Http\Response;
use RuntimeException;

class ApiDocsController extends AppController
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
     * Render the local Swagger UI.
     *
     * @return null
     */
    public function index(): ?Response
    {
        $this->viewBuilder()->disableAutoLayout();

        return null;
    }

    /**
     * Return the browser API OpenAPI document.
     *
     * @return \Cake\Http\Response
     */
    public function schema(): Response
    {
        $path = ROOT . DS . 'docs' . DS . 'openapi.json';
        $schema = file_get_contents($path);
        if ($schema === false) {
            throw new RuntimeException('The OpenAPI document could not be read.');
        }

        json_decode($schema, flags: JSON_THROW_ON_ERROR);

        return $this->response
            ->withType('application/json')
            ->withHeader('Cache-Control', 'no-store')
            ->withStringBody($schema);
    }
}
