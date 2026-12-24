<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Integration;

use App\Model\Integration\DisabledSpanshProvider;
use App\Model\Integration\HttpSpanshProvider;
use Cake\Core\Configure;
use Cake\TestSuite\TestCase;

class HttpSpanshProviderTest extends TestCase
{
    private mixed $configuration;

    protected function setUp(): void
    {
        parent::setUp();

        $this->configuration = Configure::read('CrashCollective.spansh');
    }

    protected function tearDown(): void
    {
        Configure::write('CrashCollective.spansh', $this->configuration);

        parent::tearDown();
    }

    public function testBuildsProviderFromCakeConfiguration(): void
    {
        Configure::write('CrashCollective.spansh', [
            'dumpUrl' => 'https://spansh.test/dump/{system_address}',
            'systemSearchUrl' =>
                'https://spansh.test/search?q={system_name}',
        ]);

        $provider = HttpSpanshProvider::fromConfig();

        $this->assertInstanceOf(HttpSpanshProvider::class, $provider);
        $this->assertTrue($provider->isEnabled());
    }

    public function testIncompleteConfigurationDisablesProvider(): void
    {
        Configure::write('CrashCollective.spansh', [
            'dumpUrl' => '',
            'systemSearchUrl' =>
                'https://spansh.test/search?q={system_name}',
        ]);

        $this->assertInstanceOf(
            DisabledSpanshProvider::class,
            HttpSpanshProvider::fromConfig(),
        );
    }
}
