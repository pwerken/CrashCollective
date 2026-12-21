<?php
declare(strict_types=1);

namespace App\Model\Service;

/**
 * Links a verified Frontier identity to a local account.
 *
 * The linker owns account selection, creation, and recovery constraints. It
 * does not implement the external OAuth protocol.
 */
final class FrontierIdentityLinker
{
}
