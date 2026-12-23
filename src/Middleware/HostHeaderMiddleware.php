<?php
declare(strict_types=1);

namespace App\Middleware;

use Cake\Core\Configure;
use Cake\Http\Exception\BadRequestException;
use Cake\Http\Exception\InternalErrorException;
use Cake\Routing\Router;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Middleware to validate Host header and prevent Host Header Injection attacks.
 *
 * In production, this middleware validates the configured canonical host or
 * derives a canonical host from an explicitly trusted reverse proxy.
 *
 * @see https://owasp.org/www-project-web-security-testing-guide/latest/4-Web_Application_Security_Testing/07-Input_Validation_Testing/17-Testing_for_Host_Header_Injection
 */
class HostHeaderMiddleware implements MiddlewareInterface
{
    /**
     * Process the request and validate the Host header.
     *
     * @param \Psr\Http\Message\ServerRequestInterface $request The request.
     * @param \Psr\Http\Server\RequestHandlerInterface $handler The request handler.
     * @return \Psr\Http\Message\ResponseInterface A response.
     */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if (Configure::read('debug')) {
            return $handler->handle($request);
        }

        $fullBaseUrl = Configure::read('App.fullBaseUrl');
        $trustedProxy = filter_var(
            Configure::read('App.trustedProxy', false),
            FILTER_VALIDATE_BOOL,
        );
        $derivedByProxy = (bool)Configure::read(
            'App.fullBaseUrlDerivedByProxy',
            false,
        );
        if (
            (!$fullBaseUrl || $derivedByProxy)
            && !$trustedProxy
        ) {
            throw new InternalErrorException(
                'Production requires APP_FULL_BASE_URL or APP_TRUSTED_PROXY=true.',
            );
        }
        if ($fullBaseUrl && !$derivedByProxy) {
            $this->validateConfiguredHost($request, (string)$fullBaseUrl);

            return $handler->handle($request);
        }

        $derivedUrl = $this->deriveTrustedProxyUrl($request);
        Configure::write('App.fullBaseUrl', $derivedUrl);
        Configure::write('App.fullBaseUrlDerivedByProxy', true);
        Router::fullBaseUrl($derivedUrl);

        return $handler->handle($request);
    }

    /**
     * @param \Psr\Http\Message\ServerRequestInterface $request Request.
     * @param string $fullBaseUrl Configured canonical URL.
     * @return void
     */
    private function validateConfiguredHost(
        ServerRequestInterface $request,
        string $fullBaseUrl,
    ): void {
        $configuredHost = parse_url($fullBaseUrl, PHP_URL_HOST);
        $requestHost = $request->getUri()->getHost();

        if ($configuredHost && $requestHost && strtolower($configuredHost) !== strtolower($requestHost)) {
            throw new BadRequestException(
                'Invalid Host header. Request host does not match configured application host.',
            );
        }
    }

    /**
     * @param \Psr\Http\Message\ServerRequestInterface $request Request.
     * @return string
     */
    private function deriveTrustedProxyUrl(
        ServerRequestInterface $request,
    ): string {
        $proto = strtolower(trim(
            $request->getHeaderLine('X-Forwarded-Proto'),
        ));
        $host = trim($request->getHeaderLine('X-Forwarded-Host'));
        if (
            !in_array($proto, ['http', 'https'], true)
            || $host === ''
            || str_contains($host, ',')
            || preg_match('/\s|\/|\\\\|[?#@]/', $host) === 1
        ) {
            throw new BadRequestException(
                'Trusted proxy headers are missing or invalid.',
            );
        }
        $url = sprintf('%s://%s', $proto, $host);
        $parts = parse_url($url);
        if (
            !is_array($parts)
            || ($parts['scheme'] ?? null) !== $proto
            || !isset($parts['host'])
            || isset($parts['path'])
            || isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['query'])
            || isset($parts['fragment'])
        ) {
            throw new BadRequestException(
                'Trusted proxy headers are missing or invalid.',
            );
        }

        return $url;
    }
}
