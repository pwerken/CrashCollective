<?php
declare(strict_types=1);

namespace App\Model\Integration;

use App\Model\Entity\System;

interface SpanshProvider
{
    /**
     * @return bool
     */
    public function isEnabled(): bool;

    /**
     * @param int $systemAddress Spansh system address.
     * @return \App\Model\Entity\System|null
     */
    public function systemByAddress(int $systemAddress): ?System;

    /**
     * @param string $systemName Exact system name.
     * @return \App\Model\Entity\System|null
     */
    public function systemByName(string $systemName): ?System;
}
