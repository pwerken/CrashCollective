<?php
declare(strict_types=1);

namespace App\Model\Service;

use App\Model\Entity\Deposit;

/**
 * Applies RhinoSpotter bookmark matching rules.
 *
 * The matcher owns body, material, distance, and radius fallback decisions.
 * Upload storage and sharing side effects stay in use-case services.
 */
final class RhinoSpotterBookmarkMatcher
{
    private const MATCH_DISTANCE_M = 120.0;
    private const MATCH_DECIMALS = 4;

    /**
     * Return the nearest matching crash deposit.
     *
     * @param \App\Model\Entity\Deposit $source Incoming source deposit.
     * @param list<\App\Model\Entity\Deposit> $candidates Crash deposits on the body.
     * @return \App\Model\Entity\Deposit|null
     */
    public function match(
        Deposit $source,
        array $candidates,
        ?float $bodyRadius = null,
    ): ?Deposit {
        $material = mb_strtolower((string)$source->material);
        if ($material === '') {
            return null;
        }

        $radius = $source->planet_radius ?? $bodyRadius;
        if ($radius === null) {
            foreach ($candidates as $candidate) {
                if ($candidate->planet_radius !== null) {
                    $radius = $candidate->planet_radius;
                    break;
                }
            }
        }

        if (
            $source->latitude === null
            || $source->longitude === null
        ) {
            return null;
        }

        $best = null;
        $bestDistance = null;
        foreach ($candidates as $candidate) {
            if (
                (int)$candidate->body_record_id !== (int)$source->body_record_id
                || mb_strtolower((string)$candidate->material) !== $material
                || $candidate->latitude === null
                || $candidate->longitude === null
            ) {
                continue;
            }
            if ($radius === null) {
                if (
                    $this->roundedCoordinate(
                        (float)$candidate->latitude,
                    ) === $this->roundedCoordinate(
                        (float)$source->latitude,
                    )
                    && $this->roundedCoordinate(
                        (float)$candidate->longitude,
                    ) === $this->roundedCoordinate(
                        (float)$source->longitude,
                    )
                ) {
                    return $candidate;
                }

                continue;
            }

            $distance = $this->distance(
                (float)$source->latitude,
                (float)$source->longitude,
                (float)$candidate->latitude,
                (float)$candidate->longitude,
                (float)$radius,
            );
            if (
                $distance <= self::MATCH_DISTANCE_M + PHP_FLOAT_EPSILON * 1e8
                && ($bestDistance === null || $distance < $bestDistance)
            ) {
                $best = $candidate;
                $bestDistance = $distance;
            }
        }

        return $best;
    }

    /**
     * Match Python's round-to-even coordinate fallback.
     *
     * @param float $value Coordinate.
     * @return float
     */
    private function roundedCoordinate(float $value): float
    {
        $scale = 10 ** self::MATCH_DECIMALS;

        return round(
            $value * $scale,
            0,
            PHP_ROUND_HALF_EVEN,
        ) / $scale;
    }

    /**
     * Calculate great-circle distance in metres.
     *
     * @return float
     */
    private function distance(
        float $latitude,
        float $longitude,
        float $targetLatitude,
        float $targetLongitude,
        float $radius,
    ): float {
        $here = deg2rad($latitude);
        $there = deg2rad($targetLatitude);
        $latitudeDelta = $there - $here;
        $longitudeDelta = deg2rad($targetLongitude - $longitude);
        $haversine = sin($latitudeDelta / 2) ** 2
            + cos($here) * cos($there) * sin($longitudeDelta / 2) ** 2;

        return 2 * $radius * asin(min(1.0, sqrt($haversine)));
    }
}
