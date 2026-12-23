<?php
declare(strict_types=1);

namespace App\Model\Integration;

final readonly class SpanshSystemIdentity
{
    /**
     * @param int $systemAddress Spansh system address.
     * @param int $bodyId Spansh body ID.
     * @param float $radius Planet radius in metres.
     */
    public function __construct(
        public int $systemAddress,
        public int $bodyId,
        public float $radius,
    ) {
    }
}
