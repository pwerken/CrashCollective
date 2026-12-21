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
}
