<?php
declare(strict_types=1);

namespace App\Model\Integration;

use LogicException;

final class DisabledSpanshProvider implements SpanshProvider
{
    /**
     * @return bool
     */
    public function isEnabled(): bool
    {
        return false;
    }

    /**
     * @param int $systemAddress Spansh system address.
     * @return array<string, mixed>
     */
    public function systemByAddress(int $systemAddress): array
    {
        throw new LogicException('The Spansh integration is not configured.');
    }

    /**
     * @param string $systemName Exact system name.
     * @return array<string, mixed>
     */
    public function systemByName(string $systemName): array
    {
        throw new LogicException('The Spansh integration is not configured.');
    }
}
