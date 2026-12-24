<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Test\Support\OpenApiContract;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class ApplicationShellTest extends TestCase
{
    use IntegrationTestTrait;

    public function testSpaIsServed(): void
    {
        $this->get('/');

        $this->assertResponseOk();
        $this->assertResponseContains('<div id="app"></div>');
        $this->assertResponseContains('/assets/app.js');
        $this->assertResponseRegExp(
            '/<meta\s+name="csrf-token"\s+content="[^"]+"/',
        );
        $this->assertResponseRegExp(
            '/<meta name="app-version" content="0\.1\.0\+[0-9a-f]{7}">/',
        );
    }

    #[DataProvider('spaRoutes')]
    public function testSpaRoutesServeTheApplicationShell(string $path): void
    {
        $this->get($path);

        $this->assertResponseOk();
        $this->assertResponseContains('<div id="app"></div>');
    }

    /**
     * @return array<string, array{string}>
     */
    public static function spaRoutes(): array
    {
        return [
            'overview' => ['/'],
            'bookmarks' => ['/bookmarks'],
            'crashes' => ['/crashes'],
            'account' => ['/account'],
            'administration' => ['/admin'],
        ];
    }

    public function testHealthEndpointReturnsJson(): void
    {
        $this->get('/api/v1/health');

        $this->assertResponseOk();
        $this->assertContentType('application/json');
        $this->assertHeader('Cache-Control', 'no-store');
        $this->assertJsonStringEqualsJsonString(
            '{"data":{"status":"ok","service":"crash-collective"}}',
            (string)$this->_response->getBody(),
        );
        OpenApiContract::load()->assertResponse(
            $this,
            '/health',
            'get',
            200,
            $this->_response->getHeaderLine('Content-Type'),
            (string)$this->_response->getBody(),
        );
    }

    public function testSmokeEndpointNoLongerExists(): void
    {
        $this->get('/api/v1/smoke');

        $this->assertResponseCode(404);
    }

    #[DataProvider('stateChangingBrowserRequests')]
    public function testStateChangingBrowserRequestsRequireCsrfToken(
        string $method,
        string $path,
    ): void {
        $this->$method($path);

        $this->assertResponseCode(403);
        $this->assertContentType('application/problem+json');
        $this->assertJsonStringEqualsJsonString(
            '{"type":"https://crashcollective.invalid/problems/'
            . 'csrf-token-invalid","title":"CSRF token invalid","status":403,'
            . '"detail":"The request requires a valid CSRF token."}',
            (string)$this->_response->getBody(),
        );
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function stateChangingBrowserRequests(): array
    {
        return [
            'delete bookmark' => ['delete', '/api/v1/bookmarks/1'],
            'sign out' => ['delete', '/api/v1/session'],
            'update account' => ['patch', '/api/v1/account'],
            'issue plugin key' => ['post', '/api/v1/account/plugin-access-key'],
            'revoke plugin key' => ['delete', '/api/v1/account/plugin-access-key'],
            'remove pending upload' => [
                'delete',
                '/api/v1/account/pending-uploads/1',
            ],
            'retry pending upload as admin' => [
                'post',
                '/api/v1/admin/pending-uploads/1/retry',
            ],
            'remove pending upload as admin' => [
                'delete',
                '/api/v1/admin/pending-uploads/1',
            ],
            'create crash' => ['post', '/api/v1/crashes'],
            'join with code' => ['post', '/api/v1/join-requests'],
            'delete crash' => ['delete', '/api/v1/crashes/1'],
            'update membership' => [
                'patch',
                '/api/v1/crashes/1/members/1',
            ],
            'remove membership' => [
                'delete',
                '/api/v1/crashes/1/members/1',
            ],
            'leave crash' => ['delete', '/api/v1/crashes/1/members/current'],
        ];
    }

    public function testOpenApiDocumentIsServed(): void
    {
        $this->get('/api/openapi.json');

        $this->assertResponseOk();
        $this->assertContentType('application/json');
        $schema = json_decode(
            (string)$this->_response->getBody(),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
        $this->assertSame('3.1.0', $schema['openapi']);
        $this->assertArrayHasKey('/bookmarks', $schema['paths']);
        $this->assertArrayHasKey('/bookmarks/{depositId}', $schema['paths']);
        $this->assertSame(
            [['browserSession' => [], 'csrfToken' => []]],
            $schema['paths']['/bookmarks/{depositId}']['delete']['security'],
        );
        $this->assertSame(
            '#/components/responses/CsrfTokenInvalid',
            $schema['paths']['/bookmarks/{depositId}']['delete']['responses']['403']['$ref'],
        );
        $this->assertSame(
            'X-CSRF-Token',
            $schema['components']['securitySchemes']['csrfToken']['name'],
        );
        $operations = [];
        foreach ($schema['paths'] as $path => $pathItem) {
            foreach (['get', 'post', 'put', 'patch', 'delete'] as $method) {
                if (isset($pathItem[$method])) {
                    $operations[] = strtoupper($method) . ' ' . $path;
                }
            }
        }
        $this->assertSame([
            'GET /health',
            'GET /session',
            'DELETE /session',
            'GET /account',
            'PATCH /account',
            'GET /account/plugin-access-key',
            'POST /account/plugin-access-key',
            'DELETE /account/plugin-access-key',
            'GET /account/pending-uploads',
            'DELETE /account/pending-uploads/{id}',
            'GET /admin/queue',
            'GET /admin/pending-uploads',
            'POST /admin/pending-uploads/{id}/retry',
            'DELETE /admin/pending-uploads/{id}',
            'GET /crashes',
            'POST /crashes',
            'DELETE /crashes/{crashId}',
            'GET /crashes/{crashId}/members',
            'PATCH /crashes/{crashId}/members/{accountId}',
            'DELETE /crashes/{crashId}/members/{accountId}',
            'DELETE /crashes/{crashId}/members/current',
            'GET /overview',
            'GET /bookmarks',
            'GET /crashes/{crashId}/recent-bookmarks',
            'GET /bookmark-facets',
            'GET /systems',
            'GET /bodies',
            'GET /bodies/{bodyId}/locations',
            'GET /bookmarks/{depositId}',
            'DELETE /bookmarks/{depositId}',
            'GET /public/crashes',
            'GET /public/crashes/{crashId}',
            'GET /crashes/{crashId}/join-settings',
            'PUT /crashes/{crashId}/join-settings',
            'GET /crashes/{crashId}/join-tokens',
            'POST /crashes/{crashId}/join-tokens',
            'DELETE /crashes/{crashId}/join-tokens/{tokenId}',
            'POST /join-requests',
            'GET /crashes/{crashId}/join-requests',
            'POST /crashes/{crashId}/join-requests',
            'GET /account/join-requests',
            'DELETE /account/join-requests/{requestId}',
            'GET /crashes/{crashId}/join-requests/{requestId}',
            'PATCH /crashes/{crashId}/join-requests/{requestId}',
        ], $operations);
        foreach ($schema['paths'] as $pathItem) {
            foreach (['post', 'put', 'patch', 'delete'] as $method) {
                if (!isset($pathItem[$method])) {
                    continue;
                }
                $security = $pathItem[$method]['security'] ?? $schema['security'];
                $this->assertTrue(
                    array_any(
                        $security,
                        static fn(array $requirement): bool => array_key_exists(
                            'csrfToken',
                            $requirement,
                        ),
                    ),
                    "OpenAPI does not require CSRF protection for {$method}.",
                );
            }
        }
    }

    public function testSwaggerUiUsesTheLocalOpenApiDocument(): void
    {
        $this->get('/api/docs');

        $this->assertResponseOk();
        $this->assertContentType('text/html');
        $this->assertResponseContains('/api/openapi.json');
        $this->assertResponseContains('/assets/swagger-ui.css');
        $this->assertResponseContains('/assets/swagger-ui-bundle.js');
    }

    public function testSynchronizationListRequiresAuthentication(): void
    {
        $this->get('/api/v1/bookmarks');

        $this->assertResponseCode(401);
        $this->assertContentType('application/problem+json');
        $this->assertJsonStringEqualsJsonString(
            '{"type":"https://crashcollective.invalid/problems/'
            . 'authentication-required","title":"Authentication required",'
            . '"status":401,"detail":"The browser API requires an '
            . 'authenticated account."}',
            (string)$this->_response->getBody(),
        );
    }
}
