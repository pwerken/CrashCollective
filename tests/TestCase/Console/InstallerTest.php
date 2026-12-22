<?php
declare(strict_types=1);

namespace App\Test\TestCase\Console;

use App\Console\Installer;
use Composer\Composer;
use Composer\IO\NullIO;
use Composer\Script\Event;
use Composer\Util\ProcessExecutor;
use PHPUnit\Framework\TestCase;

class InstallerTest extends TestCase
{
    public function testFrontendDependenciesAreInstalledInDevelopmentMode(): void
    {
        $event = new Event(
            'post-install-cmd',
            new Composer(),
            new NullIO(),
            true,
        );
        $process = new class extends ProcessExecutor {
            /**
             * @var list<string>
             */
            public array $commands = [];

            /**
             * @inheritDoc
             */
            public function execute($command, &$output = null, ?string $cwd = null): int
            {
                $this->commands[] = implode(' ', (array)$command);

                return 0;
            }
        };

        Installer::installFrontendDependencies($event, $process);

        $this->assertSame(['npm ci'], $process->commands);
    }

    public function testFrontendDependenciesAreSkippedOutsideDevelopmentMode(): void
    {
        $event = new Event(
            'post-install-cmd',
            new Composer(),
            new NullIO(),
            false,
        );
        $process = new class extends ProcessExecutor {
            /**
             * @var list<string>
             */
            public array $commands = [];

            /**
             * @inheritDoc
             */
            public function execute($command, &$output = null, ?string $cwd = null): int
            {
                $this->commands[] = implode(' ', (array)$command);

                return 0;
            }
        };

        Installer::installFrontendDependencies($event, $process);

        $this->assertSame([], $process->commands);
    }
}
