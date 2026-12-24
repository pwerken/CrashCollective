<?php
declare(strict_types=1);

namespace App\Model\LocationCommodity;

use App\Model\Exception\InvalidUploadException;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

final class SeenMaterialContract
{
    public const FEATURE = 'seen_owner';

    public const MAX_SETS_PER_REQUEST = 50;

    public const MAX_LOCATION = 50;

    /**
     * @param \App\Model\LocationCommodity\CommodityCatalogue $catalogue Catalogue.
     */
    public function __construct(
        private CommodityCatalogue $catalogue = new CommodityCatalogue(),
    ) {
    }

    /**
     * Parse and normalize one RhinoSpotter seen-material batch.
     *
     * @param mixed $sets Submitted seen field.
     * @return list<\App\Model\LocationCommodity\SeenMaterialSet>
     */
    public function parseBatch(mixed $sets): array
    {
        if (!is_array($sets) || !array_is_list($sets)) {
            throw new InvalidUploadException(
                -1,
                'The seen field shall be an array.',
            );
        }
        if (count($sets) > self::MAX_SETS_PER_REQUEST) {
            throw new InvalidUploadException(
                -1,
                'A seen-material upload shall contain at most 50 sets.',
            );
        }

        $parsed = [];
        $identities = [];
        foreach ($sets as $index => $set) {
            $value = $this->parseSet($set, $index);
            if (isset($identities[$value->identity()])) {
                throw new InvalidUploadException(
                    $index,
                    'A system, body, and location shall occur only once.',
                );
            }
            $identities[$value->identity()] = true;
            $parsed[] = $value;
        }

        return $parsed;
    }

    /**
     * Decide whether an incoming complete set may replace the stored state.
     *
     * An identical set is idempotent. An older set, or a different set with
     * the same timestamp, is rejected because its update order is ambiguous.
     *
     * @param \App\Model\LocationCommodity\SeenMaterialSet|null $current Stored state.
     * @param \App\Model\LocationCommodity\SeenMaterialSet $incoming Incoming state.
     * @return bool
     */
    public function mayReplace(
        ?SeenMaterialSet $current,
        SeenMaterialSet $incoming,
    ): bool {
        if ($current === null) {
            return true;
        }
        if ($current->identity() !== $incoming->identity()) {
            return false;
        }
        if ($incoming->savedAt > $current->savedAt) {
            return true;
        }
        if ($incoming->savedAt < $current->savedAt) {
            return false;
        }

        return $incoming->materials === $current->materials;
    }

    /**
     * @param mixed $set Submitted set.
     * @param int $index Set index.
     * @return \App\Model\LocationCommodity\SeenMaterialSet
     */
    private function parseSet(mixed $set, int $index): SeenMaterialSet
    {
        if (!is_array($set) || array_is_list($set)) {
            throw new InvalidUploadException(
                $index,
                'Each seen set shall be an object.',
            );
        }

        $fields = ['system', 'body', 'location', 'materials', 'saved_at'];
        if (array_diff(array_keys($set), $fields) !== []) {
            throw new InvalidUploadException(
                $index,
                'A seen set contains an unsupported field.',
            );
        }
        foreach ($fields as $field) {
            if (!array_key_exists($field, $set)) {
                throw new InvalidUploadException(
                    $index,
                    sprintf('The %s field shall be present.', $field),
                );
            }
        }

        $system = $this->name($set['system'], $index, 'system');
        $body = $this->name($set['body'], $index, 'body');
        $location = $set['location'];
        if (
            !is_int($location)
            || $location < 1
            || $location > self::MAX_LOCATION
        ) {
            throw new InvalidUploadException(
                $index,
                'The location field shall be an integer from 1 to 50.',
            );
        }
        if (!is_array($set['materials'])) {
            throw new InvalidUploadException(
                $index,
                'The materials field shall be an array.',
            );
        }
        $materials = $this->catalogue->validGlobalSelection(
            $set['materials'],
        );
        if ($materials === null) {
            throw new InvalidUploadException(
                $index,
                'The materials field contains an invalid or duplicate value.',
            );
        }

        return new SeenMaterialSet(
            $system,
            $body,
            $location,
            $materials,
            $this->dateTime($set['saved_at'], $index),
        );
    }

    /**
     * @param mixed $value Submitted name.
     * @param int $index Set index.
     * @param string $field Field name.
     * @return string
     */
    private function name(mixed $value, int $index, string $field): string
    {
        if (!is_string($value) || trim($value) === '') {
            throw new InvalidUploadException(
                $index,
                sprintf('The %s field shall be a non-empty string.', $field),
            );
        }

        return trim($value);
    }

    /**
     * @param mixed $value Submitted timestamp.
     * @param int $index Set index.
     * @return \DateTimeImmutable
     */
    private function dateTime(mixed $value, int $index): DateTimeImmutable
    {
        if (
            !is_string($value)
            || preg_match(
                '/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})\z/',
                $value,
            ) !== 1
        ) {
            throw new InvalidUploadException(
                $index,
                'The saved_at field shall be an ISO 8601 timestamp.',
            );
        }
        try {
            $date = new DateTimeImmutable($value);
        } catch (Throwable) {
            throw new InvalidUploadException(
                $index,
                'The saved_at field shall be an ISO 8601 timestamp.',
            );
        }
        if (
            $date->getTimezone()->getName() !== '+00:00'
            && $date->getOffset() !== 0
        ) {
            throw new InvalidUploadException(
                $index,
                'The saved_at field shall use UTC.',
            );
        }

        return $date->setTimezone(new DateTimeZone('UTC'));
    }
}
