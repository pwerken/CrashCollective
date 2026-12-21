<?php
declare(strict_types=1);

namespace App\Model\Service;

/**
 * Issues, reveals, rotates, and revokes account plugin access keys.
 *
 * The manager owns key lifecycle transactions and digest storage. It uses
 * encryption and lookup helpers but never logs plaintext keys.
 */
final class PluginKeyManager
{
}
