<?php
declare(strict_types=1);

namespace App\Test\TestCase\Middleware;

use App\Middleware\HostHeaderMiddleware;
use Cake\Core\Configure;
use Cake\Http\Exception\BadRequestException;
use Cake\Http\Exception\InternalErrorException;
use Cake\Http\Response;
use Cake\Http\ServerRequestFactory;
use Cake\Routing\Router;
use Cake\TestSuite\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

class HostHeaderMiddlewareTest extends TestCase
{
    private mixed $debug;

    private mixed $fullBaseUrl;

    private mixed $trustedProxy;

    private string $routerFullBaseUrl;

    private mixed $derivedByProxy;

    protected function setUp(): void
    {
        parent::setUp();

        $this->debug = Configure::read('debug');
        $this->fullBaseUrl = Configure::read('App.fullBaseUrl');
        $this->trustedProxy = Configure::read('App.trustedProxy');
        $this->routerFullBaseUrl = Router::fullBaseUrl();
        $this->derivedByProxy = Configure::read(
            'App.fullBaseUrlDerivedByProxy',
        );
        Configure::write('debug', false);
    }

    protected function tearDown(): void
    {
        Configure::write('debug', $this->debug);
        Configure::write('App.fullBaseUrl', $this->fullBaseUrl);
        Configure::write('App.trustedProxy', $this->trustedProxy);
        Router::fullBaseUrl($this->routerFullBaseUrl);
        Configure::write(
            'App.fullBaseUrlDerivedByProxy',
            $this->derivedByProxy,
        );

        parent::tearDown();
    }

    public function testProductionRequiresCanonicalUrlOrTrustedProxy(): void
    {
        Configure::write('App.fullBaseUrl', false);
        Configure::write('App.trustedProxy', false);

        $this->expectException(InternalErrorException::class);
        $this->expectExceptionMessage(
            'Production requires APP_FULL_BASE_URL or APP_TRUSTED_PROXY=true.',
        );
        (new HostHeaderMiddleware())->process(
            $this->request('internal.local'),
            $this->handler(),
        );
    }

    public function testConfiguredUrlValidatesRequestHost(): void
    {
        Configure::write('App.fullBaseUrl', 'https://example.com');
        Configure::write('App.trustedProxy', false);

        $response = (new HostHeaderMiddleware())->process(
            $this->request('example.com'),
            $this->handler(),
        );

        $this->assertSame(204, $response->getStatusCode());
    }

    public function testConfiguredUrlRejectsDifferentRequestHost(): void
    {
        Configure::write('App.fullBaseUrl', 'https://example.com');
        Configure::write('App.trustedProxy', false);

        $this->expectException(BadRequestException::class);
        (new HostHeaderMiddleware())->process(
            $this->request('attacker.example'),
            $this->handler(),
        );
    }

    public function testTrustedProxyDerivesCanonicalUrl(): void
    {
        Configure::write('App.fullBaseUrl', false);
        Configure::write('App.trustedProxy', true);
        $request = $this->request('internal.local', [
            'HTTP_X_FORWARDED_PROTO' => 'https',
            'HTTP_X_FORWARDED_HOST' => 'public.example:8443',
        ]);

        $response = (new HostHeaderMiddleware())->process(
            $request,
            $this->handler(),
        );

        $this->assertSame(204, $response->getStatusCode());
        $this->assertSame(
            'https://public.example:8443',
            Configure::read('App.fullBaseUrl'),
        );
        $this->assertSame(
            'https://public.example:8443',
            Router::fullBaseUrl(),
        );
    }

    public function testTrustedProxyRejectsInvalidForwardedHost(): void
    {
        Configure::write('App.fullBaseUrl', false);
        Configure::write('App.trustedProxy', true);

        $this->expectException(BadRequestException::class);
        (new HostHeaderMiddleware())->process(
            $this->request('internal.local', [
                'HTTP_X_FORWARDED_PROTO' => 'https',
                'HTTP_X_FORWARDED_HOST' => 'public.example, attacker.example',
            ]),
            $this->handler(),
        );
    }

    public function testConfiguredUrlTakesPrecedenceOverTrustedProxy(): void
    {
        Configure::write('App.fullBaseUrl', 'https://configured.example');
        Configure::write('App.trustedProxy', true);

        (new HostHeaderMiddleware())->process(
            $this->request('configured.example', [
                'HTTP_X_FORWARDED_PROTO' => 'http',
                'HTTP_X_FORWARDED_HOST' => 'different.example',
            ]),
            $this->handler(),
        );

        $this->assertSame(
            'https://configured.example',
            Configure::read('App.fullBaseUrl'),
        );
    }

    public function testTrustedProxyReplacesPreviousDerivedUrlPerRequest(): void
    {
        Configure::write('App.fullBaseUrl', false);
        Configure::write('App.trustedProxy', true);
        $middleware = new HostHeaderMiddleware();
        $middleware->process(
            $this->request('internal.local', [
                'HTTP_X_FORWARDED_PROTO' => 'https',
                'HTTP_X_FORWARDED_HOST' => 'first.example',
            ]),
            $this->handler(),
        );

        $middleware->process(
            $this->request('internal.local', [
                'HTTP_X_FORWARDED_PROTO' => 'https',
                'HTTP_X_FORWARDED_HOST' => 'second.example',
            ]),
            $this->handler(),
        );

        $this->assertSame(
            'https://second.example',
            Configure::read('App.fullBaseUrl'),
        );
    }

    /**
     * @param string $host Request host.
     * @param array<string, string> $server Additional server values.
     * @return \Psr\Http\Message\ServerRequestInterface
     */
    private function request(
        string $host,
        array $server = [],
    ): ServerRequestInterface {
        return ServerRequestFactory::fromGlobals(
            $server + [
                'REQUEST_METHOD' => 'GET',
                'HTTP_HOST' => $host,
                'HTTPS' => 'off',
                'SCRIPT_NAME' => '/index.php',
                'REQUEST_URI' => '/',
            ],
        );
    }

    private function handler(): RequestHandlerInterface
    {
        return new class implements RequestHandlerInterface {
            public function handle(
                ServerRequestInterface $request,
            ): ResponseInterface {
                return (new Response())->withStatus(204);
            }
        };
    }
}
