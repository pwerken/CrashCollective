<?php
declare(strict_types=1);

namespace App\Startup;

/**
 * Coordinates migration completion before container processes start.
 *
 * The coordinator owns startup ordering and failure propagation. Process
 * supervision and image assembly remain in deployment configuration.
 */
final class ContainerStartupCoordinator
{
    /**
     * @param \App\Startup\StartupMigrator|null $migrator Migration runner override.
     */
    public function __construct(
        private ?StartupMigrator $migrator = null,
    ) {
    }

    /**
     * Complete database preparation before web processes start.
     *
     * @return void
     */
    public function run(): void
    {
        ($this->migrator ?? new StartupMigrator())->run();
    }
}
