<?php
declare(strict_types=1);

namespace App\Test\TestCase\Startup;

use App\Startup\ContainerStartupCoordinator;
use App\Startup\DevelopmentAccessInitializer;
use App\Startup\StartupMigrator;
use ArrayObject;
use Cake\TestSuite\TestCase;
use RuntimeException;

class ContainerStartupCoordinatorTest extends TestCase
{
    public function testCoordinatorMigratesBeforeInitializingDevelopmentAccess(): void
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
        $developmentAccess = new class ($calls) extends DevelopmentAccessInitializer {
            /**
             * @param \ArrayObject<int, string> $calls Recorded calls.
             */
            public function __construct(private ArrayObject $calls)
            {
            }

            public function run(): void
            {
                $this->calls[] = 'development-access';
            }
        };

        (new ContainerStartupCoordinator($migrator, $developmentAccess))->run();

        $this->assertSame(['migrate', 'development-access'], $calls->getArrayCopy());
    }

    public function testCoordinatorStopsWhenMigrationFails(): void
    {
        $developmentAccessRan = new ArrayObject(['value' => false]);
        $migrator = new class extends StartupMigrator {
            public function run(): void
            {
                throw new RuntimeException('migration failed');
            }
        };
        $developmentAccess = new class ($developmentAccessRan) extends DevelopmentAccessInitializer {
            /**
             * @param \ArrayObject<string, bool> $ran Recorded call state.
             */
            public function __construct(private ArrayObject $ran)
            {
            }

            public function run(): void
            {
                $this->ran['value'] = true;
            }
        };

        try {
            (new ContainerStartupCoordinator($migrator, $developmentAccess))->run();
            $this->fail('The coordinator did not stop after migration failure.');
        } catch (RuntimeException $exception) {
            $this->assertSame('migration failed', $exception->getMessage());
        }

        $this->assertFalse($developmentAccessRan['value']);
    }
}
