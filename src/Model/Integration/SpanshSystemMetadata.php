<?php
declare(strict_types=1);

namespace App\Model\Integration;

final readonly class SpanshSystemMetadata
{
    /**
     * @param int $systemAddress Spansh system address.
     * @param string $systemName Spansh system name.
     * @param float $systemX Galactic x coordinate in light years.
     * @param float $systemY Galactic y coordinate in light years.
     * @param float $systemZ Galactic z coordinate in light years.
     * @param list<\App\Model\Integration\SpanshSystemBody> $bodies Landable bodies.
     */
    public function __construct(
        public int $systemAddress,
        public string $systemName,
        public float $systemX,
        public float $systemY,
        public float $systemZ,
        public array $bodies,
    ) {
    }
}
