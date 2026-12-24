<?php
declare(strict_types=1);

namespace App\Model\Integration;

use App\Model\Entity\System;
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
     * @return \App\Model\Entity\System|null
     */
    public function systemByAddress(int $systemAddress): ?System
    {
        throw new LogicException('The Spansh integration is not configured.');
    }

    /**
     * @param string $systemName Exact system name.
     * @return \App\Model\Entity\System|null
     */
    public function systemByName(string $systemName): ?System
    {
        throw new LogicException('The Spansh integration is not configured.');
    }
}
