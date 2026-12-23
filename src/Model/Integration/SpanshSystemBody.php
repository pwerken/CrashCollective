<?php
declare(strict_types=1);

namespace App\Model\Integration;

final readonly class SpanshSystemBody
{
    /**
     * @param int $systemAddress Spansh system address.
     * @param int $bodyId Spansh body ID.
     * @param string $bodyName Spansh body name.
     * @param float $radius Planet radius in metres.
     * @param string|null $planetType Normalized planet type.
     * @param int|null $locationCount Mining location count.
     * @param float|null $gravity Surface gravity in g.
     * @param float|null $surfaceTemperature Surface temperature in kelvin.
     * @param string|null $volcanism Volcanism description.
     */
    public function __construct(
        public int $systemAddress,
        public int $bodyId,
        public string $bodyName,
        public float $radius,
        public ?string $planetType,
        public ?int $locationCount,
        public ?float $gravity,
        public ?float $surfaceTemperature,
        public ?string $volcanism,
    ) {
    }

    /**
     * @return bool
     */
    public function hasCompleteMetadata(): bool
    {
        return $this->planetType !== null
            && $this->locationCount !== null
            && $this->gravity !== null
            && $this->surfaceTemperature !== null;
    }
}
