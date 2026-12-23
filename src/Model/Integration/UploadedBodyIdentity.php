<?php
declare(strict_types=1);

namespace App\Model\Integration;

final readonly class UploadedBodyIdentity
{
    /**
     * @param int $systemAddress System address.
     * @param string $systemName System display name.
     * @param int $bodyId Body ID.
     * @param string $bodyName Body display name.
     * @param float $radius Body radius in metres.
     */
    public function __construct(
        public int $systemAddress,
        public string $systemName,
        public int $bodyId,
        public string $bodyName,
        public float $radius,
    ) {
    }
}
