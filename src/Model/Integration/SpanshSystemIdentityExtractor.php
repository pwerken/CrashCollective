<?php
declare(strict_types=1);

namespace App\Model\Integration;

final class SpanshSystemIdentityExtractor
{
    private const METRES_PER_KILOMETRE = 1000.0;

    /**
     * @param array<string, mixed> $dump Spansh system dump.
     * @param int|null $expectedAddress Known system address.
     * @param string $bodyName Exact uploaded body name.
     * @return \App\Model\Integration\SpanshSystemIdentity|null
     */
    public function extract(
        array $dump,
        ?int $expectedAddress,
        string $bodyName,
    ): ?SpanshSystemIdentity {
        $system = $dump['system'] ?? null;
        if (!is_array($system) || !is_array($system['bodies'] ?? null)) {
            return null;
        }
        $systemAddress = $system['id64'] ?? null;
        if (!is_int($systemAddress) || $systemAddress <= 0) {
            return null;
        }
        if ($expectedAddress !== null && $expectedAddress !== $systemAddress) {
            return null;
        }
        foreach ($system['bodies'] as $body) {
            if (
                !is_array($body)
                || ($body['name'] ?? null) !== $bodyName
                || !is_int($body['bodyId'] ?? null)
                || (!is_int($body['radius'] ?? null)
                    && !is_float($body['radius'] ?? null))
                || (float)$body['radius'] <= 0
            ) {
                continue;
            }

            return new SpanshSystemIdentity(
                $systemAddress,
                $body['bodyId'],
                (float)$body['radius'] * self::METRES_PER_KILOMETRE,
            );
        }

        return null;
    }
}
