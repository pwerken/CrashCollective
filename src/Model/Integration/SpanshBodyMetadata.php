<?php
declare(strict_types=1);

namespace App\Model\Integration;

final readonly class SpanshBodyMetadata
{
    /**
     * @param int $systemAddress Spansh system address.
     * @param int $bodyId Spansh body ID.
     * @param string $bodyName Spansh body name.
     * @param string $planetType Normalized planet type.
     * @param int $locationCount Mining location count.
     */
    public function __construct(
        public int $systemAddress,
        public int $bodyId,
        public string $bodyName,
        public string $planetType,
        public int $locationCount,
    ) {
    }
}
