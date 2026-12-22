<?php
declare(strict_types=1);

namespace App\Test\TestCase\Startup;

use App\Startup\ContainerStartupCoordinator;
use App\Startup\StartupMigrator;
use ArrayObject;
use Cake\TestSuite\TestCase;
use RuntimeException;

class ContainerStartupCoordinatorTest extends TestCase
{
    public function testCoordinatorRunsMigrations(): void
    {
        $calls = new ArrayObject();
        $migrator = new class ($calls) extends StartupMigrator {
            /**
             * @param \ArrayObject<int, string> $calls Recorded calls.
             */
            public function __construct(private ArrayObject $calls)
            {
            }

            public function run(): void
            {
                $this->calls[] = 'migrate';
            }
        };
        (new ContainerStartupCoordinator($migrator))->run();

        $this->assertSame(['migrate'], $calls->getArrayCopy());
    }

    public function testCoordinatorStopsWhenMigrationFails(): void
    {
        $migrator = new class extends StartupMigrator {
            public function run(): void
            {
                throw new RuntimeException('migration failed');
            }
        };
        try {
            (new ContainerStartupCoordinator($migrator))->run();
            $this->fail('The coordinator did not stop after migration failure.');
        } catch (RuntimeException $exception) {
            $this->assertSame('migration failed', $exception->getMessage());
        }
    }
}
