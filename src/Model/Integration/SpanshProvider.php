<?php
declare(strict_types=1);

namespace App\Model\Integration;

interface SpanshProvider
{
    /**
     * @return bool
     */
    public function isEnabled(): bool;

    /**
     * @param int $systemAddress Spansh system address.
     * @return array<string, mixed>
     */
    public function systemByAddress(int $systemAddress): array;

    /**
     * @param string $systemName Exact system name.
     * @return array<string, mixed>
     */
    public function systemByName(string $systemName): array;
}
