<?php
declare(strict_types=1);

namespace App\Error;

use Cake\Error\Renderer\WebExceptionRenderer;
use Cake\Http\Exception\InvalidCsrfTokenException;
use Psr\Http\Message\ResponseInterface;

class ExceptionRenderer extends WebExceptionRenderer
{
    /**
     * Render invalid CSRF tokens as browser API problems.
     *
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function render(): ResponseInterface
    {
        if (!$this->error instanceof InvalidCsrfTokenException) {
            return parent::render();
        }

        $response = $this->controller
            ->getResponse()
            ->withStatus(403)
            ->withType('application/problem+json')
            ->withHeader('Cache-Control', 'no-store')
            ->withStringBody((string)json_encode([
                'type' => 'https://crashcollective.invalid/problems/csrf-token-invalid',
                'title' => 'CSRF token invalid',
                'status' => 403,
                'detail' => 'The request requires a valid CSRF token.',
            ], JSON_THROW_ON_ERROR));

        foreach ($this->error->getHeaders() as $name => $value) {
            $response = $response->withHeader($name, $value);
        }

        return $response;
    }
}
