<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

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
}
