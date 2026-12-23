<?php
declare(strict_types=1);

namespace App\Model\Integration;

/**
 * Maps one Spansh system dump to the body metadata CrashCollective needs.
 */
final class SpanshBodyMetadataExtractor
{
    private const MINING_LOCATION_SIGNAL =
        '$PlanetaryMiningLocation_Name;';
    private const METRES_PER_KILOMETRE = 1000.0;

    /**
     * Extract one system and all resolvable landable bodies from a dump.
     *
     * @param array<string, mixed> $dump Spansh system dump.
     * @param int|null $expectedAddress Known system address.
     * @param string $fallbackName Pending upload system name.
     * @return \App\Model\Integration\SpanshSystemMetadata|null
     */
    public function extractSystem(
        array $dump,
        ?int $expectedAddress,
        string $fallbackName,
    ): ?SpanshSystemMetadata {
        $system = $dump['system'] ?? null;
        if (
            !is_array($system)
            || !is_array($system['bodies'] ?? null)
            || !is_int($system['id64'] ?? null)
            || $system['id64'] <= 0
            || (
                $expectedAddress !== null
                && $expectedAddress !== $system['id64']
            )
        ) {
            return null;
        }
        $coordinates = $system['coords'] ?? null;
        if (
            !is_array($coordinates)
            || !is_numeric($coordinates['x'] ?? null)
            || !is_numeric($coordinates['y'] ?? null)
            || !is_numeric($coordinates['z'] ?? null)
        ) {
            return null;
        }
        $systemName = $system['name'] ?? $fallbackName;
        if (!is_string($systemName) || trim($systemName) === '') {
            return null;
        }
        $bodies = [];
        foreach ($system['bodies'] as $body) {
            if (
                !is_array($body)
                || ($body['isLandable'] ?? null) !== true
            ) {
                continue;
            }
            $metadata = $this->extractSystemBody(
                $body,
                (int)$system['id64'],
            );
            if ($metadata !== null) {
                $bodies[] = $metadata;
            }
        }

        return new SpanshSystemMetadata(
            (int)$system['id64'],
            trim($systemName),
            (float)$coordinates['x'],
            (float)$coordinates['y'],
            (float)$coordinates['z'],
            $bodies,
        );
    }

    /**
     * Extract supported metadata for one target body.
     *
     * @param array<string, mixed> $dump Spansh system dump.
     * @param int $systemAddress Expected system address.
     * @param int $bodyId Target Spansh body ID.
     * @param string $bodyName Target body name.
     * @return \App\Model\Integration\SpanshBodyMetadata|null
     */
    public function extract(
        array $dump,
        int $systemAddress,
        int $bodyId,
        string $bodyName,
    ): ?SpanshBodyMetadata {
        $system = $dump['system'] ?? null;
        if (!is_array($system) || !is_array($system['bodies'] ?? null)) {
            return null;
        }
        $coordinates = $system['coords'] ?? null;
        if (
            !is_array($coordinates)
            || (!is_int($coordinates['x'] ?? null)
                && !is_float($coordinates['x'] ?? null))
            || (!is_int($coordinates['y'] ?? null)
                && !is_float($coordinates['y'] ?? null))
            || (!is_int($coordinates['z'] ?? null)
                && !is_float($coordinates['z'] ?? null))
        ) {
            return null;
        }
        foreach ($system['bodies'] as $body) {
            if (
                !is_array($body)
                || ($body['bodyId'] ?? null) !== $bodyId
            ) {
                continue;
            }
            if (
                ($body['isLandable'] ?? null) !== true
                || !is_string($body['name'])
                || $body['name'] !== $bodyName
            ) {
                return null;
            }
            $metadata = $this->extractBody(
                $body,
                $systemAddress,
                (float)$coordinates['x'],
                (float)$coordinates['y'],
                (float)$coordinates['z'],
            );
            if ($metadata !== null && $metadata->bodyName === $bodyName) {
                return $metadata;
            }

            return null;
        }

        return null;
    }

    /**
     * @param array<string, mixed> $body Spansh body.
     * @param int $systemAddress Spansh system address.
     * @param float $systemX Galactic x coordinate.
     * @param float $systemY Galactic y coordinate.
     * @param float $systemZ Galactic z coordinate.
     * @return \App\Model\Integration\SpanshBodyMetadata|null
     */
    private function extractBody(
        array $body,
        int $systemAddress,
        float $systemX,
        float $systemY,
        float $systemZ,
    ): ?SpanshBodyMetadata {
        $bodyId = $body['bodyId'] ?? null;
        $bodyName = $body['name'] ?? null;
        $planetType = $this->planetType($body['subType'] ?? null);
        $signals = $body['signals'] ?? null;
        $values = is_array($signals) ? $signals['signals'] ?? null : null;
        $locationCount = is_array($values)
            ? $values[self::MINING_LOCATION_SIGNAL] ?? null
            : null;
        $gravity = $body['gravity'] ?? null;
        $surfaceTemperature = $body['surfaceTemperature'] ?? null;
        $radiusKm = $body['radius'] ?? null;
        if (
            !is_int($bodyId)
            || !is_string($bodyName)
            || trim($bodyName) === ''
            || $planetType === null
            || !is_int($locationCount)
            || $locationCount < 0
            || !is_numeric($gravity)
            || (float)$gravity <= 0
            || !is_numeric($surfaceTemperature)
            || (float)$surfaceTemperature < 0
            || !is_numeric($radiusKm)
            || (float)$radiusKm <= 0
        ) {
            return null;
        }

        return new SpanshBodyMetadata(
            $systemAddress,
            $bodyId,
            $bodyName,
            $systemX,
            $systemY,
            $systemZ,
            $planetType,
            $locationCount,
            (float)$gravity,
            (float)$surfaceTemperature,
            $this->volcanism($body['volcanismType'] ?? null),
            (float)$radiusKm * self::METRES_PER_KILOMETRE,
        );
    }

    /**
     * Extract identity and available metadata for one landable body.
     *
     * @param array<string, mixed> $body Spansh body.
     * @param int $systemAddress Spansh system address.
     * @return \App\Model\Integration\SpanshSystemBody|null
     */
    private function extractSystemBody(
        array $body,
        int $systemAddress,
    ): ?SpanshSystemBody {
        $bodyId = $body['bodyId'] ?? null;
        $bodyName = $body['name'] ?? null;
        $radiusKm = $body['radius'] ?? null;
        if (
            !is_int($bodyId)
            || !is_string($bodyName)
            || trim($bodyName) === ''
            || !is_numeric($radiusKm)
            || (float)$radiusKm <= 0
        ) {
            return null;
        }
        $planetType = $this->planetType($body['subType'] ?? null);
        $signals = $body['signals'] ?? null;
        $values = is_array($signals) ? $signals['signals'] ?? null : null;
        $locationCount = is_array($values)
            ? $values[self::MINING_LOCATION_SIGNAL] ?? null
            : null;
        if (
            $planetType === null
            || !is_int($locationCount)
            || $locationCount < 0
        ) {
            $planetType = null;
            $locationCount = null;
        }
        $gravity = $body['gravity'] ?? null;
        if (!is_numeric($gravity) || (float)$gravity <= 0) {
            $gravity = null;
        }
        $surfaceTemperature = $body['surfaceTemperature'] ?? null;
        if (
            !is_numeric($surfaceTemperature)
            || (float)$surfaceTemperature < 0
        ) {
            $surfaceTemperature = null;
        }

        return new SpanshSystemBody(
            $systemAddress,
            $bodyId,
            $bodyName,
            (float)$radiusKm * self::METRES_PER_KILOMETRE,
            $planetType,
            is_int($locationCount) ? $locationCount : null,
            is_numeric($gravity) ? (float)$gravity : null,
            is_numeric($surfaceTemperature)
                ? (float)$surfaceTemperature
                : null,
            $this->volcanism($body['volcanismType'] ?? null),
        );
    }

    /**
     * Normalize Spansh planet text to journal-style planet text.
     *
     * @param mixed $value Spansh subtype.
     * @return string|null
     */
    private function planetType(mixed $value): ?string
    {
        if (!is_string($value) || trim($value) === '') {
            return null;
        }
        $planetType = trim($value);
        if (str_ends_with($planetType, ' world')) {
            $planetType = substr(
                $planetType,
                0,
                -strlen(' world'),
            ) . ' body';
        }

        return $planetType;
    }

    /**
     * @param mixed $value Spansh volcanism value.
     * @return string|null
     */
    private function volcanism(mixed $value): ?string
    {
        if (
            !is_string($value)
            || trim($value) === ''
            || strcasecmp(trim($value), 'No volcanism') === 0
        ) {
            return null;
        }

        return trim($value);
    }
}
