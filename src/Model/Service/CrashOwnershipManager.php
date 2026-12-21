<?php
declare(strict_types=1);

namespace App\Model\Service;

/**
 * Transfers crash ownership and applies deletion rules.
 *
 * The manager owns the unique-owner invariant and related transactions.
 * Ordinary member and join-request management stay in other workflows.
 */
final class CrashOwnershipManager
{
}
