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
                $planetType === null
                || !is_int($locationCount)
                || $locationCount < 0
                || (!is_int($gravity) && !is_float($gravity))
                || $gravity <= 0
                || (!is_int($surfaceTemperature)
                    && !is_float($surfaceTemperature))
                || $surfaceTemperature < 0
                || (!is_int($radiusKm) && !is_float($radiusKm))
                || $radiusKm <= 0
            ) {
                return null;
            }

            return new SpanshBodyMetadata(
                $systemAddress,
                $bodyId,
                $bodyName,
                (float)$coordinates['x'],
                (float)$coordinates['y'],
                (float)$coordinates['z'],
                $planetType,
                $locationCount,
                (float)$gravity,
                (float)$surfaceTemperature,
                $this->volcanism($body['volcanismType'] ?? null),
                (float)$radiusKm * self::METRES_PER_KILOMETRE,
            );
        }

        return null;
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
