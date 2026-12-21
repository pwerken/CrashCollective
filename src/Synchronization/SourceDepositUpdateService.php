<?php
declare(strict_types=1);

namespace App\Synchronization;

/**
 * Applies an uploaded source state according to its update order.
 *
 * The service owns out-of-order upload protection and source persistence.
 * It does not define RhinoSpotter distance or location matching.
 */
final class SourceDepositUpdateService
{
}
