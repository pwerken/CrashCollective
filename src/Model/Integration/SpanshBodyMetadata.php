<?php
declare(strict_types=1);

namespace App\Model\Integration;

final readonly class SpanshBodyMetadata
{
    /**
     * @param int $systemAddress Spansh system address.
     * @param int $bodyId Spansh body ID.
     * @param string $bodyName Spansh body name.
     * @param float $systemX Galactic x coordinate in light years.
     * @param float $systemY Galactic y coordinate in light years.
     * @param float $systemZ Galactic z coordinate in light years.
     * @param string $planetType Normalized planet type.
     * @param int $locationCount Mining location count.
     * @param float $gravity Surface gravity in g.
     * @param float $surfaceTemperature Surface temperature in kelvin.
     * @param string|null $volcanism Volcanism description.
     * @param float $radius Planet radius in metres.
     */
    public function __construct(
        public int $systemAddress,
        public int $bodyId,
        public string $bodyName,
        public float $systemX,
        public float $systemY,
        public float $systemZ,
        public string $planetType,
        public int $locationCount,
        public float $gravity,
        public float $surfaceTemperature,
        public ?string $volcanism,
        public float $radius,
    ) {
    }
}
