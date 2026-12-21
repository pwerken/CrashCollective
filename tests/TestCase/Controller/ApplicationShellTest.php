<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use Cake\Core\Configure;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;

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
    }

    public function testSmokeEndpointReturnsJson(): void
    {
        $this->get('/api/v1/smoke');

        $this->assertResponseOk();
        $this->assertContentType('application/json');
        $this->assertJsonStringEqualsJsonString(
            '{"data":{"status":"ok","service":"crash-collective"}}',
            (string)$this->_response->getBody(),
        );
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

    public function testSynchronizationListReportsMissingDevelopmentAccount(): void
    {
        $configured = Configure::read('CrashCollective.developmentAccountEmail');
        Configure::write('CrashCollective.developmentAccountEmail', '');

        try {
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
        } finally {
            Configure::write('CrashCollective.developmentAccountEmail', $configured);
        }
    }
}
