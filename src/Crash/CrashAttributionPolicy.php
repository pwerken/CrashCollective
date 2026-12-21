<?php
declare(strict_types=1);

namespace App\Crash;

/**
 * Selects display attribution for a crash bookmark copy.
 *
 * The policy combines account and per-crash preferences. It preserves the
 * stored attribution string and does not change account ownership.
 */
final class CrashAttributionPolicy
{
}
