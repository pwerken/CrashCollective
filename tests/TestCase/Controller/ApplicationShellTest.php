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

    public function testSynchronizationListReportsMissingDevelopmentAccount(): void
    {
        $configured = Configure::read('CrashCollective.developmentAccountEmail');
        Configure::write('CrashCollective.developmentAccountEmail', '');

        try {
            $this->get('/api/v1/bookmarks');

            $this->assertResponseCode(503);
            $this->assertContentType('application/json');
            $this->assertJsonStringEqualsJsonString(
                '{"error":{"code":"development_account_unavailable",'
                . '"message":"Development synchronization access is not configured."}}',
                (string)$this->_response->getBody(),
            );
        } finally {
            Configure::write('CrashCollective.developmentAccountEmail', $configured);
        }
    }
}
